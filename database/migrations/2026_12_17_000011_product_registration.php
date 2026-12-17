<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_variants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('sku');
            $t->boolean('is_default');
            $t->boolean('fractional')->default(false);
            $t->boolean('batch')->default(false);
            $t->boolean('expiration')->default(false);
            $t->string('rotation')->nullable();
            $t->foreignId('country_id')->nullable()->constrained();
            $t->foreignId('pharmaceutical_form_id')->nullable()->constrained();
            foreach (['dispensing', 'routes', 'release', 'registration', 'storage', 'attributes'] as $field) {
                $t->string($field)->nullable();
            }
            $t->date('valid_until')->nullable();
            $t->boolean('verified')->default(false);
            $t->boolean('ready')->default(false);
            $t->timestamps();
            $t->unique(['product_id', 'name']);
        });
        DB::statement('CREATE UNIQUE INDEX variant_sku ON product_variants (coalesce(company_id,0),lower(sku))');
        DB::statement('CREATE UNIQUE INDEX variant_default ON product_variants(product_id) WHERE is_default');
        Schema::table('product_presentations', function (Blueprint $t) {
            $t->dropUnique(['product_id', 'name']);
            $t->foreignId('product_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('measurement_unit_id')->nullable()->constrained();
            $t->foreignId('presentation_id')->nullable()->constrained();
            $t->string('kind')->nullable();
            $t->unique(['product_variant_id', 'kind']);
        });
        Schema::create('product_barcodes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained();
            $t->foreignId('product_presentation_id')->constrained()->cascadeOnDelete();
            $t->string('code');
        });
        DB::statement('CREATE UNIQUE INDEX company_barcode ON product_barcodes(coalesce(company_id,0),code)');
        DB::statement('INSERT INTO product_barcodes(company_id,product_presentation_id,code) SELECT p.company_id,pp.id,pp.barcode FROM product_presentations pp JOIN products p ON p.id=pp.product_id WHERE pp.barcode IS NOT NULL');
        Schema::create('presentation_prices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_presentation_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->decimal('price', 12, 2);
            $t->unique(['product_presentation_id', 'name']);
        });
        Schema::create('variant_components', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $t->string('ingredient');
            $t->foreignId('concentration_id')->nullable()->constrained();
            $t->string('atq')->nullable();
        });
        Schema::create('variant_branches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('warehouse_location_id')->nullable()->constrained()->nullOnDelete();
            foreach (['minimum', 'maximum', 'reorder'] as $key) {
                $t->unsignedInteger($key)->nullable();
            }
            $t->unique(['product_variant_id', 'branch_id']);
        });
    }

    public function down(): void
    {
        foreach (['variant_branches', 'variant_components', 'presentation_prices', 'product_barcodes'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('product_presentations', function (Blueprint $t) {
            $t->dropColumn(['product_variant_id', 'measurement_unit_id', 'presentation_id', 'kind']);
            $t->unique(['product_id', 'name']);
        });
        Schema::dropIfExists('product_variants');
    }
};
