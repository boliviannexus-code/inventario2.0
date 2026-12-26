<?php

namespace App\Services;

use App\Enums\InventoryMovementType;
use App\Models\InventoryMovement;
use App\Models\InventoryStock;
use App\Models\Manufacturer;
use App\Models\Presentation;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PurchaseService
{
    public function canInitialize(Warehouse $warehouse): bool
    {
        return ! $warehouse->inventoryMovements()->exists();
    }

    public function create(array $data, int $userId): Purchase
    {
        return DB::transaction(function () use ($data, $userId): Purchase {
            $warehouse = Warehouse::query()
                ->with('branch')
                ->lockForUpdate()
                ->findOrFail((int) $data['warehouse_id']);

            abort_unless($warehouse->is_active, 422);
            $key = $data['entry_key'] ?? Str::uuid()->toString();
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [$key]);
            $purchase = Purchase::withTrashed()->where('entry_key', $key)->lockForUpdate()->first();
            if ($purchase) {
                abort_if($purchase->trashed() || $purchase->warehouse_id !== $warehouse->id || $purchase->user_id !== $userId, 403);
                if ($purchase->status === 'voided') {
                    throw ValidationException::withMessages(['entry_key' => 'El ingreso ya está anulado.']);
                }
                if ($purchase->status !== 'draft') {
                    return $purchase;
                }
                $purchase->details()->delete();
            } else {
                $sequence = $this->nextSequence($warehouse->id);
                $purchase = new Purchase(['entry_key' => $key, 'warehouse_id' => $warehouse->id, 'user_id' => $userId, 'sequence_number' => $sequence, 'reference' => $this->referenceFor($warehouse, $sequence)]);
            }
            $draft = ($data['action'] ?? 'confirm') === 'draft';
            $hasLab = ! empty($data['manufacturer_id']);
            $hasSupplier = ! empty($data['supplier_id']);
            if ($hasLab && $hasSupplier) {
                throw ValidationException::withMessages(['supplier_id' => 'Selecciona solo un laboratorio o un distribuidor.']);
            }
            $type = $data['entry_type'] ?? ($hasLab || $hasSupplier ? 'purchase' : 'initial');
            // The warehouse lock serializes this check with all stock movements.
            if ($type === 'initial' && ! $this->canInitialize($warehouse)) {
                throw ValidationException::withMessages(['entry_type' => 'El almacén ya tiene movimientos. Selecciona compra o ajuste positivo.']);
            }
            if (! $draft && $type === 'purchase' && ! $hasSupplier && ! $hasLab) {
                throw ValidationException::withMessages(['supplier_id' => 'Selecciona un laboratorio o distribuidor.']);
            }
            if (! $draft && $type === 'adjustment' && blank($data['notes'] ?? null)) {
                throw ValidationException::withMessages(['notes' => 'Indica el motivo del ajuste.']);
            }
            if ($hasLab || $hasSupplier) {
                $field = $hasLab ? 'manufacturer_id' : 'supplier_id';
                $label = $hasLab ? 'laboratorio' : 'distribuidor';
                $query = $hasLab ? Manufacturer::where('active', true) : Supplier::where('is_active', true);
                $origin = $query->where('company_id', $warehouse->company_id)->lockForUpdate()->find($data[$field]);
                if (! $origin) {
                    throw ValidationException::withMessages([$field => "El {$label} seleccionado no está disponible."]);
                }
                if (! $draft && $type === 'purchase' && filled($data['document'] ?? null)
                    && Purchase::where($field, $origin->id)->where('entry_type', 'purchase')->where('status', 'completed')
                        ->whereRaw('lower(document)=lower(?)', [$data['document']])->exists()) {
                    throw ValidationException::withMessages(['document' => "Ya existe una compra con este {$label} y documento."]);
                }
            }
            $items = $this->normalizeItems($data['items'] ?? [], $warehouse->company_id, $draft);
            $total = '0';
            foreach ($items as $item) {
                $total = bcadd($total, $item['subtotal'], 2);
            }
            if (bccomp($total, '9999999999.99', 2) > 0) {
                throw ValidationException::withMessages(['items' => 'El total supera el límite del ingreso.']);
            }
            $condition = $type === 'purchase' ? ($data['payment_condition'] ?? null) : null;
            $due = $condition === 'credit' ? ($data['payment_due_date'] ?? null) : null;
            $initial = $condition === 'cash' ? $total : ($data['initial_payment'] ?? '0');
            if (! $draft && $condition === 'credit' && ! $due) {
                throw ValidationException::withMessages(['payment_due_date' => 'Indica la fecha de vencimiento del crédito.']);
            }
            if (! $draft && bccomp($initial, $total, 2) > 0) {
                throw ValidationException::withMessages(['initial_payment' => 'El abono no puede superar el total de la compra.']);
            }
            if (! $draft && $condition && bccomp($initial, '0', 2) > 0 && blank($data['initial_payment_method'] ?? null)) {
                throw ValidationException::withMessages(['initial_payment_method' => 'Indica el método del pago inicial.']);
            }
            // Keep the original author and sequence when replacing the contents of a draft.
            $purchase->fill(['payment_condition' => $condition, 'payment_due_date' => $due, 'draft_initial_payment' => $draft && $condition === 'credit' ? ($data['initial_payment'] ?? null) : null, 'draft_payment_method' => $draft ? ($data['initial_payment_method'] ?? null) : null, 'entry_type' => $type, 'manufacturer_id' => $data['manufacturer_id'] ?? null, 'supplier_id' => $data['supplier_id'] ?? null, 'document' => $data['document'] ?? null, 'purchase_date' => $data['purchase_date'], 'notes' => $data['notes'] ?? null, 'subtotal' => $total, 'total' => $total, 'tax' => 0, 'status' => 'draft'])->save();
            foreach ($items as $index => $item) {
                $location = $item['warehouse_location_id'];
                $place = $location ? WarehouseLocation::where('warehouse_id', $warehouse->id)->whereKey($location)->first() : null;
                if ($location && ! $place) {
                    throw ValidationException::withMessages(["items.$index.warehouse_location_id" => 'Ubicación de otro almacén.']);
                }
                if ((! $draft && $place && $item['location_level'] === null) || ($item['location_level'] !== null && (! $place || $item['location_level'] > $place->levels))) {
                    throw ValidationException::withMessages(["items.$index.location_level" => 'Selecciona un nivel válido para la ubicación.']);
                }
                if (! $draft) {
                    $item['product_batch_id'] = $this->resolveBatch($item, $index, $data['purchase_date']);
                }
                $purchase->details()->create($item);
                if ($draft) {
                    continue;
                }
                InventoryMovement::create([...array_intersect_key($item, array_flip(['product_id', 'product_variant_id', 'product_batch_id', 'warehouse_location_id', 'location_level', 'presentation_id', 'presentation_name', 'quantity', 'package_quantity', 'units_per_package'])),
                    'source_supplier_id' => $purchase->supplier_id, 'source_manufacturer_id' => $purchase->manufacturer_id,
                    'inventory_value' => $item['subtotal'], 'warehouse_id' => $warehouse->id, 'user_id' => $userId,
                    'type' => match ($type) {
                        'purchase' => InventoryMovementType::Purchase,'initial' => InventoryMovementType::InitialStock,'adjustment' => InventoryMovementType::AdjustmentIn
                    },
                    'reference_id' => $purchase->id, 'reference_type' => 'purchase', 'notes' => $purchase->notes]);
            }
            if (! $draft) {
                if ($condition && bccomp($initial, '0', 2) > 0) {
                    $purchase->payments()->create(['amount' => $initial, 'paid_on' => $data['purchase_date'], 'method' => $data['initial_payment_method'] ?? 'Efectivo', 'user_id' => $userId]);
                }
                $purchase->update(['status' => 'completed', 'confirmed_at' => now(), 'confirmed_by' => $userId]);
            }

            return $purchase->load('details');
        }, 3);
    }

    private function resolveBatch(array $item, int $index, string $date): ?int
    {
        if ($item['expires_on'] && $item['expires_on'] < max($date, today('America/La_Paz')->toDateString())) {
            throw ValidationException::withMessages(["items.$index.expires_on" => 'No se permite recibir productos vencidos.']);
        }
        if (is_null($item['batch_number']) && ! $item['expires_on']) {
            return null;
        }
        $identity = ['product_id' => $item['product_id'], 'product_variant_id' => $item['product_variant_id'], 'number' => $item['batch_number']];
        if (is_null($item['batch_number'])) {
            $identity['expires_on'] = $item['expires_on'];
        }
        $batch = ProductBatch::firstOrCreate($identity, ['expires_on' => $item['expires_on'], 'month_only' => $item['month_only']]);
        if ($batch->expires_on !== $item['expires_on'] || $batch->month_only !== $item['month_only']) {
            throw ValidationException::withMessages(["items.$index.expires_on" => 'El vencimiento no coincide con el lote registrado.']);
        }

        return $batch->id;
    }

    public function void(Purchase $purchase, string $reason, int $userId): Purchase
    {
        return DB::transaction(function () use ($purchase, $reason, $userId) {
            Warehouse::whereKey($purchase->warehouse_id)->lockForUpdate()->firstOrFail();
            $purchase = Purchase::lockForUpdate()->findOrFail($purchase->id);
            if ($purchase->status !== 'completed') {
                throw ValidationException::withMessages(['purchase' => 'Solo se anulan ingresos confirmados.']);
            }
            if ($purchase->payments()->whereNull('voided_at')->exists()) {
                throw ValidationException::withMessages(['purchase' => 'Anula primero los pagos vigentes de esta compra.']);
            }
            $moves = InventoryMovement::where('reference_type', 'purchase')->where('reference_id', $purchase->id)->orderByDesc('id')->get();
            $error = ValidationException::withMessages(['purchase' => 'Hay movimientos posteriores o saldo insuficiente. Solicita una corrección controlada.']);
            if ($moves->isEmpty()) {
                throw $error;
            }
            foreach ($moves as $m) {
                $identity = $m->only(['source_supplier_id', 'source_manufacturer_id', 'warehouse_id', 'product_id', 'presentation_id', 'product_variant_id', 'product_batch_id', 'warehouse_location_id', 'location_level', 'units_per_package']);
                if (InventoryMovement::where($m->only(['warehouse_id', 'product_id', 'product_variant_id']))->where('id', '>', $m->id)->whereRaw("NOT (coalesce(reference_type,'') IN ('purchase','purchase_void') AND coalesce(reference_id,0)=?)", [$purchase->id])->exists() ||
                ! InventoryStock::where($identity)->where('quantity', '>=', $m->quantity)->exists()) {
                    throw $error;
                }
                InventoryMovement::create([...$identity, 'presentation_name' => $m->presentation_name, 'quantity' => -$m->quantity, 'package_quantity' => -$m->package_quantity, 'inventory_value' => bcmul(-1, $m->inventory_value, 12), 'reference_id' => $purchase->id, 'reference_type' => 'purchase_void', 'type' => InventoryMovementType::AdjustmentOut, 'notes' => $reason, 'user_id' => $userId]);
            }
            $purchase->update(['status' => 'voided', 'void_reason' => $reason, 'voided_by' => $userId, 'voided_at' => now(), 'notes' => trim($purchase->notes.' | Anulacion de compra '.$purchase->reference.'. Motivo: '.$reason)]);

            return $purchase;
        });
    }

    public function previewReference(int $warehouseId): string
    {
        $warehouse = Warehouse::query()->with('branch')->findOrFail($warehouseId);

        return $this->referenceFor($warehouse, $this->nextSequence($warehouseId));
    }

    private function normalizeItems(array $items, ?int $companyId, bool $draft): array
    {
        $productIds = collect($items)->pluck('product_id')->filter()->map(fn ($id): int => (int) $id)->unique();
        $presentationIds = collect($items)->pluck('presentation_id')->filter()->map(fn ($id): int => (int) $id)->unique();

        $products = Product::query()->with(['productType', 'packs.variant'])->withCount('variants')->orderBy('id')->lockForUpdate()
            ->whereIn('id', $productIds)
            ->where('company_id', $companyId)
            ->where('active', true)
            ->get()
            ->keyBy('id');

        $presentations = Presentation::query()
            ->whereIn('id', $presentationIds)
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->get()
            ->keyBy('id');

        $normalized = [];

        foreach ($items as $index => $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            $presentationId = (int) ($item['presentation_id'] ?? 0);
            $product = $products->get($productId);
            $presentation = $presentations->get($presentationId);

            if (! $product || ! $presentation || ($product->productType && (! $product->productType->active || ! $product->productType->tracks_inventory || $product->productType->code === 'SERVICE'))) {
                throw ValidationException::withMessages([
                    'items.'.($index).'.product_id' => 'Selecciona un producto y una presentacion activos.',
                ]);
            }

            $pack = $product->packs->firstWhere('presentation_id', $presentationId);
            if ($product->variants_count && (! $pack || ! $pack->is_active || ! $product->productType?->active || $pack->units_per_package != $presentation->units_per_package || ! $pack->measurement_unit_id || ! $product->productType?->tracks_inventory || $product->productType->code === 'SERVICE')) {
                throw ValidationException::withMessages(["items.$index.presentation_id" => 'Selecciona una presentación de inventario del producto.']);
            }
            if (! $draft && ($pack?->variant?->batch || $product->productType?->requires_batch) && blank($item['batch_number'] ?? null)) {
                throw ValidationException::withMessages(["items.$index.batch_number" => 'Indica el lote de ingreso.']);
            }
            if (! $draft && ($pack?->variant?->expiration || $product->productType?->requires_expiration) && blank($item['expires_on'] ?? null)) {
                throw ValidationException::withMessages(["items.$index.expires_on" => 'Indica el vencimiento.']);
            }

            // An empty draft quantity is stored as zero. Confirmed lines always require at least one package.
            $packageQuantity = (int) ($item['package_quantity'] ?? 0);

            $byTotal = isset($item['line_total']);
            $unitsPerPackage = (int) $presentation->units_per_package;
            $quantity = $packageQuantity * $unitsPerPackage;
            if (! $draft && ! $byTotal && ! isset($item['unit_price'])) {
                throw ValidationException::withMessages(["items.$index.unit_price" => 'Indica el costo.']);
            }
            if (($packageQuantity < 1 && (! $draft || isset($item['package_quantity']))) || $unitsPerPackage < 1 || $quantity > 2147483647) {
                throw ValidationException::withMessages(["items.$index.package_quantity" => 'Cantidad o conversión fuera de rango.']);
            }

            // Keep the invoice amount exact even if the average cost per pack has repeating decimals.
            $unitPrice = (string) ($item['unit_price'] ?? 0);
            $subtotal = $byTotal ? (string) $item['line_total'] : bcmul($packageQuantity, $unitPrice, 2);
            if ($byTotal && $packageQuantity) {
                $unitPrice = bcadd(bcdiv($subtotal, $packageQuantity, 3), '0.005', 2);
            }
            if (bccomp($unitPrice, '0', 2) < 0 || bccomp($subtotal, '0', 2) < 0 || bccomp($subtotal, '9999999999.99', 2) > 0) {
                throw ValidationException::withMessages(["items.$index.unit_price" => 'Costo fuera de rango.']);
            }
            $baseCost = $byTotal
                ? ($quantity ? bcdiv($subtotal, $quantity, 12) : null)
                : (isset($item['unit_price']) ? bcdiv($unitPrice, $unitsPerPackage, 12) : null);
            $date = $item['expires_on'] ?? null;
            $month = $date && strlen($date) === 7;
            if ($month) {
                $date = CarbonImmutable::parse($date.'-01')->endOfMonth()->toDateString();
            }
            $normalized[] = [
                'product_variant_id' => $pack?->product_variant_id,
                'warehouse_location_id' => $item['warehouse_location_id'] ?? null,
                'location_level' => $item['location_level'] ?? null,
                'cost_by_total' => $byTotal,
                'base_cost' => $baseCost,
                'batch_number' => $item['batch_number'] ?? null,
                'expires_on' => $date, 'month_only' => $month,
                'product_id' => $product->id,
                'presentation_id' => $presentation->id,
                'presentation_name' => $presentation->name,
                'package_quantity' => $packageQuantity,
                'units_per_package' => $unitsPerPackage,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'subtotal' => $subtotal,
            ];
        }

        return $normalized;
    }

    private function nextSequence(int $warehouseId): int
    {
        // Writers already hold the warehouse row lock, including for the first number.
        return ((int) Purchase::withTrashed()
            ->where('warehouse_id', $warehouseId)
            ->max('sequence_number')) + 1;
    }

    private function referenceFor(Warehouse $warehouse, int $sequence): string
    {
        return $warehouse->branch_id.'-'.$warehouse->id.'-'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
    }
}
