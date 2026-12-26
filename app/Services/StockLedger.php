<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\InventoryStock;
use App\Models\ProductPresentation;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockLedger
{
    public static function value(InventoryMovement $m): void
    {
        Warehouse::whereKey($m->warehouse_id)->lockForUpdate()->firstOrFail();
        if (! $m->product_variant_id && $m->presentation_id) {
            $m->product_variant_id = ProductPresentation::where('product_id', $m->product_id)->where('presentation_id', $m->presentation_id)->value('product_variant_id');
        }
        $balance = InventoryMovement::where('warehouse_id', $m->warehouse_id)->where('product_id', $m->product_id)->where('product_variant_id', $m->product_variant_id)
            ->selectRaw('coalesce(sum(quantity),0) as units,coalesce(sum(inventory_value),0) as amount')->first();
        $units = $balance->units + $m->quantity;
        // Valuation pools all presentations and batches of a variant in this warehouse.
        $average = $balance->units > 0 ? bcdiv($balance->amount, $balance->units, 12) : '0';
        $m->inventory_value ??= $units === 0 ? bcmul($balance->amount, -1, 12) : bcmul($average, $m->quantity, 12);
        $m->average_cost = $units > 0 ? bcdiv(bcadd($balance->amount, $m->inventory_value, 12), $units, 12) : 0;
    }

    public static function project(InventoryMovement $m): void
    {
        DB::statement('INSERT INTO inventory_stock(warehouse_id,product_id,presentation_id,product_variant_id,product_batch_id,warehouse_location_id,location_level,units_per_package,source_supplier_id,source_manufacturer_id,quantity)
 VALUES(?,?,?,?,?,?,?,?,?,?,?) ON CONFLICT (warehouse_id,product_id,presentation_id,product_variant_id,product_batch_id,warehouse_location_id,location_level,units_per_package,source_supplier_id,source_manufacturer_id)
 DO UPDATE SET quantity=inventory_stock.quantity+excluded.quantity', [$m->warehouse_id, $m->product_id, $m->presentation_id, $m->product_variant_id, $m->product_batch_id, $m->warehouse_location_id, $m->location_level, $m->units_per_package ?: 1, $m->source_supplier_id, $m->source_manufacturer_id, $m->quantity]);
    }

    public static function issue(array $data, ?array $destination = null): array
    {
        Warehouse::whereIn('id', [$data['warehouse_id'], $destination['warehouse_id'] ?? $data['warehouse_id']])->orderBy('id')->lockForUpdate()->get();
        $remaining = -$data['quantity'];
        $query = InventoryStock::available()->where('inventory_stock.product_id', $data['product_id'])->where('inventory_stock.warehouse_id', $data['warehouse_id'])
            ->where('inventory_stock.presentation_id', $data['presentation_id'])->where('inventory_stock.units_per_package', $data['units_per_package'] ?: 1);
        if (! empty($data['stock_id'])) {
            $query->where('inventory_stock.id', $data['stock_id']);
        }
        unset($data['stock_id']);
        $moves = [];
        foreach ($query->lock('for update of inventory_stock')->get() as $s) {
            if ($s->product_batch_id) {
                $batch = $s->batch()->lockForUpdate()->firstOrFail();
                if ($batch->status !== 'available' || ($batch->expires_on && $batch->expires_on < today('America/La_Paz')->toDateString())) {
                    continue;
                }
            }
            $qty = min($remaining, (int) $s->quantity);
            $factor = $destination['units_per_package'] ?? 1;
            if ($qty % $factor) {
                throw ValidationException::withMessages(['items' => 'La conversión mezclaría lotes. Selecciona otra unidad.']);
            }
            $identity = [...$s->only(['source_supplier_id', 'source_manufacturer_id']), 'product_batch_id' => $s->product_batch_id, 'product_variant_id' => $s->product_variant_id, 'warehouse_location_id' => $s->warehouse_location_id, 'location_level' => $s->location_level];
            $out = InventoryMovement::create([...$data, ...$identity, 'quantity' => -$qty, 'package_quantity' => isset($data['package_quantity']) ? -intdiv($qty, $s->units_per_package) : null]);
            $moves[] = $out;
            if ($destination) {
                if ($destination['warehouse_id'] !== $data['warehouse_id']) {
                    $identity['warehouse_location_id'] = null;
                    $identity['location_level'] = null;
                }
                InventoryMovement::create([...$destination, ...$identity, 'quantity' => $qty, 'package_quantity' => isset($destination['package_quantity']) ? intdiv($qty, $factor) : null, 'inventory_value' => bcmul(-1, $out->inventory_value, 12)]);
            }
            $remaining -= $qty;
            if (! $remaining) {
                return $moves;
            }
        }
        throw ValidationException::withMessages(['items' => 'Stock disponible insuficiente. Verifica lote, ubicación y vencimiento.']);
    }
}
