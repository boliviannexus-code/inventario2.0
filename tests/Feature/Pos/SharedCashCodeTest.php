<?php

namespace Tests\Feature\Pos;

use App\Enums\InventoryMovementType;
use App\Models\InventoryMovement;
use App\Models\Presentation;
use App\Models\Product;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Company;
use App\Models\PaymentMethod;
use App\Models\PointOfSale;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SharedCashCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_resets_existing_codes_without_touching_open_registers(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create(['company_id' => $company->id, 'cash_code' => '1234']);
        $branch = Branch::factory()->create(['company_id' => $company->id]);
        $warehouse = Warehouse::factory()->for($branch)->create(['company_id' => $company->id]);
        $point = PointOfSale::factory()->forWarehouse($warehouse->id)->create();
        $register = CashRegister::factory()->create(['user_id' => $user->id, 'branch_id' => $branch->id, 'point_of_sale_id' => $point->id, 'status' => 'open', 'opening_amount' => 42]);
        \Illuminate\Support\Facades\Schema::table('users', function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->dropUnique('users_company_cash_pin_unique');
            $table->unique('cash_code_fingerprint');
        });
        $migration = require database_path('migrations/2026_12_27_000003_reset_cash_pins_by_company.php');
        $migration->up();
        $this->assertNull($user->fresh()->cash_code_hash);
        $this->assertNull($user->fresh()->cash_code_fingerprint);
        $this->assertDatabaseHas('cash_registers', ['id' => $register->id, 'status' => 'open', 'opening_amount' => 42]);
    }

    public function test_only_the_session_users_pin_authorizes_their_expenses(): void
    {
        Permission::findOrCreate('pos.access');
        $company = Company::factory()->create();
        $user = User::factory()->create(['company_id' => $company->id, 'cash_code' => '0012']);
        $other = User::factory()->create(['company_id' => $company->id, 'cash_code' => '0034']);
        $user->givePermissionTo('pos.access');
        $other->givePermissionTo('pos.access');
        $branch = Branch::factory()->create(['company_id' => $company->id]);
        $warehouse = Warehouse::factory()->for($branch)->create(['company_id' => $company->id]);
        $point = PointOfSale::factory()->forWarehouse($warehouse->id)->create();
        $method = PaymentMethod::create(['company_id' => $company->id, 'name' => 'Efectivo', 'is_active' => true]);
        $this->actingAs($user)->post(route('pos.open'), ['point_of_sale_id' => $point->id, 'opening_amount' => 100])->assertRedirect(route('pos.index'));
        $this->actingAs($other)->post(route('pos.open'), ['point_of_sale_id' => $point->id, 'opening_amount' => 50])->assertRedirect(route('pos.index'));
        $this->actingAs($user)->postJson(route('pos.validate-cash-code'), ['cash_code' => '0034'])->assertUnprocessable()->assertJsonValidationErrors('cash_code');
        $this->postJson(route('pos.validate-cash-code'), ['cash_code' => '0012'])->assertOk();
        $data = ['payment_method_id' => $method->id, 'responsible_name' => 'Entrega', 'detail' => 'Gasto', 'amount' => 10];
        $this->post(route('pos.expenses.store'), $data + ['cash_code' => '0034'])->assertSessionHasErrors('cash_code');
        $this->assertDatabaseCount('cash_register_expenses', 0);
        $this->post(route('pos.expenses.store'), $data + ['cash_code' => '0012'])->assertRedirect(route('pos.index'));
        $register = CashRegister::where('user_id', $user->id)->firstOrFail();
        $otherRegister = CashRegister::where('user_id', $other->id)->firstOrFail();
        $this->assertDatabaseHas('cash_register_expenses', ['cash_register_id' => $register->id, 'user_id' => $user->id, 'amount' => 10]);
        $this->post(route('pos.close'), ['closing_amount' => 90])->assertRedirect(route('pos.index'));
        $this->assertSame('closed', $register->fresh()->status);
        $this->assertSame('open', $otherRegister->fresh()->status);
    }

    public function test_sale_uses_the_logged_in_users_register_and_warehouse_and_rejects_another_pin(): void
    {
        Permission::findOrCreate('pos.access');
        $company = Company::factory()->create();
        $cashier = User::factory()->create(['company_id' => $company->id, 'cash_code' => '0012']);
        $other = User::factory()->create(['company_id' => $company->id, 'cash_code' => '0034']);
        $cashier->givePermissionTo('pos.access');
        $other->givePermissionTo('pos.access');
        $branch = Branch::factory()->create(['company_id' => $company->id]);
        $warehouse = Warehouse::factory()->for($branch)->create(['company_id' => $company->id]);
        $point = PointOfSale::factory()->forWarehouse($warehouse->id)->create();
        $register = CashRegister::factory()->create(['user_id' => $cashier->id, 'branch_id' => $branch->id, 'point_of_sale_id' => $point->id, 'status' => 'open']);
        $product = Product::factory()->withLegacyDetails(['sale_price' => 3])->create(['company_id' => $company->id]);
        $presentation = Presentation::factory()->create(['company_id' => $company->id, 'units_per_package' => 10]);
        InventoryMovement::query()->create(['product_id' => $product->id, 'presentation_id' => $presentation->id,
            'presentation_name' => $presentation->name, 'warehouse_id' => $warehouse->id, 'user_id' => $cashier->id,
            'type' => InventoryMovementType::Purchase, 'quantity' => 50, 'package_quantity' => 5,
            'units_per_package' => 10, 'reference_type' => 'test']);
        $sale = ['items' => [['product_id' => $product->id, 'presentation_id' => $presentation->id,
            'package_quantity' => 2, 'unit_price' => 30, 'discount' => 5]]];
        $this->actingAs($cashier)->post(route('pos.sales.store'), $sale + ['cash_code' => '0034'])->assertSessionHasErrors('cash_code');
        $this->assertDatabaseCount('sales', 0);
        $this->post(route('pos.sales.store'), $sale + ['cash_code' => '0012'])->assertRedirect(route('pos.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sales', ['cash_register_id' => $register->id, 'user_id' => $cashier->id, 'warehouse_id' => $warehouse->id, 'total' => 55]);
    }

    public function test_users_can_change_their_own_pin_only_with_their_password_and_no_secret_is_displayed(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create(['company_id' => $company->id, 'password' => Hash::make('password123'), 'cash_code' => '0012']);
        $this->actingAs($user)->get(route('account.cash-pin.edit'))->assertOk()->assertDontSee('0012')->assertSee('type="password"', false);
        $payload = ['current_password' => 'wrong', 'cash_code' => '0009', 'cash_code_confirmation' => '0009'];
        $this->put(route('account.cash-pin.update'), $payload)->assertSessionHasErrors('current_password')->assertSessionMissing('_old_input.cash_code');
        $this->assertTrue(Hash::check('0012', $user->fresh()->cash_code_hash));
        $payload['current_password'] = 'password123';
        $this->put(route('account.cash-pin.update'), $payload)->assertRedirect(route('account.cash-pin.edit'));
        $this->assertTrue(Hash::check('0009', $user->fresh()->cash_code_hash));
        $this->assertFalse(Hash::check('0012', $user->fresh()->cash_code_hash));
        $this->assertArrayNotHasKey('cash_code_hash', $user->fresh()->toArray());
        $audits = \Illuminate\Support\Facades\DB::table('audits')->where('auditable_type', User::class)->get()->toJson();
        $this->assertStringNotContainsString('0009', $audits);
        $this->assertStringNotContainsString($user->fresh()->cash_code_hash, $audits);
    }

    public function test_pin_uniqueness_is_per_company_and_includes_deleted_users(): void
    {
        Permission::findOrCreate('users.create');
        $company = Company::factory()->create();
        $admin = User::factory()->create(['company_id' => $company->id]);
        $admin->givePermissionTo('users.create');
        $reserved = User::factory()->create(['company_id' => $company->id, 'cash_code' => '0011']);
        $reserved->delete();
        $payload = ['name' => 'Cajero', 'email' => 'cashier@example.com', 'company_id' => $company->id,
            'password' => 'password123', 'password_confirmation' => 'password123', 'cash_code' => '0011'];
        $this->actingAs($admin)->post(route('users.store'), $payload)->assertSessionHasErrors('cash_code');
        $payload['cash_code'] = 'ABCD';
        $this->post(route('users.store'), $payload)->assertSessionHasErrors('cash_code');
        $payload['cash_code'] = '0007';
        $this->post(route('users.store'), $payload)->assertRedirect(route('users.index'))->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('0007', User::whereEmail('cashier@example.com')->firstOrFail()->cash_code_hash));
        $other = Company::factory()->create();
        $this->assertNotNull(User::factory()->create(['company_id' => $other->id, 'cash_code' => '0011'])->id);
    }

    public function test_open_register_prevents_another_opening_and_a_company_change(): void
    {
        Permission::findOrCreate('pos.access');
        Role::findOrCreate('super_admin');
        $company = Company::factory()->create();
        $otherCompany = Company::factory()->create();
        $admin = User::factory()->create(['company_id' => null]);
        $admin->assignRole('super_admin');
        $user = User::factory()->create(['company_id' => $company->id]);
        $user->givePermissionTo('pos.access');
        $branch = Branch::factory()->create(['company_id' => $company->id]);
        $warehouse = Warehouse::factory()->for($branch)->create(['company_id' => $company->id]);
        $point = PointOfSale::factory()->forWarehouse($warehouse->id)->create();
        CashRegister::factory()->create(['user_id' => $user->id, 'branch_id' => $branch->id, 'point_of_sale_id' => $point->id, 'status' => 'open']);
        $this->actingAs($user)->post(route('pos.open'), ['point_of_sale_id' => $point->id, 'opening_amount' => 0])->assertSessionHasErrors('point_of_sale_id');
        $this->actingAs($admin);
        try {
            app(\App\Services\UserService::class)->update($user, ['name' => $user->name, 'email' => $user->email, 'company_id' => $otherCompany->id]);
            $this->fail('Se permitió cambiar de empresa con una caja abierta.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('company_id', $exception->errors());
        }
        $this->assertSame($company->id, $user->fresh()->company_id);
    }

    public function test_super_admin_can_close_a_register_only_in_their_company(): void
    {
        Role::findOrCreate('super_admin');
        $company = Company::factory()->create();
        $admin = User::factory()->create(['company_id' => $company->id]);
        $admin->assignRole('super_admin');
        $user = User::factory()->create(['company_id' => $company->id]);
        $branch = Branch::factory()->create(['company_id' => $company->id]);
        $warehouse = Warehouse::factory()->for($branch)->create(['company_id' => $company->id]);
        $point = PointOfSale::factory()->forWarehouse($warehouse->id)->create();
        $register = CashRegister::factory()->create(['user_id' => $user->id, 'branch_id' => $branch->id, 'point_of_sale_id' => $point->id, 'status' => 'open']);
        Log::spy();
        $this->actingAs($admin)->post(route('sales.cash-registers.close', $register), ['closing_amount' => 19])->assertRedirect();
        $this->assertSame('closed', $register->fresh()->status);
        Log::shouldHaveReceived('info')->with('Cash register closed by super administrator', \Mockery::on(fn ($data) => $data['actor_id'] === $admin->id && $data['owner_id'] === $user->id));
        $foreignAdmin = User::factory()->create(['company_id' => Company::factory()]);
        $foreignAdmin->assignRole('super_admin');
        $this->actingAs($foreignAdmin)->post(route('sales.cash-registers.close', $register), ['closing_amount' => 0])->assertForbidden();
    }
}
