<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->string('payment_condition')->nullable();
            $table->date('payment_due_date')->nullable();
            $table->decimal('draft_initial_payment', 12, 2)->nullable();
            $table->string('draft_payment_method')->nullable();
        });
        Schema::create('purchase_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('paid_on');
            $table->string('method');
            $table->string('reference')->nullable();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('void_reason')->nullable();
            $table->timestamps();
            $table->index(['purchase_id', 'voided_at']);
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permissions = ['accounts-payable.view', 'accounts-payable.pay', 'accounts-payable.void'];
        foreach ($permissions as $permission) Permission::findOrCreate($permission);
        foreach (['admin', 'super_admin', 'manager'] as $role) Role::where('name', $role)->first()?->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
    public function down(): void
    {
        foreach (['accounts-payable.view', 'accounts-payable.pay', 'accounts-payable.void'] as $permission) Permission::where('name', $permission)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Schema::dropIfExists('purchase_payments');
        Schema::table('purchases', fn (Blueprint $table) => $table->dropColumn(['payment_condition', 'payment_due_date', 'draft_initial_payment', 'draft_payment_method']));
    }
};
