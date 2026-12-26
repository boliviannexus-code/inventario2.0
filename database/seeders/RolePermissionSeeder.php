<?php

namespace Database\Seeders;

use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        PermissionCatalog::register();

        $allPermissions = Permission::pluck('name')->all();

        Role::findOrCreate('admin')->syncPermissions(Permission::where('name', 'not like', 'backups.%')->get());
        Role::findOrCreate('super_admin')->syncPermissions($allPermissions);

        Role::findOrCreate('manager')->syncPermissions([
            'dashboard.view',
            'users.view',
            'companies.view',
            'companies.create',
            'companies.update',
            'branches.view',
            'branches.create',
            'branches.update',
            'warehouses.view',
            'warehouses.create',
            'warehouses.update',
            'point-of-sales.view',
            'point-of-sales.create',
            'point-of-sales.update',
            'suppliers.view',
            'products.view',
            'products.create',
            'products.edit',
            'products.update',
            'product-presentations.view',
            'product-presentations.create',
            'product-presentations.update',
            'categories.view',
            'categories.create',
            'categories.edit',
            'categories.update',
            'measurement-units.view',
            'measurement-units.create',
            'measurement-units.update',
            'payment-methods.view',
            'payment-methods.create',
            'payment-methods.update',
            'inventory.view',
            'accounts-payable.view', 'accounts-payable.pay', 'accounts-payable.void',
            'purchases.view',
            'purchases.create',
            'purchases.void',
            'sales.view',
            'sales.void',
            'reports.view',
        ]);

        Role::findOrCreate('cashier')->syncPermissions([
            'dashboard.view',
            'companies.view',
            'branches.view',
            'warehouses.view',
            'point-of-sales.view',
            'products.view',
            'product-presentations.view',
            'categories.view',
            'measurement-units.view',
            'payment-methods.view',
            'sales.view',
            'sales.create',
            'pos.access',
        ]);

        Role::findOrCreate('warehouse')->syncPermissions([
            'dashboard.view',
            'companies.view',
            'branches.view',
            'warehouses.view',
            'warehouses.create',
            'warehouses.update',
            'point-of-sales.view',
            'point-of-sales.create',
            'point-of-sales.update',
            'suppliers.view',
            'products.view',
            'products.create',
            'products.edit',
            'products.update',
            'product-presentations.view',
            'product-presentations.create',
            'product-presentations.update',
            'categories.view',
            'measurement-units.view',
            'inventory.view',
            'inventory.movements',
            'purchases.view',
            'purchases.create',
        ]);

        Role::findOrCreate('inventory_manager')->syncPermissions([
            'dashboard.view',
            'companies.view',
            'branches.view',
            'branches.create',
            'branches.update',
            'warehouses.view',
            'warehouses.create',
            'warehouses.update',
            'point-of-sales.view',
            'point-of-sales.create',
            'point-of-sales.update',
            'suppliers.view',
            'categories.view',
            'categories.create',
            'categories.edit',
            'categories.update',
            'measurement-units.view',
            'measurement-units.create',
            'measurement-units.update',
            'products.view',
            'products.create',
            'products.edit',
            'products.update',
            'product-presentations.view',
            'product-presentations.create',
            'product-presentations.update',
            'inventory.view',
            'inventory.movements',
            'reports.view',
        ]);

        Role::findOrCreate('viewer')->syncPermissions([
            'dashboard.view',
            'companies.view',
            'branches.view',
            'warehouses.view',
            'point-of-sales.view',
            'categories.view',
            'measurement-units.view',
            'products.view',
            'reports.view',
        ]);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
