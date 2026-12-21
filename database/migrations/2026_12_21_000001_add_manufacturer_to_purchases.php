<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->foreignId('manufacturer_id')->nullable()->constrained()->restrictOnDelete();
        });
        DB::statement('ALTER TABLE purchases ADD CONSTRAINT purchases_single_source CHECK (supplier_id IS NULL OR manufacturer_id IS NULL)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE purchases DROP CONSTRAINT purchases_single_source');
        Schema::table('purchases', fn (Blueprint $table) => $table->dropConstrainedForeignId('manufacturer_id'));
    }
};
