<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Support\CompanyContext;
use Illuminate\Validation\Rule;

trait ValidatesProductCatalogs
{
    private function catalogRules(?Product $product): array
    {
        $company = CompanyContext::id() ?? $product?->company_id;
        $rules = [
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('company_id', $company)->withoutTrashed()],
            'subcategory_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('company_id', $company)->withoutTrashed()],
            'subcategory_ids' => ['sometimes', 'nullable', 'array', 'list', 'prohibits:subcategory_id'],
            'subcategory_ids.*' => ['required', 'integer', 'distinct'],
            'variant' => ['sometimes', 'array'],
            'income' => ['sometimes', 'boolean'],
        ];
        foreach (['manufacturer_id' => 'manufacturers', 'brand_id' => 'brands', 'product_type_id' => 'product_types'] as $field => $table) {
            $exists = Rule::exists($table, 'id')->where('company_id', $company)->withoutTrashed();
            if (! $product || $this->integer($field) !== $product->$field) {
                $exists->where('active', true);
            }
            $rules[$field] = ['nullable', 'integer', $exists];
        }

        return $rules;
    }
}
