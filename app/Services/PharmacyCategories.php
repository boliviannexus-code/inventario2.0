<?php

namespace App\Services;

use App\Models\Category;
use App\Models\ProductType;
use Illuminate\Support\Facades\DB;

class PharmacyCategories
{
    private const TYPES = [
        'Medicamentos' => ['MEDICINE'],
        'Cuidado personal' => ['STANDARD', 'COSMETIC'],
        'Salud bucodental' => ['STANDARD'],
        'Dermocosmética' => ['COSMETIC'],
        'Protección solar' => ['COSMETIC'],
        'Cosméticos y perfumería' => ['COSMETIC'],
        'Productos capilares' => ['COSMETIC', 'STANDARD', 'MEDICINE'],
        'Maternidad y lactancia' => ['STANDARD', 'MEDICAL_DEVICE', 'SUPPLEMENT', 'COSMETIC'],
        'Bebés y niños' => ['STANDARD', 'COSMETIC', 'MEDICAL_DEVICE'],
        'Salud menstrual' => ['STANDARD'],
        'Salud sexual' => ['STANDARD', 'MEDICAL_DEVICE'],
        'Vitaminas y suplementos' => ['SUPPLEMENT', 'MEDICINE'],
        'Nutrición especializada' => ['SUPPLEMENT', 'STANDARD'],
        'Nutrición deportiva' => ['SUPPLEMENT', 'STANDARD'],
        'Dispositivos médicos' => ['MEDICAL_DEVICE'],
        'Diabetes y control metabólico' => ['MEDICAL_DEVICE'],
        'Terapia respiratoria' => ['MEDICAL_DEVICE'],
        'Curaciones y primeros auxilios' => ['MEDICAL_DEVICE', 'STANDARD', 'MEDICINE'],
        'Insumos hospitalarios' => ['MEDICAL_DEVICE'],
        'Protección y bioseguridad' => ['MEDICAL_DEVICE'],
        'Ortopedia y rehabilitación' => ['MEDICAL_DEVICE'],
        'Movilidad y asistencia' => ['MEDICAL_DEVICE'],
        'Cuidado del adulto' => ['STANDARD'],
        'Ostomía' => ['MEDICAL_DEVICE'],
        'Óptica y cuidado ocular' => ['MEDICAL_DEVICE'],
        'Laboratorio y diagnóstico' => ['MEDICAL_DEVICE'],
        'Salud ambiental y viajes' => ['STANDARD'],
        'Preparación y dispensación' => ['STANDARD'],
        'Servicios farmacéuticos' => ['SERVICE'],
    ];

    public function linkTypes(?int $companyId, ?array $ids = null): void
    {
        $types = ProductType::where('company_id', $companyId)->pluck('id', 'code');
        $parents = Category::where('company_id', $companyId)->whereNull('parent_id')
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->get();
        $rows = [];
        $now = now();
        foreach ($parents as $parent) {
            foreach (self::TYPES[$parent->name] ?? [] as $code) {
                if (isset($types[$code])) {
                    $rows[] = ['category_id' => $parent->id, 'product_type_id' => $types[$code], 'created_at' => $now, 'updated_at' => $now];
                }
            }
        }
        DB::table('category_product_type')->insertOrIgnore($rows);
    }

    public function initialize(?int $companyId): void
    {
        $groups = json_decode(file_get_contents(database_path('pharmacy-categories.json')), true, flags: JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($companyId, $groups) {
            $existing = Category::withTrashed()->where('company_id', $companyId)->get()->keyBy('name');
            $created = [];
            $rows = [];
            $now = now();
            foreach ($groups as $name => $children) {
                $parent = $existing->get($name) ?? Category::create([
                    'company_id' => $companyId, 'name' => $name, 'active' => true,
                ]);
                if ($parent->wasRecentlyCreated) {
                    $created[] = $parent->id;
                }
                if ($parent->trashed()) {
                    continue;
                }
                foreach ($children as $child) {
                    if (! $existing->has($child)) {
                        $rows[] = [
                            'company_id' => $companyId, 'parent_id' => $parent->id, 'name' => $child,
                            'active' => true, 'created_at' => $now, 'updated_at' => $now,
                        ];
                    }
                }
            }
            Category::insertOrIgnore($rows);
            $this->linkTypes($companyId, $created);
        });
    }
}
