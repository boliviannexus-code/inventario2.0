<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Models\ProductType;
use App\Support\CompanyContext;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

trait ValidatesProductCatalogs
{
    protected function prepareForValidation(): void
    {
        if ($this->filled('name')) {
            return;
        }

        $product = $this->route('product');
        $company = CompanyContext::id() ?? $product?->company_id;
        $type = $this->input('product_type_id', $product?->product_type_id);
        if (! is_numeric($type) || ! ProductType::where('company_id', $company)->whereKey((int) $type)->where('code', 'MEDICINE')->exists()) {
            return;
        }

        if ($this->filled('generic_name')) {
            $this->merge(['name' => $this->input('generic_name')]);

            return;
        }

        if ($product && ! $this->has('name')) {
            $this->merge(['name' => $product->name]);

            return;
        }

        $generic = collect($this->input('variant.components', []))->pluck('ingredient')
            ->filter(fn ($ingredient) => is_string($ingredient) && filled($ingredient))
            ->map(fn ($ingredient) => Str::squish($ingredient))->implode(' + ');
        if ($generic !== '') {
            $this->merge(['name' => $generic]);
        }
    }

    private function catalogRules(?Product $product): array
    {
        $company = CompanyContext::id() ?? $product?->company_id;
        $rules = [
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('company_id', $company)->withoutTrashed()],
            'subcategory_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('company_id', $company)->withoutTrashed()],
            'subcategory_ids' => ['sometimes', 'nullable', 'array', 'list', 'prohibits:subcategory_id'],
            'subcategory_ids.*' => ['required', 'integer', 'distinct'],
            'variant' => ['sometimes', 'array'],
            'commercial_editor' => ['sometimes', 'boolean'],
            'generic_name' => [Rule::requiredIf($this->has('generic_name') && ProductType::where('company_id', $company)->whereKey($this->input('product_type_id', $product?->product_type_id))->where('code', 'MEDICINE')->exists()), 'nullable', 'string', 'max:255'],
            'commercial_formulation' => ['sometimes', 'integer', 'min:1'],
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
