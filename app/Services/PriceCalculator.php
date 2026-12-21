<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class PriceCalculator
{
    public const ROUNDING_STEP = '0.10';

    public const ROUNDING = ['up' => 'Hacia arriba', 'nearest' => 'Al más cercano', 'down' => 'Hacia abajo'];

    /** Compute in integer cents and basis points. Round only after converting to the sale pack. */
    public function calculate(string $amount, string $units, int $factor, array $settings): array
    {
        $rate = bcmul($settings['percentage'], '100', 0);
        $step = bcmul(self::ROUNDING_STEP, '100', 0);
        $costCents = bcmul(bcmul($amount, '100', 0), (string) $factor, 0);
        if (bccomp($rate, '10000') >= 0) {
            throw ValidationException::withMessages(['percentage' => 'El margen sobre la venta debe ser menor al 100 %.']);
        }
        if (bccomp($units, '0') <= 0 || bccomp($costCents, '0') <= 0) {
            throw ValidationException::withMessages(['cost' => 'Se necesita un costo positivo.']);
        }

        $numerator = bcmul($costCents, '10000', 0);
        $denominator = bcmul($units, bcsub('10000', $rate, 0), 0);
        $divisor = bcmul($denominator, $step, 0);
        $steps = bcdiv($numerator, $divisor, 0);
        $remainder = bcmod($numerator, $divisor, 0);
        $increment = $remainder !== '0';
        $price = bcdiv(bcmul(bcadd($steps, $increment ? '1' : '0', 0), $step, 0), '100', 2);
        if (bccomp($price, '0', 2) <= 0 || bccomp($price, '9999999999.99', 2) > 0) {
            throw ValidationException::withMessages(['percentage' => 'El precio queda fuera de rango. Ajusta el porcentaje.']);
        }
        $cost = bcdiv($costCents, bcmul($units, '100', 0), 12);
        $profit = bcsub($price, $cost, 12);

        return [
            'cost' => $cost,
            'unrounded' => bcdiv($numerator, bcmul($denominator, '100', 0), 12),
            'sale_price' => $price,
            'profit' => $profit,
            'margin' => bcdiv(bcmul($profit, '100', 12), $price, 8),
        ];
    }
}
