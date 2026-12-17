<?php

namespace Tests\Feature\Products;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Company;
use App\Models\Concentration;
use App\Models\InventoryStock;
use App\Models\MeasurementUnit;
use App\Models\PharmaceuticalForm;
use App\Models\PointOfSale;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductType;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\VariantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ProductRegistrationTest extends TestCase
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

    public function test_registration_purchase_link_update_and_duplicate_rollback(): void
    {
        $data = $this->setupForm();
        $company = auth()->user()->company;
        $branch = Branch::factory()->for($company)->create();
        $warehouse = Warehouse::factory()->for($branch)->create();
        $location = $warehouse->locations()->create(['name' => 'A', 'levels' => 1]);
        $data['variant']['branches'] = [['branch_id' => $branch->id, 'warehouse_location_id' => $location->id, 'minimum' => 2]];
        $this->post(route('products.store'), $data + ['income' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $product = Product::sole();
        $variant = $product->variants()->sole();
        $this->assertTrue((bool) $variant->ready);
        $this->assertSame(2, $variant->settings()->sole()->minimum);
        $this->assertEqualsCanonicalizing([1, 10, 100], $variant->packs->pluck('units_per_package')->all());
        $this->assertEquals(25, $variant->packs->firstWhere('kind', 'blister')->sale_price);
        $box = $variant->packs->firstWhere('kind', 'box');
        $this->assertEquals(230, $box->sale_price);
        $this->assertEquals(220, $box->prices()->sole()->price);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->get(route('purchases.create', ['product_id' => $product->id, 'presentation_id' => $box->presentation_id]))->assertOk()->assertSee('Producto');
        $this->get(route('products.edit', $product))->assertOk()->assertDontSee('Configuración avanzada')->assertDontSee('Mayorista');
        $basic = $data;
        unset($basic['variant']['prices'], $basic['variant']['codes']);
        $basic['variant']['barcode'] = '000124';
        $this->put(route('products.update', $product), $basic)->assertSessionHasNoErrors();
        $this->assertEquals(220, $box->prices()->sole()->price);
        $this->assertDatabaseHas('product_barcodes', ['code' => '000124']);
        $this->assertSame(['488', '489'], $box->codes()->pluck('code')->all());
        $this->getJson(route('products.lookup', ['code' => '489']))->assertJsonPath('duplicate', 'Producto');
        $this->put(route('products.update', $product), $data)->assertSessionHasNoErrors();
        $this->postJson(route('products.store'), $data)->assertUnprocessable();
        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('product_barcodes', 3);
        $data['variant'] = ['new' => 1, 'name' => 'Otra', 'price' => 3, 'base_id' => $data['variant']['base_id']];
        $this->put(route('products.update', $product), $data)->assertSessionHasNoErrors();
        $this->assertCount(2, $product->variants);
        $this->get(route('products.show', $product))->assertOk()->assertSee('Otra');
    }

    public function test_medicine_accepts_optional_registration_and_blocks_an_expired_date(): void
    {
        $data = $this->setupForm();
        $company = auth()->user()->company_id;
        $data['product_type_id'] = ProductType::whereCompanyId($company)->whereCode('MEDICINE')->sole()->id;
        $data['variant'] += ['batch' => 0, 'expiration' => 0, 'dispensing' => 'Con receta', 'components' => [
            ['ingredient' => 'A', 'concentration_id' => Concentration::whereCompanyId($company)->firstOrFail()->id]],
            'pharmaceutical_form_id' => PharmaceuticalForm::whereCompanyId($company)->firstOrFail()->id,
            'registration' => 'XYZ', 'valid_until' => today()->addDay()->toDateString()];
        $this->post(route('products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::sole();
        $variant = $product->variants()->sole();
        $this->assertSame('FEFO', $variant->rotation);
        $this->assertTrue((bool) $variant->batch);
        $this->assertTrue($product->variants()->sellable()->exists());
        $this->get(route('products.edit', $product))->assertOk()
            ->assertSee('<select name="variant[dispensing]"', false)
            ->assertSee('Registro sanitario (opcional)')
            ->assertDontSee('variant[verified]', false);
        unset($data['variant']['registration'], $data['variant']['valid_until']);
        $data['variant']['price'] = '4.00';
        $this->put(route('products.update', $product), $data)->assertSessionHasNoErrors();
        $this->assertTrue($product->variants()->sellable()->exists());
        $this->travel(2)->days();
        $this->assertFalse($product->variants()->sellable()->exists());
    }

    public function test_foreign_units_and_restricted_fractionation_are_rejected(): void
    {
        $data = $this->setupForm();
        $data['variant']['base_id'] = MeasurementUnit::factory()->create()->id;
        $this->postJson(route('products.store'), $data)->assertUnprocessable();
        $data['product_type_id'] = ProductType::whereCompanyId(auth()->user()->company_id)->whereCode('SERVICE')->sole()->id;
        $data['variant'] = ['price' => 5, 'fractional' => 1];
        $this->postJson(route('products.store'), $data)->assertUnprocessable();
        $this->assertDatabaseCount('products', 0);
        unset($data['variant']['fractional']);
        $this->post(route('products.store'), $data)->assertSessionHasNoErrors();
        $this->assertTrue(Product::sole()->variants()->sellable()->exists());
    }

    public function test_fractional_pos_opens_only_required_packs_and_rolls_back_overselling(): void
    {
        $form = $this->setupForm();
        $user = auth()->user();
        $company = $user->company_id;
        $branch = Branch::factory()->create(['company_id' => $company]);
        $warehouse = Warehouse::factory()->for($branch)->create();
        $pos = PointOfSale::factory()->for($branch)->create(['warehouse_id' => $warehouse->id]);
        $pos->users()->sync([$user->id]);
        CashRegister::factory()->create(['point_of_sale_id' => $pos->id, 'branch_id' => $branch->id, 'user_id' => $user->id, 'status' => 'open']);
        $form['product_type_id'] = ProductType::whereCompanyId($company)->whereCode('MEDICINE')->sole()->id;
        $form['variant'] += ['dispensing' => 'Con receta', 'components' => [['ingredient' => 'A', 'concentration_id' => Concentration::whereCompanyId($company)->firstOrFail()->id]], 'pharmaceutical_form_id' => PharmaceuticalForm::whereCompanyId($company)->firstOrFail()->id];
        $this->post(route('products.store'), $form)->assertSessionHasNoErrors();
        $product = Product::sole();
        $packs = $product->packs->keyBy('kind');
        $item = ['product_id' => $product->id, 'presentation_id' => $packs['box']->presentation_id, 'package_quantity' => 1, 'unit_price' => 10];
        $purchase = ['warehouse_id' => $warehouse->id, 'purchase_date' => today()->toDateString(), 'items' => [$item]];
        $this->postJson(route('purchases.store'), $purchase)->assertJsonValidationErrors('items.0.batch_number');
        $purchase['items'][0] += ['batch_number' => 'L01', 'expires_on' => today()->addYear()->toDateString()];
        $this->post(route('purchases.store'), $purchase)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('purchase_details', ['batch_number' => 'L01', 'quantity' => 100]);
        $response = $this->get(route('pos.index'))->assertOk();
        $options = collect($response->viewData('stockAvailability')[$product->id]['presentations'])->keyBy('id');
        $base = $packs['base']->presentation_id;
        $blister = $packs['blister']->presentation_id;
        $lot = $options[$base]['lots'][0];
        $this->assertSame('L01', $lot['number']);
        $this->assertSame('General', $lot['location']);
        $this->assertSame(today()->addYear()->format('d/m/Y'), $lot['expiry']);
        $this->assertSame(100, $lot['available']);
        $this->assertEquals(100, $options[$base]['packages']);
        $this->assertEquals(10, $options[$blister]['packages']);
        $this->assertEquals(25, $options[$blister]['price']);
        $units = ['presentation_id' => $base, 'package_quantity' => 3, 'unit_price' => 2.5] + $item;
        $strip = ['presentation_id' => $blister, 'unit_price' => 25] + $item;
        $this->postJson(route('pos.sales.store'), ['items' => [$units, ['package_quantity' => 10] + $strip]])->assertJsonValidationErrors('items');
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->post(route('pos.sales.store'), ['items' => [$units, $strip]])->assertSessionHasNoErrors();
        $batch = ProductBatch::sole();
        $this->assertDatabaseHas('inventory_stock', ['product_batch_id' => $batch->id, 'presentation_id' => $base, 'quantity' => 7]);
        $this->assertDatabaseHas('inventory_stock', ['product_batch_id' => $batch->id, 'presentation_id' => $blister, 'quantity' => 80]);
        $this->assertDatabaseHas('sales', ['total' => 32.50]);
        $this->assertEquals(87, InventoryStock::sum('quantity'));
    }

    public function test_receiving_a_box_then_selling_a_blister_without_registration(): void
    {
        $form = $this->setupForm();
        $user = auth()->user();
        $company = $user->company_id;
        $user->givePermissionTo(Permission::findOrCreate('inventory.movements'));
        $branch = Branch::factory()->create(['company_id' => $company]);
        $warehouse = Warehouse::factory()->for($branch)->create();
        $pos = PointOfSale::factory()->for($branch)->create(['warehouse_id' => $warehouse->id]);
        $pos->users()->sync([$user->id]);
        CashRegister::factory()->create(['point_of_sale_id' => $pos->id, 'branch_id' => $branch->id, 'user_id' => $user->id, 'status' => 'open']);
        $form['product_type_id'] = ProductType::whereCompanyId($company)->whereCode('MEDICINE')->sole()->id;
        $this->post(route('products.store'), $form)->assertSessionHasNoErrors();
        $product = Product::sole();
        $packs = $product->packs->keyBy('kind');
        $item = ['product_id' => $product->id, 'presentation_id' => $packs['box']->presentation_id, 'package_quantity' => 1, 'unit_price' => 10];
        $purchase = ['warehouse_id' => $warehouse->id, 'purchase_date' => today()->toDateString(), 'items' => [$item]];
        $this->postJson(route('purchases.store'), $purchase)->assertJsonValidationErrors('items.0.batch_number');
        $purchase['items'][0] += ['batch_number' => 'L01', 'expires_on' => today()->addYear()->toDateString()];
        $this->post(route('purchases.store'), $purchase)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('purchase_details', ['batch_number' => 'L01', 'quantity' => 100]);
        $this->post(route('inventory.defragment.store'), $item + ['warehouse_id' => $warehouse->id, 'destination' => 'blister'])->assertSessionHasNoErrors();
        $item['presentation_id'] = $packs['blister']->presentation_id;
        $this->assertDatabaseHas('inventory_movements', ['presentation_id' => $item['presentation_id'], 'package_quantity' => 10]);
        $this->postJson(route('pos.sales.store'), ['items' => [$item]])->assertJsonValidationErrors('items.0.product_id');
        $form['variant'] += ['dispensing' => 'Con receta', 'components' => [
            ['ingredient' => 'A', 'concentration_id' => Concentration::whereCompanyId($company)->firstOrFail()->id]],
            'pharmaceutical_form_id' => PharmaceuticalForm::whereCompanyId($company)->firstOrFail()->id];
        $this->put(route('products.update', $product), $form)->assertSessionHasNoErrors();
        $this->get(route('pos.index'))->assertOk()->assertSee($product->name);
        $this->post(route('pos.sales.store'), ['items' => [$item]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sale_details', ['presentation_id' => $item['presentation_id'], 'quantity' => 10]);
    }

    public function test_barcodes_are_private_to_the_company_and_master_data_is_reusable(): void
    {
        $form = $this->setupForm();
        $this->post(route('products.store'), $form)->assertSessionHasNoErrors();
        $second = $this->setupForm();
        $this->getJson(route('products.lookup', ['code' => '000123']))->assertExactJson([]);
        $this->post(route('products.store'), $second)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('products', 2);
        $master = Product::factory()->create(['company_id' => null, 'name' => 'Referencia global', 'active' => true,
            'category_id' => Category::factory()->create(['company_id' => null])->id, 'product_type_id' => null]);
        app(VariantService::class)->save($master, ['barcode' => 'GLOBAL-01', 'price' => 25]);
        $this->getJson(route('products.lookup', ['code' => 'GLOBAL-01']))->assertOk()
            ->assertJsonPath('name', 'Referencia global')->assertJsonMissingPath('price');
    }
}
