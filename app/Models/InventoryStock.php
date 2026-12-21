<?php

namespace App\Models;

use App\Models\Concerns\HasStockOrigin;
use Illuminate\Database\Eloquent\Model;

class InventoryStock extends Model
{
    use HasStockOrigin;

    protected $table = 'inventory_stock';

    public $timestamps = false;

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function presentation()
    {
        return $this->belongsTo(Presentation::class);
    }

    public function batch()
    {
        return $this->belongsTo(ProductBatch::class, 'product_batch_id');
    }

    public function location()
    {
        return $this->belongsTo(WarehouseLocation::class, 'warehouse_location_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function scopeAvailable($q)
    {
        return $q->leftJoin('product_batches as b', 'b.id', '=', 'inventory_stock.product_batch_id')
            ->leftJoin('product_variants as v', 'v.id', '=', 'inventory_stock.product_variant_id')
            ->join('products as item', 'item.id', '=', 'inventory_stock.product_id')
            ->leftJoin('product_types as kind', 'kind.id', '=', 'item.product_type_id')
            ->whereRaw('(kind.requires_batch IS NOT TRUE OR b.number IS NOT NULL) AND (kind.requires_expiration IS NOT TRUE OR b.expires_on IS NOT NULL)')
            ->select('inventory_stock.*', 'b.number', 'b.expires_on', 'b.month_only')
            ->where('inventory_stock.quantity', '>', 0)
            ->where(fn ($q) => $q->whereNull('b.id')->orWhere('b.status', 'available'))
            ->where(fn ($q) => $q->whereNull('b.expires_on')->orWhere('b.expires_on', '>=', today('America/La_Paz')->toDateString()))
            ->whereRaw('(v.batch IS NOT TRUE OR b.number IS NOT NULL) AND (v.expiration IS NOT TRUE OR b.expires_on IS NOT NULL)')
            ->orderByRaw("b.expires_on ASC NULLS LAST, CASE WHEN v.rotation='LIFO' THEN -inventory_stock.id ELSE inventory_stock.id END");
    }
}
