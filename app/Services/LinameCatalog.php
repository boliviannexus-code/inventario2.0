<?php

namespace App\Services;

use App\Models\Concentration;
use App\Models\PharmaceuticalForm;
use App\Models\Product;
use App\Support\CompanyContext;

class LinameCatalog
{
    private function rows(): array
    {
        return json_decode(file_get_contents(database_path('liname-2026.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public function initialize(?int $companyId, ?string $only = null): void
    {
        $rows = $this->rows();
        foreach ([PharmaceuticalForm::class => 2, Concentration::class => 3] as $model => $column) {
            if ($only && $only !== $model) {
                continue;
            }
            $existing = $model::withTrashed()->where('company_id', $companyId)->get();
            $missing = array_diff(array_unique(array_column($rows, $column)), $existing->pluck('source_name')->all(), $existing->pluck('name')->all());
            $now = now();
            $model::insertOrIgnore(array_map(fn ($name) => [
                'company_id' => $companyId, 'source_name' => $name, 'name' => $name,
                'created_at' => $now, 'updated_at' => $now,
            ], array_values($missing)));
        }
    }

    public function options(?Product $product): array
    {
        $company = $product?->company_id ?? CompanyContext::id();
        return $this->companyOptions($company, $product);
    }

    public function companyOptions(?int $company, ?Product $product = null): array
    {
        $options = fn ($model, $current, $status = 'is_active') => $model::where('company_id', $company)
            ->where(fn ($q) => $q->where($status, true)->orWhere('id', $current))
            ->orderBy('name')->get();
        $manufacturers = $options(\App\Models\Manufacturer::class, $product?->manufacturer_id, 'active')->load('country:id,name');
        $brands = $options(\App\Models\Brand::class, $product?->brand_id, 'active');
        $types = $options(\App\Models\ProductType::class, $product?->product_type_id, 'active');
        $forms = $options(PharmaceuticalForm::class, $product?->pharmaceutical_form_id);
        $concentrations = $options(Concentration::class, $product?->concentration_id);
        $byForm = $forms->where('is_active', true)->keyBy('source_name');
        $byStrength = $concentrations->where('is_active', true)->keyBy('source_name');
        $medicines = [];
        foreach ($this->rows() as [$code,$name,$form,$strength]) {
            if (isset($byForm[$form],$byStrength[$strength])) {
                $medicines[] = [$code, $name, $byForm[$form], $byStrength[$strength]];
            }
        }

        return compact('manufacturers', 'brands', 'types', 'forms', 'concentrations', 'medicines');
    }
}
