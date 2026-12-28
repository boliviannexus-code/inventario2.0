<?php

namespace App\Http\Requests\User;

use App\Support\CompanyContext;
use App\Rules\UniqueCashPin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreUserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->filled('cash_code')) {
            $this->merge(['cash_code' => strtoupper(trim($this->input('cash_code')))]);
        }
    }

    public function authorize(): bool
    {
        return ($this->user()?->can('users.create') ?? false) && CompanyContext::canOperate($this->user());
    }

    public function rules(): array
    {
        return [
            'cash_code' => ['nullable', 'string', 'digits:4', new UniqueCashPin(CompanyContext::id($this->user()) ?? ($this->input('company_id') ? (int) $this->input('company_id') : null))],
            'name' => ['required', 'string', 'max:255'],
            'company_id' => ['nullable', 'exists:companies,id'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['exists:roles,name'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->filled('company_id') || CompanyContext::canAssignNoCompany($this->user())) {
                return;
            }

            $validator->errors()->add('company_id', 'Solo un super administrador puede asignar usuarios sin empresa.');
        });
    }
}
