<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Manufacturer extends MedicineCatalogEntry
{
    protected $fillable = ['company_id', 'name', 'country_id', 'website', 'active'];

    protected $casts = ['active' => 'boolean'];

    public function isGeneric(): bool
    {
        return $this->country_id === null && $this->name === 'Genérico';
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }
}
