<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductVariant extends Model
{
    public const DISPENSING_OPTIONS = ['Venta libre', 'Con receta', 'Receta retenida'];

    protected $guarded = ['id'];

    public function form()
    {
        return $this->belongsTo(PharmaceuticalForm::class, 'pharmaceutical_form_id');
    }

    public function formulation()
    {
        return $this->belongsTo(MedicineFormulation::class, 'medicine_formulation_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function manufacturer()
    {
        return $this->belongsTo(Manufacturer::class);
    }

    public function packs()
    {
        return $this->hasMany(ProductPresentation::class);
    }

    public function components()
    {
        return $this->hasMany(VariantComponent::class)->orderBy('id');
    }

    public function settings()
    {
        return $this->hasMany(VariantBranch::class);
    }

    public function readyForSale(?ProductType $type, $price, $baseUnit, $components): bool
    {
        if (! $type || $price <= 0 || ($type->tracks_inventory && $type->code !== 'SERVICE' && ! $baseUnit)) {
            return false;
        }

        return $type->code !== 'MEDICINE' || ($this->dispensing && $this->pharmaceutical_form_id
            && $components->isNotEmpty() && $components->every(fn ($row) => ! empty($row['concentration_id'])));
    }

    public function scopeSellable($query)
    {
        return $query->where('ready', true)
            ->whereHas('packs', fn ($q) => $q->where('kind', 'base')->where('is_active', true))
            ->whereHas('product.productType', fn ($type) => $type->where('active', true)
                ->where(fn ($q) => $q->where('allows_fraction', true)->orWhere('product_variants.fractional', false)))
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', today()));
    }
}
