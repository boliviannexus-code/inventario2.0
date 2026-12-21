<?php

namespace App\Models\Concerns;

use App\Models\Manufacturer;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait HasStockOrigin
{
    public function sourceSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'source_supplier_id')->withTrashed();
    }

    public function sourceManufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class, 'source_manufacturer_id')->withTrashed();
    }

    public function originLabel(): string
    {
        if ($this->source_supplier_id) {
            return 'Distribuidor · '.$this->sourceSupplier?->name;
        }
        if ($this->source_manufacturer_id) {
            return 'Laboratorio · '.$this->sourceManufacturer?->name;
        }

        return 'Origen no identificado';
    }
}
