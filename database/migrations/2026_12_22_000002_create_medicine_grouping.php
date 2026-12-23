<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medicine_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->string('identity', 64);
            $table->string('name');
            $table->json('ingredients');
            $table->timestamps();
            $table->unique(['company_id', 'identity']);
        });
        Schema::create('medicine_formulations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medicine_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pharmaceutical_form_id')->constrained();
            $table->string('identity', 64);
            $table->string('liname_code', 20)->nullable();
            $table->timestamps();
            $table->unique(['medicine_group_id', 'identity']);
        });
        Schema::table('product_variants', function (Blueprint $table) {
            $table->foreignId('medicine_formulation_id')->nullable()->constrained()->nullOnDelete();
        });
        app(\App\Services\MedicineGrouping::class)->backfill();
    }

    public function down(): void
    {
        Schema::table('product_variants', fn (Blueprint $table) => $table->dropConstrainedForeignId('medicine_formulation_id'));
        Schema::dropIfExists('medicine_formulations');
        Schema::dropIfExists('medicine_groups');
    }
};
