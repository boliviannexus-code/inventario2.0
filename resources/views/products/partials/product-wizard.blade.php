<section class="medicine-wizard" data-product-wizard hidden aria-label="Registro de producto"
         data-preview="{{ $product ? route('products.preview.update', $product) : route('products.preview.store') }}">
    <div class="medicine-wizard__top">
        <div>
            <span class="medicine-wizard__eyebrow"><i class="ti ti-package" aria-hidden="true"></i> <span data-product-kind></span></span>
            <h2 class="medicine-wizard__title" data-product-title></h2>
        </div>
        <span class="medicine-wizard__counter" aria-live="polite"></span>
    </div>
    <div class="medicine-wizard__progress" role="progressbar" aria-label="Paso actual" aria-valuemin="1"><span></span></div>
    <nav class="medicine-wizard__steps" aria-label="Etapas del producto">
        @foreach([
            1 => ['Datos generales', 'Nombre y categoría', 'ti-tag'],
            2 => ['Variantes y precios', 'Código y precio de venta', 'ti-barcode'],
            3 => ['Inventario', 'Presentaciones y control', 'ti-packages'],
            4 => ['Resumen', 'Revisar y guardar', 'ti-clipboard-check'],
        ] as $number => [$label, $hint, $icon])
            <button type="button" class="medicine-wizard__step" data-product-target="{{ $number }}">
                <span class="medicine-wizard__step-icon"><i class="ti {{ $icon }}" aria-hidden="true"></i></span>
                <span class="medicine-wizard__step-text"><span class="medicine-wizard__step-number"></span><strong>{{ $label }}</strong><small>{{ $hint }}</small></span>
            </button>
        @endforeach
    </nav>
</section>
