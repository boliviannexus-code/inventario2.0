<?php

namespace App\Rules;

use App\Models\User;
use App\Support\CashCode;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UniqueCashPin implements ValidationRule
{
    public function __construct(private readonly ?int $companyId, private readonly ?int $userId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (User::withTrashed()->where('company_id', $this->companyId)
            ->where('cash_code_fingerprint', CashCode::fingerprint((string) $value))
            ->when($this->userId, fn ($query) => $query->whereKeyNot($this->userId))->exists()) {
            $fail('El PIN de caja ya está asignado en esta empresa.');
        }
    }
}
