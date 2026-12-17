<div class="mb-3">
    <label class="form-label" for="parent_id">Categoría superior</label>
    <select id="parent_id" class="form-select @error('parent_id') is-invalid @enderror" name="parent_id" data-tom-select data-placeholder="Sin categoría superior">
        <option value="">Sin categoría superior</option>
        @foreach ($parents as $parent)
            <option value="{{ $parent->id }}" @selected((int) old('parent_id', $category->parent_id ?? $selectedParent->id ?? 0) === $parent->id)>{{ $parent->display_name }}</option>
        @endforeach
    </select>
    <div class="invalid-feedback" data-error-for="parent_id">@error('parent_id'){{ $message }}@enderror</div>
</div>
