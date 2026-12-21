<?php

namespace App\Services;

use App\Models\Company;
use App\Models\MeasurementUnit;
use App\Models\Presentation;
use Illuminate\Support\Facades\Schema;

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
        // The original catalog migration also calls this initializer.
        if (Schema::hasColumn('presentations', 'is_template')) {
            $this->installTemplates($companyId);
        }
    }

    public function installTemplates(?int $companyId): void
    {
        $units = MeasurementUnit::where('company_id', $companyId)->get()->keyBy('abbreviation');
        $existing = Presentation::withTrashed()->where('company_id', $companyId)->get()
            ->keyBy(fn ($row) => mb_strtolower(trim($row->name)));
        $defaults = [
            'und' => ['Unidad', [1]], 'cj' => ['Caja', [10, 20, 30, 100]],
            'bl' => ['Blíster', [5, 10, 20]], 'paq' => ['Paquete', [6, 12]],
            'fco' => ['Frasco', [1]], 'got' => ['Frasco gotero', [1]],
            'amp' => ['Ampolla', [1]], 'vial' => ['Vial', [1]], 'tubo' => ['Tubo', [1]],
        ];
        foreach ($defaults as $code => [$label, $factors]) {
            $unit = $units->get($code) ?? $units->firstWhere('name', $label);
            if (! $unit) {
                continue;
            }
            foreach ($factors as $factor) {
                $name = $factor === 1 ? $label : $label.' x '.$factor;
                $current = $existing->get(mb_strtolower($name));
                if ($current) {
                    if ($current->is_template && ! $current->trashed() && ! $current->measurement_unit_id && $current->units_per_package === $factor) {
                        $current->update(['measurement_unit_id' => $unit->id]);
                    }
                    continue;
                }
                Presentation::create(['company_id' => $companyId, 'name' => $name,
                    'measurement_unit_id' => $unit->id, 'units_per_package' => $factor, 'is_active' => true]);
            }
        }
    }

    public function templates(?int $companyId): array
    {
        return Presentation::where('company_id', $companyId)->where('is_template', true)->where('is_active', true)
            ->whereHas('unit', fn ($query) => $query->where('company_id', $companyId)->where('is_active', true))
            ->with('unit')->orderBy('units_per_package')->orderBy('name')->get()
            ->map(fn ($row) => $this->option($row))->all();
    }

    public function option(Presentation $row): array
    {
        return ['id' => $row->id, 'label' => $row->name, 'unit' => $row->measurement_unit_id,
            'code' => $row->unit?->abbreviation, 'factor' => $row->units_per_package,
            'fractional' => $row->units_per_package > 1 && in_array($row->unit?->abbreviation, ['cj', 'bl'], true)];
    }

    public function initializeEmptyCompanies(): void
    {
        foreach (Company::query()->select('id')->lazyById() as $company) {
            $this->initialize($company->id);
        }
    }
}
