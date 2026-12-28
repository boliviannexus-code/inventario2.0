<section class="medicine-summary mt-4" data-medicine data-wizard-stage="4" hidden aria-labelledby="medicine-summary-title">
    <div class="medicine-summary__heading">
        <span class="medicine-summary__eyebrow">Resumen del medicamento</span>
        <h2 id="medicine-summary-title" class="h3 mb-1">{{ $product?->name ?? 'Medicamento sin guardar' }}</h2>
        <p class="text-secondary mb-0">Formas, concentraciones y variantes comerciales registradas.</p>
    </div>
    @forelse($summaryVariants->groupBy(fn ($item) => $item->medicine_formulation_id ? 'form:'.$item->medicine_formulation_id : 'draft:'.$item->id) as $formVariants)
        @php($formVariant = $formVariants->first())
        <article class="medicine-summary__form" data-summary-form>
            <div class="medicine-summary__form-heading">
                <span class="medicine-summary__icon"><i class="ti ti-flask" aria-hidden="true"></i></span>
                <div>
                    <h3 class="h4 mb-1">{{ $formVariant->form?->name ?? 'Forma pendiente' }} · {{ $formVariant->components->map(fn ($component) => trim($component->ingredient.' '.($component->concentration?->name ?? '')))->filter()->implode(' + ') ?: 'Concentración pendiente' }}</h3>
                    <span class="text-secondary small">Dispensación: {{ $formVariant->dispensing ?? 'Sin configurar' }}</span>
                </div>
            </div>
            <div class="medicine-summary__variants">
                @foreach($formVariants as $commercial)
                    @php($base = $commercial->packs->firstWhere('kind', 'base'))
                    @php($purchase = $commercial->packs->firstWhere('is_default_purchase', true))
                    <div class="medicine-summary__variant" data-summary-commercial>
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-1">
                            <div><strong>{{ $commercial->commercial_name ?? $product?->name }}</strong> <span class="text-secondary small">· {{ $commercial->manufacturer?->name ?? ($commercial->commercial_name === null ? $product?->manufacturer?->name : null) ?? 'Laboratorio sin asignar' }}</span></div>
                            <div class="d-flex align-items-center gap-2 ms-auto">
                                <span class="badge {{ $commercial->ready ? 'bg-success-lt' : 'bg-warning-lt' }}">{{ $commercial->ready ? 'Configurada' : 'Borrador' }}</span>
                                @php($action = $commercial->ready ? 'Editar' : 'Configurar')
                                <a class="btn btn-sm {{ $commercial->ready ? 'btn-outline-primary' : 'btn-primary' }}" data-switch-variant {{ $commercial->ready ? 'data-form-edit' : 'data-commercial-edit' }}
                                   href="{{ route('products.edit', array_filter(['product' => $product->id, 'variant' => $commercial->id, 'step' => $commercial->ready ? 2 : 3, 'manage' => request()->boolean('manage') ? 1 : null])) }}"
                                   aria-label="{{ $action }} {{ $commercial->commercial_name ?? $product?->name }}">{{ $action }}</a>
                                @can('purchases.create')
                                    @if($commercial->ready && $product->active && $purchase?->is_active && $purchase->presentation_id)
                                        <a class="btn btn-sm btn-outline-success" target="_blank" rel="noopener" href="{{ route('purchases.create', ['product_id' => $product->id, 'presentation_id' => $purchase->presentation_id, 'from_summary' => 1]) }}">Ingresar inventario</a>
                                    @endif
                                @endcan
                            </div>
                        </div>
                        <div class="medicine-summary__details">
                            <span><strong>Compra:</strong> {{ $purchase?->unit?->name ?? 'Sin configurar' }}</span>
                            <span><strong>Unidad base:</strong> {{ $base?->unit?->name ?? 'Sin configurar' }}</span>
                            <span><strong>Precio:</strong> {{ $base?->sale_price !== null ? 'Bs '.number_format($base->sale_price, 2, ',', '.') : 'Sin precio' }}</span>
                        </div>
                        @if($commercial->packs->isNotEmpty())
                            <div class="small text-secondary">Presentaciones: {{ $commercial->packs->map(fn ($pack) => ($pack->unit?->name ?? $pack->name).' × '.$pack->units_per_package)->implode(' · ') }}</div>
                        @endif
                    </div>
                @endforeach
            </div>
        </article>
    @empty
        <p class="text-secondary mt-3 mb-0">Guarda el medicamento para ver sus formas y variantes comerciales.</p>
    @endforelse
</section>
