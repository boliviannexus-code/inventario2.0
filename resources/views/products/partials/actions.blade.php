@php
    $isMedicine = ($product->type_code ?? $product->productType?->code) === 'MEDICINE';
@endphp
@if($isMedicine && auth()->user()->can('update', $product))
    <a class="btn btn-outline-primary btn-sm" href="{{ route('products.edit', [$product, 'step' => 1]) }}">Abrir medicamento</a>
@else
    <a class="btn btn-outline-secondary btn-sm" href="{{ route('products.show', $product) }}" data-modal-url="{{ route('products.show', $product) }}" data-modal-title="Detalle de producto">Ver</a>
@endif
<a class="btn btn-outline-primary btn-sm" href="{{ route('products.variants', $product) }}">{{ $isMedicine ? 'Formas y presentaciones' : 'Gestionar variantes' }}</a>
@can('products.update')
    @unless($isMedicine)<a class="btn btn-outline-primary btn-sm" href="{{ route('products.edit', $product) }}">Editar</a>@endunless
@endcan
@can('products.delete')
    <form class="d-inline" method="POST" action="{{ route('products.destroy', $product) }}" data-confirm-delete="Eliminar producto?">
        @csrf
        @method('DELETE')
        <button class="btn btn-outline-danger btn-sm" type="submit">Eliminar</button>
    </form>
@endcan
