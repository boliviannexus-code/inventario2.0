@extends('layouts.admin')

@php($medicine = $product->productType?->code === 'MEDICINE')
@section('title', ($medicine ? 'Medicamento' : 'Gestionar variantes').' | Inventario POS')
@section('page-title', $medicine ? 'Medicamento' : 'Gestionar variantes')
@section('page-subtitle', $product->name)

@section('content')
    <div class="d-flex justify-content-between mb-3">
        <a href="{{ route('products.index') }}" class="btn btn-outline-secondary">Volver a productos</a>
        @can('update', $product)
            <a href="{{ route('products.edit', array_filter([$product, 'manage' => 1, 'new_variant' => 1, 'step' => $medicine ? 2 : null])) }}" class="btn btn-primary">{{ $medicine ? 'Agregar forma y concentración' : 'Agregar variante' }}</a>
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
    @forelse($variants as $variant)
        @php($base = $variant->packs->firstWhere('kind', 'base'))
        <article class="card mb-3">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between gap-3">
                    <div>
                        <h3 class="mb-1">{{ $variant->name }}
                            @if($variant->is_default)<span class="badge text-bg-secondary">Principal</span>@endif
                        </h3>
                        @if($medicine)
                            <div>{{ $variant->form?->name ?? 'Forma sin configurar' }} · {{ $variant->components->map(fn ($component) => trim($component->ingredient.' '.$component->concentration?->name))->filter()->implode(' + ') ?: 'Composición sin configurar' }}</div>
                            @if($variant->liname_code ?? $variant->formulation?->liname_code)<div class="text-secondary">LINAME {{ $variant->liname_code ?? $variant->formulation?->liname_code }}</div>@endif
                            <div class="text-secondary">Dispensación: {{ $variant->dispensing ?? 'Sin configurar' }}</div>
                        @endif
                        <div class="text-muted">SKU {{ $variant->sku }}</div>
                    </div>
                    @if($stock !== null && $product->productType?->tracks_inventory)
                        <div>Existencias totales
                            <strong class="d-block">{{ $stock->get($variant->id, 0) }} {{ $base?->unit?->abbreviation }}</strong>
                        </div>
                    @endif
                    <div>
                        @if(!$base)
                            <span class="badge text-bg-warning">Sin configurar</span>
                        @elseif(!$base->is_active)
                            <span class="badge text-bg-secondary">Inactiva</span>
                        @elseif($sellable->contains($variant->id))
                            <span class="badge text-bg-success">Disponible para venta</span>
                        @else
                            <span class="badge text-bg-warning">Activa · Venta bloqueada</span>
                        @endif
                    </div>
                </div>
                @if($base)
                    @if($medicine)<details class="mt-3"><summary class="text-primary">Ver presentaciones ({{ $variant->packs->count() }})</summary>@endif
                    @include('products.partials.pack-table')
                    @if($medicine)</details>@endif
                @endif
            </div>
            @can('update', $product)
                <footer class="card-footer d-flex flex-wrap gap-2">
                    @if($medicine)
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('products.edit', [$product, 'manage' => 1, 'variant' => $variant->id, 'step' => 3]) }}">Variantes comerciales</a>
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('products.edit', [$product, 'manage' => 1, 'variant' => $variant->id, 'step' => 2]) }}">Editar forma y concentración</a>
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('products.edit', [$product, 'manage' => 1, 'variant' => $variant->id, 'step' => 3]) }}#product-pack-details">{{ $base ? 'Editar presentaciones' : 'Configurar presentaciones' }}</a>
                    @else
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('products.edit', [$product, 'manage' => 1, 'variant' => $variant->id]) }}">{{ $base ? 'Editar' : 'Configurar' }}</a>
                    @endif
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('products.edit', array_filter([$product, 'manage' => 1, 'duplicate' => $variant->id, 'step' => $medicine ? 2 : null])) }}">Duplicar</a>
                    @if($base)
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('prices.index', ['product_id' => $product->id, 'variant_id' => $variant->id]) }}">Gestionar precios</a>
                        <form class="ms-auto" method="POST" action="{{ route('products.variants.status', [$product, $variant]) }}">
                            @csrf
                            @method('PATCH')
                            <button class="btn btn-sm {{ $base->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}" name="active" value="{{ (int) !$base->is_active }}">{{ $base->is_active ? 'Desactivar' : 'Activar' }}</button>
                        </form>
                    @endif
                </footer>
            @endcan
        </article>
    @empty
        <div class="card card-body">{{ $medicine ? 'Este medicamento aún no tiene formas y concentraciones.' : 'Este producto aún no tiene variantes.' }}</div>
    @endforelse
    @endif
@endsection
