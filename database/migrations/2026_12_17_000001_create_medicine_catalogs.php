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
        foreach (['pharmaceutical_forms', 'concentrations'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
                $t->string('name');
                $t->string('source_name')->nullable();
                $t->boolean('is_active')->default(true);
                $t->timestamps();
                $t->softDeletes();
                $t->unique(['company_id', 'name']);
                $t->unique(['company_id', 'source_name']);
            });
        }
        Schema::table('products', function (Blueprint $t) {
            $t->foreignId('pharmaceutical_form_id')->nullable()->constrained();
            $t->foreignId('concentration_id')->nullable()->constrained();
        });
        foreach (['pharmaceutical-forms', 'concentrations'] as $catalog) {
            foreach (['view', 'create', 'update', 'delete'] as $action) {
                $permission = Permission::findOrCreate("$catalog.$action");
                foreach (Role::whereIn('name', ['admin', 'super_admin'])->get() as $role) {
                    $role->givePermissionTo($permission);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->dropConstrainedForeignId('pharmaceutical_form_id');
            $t->dropConstrainedForeignId('concentration_id');
        });
        Schema::dropIfExists('concentrations');
        Schema::dropIfExists('pharmaceutical_forms');
        Permission::where('name', 'like', 'pharmaceutical-forms.%')->orWhere('name', 'like', 'concentrations.%')->get()->each->delete();
    }
};
