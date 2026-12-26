@php
    $isMedicine = ($product->type_code ?? $product->productType?->code) === 'MEDICINE';
@endphp
@if($isMedicine && auth()->user()->can('update', $product))
    <a class="btn btn-outline-primary btn-sm" href="{{ route('products.edit', [$product, 'step' => 1]) }}">Ver</a>
@endif
@can('products.update')
    @unless($isMedicine)<a class="btn btn-outline-primary btn-sm" href="{{ route('products.edit', $product) }}">Ver</a>@endunless
@endcan
@can('products.delete')
    <form class="d-inline" method="POST" action="{{ route('products.destroy', $product) }}" data-confirm-delete="Eliminar producto?">
        @csrf
        @method('DELETE')
        <button class="btn btn-outline-danger btn-sm" type="submit">Eliminar</button>
    </form>
@endcan
