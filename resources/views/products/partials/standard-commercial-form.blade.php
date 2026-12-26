@php
    $packs = $variant?->packs->keyBy('kind') ?? collect();
    $base = $packs->get('base');
    $purchase = $packs->firstWhere('is_default_purchase', true);
    $unit = $units->firstWhere('abbreviation', 'und');
    $inventory = $product->productType?->tracks_inventory && $product->productType?->code !== 'SERVICE';
@endphp
<form method="POST" action="{{ route('products.update', $product) }}" data-ajax-form data-standard-commercial-form data-refresh-url="{{ request()->boolean('return_editor') ? route('products.edit', $product) : route('products.variants', $product) }}" autocomplete="off">
    @csrf @method('PUT')
    <input type="hidden" name="manage" value="1">
    <input type="hidden" name="standard_commercial" value="1">
    <input type="hidden" name="name" value="{{ $product->name }}">
    <input type="hidden" name="product_type_id" value="{{ $product->product_type_id }}">
    <input type="hidden" name="category_id" value="{{ $product->category_id }}">
    @foreach($product->subcategoryIds() as $id)<input type="hidden" name="subcategory_ids[]" value="{{ $id }}">@endforeach
    <input type="hidden" name="variant[id]" value="{{ $new ? '' : $variant?->id }}">
    <input type="hidden" name="variant[new]" value="{{ (int) $new }}">
    <p class="text-secondary">{{ $product->name }}</p>
    <div class="row g-3">
        <label class="col-md-6"><span class="form-label">Nombre comercial</span><input class="form-control" name="variant[name]" maxlength="100" required value="{{ $variant?->name }}"></label>
        <label class="col-md-6"><span class="form-label">Código de barras</span><input class="form-control" name="variant[barcode]" maxlength="128" value="{{ $new ? '' : $base?->codes->first()?->code }}"></label>
        @if($inventory)
            <label class="col-md-4"><span class="form-label">Unidad de compra</span><select class="form-select" name="variant[purchase_id]" required data-standard-purchase>
                <option value="">Seleccionar</option>
                @foreach($units->whereIn('abbreviation', ['cj', 'und']) as $entry)<option value="{{ $entry->id }}" data-abbreviation="{{ $entry->abbreviation }}" @selected(($purchase?->measurement_unit_id ?? $unit?->id) == $entry->id)>{{ $entry->name }}</option>@endforeach
            </select></label>
            <label class="col-md-4"><span class="form-label">Unidad base de inventario</span><select class="form-select" name="variant[base_id]" required data-standard-base>
                <option value="">Seleccionar</option>
                @foreach($units as $entry)<option value="{{ $entry->id }}" @selected(($base?->measurement_unit_id ?? $unit?->id) == $entry->id)>{{ $entry->name }} ({{ $entry->abbreviation }})</option>@endforeach
            </select></label>
            <label class="col-md-4" data-standard-factor><span class="form-label">Unidades base por compra</span><input class="form-control" type="number" min="2" max="1000000" name="variant[purchase_factor]" value="{{ $packs->get('purchase')?->units_per_package }}"></label>
        @endif
        <label class="col-md-4"><span class="form-label">Precio de venta</span><input class="form-control" type="number" min="0" step=".01" name="variant[price]" value="{{ $base?->sale_price }}"></label>
        @if($inventory)
            @if($product->productType->allows_fraction)
                <div class="col-12" data-standard-fraction-toggle><label><input type="checkbox" class="form-check-input" name="variant[fractional]" value="1" data-standard-fractional @checked($variant?->fractional)> Permitir venta fraccionada</label></div>
                <label class="col-md-4" data-standard-fraction-fields><span class="form-label">Unidades por caja</span><input type="number" class="form-control" min="2" max="1000000" name="variant[box]" value="{{ $packs->get('box')?->units_per_package }}"></label>
                <label class="col-md-4" data-standard-fraction-fields><span class="form-label">Precio por caja</span><input type="number" class="form-control" min="0" step=".01" name="variant[box_price]" value="{{ $packs->get('box')?->sale_price }}"></label>
                @if($packs->get('blister'))<input type="hidden" name="variant[blister]" value="{{ $packs->get('blister')->units_per_package }}"><input type="hidden" name="variant[blister_price]" value="{{ $packs->get('blister')->sale_price }}">@endif
            @endif
            <div class="col-12">
                <label class="me-3"><input class="form-check-input" type="checkbox" name="variant[batch]" value="1" @checked($variant?->batch || $product->productType->requires_batch) @disabled($product->productType->requires_batch)> Controlar lotes</label>
                <label><input class="form-check-input" type="checkbox" name="variant[expiration]" value="1" @checked($variant?->expiration || $product->productType->requires_expiration) @disabled($product->productType->requires_expiration)> Controlar vencimientos</label>
            </div>
            @foreach($branches as $i => $branch)
                @php($setting = $variant?->settings->firstWhere('branch_id', $branch->id))
                <div class="row g-3" data-location-row>
                <input type="hidden" name="variant[branches][{{ $i }}][branch_id]" value="{{ $branch->id }}">
                <label class="col-md-6"><span class="form-label">Ubicación · {{ $branch->name }}</span><select class="form-select" name="variant[branches][{{ $i }}][warehouse_location_id]" data-location-select><option value="">Sin asignar</option>@foreach($branch->warehouses as $warehouse) @foreach($warehouse->locations as $location)<option value="{{ $location->id }}" data-levels="{{ $location->levels }}" @selected($setting?->warehouse_location_id == $location->id)>{{ $warehouse->name }} · {{ $location->name }}</option>@endforeach @endforeach</select></label>
                <label class="col-md-3"><span class="form-label">Nivel</span><select class="form-select" name="variant[branches][{{ $i }}][location_level]" data-selected="{{ $setting?->location_level }}" data-location-level><option value="">Seleccionar ubicación</option></select></label>
                <label class="col-md-3"><span class="form-label">Stock mínimo</span><input class="form-control" type="number" min="0" name="variant[branches][{{ $i }}][minimum]" value="{{ $setting?->minimum }}"></label>
                </div>
            @endforeach
        @endif
    </div>
    <div class="d-flex justify-content-end gap-2 mt-4"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary">Guardar variante</button></div>
</form>
