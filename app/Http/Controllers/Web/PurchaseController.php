<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePurchaseRequest;
use App\Http\Requests\VoidPurchaseRequest;
use App\Models\InventoryStock;
use App\Models\Manufacturer;
use App\Models\Presentation;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CashRegisterService;
use App\Services\MedicinePackSuggestions;
use App\Services\PurchaseService;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PurchaseController extends Controller
{
    public function __construct(
        private readonly PurchaseService $purchases
    ) {}

    public function index(): View
    {
        abort_unless(auth()->user()?->can('purchases.view'), 403);

        return view('purchases.index', [
            'defaultDate' => now()->toDateString(),
            'manufacturers' => Manufacturer::withTrashed()->with('country:id,name')
                ->when(CompanyContext::id(), fn ($query, $companyId) => $query->where('company_id', $companyId))
                ->orderBy('name')->get(['id', 'name', 'country_id']),
            'suppliers' => Supplier::query()
                ->when(CompanyContext::id(), fn ($query, $companyId) => $query->where('company_id', $companyId))
                ->orderBy('name')
                ->get(['id', 'name', 'company_name']),
            'users' => User::query()
                ->when(CompanyContext::id(), fn ($query, $companyId) => $query->where('company_id', $companyId))
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    private function warehouses()
    {
        return Warehouse::with(['branch', 'locations'])->when(CompanyContext::id(), fn ($q, $id) => $q->where('company_id', $id))->orderBy('name');
    }

    public function expiries(): View
    {
        abort_unless(auth()->user()->can('purchases.view'), 403);
        $filters = request()->validate(['product' => 'nullable|string', 'lot' => 'nullable|string', 'branch' => 'nullable|integer', 'location' => 'nullable|integer', 'date' => 'nullable|date_format:Y-m-d', 'days' => 'nullable|in:30,60,90', 'state' => 'nullable|in:expired,soon,all']);
        $warehouses = $this->warehouses()->get();
        $today = today('America/La_Paz');
        $until = $today->copy()->addDays($filters['days'] ?? 90);
        $state = $filters['state'] ?? 'soon';
        $stock = InventoryStock::with(['warehouse.branch', 'product', 'batch', 'location', 'variant', 'presentation'])->whereIn('warehouse_id', $warehouses->pluck('id'))->where('quantity', '>', 0)
            ->when(request('product'), fn ($q, $v) => $q->whereHas('product', fn ($p) => $p->where('name', 'ilike', "%$v%")))
            ->when(request('branch'), fn ($q, $v) => $q->whereHas('warehouse', fn ($w) => $w->where('branch_id', $v)))
            ->when(request()->filled('location'), fn ($q) => $q->where('warehouse_location_id', request('location') ?: null))
            ->whereHas('batch', fn ($q) => $q->whereNotNull('expires_on')
                ->when(request()->filled('lot'), fn ($q) => $q->where('number', 'ilike', '%'.request('lot').'%'))
                ->when(request('date'), fn ($q, $v) => $q->whereDate('expires_on', $v))
                ->when($state === 'soon', fn ($q) => $q->whereBetween('expires_on', [$today->toDateString(), $until->toDateString()]))
                ->when($state === 'expired', fn ($q) => $q->where('expires_on', '<', $today->toDateString())))
            ->orderBy(ProductBatch::select('expires_on')->whereColumn('product_batches.id', 'inventory_stock.product_batch_id'))->orderBy('id')->paginate(50)->withQueryString();

        return view('purchases.expiries', compact('warehouses', 'stock', 'today', 'until', 'state'));
    }

    public function destroy(Purchase $purchase): RedirectResponse
    {
        abort_unless(auth()->user()->can('purchases.create') && $purchase->user_id === auth()->id() && CompanyContext::belongsToUser($purchase->warehouse->company_id, auth()->user()), 403);
        DB::transaction(function () use ($purchase) {
            $draft = Purchase::where('status', 'draft')->lockForUpdate()->findOrFail($purchase->id);
            $draft->delete();
        });

        return redirect()->route('purchases.index')->with('success', 'Borrador eliminado.');
    }

    public function catalog(): array
    {
        abort_unless(auth()->user()->can('purchases.create'), 403);
        $warehouse = $this->warehouses()->where('is_active', true)->findOrFail(request()->integer('warehouse'));
        $company = $warehouse->company_id;
        $products = Product::with(['variants.components.concentration', 'variants.form', 'packs.variant.settings', 'packs.variant.components.concentration', 'packs.variant.form', 'packs.codes', 'packs.unit', 'productType', 'legacyDetail.measurementUnit', 'brand', 'manufacturer', 'legacyDetail.pharmaceuticalForm', 'legacyDetail.concentration'])
            ->where('company_id', $company)->where('active', true)->withCount('variants')->orderBy('name')->get();
        $units = Presentation::where('company_id', $company)->where('is_active', true)->get()->keyBy('id');
        $costs = DB::table('purchase_details as d')->join('purchases as p', 'p.id', '=', 'd.purchase_id')->where('p.entry_type', 'purchase')->where('p.status', 'completed')->whereNull('p.deleted_at')->where('p.warehouse_id', $warehouse->id)
            ->selectRaw('distinct on(d.product_id,d.presentation_id) d.product_id,d.presentation_id,d.unit_price,d.subtotal,d.package_quantity')->orderBy('d.product_id')->orderBy('d.presentation_id')->orderByRaw('p.confirmed_at DESC NULLS LAST')->orderByDesc('d.id')->get()->keyBy(fn ($d) => $d->product_id.'-'.$d->presentation_id);
        $lots = ProductBatch::whereIn('product_id', $products->pluck('id'))->get()->map(fn ($b) => ['product' => $b->product_id, 'variant' => $b->product_variant_id, 'number' => $b->number, 'expiry' => $b->expiryLabel()]);
        $options = [];
        $pending = [];
        $canConfigure = auth()->user()->can('products.update');
        $suggestions = $canConfigure ? app(MedicinePackSuggestions::class)->forCompany($company) : [];
        foreach ($products as $product) {
            $type = $product->productType;
            if ($type && (! $type->active || ! $type->tracks_inventory || $type->code === 'SERVICE')) {
                continue;
            }
            $packs = $product->variants_count ? $product->packs->where('is_active', true)->whereNotNull('measurement_unit_id')->keyBy('presentation_id') : $units->map(fn () => null);
            if ($canConfigure) {
                $disabled = $product->packs->where('is_active', false)->pluck('product_variant_id');
                $configured = $packs->pluck('product_variant_id');
                foreach ($product->variants->whereNotIn('id', $configured->merge($disabled)) as $variant) {
                    $choices = $type?->code === 'MEDICINE' ? $suggestions[$variant->pharmaceutical_form_id] ?? [] : [];
                    if (! $type?->allows_fraction) {
                        $choices = array_filter($choices, fn ($option) => empty($option['fractional']));
                    }
                    $labels = array_column($choices, 'label');
                    $hint = $labels ? ' · Sugerencia: '.implode(' / ', array_slice($labels, 0, 3)) : '';
                    if (count($labels) > 3) {
                        $hint .= ' y otras';
                    }
                    $pending[] = ['id' => 'config-'.$variant->id,
                        'text' => $product->display_name.' · '.$variant->name.' · '.$variant->sku.$hint.' · Configurar unidad ↗',
                        'edit' => route('products.edit', ['product' => $product, 'variant' => $variant->id])];
                }
            }
            $bases = $product->packs->where('kind', 'base')->keyBy('product_variant_id');
            foreach ($packs as $id => $pack) {
                if (! isset($units[$id])) {
                    continue;
                }
                $v = $pack?->variant;
                $base = $v ? $bases->get($v->id) : null;
                $factor = (int) $units[$id]->units_per_package;
                $last = $costs->get($product->id.'-'.$id);
                $sale = $pack?->kind !== 'purchase' ? $pack?->sale_price : null;
                $baseSale = $v ? $base?->sale_price : $product->legacyDetail?->sale_price;
                $composition = $v?->components->map(fn ($component) => trim($component->ingredient.' '.$component->concentration?->name))->implode(' + ');
                $label = implode(' · ', array_filter([$product->display_name, $v?->name, $v?->form?->name, $composition]));
                $options[] = ['id' => $product->id.'-'.$id, 'product' => $product->id, 'label' => $label, 'variant' => $v?->id, 'sku' => $v?->sku, 'codes' => $pack?->codes->pluck('code') ?? [],
                    'unit' => $units[$id]->name, 'presentation' => $id, 'factor' => $factor, 'preferred' => $pack?->is_default_purchase,
                    'packName' => $pack?->unit?->name,
                    'baseName' => $base?->unit?->name ?? $product->legacyDetail?->measurementUnit?->name ?? 'unidad',
                    'lastCost' => $last?->unit_price,
                    'lastRounded' => $last && bccomp(bcmul($last->unit_price, $last->package_quantity, 2), $last->subtotal, 2) !== 0,
                    'salePrice' => $sale > 0 ? $sale : null, 'baseSalePrice' => $baseSale > 0 ? $baseSale : null,
                    'cost' => $last?->unit_price ?? $pack?->purchase_price ?? ($factor === 1 ? $product->legacyDetail?->purchase_price : null),
                    'batch' => $v?->batch || $type?->requires_batch, 'expiry' => $v?->expiration || $type?->requires_expiration, 'location' => $v?->settings->firstWhere('branch_id', $warehouse->branch_id)?->warehouse_location_id, 'locationLevel' => $v?->settings->firstWhere('branch_id', $warehouse->branch_id)?->location_level];
            }
        }
        $manufacturers = Manufacturer::where('company_id', $company)->where('active', true)
            ->with('country:id,name')->orderBy('name')->get(['id', 'name', 'country_id']);
        $suppliers = Supplier::where('company_id', $company)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'company_name']);

        return ['canInitialize' => $this->purchases->canInitialize($warehouse), 'pending' => $pending, 'manufacturers' => $manufacturers, 'suppliers' => $suppliers, 'options' => $options, 'lots' => $lots, 'locations' => $warehouse->locations->values()->map->only(['id', 'name', 'levels'])];
    }

    public function create(?Purchase $purchase = null): View
    {
        abort_unless(auth()->user()->can('purchases.create'), 403);
        $warehouses = $this->warehouses()->where('is_active', true)->get();
        if ($purchase) {
            abort_unless($purchase->status === 'draft' && $purchase->user_id === auth()->id() && $warehouses->contains('id', $purchase->warehouse_id), 403);
        }
        $selected = $purchase?->warehouse_id ?? app(CashRegisterService::class)->openRegisterFor(auth()->user())?->pointOfSale?->warehouse_id ?? session('entry_warehouse') ?? $warehouses->first()?->id;

        return view('purchases.create', [
            'draft' => $purchase, 'selected' => $selected,
            'pendingDrafts' => $purchase ? collect() : Purchase::where('user_id', auth()->id())
                ->where('status', 'draft')->whereIn('warehouse_id', $warehouses->pluck('id'))
                ->with('warehouse:id,name')->latest('updated_at')->get(),
            'warehouses' => $warehouses,
        ]);
    }

    public function store(StorePurchaseRequest $request): RedirectResponse|View
    {
        $purchase = $this->purchases->create($request->validated(), (int) $request->user()->id);

        session(['entry_warehouse' => $purchase->warehouse_id]);
        if ($purchase->status === 'completed' && $request->boolean('from_summary')) {
            return view('purchases.confirmed-close', ['purchase' => $purchase]);
        }
        if ($purchase->status === 'completed' && ! $request->user()->can('purchases.view')) {
            return redirect()->route('purchases.create')->with('success', 'Ingreso confirmado '.$purchase->reference);
        }
        if ($purchase->status === 'draft') {
            return redirect()->route('purchases.create')->with('success',
                "Borrador {$purchase->reference} guardado sin modificar existencias. Puedes retomarlo en Mis borradores.");
        }

        return redirect()
            ->route('purchases.show', $purchase)
            ->with('success', 'Ingreso registrado correctamente. Comprobante: '.$purchase->reference);
    }

    public function show(Purchase $purchase): View
    {
        abort_unless(auth()->user()?->can('purchases.view'), 403);
        abort_unless(CompanyContext::belongsToUser($purchase->warehouse?->company_id, auth()->user()), 403);

        return view('purchases.show', [
            'purchase' => $purchase->load(['manufacturer', 'supplier', 'warehouse.branch', 'user', 'details.product.legacyDetail.measurementUnit', 'details.product.manufacturer', 'details.product.brand', 'details.product.legacyDetail.pharmaceuticalForm', 'details.product.legacyDetail.concentration', 'details.presentation', 'details.location', 'details.variant']),
        ]);
    }

    public function void(VoidPurchaseRequest $request, Purchase $purchase): JsonResponse|RedirectResponse
    {
        abort_unless(CompanyContext::belongsToUser($purchase->warehouse?->company_id, $request->user()), 403);

        $this->purchases->void($purchase, (string) $request->validated('void_reason'), (int) $request->user()->id);

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Ingreso anulado y stock revertido correctamente.',
            ]);
        }

        return redirect()
            ->route('purchases.show', $purchase)
            ->with('success', 'Ingreso anulado y stock revertido correctamente.');
    }
}
