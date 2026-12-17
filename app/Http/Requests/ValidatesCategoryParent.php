<?php

namespace App\Http\Requests;

use App\Models\Category;

trait ValidatesCategoryParent
{
    protected function prepareForValidation(): void
    {
        if (! $this->has('active') && $this->has('is_active')) {
            $this->merge(['active' => $this->input('is_active')]);
        }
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
