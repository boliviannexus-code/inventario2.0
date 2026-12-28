<?php

use App\Http\Controllers\Web\AdminDataTableController;
use App\Http\Controllers\Web\AccountsPayableController;
use App\Http\Controllers\Web\AccountController;
use App\Http\Controllers\Web\AuditController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\BranchController;
use App\Http\Controllers\Web\CategoryController;
use App\Http\Controllers\Web\CashPinController;
use App\Http\Controllers\Web\CompanyController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\DatabaseBackupController;
use App\Http\Controllers\Web\TestDataResetController;
use App\Http\Controllers\Web\InventoryMovementController;
use App\Http\Controllers\Web\KardexController;
use App\Http\Controllers\Web\MeasurementUnitController;
use App\Http\Controllers\Web\MedicineCatalogController;
use App\Http\Controllers\Web\PaymentMethodController;
use App\Http\Controllers\Web\PermissionController;
use App\Http\Controllers\Web\PointOfSaleController;
use App\Http\Controllers\Web\PosController;
use App\Http\Controllers\Web\PriceController;
use App\Http\Controllers\Web\ProductController;
use App\Http\Controllers\Web\ProductPresentationController;
use App\Http\Controllers\Web\PurchaseController;
use App\Http\Controllers\Web\ReportController;
use App\Http\Controllers\Web\RoleController;
use App\Http\Controllers\Web\SaleController;
use App\Http\Controllers\Web\SupplierController;
use App\Http\Controllers\Web\UserController;
use App\Http\Controllers\Web\WarehouseController;
use App\Http\Controllers\Web\WarehouseLocationController;
use App\Http\Middleware\DatabaseBackupAccess;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->name('login.store');
});

