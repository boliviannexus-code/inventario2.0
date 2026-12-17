<?php

namespace App\Models;

class Concentration extends MedicineCatalogEntry
{
    public function products(): \Illuminate\Database\Eloquent\Relations\HasManyThrough
    {
        return $this->hasManyThrough(Product::class, LegacyProductDetail::class, 'concentration_id', 'id', 'id', 'product_id');
    }
}
