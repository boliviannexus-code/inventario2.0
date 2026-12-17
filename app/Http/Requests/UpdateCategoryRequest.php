<?php

namespace App\Http\Requests;

use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoryRequest extends FormRequest
{
    use ValidatesCategoryParent;

    public function authorize(): bool
    {
        return ($this->user()?->can('categories.update') ?? false) && CompanyContext::canOperate($this->user());
    }

    public function rules(): array
    {
        $categoryId = $this->route('category')?->id ?? $this->route('category');
        $companyId = CompanyContext::id($this->user()) ?? $this->route('category')?->company_id;

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('categories', 'name')->where(fn ($query) => $query->where('company_id', $companyId))->ignore($categoryId),
            ],
            ...$this->typeRules($companyId),
            'description' => ['nullable', 'string'],
            'parent_id' => $this->parentRules($companyId, $categoryId),
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
