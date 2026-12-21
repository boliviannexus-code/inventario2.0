<?php

namespace App\Services;

use App\Models\MeasurementUnit;
use Illuminate\Support\Facades\DB;

class MeasurementUnitCatalog
{
    private const UNITS = [
        ['Unidad', 'und', 'Cantidad'],
        ['Caja', 'cj', 'Empaque'],
        ['Paquete', 'paq', 'Empaque'],
        ['Blíster', 'bl', 'Empaque'],
        ['Comprimido', 'comp', 'Cantidad'],
        ['Cápsula', 'cap', 'Cantidad'],
        ['Frasco', 'fco', 'Empaque'],
        ['Tubo', 'tubo', 'Empaque'],
        ['Miligramo', 'mg', 'Masa'],
        ['Gramo', 'g', 'Masa'],
        ['Mililitro', 'ml', 'Volumen'],
        ['Litro', 'L', 'Volumen'],
        ['Ampolla', 'amp', 'Cantidad'],
        ['Vial', 'vial', 'Cantidad'],
        ['Frasco gotero', 'got', 'Empaque'],
        ['Unidad internacional', 'UI', 'Actividad biológica'],
        ['Microgramo', 'mcg', 'Masa'],
        ['Porcentaje', '%', 'Proporción'],
    ];

    private const LEGACY = ['Unidad' => 'un', 'Caja' => 'cja', 'Litro' => 'l'];

    public function initialize(?int $companyId, bool $preserveExisting = false): void
    {
        DB::transaction(function () use ($companyId, $preserveExisting) {
            $existing = MeasurementUnit::withTrashed()->where('company_id', $companyId)->get();
            foreach (self::UNITS as [$name, $abbreviation, $type]) {
                $unit = $existing->firstWhere('name', $name);
                if ($existing->contains('abbreviation', $abbreviation)) {
                    continue;
                }
                if ($unit) {
                    if (! $preserveExisting && ! $unit->trashed() && $unit->abbreviation === (self::LEGACY[$name] ?? null)) {
                        $unit->update(['abbreviation' => $abbreviation]);
                    }
                    continue;
                }
                MeasurementUnit::create([
                    'company_id' => $companyId, 'name' => $name, 'abbreviation' => $abbreviation,
                    'type' => $type, 'is_active' => true,
                ]);
            }
        });
    }
}
