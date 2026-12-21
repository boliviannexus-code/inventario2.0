<?php

if (! function_exists('money_format_decimal')) {
    function money_format_decimal(float|int|string $amount): string
    {
        return number_format((float) $amount, 2, '.', ',');
    }
}

if (! function_exists('role_label')) {
    function role_label(string $name): string
    {
        $labels = [
            'admin' => 'Administrador',
            'super_admin' => 'Super administrador',
            'manager' => 'Gerente',
            'cashier' => 'Cajero',
            'warehouse' => 'Almacén',
            'inventory_manager' => 'Encargado de inventario',
            'viewer' => 'Visualizador',
        ];

        return $labels[$name] ?? str($name)->replace(['-', '_'], ' ')->headline()->toString();
    }
}

if (! function_exists('permission_module_label')) {
    function permission_module_label(string $module): string
    {
        $labels = [
            'backups' => 'Respaldos',
            'companies' => 'Empresas',
            'manufacturers' => 'Laboratorios',
            'brands' => 'Marcas',
            'product-types' => 'Tipos de producto',
            'pharmaceutical-forms' => 'Formas farmacéuticas',
            'concentrations' => 'Concentraciones',
            'audits' => 'Auditoría',
            'dashboard' => 'Panel principal',
            'users' => 'Usuarios',
            'roles' => 'Roles',
            'permissions' => 'Permisos',
            'branches' => 'Sucursales',
            'warehouses' => 'Almacenes',
            'point-of-sales' => 'Puntos de venta',
            'suppliers' => 'Distribuidores',
            'products' => 'Productos',
            'product-presentations' => 'Presentaciones de producto',
            'categories' => 'Categorías',
            'measurement-units' => 'Unidades de medida',
            'payment-methods' => 'Métodos de pago',
            'inventory' => 'Inventario',
            'purchases' => 'Compras',
            'sales' => 'Ventas',
            'pos' => 'Punto de venta',
            'reports' => 'Reportes',
        ];

        return $labels[$module] ?? str($module)->replace(['-', '_'], ' ')->headline()->toString();
    }
}

if (! function_exists('permission_action_label')) {
    function permission_action_label(string $action): string
    {
        $labels = [
            'view' => 'Ver',
            'create' => 'Crear',
            'edit' => 'Editar',
            'update' => 'Actualizar',
            'delete' => 'Eliminar',
            'restore' => 'Restaurar',
            'download' => 'Descargar',
            'change-password' => 'Cambiar contraseña',
            'assign-roles' => 'Asignar roles',
            'assign-permissions' => 'Asignar permisos',
            'movements' => 'Registrar movimientos',
            'access' => 'Acceder',
            'manage' => 'Administrar',
            'void' => 'Anular',
        ];

        return $labels[$action] ?? str($action)->replace(['-', '_'], ' ')->headline()->toString();
    }
}

if (! function_exists('permission_label')) {
    function permission_label(string $name): string
    {
        if (! str_contains($name, '.')) {
            return permission_action_label($name);
        }

        [$module, $action] = explode('.', $name, 2);

        return permission_module_label($module).': '.permission_action_label($action);
    }
}

if (! function_exists('permission_action_description')) {
    function permission_action_description(string $action, ?string $permission = null): string
    {
        $specific = [
            'products.update' => 'Puede editar productos, variantes y precios de venta.',
            'products.create' => 'Puede registrar productos y cargar el catálogo LINAME.',
            'inventory.view' => 'Puede consultar el stock, las ubicaciones y el kardex.',
            'reports.view' => 'Puede consultar reportes y generar archivos PDF.',
            'backups.restore' => 'Puede restaurar la base de datos desde un respaldo.',
        ];
        if (isset($specific[$permission])) {
            return $specific[$permission];
        }

        $descriptions = [
            'view' => 'Puede consultar el listado y el detalle.',
            'create' => 'Puede registrar nuevos elementos.',
            'edit' => 'Puede modificar la información existente.',
            'update' => 'Puede modificar la información existente.',
            'delete' => 'Puede eliminar elementos.',
            'restore' => 'Puede recuperar elementos eliminados.',
            'change-password' => 'Puede establecer una nueva contraseña.',
            'assign-roles' => 'Puede cambiar los roles de los usuarios.',
            'assign-permissions' => 'Puede configurar los accesos de los roles.',
            'manage' => 'Puede gestionar este módulo.',
            'void' => 'Puede anular operaciones registradas.',
            'movements' => 'Puede registrar ajustes y transferencias de inventario.',
            'access' => 'Puede acceder al punto de venta.',
            'download' => 'Puede descargar archivos.',
        ];

        return $descriptions[$action] ?? permission_action_label($action);
    }
}

if (! function_exists('authentication_context_label')) {
    function authentication_context_label(string $context): string
    {
        return match ($context) {
            'web' => 'Aplicación web',
            'api' => 'API',
            default => str($context)->replace(['-', '_'], ' ')->headline()->toString(),
        };
    }
}
