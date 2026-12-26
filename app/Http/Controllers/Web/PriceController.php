<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\ProductPricing;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PriceController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        abort_unless(CompanyContext::canOperate(), 403);
        $request->validate(['product_id' => 'nullable|integer', 'variant_id' => 'nullable|integer', 'q' => 'nullable|string|max:255']);
        if ($request->filled('product_id')) {
            return redirect()->route('prices.show', array_filter([
                'product' => $request->integer('product_id'), 'variant_id' => $request->input('variant_id'),
            ]));
        }
        $term = trim((string) $request->input('q'));
        $query = CompanyContext::scope(Product::query())
            ->with(['manufacturer', 'brand', 'legacyDetail.measurementUnit', 'variants.manufacturer', 'variants.packs.unit'])
            ->when($request->filled('product_id'), fn ($q) => $q->whereKey($request->integer('product_id')))
            ->when($term !== '', fn ($q) => $q->where(fn ($p) => $p->whereLike('name', "%{$term}%")
                ->orWhereHas('manufacturer', fn ($m) => $m->whereLike('name', "%{$term}%"))
                ->orWhereHas('variants', fn ($v) => $v->where(fn ($s) => $s->whereLike('name', "%{$term}%")
                    ->orWhereLike('commercial_name', "%{$term}%")->orWhereLike('sku', "%{$term}%")
                    ->orWhereLike('liname_code', "%{$term}%")
                    ->orWhereHas('manufacturer', fn ($m) => $m->whereLike('name', "%{$term}%"))))
                ->orWhereHas('packs.codes', fn ($c) => $c->whereLike('code', "%{$term}%"))))
            ->orderByRaw("EXISTS (SELECT 1 FROM purchase_details d JOIN purchases p ON p.id=d.purchase_id
                WHERE d.product_id=products.id AND p.status='completed' AND p.deleted_at IS NULL) DESC")
            ->orderBy('name')->orderBy('id');
        $products = $query->paginate(10)->withQueryString();
        return view('prices.index', compact('products', 'term'));
    }

    public function show(Request $request, Product $product, ProductPricing $pricing): View
    {
        $this->authorize('update', $product);
        $request->validate(['variant_id' => 'nullable|integer|min:1']);
        $product->load(['manufacturer', 'brand', 'legacyDetail.measurementUnit', 'variants.manufacturer', 'variants.packs.unit']);
        $rows = $pricing->rows(collect([$product]));
        if ($request->filled('variant_id')) {
            $rows = $rows->filter(fn ($row) => $row['variant']?->id === $request->integer('variant_id'));
        }

        return view('prices.show', compact('product', 'rows'));
    }

    public function calculate(Request $request, Product $product, ProductPricing $pricing): JsonResponse
    {
        $this->authorize('update', $product);
        $data = $request->validate([
            'pack_id' => 'nullable|integer|min:1',
            'percentage' => 'required|numeric|decimal:0,2|min:0|max:99.99',
            'action' => 'required|in:preview,apply',
            'version' => 'required_if:action,apply|nullable|string|size:64',
        ], [
            'percentage.max' => 'El margen debe ser menor al 100 %.',
            'percentage.required' => 'Indica el porcentaje.',
            'percentage.decimal' => 'Usa hasta dos decimales en el porcentaje.',
        ]);

        return response()->json($pricing->quote($product, $data, $data['action'] === 'apply', $request->user()->id));
    }
}
