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
@php
    $isChild = old('parent_id', $category->parent_id ?? $selectedParent->id ?? null);
    $selectedTypes = old('product_type_ids', ($category ?? null)?->productTypes->modelKeys() ?? []);
@endphp
<div class="mb-3" data-category-types @if($isChild) hidden @endif>
    <label for="category-types" class="form-label">Tipos de producto permitidos</label>
    <input type="hidden" name="sync_types" value="1">
    <select id="category-types" class="form-select" name="product_type_ids[]" multiple data-tom-select data-placeholder="Todos los tipos">
        @foreach ($types as $type)
            <option value="{{ $type->id }}" @selected(in_array($type->id,$selectedTypes))>{{ $type->name }}{{ $type->active ? '' : ' (inactivo)' }}</option>
        @endforeach
    </select>
    <div class="form-hint">Sin selección se permiten todos los tipos. Las subcategorías heredan esta configuración.</div>
</div>
<div class="form-hint mb-3" data-category-inheritance @unless($isChild) hidden @endunless>La subcategoría hereda los tipos de su categoría superior.</div>
<div class="invalid-feedback d-block" data-error-for="product_type_ids">@error('product_type_ids'){{ $message }}@enderror</div>
