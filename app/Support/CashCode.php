<?php

namespace App\Support;

use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

class CashCode
{
    public static function normalize(string $code): string
    {
        return strtoupper(trim($code));
    }

    public static function fingerprint(string $code): string
    {
        return hash_hmac('sha256', self::normalize($code), (string) config('app.key'));
    }
    public static function saveWithUniquePin(Closure $save): mixed
    {
        try {
            return $save();
        } catch (UniqueConstraintViolationException $exception) {
            if (str_contains($exception->getMessage(), 'users_company_cash_pin_unique')) {
                throw ValidationException::withMessages(['cash_code' => 'El PIN de caja ya está asignado en esta empresa.']);
            }
            throw $exception;
        }
    }

}
