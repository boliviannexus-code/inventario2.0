@if($commercials->isNotEmpty())
    <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-2">
        <h3 class="h4 mb-0">Variantes comerciales de esta formulación</h3>
        @if(!$creating)
            @can('create', \App\Models\Product::class)
                <a class="btn btn-sm btn-primary" data-switch-variant href="{{ route('products.create', ['commercial_for' => $formulation, 'step' => 3]) }}">+ Nueva variante comercial</a>
            @endcan
        @endif
    </div>
    <div class="list-group">
        @foreach($commercials as $commercial)
            <div class="list-group-item">
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <div class="me-auto">
                        <strong>{{ $commercial->product->name }}</strong> · {{ $commercial->product->manufacturer?->name ?? 'Laboratorio sin asignar' }}
                        <small class="text-secondary d-block">SKU {{ $commercial->sku }}</small>
                    </div>
                    @if($currentId == $commercial->id)
                        <span class="badge bg-primary-lt">Actual</span>
                    @endif
                    @can('update', $commercial->product)
                        @if($currentId != $commercial->id)
                            <a class="btn btn-sm btn-outline-primary" data-switch-variant href="{{ route('products.edit', [$commercial->product_id, 'variant' => $commercial->id, 'step' => 3]) }}">Editar</a>
                            <a class="btn btn-sm btn-outline-primary" data-switch-variant href="{{ route('products.edit', [$commercial->product_id, 'variant' => $commercial->id, 'step' => 4]) }}">Presentaciones y precios</a>
                        @else
                            <button type="button" class="btn btn-sm btn-outline-primary" data-commercial-packs>Presentaciones y precios</button>
                        @endif
                    @endcan
                </div>
                @if($commercial->packs->isNotEmpty())
                    <details class="mt-2">
                        <summary class="text-primary">Ver presentaciones guardadas ({{ $commercial->packs->count() }})</summary>
                        @include('products.partials.pack-table', ['variant' => $commercial])
                    </details>
                @else
                    <small class="text-secondary">Sin presentaciones configuradas</small>
                @endif
            </div>
        @endforeach
    </div>
@endif
