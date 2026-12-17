<?php

namespace App\Models;

use App\Models\Concerns\AuditsCompanyChanges;
use Database\Factories\MeasurementUnitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class MeasurementUnit extends Model implements Auditable
{
    /** @use HasFactory<MeasurementUnitFactory> */
    use AuditsCompanyChanges, HasFactory, SoftDeletes;

    public const TYPES = ['Cantidad', 'Empaque', 'Masa', 'Volumen', 'Actividad biológica', 'Proporción', 'Longitud'];

    protected $fillable = [
        'name',
        'company_id',
        'abbreviation',
        'type',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function products(): \Illuminate\Database\Eloquent\Relations\HasManyThrough
    {
        return $this->hasManyThrough(Product::class, LegacyProductDetail::class, 'measurement_unit_id', 'id', 'id', 'product_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
