<?php

namespace Tests\Feature\Products;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\BrandSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class BrandTest extends TestCase
{
    use RefreshDatabase;

    public function test_brand_catalog_uploads_and_product_isolation(): void
    {
        Storage::fake('public');
        $user = User::factory()->for(Company::factory())->create();
        $other = Company::factory()->create();
        $this->actingAs($user)->get(route('brands.index'))->assertForbidden();
        foreach (['brands.view', 'brands.create', 'brands.update', 'brands.delete', 'products.view', 'products.create'] as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission));
        }
        $this->seed(BrandSeeder::class);
        $this->seed(BrandSeeder::class);
        $this->get(route('brands.index'))->assertOk()->assertSee('Logo');
        $this->get(route('brands.create'))->assertOk()->assertSee('Descripción');
        $this->getJson(route('datatables.brands'))->assertJsonMissingPath('error')->assertJsonPath('recordsTotal', 147);
        $this->post(route('brands.store'), [
            'name' => 'Marca local', 'description' => 'Prueba', 'logo' => UploadedFile::fake()->image('marca.png'),
        ])->assertSessionHasNoErrors();
        $brand = Brand::whereName('Marca local')->sole();
        $path = $brand->logo;
        Storage::disk('public')->assertExists($path);
        $this->get(route('brands.show', $brand))->assertOk()->assertSee($brand->logo_url);
        $this->get(route('products.create'))->assertOk()->assertDontSee('name="brand_id"', false)->assertDontSee('Marca local');
        $payload = [
            'name' => 'Champú', 'purchase_price' => 1, 'sale_price' => 2, 'minimum_stock' => 0,
            'category_id' => Category::factory()->for($user->company)->create()->id,
            'measurement_unit_id' => MeasurementUnit::factory()->for($user->company)->create()->id,
        ];
        $foreign = Brand::whereCompanyId($other->id)->firstOrFail();
        $this->get(route('brands.edit', $foreign))->assertNotFound();
        $this->postJson(route('products.store'), $payload + ['brand_id' => $foreign->id])->assertJsonValidationErrors('brand_id');
        $this->post(route('products.store'), $payload + ['brand_id' => $brand->id])->assertSessionHasNoErrors();
        $this->getJson(route('api.v1.products.show', Product::sole()))->assertJsonPath('data.brand.name', 'Marca local');
        $this->deleteJson(route('brands.destroy', $brand))->assertUnprocessable();
        $this->put(route('brands.update', $brand), ['name' => 'Marca local', 'remove_logo' => 1, 'active' => 0])->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($path);
        $this->assertNull($brand->refresh()->logo);
        $this->postJson(route('products.store'), $payload + ['brand_id' => $brand->id])->assertJsonValidationErrors('brand_id');
    }
}
