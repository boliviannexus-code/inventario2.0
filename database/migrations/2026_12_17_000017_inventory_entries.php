<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $t) {
            $t->string('entry_type')->default('purchase');
            $t->uuid('entry_key')->nullable()->unique();
            $t->string('document')->nullable();
            $t->timestamp('confirmed_at')->nullable();
            $t->foreignId('confirmed_by')->nullable()->constrained('users');
            $t->timestamp('voided_at')->nullable();
            $t->foreignId('voided_by')->nullable()->constrained('users');
            $t->text('void_reason')->nullable();
        });
        Schema::create('product_batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained();
            $t->foreignId('product_variant_id')->nullable()->constrained();
            $t->string('number')->nullable();
            $t->date('expires_on')->nullable();
            $t->boolean('month_only')->default(false);
            $t->string('status')->default('available');
            $t->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX batch_identity ON product_batches(product_id,product_variant_id,number) NULLS NOT DISTINCT WHERE number IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX expiry_identity ON product_batches(product_id,product_variant_id,expires_on) NULLS NOT DISTINCT WHERE number IS NULL');
        Schema::table('purchase_details', function (Blueprint $t) {
            $t->boolean('month_only')->default(false);
            $t->decimal('base_cost', 24, 12)->nullable();
        });
        foreach (['purchase_details', 'inventory_movements', 'inventory_stock'] as $table) {
            $fields = function (Blueprint $t) use ($table) {
                if ($table === 'inventory_stock') {
                    $t->id();
                    $t->foreignId('warehouse_id')->constrained();
                    $t->foreignId('product_id')->constrained();
                    $t->foreignId('presentation_id')->nullable()->constrained();
                    $t->decimal('quantity', 22, 4);
                    $t->unsignedInteger('units_per_package');
                }
                if ($table === 'inventory_movements') {
                    $t->decimal('inventory_value', 26, 12)->default(0);
                    $t->decimal('average_cost', 24, 12)->default(0);
                }
                $t->foreignId('product_variant_id')->nullable()->constrained();
                $t->foreignId('product_batch_id')->nullable()->constrained();
                $t->foreignId('warehouse_location_id')->nullable()->constrained();
            };
            if ($table === 'inventory_stock') {
                Schema::create($table, $fields);
            } else {
                Schema::table($table, $fields);
            }
        }
        DB::statement('CREATE UNIQUE INDEX stock_identity ON inventory_stock(warehouse_id,product_id,presentation_id,product_variant_id,product_batch_id,warehouse_location_id,units_per_package) NULLS NOT DISTINCT');
        DB::statement('UPDATE inventory_movements m SET product_variant_id=p.product_variant_id FROM product_presentations p WHERE p.product_id=m.product_id AND p.presentation_id=m.presentation_id AND p.deleted_at IS NULL');
        DB::statement('INSERT INTO inventory_stock(warehouse_id,product_id,presentation_id,product_variant_id,units_per_package,quantity) SELECT warehouse_id,product_id,presentation_id,product_variant_id,coalesce(units_per_package,1),sum(quantity) FROM inventory_movements GROUP BY 1,2,3,4,5');
    }

    public function down(): void
    {
        Schema::drop('inventory_stock');
        foreach (['purchase_details', 'inventory_movements'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['product_variant_id', 'product_batch_id', 'warehouse_location_id', ...($table === 'purchase_details' ? ['base_cost', 'month_only'] : ['inventory_value', 'average_cost'])]));
        }
        Schema::drop('product_batches');
        Schema::table('purchases', fn (Blueprint $t) => $t->dropColumn(['entry_type', 'entry_key', 'document', 'confirmed_at', 'confirmed_by', 'voided_at', 'voided_by', 'void_reason']));
    }
};
