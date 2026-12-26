<?php

namespace Tests\Feature\Products;

use App\Models\Category;
use App\Models\Company;
use App\Models\Country;
use App\Models\Manufacturer;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\ManufacturerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ManufacturerTest extends TestCase
{
    use RefreshDatabase;

    public function test_manufacturer_catalog_and_product_isolation(): void
    {

        $user = User::factory()->for(Company::factory())->create();
        $other = Company::factory()->create();
        $this->actingAs($user)->get(route('manufacturers.index'))->assertForbidden();
        foreach (['manufacturers.view', 'manufacturers.create', 'manufacturers.update', 'manufacturers.delete', 'products.view', 'products.create'] as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission));
        }
        $this->seed(ManufacturerSeeder::class);
        $labs = Manufacturer::whereCompanyId($user->company_id);
        $generic = (clone $labs)->whereName('Genérico')->sole();
        $this->assertNull($generic->country_id);
        $this->get(route('manufacturers.edit', $generic))->assertUnprocessable();
        $this->deleteJson(route('manufacturers.destroy', $generic))->assertUnprocessable();
        $bayer = (clone $labs)->whereName('BAYER AG')->sole();
        $this->assertSame('DE', $bayer->country->code);
        $local = (clone $labs)->where('name', 'like', '%ASOMETRA MOJOCOYA%')->sole();
        $local->update(['name' => 'ASOMETRA MOJOCOYA']);
        $bayer->update(['active' => false, 'website' => 'https://example.org']);
        $this->seed(ManufacturerSeeder::class);
        $this->assertFalse($bayer->refresh()->active);
        $this->assertSame('https://example.org', $bayer->website);
        $this->assertSame(156, (clone $labs)->whereHas('country', fn ($country) => $country->whereCode('BO'))->count());
        $this->assertSame(39, (clone $labs)->distinct()->count('country_id'));
        $this->get(route('manufacturers.index'))->assertOk()->assertSee('Sitio web');
        $this->get(route('manufacturers.create'))->assertOk()->assertSee('Bolivia');
        $this->getJson(route('datatables.manufacturers'))->assertJsonMissingPath('error')->assertJsonPath('recordsTotal', 508)->assertJsonStructure(['data' => [['country_name']]]);
        $this->assertDatabaseCount('countries', 249);
        $this->postJson(route('manufacturers.store'), ['name' => 'Prueba', 'country_id' => -1, 'website' => 'invalid'])->assertJsonValidationErrors(['country_id', 'website']);
        $input = ['name' => 'Laboratorio local', 'country_id' => Country::whereCode('BO')->sole()->id, 'website' => 'https://example.org'];
        $this->post(route('manufacturers.store'), $input)->assertSessionHasNoErrors();
        $manufacturer = Manufacturer::whereName('Laboratorio local')->sole();
        $this->get(route('manufacturers.show', $manufacturer))->assertOk()->assertSee($input['website']);
        $this->postJson(route('manufacturers.store'), $input)->assertJsonValidationErrors('name');
        $this->get(route('products.create'))->assertOk()->assertSee('Laboratorio local');
        $payload = [
            'name' => 'Champú', 'purchase_price' => 1, 'sale_price' => 2, 'minimum_stock' => 0,
            'category_id' => Category::factory()->for($user->company)->create()->id,
            'measurement_unit_id' => MeasurementUnit::factory()->for($user->company)->create()->id,
        ];
        $foreign = Manufacturer::whereCompanyId($other->id)->firstOrFail();
        $this->get(route('manufacturers.edit', $foreign))->assertNotFound();
        $this->postJson(route('products.store'), $payload + ['manufacturer_id' => $foreign->id])->assertJsonValidationErrors('manufacturer_id');
        $this->post(route('products.store'), $payload + ['manufacturer_id' => $manufacturer->id])->assertSessionHasNoErrors();
        $this->getJson(route('api.v1.products.show', Product::sole()))->assertJsonPath('data.manufacturer.name', 'Laboratorio local');
        $this->deleteJson(route('manufacturers.destroy', $manufacturer))->assertUnprocessable();
        $this->put(route('manufacturers.update', $manufacturer), $input + ['active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($manufacturer->refresh()->active);
        $this->postJson(route('products.store'), $payload + ['manufacturer_id' => $manufacturer->id])->assertJsonValidationErrors('manufacturer_id');
    }
}
