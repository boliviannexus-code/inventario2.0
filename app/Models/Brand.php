<?php

namespace App\Models;

use Illuminate\Support\Facades\Storage;

class Brand extends MedicineCatalogEntry
{
    protected $fillable = ['company_id', 'name', 'description', 'logo', 'active'];

    protected $casts = ['active' => 'boolean'];

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo ? Storage::disk('public')->url($this->logo) : null;
    }
}
