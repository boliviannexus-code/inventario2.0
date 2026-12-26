<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Company;
use App\Models\Concentration;
use App\Models\PharmaceuticalForm;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class LinameProductImporter
{
    // Solo grupos con una correspondencia directa en el árbol comercial.
    private const GROUPS = [
        'A04' => 'Antieméticos', 'A06' => 'Laxantes', 'A10A' => 'Insulinas', 'A10' => 'Antidiabéticos',
        'B01AA' => 'Anticoagulantes', 'B01AB' => 'Anticoagulantes', 'B01AC' => 'Antiagregantes plaquetarios',
        'B01AE' => 'Anticoagulantes', 'B01AF' => 'Anticoagulantes',
        'C01B' => 'Antiarrítmicos', 'C02' => 'Antihipertensivos', 'C03' => 'Diuréticos', 'C10' => 'Hipolipemiantes',
        'D' => 'Medicamentos dermatológicos', 'G01' => 'Medicamentos ginecológicos', 'G02' => 'Medicamentos ginecológicos',
        'G03A' => 'Anticonceptivos hormonales', 'G04' => 'Medicamentos urológicos',
        'H02' => 'Corticoides', 'H03A' => 'Hormonas tiroideas',
        'J01' => 'Antibacterianos', 'J02' => 'Antimicóticos', 'J05' => 'Antivirales',
        'J06B' => 'Inmunoglobulinas', 'J07' => 'Vacunas',
        'L01' => 'Antineoplásicos', 'L04' => 'Inmunosupresores',
        'M01' => 'Antiinflamatorios', 'M03' => 'Relajantes musculares',
        'N01' => 'Anestésicos', 'N02C' => 'Antimigrañosos', 'N02' => 'Analgésicos',
        'N03' => 'Antiepilépticos', 'N04' => 'Antiparkinsonianos', 'N05A' => 'Antipsicóticos',
        'N05B' => 'Ansiolíticos', 'N06A' => 'Antidepresivos',
        'P01' => 'Antiparasitarios', 'P02' => 'Antiparasitarios',
        'R05C' => 'Expectorantes y mucolíticos', 'R05D' => 'Antitusivos', 'R06' => 'Antialérgicos',
        'S01' => 'Medicamentos oftálmicos', 'S02' => 'Medicamentos óticos',
        'V03AB' => 'Antídotos', 'V08' => 'Medios de contraste',
    ];

    public function __construct(private readonly LinameCatalog $catalog) {}

    public function import(int $companyId, bool $onlyIfEmpty = false): array
    {
        return DB::transaction(function () use ($companyId, $onlyIfEmpty) {
            $company = Company::lockForUpdate()->findOrFail($companyId);
            if ($onlyIfEmpty && $company->products()->withTrashed()->exists()) {
                return ['products' => 0, 'variants' => 0];
            }

            $type = ProductType::whereCompanyId($companyId)->whereCode('MEDICINE')->whereActive(true)->sole();
            $generic = app(PharmacyManufacturers::class)->ensureGeneric($companyId);
            $root = Category::whereCompanyId($companyId)->whereNull('parent_id')->whereName('Medicamentos')->whereActive(true)->sole();
            $allowed = $root->productTypes()->pluck('product_types.id');
            if ($allowed->isNotEmpty() && ! $allowed->contains($type->id)) {
                throw new RuntimeException('Medicamentos no admite el tipo Medicamento.');
            }
            $children = $root->children()->whereCompanyId($companyId)->whereActive(true)->pluck('id', 'name');
            $forms = $this->catalogIds(PharmaceuticalForm::class, $companyId);
            $strengths = $this->catalogIds(Concentration::class, $companyId);
            $known = ProductVariant::whereCompanyId($companyId)->whereNotNull('liname_code')->pluck('product_id', 'liname_code');
            $groups = collect($this->catalog->rows())->groupBy(fn ($row) => mb_strtolower(Str::squish($row[1])));
            $products = $variants = 0;
            foreach ($groups as $rows) {
                $missing = $rows->reject(fn ($row) => $known->has($row[0]));
                if ($missing->isEmpty()) {
                    continue;
                }
                $name = $rows->first()[1];
                $ids = $known->only($rows->pluck(0)->all())->unique();
                if ($ids->count() > 1) {
                    throw new RuntimeException("Los códigos de $name están asignados a varios productos.");
                }
                if ($ids->isNotEmpty()) {
                    $product = Product::whereCompanyId($companyId)->whereProductTypeId($type->id)->findOrFail($ids->first());
                } else {
                    $product = Product::whereCompanyId($companyId)->whereProductTypeId($type->id)
                        ->whereNull('brand_id')->whereNull('manufacturer_id')->whereRaw('lower(name) = lower(?)', [$name])->first();
                }
                if (! $product) {
                    $categories = $rows->map(fn ($row) => $this->subcategory($row[4]))->unique();
                    $category = $categories->count() === 1 ? $categories->first() : null;
                    $product = Product::create([
                        'company_id' => $companyId, 'product_type_id' => $type->id, 'name' => $name,
                        'category_id' => $category ? $children->get($category, $root->id) : $root->id, 'active' => true,
                    ]);
                    $products++;
                }
                $default = ! $product->variants()->where('is_default', true)->exists();
                foreach ($missing as [$code,$ingredient,$form,$strength,$atq]) {
                    $form = $this->catalog->formName($form);
                    if (! isset($forms[$form],$strengths[$strength])) {
                        throw new RuntimeException("Falta la forma o concentración activa de $code. Revise los catálogos de la empresa.");
                    }
                    $variant = $product->variants()->create([
                        'company_id' => $companyId, 'liname_code' => $code, 'sku' => 'LIN-'.(preg_match('/^[A-Z][0-9]{4}$/D', $code) ? $code : strtoupper(Str::random(12))),
                        'name' => $form.' · '.$strength, 'is_default' => $default,
                        'commercial_name' => $ingredient, 'manufacturer_id' => $generic->id,
                        'pharmaceutical_form_id' => $forms[$form], 'ready' => false, 'verified' => false,
                        'batch' => true, 'expiration' => true, 'rotation' => 'FEFO',
                    ]);
                    $variant->components()->create([
                        'ingredient' => $ingredient, 'concentration_id' => $strengths[$strength], 'atq' => $atq,
                    ]);
                    app(MedicineGrouping::class)->sync($variant);
                    $default = false;
                    $variants++;
                }
            }

            return compact('products', 'variants');
        });
    }

    private function catalogIds(string $model, int $companyId): array
    {
        $entries = $model::whereCompanyId($companyId)->whereIsActive(true)->get();

        return $entries->whereNotNull('source_name')->pluck('id', 'source_name')->all() + $entries->pluck('id', 'name')->all();
    }

    private function subcategory(string $atq): ?string
    {
        if (! preg_match('/^[A-Z][0-9]{2}[A-Z]{2}[0-9]{2}$/D', $atq)) {
            return null;
        }
        foreach (self::GROUPS as $prefix => $category) {
            if (str_starts_with($atq, $prefix)) {
                return $category;
            }
        }

        return null;
    }
}
