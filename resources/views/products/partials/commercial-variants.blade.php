    <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-2">
        <h3 class="h4 mb-0">Variantes comerciales de esta formulación</h3>
        @if(!$creating && $formulation && $commercialProduct)
            @can('create', \App\Models\Product::class)
                <a class="btn btn-sm btn-primary" data-switch-variant href="{{ route('products.edit', ['product' => $commercialProduct, 'new_variant' => 1, 'commercial_for' => $formulation, 'step' => 3]) }}">+ Nueva variante comercial</a>
            @endcan
        @endif
    </div>
    @if($commercials->isNotEmpty())
    <p class="text-secondary small mb-2">Guarda los cambios antes de cambiar de variante.</p>
    <div class="list-group">
        @foreach($commercials as $commercial)
            <div class="list-group-item">
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <div class="me-auto">
                        <strong>{{ $commercial->commercial_name ?? $commercial->product->name }}</strong> · {{ $commercial->manufacturer?->name ?? ($commercial->commercial_name === null ? $commercial->product->manufacturer?->name : null) ?? 'Laboratorio sin asignar' }}
                        <small class="text-secondary d-block">SKU {{ $commercial->sku }}</small>
                    </div>
                    @if($currentId == $commercial->id)
                        <span class="badge bg-primary-lt">Actual</span>
                    @endif
                    @can('update', $commercial->product)
                        @if($currentId != $commercial->id)
                            <a class="btn btn-sm btn-outline-primary" data-switch-variant data-commercial-edit href="{{ route('products.edit', [$commercial->product_id, 'variant' => $commercial->id, 'step' => 3]) }}">Editar</a>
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
    @else
        <p class="text-secondary mb-0">{{ $formulation ? 'Esta formulación todavía no tiene variantes comerciales registradas.' : 'Selecciona o guarda una forma y concentración para consultar sus variantes comerciales.' }}</p>
    @endif
