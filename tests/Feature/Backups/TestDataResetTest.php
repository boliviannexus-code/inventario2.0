<?php

namespace Tests\Feature\Backups;

use App\Contracts\DatabaseBackupManager;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\Purchase;
use Database\Factories\PurchaseDetailFactory;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TestDataResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_removes_only_selected_company_operations_after_backup(): void
    {
        $company = Company::factory()->create();
        $other = Company::factory()->create();
        $user = User::factory()->create(['company_id' => null]);
        $user->assignRole(Role::findOrCreate('super_admin'));
        $user->givePermissionTo(Permission::findOrCreate('backups.restore'));
        $this->actingAs($user->fresh());
        $branch = Branch::factory()->for($company)->create();
        $warehouse = Warehouse::factory()->for($branch)->create();
        $product = Product::factory()->for($company)->for(Category::factory()->for($company))->create();
        $otherProduct = Product::factory()->for($other)->for(Category::factory()->for($other))->create();
        $purchase = Purchase::factory()->for($warehouse)->for($user)->create();
        PurchaseDetailFactory::new()->for($purchase)->for($product)->create();
        DB::table('purchase_payments')->insert(['purchase_id' => $purchase->id, 'amount' => 1, 'paid_on' => today(), 'method' => 'efectivo', 'user_id' => $user->id]);
        DB::table('inventory_movements')->insert(['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'type' => 'in', 'quantity' => 1]);
        $sale = DB::table('sales')->insertGetId(['branch_id' => $branch->id, 'warehouse_id' => $warehouse->id, 'user_id' => $user->id, 'receipt_number' => 'TEST-001', 'sale_date' => now()]);
        DB::table('sale_details')->insert(['sale_id' => $sale, 'product_id' => $product->id, 'quantity' => 1, 'unit_price' => 1, 'subtotal' => 1]);
        $backup = $this->mock(DatabaseBackupManager::class);
        $backup->shouldReceive('create')->once()->andReturn(['name' => 'copia.sql.gz']);
        $this->post(route('backups.reset-test-data.store'), ['company_id' => $company->id, 'confirmation' => 'RESTABLECER', 'password' => 'password'])->assertRedirect(route('backups.index'))->assertSessionHas('success');
        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertDatabaseHas('products', ['id' => $otherProduct->id]);
        $this->assertDatabaseMissing('purchases', ['id' => $purchase->id]);
        $this->assertDatabaseMissing('sales', ['id' => $sale]);
        $this->assertDatabaseCount('purchase_payments', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseHas('warehouses', ['id' => $warehouse->id]);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_confirmation_authorization_and_backup_are_required(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create(['company_id' => null]);
        $this->actingAs($user)->post(route('backups.reset-test-data.store'), [])->assertForbidden();
        $user->assignRole(Role::findOrCreate('super_admin'));
        $user->givePermissionTo(Permission::findOrCreate('backups.restore'));
        $this->actingAs($user->fresh());
        $backup = $this->mock(DatabaseBackupManager::class);
        $backup->shouldReceive('create')->once()->andThrow(new \RuntimeException('backup failed'));
        $product = Product::factory()->for($company)->for(Category::factory()->for($company))->create();
        $this->post(route('backups.reset-test-data.store'), ['company_id' => $company->id, 'confirmation' => 'NO', 'password' => 'password'])->assertSessionHasErrors('confirmation');
        $this->post(route('backups.reset-test-data.store'), ['company_id' => $company->id, 'confirmation' => 'RESTABLECER', 'password' => 'incorrecta'])->assertSessionHasErrors('password');
        \Illuminate\Support\Facades\Cache::flush();
        $this->post(route('backups.reset-test-data.store'), ['company_id' => $company->id, 'confirmation' => 'RESTABLECER', 'password' => 'password'])->assertSessionHas('error');
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_cleanup_rolls_back_if_a_product_is_referenced_by_another_company(): void
    {
        $company = Company::factory()->create();
        $other = Company::factory()->create();
        $user = User::factory()->create(['company_id' => null]);
        $user->assignRole(Role::findOrCreate('super_admin'));
        $user->givePermissionTo(Permission::findOrCreate('backups.restore'));
        $this->actingAs($user->fresh());
        $product = Product::factory()->for($company)->for(Category::factory()->for($company))->create();
        $branch = Branch::factory()->for($other)->create();
        $warehouse = Warehouse::factory()->for($branch)->create();
        $purchase = Purchase::factory()->for($warehouse)->for($user)->create();
        PurchaseDetailFactory::new()->for($purchase)->for($product)->create();
        $this->mock(DatabaseBackupManager::class)->shouldReceive('create')->once()->andReturn(['name' => 'copia.sql.gz']);
        $this->post(route('backups.reset-test-data.store'), ['company_id' => $company->id, 'confirmation' => 'RESTABLECER', 'password' => 'password'])->assertSessionHas('error');
        $this->assertDatabaseHas('products', ['id' => $product->id]);
        $this->assertDatabaseHas('purchases', ['id' => $purchase->id]);
    }
}
