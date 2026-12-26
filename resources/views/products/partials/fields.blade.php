@php
    $catalogProduct = $product ?? $commercialSource;
    $defaultType = request()->boolean('medicine') ? 'MEDICINE' : 'STANDARD';
    $selectedType = old('product_type_id', $catalogProduct?->product_type_id ?? $types->firstWhere('code', $defaultType)?->id);
    $editingDraft = !$new && $variant && !$variant->ready && request()->integer('step') === 2;
    $sharedFormulation = collect($formulations)->firstWhere('id', $variant?->medicine_formulation_id);
    $lockedLiname = ! $new && (filled($variant?->liname_code) || filled($sharedFormulation['liname_code'] ?? null));
    $currentCategory = $categories[$catalogProduct?->category_id ?? 0] ?? null;
    $selectedParent = old('category_id',$currentCategory['parent'] ?? $catalogProduct?->category_id);
    $selectedChildren = (array) old('subcategory_ids', $catalogProduct?->subcategoryIds() ?? []);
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
<div id="product-editor" data-url="{{ route('products.lookup') }}" data-variant="{{ $new ? null : $variant?->id }}" data-product="{{ $product?->id }}" data-can-enter-inventory="{{ (int) auth()->user()->can('purchases.create') }}" data-standard-product-editor="{{ (int) ($product && $product->productType?->code !== 'MEDICINE' && !request()->boolean('manage') && !$new) }}" data-liname-locked="{{ (int) $lockedLiname }}" data-commercial-locked="{{ (int) ($new && request()->filled('commercial_for')) }}" data-formulations="{{ json_encode($formulations) }}" data-wizard-initial="{{ max(1, min(4, (int) request('step', 1))) }}"
     data-categories="{{ json_encode(array_values($categories)) }}"
     data-types="{{ $types->keyBy('id')->toJson() }}" data-units="{{ $units->pluck('abbreviation','id')->toJson() }}">
    <input type="hidden" name="variant[id]" value="{{ old('variant.id', $new ? null : $variant?->id) }}">
    <input type="hidden" name="commercial_editor" value="1">
    @if($new && request()->filled('commercial_for') && $variant?->medicine_formulation_id)
        <input type="hidden" name="commercial_formulation" value="{{ $variant->medicine_formulation_id }}">
    @endif
    <input type="hidden" name="variant[new]" value="{{ (int)old('variant.new',$new) }}">
    @include('products.partials.product-wizard')
    <section class="medicine-wizard" data-medicine-wizard hidden aria-label="Registro de medicamento">
        <div class="medicine-wizard__top">
            <div>
                <span class="medicine-wizard__eyebrow"><i class="ti ti-pill" aria-hidden="true"></i> Registro de medicamento</span>
                @if(filled($catalogProduct?->name))
                    <h2 class="medicine-wizard__title">{{ $catalogProduct->name }}</h2>
                @endif
                <p class="medicine-wizard__intro">Forma y concentración: <strong data-selected-formulation>Sin configurar</strong></p>
                @if($new && request()->filled('commercial_for'))
                    <p class="form-hint mb-0">La nueva variante comercial se guardará con esta forma y concentración.</p>
                @endif
            </div>
            <span class="medicine-wizard__counter" data-wizard-counter aria-live="polite">Paso 1 de 4</span>
        </div>
        <div class="medicine-wizard__progress" role="progressbar" aria-label="Paso actual" aria-valuemin="1" aria-valuemax="4" aria-valuenow="1" data-wizard-progress>
            <span data-wizard-progress-fill></span>
        </div>
        <nav class="medicine-wizard__steps" aria-label="Etapas del medicamento">
            @foreach([
                ['Medicamento', 'Datos generales', 'ti-pill'],
                ['Forma y concentración', 'Composición', 'ti-flask'],
                ['Variantes comerciales', 'Datos, unidades y precio', 'ti-building-factory-2'],
                ['Resumen', 'Revisar medicamento', 'ti-clipboard-check'],
            ] as $step => [$label, $hint, $icon])
                <button type="button" class="medicine-wizard__step" data-wizard-button="{{ $step + 1 }}">
                    <span class="medicine-wizard__step-icon"><i class="ti {{ $icon }}" aria-hidden="true"></i></span>
                    <span class="medicine-wizard__step-text"><span class="medicine-wizard__step-number">{{ $step + 1 }} / 4</span><strong>{{ $label }}</strong><small>{{ $hint }}</small></span>
                </button>
            @endforeach
        </nav>
    </section>
    <div class="medicine-commercial-layout">
    <div data-medicine-wizard hidden>
        <div data-wizard-stage="3" class="mb-3">
            @can('viewAny', \App\Models\Product::class)
                <section data-commercial-list="{{ $new ? '' : $variant?->medicine_formulation_id }}" class="mb-3" aria-live="polite">
                    @include('products.partials.commercial-variants', ['formulation' => $variant?->medicine_formulation_id, 'currentId' => $new ? null : $variant?->id, 'creating' => !$product || $new, 'commercialProduct' => $product])
                </section>
            @endcan
            <button type="button" class="btn btn-primary btn-sm" data-commercial-current data-commercial-fallback>Configurar datos comerciales</button>
        </div>
        <dialog class="commercial-dialog border rounded shadow p-4" data-commercial-dialog aria-labelledby="commercial-title">
            <div data-commercial-content></div>
            <div class="alert alert-danger mt-3" role="alert" data-modal-error hidden></div>
            <div class="d-flex flex-wrap justify-content-end gap-2 mt-4">
                <button type="button" class="btn btn-outline-secondary" data-modal-cancel>Cancelar</button>
                <button type="submit" class="btn btn-outline-primary" name="save_variant" value="1" data-wizard-save hidden>Guardar variante</button>
                <button type="button" class="btn btn-primary" data-modal-continue>Guardar y continuar</button>
            </div>
        </dialog>
    </div>
    <div class="row g-2" data-product-fields>
        <div class="col-12" data-medicine data-wizard-stage="3" hidden>
            <h3 id="commercial-title" class="h3 mb-1">{{ $product && !$new ? 'Editar datos comerciales' : 'Datos comerciales' }}</h3>
            @if($product)
                <p class="form-hint">Cada variante comercial tiene su propio nombre y laboratorio.</p>
            @else
                <p class="form-hint">Cada variante comercial tendrá su propio código de barras, presentaciones y precios.</p>
            @endif
        </div>
        <div class="col-md-3" data-product-step="1" data-wizard-stage="1">
            <label class="form-label" for="product_type_id">Tipo de producto</label>
            <select class="form-select" name="product_type_id" id="product_type_id" data-tom-select required>
                @foreach ($types as $type)
                    @continue($product && $product->productType?->code !== 'MEDICINE' && $type->code === 'MEDICINE')
                    <option value="{{ $type->id }}" @selected($selectedType == $type->id)>{{ $type->name }}</option>
                @endforeach
            </select>
        </div>
        <label class="col-md-6" data-medicine data-wizard-stage="1" hidden>
            <span class="form-label">Nombre genérico del medicamento</span>
            <input class="form-control" name="generic_name" value="{{ old('generic_name', $catalogProduct?->productType?->code === 'MEDICINE' ? $catalogProduct->name : '') }}" maxlength="255" placeholder="Escribe el nombre genérico">
        </label>
        <label class="col-md-6" data-product-step="1" data-wizard-stage="3" data-product-name>
            <span class="form-label" data-name-label>Nombre del producto</span>
            <input class="form-control" name="name" value="{{ old('name', $product?->productType?->code === 'MEDICINE' ? ($variant?->commercial_name ?? (!$new ? $product->name : null)) : ($product?->name ?? ($commercialSource ? $variant?->commercial_name : null))) }}" required maxlength="255">
        </label>
        <label class="col-md-3" data-product-step="2" data-wizard-stage="3" data-primary-commercial-field><span class="form-label">Código de barras</span>
            <input class="form-control" id="barcode" name="variant[barcode]" value="{{ $value('barcode',$new ? null : $base?->codes->first()?->code) }}" placeholder="Escanear o escribir">
            <span class="form-hint" id="barcode-status" role="status"></span>
        </label>
        @foreach (['category_id'=>['Categoría',$selectedParent],'subcategory_id'=>['Subcategorías',json_encode($selectedChildren)]] as $field=>[$label,$selected])
            <div class="col-md-3" data-product-step="1" data-wizard-stage="1">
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
        <label class="col-md-3" data-medicine data-wizard-stage="1" hidden><span class="form-label">Condición de dispensación</span>
            <select name="variant[dispensing]" class="form-select">
                <option value="">Seleccionar</option>
                @foreach(\App\Models\ProductVariant::DISPENSING_OPTIONS as $condition)
                    <option value="{{ $condition }}" @selected($value('dispensing') === $condition)>{{ $condition }}</option>
                @endforeach
            </select>
            <span class="form-hint">Se aplica a todas las variantes de este medicamento.</span>
        </label>
        <fieldset data-medicine hidden class="col-12 product-medicine-composition">
        <legend class="visually-hidden">Composición del medicamento</legend>
        <div class="medicine-composition-layout">
            <dialog class="formulation-dialog border rounded shadow p-4" data-form-dialog aria-labelledby="formulation-title">
                <div data-form-content></div>
                <div class="alert alert-danger mt-3" role="alert" data-modal-error hidden></div>
                <div class="d-flex flex-wrap justify-content-end gap-2 mt-4">
                    <button type="button" class="btn btn-outline-secondary" data-modal-cancel>Cancelar</button>
                    <button type="button" class="btn btn-primary" data-modal-continue>Guardar y continuar</button>
                </div>
            </dialog>
            <section class="medicine-existing-forms mb-3" data-wizard-stage="2" aria-labelledby="existing-medicine-forms">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <h3 id="existing-medicine-forms" class="h4 mb-0">Formas y concentraciones registradas</h3>
                    @if($product && !$new)
                        <a class="btn btn-primary btn-sm ms-auto" data-switch-variant data-form-edit data-open-form href="{{ route('products.edit', array_filter(['product' => $product->id, 'manage' => request()->boolean('manage') ? 1 : null, 'new_variant' => 1, 'step' => 2])) }}">+ Nueva forma y concentración</a>
                    @endif
                    @if(!$product || $new || !$existingMedicineVariants->contains(fn ($item) => $item->id === $variant?->id || ($variant?->medicine_formulation_id && $item->medicine_formulation_id === $variant->medicine_formulation_id)))
                        <button type="button" class="btn btn-primary btn-sm ms-auto" data-edit-current>Configurar forma y concentración</button>
                    @endif
                </div>
                @if($commercialSource)
                    <p class="text-secondary mb-0">Estás creando otra variante comercial de la formulación seleccionada.</p>
                @elseif(!$product)
                    <p class="text-secondary mb-0">Configura la primera forma y concentración. Una vez guardado el medicamento podrás agregar otras.</p>
                @elseif($existingMedicineVariants->isEmpty())
                    <p class="text-secondary mb-0">Este medicamento todavía no tiene formas y concentraciones registradas.</p>
                @else
                    <div class="list-group medicine-form-list" role="region" aria-labelledby="existing-medicine-forms" tabindex="0">
                        @foreach($existingMedicineVariants as $existing)
                            @php($currentForm = (!$new && $variant?->id === $existing->id) || ($variant?->medicine_formulation_id && $variant->medicine_formulation_id === $existing->medicine_formulation_id))
                            <div class="list-group-item d-flex align-items-center justify-content-between gap-2 py-1 px-2" @if($currentForm) aria-current="true" @endif>
                                @php($formUrl = route('products.edit', array_filter(['product' => $product->id, 'variant' => $existing->id, 'step' => 2, 'manage' => request()->boolean('manage') ? 1 : null])))
                                <div class="text-break flex-grow-1">
                                    @unless($currentForm)
                                        <a class="medicine-form-select text-reset" data-switch-variant data-form-select href="{{ $formUrl }}">
                                            <i class="ti ti-circle me-1" aria-hidden="true"></i><span class="visually-hidden">Seleccionar </span>
                                    @else
                                        <i class="ti ti-circle-check-filled text-primary me-1" aria-hidden="true"></i>
                                    @endunless
                                    <strong>{{ $existing->form?->name ?? 'Forma sin configurar' }}</strong>
                                    <span class="text-secondary"> · {{ $existing->components->map(fn ($component) => trim($component->ingredient.' '.$component->concentration?->name))->filter()->implode(' + ') ?: 'Concentración sin configurar' }}</span>
                                    @unless($currentForm)</a>@endunless
                                </div>
                                @if($currentForm)
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge bg-primary-lt">Actual</span>
                                        <button type="button" class="btn btn-outline-primary btn-sm" data-edit-current>Editar</button>
                                    </div>
                                @else
                                    <a class="btn btn-outline-primary btn-sm" data-switch-variant data-form-edit data-open-form href="{{ $formUrl }}">Editar</a>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        <div class="medicine-formulation-editor">
        <h3 id="formulation-title" class="h3 mb-3" data-wizard-stage="2">{{ !$product || $new ? 'Nueva forma y concentración' : ($lockedLiname ? 'Forma y concentración LINAME' : 'Editar forma y concentración') }}</h3>
        @if($lockedLiname)
            <p class="text-secondary" data-wizard-stage="2">La formulación LINAME está protegida. Para usar otra, agrega una nueva forma y concentración.</p>
        @endif
        <div class="mb-3" data-wizard-stage="2">
            <label class="form-label" for="formulation-choice">Forma y concentración</label>
            <input type="hidden" name="variant[medicine_formulation_id]" value="{{ old('variant.medicine_formulation_id', ($lockedLiname || $editingDraft || $commercialSource || ($new && request()->filled('commercial_for'))) ? $variant?->medicine_formulation_id : null) }}">
            <select class="form-select" id="formulation-choice" data-formulation data-tom-select>
                <option value="">Configurar manualmente</option>
            </select>
            <div class="form-hint" data-formulation-hint aria-live="polite"></div>
        </div>
        <div id="components">
            @foreach($lockedLiname ? ($variant->components->toArray() ?: [[]]) : old('variant.components',$variant?->components->toArray() ?: [[]]) as $i=>$component)
                <div class="row g-2 mb-2" data-component>
                    <div class="col-md-4" data-wizard-stage="1">
                        <span class="form-label">Principio activo</span>
                        <div class="d-flex gap-1">
                            <select class="form-select flex-fill w-100" aria-label="Principio activo" name="variant[components][{{ $i }}][ingredient]" data-ingredient data-tom-select data-placeholder="Buscar principio activo">
                                <option value="">Seleccionar</option>
                                @if(filled($component['ingredient'] ?? null))<option value="{{ $component['ingredient'] }}" selected>{{ $component['ingredient'] }}</option>@endif
                            </select>
                            @unless($lockedLiname)
                                <button type="button" class="btn btn-outline-primary" data-quick="ingredient" data-target-url="{{ route('products.ingredients.store') }}" aria-label="Crear principio activo">+</button>
                            @endunless
                        </div>
                        <div class="form-hint text-break" data-ingredient-description hidden></div>
                    </div>
                    <input type="hidden" data-atq name="variant[components][{{ $i }}][atq]" value="{{ $component['atq'] ?? '' }}">
                    <div class="col-12" data-wizard-stage="2" data-manual-form><label class="form-label">Concentración <span data-strength-ingredient></span></label>
                        <select class="form-select" data-strength data-tom-select name="variant[components][{{ $i }}][concentration_id]">
                            <option value="">Seleccionar</option>
                            @foreach($concentrations as $entry)<option value="{{ $entry->id }}" @selected(($component['concentration_id'] ?? null)==$entry->id)>{{ $entry->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-1 align-self-end" data-wizard-stage="1" @if($lockedLiname) hidden @endif><button class="btn btn-outline-secondary" type="button" data-remove aria-label="Quitar componente">×</button></div>
                </div>
            @endforeach
        </div>
        <div class="row g-2 align-items-end">
            <div class="col-md-4" data-wizard-stage="1" @if($lockedLiname) hidden @endif><button class="btn btn-link" type="button" id="add-component">+ Agregar principio activo</button></div>
            <div class="col-12" data-wizard-stage="2" data-manual-form>
                <label class="form-label">Forma farmacéutica</label>
                <select class="form-select" name="variant[pharmaceutical_form_id]" data-tom-select>
                    <option value="">Seleccionar</option>
                    @foreach($forms as $entry)<option value="{{ $entry->id }}" @selected(($lockedLiname ? $variant->pharmaceutical_form_id : $value('pharmaceutical_form_id'))==$entry->id)>{{ $entry->name }}</option>@endforeach
                </select>
            </div>
        </div>
        </div>
        </div>
    </fieldset>
        <div class="col-md-3" data-medicine data-wizard-stage="3" hidden>
            <label for="manufacturer_id" class="form-label">Fabricante o laboratorio</label>
            <div class="d-flex gap-1">
                @php($manufacturerId = old('manufacturer_id', $variant?->manufacturer_id ?? (!$new && $variant?->commercial_name === null ? $product?->manufacturer_id : null)))
                <select id="manufacturer_id" name="manufacturer_id" class="form-select flex-fill w-100" data-tom-select>
                    <option value="">Seleccionar</option>
                    @foreach ($manufacturers as $entry)
                        <option value="{{ $entry->id }}" @selected($manufacturerId == $entry->id)>{{ $entry->name }}{{ $entry->country ? ' ('.$entry->country->name.')' : '' }}</option>
                    @endforeach
                </select>
                @can('manufacturers.create')
                    <button type="button" class="btn btn-outline-primary" data-quick="manufacturer_id" data-target-url="{{ route('manufacturers.store') }}" aria-label="Crear fabricante o laboratorio">+</button>
                @endcan
            </div>
        </div>
        @foreach(['purchase_id'=>'Unidad de compra','base_id'=>'Unidad base de inventario'] as $key=>$label)
            @php($selected=$key==='base_id' ? $base : $packs->firstWhere('is_default_purchase',true))
            <div class="col-md-3" data-product-step="3" data-inventory data-wizard-stage="3" data-primary-commercial-field>
                <label class="form-label">{{ $label }}</label>
                <select name="variant[{{ $key }}]" class="form-select" data-tom-select>
                    <option value="">Seleccionar</option>
                    @foreach ($units as $unit)
                        <option value="{{ $unit->id }}" @selected($value($key,$selected?->measurement_unit_id ?? $unitId)==$unit->id)>{{ $unit->name }} ({{ $unit->abbreviation }})</option>
                    @endforeach
                </select>
            </div>
        @endforeach
        <label class="col-md-3" data-product-step="2" data-wizard-stage="3" data-primary-commercial-field><span class="form-label" id="price-label">Precio de venta</span>
            <input type="number" min="0" step=".01" class="form-control" name="variant[price]" value="{{ $value('price',$base?->sale_price) }}">
        </label>
        @if($types->contains(fn ($type) => $type->code !== 'MEDICINE' && $type->requires_registration))
            <label class="col-md-4" data-product-step="2" data-product-registration hidden>
                <span class="form-label">Registro sanitario</span>
                <input class="form-control" name="variant[registration]" value="{{ $value('registration') }}" maxlength="255">
            </label>
            <label class="col-md-4" data-product-step="2" data-product-registration hidden>
                <span class="form-label">Vigencia del registro</span>
                <input type="date" class="form-control" name="variant[valid_until]" value="{{ $value('valid_until') }}">
            </label>
        @endif
        <label class="col-md-4" data-product-step="2" data-manual-variant-name data-primary-commercial-field><span class="form-label">{{ !$product ? 'Variante principal' : ($new ? 'Nueva variante' : 'Nombre de variante') }}</span>
            <input class="form-control" name="variant[name]" maxlength="100" value="{{ $value('name') }}" placeholder="{{ $product ? 'Ej. sabor limón' : 'Principal' }}">
        </label>
    <div class="col-12" id="product-pack-details" data-product-step="3" data-wizard-stage="3" data-primary-commercial-field>
    <div class="d-flex flex-wrap align-items-center gap-3 mt-3 mb-2">
        <h3 class="h4 mb-0">Presentaciones e inventario</h3>
        <label class="mb-0" id="fraction-toggle"><input type="checkbox" class="form-check-input" name="variant[fractional]" value="1" @checked($value('fractional'))> Permitir venta fraccionada</label>
    </div>
    <div data-nonmedicine-pack-templates hidden>@include('products.partials.pack-templates')</div>
    <div class="row g-2 align-items-end">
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
            <div class="row g-2 align-items-end mb-2" data-location-row>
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
                    <select class="form-select" name="variant[branches][{{ $i }}][location_level]" data-selected="{{ old("variant.branches.$i.location_level",$setting?->location_level) }}" data-location-level><option value="">Seleccionar ubicación</option></select>
                </label>
                <label class="col-md-3"><span class="form-label">Stock mínimo</span>
                    <input class="form-control" type="number" min="0" name="variant[branches][{{ $i }}][minimum]" value="{{ old("variant.branches.$i.minimum",$setting?->minimum) }}">
                </label>
            </div>
        @endforeach
    </fieldset>
    </div>
    @unless($product)
        @include('products.partials.extras')
    @else
        @if($product->productType?->code !== 'MEDICINE' && !request()->boolean('manage') && !$new)
            @include('products.partials.standard-variant-list')
        @endif
    @endunless
    </div>
    </div>
    @include('products.partials.liname')
    @include('products.partials.medicine-summary')
    <div data-product-review class="medicine-summary" hidden></div>
    <div data-product-error class="alert alert-danger mt-3" role="alert" hidden></div>
    <div class="medicine-wizard__navigation mt-4" data-product-navigation hidden>
        <button type="button" class="btn btn-outline-secondary" data-product-back>Anterior</button>
        <button type="button" class="btn btn-primary" data-product-next>Siguiente <i class="ti ti-arrow-right ms-1" aria-hidden="true"></i></button>
    </div>
    <div class="medicine-wizard__navigation mt-4" data-medicine-wizard hidden>
        <button type="button" class="btn btn-outline-secondary" data-wizard-prev><i class="ti ti-arrow-left me-1" aria-hidden="true"></i> Anterior</button>
        <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary" name="continue_step" value="2" data-wizard-next>Siguiente <i class="ti ti-arrow-right ms-1" aria-hidden="true"></i></button>
            <a class="btn btn-primary" href="{{ route('products.index') }}" data-wizard-finish hidden>Terminar</a>
        </div>
    </div>
    <p id="draft-warning" class="text-warning mt-3 mb-0" role="status" hidden></p>

</div>
<dialog id="quick-create" class="p-4 border shadow rounded" style="max-width:95vw;width:26rem;margin:auto;position:fixed">
    <h3>Nuevo registro</h3>
    <input class="form-control mb-2" placeholder="Nombre" maxlength="255">
    <label id="quick-description" class="form-label mb-2" hidden>Descripción (opcional)
        <textarea class="form-control mt-1" rows="3" maxlength="1000"></textarea>
    </label>
    <select class="form-select mb-2" id="quick-country"><option value="">País del laboratorio</option>@foreach($countries as $country)<option value="{{ $country->id }}">{{ $country->name }}</option>@endforeach</select>
    <div class="form-hint" id="quick-parent"></div>
    <p class="text-danger" role="alert"></p>
    <div class="d-flex gap-2"><button type="button" class="btn" data-close>Cancelar</button><button type="button" class="btn btn-primary" data-save>Crear</button></div>
</dialog>

