<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 50);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'name']);
            $table->unique(['company_id', 'code']);
        });
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('product_type_id')->nullable()->constrained();
        });
        foreach (['view', 'create', 'update', 'delete'] as $action) {
            $permission = Permission::findOrCreate("product-types.$action");
            foreach (Role::whereIn('name', ['admin', 'super_admin'])->get() as $role) {
                $role->givePermissionTo($permission);
            }
        }
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropConstrainedForeignId('product_type_id'));
        Schema::dropIfExists('product_types');
        Permission::where('name', 'like', 'product-types.%')->get()->each->delete();
    }
};
