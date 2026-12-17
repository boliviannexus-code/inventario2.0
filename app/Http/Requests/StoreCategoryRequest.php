<?php

namespace App\Http\Requests;

use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCategoryRequest extends FormRequest
{
    use ValidatesCategoryParent;

    public function authorize(): bool
    {
        return ($this->user()?->can('categories.create') ?? false) && CompanyContext::canOperate($this->user());
    }

    public function rules(): array
    {
        $companyId = CompanyContext::id($this->user());

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('categories', 'name')->where(fn ($query) => $query->where('company_id', $companyId)),
            ],
            ...$this->typeRules($companyId),
            'description' => ['nullable', 'string'],
            'parent_id' => $this->parentRules($companyId),
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
