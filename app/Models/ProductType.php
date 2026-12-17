<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ProductType extends MedicineCatalogEntry
{
    public const DEFAULTS = [
        'STANDARD' => 'Producto comercial',
        'MEDICINE' => 'Medicamento',
        'MEDICAL_DEVICE' => 'Dispositivo médico',
        'SUPPLEMENT' => 'Suplemento nutricional',
        'COSMETIC' => 'Cosmético',
        'SERVICE' => 'Servicio',
    ];

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class)->withTimestamps();
    }

    protected $fillable = ['company_id', 'name', 'code', 'allows_fraction', 'requires_registration', 'tracks_inventory', 'requires_batch', 'requires_expiration', 'active'];

    protected $casts = [
        'allows_fraction' => 'boolean', 'requires_registration' => 'boolean',
        'tracks_inventory' => 'boolean',
        'requires_batch' => 'boolean',
        'requires_expiration' => 'boolean',
        'active' => 'boolean',
    ];

    public static function initialize(?int $companyId): void
    {
        foreach (self::DEFAULTS as $code => $name) {
            self::withTrashed()->firstOrCreate(
                ['company_id' => $companyId, 'code' => $code],
                [
                    'name' => $name,
                    'allows_fraction' => in_array($code, ['STANDARD', 'MEDICINE'], true),
                    'requires_registration' => $code === 'MEDICINE',
                    'tracks_inventory' => $code !== 'SERVICE',
                    'requires_batch' => in_array($code, ['MEDICINE', 'MEDICAL_DEVICE', 'SUPPLEMENT', 'COSMETIC'], true),
                    'requires_expiration' => in_array($code, ['MEDICINE', 'SUPPLEMENT', 'COSMETIC'], true),
                    'active' => true,
                ]
            );
        }
    }
}
