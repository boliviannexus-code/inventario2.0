<?php

namespace App\Services;

use App\Enums\InventoryMovementType;
use App\Models\InventoryStock;
use App\Models\ProductPresentation;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class FractionalSaleService
{
    // The same conversion paths drive both the picker and the actual sale.
    public static function path(ProductPresentation $target, InventoryStock $stock): ?array
    {
        if ($stock->product_variant_id !== $target->product_variant_id) {
            return null;
        }
        $packs = $target->variant->packs->where('is_active', true);
        $source = $packs->firstWhere('presentation_id', $stock->presentation_id);
        if (! $source || $source->units_per_package !== $stock->units_per_package) {
            return null;
        }
        if ($source->id === $target->id) {
            return [];
        }
        if (! $target->variant->fractional || ! in_array($target->kind, ['base', 'blister'], true)
            || $source->units_per_package <= $target->units_per_package
            || $source->units_per_package % $target->units_per_package) {
            return null;
        }

        $blister = $packs->firstWhere('kind', 'blister');
        if ($target->kind === 'base' && $blister && $source->units_per_package > $blister->units_per_package
            && $source->units_per_package % $blister->units_per_package === 0) {
            return [$blister, $target];
        }

        return [$target];
    }

    public static function sources(ProductPresentation $target, Collection $rows): Collection
    {
        return $rows->filter(fn ($s) => self::path($target, $s) !== null)
            ->sortBy(fn ($s) => [$s->expires_on ?? '9999-12-31', $s->units_per_package]);
    }

    public static function sell(ProductPresentation $target, array $sale): void
    {
        Warehouse::whereKey($sale['warehouse_id'])->lockForUpdate()->firstOrFail();
        $rows = InventoryStock::available()->where('inventory_stock.warehouse_id', $sale['warehouse_id'])
            ->where('inventory_stock.product_id', $sale['product_id'])
            ->where('inventory_stock.product_variant_id', $target->product_variant_id)
            ->when($sale['stock_id'], fn ($q, $id) => $q->where('inventory_stock.id', $id))
            ->lock('for update of inventory_stock')->get();
        $remaining = -$sale['quantity'];
        foreach (self::sources($target, $rows) as $source) {
            $take = min($remaining, (int) $source->quantity);
            $stock = $source;
            foreach (self::path($target, $source) as $next) {
                $stock = self::open($stock, $next, $take, $sale);
            }
            StockLedger::issue([...$sale, 'stock_id' => $stock->id, 'quantity' => -$take,
                'package_quantity' => -intdiv($take, $target->units_per_package)]);
            $remaining -= $take;
            if (! $remaining) {
                return;
            }
        }
        throw ValidationException::withMessages(['items' => 'Stock insuficiente para la presentación y el lote seleccionados.']);
    }

    private static function open(InventoryStock $source, ProductPresentation $next, int $required, array $sale): InventoryStock
    {
        $factor = $source->units_per_package;
        $packages = intdiv($required + $factor - 1, $factor);
        $units = $packages * $factor;
        $common = ['warehouse_id' => $sale['warehouse_id'], 'product_id' => $sale['product_id'], 'user_id' => $sale['user_id'],
            'reference_type' => 'sale_unpack', 'reference_id' => $sale['reference_id'], 'notes' => 'Fraccionamiento en punto de venta'];
        StockLedger::issue([...$common, 'stock_id' => $source->id, 'type' => InventoryMovementType::DefragmentOut,
            'presentation_id' => $source->presentation_id, 'presentation_name' => $source->presentation->name,
            'units_per_package' => $factor, 'quantity' => -$units, 'package_quantity' => -$packages],
            [...$common, 'type' => InventoryMovementType::DefragmentIn, 'presentation_id' => $next->presentation_id,
                'presentation_name' => $next->presentation->name, 'units_per_package' => $next->units_per_package,
                'quantity' => $units, 'package_quantity' => intdiv($units, $next->units_per_package)]);

        return InventoryStock::where($source->only(['source_supplier_id', 'source_manufacturer_id', 'warehouse_id', 'product_id', 'product_variant_id', 'product_batch_id', 'warehouse_location_id', 'location_level']))
            ->where('presentation_id', $next->presentation_id)->where('units_per_package',$next->units_per_package)->sole();
    }
}
