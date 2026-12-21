<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_price_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            // Keep the original identifiers even if a presentation is later replaced.
            $table->unsignedBigInteger('product_variant_id')->nullable();
            $table->unsignedBigInteger('product_presentation_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('presentation_name');
            $table->string('cost_source');
            $table->string('method');
            $table->decimal('percentage', 9, 2);
            $table->decimal('rounding_step', 12, 2);
            $table->string('rounding_mode');
            $table->decimal('cost', 26, 12);
            $table->decimal('previous_price', 12, 2)->nullable();
            $table->decimal('sale_price', 12, 2);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['product_id', 'product_presentation_id', 'id'], 'price_change_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_price_changes');
    }
};
