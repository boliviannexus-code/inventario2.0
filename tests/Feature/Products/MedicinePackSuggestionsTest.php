<?php

namespace Tests\Feature\Products;

use App\Models\Branch;
use App\Models\Company;
use App\Models\MeasurementUnit;
use App\Models\PharmaceuticalForm;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CompanyService;
use App\Services\LinameProductImporter;
use App\Services\MedicinePackSuggestions;
use App\Services\PresentationCatalog;
use App\Services\VariantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MedicinePackSuggestionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_companies_get_missing_units_and_only_active_suggestions(): void
    {
        $company = Company::factory()->create();
        $amp = MeasurementUnit::factory()->for($company)->create(['name' => 'Ampolla', 'abbreviation' => 'amp', 'is_active' => false]);
        $migration = require database_path('migrations/2026_12_21_000009_add_medicine_pack_units.php');
        $migration->up();
        $migration->up();
        $this->assertFalse($amp->refresh()->is_active);
        app(PresentationCatalog::class)->installTemplates($company->id);
        $this->assertSame(18, MeasurementUnit::whereCompanyId($company->id)->count());

        $forms = PharmaceuticalForm::whereCompanyId($company->id)->pluck('id', 'source_name');
        $options = app(MedicinePackSuggestions::class)->forCompany($company->id);
        foreach ([
            'Comprimido' => ['Unidad', 'Blíster x 5', 'Blíster x 10', 'Caja x 10', 'Blíster x 20', 'Caja x 20', 'Caja x 30', 'Caja x 100'],
            'Cápsula' => ['Unidad', 'Blíster x 5', 'Blíster x 10', 'Caja x 10', 'Blíster x 20', 'Caja x 20', 'Caja x 30', 'Caja x 100'],
            'Inyectable' => ['Vial'],
            'Suspensión' => ['Frasco'],
            'Jarabe' => ['Frasco'],
            'Crema o Pomada' => ['Tubo'],
            'Solución oftálmica' => ['Frasco gotero'],
        ] as $form => $expected) {
            $this->assertEqualsCanonicalizing($expected, array_column($options[$forms[$form]], 'label'));
        }
        $this->assertArrayNotHasKey($forms['Gas'], $options);
        $this->assertDatabaseCount('product_presentations', 0);
    }

    public function test_existing_liname_variants_offer_packs_on_edit_and_receipt_until_configured(): void
    {
        $company = app(CompanyService::class)->create(['name' => 'Farmacia']);
        $user = User::factory()->for($company)->create();
        foreach (['products.view', 'products.update', 'purchases.create'] as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission));
        }
        $warehouse = Warehouse::factory()->for(Branch::factory()->for($company)->create())->create();
        app(LinameProductImporter::class)->import($company->id);
        $variant = ProductVariant::whereLinameCode('J0209')->sole();
        $edit = route('products.edit', ['product' => $variant->product_id, 'variant' => $variant->id]);
        $page = $this->actingAs($user)->get($edit)->assertOk()->assertSee('data-pack-suggestions', false);
        $codes = $page->viewData('packSuggestions')[$variant->pharmaceutical_form_id];
        $choices = collect($page->viewData('packTemplates'))->whereIn('code', $codes)->values()->all();
        $this->assertSame(['Ampolla', 'Vial'], array_column($choices, 'label'));
        $url = route('purchases.catalog', ['warehouse' => $warehouse->id]);
        $pending = collect($this->getJson($url)->assertOk()->json('pending'))->firstWhere('id', 'config-'.$variant->id);
        $this->assertStringContainsString('Ampolla / Vial', $pending['text']);
        $this->assertSame($edit, $pending['edit']);
        $this->assertDatabaseCount('product_presentations', 0);

        app(VariantService::class)->save($variant->product, [
            'id' => $variant->id, 'name' => $variant->name,
            'pharmaceutical_form_id' => $variant->pharmaceutical_form_id,
            'components' => $variant->components->map->only(['ingredient', 'concentration_id', 'atq'])->all(),
            'base_id' => $choices[1]['unit'], 'purchase_id' => $choices[1]['unit'],
        ]);
        $catalog = $this->getJson($url)->assertOk();
        $this->assertNull(collect($catalog->json('pending'))->firstWhere('id', 'config-'.$variant->id));
        $pack = collect($catalog->json('options'))->firstWhere('variant', $variant->id);
        $this->assertSame('Vial', $pack['baseName']);
        $this->assertSame(1, $pack['factor']);
        $this->assertNull($pack['salePrice']);
        foreach (['product-presentations.view', 'product-presentations.update'] as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission));
        }
        $this->getJson(route('datatables.product-presentations'))->assertOk()->assertJsonPath('recordsTotal', 15);
        $this->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->putJson(route('product-presentations.update', $choices[1]['id']), [
                'name' => 'Vial clínico', 'measurement_unit_id' => $choices[1]['unit'],
                'units_per_package' => 1, 'is_active' => false,
            ])->assertOk();
        $options = app(MedicinePackSuggestions::class)->forCompany($company->id);
        $this->assertSame(['Ampolla'], array_column($options[$variant->pharmaceutical_form_id], 'label'));
        $this->assertContains($pack, $this->getJson($url)->assertOk()->json('options'));
        $this->assertDatabaseCount('inventory_movements', 0);
    }
}
