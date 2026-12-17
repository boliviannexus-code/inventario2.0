<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label" for="modal-product-name">Nombre general</label>
        <input class="form-control @error('name') is-invalid @enderror" id="modal-product-name" name="name"  value="{{ old('name', $product->name ?? '') }}" autocomplete="new-password" data-lpignore="true" data-1p-ignore="true" required>
        <div class="invalid-feedback" data-error-for="name">@error('name'){{ $message }}@enderror</div>
    </div>

    <div class="col-md-6">
        <label class="form-label" for="modal-product-category">Categoría</label>
        <select class="form-select @error('category_id') is-invalid @enderror" id="modal-product-category" name="category_id"  data-tom-select required>
            <option value="">Seleccionar</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected((int) old('category_id', $product->category_id ?? 0) === $category->id)>
                    {{ $category->display_name }}
                </option>
            @endforeach
        </select>
        <div class="invalid-feedback" data-error-for="category_id">@error('category_id'){{ $message }}@enderror</div>
    </div>

<div class="col-md-4">
    <label class="form-label" for="product_type_id">Tipo de producto</label>
    <select class="form-select @error('product_type_id') is-invalid @enderror" id="product_type_id" name="product_type_id" data-tom-select>
        <option value="">Seleccionar</option>
        @foreach ($types as $type)
            <option value="{{ $type->id }}" @selected((int) old('product_type_id', isset($product) ? $product->product_type_id : $types->firstWhere('code', 'STANDARD')?->id) === $type->id)>{{ $type->name }}{{ $type->active ? '' : ' (inactivo)' }}</option>
        @endforeach
    </select>
    <div class="invalid-feedback" data-error-for="product_type_id">@error('product_type_id'){{ $message }}@enderror</div>
</div>
<div class="col-md-4">
    <label class="form-label" for="brand_id">Marca comercial</label>
    <select class="form-select @error('brand_id') is-invalid @enderror" id="brand_id" name="brand_id" data-tom-select data-placeholder="Sin marca">
        <option value="">Sin marca</option>
        @foreach ($brands as $brand)
            <option value="{{ $brand->id }}" @selected((int) old('brand_id', $product->brand_id ?? 0) === $brand->id)>{{ $brand->name }}{{ $brand->active ? '' : ' (inactiva)' }}</option>
        @endforeach
    </select>
    <div class="invalid-feedback" data-error-for="brand_id">@error('brand_id'){{ $message }}@enderror</div>
</div>
<div class="col-md-4">
    <label class="form-label" for="manufacturer_id">Laboratorio</label>
    <select class="form-select @error('manufacturer_id') is-invalid @enderror" id="manufacturer_id" name="manufacturer_id" data-tom-select data-placeholder="Sin laboratorio">
        <option value="">Sin laboratorio</option>
        @foreach ($manufacturers as $manufacturer)
            <option value="{{ $manufacturer->id }}" @selected((int) old('manufacturer_id', $product->manufacturer_id ?? 0) === $manufacturer->id)>{{ $manufacturer->name }} ({{ $manufacturer->country->name }}){{ $manufacturer->active ? '' : ' (inactivo)' }}</option>
        @endforeach
    </select>
    <div class="invalid-feedback" data-error-for="manufacturer_id">@error('manufacturer_id'){{ $message }}@enderror</div>
</div>
    <div class="col-12">
        <label class="form-label" for="modal-product-image">Imagen principal</label>
        <input class="form-control @error('image') is-invalid @enderror" id="modal-product-image" name="image"  type="file" accept="image/jpeg,image/png,image/webp">
        <div class="form-hint">JPG, PNG o WebP. Maximo 2 MB. Se optimiza automaticamente.</div>
        <div class="invalid-feedback" data-error-for="image">@error('image'){{ $message }}@enderror</div>
        @if (($product ?? null)?->image_url)
            <div class="d-flex align-items-center gap-3 mt-2">
                <img class="product-image-preview" src="{{ $product->image_url }}" alt="{{ $product->name }}">
                <label class="form-check m-0">
                    <input class="form-check-input" name="remove_image" type="checkbox" value="1" @checked(old('remove_image'))>
                    <span class="form-check-label">Quitar imagen actual</span>
                </label>
            </div>
            <div class="invalid-feedback d-block" data-error-for="remove_image">@error('remove_image'){{ $message }}@enderror</div>
        @endif
    </div>

    <div class="col-md-12">
        <label class="form-label" for="modal-product-description">Descripción</label>
        <textarea class="form-control @error('description') is-invalid @enderror" id="modal-product-description" name="description"  rows="3" autocomplete="off" data-lpignore="true" data-1p-ignore="true">{{ old('description', $product->description ?? '') }}</textarea>
        <div class="invalid-feedback" data-error-for="description">@error('description'){{ $message }}@enderror</div>
    </div>

    <div class="col-12">
        <input type="hidden" name="active" value="0">
        <div class="form-check form-switch">
            <input class="form-check-input" id="modal-product-is-active" name="active" type="checkbox" value="1" @checked(old('active', $product->active ?? true))>
            <label class="form-check-label" for="modal-product-is-active">Activo</label>
            <div class="invalid-feedback d-block" data-error-for="active">@error('active'){{ $message }}@enderror</div>
        </div>
    </div>
</div>
