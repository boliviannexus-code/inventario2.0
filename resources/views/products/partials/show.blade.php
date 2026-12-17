<div class="mb-4">
    @if ($product->image_url)
        <img class="product-image-show" src="{{ $product->image_url }}" alt="{{ $product->name }}">
    @else
        <span class="product-image-show product-image-placeholder" aria-label="Sin imagen">
            <i class="ti ti-photo" aria-hidden="true"></i>
        </span>
    @endif
</div>

<dl class="row mb-0">
    <dt class="col-sm-3">Nombre</dt>
    <dd class="col-sm-9">{{ $product->name }}</dd>

    <dt class="col-sm-3">Tipo de producto</dt>
    <dd class="col-sm-9">{{ $product->productType?->name ?? '—' }}</dd>
    <dt class="col-sm-3">Categoría</dt>
    <dd class="col-sm-9">{{ $product->category?->display_name }}</dd>
    <dt class="col-sm-3">Marca</dt>
    <dd class="col-sm-9">{{ $product->brand?->name ?? '—' }}</dd>
    <dt class="col-sm-3">Laboratorio</dt>
    <dd class="col-sm-9">{{ $product->manufacturer?->name ?? '—' }}</dd>
    <dt class="col-sm-3">Descripción</dt>
    <dd class="col-sm-9">{{ $product->description ?: 'Sin descripción' }}</dd>
    <dt class="col-sm-3">Estado</dt>
    <dd class="col-sm-9">
        <span class="badge text-bg-{{ $product->active ? 'success' : 'secondary' }}">
            {{ $product->active ? 'Activo' : 'Inactivo' }}
        </span>
    </dd>
</dl>
