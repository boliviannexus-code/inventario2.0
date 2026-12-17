<?php

namespace App\Http\Requests;

use App\Models\Category;
use Illuminate\Validation\Rule;

trait ValidatesCategoryParent
{
    protected function prepareForValidation(): void
    {
        if ($this->boolean('sync_types') && ! $this->has('product_type_ids')) {
            $this->merge(['product_type_ids' => []]);
        }
        if (! $this->has('active') && $this->has('is_active')) {
            $this->merge(['active' => $this->input('is_active')]);
        }
    }

    private function typeRules(?int $companyId): array
    {
        return [
            'product_type_ids' => ['sometimes', 'array'],
            'product_type_ids.*' => ['integer', 'distinct', Rule::exists('product_types', 'id')->where('company_id', $companyId)->withoutTrashed()],
        ];
    }

    private function parentRules(?int $companyId, ?int $current = null): array
    {
        return ['bail', 'nullable', 'integer', function ($attribute, $value, $fail) use ($companyId, $current) {
            $parents = Category::where('company_id', $companyId)->pluck('parent_id', 'id')->all();
            $seen = $current ? [$current => true] : [];
            for ($id = (int) $value; $id !== null; $id = $parents[$id]) {
                if (isset($seen[$id]) || ! array_key_exists($id, $parents)) {
                    $fail('Seleccione una categoría superior válida de su empresa, fuera de esta rama.');

                    return;
                }
                $seen[$id] = true;
            }
        }];
    }
}
