<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Support\CompanyContext;

class StoreProductRequest extends FormRequest
{
    use ValidatesProductCatalogs;

    public function authorize(): bool
    {
        return ($this->user()?->can('products.create') ?? false) && CompanyContext::canOperate($this->user());
    }

    public function rules(): array
    {
        $companyId = CompanyContext::id($this->user());

        return [
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['required', Rule::exists('categories', 'id')->when($companyId, fn ($rule) => $rule->where('company_id', $companyId))],
            ...$this->catalogRules(null),
            'description' => ['nullable', 'string'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
