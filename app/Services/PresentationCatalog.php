<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Presentation;

class PresentationCatalog
{
    private const DEFAULTS = [
        'Unidad' => 1,
        'Caja x 10' => 10,
        'Caja x 20' => 20,
        'Paquete x 6' => 6,
        'Paquete x 12' => 12,
    ];

    public function initialize(int $companyId): void
    {
        // Even a deleted presentation means this company already had a catalog.
        if (Presentation::withTrashed()->where('company_id', $companyId)->exists()) {
            return;
        }

        $now = now();
        $rows = [];
        foreach (self::DEFAULTS as $name => $units) {
            $rows[] = [
                'company_id' => $companyId,
                'name' => $name,
                'units_per_package' => $units,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        Presentation::insertOrIgnore($rows);
    }

    public function initializeEmptyCompanies(): void
    {
        foreach (Company::query()->select('id')->lazyById() as $company) {
            $this->initialize($company->id);
        }
    }
}
