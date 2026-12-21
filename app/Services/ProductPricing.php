<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductPresentation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductPricing
{
    public function __construct(private readonly PriceCalculator $calculator) {}

    public function costs(array $productIds): Collection
    {
        return DB::table('purchase_details as d')
            ->join('purchases as p', 'p.id', '=', 'd.purchase_id')
            ->join('warehouses as w', 'w.id', '=', 'p.warehouse_id')
            ->join('products as product', 'product.id', '=', 'd.product_id')
            ->whereColumn('w.company_id', 'product.company_id')
            ->whereIn('d.product_id', $productIds)
            ->where('p.status', 'completed')->whereNull('p.deleted_at')->where('d.quantity', '>', 0)
            ->selectRaw('d.product_id, d.product_variant_id, sum(d.subtotal) as total_amount,
                sum(d.quantity) as total_units, count(distinct p.id) as receipts')
            ->groupBy('d.product_id', 'd.product_variant_id')->get()
            ->keyBy(fn ($row) => $row->product_id.'-'.($row->product_variant_id ?? 0));
    }

    public function rows(Collection $products): Collection
    {
        $ids = $products->pluck('id')->all();
        $costs = $this->costs($ids);
        $changes = DB::table('product_price_changes as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id')
            ->whereIn('c.product_id', $ids)
            ->selectRaw('c.*, u.name as author, row_number() over (partition by c.product_id, c.product_presentation_id order by c.id desc) as position');
        $history = DB::query()->fromSub($changes, 'changes')->where('position', '<=', 5)
            ->orderByDesc('id')->get()->groupBy(fn ($c) => $c->product_id.'-'.($c->product_presentation_id ?? 0));
        $rows = collect();
        foreach ($products as $product) {
            $variants = $product->variants->isEmpty() ? [null] : $product->variants;
            foreach ($variants as $variant) {
                $cost = $costs->get($product->id.'-'.($variant?->id ?? 0));
                $packs = $variant?->packs->whereIn('kind', ['base', 'blister', 'box'])->sortBy('units_per_package');
                foreach ($packs?->isNotEmpty() ? $packs : [null] as $pack) {
                    $factor = $pack?->units_per_package ?? 1;
                    $price = $pack ? $pack->sale_price : $product->legacyDetail?->sale_price;
                    $name = $this->label($product, $pack);
                    $recent = $history->get($product->id.'-'.($pack?->id ?? 0), collect());
                    $reason = match (true) {
                        ! $product->active => 'Producto inactivo',
                        $variant && (! $pack || ! $pack->measurement_unit_id) => 'Configurar unidad',
                        $pack && ! $pack->is_active => 'Presentación inactiva',
                        ! $variant && ! $product->legacyDetail && ! $cost => 'Configurar producto',
                        ! $cost => 'Sin ingresos confirmados',
                        (float) $cost->total_amount <= 0 => 'Sin costo positivo',
                        default => null,
                    };
                    $rows->push(compact('product', 'variant', 'pack', 'factor', 'cost', 'price', 'name', 'reason', 'recent'));
                }
            }
        }

        return $rows;
    }

    private function label(Product $product, ?ProductPresentation $pack): string
    {
        if (! $pack) {
            return $product->legacyDetail?->measurementUnit?->name ?? 'Unidad';
        }

        return ($pack->unit?->name ?? $pack->name).' × '.$pack->units_per_package;
    }

    public function quote(Product $product, array $data, bool $apply, int $userId): array
    {
        return DB::transaction(function () use ($product, $data, $apply, $userId) {
            $item = Product::whereKey($product->id)->when($apply, fn ($q) => $q->lockForUpdate())->firstOrFail();
            $pack = null;
            if (isset($data['pack_id'])) {
                $pack = $item->packs()->whereIn('kind', ['base', 'blister', 'box'])->where('is_active', true)
                    ->whereNotNull('measurement_unit_id')->whereHas('variant', fn ($q) => $q->where('product_id', $item->id))
                    ->when($apply, fn ($q) => $q->lockForUpdate())->findOrFail($data['pack_id']);
                $target = $pack;
            } else {
                abort_if($item->variants()->exists(), 422, 'Selecciona una variante.');
                $target = $item->legacyDetail()->when($apply, fn ($q) => $q->lockForUpdate())->first() ?? $item->legacyDetail()->make();
                $target->company_id = $item->company_id;
            }
            $source = $this->costs([$item->id])->get($item->id.'-'.($pack?->product_variant_id ?? 0));
            if (! $item->active || ! $source) {
                throw ValidationException::withMessages(['cost' => 'Revisa el producto y sus ingresos confirmados.']);
            }
            $result = $this->calculator->calculate(
                $source->total_amount,
                $source->total_units,
                $pack?->units_per_package ?? 1,
                $data
            );
            $result['previous_price'] = $target->sale_price;
            $result['reference'] = $source->receipts.($source->receipts == 1 ? ' ingreso' : ' ingresos').' · '.$source->total_units.' unidades base';
            $settings = [
                'cost_source' => 'average',
                'method' => 'margin',
                'percentage' => $data['percentage'],
                'rounding_mode' => 'up',
                'rounding_step' => PriceCalculator::ROUNDING_STEP,
            ];
            $result['version'] = hash('sha256', json_encode([$item->id, $pack?->id, $source, $settings, $result]));
            if (! $apply) {
                return $result;
            }
            if ($result['version'] !== $data['version']) {
                throw ValidationException::withMessages(['version' => 'El costo o el precio cambió. Actualiza la página y revisa el cálculo.']);
            }
            $target->sale_price = $result['sale_price'];
            $target->save();
            if ($pack?->kind === 'base') {
                $variant = $pack->variant;
                $variant->ready = $variant->readyForSale($item->productType, $target->sale_price, $pack->measurement_unit_id, $variant->components);
                $variant->save();
            }
            DB::table('product_price_changes')->insert($settings + [
                'product_id' => $item->id, 'product_variant_id' => $pack?->product_variant_id,
                'product_presentation_id' => $pack?->id, 'user_id' => $userId,
                'presentation_name' => $this->label($item, $pack),
                'cost' => $result['cost'], 'previous_price' => $result['previous_price'], 'sale_price' => $result['sale_price'],
            ]);

            return $result;
        });
    }
}
