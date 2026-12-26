@extends('layouts.admin')
@section('title', 'Gestión de precios | Inventario POS')
@section('page-title', 'Gestión de precios')
@section('page-subtitle', 'Precios generales de venta por producto, variante y presentación')
@section('content')
<div id="price-manager">
    <form method="GET" action="{{ route('prices.index') }}" class="card card-body mb-3">
        <div class="d-flex flex-wrap gap-2">
            <input class="form-control flex-fill w-auto" type="search" aria-label="Buscar producto" placeholder="Nombre comercial, variante, laboratorio, SKU o código de barras" name="q" value="{{ $term }}" maxlength="255">
            <button class="btn btn-primary"><i class="ti ti-search me-1"></i> Buscar</button>
            @if($term !== '' || request()->filled('product_id'))
                <a class="btn" href="{{ route('prices.index') }}">Ver todos</a>
            @endif
        </div>
        <div class="form-hint">Primero se muestran los productos con ingresos confirmados. El costo incluye todos los almacenes de la empresa.</div>
    </form>
    @forelse($products as $product)
        <article class="card mb-3">
            <div class="card-body d-flex align-items-center gap-3 flex-wrap">
                <div class="me-auto">
                    <h2 class="card-title mb-1">{{ $product->display_name }}</h2>
                    <div class="text-secondary small">{{ $product->variants->count() }} {{ $product->variants->count() === 1 ? 'variante' : 'variantes' }}</div>
                    @if($product->variants->contains(fn ($variant) => $variant->commercial_name))
                        <div class="small text-secondary">{{ $product->variants->pluck('commercial_name')->filter()->unique()->implode(' · ') }}</div>
                    @endif
                </div>
                <a class="btn btn-outline-primary" href="{{ route('prices.show', $product) }}">Ver precios</a>
            </div>
        </article>
    @empty
        <div class="card card-body">No se encontraron productos.</div>
    @endforelse
    {{ $products->links() }}
</div>
@endsection
