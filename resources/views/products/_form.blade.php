@include('products.partials.fields')
<div class="d-flex flex-wrap gap-2 mt-4">
    <a class="btn btn-outline-secondary" href="{{ route('products.index') }}">Cancelar</a>
    <button class="btn btn-primary" type="submit">Guardar producto</button>
    @can('purchases.create')
        <button class="btn btn-outline-primary" type="submit" name="income" value="1" data-inventory>Guardar y registrar ingreso</button>
    @endcan
</div>
