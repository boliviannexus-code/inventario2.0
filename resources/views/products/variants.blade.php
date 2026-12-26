@extends('layouts.admin')

@php($medicine = $product->productType?->code === 'MEDICINE')
@section('title', ($medicine ? 'Medicamento' : 'Gestionar variantes').' | Inventario POS')
@section('page-title', $medicine ? 'Medicamento' : 'Gestionar variantes')
@section('page-subtitle', $product->name)

@section('content')
    <div data-refresh-container>
    <div class="d-flex justify-content-between mb-3">
        <a href="{{ route('products.index') }}" class="btn btn-outline-secondary">Volver a productos</a>
        @can('update', $product)
            <a href="{{ route('products.edit', array_filter([$product, 'manage' => 1, 'new_variant' => 1, 'step' => $medicine ? 2 : null])) }}" class="btn btn-primary" @unless($medicine) data-modal-url="{{ route('products.edit', [$product, 'manage' => 1, 'new_variant' => 1, 'commercial_modal' => 1]) }}" data-modal-title="Nueva variante comercial" data-modal-size="xl" @endunless>{{ $medicine ? 'Agregar forma y concentración' : 'Agregar variante' }}</a>
        @endcan
    </div>
    @if($medicine)
        <section class="card mb-3" aria-labelledby="medicine-heading">
            <div class="card-body">
                <h2 id="medicine-heading" class="h3 mb-2">{{ $product->name }}</h2>
                <div class="text-secondary">{{ $product->category?->display_name ?? 'Sin categoría' }}
                    @foreach($product->additionalCategories as $category) · {{ $category->display_name }} @endforeach
                </div>
                <div class="mt-2"><strong>Principios activos:</strong>
                    {{ $variants->flatMap(fn ($item) => $item->components->pluck('ingredient'))->filter()->unique()->implode(' + ') ?: 'Sin configurar' }}
                </div>
                <p class="text-secondary mb-0 mt-2">Selecciona una forma y concentración para consultar o configurar sus presentaciones.</p>
            </div>
        </section>
        <h2 class="h3">Formas y concentraciones</h2>
    @endif
    @if(!$product->active)
        <div class="alert alert-warning">El producto está inactivo. Sus variantes no se pueden vender.</div>
    @endif
    @if($medicine)
        @forelse($variants->groupBy(fn ($item) => $item->medicine_formulation_id ? 'form:'.$item->medicine_formulation_id : 'draft:'.$item->id) as $forms)
            @php($formVariant = $forms->first())
            <article class="card mb-3">
                <div class="card-body">
                    <h3 class="h4">{{ $formVariant->form?->name ?? 'Forma sin configurar' }} · {{ $formVariant->components->map(fn ($component) => trim($component->ingredient.' '.$component->concentration?->name))->filter()->implode(' + ') ?: 'Concentración sin configurar' }}</h3>
                    <div class="text-secondary mb-3">Dispensación: {{ $formVariant->dispensing ?? 'Sin configurar' }}</div>
                    <h4 class="h5">Variantes comerciales</h4>
                    <div class="list-group">
                        @foreach($forms as $commercial)
                            @php($base = $commercial->packs->firstWhere('kind', 'base'))
                            <div class="list-group-item d-flex flex-wrap align-items-center gap-2">
                                <div class="me-auto"><strong>{{ $commercial->commercial_name ?? $product->name }}</strong> · {{ $commercial->manufacturer?->name ?? ($commercial->commercial_name === null ? $product->manufacturer?->name : null) ?? 'Laboratorio sin asignar' }}<div class="small text-secondary">SKU {{ $commercial->sku }}</div></div>
                                @if($stock !== null)<span>Existencias: {{ $stock->get($commercial->id, 0) }} {{ $base?->unit?->abbreviation }}</span>@endif
                                <span class="badge {{ !$base || ($base->is_active && !$sellable->contains($commercial->id)) ? 'text-bg-warning' : ($base->is_active ? 'text-bg-success' : 'text-bg-secondary') }}">{{ !$base ? 'Sin configurar' : (!$base->is_active ? 'Inactiva' : ($sellable->contains($commercial->id) ? 'Disponible para venta' : 'Venta bloqueada')) }}</span>
                                @can('update', $product)
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('products.edit', [$product, 'manage' => 1, 'variant' => $commercial->id, 'step' => 3]) }}">Editar</a>
                                    @if($base)
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('prices.index', ['product_id' => $product->id, 'variant_id' => $commercial->id]) }}">Gestionar precios</a>
                                        <form method="POST" action="{{ route('products.variants.status', [$product, $commercial]) }}">@csrf @method('PATCH')<button class="btn btn-sm {{ $base->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}" name="active" value="{{ (int) !$base->is_active }}">{{ $base->is_active ? 'Desactivar' : 'Activar' }}</button></form>
                                    @endif
                                @endcan
                                @if($base)<details class="w-100 mt-2"><summary class="text-primary">Ver presentaciones ({{ $commercial->packs->count() }})</summary>@include('products.partials.pack-table', ['variant' => $commercial])</details>@endif
                            </div>
                        @endforeach
                    </div>
                    @can('update', $product)
                        <a class="btn btn-sm btn-outline-primary mt-3" href="{{ route('products.edit', [$product, 'manage' => 1, 'variant' => $formVariant->id, 'step' => 2]) }}">Editar forma y concentración</a>
                        @if($formVariant->medicine_formulation_id)
                            <a class="btn btn-sm btn-primary mt-3" href="{{ route('products.edit', [$product, 'new_variant' => 1, 'commercial_for' => $formVariant->medicine_formulation_id, 'step' => 3]) }}">+ Nueva variante comercial</a>
                        @endif
                    @endcan
                </div>
            </article>
        @empty
            <div class="card card-body">Este medicamento aún no tiene formas y concentraciones.</div>
        @endforelse
    @else
        <section class="card mb-3" aria-labelledby="product-heading">
            <div class="card-body">
                <h2 id="product-heading" class="h3 mb-2">{{ $product->name }}</h2>
                <div class="text-secondary">{{ $product->category?->display_name ?? 'Sin categoría' }}
                    @foreach($product->additionalCategories as $category) · {{ $category->display_name }} @endforeach
                </div>
                <p class="text-secondary mb-0 mt-2">Consulta las variantes y sus presentaciones, precios y existencias.</p>
            </div>
        </section>
        <h2 class="h3">Variantes</h2>
        <article class="card mb-3">
            <div class="card-body">
                @forelse($variants as $variant)
                    @if($loop->first)<div class="list-group">@endif
                    @php($base = $variant->packs->firstWhere('kind', 'base'))
                    <div class="list-group-item d-flex flex-wrap align-items-center gap-2">
                        <div class="me-auto">
                            <strong>{{ $variant->name }}</strong>
                            @if($variant->is_default)<span class="badge text-bg-secondary">Principal</span>@endif
                            <div class="small text-secondary">SKU {{ $variant->sku }}</div>
                        </div>
                        @if($stock !== null && $product->productType?->tracks_inventory)
                            <span>Existencias totales: {{ $stock->get($variant->id, 0) }} {{ $base?->unit?->abbreviation }}</span>
                        @endif
                        <span class="badge {{ !$base || ($base->is_active && !$sellable->contains($variant->id)) ? 'text-bg-warning' : ($base->is_active ? 'text-bg-success' : 'text-bg-secondary') }}">{{ !$base ? 'Sin configurar' : (!$base->is_active ? 'Inactiva' : ($sellable->contains($variant->id) ? 'Disponible para venta' : 'Activa · Venta bloqueada')) }}</span>
                        @can('update', $product)
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('products.edit', [$product, 'manage' => 1, 'variant' => $variant->id]) }}" data-modal-url="{{ route('products.edit', [$product, 'manage' => 1, 'variant' => $variant->id, 'commercial_modal' => 1]) }}" data-modal-title="Editar variante comercial" data-modal-size="xl">{{ $base ? 'Editar' : 'Configurar' }}</a>
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('products.edit', [$product, 'manage' => 1, 'duplicate' => $variant->id]) }}">Duplicar</a>
                            @if($base)
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('prices.index', ['product_id' => $product->id, 'variant_id' => $variant->id]) }}">Gestionar precios</a>
                                <form method="POST" action="{{ route('products.variants.status', [$product, $variant]) }}">@csrf @method('PATCH')<button class="btn btn-sm {{ $base->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}" name="active" value="{{ (int) !$base->is_active }}">{{ $base->is_active ? 'Desactivar' : 'Activar' }}</button></form>
                            @endif
                        @endcan
                        @if($base)<details class="w-100 mt-2"><summary class="text-primary">Ver presentaciones ({{ $variant->packs->count() }})</summary>@include('products.partials.pack-table')</details>@endif
                    </div>
                    @if($loop->last)</div>@endif
                @empty
                    <p class="text-secondary mb-0">Este producto aún no tiene variantes.</p>
                @endforelse
            </div>
        </article>
    @endif
    </div>
@endsection
