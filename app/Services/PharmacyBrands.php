<?php

namespace App\Services;

use App\Models\Brand;

class PharmacyBrands
{
    public function initialize(?int $companyId): void
    {
        $sources = json_decode(file_get_contents(database_path('pharmacy-brands.json')), true, flags: JSON_THROW_ON_ERROR);
        $names = Brand::withTrashed()->where('company_id', $companyId)->pluck('name')
            ->mapWithKeys(fn ($name) => [mb_strtolower(trim($name)) => true]);
        $now = now();
        $rows = [];
        foreach (array_merge(...array_values($sources)) as $name) {
            $key = mb_strtolower(trim($name));
            if (! isset($names[$key])) {
                $names[$key] = true;
                $rows[] = [
                    'company_id' => $companyId, 'name' => $name, 'active' => true,
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }
        Brand::insertOrIgnore($rows);
    }
}
