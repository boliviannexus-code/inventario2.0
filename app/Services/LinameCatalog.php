<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Concentration;
use App\Models\Manufacturer;
use App\Models\PharmaceuticalForm;
use App\Models\Product;
use App\Models\ProductType;
use App\Support\CompanyContext;

class LinameCatalog
{
    public function rows(): array
    {
        return json_decode(file_get_contents(database_path('liname-2026.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public function formName(string $source): string
    {
        return $source === 'Comprimido dispersadle' ? 'Comprimido dispersable' : $source;
    }

    public function references(): array
    {
        $references = [];
        foreach ($this->rows() as [$code, $ingredient, $form, $strength, $atq, $details]) {
            $references[$code] = $details + [
                'atq' => $atq,
                'ingredient' => $ingredient,
                'form' => $this->formName($form),
                'strength' => $strength,
                'original_form' => $this->formName($form) !== $form ? $form : null,
                'review' => ! preg_match('/^[A-Z][0-9]{4}$/D', $code) || ! preg_match('/^[A-Z][0-9]{2}[A-Z]{2}[0-9]{2}$/D', $atq),
            ];
        }

        return $references;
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
        $manufacturers = $options(Manufacturer::class, $product?->manufacturer_id, 'active')->load('country:id,name');
        $brands = $options(Brand::class, $product?->brand_id, 'active');
        $types = $options(ProductType::class, $product?->product_type_id, 'active');
        $forms = $options(PharmaceuticalForm::class, $product?->pharmaceutical_form_id);
        $concentrations = $options(Concentration::class, $product?->concentration_id);
        $byForm = $forms->where('is_active', true)->keyBy('source_name');
        $byStrength = $concentrations->where('is_active', true)->keyBy('source_name');
        $medicines = [];
        foreach ($this->rows() as [$code,$name,$form,$strength,$atq]) {
            $form = $this->formName($form);
            if (isset($byForm[$form],$byStrength[$strength])) {
                $medicines[] = [$code, $name, $byForm[$form], $byStrength[$strength], $atq];
            }
        }

        return compact('manufacturers', 'brands', 'types', 'forms', 'concentrations', 'medicines');
    }
}
