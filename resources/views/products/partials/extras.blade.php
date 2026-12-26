<section class="border-top mt-4 pt-3 col-12" data-extras data-product-step="2">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <h3 class="h4 mb-0">Variantes comerciales</h3>
        <button type="button" class="btn btn-primary btn-sm" data-add-extra>+ Nueva variante comercial</button>
    </div>
    <p class="text-muted">Configura cada variante con sus propias unidades, precio e inventario. La primera será la principal y se guardarán al confirmar el producto.</p>
    <input type="hidden" name="primary_configured" value="{{ old('primary_configured', 0) }}">
    <div class="list-group mb-2 d-none" data-primary-row hidden><div class="list-group-item d-flex align-items-center gap-2"><div class="me-auto"><strong>Variante principal</strong></div><button type="button" class="btn btn-sm btn-outline-primary" data-primary-open>Editar</button></div></div>
    <dialog class="commercial-dialog border rounded shadow p-4" data-primary-dialog aria-label="Variante principal"><h3 class="h3">Variante principal</h3><div class="row g-3" data-primary-fields></div><div class="d-flex justify-content-end gap-2 mt-4"><button type="button" class="btn btn-outline-secondary" data-primary-cancel>Cancelar</button><button type="button" class="btn btn-primary" data-primary-save>Guardar variante</button></div></dialog>
    <div class="list-group" data-rows>
        @foreach((array) old('extras', []) as $index => $extra)
            @include('products.partials.extra-row')
        @endforeach
    </div>
    <p class="text-secondary mb-0" data-extras-empty>Todavía no hay variantes comerciales. Agrega la primera para continuar.</p>
    <template>@include('products.partials.extra-row', ['index' => '__index__', 'extra' => []])</template>
</section>
