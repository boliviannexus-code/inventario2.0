@extends('layouts.admin')

@section('title', 'Gestionar variantes | Inventario POS')
@section('page-title', 'Gestionar variantes')
@section('page-subtitle', $product->name)

@section('content')
    <div class="d-flex justify-content-between mb-3">
        <a href="{{ route('products.index') }}" class="btn btn-outline-secondary">Volver a productos</a>
        @can('update', $product)
            <a href="{{ route('products.edit', [$product, 'manage' => 1, 'new_variant' => 1]) }}" class="btn btn-primary">Agregar variante</a>
        @endcan
    </div>
    @if(!$product->active)
        <div class="alert alert-warning">El producto está inactivo. Sus variantes no se pueden vender.</div>
    @endif
    @forelse($variants as $variant)
        @php($base = $variant->packs->firstWhere('kind', 'base'))
        <article class="card mb-3">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between gap-3">
                    <div>
                        <h3 class="mb-1">{{ $variant->name }}
                            @if($variant->is_default)<span class="badge text-bg-secondary">Principal</span>@endif
                        </h3>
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
                    <div class="table-responsive mt-3">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Presentación</th><th>Códigos de barras</th><th class="text-end">Precio de venta</th></tr></thead>
                            <tbody>
                            @foreach($variant->packs as $pack)
                                <tr>
                                    <td>{{ $pack->unit?->name ?? $pack->name }} @if($pack->unit) × {{ $pack->units_per_package }} @endif</td>
                                    <td>{{ $pack->codes->implode('code', ', ') ?: '—' }}</td>
                                    <td class="text-end">
                                        {{ $pack->kind === 'purchase' ? 'Solo compra' : ($pack->sale_price !== null ? number_format($pack->sale_price, 2) : 'Sin precio') }}
                                        @foreach($pack->prices as $price)
                                            <div class="text-muted">{{ $price->name }} · {{ number_format($price->price, 2) }}</div>
                                        @endforeach
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
            @can('update', $product)
                <footer class="card-footer d-flex flex-wrap gap-2">
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('products.edit', [$product, 'manage' => 1, 'variant' => $variant->id]) }}">{{ $base ? 'Editar' : 'Configurar' }}</a>
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('products.edit', [$product, 'manage' => 1, 'duplicate' => $variant->id]) }}">Duplicar</a>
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
        <div class="card card-body">Este producto aún no tiene variantes.</div>
    @endforelse
@endsection
