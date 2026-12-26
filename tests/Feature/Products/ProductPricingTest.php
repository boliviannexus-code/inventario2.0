<?php

namespace Tests\Feature\Products;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\MeasurementUnit;
use App\Models\Manufacturer;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\PriceCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ProductPricingTest extends TestCase
{
    use RefreshDatabase;

    private function setupForm(): array
    {
        $company = Company::factory()->create();
        $user = User::factory()->for($company)->create();
        foreach (['products.create', 'products.update', 'products.view', 'purchases.create', 'pos.access'] as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission));
        }
        $this->actingAs($user);
        foreach (['und', 'bl', 'cj'] as $abbr) {
            $units[$abbr] = MeasurementUnit::factory()->for($company)->create(['abbreviation' => $abbr, 'type' => $abbr === 'und' ? 'Cantidad' : 'Empaque']);
        }

        return ['name' => 'Producto', 'category_id' => Category::factory()->for($company)->create()->id,
            'product_type_id' => ProductType::whereCompanyId($company->id)->whereCode('STANDARD')->sole()->id,
            'variant' => ['base_id' => $units['und']->id, 'price' => '2.50', 'barcode' => '000123', 'purchase_id' => $units['cj']->id,
                'fractional' => 1, 'box' => 100, 'blister' => 10, 'box_price' => '230.00', 'codes' => ['box' => '488, 489'],
                'prices' => [['kind' => 'box', 'name' => 'Mayorista', 'price' => 220]]]];
    }

    public function test_weighted_margin_requires_review_and_is_scoped_to_the_selected_variant_and_pack(): void
    {
        $form = $this->setupForm();
        $company = auth()->user()->company;
        $warehouse = Warehouse::factory()->for(Branch::factory()->for($company)->create())->create();
        $form['variant']['name'] = 'Limón';
        $form['extras'] = [['name' => 'Fresa', 'price' => '3.50']];
        $this->post(route('products.store'), $form)->assertSessionHasNoErrors();
        $product = Product::sole();
        $packs = $product->variants->firstWhere('name', 'Limón')->packs->keyBy('kind');
        $other = $product->variants->firstWhere('name', 'Fresa')->packs->firstWhere('kind', 'base');
        $manufacturer = Manufacturer::create(['company_id' => $company->id, 'name' => 'Laboratorio Prueba', 'active' => true]);
        $other->variant->update(['commercial_name' => 'Marca Especial', 'manufacturer_id' => $manufacturer->id]);
        $this->get(route('prices.index', ['q' => 'Marca Especial']))->assertOk()->assertSee('Marca Especial')->assertSee('Ver precios');
        $this->get(route('prices.index', ['q' => 'Laboratorio Prueba']))->assertOk()->assertSee('Marca Especial');
        $this->get(route('prices.index', ['product_id' => $product->id, 'variant_id' => $other->product_variant_id]))
            ->assertRedirect(route('prices.show', ['product' => $product->id, 'variant_id' => $other->product_variant_id]));
        $this->get(route('prices.show', ['product' => $product->id, 'variant_id' => $other->product_variant_id]))
            ->assertOk()->assertSee('Marca Especial')->assertDontSee('Limón');
        $url = route('prices.calculate', $product);
        $settings = ['pack_id' => $packs['base']->id, 'percentage' => '20'];
        $preview = ['action' => 'preview'] + $settings;
        $this->postJson($url, $preview)->assertJsonValidationErrors('cost');
        $supplier = Supplier::factory()->for($company)->create();
        $receive = function ($pack, $qty, $cost) use ($warehouse, $supplier, $product) {
            $this->post(route('purchases.store'), [
                'warehouse_id' => $warehouse->id, 'purchase_date' => today()->toDateString(), 'supplier_id' => $supplier->id,
                'items' => [['product_id' => $product->id, 'presentation_id' => $pack->presentation_id,
                    'package_quantity' => $qty, 'unit_price' => $cost]],
            ])->assertSessionHasNoErrors();
        };
        $receive($packs['box'], 1, 50);
        $old = $this->postJson($url, $preview)->assertOk()->json('version');
        $receive($packs['box'], 3, 90);
        $receive($other, 2, 5);
        $this->get(route('prices.index', ['q' => 'Limón']))->assertOk()->assertSee('Ver precios')->assertDontSee('Calcular precio');
        $this->get(route('prices.show', $product))->assertOk()->assertSee('Calcular precio')->assertSee('Laboratorio Prueba');
        $this->postJson($url, ['action' => 'apply', 'version' => $old] + $settings)->assertJsonValidationErrors('version');
        $this->postJson($url, ['percentage' => '100'] + $preview)->assertJsonValidationErrors('percentage');
        $this->postJson($url, ['pack_id' => $packs['box']->id] + $preview)->assertOk()->assertJsonPath('sale_price', '100.00');
        $version = $this->postJson($url, $preview)->assertOk()->assertJsonPath('sale_price', '1.00')->json('version');
        $this->assertEquals(2.50, $packs['base']->refresh()->sale_price);
        $this->assertDatabaseCount('product_price_changes', 0);
        $this->postJson($url, ['action' => 'apply', 'version' => $version] + $settings)->assertOk();
        $this->assertEquals(1, $packs['base']->refresh()->sale_price);
        $this->assertEquals(230, $packs['box']->refresh()->sale_price);
        $this->assertEquals(3.50, $other->refresh()->sale_price);
        $this->assertDatabaseCount('product_price_changes', 1);
        $this->assertDatabaseHas('product_price_changes', ['rounding_step' => '0.10', 'rounding_mode' => 'up']);
        $this->get(route('prices.show', $product))->assertOk()->assertSee('Últimos cambios')->assertDontSee('rounding_step')->assertDontSee('rounding_mode');
    }

    public function test_rounding_uses_the_full_cost_before_converting_to_steps(): void
    {
        $calculator = new PriceCalculator;
        foreach (['24.48' => '10.20', '24.49' => '10.30', '24.60' => '10.30'] as $amount => $expected) {
            $quote = $calculator->calculate($amount, '3', 1, ['percentage' => '20']);
            $this->assertSame($expected, $quote['sale_price']);
        }
    }
}
