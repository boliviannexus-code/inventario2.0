<?php

namespace App\Models;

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

    protected $fillable = ['company_id', 'name', 'code', 'tracks_inventory', 'requires_batch', 'requires_expiration', 'active'];

    protected $casts = [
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
                    'tracks_inventory' => $code !== 'SERVICE',
                    'requires_batch' => in_array($code, ['MEDICINE', 'MEDICAL_DEVICE', 'SUPPLEMENT', 'COSMETIC'], true),
                    'requires_expiration' => in_array($code, ['MEDICINE', 'SUPPLEMENT', 'COSMETIC'], true),
                    'active' => true,
                ]
            );
        }
    }
}
