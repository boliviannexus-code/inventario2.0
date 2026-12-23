@php
    $lockedLiname = filled($variant?->liname_code);
    $currentCategory = $categories[$product?->category_id ?? 0] ?? null;
    $selectedParent = old('category_id',$currentCategory['parent'] ?? $product?->category_id);
    $selectedChildren = (array) old('subcategory_ids', $product?->subcategoryIds() ?? []);
    $packs = $variant?->packs->keyBy('kind') ?? collect();
    $base = $packs->get('base');
    $unitId = $units->firstWhere('abbreviation','und')?->id;
    $value = fn($key, $fallback=null) => old("variant.$key", session()->hasOldInput('variant') && in_array($key,['fractional','expiration','batch']) ? false : ($variant?->$key ?? $fallback));
@endphp
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
@if($duplicate)
    <div class="alert alert-info">Revisa la copia antes de guardarla. Se generará un nuevo SKU. No se copian existencias, códigos de barras ni listas de precios especiales.</div>
@endif
<div id="product-editor" data-url="{{ route('products.lookup') }}" data-variant="{{ $new ? null : $variant?->id }}" data-product="{{ $product?->id }}" data-liname-locked="{{ (int) $lockedLiname }}"
     data-categories="{{ json_encode(array_values($categories)) }}"
     data-types="{{ $types->keyBy('id')->toJson() }}" data-units="{{ $units->pluck('abbreviation','id')->toJson() }}">
    <input type="hidden" name="variant[id]" value="{{ old('variant.id', $new ? null : $variant?->id) }}">
    <input type="hidden" name="variant[new]" value="{{ (int)old('variant.new',$new) }}">
    <div class="row g-2">
        <div class="col-md-3">
            <label class="form-label" for="product_type_id">Tipo de producto</label>
            <select class="form-select" name="product_type_id" id="product_type_id" data-tom-select required>
                @foreach ($types as $type)
                    <option value="{{ $type->id }}" @selected(old('product_type_id',$product?->product_type_id ?? $types->firstWhere('code','STANDARD')?->id)==$type->id)>{{ $type->name }}</option>
                @endforeach
            </select>
        </div>
        <label class="col-md-3"><span class="form-label">Código de barras</span>
            <input class="form-control" id="barcode" name="variant[barcode]" value="{{ $value('barcode',$duplicate ? null : $base?->codes->first()?->code) }}" placeholder="Escanear o escribir" autofocus>
            <span class="form-hint" id="barcode-status" role="status"></span>
        </label>
        <label class="col-md-6"><span class="form-label">Nombre comercial del producto</span>
            <input class="form-control" name="name" value="{{ old('name',$product?->name) }}" required maxlength="255">
        </label>
        @foreach (['category_id'=>['Categoría',$selectedParent],'subcategory_id'=>['Subcategorías',json_encode($selectedChildren)]] as $field=>[$label,$selected])
            <div class="col-md-3">
                <label for="{{ $field }}" class="form-label">{{ $label }}</label>
                <div class="d-flex gap-1">
                    @if($field === 'category_id')
                        <select id="category_id" name="category_id" class="form-select flex-fill w-100" data-selected="{{ $selected }}" data-tom-select required></select>
                    @else
                        <input type="hidden" name="subcategory_ids" value="">
                        <select id="subcategory_id" name="subcategory_ids[]" multiple class="form-select flex-fill w-100" data-selected="{{ $selected }}" data-placeholder="Elegir una o varias" data-tom-select></select>
                    @endif
                    @can('categories.create')
                        <button type="button" class="btn btn-outline-primary" data-quick="{{ $field }}" data-target-url="{{ route('categories.store') }}" aria-label="{{ $field === 'category_id' ? 'Crear categoría' : 'Crear subcategoría' }}">+</button>
                    @endcan
                </div>
            </div>
        @endforeach
        @foreach (['brand'=>['Marca comercial','brands',$brands],'manufacturer'=>['Fabricante o laboratorio','manufacturers',$manufacturers]] as $key=>[$label,$route,$entries])
            @php($field=$key.'_id')
            <div class="col-md-3">
                <label for="{{ $field }}" class="form-label">{{ $label }}</label>
                <div class="d-flex gap-1">
                    <select id="{{ $field }}" name="{{ $field }}" class="form-select flex-fill w-100" data-tom-select>
                        <option value="">Seleccionar</option>
                        @foreach ($entries as $entry)
                            <option value="{{ $entry->id }}" @selected(old($field,$product?->$field)==$entry->id)>{{ $entry->name }}{{ $key==='manufacturer' ? ' ('.$entry->country?->name.')' : '' }}</option>
                        @endforeach
                    </select>
                    @can($route.'.create')
                        <button type="button" class="btn btn-outline-primary" data-quick="{{ $field }}" data-target-url="{{ route($route.'.store') }}" aria-label="{{ $field === 'category_id' ? 'Crear categoría' : 'Crear subcategoría' }}">+</button>
                    @endcan
                </div>
            </div>
        @endforeach
        <label class="col-md-4"><span class="form-label">{{ !$product ? 'Variante principal' : ($new ? 'Nueva variante' : 'Nombre de variante') }}</span>
            <input class="form-control" name="variant[name]" maxlength="100" value="{{ $value('name') }}" placeholder="{{ $product ? 'Ej. sabor limón' : 'Principal' }}">
        </label>
    </div>
    @include('products.partials.liname')
    <fieldset data-medicine hidden class="mt-3">
        <legend class="h4">Composición del medicamento</legend>
        <div id="components">
            @foreach($lockedLiname ? ($variant->components->toArray() ?: [[]]) : old('variant.components',$variant?->components->toArray() ?: [[]]) as $i=>$component)
                <div class="row g-2 mb-2" data-component>
                    <label class="col-md-4"><span class="form-label">Principio activo</span>
                        <select class="form-select" name="variant[components][{{ $i }}][ingredient]" data-ingredient data-tom-select data-placeholder="Buscar o escribir principio activo">
                            <option value="">Seleccionar</option>
                            @if(filled($component['ingredient'] ?? null))<option value="{{ $component['ingredient'] }}" selected>{{ $component['ingredient'] }}</option>@endif
                        </select>
                    </label>
                    <input type="hidden" data-atq name="variant[components][{{ $i }}][atq]" value="{{ $component['atq'] ?? '' }}">
                    <div class="col-md-3"><label class="form-label">Concentración</label>
                        <select class="form-select" data-strength data-tom-select name="variant[components][{{ $i }}][concentration_id]">
                            <option value="">Seleccionar</option>
                            @foreach($concentrations as $entry)<option value="{{ $entry->id }}" @selected(($component['concentration_id'] ?? null)==$entry->id)>{{ $entry->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-4" @if($lockedLiname) hidden @endif><label class="form-label">Opciones LINAME</label><select class="form-select" data-suggestions><option>Seleccionar combinación</option></select></div>
                    <div class="col-md-1 align-self-end" @if($lockedLiname) hidden @endif><button class="btn btn-outline-secondary" type="button" data-remove aria-label="Quitar componente">×</button></div>
                </div>
            @endforeach
        </div>
        <div class="row g-2 align-items-end">
            <div class="col-md-4" @if($lockedLiname) hidden @endif><button class="btn btn-link" type="button" id="add-component">+ Agregar principio activo</button></div>
            <div class="col-md-4">
                <label class="form-label">Forma farmacéutica</label>
                <select class="form-select" name="variant[pharmaceutical_form_id]" data-tom-select>
                    <option value="">Seleccionar</option>
                    @foreach($forms as $entry)<option value="{{ $entry->id }}" @selected(($lockedLiname ? $variant->pharmaceutical_form_id : $value('pharmaceutical_form_id'))==$entry->id)>{{ $entry->name }}</option>@endforeach
                </select>
            </div>
            <label class="col-md-4"><span class="form-label">Condición de dispensación</span>
                <select name="variant[dispensing]" class="form-select">
                    <option value="">Seleccionar</option>
                    @foreach(\App\Models\ProductVariant::DISPENSING_OPTIONS as $condition)
                        <option value="{{ $condition }}" @selected($value('dispensing') === $condition)>{{ $condition }}</option>
                    @endforeach
                </select>
            </label>
        </div>
    </fieldset>
    <h3 class="h4 mt-3">Presentaciones y venta</h3>
    @include('products.partials.pack-templates')
    <div class="row g-2 align-items-end">
        @foreach(['purchase_id'=>'Unidad de compra','base_id'=>'Unidad base de inventario'] as $key=>$label)
            @php($selected=$key==='base_id' ? $base : $packs->firstWhere('is_default_purchase',true))
            <div class="col-md-3" data-inventory>
                <label class="form-label">{{ $label }}</label>
                <select name="variant[{{ $key }}]" class="form-select" data-tom-select>
                    <option value="">Seleccionar</option>
                    @foreach ($units as $unit)
                        <option value="{{ $unit->id }}" @selected($value($key,$selected?->measurement_unit_id ?? $unitId)==$unit->id)>{{ $unit->name }} ({{ $unit->abbreviation }})</option>
                    @endforeach
                </select>
            </div>
        @endforeach
        <label class="col-md-3"><span class="form-label" id="price-label">Precio de venta</span>
            <input type="number" min="0" step=".01" class="form-control" name="variant[price]" value="{{ $value('price',$base?->sale_price) }}">
        </label>
        <label class="col-md-3 pb-2" id="fraction-toggle"><input type="checkbox" class="form-check-input" name="variant[fractional]" value="1" @checked($value('fractional'))> Permitir venta fraccionada</label>
        @foreach(['box'=>'Unidades por caja','blister'=>'Unidades por blíster (opcional)','purchase_factor'=>'Unidades base por compra'] as $key=>$label)
            <label class="col-md-3" data-for="{{ $key }}"><span class="form-label">{{ $label }}</span>
                <input type="number" min="2" class="form-control" name="variant[{{ $key }}]" value="{{ $value($key,$packs->get($key==='purchase_factor'?'purchase':$key)?->units_per_package) }}">
            </label>
        @endforeach
        @foreach(['box'=>'caja','blister'=>'blíster'] as $key=>$label)
            <label class="col-md-3" data-for="{{ $key }}_price"><span class="form-label">Precio por {{ $label }}</span>
                <input type="number" min="0" step=".01" class="form-control" name="variant[{{ $key }}_price]" value="{{ $value($key.'_price',$packs->get($key)?->sale_price) }}">
            </label>
        @endforeach
    </div>
    <fieldset data-inventory class="mt-3">
        <legend class="h4">Inventario</legend>
        @foreach (['batch'=>'Controlar lotes','expiration'=>'Controlar vencimientos'] as $key=>$label)
            <label class="me-3 mb-2"><input class="form-check-input" name="variant[{{ $key }}]" type="checkbox" value="1" @checked($value($key))> {{ $label }}</label>
        @endforeach
        @foreach ($branches as $i=>$branch)
            @php($setting=$variant?->settings->firstWhere('branch_id',$branch->id))
            <div class="row g-2 align-items-end mb-2">
                <input type="hidden" name="variant[branches][{{ $i }}][branch_id]" value="{{ $branch->id }}">
                <div class="col-md-5"><label class="form-label">Ubicación predeterminada · {{ $branch->name }}</label>
                    <select class="form-select" name="variant[branches][{{ $i }}][warehouse_location_id]" data-location-select data-tom-select>
                        <option value="">Sin asignar</option>
                        @foreach($branch->warehouses as $warehouse)
                            @foreach($warehouse->locations as $location)
                                <option value="{{ $location->id }}" data-levels="{{ $location->levels }}" @selected(old("variant.branches.$i.warehouse_location_id",$setting?->warehouse_location_id)==$location->id)>{{ $warehouse->name }} · {{ $location->name }}</option>
                            @endforeach
                        @endforeach
                    </select>
                </div>
                <label class="col-md-2"><span class="form-label">Nivel</span>
                    <input class="form-control" type="number" min="1" name="variant[branches][{{ $i }}][location_level]" value="{{ old("variant.branches.$i.location_level",$setting?->location_level) }}" data-location-level>
                </label>
                <label class="col-md-3"><span class="form-label">Stock mínimo</span>
                    <input class="form-control" type="number" min="0" name="variant[branches][{{ $i }}][minimum]" value="{{ old("variant.branches.$i.minimum",$setting?->minimum) }}">
                </label>
            </div>
        @endforeach
    </fieldset>
    @unless($product)
        @include('products.partials.extras')
    @endunless
    <p id="draft-warning" class="text-warning mt-3 mb-0" role="status" hidden></p>

</div>
<dialog id="quick-create" class="p-4 border shadow rounded" style="max-width:95vw;width:26rem;margin:auto;position:fixed">
    <h3>Nuevo registro</h3>
    <input class="form-control mb-2" placeholder="Nombre" maxlength="255">
    <select class="form-select mb-2" id="quick-country"><option value="">País del laboratorio</option>@foreach($countries as $country)<option value="{{ $country->id }}">{{ $country->name }}</option>@endforeach</select>
    <div class="form-hint" id="quick-parent"></div>
    <p class="text-danger" role="alert"></p>
    <div class="d-flex gap-2"><button type="button" class="btn" data-close>Cancelar</button><button type="button" class="btn btn-primary" data-save>Crear</button></div>
</dialog>

<script>
document.querySelectorAll('[data-location-select]').forEach(select => {
    const level = select.closest('.row').querySelector('[data-location-level]');
    function updateLevel() {
        const option = select.selectedOptions[0];
        const count = option?.dataset.levels;
        level.required = !!count;
        level.disabled = !count;
        if (count) level.max = count;
        else { level.value = ''; level.removeAttribute('max'); }
    }
    select.addEventListener('change', updateLevel);
    updateLevel();
});
</script>
