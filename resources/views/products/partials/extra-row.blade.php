<div class="row g-2 align-items-end mb-2" data-extra>
    <label class="col-md-4"><span class="form-label">Nombre de variante</span>
        <input class="form-control" name="extras[{{ $index }}][name]" value="{{ $extra['name'] ?? '' }}" maxlength="100" required>
    </label>
    <label class="col-md-3"><span class="form-label">Código de barras</span>
        <input class="form-control" name="extras[{{ $index }}][barcode]" value="{{ $extra['barcode'] ?? '' }}" maxlength="128">
    </label>
    <label class="col-md-3"><span class="form-label">Precio unitario</span>
        <input class="form-control" name="extras[{{ $index }}][price]" value="{{ $extra['price'] ?? '' }}" type="number" min="0" step=".01" placeholder="Igual al principal">
    </label>
    <div class="col-md-2"><button type="button" class="btn btn-outline-danger" data-remove-extra>Quitar</button></div>
</div>
