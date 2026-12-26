<section class="border-top mt-4 pt-3" data-extras data-product-step="2">
    <h3 class="h4">Variantes adicionales</h3>
    <p class="text-muted">Comparten unidades, composición, presentaciones y configuración de inventario con la principal. Deja el precio vacío para mantener sus precios. Si indicas otro, se recalcularán los precios por empaque. El ingreso inicial corresponde a la variante principal.</p>
    <div data-rows>
        @foreach((array) old('extras', []) as $index => $extra)
            @include('products.partials.extra-row')
        @endforeach
    </div>
    <template>@include('products.partials.extra-row', ['index' => '__index__', 'extra' => []])</template>
    <button type="button" class="btn btn-outline-primary" data-add-extra>+ Agregar variante</button>
</section>
