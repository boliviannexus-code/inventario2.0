<?php

namespace Tests\Feature\Products;

use App\Models\Company;
use App\Models\Country;
use App\Models\Branch;
use App\Models\Warehouse;
use App\Models\PointOfSale;
use App\Models\CashRegister;
use App\Models\MeasurementUnit;
use App\Models\InventoryStock;
use App\Models\Manufacturer;
use App\Models\PharmaceuticalForm;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CompanyService;
use App\Services\LinameProductImporter;
use App\Services\MedicineGrouping;
use App\Services\VariantService;
use Database\Seeders\CategorySeeder;
use Database\Seeders\LinameProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Tests\Feature\Pos\Concerns\PostsAsCashier;

class LinameProductImporterTest extends TestCase
{
    use RefreshDatabase, PostsAsCashier;

    public function test_empty_company_can_load_its_own_catalog_once_from_products(): void
    {
        $company = app(CompanyService::class)->create(['name' => 'Farmacia nueva']);
        $other = Company::factory()->create();
        $user = User::factory()->for($company)->create();
        $user->givePermissionTo(Permission::findOrCreate('products.view'));
        $url = route('products.liname.import');
        $this->actingAs($user)->get(route('products.index'))->assertOk()->assertDontSee('Cargar catálogo LINAME');
        $this->post($url, ['company_id' => $company->id])->assertForbidden();

        $user->givePermissionTo(Permission::findOrCreate('products.create'));
        $this->get(route('products.index'))->assertOk()->assertSee('Cargar catálogo LINAME')->assertDontSee($other->name);
        $this->post($url, ['company_id' => $other->id])->assertNotFound();
        $this->post($url, ['company_id' => $company->id])->assertRedirect(route('products.index'))->assertSessionHas('success');
        $this->assertSame(545, $company->products()->count());
        $this->assertSame(782, ProductVariant::whereCompanyId($company->id)->count());
        $this->assertFalse($other->products()->exists());
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->get(route('products.index'))->assertOk()->assertDontSee('Cargar catálogo LINAME');
        $this->post($url, ['company_id' => $company->id])->assertSessionHas('liname_error');
        $this->assertSame(545, $company->products()->count());
    }

