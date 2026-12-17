<?php

namespace Tests\Feature\Products;

use App\Models\Category;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ProductMeasurementUnitTest extends TestCase
{
    use RefreshDatabase;

    public function test_general_product_does_not_store_unit_or_prices_from_old_requests(): void
    {
        $user = User::factory()->for(\App\Models\Company::factory())->create();
        $permissions = ['products.view', 'products.create'];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission);
        }

        $user->givePermissionTo($permissions);

        $category = Category::factory()->recycle($user->company)->create();
        $unit = MeasurementUnit::factory()->recycle($user->company)->create([
            'name' => 'Caja',
            'abbreviation' => 'cja',
        ]);

        $this
            ->actingAs($user)
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->postJson(route('products.store'), [
                'name' => 'Producto por caja',
                'barcode' => '9998887776661',
                'category_id' => $category->id,
                'measurement_unit_id' => $unit->id,
                'description' => 'Producto vendido por caja.',
                'purchase_price' => 10,
                'sale_price' => 15,
                'minimum_stock' => 2,
                'is_active' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('success', true);

        $product = Product::sole();
        $this->assertSame('Producto por caja', $product->name);
        $this->assertNull($product->legacyDetail);
        $this->getJson(route('api.v1.products.show', $product))->assertOk()
            ->assertJsonMissingPath('data.measurement_unit_id')
            ->assertJsonMissingPath('data.purchase_price')
            ->assertJsonMissingPath('data.barcode');
    }
}
