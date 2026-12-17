<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Branch;
use App\Models\Country;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\ProductPresentation;
use App\Services\CategoryService;
use App\Services\LinameCatalog;
use App\Services\ProductService;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductService $products,
        private readonly CategoryService $categories
    ) {}

    public function index(): View
    {
        $this->authorize('viewAny', Product::class);

        return view('products.index', [
            'products' => $this->products->paginate(),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Product::class);

        return view($request->ajax() ? 'products.partials.create-form' : 'products.create', $this->formOptions());
    }

    public function store(StoreProductRequest $request): JsonResponse|RedirectResponse
    {
        $product = $this->products->create($request->validated());

        return $this->saved($request, $product, true);
    }

    public function show(Request $request, Product $product): View
    {
        $this->authorize('view', $product);

        return view($request->ajax() ? 'products.partials.show' : 'products.show', [
            'product' => $product->load(['category', 'productType', 'brand', 'manufacturer', 'company', 'variants.packs.codes']),
            'references' => app(LinameCatalog::class)->references(),
        ]);
    }

    public function edit(Request $request, Product $product): View
    {
        $this->authorize('update', $product);

        return view($request->ajax() ? 'products.partials.edit-form' : 'products.edit', $this->formOptions($product));
    }

    public function update(UpdateProductRequest $request, Product $product): JsonResponse|RedirectResponse
    {
        $this->authorize('update', $product);

        $product = $this->products->update($product, $request->validated());

        return $this->saved($request, $product, false);
    }

    private function saved(Request $request, Product $product, bool $created): JsonResponse|RedirectResponse
    {
        $message = $created ? 'Producto creado correctamente.' : 'Producto actualizado correctamente.';
        if ($product->relationLoaded('registeredVariant') && ! $product->variants()->whereKey($product->registeredVariant->id)->sellable()->exists()) {
            $message = 'Variante guardada como borrador. Venta bloqueada.';
        }
        if ($request->boolean('income')) {
            return redirect()->route('purchases.create', ['product_id' => $product->id,
                'presentation_id' => $product->registeredVariant->packs()->where('is_default_purchase', true)->value('presentation_id')]);
        }

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => [
                    'id' => $product->id,
                ],
            ], $created ? 201 : 200);
        }

        return redirect()
            ->route('products.index')
            ->with('success', $message);
    }

    public function destroy(Product $product): RedirectResponse
    {
        $this->authorize('delete', $product);

        $this->products->delete($product);

        return redirect()
            ->route('products.index')
            ->with('success', 'Producto eliminado correctamente.');
    }

    public function lookup(Request $request, LinameCatalog $catalog): JsonResponse
    {
        abort_unless(CompanyContext::canOperate() && $request->user()->canAny(['products.create', 'products.update']), 403);
        $company = CompanyContext::id();
        if ($request->boolean('liname')) {
            return response()->json(collect($catalog->companyOptions($company)['medicines'])
                ->map(fn ($row) => [$row[1], $row[2]->id, $row[3]->id, $row[4]]));
        }
        $code = $request->validate(['code' => 'required|string|max:128'])['code'];
        $find = fn ($id) => ProductPresentation::whereHas('codes', fn ($q) => $q->where('company_id', $id)->where('code', $code))
            ->whereHas('variant.product', fn ($q) => $q->where('company_id', $id)->when($id === null, fn ($q) => $q->where('active', true)))->first();
        if ($pack = $find($company)) {
            return response()->json(['duplicate' => $pack->variant->product->name, 'variant' => $pack->product_variant_id]);
        }
        if ($company && ($pack = $find(null))) {
            $variant = $pack->variant->load('components.concentration', 'form');
            $master = $variant->product;
            $localId = fn ($entry) => $entry ? $entry->newQuery()->where('company_id', $company)->where('is_active', true)
                ->where($entry->source_name ? 'source_name' : 'name', $entry->source_name ?: $entry->name)->value('id') : null;

            return response()->json(['name' => $master->name, 'type' => $master->productType?->code,
                'form' => $localId($variant->form), 'routes' => $variant->routes, 'release' => $variant->release,
                'components' => $variant->components->map(fn ($row) => ['ingredient' => $row->ingredient,
                    'strength' => $localId($row->concentration), 'atq' => $row->atq]),
                'unit' => $pack->unit?->abbreviation, 'country_id' => $variant->country_id,
                'brand' => $master->brand?->name, 'manufacturer' => $master->manufacturer?->name,
                'category' => $master->category?->name, 'description' => $master->description]);
        }

        return response()->json([]);
    }

    private function formOptions(?Product $product = null): array
    {
        $company = $product?->company_id ?? CompanyContext::id();
        $options = app(LinameCatalog::class)->companyOptions($company, $product);
        unset($options['medicines']);
        $new = $product && request()->boolean('new_variant');
        $variant = $product && ! $new ? (request()->filled('variant')
            ? $product->variants()->findOrFail(request()->integer('variant'))
            : $product->variants()->where('is_default', true)->first()) : null;
        $variant?->load(['packs.codes', 'settings', 'components']);

        return $options + compact('product', 'variant', 'new') + [
            'references' => $variant?->liname_code ? app(LinameCatalog::class)->references() : [],
            'categories' => $this->categories->productOptions($company),
            'countries' => Country::orderBy('name')->get(),
            'units' => MeasurementUnit::where('company_id', $company)->where('is_active', true)->orderBy('name')->get(),
            'branches' => Branch::where('company_id', $company)->where('is_active', true)
                ->with(['warehouses' => fn ($q) => $q->where('company_id', $company)->where('is_active', true)->with('locations')])->get(),
        ];
    }
}
