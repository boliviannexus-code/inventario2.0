<div class="list-group-item" data-extra>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <div class="me-auto"><strong data-extra-title>{{ $extra['name'] ?? 'Nueva variante' }}</strong><small class="d-block text-secondary" data-extra-description></small></div>
        <button type="button" class="btn btn-sm btn-outline-primary" data-edit-extra>Editar</button>
        <button type="button" class="btn btn-sm btn-outline-danger" data-remove-extra>Quitar</button>
    </div>
    <dialog class="commercial-dialog border rounded shadow p-4" data-extra-dialog aria-label="Variante comercial">
        <h3 class="h3">Variante comercial</h3>
        <div class="row g-3">
            <label class="col-md-6"><span class="form-label">Nombre comercial</span><input class="form-control" name="extras[{{ $index }}][name]" value="{{ $extra['name'] ?? '' }}" maxlength="100" data-extra-name></label>
            <label class="col-md-6"><span class="form-label">Código de barras</span><input class="form-control" name="extras[{{ $index }}][barcode]" value="{{ $extra['barcode'] ?? '' }}" maxlength="128" data-extra-barcode></label>
            <label class="col-md-4" data-extra-inventory><span class="form-label">Unidad de compra</span><select class="form-select" name="extras[{{ $index }}][purchase_id]" data-extra-purchase><option value="">Seleccionar</option>@foreach($units->whereIn('abbreviation', ['cj', 'und']) as $entry)<option value="{{ $entry->id }}" @selected(($extra['purchase_id'] ?? $unitId) == $entry->id)>{{ $entry->name }}</option>@endforeach</select></label>
            <label class="col-md-4" data-extra-inventory><span class="form-label">Unidad base de inventario</span><select class="form-select" name="extras[{{ $index }}][base_id]" data-extra-base><option value="">Seleccionar</option>@foreach($units as $entry)<option value="{{ $entry->id }}" @selected(($extra['base_id'] ?? $unitId) == $entry->id)>{{ $entry->name }} ({{ $entry->abbreviation }})</option>@endforeach</select></label>
            <label class="col-md-4" data-extra-inventory data-extra-factor><span class="form-label">Unidades base por compra</span><input class="form-control" type="number" min="2" max="1000000" name="extras[{{ $index }}][purchase_factor]" value="{{ $extra['purchase_factor'] ?? '' }}"></label>
            <div class="col-12" data-extra-inventory data-extra-fraction-toggle><label><input type="checkbox" class="form-check-input" name="extras[{{ $index }}][fractional]" value="1" @checked($extra['fractional'] ?? false) data-extra-fractional> Permitir venta fraccionada</label></div>
            <label class="col-md-4" data-extra-fraction-fields><span class="form-label">Unidades por caja</span><input type="number" class="form-control" min="2" max="1000000" name="extras[{{ $index }}][box]" value="{{ $extra['box'] ?? '' }}"></label>
            <label class="col-md-4" data-extra-fraction-fields><span class="form-label">Precio por caja</span><input type="number" class="form-control" min="0" step=".01" name="extras[{{ $index }}][box_price]" value="{{ $extra['box_price'] ?? '' }}"></label>
            <label class="col-md-4"><span class="form-label">Precio de venta</span><input class="form-control" name="extras[{{ $index }}][price]" value="{{ $extra['price'] ?? '' }}" type="number" min="0" step=".01" data-extra-price></label>
            <div class="col-12" data-extra-inventory>
                <label class="me-3"><input class="form-check-input" type="checkbox" name="extras[{{ $index }}][batch]" value="1" @checked($extra['batch'] ?? false)> Controlar lotes</label>
                <label><input class="form-check-input" type="checkbox" name="extras[{{ $index }}][expiration]" value="1" @checked($extra['expiration'] ?? false)> Controlar vencimientos</label>
            </div>
            @foreach($branches as $i => $branch)
                <div class="col-12 row g-2 align-items-end" data-extra-inventory data-location-row>
                    <input type="hidden" name="extras[{{ $index }}][branches][{{ $i }}][branch_id]" value="{{ $branch->id }}">
                    <label class="col-md-6"><span class="form-label">Ubicación · {{ $branch->name }}</span><select class="form-select" name="extras[{{ $index }}][branches][{{ $i }}][warehouse_location_id]" data-location-select><option value="">Sin asignar</option>@foreach($branch->warehouses as $warehouse) @foreach($warehouse->locations as $location)<option value="{{ $location->id }}" data-levels="{{ $location->levels }}" @selected(($extra['branches'][$i]['warehouse_location_id'] ?? null) == $location->id)>{{ $warehouse->name }} · {{ $location->name }}</option>@endforeach @endforeach</select></label>
                    <label class="col-md-3"><span class="form-label">Nivel</span><select class="form-select" name="extras[{{ $index }}][branches][{{ $i }}][location_level]" data-selected="{{ $extra['branches'][$i]['location_level'] ?? '' }}" data-location-level><option value="">Seleccionar ubicación</option></select></label>
                    <label class="col-md-3"><span class="form-label">Stock mínimo</span><input class="form-control" type="number" min="0" name="extras[{{ $index }}][branches][{{ $i }}][minimum]" value="{{ $extra['branches'][$i]['minimum'] ?? '' }}"></label>
                </div>
            @endforeach
        </div>
        <p class="text-danger mt-2" data-extra-error role="alert" hidden></p>
        <div class="d-flex justify-content-end gap-2 mt-4"><button type="button" class="btn btn-outline-secondary" data-cancel-extra>Cancelar</button><button type="button" class="btn btn-primary" data-save-extra>Guardar variante</button></div>
    </dialog>
</div>
