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
    <dt class="col-sm-3">Nombre comercial del producto</dt>
    <dd class="col-sm-9">{{ $product->name }}</dd>

    <dt class="col-sm-3">Tipo de producto</dt>
    <dd class="col-sm-9">{{ $product->productType?->name ?? '—' }}</dd>
    <dt class="col-sm-3">Categoría</dt>
    <dd class="col-sm-9">@foreach(collect([$product->category])->merge($product->additionalCategories)->filter() as $category)
            <div>{{ $category->display_name }}</div>
        @endforeach</dd>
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
<h3>Variantes y presentaciones</h3>
@foreach($product->variants as $variant)
    <div class="border-top py-2">
        <strong>{{ $variant->name }}</strong> · {{ $variant->sku }}
        <span class="badge text-bg-secondary">{{ $product->active && $product->variants()->whereKey($variant->id)->sellable()->exists() ? 'Disponible para venta' : 'Venta bloqueada' }}</span>
        @can('products.update')
            <a href="{{ route('products.edit',[$product,'variant'=>$variant->id]) }}">Editar</a>
        @endcan
        @include('products.partials.liname')
        @foreach($variant->packs as $pack)
            <div>{{ $pack->name }} · {{ $pack->sale_price ?? 'Sin precio' }} · {{ $pack->codes->implode('code',', ') }}</div>
        @endforeach
    </div>
@endforeach
@can('products.update')
    <a class="btn btn-outline-primary mt-2" href="{{ route('products.edit',[$product,'new_variant'=>1]) }}">Agregar variante</a>
@endcan
