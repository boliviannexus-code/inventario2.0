<section class="border-top mt-4 pt-3 col-12" data-product-step="2" data-standard-variant-list data-refresh-container>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <h3 class="h4 mb-0">Variantes comerciales</h3>
        <a class="btn btn-primary btn-sm" href="{{ route('products.edit', [$product, 'manage' => 1, 'new_variant' => 1]) }}" data-modal-url="{{ route('products.edit', [$product, 'manage' => 1, 'new_variant' => 1, 'commercial_modal' => 1, 'return_editor' => 1]) }}" data-modal-title="Nueva variante comercial" data-modal-size="xl">+ Nueva variante comercial</a>
    </div>
    <p class="text-muted">Configura cada variante con sus propias unidades, precio e inventario.</p>
    <div class="list-group">
        @foreach($standardVariants as $item)
            @php($basePack = $item->packs->firstWhere('kind', 'base'))
            @php($purchasePack = $item->packs->firstWhere('is_default_purchase', true))
            <div class="list-group-item d-flex flex-wrap align-items-center gap-2" data-standard-variant data-name="{{ $item->name }}" data-barcode="{{ $basePack?->codes->first()?->code }}" data-price="{{ $basePack?->sale_price }}" data-base="{{ $basePack?->unit?->name }}" data-purchase="{{ $purchasePack?->unit?->name }}" data-ready="{{ (int) $item->ready }}" data-income-url="{{ auth()->user()->can('purchases.create') && $product->active && $item->ready && $product->productType?->tracks_inventory && $product->productType?->code !== 'SERVICE' && $purchasePack?->is_active && $purchasePack->presentation_id ? route('purchases.create', ['product_id' => $product->id, 'presentation_id' => $purchasePack->presentation_id, 'from_summary' => 1]) : '' }}">
                <div class="me-auto"><strong>{{ $item->name }}</strong>@if($item->is_default) <span class="badge text-bg-secondary">Principal</span>@endif <small class="d-block text-secondary">SKU {{ $item->sku }}</small></div>
                <a class="btn btn-sm btn-outline-primary" href="{{ route('products.edit', [$product, 'manage' => 1, 'variant' => $item->id]) }}" data-modal-url="{{ route('products.edit', [$product, 'manage' => 1, 'variant' => $item->id, 'commercial_modal' => 1, 'return_editor' => 1]) }}" data-modal-title="Editar variante comercial" data-modal-size="xl" data-standard-edit>Editar</a>
            </div>
        @endforeach
    </div>
</section>
