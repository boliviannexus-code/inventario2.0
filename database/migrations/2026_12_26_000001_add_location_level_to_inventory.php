<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OLD_KEY = 'warehouse_id,product_id,presentation_id,product_variant_id,product_batch_id,warehouse_location_id,units_per_package,source_supplier_id,source_manufacturer_id';
    private const NEW_KEY = 'warehouse_id,product_id,presentation_id,product_variant_id,product_batch_id,warehouse_location_id,location_level,units_per_package,source_supplier_id,source_manufacturer_id';

    public function up(): void
    {
        foreach (['purchase_details', 'inventory_movements', 'inventory_stock'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedInteger('location_level')->nullable());
        }
        DB::statement('DROP INDEX stock_identity');
        DB::statement('CREATE UNIQUE INDEX stock_identity ON inventory_stock ('.self::NEW_KEY.') NULLS NOT DISTINCT');
    }

    public function down(): void
    {
        // Do not silently merge stock balances held on different levels.
        if (DB::table('inventory_stock')->selectRaw('count(*)')->groupByRaw(self::OLD_KEY)->havingRaw('count(*) > 1')->exists()) {
            throw new RuntimeException('No se puede revertir: hay saldos separados por nivel.');
        }
        DB::statement('DROP INDEX stock_identity');
        DB::statement('CREATE UNIQUE INDEX stock_identity ON inventory_stock ('.self::OLD_KEY.') NULLS NOT DISTINCT');
        foreach (['purchase_details', 'inventory_movements', 'inventory_stock'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('location_level'));
        }
    }
};
