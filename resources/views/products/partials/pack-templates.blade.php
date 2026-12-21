<div class="border rounded bg-body-tertiary p-3 mb-3" data-inventory
     data-individual-units="{{ $units->where('type', '!=', 'Empaque')->pluck('id')->toJson() }}"
     data-pack-templates="{{ json_encode($packTemplates) }}" data-pack-suggestions="{{ json_encode($packSuggestions) }}">
    <div class="d-flex flex-wrap gap-2 align-items-end">
        <label class="flex-grow-1 mb-0" style="min-width:0">
            <span class="form-label">Plantillas de Presentaciones</span>
            <select class="form-select" data-pack-select></select>
        </label>
        <button class="btn btn-primary" type="button" data-pack-apply>Aplicar plantilla</button>
        @can('product-presentations.create')
            @if (!$product || $product->company_id === auth()->user()->company_id)
                <button type="button" class="btn btn-outline-primary" data-new-pack>+ Nueva plantilla</button>
            @endif
        @endcan
    </div>
    <div class="form-hint">La plantilla copia la unidad y la cantidad. Puedes ajustarlas para esta variante antes de guardar.</div>
    <div data-pack-recommended class="mt-3" hidden>
        <strong>Sugerencias según la forma farmacéutica</strong>
        <div class="d-flex flex-wrap gap-2 mt-2" data-pack-choices></div>
    </div>
    <div class="small text-secondary mt-2" data-pack-hint role="status"></div>
    <dialog data-pack-dialog class="p-4 border shadow rounded" style="max-width:95vw;width:28rem;margin:auto;position:fixed">
        <h3>Nueva plantilla de presentación</h3>
        <label class="d-block mb-2">Nombre
            <input class="form-control" data-pack-name maxlength="255" placeholder="Caja x 24">
        </label>
        <label class="d-block mb-2">Unidad de la presentación
            <select class="form-select" data-pack-unit>
                <option value="">Seleccionar unidad</option>
                @foreach ($units as $unit)
                    <option value="{{ $unit->id }}">{{ $unit->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="d-block mb-2">Unidades por empaque
            <input class="form-control" data-pack-factor type="number" min="1" max="1000000" value="1">
        </label>
        <p class="form-hint">La plantilla se guardará en el catálogo de la empresa y estará disponible para otros productos.</p>
        <p class="text-danger" data-pack-error role="alert"></p>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn" data-pack-cancel>Cancelar</button>
            <button type="button" class="btn btn-primary" data-pack-save="{{ route('product-presentations.store') }}">Crear plantilla</button>
        </div>
    </dialog>
</div>
