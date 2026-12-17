<div class="col-md-8">
    <label for="name" class="form-label">Nombre</label>
    <input id="name" name="name" class="form-control @error('name') is-invalid @enderror"
        required maxlength="120" placeholder="Ej. Estante A-01" value="{{ old('name', $location->name ?? '') }}">
    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>
<div class="col-md-4">
    <label for="levels" class="form-label">Número de niveles</label>
    <input id="levels" name="levels" type="number" min="1" max="2147483647" step="1" required
        class="form-control @error('levels') is-invalid @enderror" value="{{ old('levels', $location->levels ?? 1) }}">
    @error('levels') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>
