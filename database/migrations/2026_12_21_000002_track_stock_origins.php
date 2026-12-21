<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const KEY = 'warehouse_id, product_id, presentation_id, product_variant_id, product_batch_id, warehouse_location_id, units_per_package';

    public function up(): void
    {
        foreach (['inventory_movements', 'inventory_stock'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('source_supplier_id')->nullable()->constrained('suppliers');
                $t->foreignId('source_manufacturer_id')->nullable()->constrained('manufacturers');
            });
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_one_source CHECK (source_supplier_id IS NULL OR source_manufacturer_id IS NULL)");
        }

        // Opening packages moves units between presentations within the same lot.
        // Infer an origin only for reconciled balances with one known source.
        DB::statement(<<<'SQL'
            CREATE TEMP TABLE known_stock_sources ON COMMIT DROP AS
            WITH movements AS (
                SELECT m.warehouse_id, m.product_id, m.product_variant_id, m.product_batch_id, m.warehouse_location_id,
                       sum(m.quantity) AS balance, max(p.supplier_id) AS supplier_id, max(p.manufacturer_id) AS manufacturer_id
                FROM inventory_movements m
                LEFT JOIN purchases p ON m.reference_type='purchase' AND m.reference_id=p.id AND p.warehouse_id=m.warehouse_id
                GROUP BY 1,2,3,4,5
                HAVING coalesce(sum(m.quantity) FILTER (WHERE m.reference_type='sale_unpack'),0)=0
                   AND bool_and(coalesce(m.reference_type='sale_unpack',false) OR p.supplier_id IS NOT NULL
                                OR p.manufacturer_id IS NOT NULL) FILTER (WHERE m.quantity > 0)
                   AND count(DISTINCT (p.supplier_id,p.manufacturer_id)) FILTER (WHERE p.id IS NOT NULL) = 1
            )
            SELECT m.* FROM movements m JOIN inventory_stock s
                ON s.warehouse_id=m.warehouse_id AND s.product_id=m.product_id
                AND s.product_variant_id IS NOT DISTINCT FROM m.product_variant_id
                AND s.product_batch_id IS NOT DISTINCT FROM m.product_batch_id
                AND s.warehouse_location_id IS NOT DISTINCT FROM m.warehouse_location_id
            GROUP BY 1,2,3,4,5,6,7,8 HAVING sum(s.quantity)=m.balance
            SQL);
        foreach (['inventory_stock', 'inventory_movements'] as $table) {
            DB::statement("UPDATE {$table} t SET source_supplier_id=k.supplier_id, source_manufacturer_id=k.manufacturer_id
                FROM known_stock_sources k WHERE t.warehouse_id=k.warehouse_id AND t.product_id=k.product_id
                AND t.product_variant_id IS NOT DISTINCT FROM k.product_variant_id
                AND t.product_batch_id IS NOT DISTINCT FROM k.product_batch_id
                AND t.warehouse_location_id IS NOT DISTINCT FROM k.warehouse_location_id");
        }
        DB::statement('DROP INDEX stock_identity');
        DB::statement('CREATE UNIQUE INDEX stock_identity ON inventory_stock('.self::KEY.', source_supplier_id, source_manufacturer_id) NULLS NOT DISTINCT');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX stock_identity');
        DB::statement('CREATE TEMP TABLE merged_balances ON COMMIT DROP AS SELECT min(id) id, sum(quantity) quantity FROM inventory_stock GROUP BY '.self::KEY);
        DB::statement('DELETE FROM inventory_stock WHERE id NOT IN (SELECT id FROM merged_balances)');
        DB::statement('UPDATE inventory_stock s SET quantity=m.quantity FROM merged_balances m WHERE s.id=m.id');
        foreach (['inventory_movements', 'inventory_stock'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropConstrainedForeignId('source_supplier_id');
                $t->dropConstrainedForeignId('source_manufacturer_id');
            });
        }
        DB::statement('CREATE UNIQUE INDEX stock_identity ON inventory_stock('.self::KEY.') NULLS NOT DISTINCT');
    }
};
