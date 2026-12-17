@include('products.partials.fields')
<div class="d-flex gap-2 mt-4">
    <button class="btn btn-primary" type="submit">Guardar</button>
    <a class="btn btn-outline-secondary" href="{{ route('products.index') }}">Cancelar</a>
</div>
