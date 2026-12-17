<?php

namespace App\Models;

use App\Models\Concerns\AuditsCompanyChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

abstract class MedicineCatalogEntry extends Model implements Auditable
{
    use AuditsCompanyChanges, SoftDeletes;

    protected $fillable = ['company_id', 'name', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function products(): HasMany|\Illuminate\Database\Eloquent\Relations\HasManyThrough
    {
        return $this->hasMany(Product::class);
    }
}
