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
        $rules = [];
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
