<?php

namespace App\Models;

use App\Models\Concerns\AuditsCompanyChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Contracts\Auditable;

class PurchaseDetail extends Model implements Auditable
{
    use AuditsCompanyChanges;

    protected $fillable = [
        'product_batch_id', 'product_variant_id', 'warehouse_location_id', 'location_level', 'month_only', 'base_cost',
        'purchase_id', 'batch_number', 'expires_on',
        'product_id',
        'presentation_id',
        'presentation_name',
        'package_quantity',
        'units_per_package',
        'quantity',
        'cost_by_total',
        'unit_price',
        'subtotal',
    ];

    protected function casts(): array
    {
        return [
            'package_quantity' => 'integer',
            'units_per_package' => 'integer',
            'quantity' => 'integer',
            'cost_by_total' => 'boolean',
            'unit_price' => 'decimal:2',
            'subtotal' => 'decimal:2',
        ];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function location()
    {
        return $this->belongsTo(WarehouseLocation::class, 'warehouse_location_id');
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function presentation(): BelongsTo
    {
        return $this->belongsTo(Presentation::class);
    }
}
