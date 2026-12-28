<?php

namespace App\Http\Requests\User;

use App\Support\CompanyContext;
use App\Rules\UniqueCashPin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateUserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->filled('cash_code')) {
            $this->merge(['cash_code' => strtoupper(trim($this->input('cash_code')))]);
        }
    }

    public function authorize(): bool
    {
        return ($this->user()?->can('users.edit') ?? false) && CompanyContext::canOperate($this->user());
    }

    public function rules(): array
    {
        $userId = $this->route('user')?->id ?? $this->route('user');

        return [
            'cash_code' => ['nullable', 'string', 'digits:4', new UniqueCashPin(CompanyContext::id($this->user()) ?? ($this->input('company_id') ? (int) $this->input('company_id') : null), (int) $userId)],
            'name' => ['required', 'string', 'max:255'],
            'company_id' => ['nullable', 'exists:companies,id'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['exists:roles,name'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $target = $this->route('user');
            $companyId = CompanyContext::id($this->user()) ?? ($this->input('company_id') ? (int) $this->input('company_id') : null);
            if ($target instanceof \App\Models\User && ! $this->filled('cash_code') && $target->cash_code_fingerprint
                && $companyId !== (int) $target->company_id
                && \App\Models\User::withTrashed()->where('company_id', $companyId)
                    ->where('cash_code_fingerprint', $target->cash_code_fingerprint)->whereKeyNot($target->id)->exists()) {
                $validator->errors()->add('company_id', 'El PIN del usuario ya está asignado en la empresa de destino.');
            }
            if ($this->filled('company_id') || CompanyContext::canAssignNoCompany($this->user())) {
                return;
            }

            $validator->errors()->add('company_id', 'Solo un super administrador puede asignar usuarios sin empresa.');
        });
    }
}
