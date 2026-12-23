<?php

namespace Tests\Feature\Products;

use App\Models\Company;
use App\Models\PharmaceuticalForm;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CompanyService;
use App\Services\LinameProductImporter;
use App\Services\VariantService;
use Database\Seeders\CategorySeeder;
use Database\Seeders\LinameProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class LinameProductImporterTest extends TestCase
{
    use RefreshDatabase;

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
        $this->actingAs($user)->get(route('products.show', $medicine->product))->assertOk()->assertSee('N0208');
        $this->get(route('products.edit', [$medicine->product, 'variant' => $medicine->id]))->assertOk()->assertSee('N0208');
        $page = $this->get(route('products.edit', [$medicine->product, 'variant' => $medicine->id]));
        $page->assertSee('data-liname-locked="1"', false)->assertDontSee('Los datos guardados difieren');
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
}
