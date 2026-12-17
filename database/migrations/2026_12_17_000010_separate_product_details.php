<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const FIELDS = ['barcode', 'measurement_unit_id', 'purchase_price', 'sale_price', 'minimum_stock',
        'pharmaceutical_form_id', 'concentration_id', 'liname_code', 'atq_code'];

    private function detailColumns(Blueprint $table): void
    {
        $table->string('barcode')->nullable();
        $table->foreignId('measurement_unit_id')->nullable()->constrained();
        $table->decimal('purchase_price', 12, 2)->default(0);
        $table->decimal('sale_price', 12, 2)->default(0);
        $table->integer('minimum_stock')->default(0);
        $table->foreignId('pharmaceutical_form_id')->nullable()->constrained();
        $table->foreignId('concentration_id')->nullable()->constrained();
        $table->string('liname_code', 20)->nullable();
        $table->string('atq_code', 20)->nullable();
        $table->unique(['company_id', 'barcode']);
        $table->unique(['company_id', 'liname_code']);
    }

    public function up(): void
    {
        Schema::create('legacy_product_details', function (Blueprint $table) {
            $table->foreignId('product_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->nullable();
            $this->detailColumns($table);
        });
        DB::table('legacy_product_details')->insertUsing(
            ['product_id', 'company_id', ...self::FIELDS],
            DB::table('products')->select(['id', 'company_id', ...self::FIELDS])
        );
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(self::FIELDS);
            $table->renameColumn('image_path', 'image');
            $table->renameColumn('is_active', 'active');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->renameColumn('image', 'image_path');
            $table->renameColumn('active', 'is_active');
            $this->detailColumns($table);
        });
        $columns = implode(', ', self::FIELDS);
        $source = 'd.'.implode(', d.', self::FIELDS);
        DB::statement("UPDATE products p SET ($columns) = ($source) FROM legacy_product_details d WHERE p.id = d.product_id");
        Schema::dropIfExists('legacy_product_details');
    }
};
