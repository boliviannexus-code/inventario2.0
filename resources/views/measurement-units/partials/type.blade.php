<div class="col-12">
    <label class="form-label" for="measurement-unit-type">Tipo</label>
    <select id="measurement-unit-type" name="type" class="form-select @error('type') is-invalid @enderror" required>
        @foreach (\App\Models\MeasurementUnit::TYPES as $type)
            <option value="{{ $type }}" @selected(old('type', $measurementUnit->type ?? 'Cantidad') === $type)>{{ $type }}</option>
        @endforeach
    </select>
    <div class="invalid-feedback" data-error-for="type">@error('type'){{ $message }}@enderror</div>
</div>
