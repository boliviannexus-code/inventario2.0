<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductPresentation extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    public function unit()
    {
        return $this->belongsTo(MeasurementUnit::class, 'measurement_unit_id');
    }

    public function presentation()
    {
        return $this->belongsTo(Presentation::class);
    }

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function codes()
    {
        return $this->hasMany(ProductBarcode::class)->orderBy('id');
    }

    public function prices()
    {
        return $this->hasMany(PresentationPrice::class);
    }
}
