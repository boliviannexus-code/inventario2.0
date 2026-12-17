<?php

namespace App\Models;

class PharmaceuticalForm extends MedicineCatalogEntry
{
    public function products(): \Illuminate\Database\Eloquent\Relations\HasManyThrough
    {
        return $this->hasManyThrough(Product::class, LegacyProductDetail::class, 'pharmaceutical_form_id', 'id', 'id', 'product_id');
    }
}
