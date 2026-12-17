<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LegacyProductDetail extends Model
{
    protected $primaryKey = 'product_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $casts = ['purchase_price' => 'decimal:2', 'sale_price' => 'decimal:2'];

    public function measurementUnit(): BelongsTo
    {
        return $this->belongsTo(MeasurementUnit::class);
    }

    public function pharmaceuticalForm(): BelongsTo
    {
        return $this->belongsTo(PharmaceuticalForm::class);
    }

    public function concentration(): BelongsTo
    {
        return $this->belongsTo(Concentration::class);
    }
}
