    <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-2">
        <h3 class="h4 mb-0">Variantes comerciales de esta formulación</h3>
        @if(!$creating && $formulation && $commercialProduct)
            @can('create', \App\Models\Product::class)
                <a class="btn btn-sm btn-primary" data-switch-variant data-commercial-edit data-open-commercial href="{{ route('products.edit', ['product' => $commercialProduct, 'new_variant' => 1, 'commercial_for' => $formulation, 'step' => 3]) }}">+ Nueva variante comercial</a>
            @endcan
        @endif
    </div>
    @if($commercials->isNotEmpty())
    <div class="list-group medicine-commercial-list">
        @foreach($commercials as $commercial)
            <div class="list-group-item py-2 px-2" @if($currentId == $commercial->id) aria-current="true" @endif>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <div class="me-auto">
                        <strong>{{ $commercial->commercial_name ?? $commercial->product->name }}</strong> · {{ $commercial->manufacturer?->name ?? ($commercial->commercial_name === null ? $commercial->product->manufacturer?->name : null) ?? 'Laboratorio sin asignar' }}
                        <small class="text-secondary d-block">SKU {{ $commercial->sku }}</small>
                    </div>
                    @if($currentId == $commercial->id)
                        <span class="badge bg-primary-lt">Actual</span>
                    @endif
                    @if($commercial->packs->isNotEmpty())
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-view-packs aria-haspopup="dialog">
                            Ver presentaciones guardadas ({{ $commercial->packs->count() }})
                        </button>
                        <dialog class="commercial-dialog border rounded shadow p-4" data-saved-packs aria-labelledby="saved-packs-{{ $commercial->id }}">
                            <div class="d-flex align-items-start justify-content-between gap-2">
                                <div>
                                    <h3 class="h3 mb-1" id="saved-packs-{{ $commercial->id }}">Presentaciones guardadas</h3>
                                    <span class="text-secondary">{{ $commercial->commercial_name ?? $commercial->product->name }} · SKU {{ $commercial->sku }}</span>
                                </div>
                                <button type="button" class="btn-close" data-close-packs aria-label="Cerrar"></button>
                            </div>
                            @include('products.partials.pack-table', ['variant' => $commercial])
                        </dialog>
                    @else
                        <small class="text-secondary">Sin presentaciones configuradas</small>
                    @endif
                    @can('update', $commercial->product)
                        @if($currentId == $commercial->id)
                            <button type="button" class="btn btn-sm btn-outline-primary" data-commercial-current>Editar</button>
                        @else
                            <a class="btn btn-sm btn-outline-primary" data-switch-variant data-commercial-edit data-open-commercial href="{{ route('products.edit', [$commercial->product_id, 'variant' => $commercial->id, 'step' => 3]) }}">Editar</a>
                        @endif
                    @endcan
                </div>
            </div>
        @endforeach
    </div>
    @else
        <p class="text-secondary mb-0">{{ $formulation ? 'Esta formulación todavía no tiene variantes comerciales registradas.' : 'Selecciona o guarda una forma y concentración para consultar sus variantes comerciales.' }}</p>
    @endif
