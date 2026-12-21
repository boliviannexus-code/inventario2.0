<?php

namespace App\Http\Requests\Role;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ($this->user()?->can('roles.create') ?? false)
            && (! $this->hasAny(['permissions', 'permissions_submitted']) || ($this->user()?->can('roles.assign-permissions') ?? false));
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', 'unique:roles,name'],
            'guard_name' => ['nullable', 'string', 'max:255'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::exists('permissions', 'name')->where('guard_name', ($this->input('guard_name') ?: 'web'))],
        ];
    }
}
