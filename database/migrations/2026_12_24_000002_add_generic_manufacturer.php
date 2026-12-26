<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manufacturers', fn (Blueprint $table) => $table->foreignId('country_id')->nullable()->change());
        DB::statement("CREATE UNIQUE INDEX manufacturers_generic_company ON manufacturers (company_id) WHERE country_id IS NULL AND name = 'Genérico' AND deleted_at IS NULL");
        DB::statement("INSERT INTO manufacturers (company_id, name, country_id, active, created_at, updated_at) SELECT id, 'Genérico', NULL, true, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP FROM companies ON CONFLICT DO NOTHING");
        DB::statement("UPDATE product_variants AS variant SET manufacturer_id = generic.id, commercial_name = product.name
            FROM products AS product, manufacturers AS generic
            WHERE variant.product_id = product.id AND generic.company_id = variant.company_id
              AND generic.name = 'Genérico' AND generic.country_id IS NULL AND generic.deleted_at IS NULL
              AND variant.liname_code IS NOT NULL AND variant.manufacturer_id IS NULL
              AND variant.commercial_name IS NULL AND product.manufacturer_id IS NULL");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS manufacturers_generic_company');
    }
};
