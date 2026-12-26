<?php

namespace App\Support;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

final class PermissionCatalog
{
    public const NAMES = [
        'dashboard.view',
        'users.view',
        'users.create',
        'users.edit',
        'users.delete',
        'users.restore',
        'users.change-password',
        'users.assign-roles',
        'roles.view',
        'roles.create',
        'roles.edit',
        'roles.delete',
        'roles.assign-permissions',
        'permissions.view',
        'permissions.create',
        'permissions.edit',
        'permissions.delete',
        'companies.view',
        'companies.create',
        'companies.update',
        'companies.delete',
        'branches.view',
        'branches.create',
        'branches.update',
        'branches.delete',
        'warehouses.view',
        'warehouses.create',
        'warehouses.update',
        'warehouses.delete',
        'point-of-sales.view',
        'point-of-sales.create',
        'point-of-sales.update',
        'point-of-sales.delete',
        'suppliers.view',
        'suppliers.create',
        'suppliers.update',
        'suppliers.delete',
        'products.view',
        'products.create',
        'products.edit',
        'products.update',
        'products.delete',
        'product-presentations.view',
        'product-presentations.create',
        'product-presentations.update',
        'product-presentations.delete',
        'categories.view',
        'categories.create',
        'categories.edit',
        'categories.update',
        'categories.delete',
        'manufacturers.view',
        'manufacturers.create',
        'manufacturers.update',
        'manufacturers.delete',
        'brands.view',
        'brands.create',
        'brands.update',
        'brands.delete',
        'product-types.view',
        'product-types.create',
        'product-types.update',
        'product-types.delete',
        'pharmaceutical-forms.view',
        'pharmaceutical-forms.create',
        'pharmaceutical-forms.update',
        'pharmaceutical-forms.delete',
        'concentrations.view',
        'concentrations.create',
        'concentrations.update',
        'concentrations.delete',
        'measurement-units.view',
        'measurement-units.create',
        'measurement-units.update',
        'measurement-units.delete',
        'payment-methods.view',
        'payment-methods.create',
        'payment-methods.update',
        'payment-methods.delete',
        'inventory.view',
        'inventory.movements',
        'accounts-payable.view', 'accounts-payable.pay', 'accounts-payable.void',
        'purchases.view',
        'purchases.create',
        'purchases.void',
        'sales.view',
        'sales.create',
        'sales.void',
        'pos.access',
        'reports.view',
        'audits.view',
        'backups.view', 'backups.create', 'backups.download', 'backups.restore', 'backups.delete',
        'roles.manage',
        'users.manage',
    ];

    public static function menuLabel(string $permission): string
    {
        $module = explode('.', $permission, 2)[0];

        return match ($module) {
            'dashboard' => 'Dashboard',
            'reports' => 'Reportes',
            'pos' => 'Ventas · Punto de venta',
            'sales' => 'Ventas · Cajas y ventas',
            'inventory' => 'Inventario · Stock, ubicaciones y kardex',
            'purchases' => 'Inventario · Ingreso de mercadería',
            'products' => 'Catálogos · Productos y gestión de precios',
            'categories', 'suppliers', 'manufacturers', 'brands', 'product-types', 'product-presentations',
            'pharmaceutical-forms', 'concentrations', 'measurement-units', 'payment-methods' => 'Catálogos · '.permission_module_label($module),
            'companies', 'branches', 'warehouses', 'point-of-sales' => 'Operaciones · '.permission_module_label($module),
            'users', 'roles', 'permissions', 'audits', 'backups' => 'Administración · '.permission_module_label($module),
            default => 'Permisos personalizados',
        };
    }

    public static function register(): void
    {
        $existing = Permission::where('guard_name', 'web')->pluck('name')->all();
        foreach (array_diff(self::NAMES, $existing) as $name) {
            Permission::findOrCreate($name, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
