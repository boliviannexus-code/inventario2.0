@php($manage = $product && request()->boolean('manage'))
@if($manage)
    <input type="hidden" name="manage" value="1">
    <p class="text-muted">El nombre comercial, el tipo, la categoría, la marca y el fabricante se comparten con todas las variantes.</p>
@endif
@include('products.partials.fields')
<div class="d-flex flex-wrap gap-2 mt-4">
    <a class="btn btn-outline-secondary" href="{{ $manage ? route('products.variants', $product) : route('products.index') }}">Cancelar</a>
    <button class="btn btn-primary" type="submit">{{ $manage ? 'Guardar variante' : 'Guardar producto' }}</button>
    @can('purchases.create')
        <button class="btn btn-outline-primary" type="submit" name="income" value="1" data-inventory>Guardar y registrar ingreso</button>
    @endcan
</div>
