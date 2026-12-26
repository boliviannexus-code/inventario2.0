<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Country;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\ProductPresentation;
use App\Models\ProductVariant;
use App\Services\CategoryService;
use App\Services\IngredientCatalog;
use App\Services\LinameCatalog;
use App\Services\LinameProductImporter;
use App\Services\MedicineGrouping;
use App\Services\MedicinePackSuggestions;
use App\Services\PresentationCatalog;
use App\Services\ProductService;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
            'emptyCompanies' => auth()->user()->can('create', Product::class)
                ? CompanyContext::scope(Company::query(), column: 'id')
                    ->whereDoesntHave('products', fn ($products) => $products->withTrashed())
                    ->orderBy('name')->get(['id', 'name'])
                : collect(),
        ]);
    }

    public function importLiname(Request $request, LinameProductImporter $importer): RedirectResponse
    {
        $this->authorize('viewAny', Product::class);
        $this->authorize('create', Product::class);
        $request->validate(['company_id' => ['required', 'integer', 'min:1']]);
        $company = CompanyContext::scope(Company::query(), column: 'id')->findOrFail($request->integer('company_id'));

        try {
            $result = $importer->import($company->id, onlyIfEmpty: true);
        } catch (\RuntimeException $exception) {
            report($exception);

            return to_route('products.index')->with('liname_error', 'No se pudo importar LINAME. Revisa que la categoría Medicamentos, el tipo Medicamento, las formas y las concentraciones estén activos.');
        }

        if ($result['products'] === 0) {
            return to_route('products.index')->with('liname_error', 'La empresa ya tiene productos. Se conservó el catálogo existente.');
        }

        return to_route('products.index')->with('success', "Se cargaron {$result['products']} medicamentos y {$result['variants']} variantes en {$company->name}.");
    }

    public function create(Request $request): View|RedirectResponse
    {
        $this->authorize('create', Product::class);

        if ($request->filled('commercial_for')) {
            $source = app(MedicineGrouping::class)->source($request->integer('commercial_for'), CompanyContext::id());
            abort_unless($source?->product, 404);
            $this->authorize('update', $source->product);

            return to_route('products.edit', ['product' => $source->product, 'new_variant' => 1, 'commercial_for' => $request->integer('commercial_for'), 'step' => 3]);
        }

        return view($request->ajax() ? 'products.partials.create-form' : 'products.create', $this->formOptions());
    }

    public function previewStore(StoreProductRequest $request): JsonResponse
    {
        $this->products->validatePreview(null, $request->validated());

        return response()->json(['success' => true]);
    }

    public function previewUpdate(UpdateProductRequest $request, Product $product): JsonResponse
    {
        $this->authorize('update', $product);
        $this->products->validatePreview($product, $request->validated());

        return response()->json(['success' => true]);
    }

    public function store(StoreProductRequest $request): JsonResponse|RedirectResponse
    {
        $product = $this->products->create($request->validated());

        return $this->saved($request, $product, true);
    }

    public function show(Request $request, Product $product): View|RedirectResponse
    {
        $this->authorize('view', $product);
        if (! $request->ajax() && $product->productType?->code === 'MEDICINE' && $request->user()->can('update', $product)) {
            return to_route('products.edit', ['product' => $product, 'step' => 1]);
        }

        return view($request->ajax() ? 'products.partials.show' : 'products.show', [
            'product' => $product->load(['category.parent', 'additionalCategories.parent', 'productType', 'brand', 'manufacturer', 'company', 'variants.packs.codes', 'variants.formulation', 'variants.form', 'variants.components.concentration']),
            'references' => app(LinameCatalog::class)->references(),
        ]);
    }

    public function variants(Request $request, Product $product): View
    {
        $this->authorize('view', $product);
        $product->load(['productType', 'category.parent', 'additionalCategories', 'manufacturer', 'brand']);
        $variants = $product->variants()->with(['packs.codes', 'packs.prices', 'packs.unit', 'form', 'components.concentration', 'formulation', 'manufacturer'])
            ->orderByDesc('is_default')->orderBy('name')->get();
        $sellable = $product->active ? $product->variants()->sellable()->pluck('id') : collect();
        $stock = $request->user()->can('inventory.view')
            ? $product->inventoryMovements()->whereHas('warehouse', fn ($q) => $q->where('company_id', $product->company_id))
                ->selectRaw('product_variant_id, sum(quantity) as total')->groupBy('product_variant_id')->pluck('total', 'product_variant_id')
            : null;

        return view('products.variants', compact('product', 'variants', 'sellable', 'stock'));
    }

    public function setVariantStatus(Request $request, Product $product, int $variant): RedirectResponse
    {
        $this->authorize('update', $product);
        $request->validate(['active' => 'required|boolean']);
        $active = $request->boolean('active');
        DB::transaction(function () use ($product, $variant, $active) {
            $product->newQuery()->lockForUpdate()->findOrFail($product->id);
            $item = $product->variants()->findOrFail($variant);
            abort_unless($item->packs()->exists(), 422, 'Configura una presentación primero.');
            $item->packs()->update(['is_active' => $active]);
        });

        return back()->with('success', $active ? 'Variante activada.' : 'Variante desactivada.');
    }

    public function edit(Request $request, Product $product): View
    {
        $this->authorize('update', $product);

        if ($request->ajax() && $request->boolean('commercial_modal') && $product->productType?->code !== 'MEDICINE') {
            return view('products.partials.standard-commercial-form', $this->formOptions($product));
        }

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
        if ($product->relationLoaded('registeredVariant') && $product->registeredVariant->packs()->where('kind', 'base')->where('is_active', false)->exists()) {
            $message = 'Cambios guardados. La variante sigue inactiva.';
        }
        if ($request->boolean('add_commercial') && $request->user()->can('create', Product::class) && $request->user()->can('view', $product)) {
            $formulation = $product->registeredVariant?->fresh()?->medicine_formulation_id;
            if ($formulation) {
                if ($request->ajax()) return response()->json(['success' => true, 'message' => $message, 'next_url' => route('products.edit', ['product' => $product, 'new_variant' => 1, 'commercial_for' => $formulation, 'step' => 3])]);
                return to_route('products.edit', ['product' => $product, 'new_variant' => 1, 'commercial_for' => $formulation, 'step' => 3])->with('success', $message);
            }

            if ($request->ajax()) return response()->json(['success' => true, 'message' => 'Borrador guardado. Completa la forma y concentración antes de agregar otra variante comercial.', 'next_url' => route('products.edit', ['product' => $product, 'variant' => $product->registeredVariant?->id, 'step' => 2])]);
            return to_route('products.edit', ['product' => $product, 'variant' => $product->registeredVariant?->id, 'step' => 2])
                ->with('success', 'Borrador guardado. Completa la forma y concentración antes de agregar otra variante comercial.');
        }
        if ($request->filled('continue_step') && $product->relationLoaded('registeredVariant')) {
            $step = max(1, min(4, $request->integer('continue_step')));
            $parameters = array_filter(['product' => $product->id, 'variant' => $product->registeredVariant->id, 'step' => $step, 'manage' => $request->boolean('manage') ? 1 : null]);
            if ($request->ajax()) return response()->json(['success' => true, 'message' => $message, 'next_url' => route('products.edit', $parameters)]);
            return redirect()->route('products.edit', $parameters)->with('success', $message);
        }

        if ($request->ajax() && $request->boolean('save_variant') && $product->relationLoaded('registeredVariant')) {
            return response()->json(['success' => true, 'message' => $message, 'next_url' => route('products.edit', array_filter([
                'product' => $product->id, 'variant' => $product->registeredVariant->id, 'step' => 3,
                'manage' => $request->boolean('manage') ? 1 : null,
            ]))]);
        }

        if ($request->boolean('income')) {
            $url = route('purchases.create', ['product_id' => $product->id,
                'presentation_id' => $product->registeredVariant->packs()->where('is_default_purchase', true)->value('presentation_id')]);

            return $request->ajax() ? response()->json(['success' => true, 'redirect_url' => $url, 'return_url' => route('products.edit', $product)]) : redirect($url);
        }

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'redirect_url' => ! $created && $request->boolean('manage') && $request->user()->can('view', $product)
                    ? route('products.variants', $product) : route('products.index'),
                'data' => [
                    'id' => $product->id,
                ],
            ], $created ? 201 : 200);
        }

        if (! $created && $request->boolean('manage') && $request->user()->can('view', $product)) {
            return redirect()->route('products.variants', $product)->with('success', $message);
        }

        return redirect()->route('products.index')->with('success', $message);
    }

    public function destroy(Product $product): RedirectResponse
    {
        $this->authorize('delete', $product);

        $this->products->delete($product);

        return redirect()
            ->route('products.index')
            ->with('success', 'Producto eliminado correctamente.');
    }

    public function storeIngredient(Request $request, IngredientCatalog $catalog): JsonResponse
    {
        abort_unless(CompanyContext::canOperate() && $request->user()->canAny(['products.create', 'products.update']), 403);
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
        ]);

        return response()->json(['data' => $catalog->create(CompanyContext::id(), $data['name'], $data['description'] ?? null)], 201);
    }

    public function lookup(Request $request, LinameCatalog $catalog): JsonResponse
    {
        abort_unless(CompanyContext::canOperate() && $request->user()->canAny(['products.create', 'products.update']), 403);
        $company = CompanyContext::id();
        if ($request->filled('commercial_for')) {
            $this->authorize('viewAny', Product::class);
            $formulation = $request->integer('commercial_for');
            $product = Product::where('company_id', $company)->findOrFail($request->integer('product'));
            $this->authorize('view', $product);
            $commercials = $this->commercialVariants($company, $formulation, $product->id);

            return response()->json(['html' => view('products.partials.commercial-variants', [
                'commercials' => $commercials, 'formulation' => $formulation,
                'currentId' => $request->integer('current'), 'creating' => $request->boolean('creating'),
                'commercialProduct' => $product,
            ])->render()]);
        }
        if ($request->boolean('liname')) {
            $medicines = collect($catalog->companyOptions($company)['medicines'])
                ->map(fn ($row) => [$row[1], $row[2]->id, $row[3]->id, $row[4]]);

            return response()->json($request->boolean('ingredients') ? [
                'medicines' => $medicines,
                'ingredients' => app(IngredientCatalog::class)->options($company),
            ] : $medicines);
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

    private function commercialVariants(?int $company, int $formulation, int $productId)
    {
        return ProductVariant::where('company_id', $company)->where('product_id', $productId)->where('medicine_formulation_id', $formulation)
            ->whereHas('product', fn ($query) => $query->where('company_id', $company))
            ->with(['product.manufacturer', 'manufacturer', 'packs.unit', 'packs.codes', 'packs.prices'])
            ->orderBy('id')->get();
    }

    private function formOptions(?Product $product = null): array
    {
        $company = $product?->company_id ?? CompanyContext::id();
        $options = app(LinameCatalog::class)->companyOptions($company, $product);
        unset($options['medicines']);
        $duplicate = $product && request()->filled('duplicate');
        $new = $product && ($duplicate || request()->boolean('new_variant'));
        $variant = $product && ! $new ? (request()->filled('variant')
            ? $product->variants()->findOrFail(request()->integer('variant'))
            : $product->variants()->where('is_default', true)->first()) : null;
        if ($duplicate) {
            $variant = $product->variants()->findOrFail(request()->integer('duplicate'));
            $variant->name = mb_substr($variant->name, 0, 92).' (copia)';
            $variant->liname_code = null;
            $variant->registration = $variant->valid_until = null;
        }
        if ($new && ! $duplicate && $product->productType?->code === 'MEDICINE') {
            $commercial = request()->filled('commercial_for');
            $source = $product->variants()->with(['components', 'formulation'])
                ->when($commercial,
                    fn ($query) => $query->where('medicine_formulation_id', request()->integer('commercial_for'))->with(['packs', 'settings']),
                    fn ($query) => $query->orderByDesc('is_default'))
                ->orderBy('id')->first();
            if ($commercial) abort_unless($source, 404);
            if ($source) {
                $variant = $product->variants()->make($commercial ? $source->only([
                    'medicine_formulation_id', 'pharmaceutical_form_id', 'dispensing',
                    'commercial_name', 'fractional', 'batch', 'expiration',
                ]) : []);
                $variant->dispensing = $product->variants()->where('is_default', true)->value('dispensing');
                $variant->setRelation('components', $commercial ? $source->components : $source->components->map(fn ($component) => new \App\Models\VariantComponent(['ingredient' => $component->ingredient])));
                $variant->setRelation('packs', $commercial ? $source->packs : collect());
                $variant->setRelation('settings', $commercial ? $source->settings : collect());
                $variant->setRelation('formulation', $commercial ? $source->formulation : null);
            }
        }
        if ($variant?->exists) {
            $variant->load(['packs.codes', 'settings', 'components', 'formulation']);
        }

        $commercialSource = null;
        $commercials = $product && $variant?->medicine_formulation_id && auth()->user()->can('viewAny', Product::class)
            ? $this->commercialVariants($company, $variant->medicine_formulation_id, $product->id)
            : collect();

        $existingMedicineVariants = $product && $product->productType?->code === 'MEDICINE'
            ? $product->variants()->with(['form', 'components.concentration'])->orderByDesc('is_default')->orderBy('name')->get()->unique(fn ($item) => $item->medicine_formulation_id ? 'form:'.$item->medicine_formulation_id : 'variant:'.$item->id)->values()
            : collect();
        $summaryVariants = $product && $product->productType?->code === 'MEDICINE'
            ? $product->variants()->with(['form', 'components.concentration', 'manufacturer', 'packs.unit'])->orderByDesc('is_default')->orderBy('id')->get()
            : collect();

        $standardVariants = $product && $product->productType?->code !== 'MEDICINE'
            ? $product->variants()->with(['packs.unit', 'packs.codes'])->orderByDesc('is_default')->orderBy('id')->get()
            : collect();

        $units = MeasurementUnit::where('company_id', $company)->where('is_active', true)->orderBy('name')->get();

        return $options + compact('product', 'variant', 'new', 'duplicate', 'existingMedicineVariants', 'summaryVariants', 'commercialSource', 'commercials', 'standardVariants') + [
            'references' => app(LinameCatalog::class)->references(),
            'formulations' => app(MedicineGrouping::class)->options($company),
            'categories' => $this->categories->productOptions($company),
            'countries' => Country::orderBy('name')->get(),
            'units' => $units,
            'packTemplates' => app(PresentationCatalog::class)->templates($company),
            'packSuggestions' => app(MedicinePackSuggestions::class)->codesForForms($options['forms']),
            'branches' => Branch::where('company_id', $company)->where('is_active', true)
                ->with(['warehouses' => fn ($q) => $q->where('company_id', $company)->where('is_active', true)->with('locations')])->get(),
        ];
    }
}
