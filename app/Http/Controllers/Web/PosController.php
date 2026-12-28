<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\CloseCashRegisterRequest;
use App\Http\Requests\OpenCashRegisterRequest;
use App\Http\Requests\StoreCashRegisterExpenseRequest;
use App\Http\Requests\StorePosSaleRequest;
use App\Models\Category;
use App\Models\CashRegister;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use App\Models\Customer;
use App\Models\InventoryStock;
use App\Models\PaymentMethod;
use App\Models\PointOfSale;
use App\Models\Presentation;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CashRegisterService;
use App\Services\FractionalSaleService;
use App\Services\SaleService;
use App\Support\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PosController extends Controller
{
    public function __construct(
        private readonly CashRegisterService $cashRegisters,
        private readonly SaleService $sales
    ) {}

    public function index(Request $request): View
    {
        abort_unless(($request->user()?->can('pos.access') ?? false) && CompanyContext::canOperate($request->user()), 403);

        $openRegister = $this->cashRegisters->openRegisterFor($request->user());
        $companyId = CompanyContext::id($request->user());
        $stockAvailability = $openRegister ? $this->stockAvailability((int) $openRegister->pointOfSale->warehouse_id) : [];
        $unitPresentation = $this->unitPresentation($companyId);

        $products = Product::query()
            ->with([
                'media', 'productType', 'additionalCategories:id', 'legacyDetail.measurementUnit', 'brand', 'manufacturer',
                'legacyDetail.pharmaceuticalForm', 'legacyDetail.concentration',
                'packs' => fn ($q) => $q->with(['prices', 'codes', 'unit', 'variant.packs', 'variant.components.concentration', 'variant.form', 'variant.manufacturer'])
                    ->where('is_active', true)->where('kind', '!=', 'purchase')->where('sale_price', '>', 0)
                    ->whereHas('variant', fn ($v) => $v->sellable()),
            ])
            ->when($companyId, fn ($query, $companyId) => $query->where('company_id', $companyId))
            ->where('active', true)
            ->where(fn ($q) => $q->doesntHave('variants')->orWhere(fn ($q) => $q
                ->whereHas('productType', fn ($t) => $t->where('active', true))
                ->whereHas('variants', fn ($v) => $v->sellable())))
            ->orderBy('name')
            ->get();
        foreach ($products as $product) {
            if ($product->packs->isEmpty()) {
                continue;
            }
            $packs = $product->packs->keyBy('presentation_id');
            $available = collect($stockAvailability[$product->id]['presentations'] ?? [])->keyBy('id');
            $sources = collect($stockAvailability[$product->id]['sources'] ?? []);
            foreach ($packs as $pack) {
                if (! $pack->variant->fractional) {
                    continue;
                }
                $rows = FractionalSaleService::sources($pack, $sources);
                if ($rows->isEmpty()) {
                    continue;
                }
                $factor = $pack->units_per_package;
                $units = (int) $rows->sum('quantity');
                $available[$pack->presentation_id] = [
                    'id' => $pack->presentation_id, 'name' => $pack->name, 'units_per_package' => $factor,
                    'variant' => $pack->product_variant_id, 'fractional' => true, 'units' => $units,
                    'packages' => intdiv($units, $factor),
                    'loose' => intdiv((int) $rows->where('presentation_id', $pack->presentation_id)->sum('quantity'), $factor),
                    'lots' => $rows->map(fn ($row) => $this->lotOption($row, $factor))->values()->all(),
                ];
            }
            if (! $product->productType->tracks_inventory || $product->productType->code === 'SERVICE') {
                $available = $packs->map(fn ($pack) => ['id' => $pack->presentation_id, 'name' => $pack->name, 'units_per_package' => 1,
                    'packages' => 2147483647, 'units' => 0, 'service' => true])->all();
            }
            $stockAvailability[$product->id]['presentations'] = collect($available)
                ->filter(fn ($row) => isset($packs[$row['id']]))
                ->map(function ($row) use ($packs, $product) {
                    $pack = $packs[$row['id']];
                    $variant = $pack->variant;
                    $ingredients = $variant->components->map(fn ($component) => trim($component->ingredient.' '.$component->concentration?->name))->implode(', ');
                    $row['name'] = $pack->unit ? $pack->unit->name.' × '.$pack->units_per_package : (! empty($row['service']) ? 'Servicio' : $pack->name);

                    $variantName = $product->productType?->code === 'MEDICINE'
                        ? collect([$variant->commercial_name ?? $product->name,
                            $variant->manufacturer?->name ?? ($variant->commercial_name === null ? $product->manufacturer?->name : null),
                            $this->medicineVariantLabel($variant)])->filter(fn ($value) => filled($value))
                            ->unique(fn ($value) => mb_strtolower(trim($value)))->implode(' · ')
                        : $variant->name;

                    return $row + [
                        'variant' => $variant->id, 'variantName' => $variantName, 'sku' => $variant->sku,
                        'ingredients' => $ingredients, 'codes' => $pack->codes->pluck('code')->all(),
                        'price' => $pack->sale_price, 'lists' => $pack->prices->pluck('price', 'name'),
                    ];
                })->values()->all();
            $stockAvailability[$product->id]['stock'] = $sources->whereIn('presentation_id', $packs->keys())->sum('quantity');
        }

        $stockAvailability = array_intersect_key($stockAvailability, $products->keyBy('id')->all());
        foreach ($stockAvailability as $id => $stock) {
            unset($stockAvailability[$id]['sources']);
        }

        $pointOfSales = $this->pointOfSalesFor($request);

        return view('pos.index', [
            'openRegister' => $openRegister,
            'pointOfSales' => $pointOfSales,
            'customers' => Customer::query()
                ->select(['id', 'name', 'document_number'])
                ->withCount('sales')
                ->when($companyId, fn ($query, $companyId) => $query->where('company_id', $companyId))
                ->where('is_active', true)
                ->whereNotNull('document_number')
                ->orderBy('name')
                ->get(),
            'paymentMethods' => PaymentMethod::query()
                ->where('company_id', $openRegister ? $openRegister->pointOfSale->company_id : $companyId)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
            'products' => $products,
            'quickSaleCategories' => $this->quickSaleCategories($companyId, $products),
            'quickUnitPresentation' => $unitPresentation,
            'stockAvailability' => $stockAvailability,
            'cashSummary' => $openRegister ? $this->cashRegisters->cashSummary($openRegister) : null,
        ]);
    }

    private function medicineVariantLabel(ProductVariant $variant): string
    {
        $strengths = $variant->components->map(fn ($component) => $component->concentration?->name)->filter()->implode(' + ');
        $base = trim($variant->form?->name.' '.$strengths);
        $base = $base === '' ? 'Sin formulación' : Str::limit($base, 100, '');

        if (preg_match('/ \(([2-9]|[1-9][0-9]+)\)$/u', $variant->name, $match)) {
            $display = Str::limit($base, 100 - strlen($match[0]), '');
            if ($variant->name === $display.$match[0]) {
                return $display;
            }
        }

        return $variant->name;
    }

    public function open(OpenCashRegisterRequest $request): RedirectResponse
    {
        $register = $this->cashRegisters->openForUser($request->validated(), $request->user());
        return redirect()->route('pos.index')->with('success', 'Caja abierta en '.$register->pointOfSale?->name.'.');
    }

    public function sale(StorePosSaleRequest $request): RedirectResponse
    {
        $user = $request->user();
        $this->cashRegisters->verifyPin($user, $request->validated('cash_code'));
        $register = $this->cashRegisters->openRegisterFor($user);
        abort_if(! $register, 422, 'Debes abrir caja antes de vender.');
        $sale = $this->sales->createFromPos($request->validated(), $register, $user);
        return redirect()->route('pos.index')->with('success', 'Venta registrada correctamente. Comprobante: '.$sale->receipt_number);
    }

    public function expense(StoreCashRegisterExpenseRequest $request): RedirectResponse
    {
        $this->cashRegisters->verifyPin($request->user(), $request->validated('cash_code'));
        $expense = $this->cashRegisters->registerExpense($request->validated(), $request->user());
        return redirect()->route('pos.index')->with('success', 'Egreso registrado correctamente por '.money_format_decimal($expense->amount).'.');
    }

    public function validateCashCode(Request $request): JsonResponse
    {
        $data = $request->validate(['cash_code' => ['required', 'string', 'digits:4']]);
        $this->cashRegisters->verifyPin($request->user(), $data['cash_code']);
        if (! $this->cashRegisters->openRegisterFor($request->user())) {
            throw ValidationException::withMessages(['cash_code' => 'Debes abrir tu caja antes de operar.']);
        }
        return response()->json(['user' => $request->user()->name]);
    }

    public function close(CloseCashRegisterRequest $request): RedirectResponse
    {
        $this->cashRegisters->closeForUser($request->validated(), $request->user());
        return redirect()->route('pos.index')->with('success', 'Tu caja se cerró correctamente.');
    }

    private function pointOfSalesFor(Request $request)
    {
        $query = PointOfSale::query()
            ->with(['branch', 'warehouse'])
            ->where('is_active', true)
            ->when(CompanyContext::id($request->user()), fn ($query, $companyId) => $query->where('company_id', $companyId))
            ->orderBy('name');

        return $query->get();
    }

    private function quickSaleCategories(?int $companyId, $products)
    {
        $groups = $products->groupBy(fn (Product $product) => $product->categoryIds());

        return Category::query()
            ->when($companyId, fn ($query, $companyId) => $query->where('company_id', $companyId))
            ->where('active', true)->whereIn('id', $groups->keys()->filter())
            ->orderBy('name')->get()
            ->each(fn ($category) => $category->setRelation('products', $groups->get($category->id)));
    }

    private function unitPresentation(?int $companyId): ?Presentation
    {
        return Presentation::query()
            ->when($companyId, fn ($query, $companyId) => $query->where('company_id', $companyId))
            ->where('is_active', true)
            ->where('units_per_package', 1)
            ->orderByRaw("CASE WHEN LOWER(name) = 'unidad' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->first();
    }

    private function stockAvailability(int $warehouseId): array
    {
        $result = [];
        $rows = InventoryStock::available()->with(['location', 'sourceSupplier:id,name', 'sourceManufacturer:id,name'])->where('inventory_stock.warehouse_id', $warehouseId)
            ->leftJoin('presentations as pres', 'pres.id', '=', 'inventory_stock.presentation_id')->addSelect('pres.name as label')->get();
        foreach ($rows as $row) {
            $id = $row->product_id;
            $result[$id] ??= ['stock' => 0, 'presentations' => []];
            $result[$id]['stock'] += (int) $row->quantity;
            if (! $row->presentation_id) {
                continue;
            }
            $result[$id]['sources'][] = $row;
            $p = $row->presentation_id;
            $result[$id]['presentations'][$p] ??= ['id' => $p, 'name' => $row->label, 'units_per_package' => $row->units_per_package, 'packages' => 0, 'units' => 0, 'lots' => []];
            $pack = &$result[$id]['presentations'][$p];
            $count = intdiv((int) $row->quantity, $row->units_per_package);
            $pack['packages'] += $count;
            $pack['units'] += (int) $row->quantity;
            $pack['lots'][] = $this->lotOption($row, $row->units_per_package);
            unset($pack);
        }
        foreach ($result as $id => $row) {
            $result[$id]['presentations'] = array_values($row['presentations']);
        }

        return $result;
    }

    private function lotOption(InventoryStock $row, int $factor): array
    {
        $expiry = $row->expires_on ? \Carbon\CarbonImmutable::parse($row->expires_on) : null;

        return [
            'id' => $row->id,
            'number' => $row->number,
            'origin' => $row->originLabel(),
            'expiry' => $expiry?->format($row->month_only ? 'm/Y' : 'd/m/Y'),
            'location' => ($row->location?->name ?? 'General').($row->location_level ? ' · Nivel '.$row->location_level : ''),
            'available' => intdiv((int) $row->quantity, $factor),
            'unpack' => $row->units_per_package > $factor ? $row->label : null,
        ];
    }
}