    public function test_import_preserves_the_source_and_does_not_overwrite_edits_or_create_stock(): void
    {
        $company = Company::factory()->create();
        $this->seed(CategorySeeder::class);
        PharmaceuticalForm::whereCompanyId($company->id)->whereName('Comprimido dispersadle')->sole()->delete();
        $this->seed(LinameProductSeeder::class);
        $this->assertSame('Comprimido dispersable', ProductVariant::whereLinameCode('J0427')->sole()->form->name);
        $this->assertDatabaseCount('products', 545);
        $this->assertDatabaseCount('product_variants', 782);
        $this->assertDatabaseCount('variant_components', 782);
        $this->assertDatabaseCount('product_presentations', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertSame(545, ProductVariant::where('is_default', true)->count());
        $this->assertSame(782, ProductVariant::whereCompanyId($company->id)->whereRotation('FEFO')->whereBatch(true)->whereExpiration(true)->count());
        $this->assertFalse(ProductVariant::sellable()->exists());
        $medicine = ProductVariant::whereLinameCode('N0208')->sole();
        $this->assertSame('Genérico', $medicine->manufacturer->name);
        $this->assertSame($company->id, $medicine->manufacturer->company_id);
        $this->assertNull($medicine->manufacturer->country_id);
        $this->assertSame($medicine->components->sole()->ingredient, $medicine->commercial_name);
        $this->assertSame('Analgésicos', $medicine->product->category->name);
        $this->assertSame('Comprimido', $medicine->form->name);
        $this->assertSame('500 mg', $medicine->components->sole()->concentration->name);
        $this->assertSame('N02BE01', $medicine->components->sole()->atq);
        $this->assertCount(6, $medicine->product->variants);
        $this->assertTrue(ProductVariant::whereLinameCode('□0601')->exists());
        $medicine->update(['sku' => 'EDITADO']);
        $other = Company::factory()->create();
        $this->assertSame(['products' => 0, 'variants' => 0], app(LinameProductImporter::class)->import($company->id));
        $this->assertFalse(Product::whereCompanyId($other->id)->exists());
        $this->assertSame('EDITADO', $medicine->refresh()->sku);

        $user = User::factory()->for($company)->create();
        foreach (['products.view', 'products.update'] as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission));
        }
        $this->actingAs($user)->get(route('products.show', $medicine->product))
            ->assertRedirect(route('products.edit', ['product' => $medicine->product, 'step' => 1]));
        $this->withHeader('X-Requested-With', 'XMLHttpRequest')->get(route('products.show', $medicine->product))->assertOk()->assertSee('N0208');
        $this->get(route('products.edit', [$medicine->product, 'variant' => $medicine->id]))->assertOk()->assertSee('N0208');
        $page = $this->get(route('products.edit', [$medicine->product, 'variant' => $medicine->id]));
        $page->assertSee('data-liname-locked="1"', false)->assertDontSee('Los datos guardados difieren')
            ->assertDontSee('La composición y la forma farmacéutica de esta formulación LINAME están bloqueadas.')
            ->assertDontSee('Precio referencial')->assertDontSee('ATQ N02BE01');
        $formId = $medicine->pharmaceutical_form_id;
        $original = $medicine->components->sole()->only(['ingredient', 'concentration_id', 'atq']);
        $differentForm = PharmaceuticalForm::whereCompanyId($company->id)->where('id', '!=', $formId)->firstOrFail();
        app(VariantService::class)->save($medicine->product, [
            'id' => $medicine->id, 'name' => 'Nombre editable', 'pharmaceutical_form_id' => $differentForm->id,
            'components' => [['ingredient' => 'Otro', 'concentration_id' => $original['concentration_id'], 'atq' => 'OTRO']],
        ]);
        $this->assertSame('Nombre editable', $medicine->refresh()->name);
        $this->assertSame($formId, $medicine->pharmaceutical_form_id);
        $this->assertSame($original, $medicine->components()->sole()->only(['ingredient', 'concentration_id', 'atq']));
        $medicine->components()->update(['ingredient' => 'Modificado antes del bloqueo']);
        $this->get(route('products.edit', [$medicine->product, 'variant' => $medicine->id]))->assertOk()->assertSee('Los datos guardados difieren');
        $this->getJson(route('datatables.products', ['columns' => [['data' => 'liname', 'name' => 'liname', 'searchable' => 'true']], 'search' => ['value' => 'N0208']]))
            ->assertOk()->assertJsonMissingPath('error')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $medicine->product_id);
    }
    public function test_commercial_products_share_and_protect_a_liname_formulation(): void
    {
        $company = app(CompanyService::class)->create(['name' => 'Farmacia']);
        $user = User::factory()->for($company)->create();
        foreach (['products.create', 'products.update', 'products.view', 'purchases.create', 'pos.access'] as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission));
        }
        app(LinameProductImporter::class)->import($company->id);
        $source = ProductVariant::whereCompanyId($company->id)->whereLinameCode('N0208')->sole();
        $formulation = $source->medicine_formulation_id;
        $this->assertNotNull($formulation);
        $country = Country::firstOrFail();
        $laboratoryA = Manufacturer::create(['company_id' => $company->id, 'country_id' => $country->id, 'name' => 'Laboratorio A', 'active' => true]);
        $laboratoryB = Manufacturer::create(['company_id' => $company->id, 'country_id' => $country->id, 'name' => 'Laboratorio B', 'active' => true]);
        $baseUnit = MeasurementUnit::whereCompanyId($company->id)->where('abbreviation', 'und')->firstOrFail();
        $data = [
            'manufacturer_id' => $laboratoryA->id, 'name' => 'Marca comercial', 'product_type_id' => $source->product->product_type_id,
            'category_id' => $source->product->category_id, 'continue_step' => 3,
            'variant' => ['name' => 'Principal', 'medicine_formulation_id' => $formulation, 'base_id' => $baseUnit->id,
                'purchase_id' => $baseUnit->id, 'price' => 2, 'dispensing' => 'Venta libre',
                'components' => [['ingredient' => 'Falso']], 'pharmaceutical_form_id' => null],
        ];
        $response = $this->actingAs($user)->post(route('products.store'), $data)->assertSessionHasNoErrors();
        $commercial = Product::where('company_id', $company->id)->whereName('Marca comercial')->sole();
        $variant = $commercial->variants()->sole();
        $response->assertRedirect(route('products.edit', ['product' => $commercial->id, 'variant' => $variant->id, 'step' => 3]));
        $this->assertSame($formulation, $variant->medicine_formulation_id);
        $this->assertNull($variant->liname_code);
        $this->assertSame($source->pharmaceutical_form_id, $variant->pharmaceutical_form_id);
        $this->assertSame($source->components()->sole()->ingredient, $variant->components()->sole()->ingredient);
        $second = $data;
        $second['name'] = 'Otra marca';
        $second['manufacturer_id'] = $laboratoryB->id;
        $this->post(route('products.store'), $second)->assertSessionHasNoErrors();
        $otherProduct = Product::where('company_id', $company->id)->whereName('Otra marca')->sole();
        $this->assertSame($formulation, $otherProduct->variants()->sole()->medicine_formulation_id);
        $this->assertNotSame($commercial->manufacturer_id, $otherProduct->manufacturer_id);
        $branch = Branch::factory()->for($company)->create();
        $warehouse = Warehouse::factory()->for($branch)->create();
        $pos = PointOfSale::factory()->for($branch)->create(['warehouse_id' => $warehouse->id]);
        $pos->users()->sync([$user->id]);
        CashRegister::factory()->create(['point_of_sale_id' => $pos->id, 'branch_id' => $branch->id, 'user_id' => $user->id, 'status' => 'open']);
        foreach ([[$commercial, $laboratoryA, 2], [$otherProduct, $laboratoryB, 3]] as [$itemProduct, $lab, $quantity]) {
            $pack = $itemProduct->variants()->sole()->packs()->where('kind', 'base')->sole();
            $this->post(route('purchases.store'), ['warehouse_id' => $warehouse->id, 'manufacturer_id' => $lab->id,
                'purchase_date' => today()->toDateString(), 'items' => [['product_id' => $itemProduct->id,
                    'presentation_id' => $pack->presentation_id, 'package_quantity' => $quantity, 'unit_price' => 1,
                    'batch_number' => 'LOTE', 'expires_on' => today()->addYear()->toDateString()]]])->assertSessionHasNoErrors();
        }
        $presentation = $variant->packs()->where('kind', 'base')->sole()->presentation_id;
        $this->postAsCashier(route('pos.sales.store'), ['items' => [['product_id' => $commercial->id,
            'presentation_id' => $presentation, 'package_quantity' => 1, 'unit_price' => 2]]])->assertSessionHasNoErrors();
        $this->assertSame(1, (int) InventoryStock::where('product_id', $commercial->id)->sum('quantity'));
        $this->assertSame(3, (int) InventoryStock::where('product_id', $otherProduct->id)->sum('quantity'));

        $ambiguous = Product::factory()->for($company)->create(['product_type_id' => $source->product->product_type_id]);
        $ambiguousVariant = $ambiguous->variants()->create(['company_id' => $company->id, 'name' => 'Principal', 'sku' => 'AMBIGUO',
            'is_default' => true, 'pharmaceutical_form_id' => $source->pharmaceutical_form_id]);
        $ambiguousVariant->components()->create(['ingredient' => $source->components()->sole()->ingredient,
            'concentration_id' => $source->components()->sole()->concentration_id, 'atq' => 'DIFERENTE']);
        app(MedicineGrouping::class)->sync($ambiguousVariant);
        $this->assertNull($ambiguousVariant->refresh()->medicine_formulation_id);
        $this->get(route('products.edit', ['product' => $commercial, 'variant' => $variant->id]))
            ->assertOk()->assertSee('N0208')->assertSee('data-liname-locked="1"', false);
        app(VariantService::class)->save($commercial, ['id' => $variant->id, 'name' => 'Principal',
            'base_id' => $baseUnit->id, 'purchase_id' => $baseUnit->id, 'price' => 2, 'dispensing' => 'Venta libre',
            'components' => [['ingredient' => 'Modificado']], 'pharmaceutical_form_id' => null]);
        $this->assertSame($source->components()->sole()->ingredient, $variant->components()->sole()->ingredient);
        $this->assertDatabaseCount('inventory_movements', 3);
    }

}
