<?php

use App\Services\IngredientCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('active_ingredients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('normalized_name');
            $table->timestamp('created_at');
        });
        DB::statement('CREATE UNIQUE INDEX active_ingredients_company_name ON active_ingredients (coalesce(company_id, 0), normalized_name)');

        $catalog = app(IngredientCatalog::class);
        $rows = DB::table('variant_components as c')->join('product_variants as v', 'v.id', '=', 'c.product_variant_id')
            ->select('v.company_id', 'c.ingredient')->distinct()->orderBy('c.ingredient')->orderBy('v.company_id')->lazy();
        foreach ($rows as $row) {
            if (filled($row->ingredient)) {
                $catalog->remember($row->company_id, $row->ingredient);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('active_ingredients');
    }
};
