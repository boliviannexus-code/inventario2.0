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
    <div class="alert alert-success" role="status" data-price-success hidden></div>
    @forelse($rows->groupBy(fn ($r) => $r['product']->id) as $group)
        @php $product = $group->first()['product']; @endphp
        <article class="card mb-3">
            <div class="card-header py-3 gap-2 flex-wrap">
                <h2 class="card-title mb-0">{{ $product->display_name }}</h2>
                @can('view', $product)
                    <a class="ms-auto small" href="{{ route('products.variants', $product) }}">Ver variantes</a>
                @endcan
            </div>
            @foreach($group as $row)
                @php
                    ['variant'=>$variant, 'pack'=>$pack, 'factor'=>$factor, 'cost'=>$cost, 'price'=>$price, 'name'=>$name, 'reason'=>$reason, 'recent'=>$recent] = $row;
                    $last = $recent->first();
                    $amount = $cost ? (float) $cost->total_amount : null;
                    $units = $cost ? (int) $cost->total_units : null;
                    $basis = $units ? $factor * $amount / $units : null;
                    $margin = $basis !== null && $price > 0 ? 100 * (1 - $basis / $price) : null;
                @endphp
                <div class="price-row px-3 py-3 border-top">
                    <div>
                        @if($variant?->commercial_name !== null)
                            <strong>{{ $variant->commercial_name }}</strong>
                            <div class="small text-secondary">{{ $variant->manufacturer?->name ?? 'Laboratorio sin asignar' }} · {{ $variant->name }}</div>
                        @else
                            <strong>{{ $variant?->name ?? 'Producto sin variantes' }}</strong>
                        @endif
                        <div class="small text-secondary">{{ $variant?->sku }}</div>
                        @if($pack || !$variant)<div>{{ $name }}</div>@endif
                    </div>
                    <div>
                        <small class="text-secondary">Costo promedio ponderado</small>
                        <div>{{ $basis !== null ? 'Bs '.number_format($basis, 4, ',', '.') : '—' }}</div>
                        @if($cost)<small class="text-secondary">{{ $cost->receipts == 1 ? '1 ingreso' : $cost->receipts.' ingresos' }}</small>@endif
                    </div>
                    <div><small class="text-secondary">Venta actual</small>
                        <div class="fw-bold">{{ $price > 0 ? 'Bs '.number_format($price, 2, ',', '.') : 'Sin precio' }}</div>
                    </div>
                    <div><small class="text-secondary">Margen actual</small>
                        <div @class(['text-danger'=>$margin < 0])>{{ $margin !== null ? number_format($margin, 2, ',', '.').' %' : '—' }}</div>
                        @if($last)<small class="text-secondary">Margen objetivo {{ number_format($last->percentage, 2, ',', '.') }} %</small>@endif
                    </div>
                    <div class="text-md-end">
                        @if($reason)
                            <span class="text-secondary">{{ $reason }}</span>
                            @if(str_starts_with($reason, 'Configurar'))
                                <a class="d-block" href="{{ route('products.edit', ['product'=>$product, 'variant'=>$variant?->id]) }}">Editar producto</a>
                            @endif
                        @else
                            <button type="button" class="btn btn-outline-primary" data-price-open
                                data-url="{{ route('prices.calculate', $product) }}" data-pack="{{ $pack?->id }}"
                                data-label="{{ implode(' · ', array_filter([$product->name, $variant?->commercial_name, $variant?->manufacturer?->name, $variant?->name, $name])) }}"
                                data-percentage="{{ $last?->percentage ?? '20' }}">
                                Calcular precio
                            </button>
                        @endif
                    </div>
                    @if($recent->isNotEmpty())
                        <details class="price-history small">
                            <summary>Últimos cambios de precio</summary>
                            @foreach($recent as $change)
                                <div class="mt-1">{{ $change->created_at }} · {{ $change->author ?? 'Usuario eliminado' }} ·
                                    {{ $change->previous_price !== null ? 'Bs '.$change->previous_price : 'Sin precio' }} → Bs {{ $change->sale_price }}
                                    · Margen {{ $change->percentage }} %
                                    · {{ \App\Services\PriceCalculator::ROUNDING[$change->rounding_mode] }}
                                </div>
                            @endforeach
                        </details>
                    @endif
                </div>
            @endforeach
        </article>
    @empty
        <div class="card card-body">No se encontraron productos.</div>
    @endforelse
    {{ $products->links() }}
    @include('prices.dialog')
</div>
@endsection
