<?php

use App\Models\ProductVariant;
use App\Services\MedicineGrouping;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        ProductVariant::whereHas('formulation', fn ($query) => $query->whereNotNull('liname_code'))
            ->with(['product.productType', 'components.concentration', 'form'])->orderBy('id')
            ->chunkById(200, fn ($variants) => $variants->each(fn ($variant) => app(MedicineGrouping::class)->sync($variant)));
    }

    public function down(): void
    {
        // No se reconstruyen asociaciones que pudieron ser ambiguas.
    }
};
