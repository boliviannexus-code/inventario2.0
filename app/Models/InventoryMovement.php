<?php

namespace App\Models;

use App\Enums\InventoryMovementType;
use App\Models\Concerns\AuditsCompanyChanges;
use App\Models\Concerns\HasStockOrigin;
use App\Services\StockLedger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Contracts\Auditable;

class InventoryMovement extends Model implements Auditable
{
    use AuditsCompanyChanges, HasStockOrigin;

    protected static function booted(): void
    {
        static::creating([StockLedger::class, 'value']);
        static::created([StockLedger::class, 'project']);
    }

    protected $fillable = [
        'source_supplier_id', 'source_manufacturer_id',
        'product_batch_id', 'product_variant_id', 'warehouse_location_id', 'location_level', 'inventory_value', 'average_cost',
        'product_id',
        'presentation_id',
        'presentation_name',
        'warehouse_id',
        'user_id',
        'type',
        'quantity',
        'package_quantity',
        'units_per_package',
        'reference_id',
        'reference_type',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'type' => InventoryMovementType::class,
            'quantity' => 'integer',
            'package_quantity' => 'integer',
            'units_per_package' => 'integer',
        ];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProductBatch::class, 'product_batch_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(WarehouseLocation::class, 'warehouse_location_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function presentation(): BelongsTo
    {
        return $this->belongsTo(Presentation::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
