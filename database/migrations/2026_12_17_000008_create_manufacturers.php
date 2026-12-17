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
        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->char('code', 2)->unique();
            $table->string('name');
        });
        Schema::create('manufacturers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->foreignId('country_id')->constrained();
            $table->string('website')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'country_id', 'name']);
        });
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('manufacturer_id')->nullable()->constrained();
        });
        foreach (['view', 'create', 'update', 'delete'] as $action) {
            $permission = Permission::findOrCreate("manufacturers.$action");
            foreach (Role::whereIn('name', ['admin', 'super_admin'])->get() as $role) {
                $role->givePermissionTo($permission);
            }
        }
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropConstrainedForeignId('manufacturer_id'));
        Schema::dropIfExists('manufacturers');
        Schema::dropIfExists('countries');
        Permission::where('name', 'like', 'manufacturers.%')->get()->each->delete();
    }
};