Route::middleware('auth')->group(function (): void {
    Route::get('account', [AccountController::class, 'edit'])->name('account.edit');
    Route::put('account/name', [AccountController::class, 'updateName'])->name('account.name.update');
    Route::put('account/password', [AccountController::class, 'updatePassword'])->middleware('throttle:10,1')->name('account.password.update');
    Route::get('account/cash-pin', [CashPinController::class, 'edit'])->name('account.cash-pin.edit');
    Route::put('account/cash-pin', [CashPinController::class, 'update'])->middleware('throttle:10,1')->name('account.cash-pin.update');
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('audits', [AuditController::class, 'index'])->middleware('permission:audits.view')->name('audits.index');
    Route::get('audits/{audit}', [AuditController::class, 'show'])->middleware('permission:audits.view')->name('audits.show');
    Route::prefix('backups')->name('backups.')->middleware(DatabaseBackupAccess::class)->group(function (): void {
        Route::get('reset-test-data', [TestDataResetController::class, 'index'])->middleware('permission:backups.restore')->name('reset-test-data');
        Route::post('reset-test-data', [TestDataResetController::class, 'store'])->middleware(['permission:backups.restore', 'throttle:3,10'])->name('reset-test-data.store');
        Route::get('/', [DatabaseBackupController::class, 'index'])->middleware('permission:backups.view')->name('index');
        Route::post('/', [DatabaseBackupController::class, 'store'])->middleware('permission:backups.create')->name('store');
        Route::delete('/', [DatabaseBackupController::class, 'destroySelected'])->middleware('permission:backups.delete')->name('destroy-selected');
        Route::post('upload-restore', [DatabaseBackupController::class, 'uploadAndRestore'])
            ->middleware(['permission:backups.restore', 'throttle:3,10'])->name('upload-restore');
        Route::get('{backup}/download', [DatabaseBackupController::class, 'download'])
            ->where('backup', 'inventario-[0-9]{8}-[0-9]{6}-[a-f0-9]{6}\\.sql\\.gz')
            ->middleware('permission:backups.download')->name('download');
        Route::post('{backup}/restore', [DatabaseBackupController::class, 'restore'])
            ->where('backup', 'inventario-[0-9]{8}-[0-9]{6}-[a-f0-9]{6}\\.sql\\.gz')
            ->middleware(['permission:backups.restore', 'throttle:3,10'])->name('restore');
        Route::delete('{backup}', [DatabaseBackupController::class, 'destroy'])
            ->where('backup', 'inventario-[0-9]{8}-[0-9]{6}-[a-f0-9]{6}\\.sql\\.gz')
            ->middleware('permission:backups.delete')->name('destroy');
    });
    Route::prefix('companies')->name('companies.')->group(function (): void {
        Route::get('/', [CompanyController::class, 'index'])->middleware('permission:companies.view')->name('index');
        Route::get('create', [CompanyController::class, 'create'])->middleware('permission:companies.create')->name('create');
        Route::post('/', [CompanyController::class, 'store'])->middleware('permission:companies.create')->name('store');
        Route::get('{company}', [CompanyController::class, 'show'])->middleware('permission:companies.view')->name('show');
        Route::get('{company}/edit', [CompanyController::class, 'edit'])->middleware('permission:companies.update')->name('edit');
        Route::put('{company}', [CompanyController::class, 'update'])->middleware('permission:companies.update')->name('update');
        Route::delete('{company}', [CompanyController::class, 'destroy'])->middleware('permission:companies.delete')->name('destroy');
    });
    Route::resource('branches', BranchController::class);
    Route::resource('warehouses', WarehouseController::class);
    Route::resource('point-of-sales', PointOfSaleController::class);
    Route::get('pos', [PosController::class, 'index'])->middleware('permission:pos.access')->name('pos.index');
    Route::post('pos/open', [PosController::class, 'open'])->middleware(['permission:pos.access', 'throttle:60,1'])->name('pos.open');
    Route::post('pos/validate-cash-code', [PosController::class, 'validateCashCode'])->middleware(['permission:pos.access', 'throttle:30,1'])->name('pos.validate-cash-code');
    Route::post('pos/close', [PosController::class, 'close'])->middleware(['permission:pos.access', 'throttle:60,1'])->name('pos.close');
    Route::post('pos/sales', [PosController::class, 'sale'])->middleware(['permission:pos.access', 'throttle:60,1'])->name('pos.sales.store');
    Route::post('pos/expenses', [PosController::class, 'expense'])->middleware(['permission:pos.access', 'throttle:60,1'])->name('pos.expenses.store');
    Route::get('inventory', [InventoryMovementController::class, 'index'])->middleware('permission:inventory.view')->name('inventory.index');
    Route::prefix('inventory/locations')->name('inventory.locations.')->middleware('permission:inventory.view')->group(function (): void {
        Route::get('/', [WarehouseLocationController::class, 'index'])->name('index');
        Route::get('{warehouse}', [WarehouseLocationController::class, 'show'])->whereNumber('warehouse')->name('show');
        Route::get('{warehouse}/{location}/edit', [WarehouseLocationController::class, 'edit'])->whereNumber(['warehouse', 'location'])->middleware('permission:inventory.movements')->name('edit');
        Route::put('{warehouse}/{location}', [WarehouseLocationController::class, 'update'])->whereNumber(['warehouse', 'location'])->middleware('permission:inventory.movements')->name('update');
        Route::post('{warehouse}', [WarehouseLocationController::class, 'store'])->whereNumber('warehouse')->middleware('permission:inventory.movements')->name('store');
    });
    Route::get('inventory/transfers/create', [InventoryMovementController::class, 'createTransfer'])->middleware('permission:inventory.movements')->name('inventory.transfers.create');
    Route::post('inventory/transfers', [InventoryMovementController::class, 'storeTransfer'])->middleware('permission:inventory.movements')->name('inventory.transfers.store');
    Route::get('inventory/adjustment', [InventoryMovementController::class, 'adjustment'])->middleware('permission:inventory.movements')->name('inventory.adjustment');
    Route::post('inventory/adjustment', [InventoryMovementController::class, 'storeAdjustment'])->middleware('permission:inventory.movements')->name('inventory.adjustment.store');
    Route::get('inventory/defragment', [InventoryMovementController::class, 'defragment'])->middleware('permission:inventory.movements')->name('inventory.defragment');
    Route::post('inventory/defragment', [InventoryMovementController::class, 'storeDefragmentation'])->middleware('permission:inventory.movements')->name('inventory.defragment.store');
    Route::get('inventory/kardex', [KardexController::class, 'index'])->middleware('permission:inventory.view')->name('inventory.kardex');
    Route::get('inventory/kardex/{product}', [KardexController::class, 'show'])->middleware('permission:inventory.view')->name('inventory.kardex.show');
    Route::get('accounts-payable', [AccountsPayableController::class, 'index'])->name('accounts-payable.index');
    Route::get('accounts-payable/{purchase}', [AccountsPayableController::class, 'show'])->name('accounts-payable.show');
    Route::post('accounts-payable/{purchase}/classify', [AccountsPayableController::class, 'classify'])->name('accounts-payable.classify');
    Route::post('accounts-payable/{purchase}/payments', [AccountsPayableController::class, 'pay'])->name('accounts-payable.pay');
    Route::post('accounts-payable/{purchase}/payments/{payment}/void', [AccountsPayableController::class, 'voidPayment'])->name('accounts-payable.void');
    Route::resource('suppliers', SupplierController::class);
    Route::get('purchases/expiries', [PurchaseController::class, 'expiries'])->name('purchases.expiries');
    Route::get('purchases/catalog', [PurchaseController::class, 'catalog'])->name('purchases.catalog');
    Route::delete('purchases/{purchase}', [PurchaseController::class, 'destroy'])->name('purchases.destroy');
    Route::get('purchases/{purchase}/edit', [PurchaseController::class, 'create'])->name('purchases.edit');
    Route::resource('purchases', PurchaseController::class)->only(['index', 'create', 'store', 'show']);
    Route::post('purchases/{purchase}/void', [PurchaseController::class, 'void'])->middleware('permission:purchases.void')->name('purchases.void');
    Route::get('sales', [SaleController::class, 'index'])->middleware('permission:sales.view')->name('sales.index');
    Route::post('sales/cash-registers/{cashRegister}/close', [SaleController::class, 'closeRegister'])->name('sales.cash-registers.close');
    Route::get('sales/cash-registers/{cashRegister}', [SaleController::class, 'show'])->middleware('permission:sales.view')->name('sales.cash-registers.show');
    Route::post('sales/{sale}/void', [SaleController::class, 'void'])->middleware('permission:sales.void')->name('sales.void');
    Route::get('reports', [ReportController::class, 'index'])->middleware('permission:reports.view')->name('reports.index');
    Route::get('reports/print', [ReportController::class, 'print'])->middleware('permission:reports.view')->name('reports.print');
    Route::prefix('datatables')->name('datatables.')->group(function (): void {
        Route::get('roles', [AdminDataTableController::class, 'roles'])->name('roles');
        Route::get('permissions', [AdminDataTableController::class, 'permissions'])->name('permissions');
        Route::get('products', [AdminDataTableController::class, 'products'])->name('products');
        Route::get('product-presentations', [AdminDataTableController::class, 'productPresentations'])->name('product-presentations');
        Route::get('categories', [AdminDataTableController::class, 'categories'])->name('categories');
        Route::get('suppliers', [AdminDataTableController::class, 'suppliers'])->name('suppliers');
        Route::get('purchases', [AdminDataTableController::class, 'purchases'])->name('purchases');
        Route::get('sales', [AdminDataTableController::class, 'sales'])->name('sales');
        Route::get('audits', [AdminDataTableController::class, 'audits'])->name('audits');
        Route::get('stock', [AdminDataTableController::class, 'stock'])->name('stock');
        Route::get('kardex', [AdminDataTableController::class, 'kardex'])->name('kardex');
        Route::get('measurement-units', [AdminDataTableController::class, 'measurementUnits'])->name('measurement-units');
        Route::get('payment-methods', [AdminDataTableController::class, 'paymentMethods'])->name('payment-methods');
    });
    foreach (array_keys(MedicineCatalogController::CATALOGS) as $catalog) {
        Route::get("$catalog/data", [MedicineCatalogController::class, 'data'])->name("datatables.$catalog");
        Route::resource($catalog, MedicineCatalogController::class)->parameters([$catalog => 'id']);
    }
    Route::resource('categories', CategoryController::class);
    Route::resource('measurement-units', MeasurementUnitController::class);
    Route::resource('payment-methods', PaymentMethodController::class);
    Route::resource('product-presentations', ProductPresentationController::class);
    Route::middleware('permission:products.update')->group(function (): void {
        Route::get('prices', [PriceController::class, 'index'])->name('prices.index');
        Route::get('prices/{product}', [PriceController::class, 'show'])->name('prices.show');
        Route::post('prices/{product}', [PriceController::class, 'calculate'])->name('prices.calculate');
    });
    Route::post('products/liname', [ProductController::class, 'importLiname'])->name('products.liname.import');
    Route::post('products/ingredients', [ProductController::class, 'storeIngredient'])->name('products.ingredients.store');
    Route::get('products/lookup', [ProductController::class, 'lookup'])->name('products.lookup');
    Route::get('products/{product}/variants', [ProductController::class, 'variants'])->name('products.variants');
    Route::patch('products/{product}/variants/{variant}', [ProductController::class, 'setVariantStatus'])->name('products.variants.status');
    Route::post('products/preview', [ProductController::class, 'previewStore'])->name('products.preview.store');
    Route::put('products/{product}/preview', [ProductController::class, 'previewUpdate'])->name('products.preview.update');
    Route::resource('products', ProductController::class);
    Route::prefix('users')->name('users.')->group(function (): void {
        Route::get('/', [UserController::class, 'index'])->middleware('permission:users.view')->name('index');
        Route::get('create', [UserController::class, 'create'])->middleware('permission:users.create')->name('create');
        Route::post('/', [UserController::class, 'store'])->middleware('permission:users.create')->name('store');
        Route::get('{user}', [UserController::class, 'show'])->middleware('permission:users.view')->withTrashed()->name('show');
        Route::get('{user}/edit', [UserController::class, 'edit'])->middleware('permission:users.edit')->name('edit');
        Route::put('{user}', [UserController::class, 'update'])->middleware('permission:users.edit')->name('update');
        Route::patch('{user}/toggle-status', [UserController::class, 'toggleStatus'])->middleware('permission:users.edit')->name('toggle-status');
        Route::get('{user}/change-password', [UserController::class, 'changePasswordForm'])->middleware('permission:users.change-password')->name('change-password.form');
        Route::patch('{user}/change-password', [UserController::class, 'changePassword'])->middleware('permission:users.change-password')->name('change-password');
        Route::get('{user}/roles', [UserController::class, 'rolesForm'])->middleware('permission:users.assign-roles')->name('roles.form');
        Route::patch('{user}/assign-roles', [UserController::class, 'assignRoles'])->middleware('permission:users.assign-roles')->name('assign-roles');
        Route::delete('{user}', [UserController::class, 'destroy'])->middleware('permission:users.delete')->name('destroy');
        Route::patch('{user}/restore', [UserController::class, 'restore'])->middleware('permission:users.restore')->name('restore');
    });
    Route::prefix('roles')->name('roles.')->group(function (): void {
        Route::get('/', [RoleController::class, 'index'])->middleware('permission:roles.view')->name('index');
        Route::get('create', [RoleController::class, 'create'])->middleware('permission:roles.create')->name('create');
        Route::post('/', [RoleController::class, 'store'])->middleware('permission:roles.create')->name('store');
        Route::get('{role}', [RoleController::class, 'show'])->middleware('permission:roles.view')->name('show');
        Route::get('{role}/edit', [RoleController::class, 'edit'])->middleware('permission:roles.edit')->name('edit');
        Route::put('{role}', [RoleController::class, 'update'])->middleware('permission:roles.edit')->name('update');
        Route::get('{role}/permissions', [RoleController::class, 'permissionsForm'])->middleware('permission:roles.assign-permissions')->name('permissions.form');
        Route::patch('{role}/permissions', [RoleController::class, 'assignPermissions'])->middleware('permission:roles.assign-permissions')->name('permissions');
        Route::delete('{role}', [RoleController::class, 'destroy'])->middleware('permission:roles.delete')->name('destroy');
    });
    Route::resource('permissions', PermissionController::class)
        ->middlewareFor(['index', 'show'], 'permission:permissions.view')
        ->middlewareFor(['create', 'store'], 'permission:permissions.create')
        ->middlewareFor(['edit', 'update'], 'permission:permissions.edit')
        ->middlewareFor(['destroy'], 'permission:permissions.delete');
});
