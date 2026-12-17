<?php

namespace Tests\Feature\Purchases;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Company;
use App\Models\InventoryMovement;
use App\Models\InventoryStock;
use App\Models\PointOfSale;
use App\Models\Presentation;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class InventoryEntryTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private array $data;

    protected function setUp(): void
    {
        parent::setUp();
        $company = Company::factory()->create();
        $user = User::factory()->for($company)->create();
        foreach (['purchases.create', 'purchases.view', 'purchases.void', 'pos.access'] as $ability) {
            $user->givePermissionTo(Permission::findOrCreate($ability));
        }
        $this->actingAs($user);
        $branch = Branch::factory()->for($company)->create();
        $this->warehouse = Warehouse::factory()->for($branch)->create();
        $product = Product::factory()->for($company)->create();
        $unit = Presentation::factory()->for($company)->create(['units_per_package' => 100]);
        $this->data = ['entry_type' => 'purchase', 'entry_key' => Str::uuid()->toString(), 'warehouse_id' => $this->warehouse->id, 'supplier_id' => Supplier::factory()->for($company)->create()->id, 'purchase_date' => today()->toDateString(), 'items' => [['product_id' => $product->id, 'presentation_id' => $unit->id, 'package_quantity' => 4, 'unit_price' => '80.00']]];
    }

    private function lot(string $number, int $days = 20): array
    {
        return ['batch_number' => $number, 'expires_on' => today()->addDays($days)->toDateString()] + $this->data['items'][0];
    }

    private function submit(array $changes = [])
    {
        return $this->post(route('purchases.store'), $changes + $this->data);
    }

    public function test_draft_edit_delete_confirm_and_retry(): void
    {
        $this->submit(['action' => 'draft'])->assertSessionHasNoErrors();
        $draft = Purchase::sole();
        $this->get(route('purchases.edit', $draft))->assertOk();
        $this->assertDatabaseCount('inventory_stock', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->delete(route('purchases.destroy', $draft))->assertRedirect();
        $this->assertSoftDeleted($draft);
        $this->data['entry_key'] = Str::uuid()->toString();
        $this->submit(['action' => 'draft'])->assertSessionHasNoErrors();
        $this->data['items'][0]['package_quantity'] = 5;
        $this->submit()->assertSessionHasNoErrors();
        $this->submit()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertEquals(500, InventoryStock::sole()->quantity);
        $this->assertEquals(400, Purchase::sole()->total);
        $this->assertEquals(0.8, Purchase::sole()->details()->sole()->base_cost);
        $this->get(route('purchases.show', Purchase::sole()))->assertOk();
        $this->post(route('purchases.void', Purchase::sole()), ['void_reason' => 'Corrección'])->assertSessionHasNoErrors();
        $this->assertEquals(0, InventoryStock::sole()->quantity);
        $this->assertEquals(0, InventoryMovement::sum('inventory_value'));
    }

    public function test_repeated_lot_locations_month_and_valuation(): void
    {
        $rack = $this->warehouse->locations()->create(['name' => 'Estante 1', 'levels' => 1]);
        $item = ['expires_on' => today()->addMonthNoOverflow()->format('Y-m')] + $this->lot('000-X');
        $this->submit(['items' => [$item]])->assertSessionHasNoErrors();
        $this->submit(['entry_key' => Str::uuid()->toString(), 'items' => [['unit_price' => 100] + $item, ['warehouse_location_id' => $rack->id] + $item]])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('inventory_stock', 2);
        $this->assertEquals(800, InventoryStock::whereNull('warehouse_location_id')->sole()->quantity);
        $this->assertEquals(1200, InventoryStock::sum('quantity'));
        $this->assertEquals('000-X', ProductBatch::sole()->number);
        $this->assertEquals($item['expires_on'], ProductBatch::sole()->expiryLabel());
        $this->assertEqualsWithDelta(260 / 300, InventoryMovement::latest('id')->first()->average_cost, 0.000001);
        $this->get(route('purchases.expiries', ['location' => $rack->id]))->assertOk()->assertSee('000-X');
        $this->getJson(route('purchases.catalog', ['warehouse' => $this->warehouse->id]))->assertOk()->assertJsonPath('lots.0.number', '000-X');
    }

    public function test_conflict_and_expired_lot_roll_back_every_write(): void
    {
        foreach ([[$this->lot('A'), $this->lot('A', 30)], [$this->lot('B'), $this->lot('C', -5)]] as $items) {
            $this->submit(['items' => $items])->assertSessionHasErrors('items.1.expires_on');
            foreach (['purchases', 'product_batches', 'purchase_details', 'inventory_movements', 'inventory_stock'] as $table) {
                $this->assertDatabaseCount($table, 0);
            }
        }
    }

    public function test_company_and_document_validation(): void
    {
        $other = Warehouse::factory()->create();
        $this->getJson(route('purchases.catalog', ['warehouse' => $other->id]))->assertNotFound();
        $this->submit(['warehouse_id' => $other->id])->assertSessionHasErrors('warehouse_id');
        $this->submit(['supplier_id' => null])->assertSessionHasErrors('supplier_id');
        $this->submit(['entry_type' => 'adjustment'])->assertSessionHasErrors('notes');
        $this->submit(['document' => 'ABC'])->assertSessionHasNoErrors();
        $this->submit(['entry_key' => Str::uuid()->toString(), 'document' => 'abc'])->assertSessionHasErrors('document');
    }

    public function test_pos_uses_fefo_and_excludes_blocked_and_expired_stock(): void
    {
        $branch = $this->warehouse->branch;
        $pos = PointOfSale::factory()->for($branch)->create(['warehouse_id' => $this->warehouse->id]);
        $pos->users()->sync([auth()->id()]);
        CashRegister::factory()->create(['point_of_sale_id' => $pos->id, 'branch_id' => $branch->id, 'user_id' => auth()->id(), 'status' => 'open']);
        $this->submit(['items' => [['package_quantity' => 6] + $this->lot('B', 60), $this->lot('A'), $this->lot('C', 5), $this->lot('D', 2)]])->assertSessionHasNoErrors();
        ProductBatch::whereNumber('C')->update(['status' => 'quarantine']);
        ProductBatch::whereNumber('D')->update(['expires_on' => today()->subDays(3)]);
        $this->get(route('pos.index'))->assertOk();
        $sale = ['items' => [['package_quantity' => 5] + $this->data['items'][0]]];
        $this->post(route('pos.sales.store'), $sale)->assertSessionHasNoErrors();
        $this->assertSame([-400, -100], InventoryMovement::where('reference_type', 'sale')->orderBy('id')->pluck('quantity')->all());
        $this->assertEquals(0, InventoryStock::where('product_batch_id', ProductBatch::whereNumber('A')->value('id'))->sole()->quantity);
        $sale['items'][0]['package_quantity'] = 6;
        $this->post(route('pos.sales.store'), $sale)->assertSessionHasErrors('items');
        $this->assertDatabaseCount('sales', 1);
        $this->assertEquals(1300, InventoryStock::sum('quantity'));
        $this->post(route('purchases.void', Purchase::sole()), ['void_reason' => 'Corrección'])->assertSessionHasErrors('purchase');
    }

    public function test_manual_lot_and_void_restore_exact_stock(): void
    {
        $branch = $this->warehouse->branch;
        $pos = PointOfSale::factory()->for($branch)->create(['warehouse_id' => $this->warehouse->id]);
        $pos->users()->sync([auth()->id()]);
        CashRegister::factory()->create(['point_of_sale_id' => $pos->id, 'branch_id' => $branch->id, 'user_id' => auth()->id(), 'status' => 'open']);
        $this->submit(['items' => [$this->lot('A'), $this->lot('B', 60)]])->assertSessionHasNoErrors();
        $b = InventoryStock::where('product_batch_id', ProductBatch::whereNumber('B')->value('id'))->sole();
        $sale = ['items' => [['stock_id' => $b->id] + $this->data['items'][0]]];
        $this->post(route('pos.sales.store'), $sale)->assertSessionHasNoErrors();
        $this->assertEquals(0, $b->refresh()->quantity);
        $model = Sale::sole();
        $this->assertEquals('B', $model->allocations()->sole()->batch->number);
        app(SaleService::class)->void($model, 'Revertir', auth()->id());
        $this->assertEquals(400, $b->refresh()->quantity);
        $this->assertEquals(640, InventoryMovement::sum('inventory_value'));
    }

    public function test_initial_and_adjustment_without_supplier_and_invalid_location(): void
    {
        $other = Warehouse::factory()->create()->locations()->create(['name' => 'Otro', 'levels' => 1]);
        $this->submit(['items' => [['warehouse_location_id' => $other->id] + $this->data['items'][0]]])->assertSessionHasErrors('items.0.warehouse_location_id');
        $this->submit(['supplier_id' => null, 'entry_type' => 'initial'])->assertSessionHasNoErrors();
        $this->submit(['entry_key' => Str::uuid()->toString(), 'entry_type' => 'adjustment', 'notes' => 'Conteo físico', 'supplier_id' => null])->assertSessionHasNoErrors();
        $this->assertEquals(800, InventoryStock::sole()->quantity);
        $this->assertDatabaseHas('inventory_movements', ['type' => 'initial_stock']);
        $this->assertDatabaseHas('inventory_movements', ['type' => 'adjustment_in']);
    }

    public function test_initial_is_only_the_first_movement_per_warehouse_even_after_void(): void
    {
        $initial = ['entry_type' => 'initial', 'supplier_id' => null];
        $this->submit($initial)->assertSessionHasNoErrors();
        $this->submit($initial)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->getJson(route('purchases.catalog', ['warehouse' => $this->warehouse->id]))->assertJsonPath('canInitialize', false);
        $next = ['entry_key' => Str::uuid()->toString()] + $initial;
        $this->submit($next)->assertSessionHasErrors('entry_type');
        $this->post(route('purchases.void', Purchase::sole()), ['void_reason' => 'Corrección'])->assertSessionHasNoErrors();
        $this->submit($next)->assertSessionHasErrors('entry_type');
        $other = Warehouse::factory()->for($this->warehouse->branch)->create();
        $this->getJson(route('purchases.catalog', ['warehouse' => $other->id]))->assertJsonPath('canInitialize', true);
        $this->submit(['warehouse_id' => $other->id] + $next)->assertSessionHasNoErrors();
    }

    public function test_initial_draft_cannot_be_confirmed_after_purchase(): void
    {
        $initial = ['entry_type' => 'initial', 'supplier_id' => null];
        $this->submit(['action' => 'draft'] + $initial)->assertSessionHasNoErrors();
        $this->submit(['entry_key' => Str::uuid()->toString()])->assertSessionHasNoErrors();
        $this->submit($initial)->assertSessionHasErrors('entry_type');
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseHas('purchases', ['status' => 'draft', 'entry_type' => 'initial']);
    }
}
