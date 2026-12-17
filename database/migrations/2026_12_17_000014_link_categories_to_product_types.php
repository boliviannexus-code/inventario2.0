<?php

use App\Services\PharmacyCategories;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('category_product_type', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_type_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['category_id', 'product_type_id']);
            $table->index('product_type_id');
        });

        $catalog = app(PharmacyCategories::class);
        foreach (DB::table('categories')->distinct()->pluck('company_id') as $id) {
            $catalog->linkTypes($id);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('category_product_type');
    }
};
