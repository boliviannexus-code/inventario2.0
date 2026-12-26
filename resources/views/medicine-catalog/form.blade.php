@extends('layouts.admin')
@section('title', $title)
@section('page-title', $title)
@section('content')
<form class="card card-body" method="post" enctype="multipart/form-data" action="{{ isset($entry) ? route("$catalog.update",$entry) : route("$catalog.store") }}">
    @csrf
    @isset($entry)
        @method('PUT')
    @endisset
    <fieldset @disabled($readonly ?? false)>
        <label class="form-label" for="name">Nombre</label>
        <input class="form-control" name="name" id="name" required maxlength="255" value="{{ old('name',$entry->name ?? '') }}">
        @error('name') <div class="text-danger">{{ $message }}</div> @enderror
        @if ($catalog === 'manufacturers')
            <label class="form-label mt-3" for="country_id">País del laboratorio</label>
            <select class="form-select" name="country_id" id="country_id" required data-tom-select>
                <option value="">Seleccionar país</option>
                @foreach ($countries as $country)
                    <option value="{{ $country->id }}" @selected((int) old('country_id', isset($entry) ? $entry->country_id : $countries->firstWhere('code', 'BO')?->id) === $country->id)>{{ $country->name }}</option>
                @endforeach
            </select>
            @error('country_id') <div class="text-danger">{{ $message }}</div> @enderror
            <label class="form-label mt-3" for="website">Sitio web</label>
            <input type="url" class="form-control" id="website" name="website" maxlength="255" placeholder="https://..." value="{{ old('website', $entry->website ?? '') }}">
            @error('website') <div class="text-danger">{{ $message }}</div> @enderror
        @endif
        @if ($catalog === 'brands')
            <label class="form-label mt-3" for="description">Descripción</label>
            <textarea class="form-control" id="description" name="description" rows="3">{{ old('description', $entry->description ?? '') }}</textarea>
            @error('description') <div class="text-danger">{{ $message }}</div> @enderror
            <div class="mt-3">
                <label class="form-label" for="logo">Logo</label>
                @if (!empty($entry->logo))
                    @include('medicine-catalog.logo', ['brand' => $entry])
                    @unless ($readonly ?? false)
                        <label class="ms-2"><input type="checkbox" name="remove_logo" value="1"> Quitar logo</label>
                    @endunless
                @endif
                @unless ($readonly ?? false)
                    <input type="file" class="form-control mt-2" name="logo" id="logo" accept="image/jpeg,image/png,image/webp">
                    <small>JPG, PNG o WebP de hasta 2 MB.</small>
                    @error('logo') <div class="text-danger">{{ $message }}</div> @enderror
                @endunless
            </div>
        @endif
        @if ($catalog === 'product-types')
            <label class="form-label mt-3" for="code">Código</label>
            <input class="form-control text-uppercase" id="code" name="code" required maxlength="50" pattern="[A-Za-z][A-Za-z0-9_]*"
                   value="{{ old('code', $entry->code ?? '') }}" @readonly(isset($entry) && isset(\App\Models\ProductType::DEFAULTS[$entry->code]))>
            @error('code') <div class="text-danger">{{ $message }}</div> @enderror
        @endif
        @php
            $flags = $catalog === 'product-types' ? [
                'allows_fraction'=>['Permitir venta fraccionada',false],
                'requires_registration'=>['Exigir registro sanitario verificado',false],
                'tracks_inventory' => ['Controla existencias', true],
                'requires_batch' => ['Requiere lote por defecto', false],
                'requires_expiration' => ['Requiere vencimiento por defecto', false],
                'active' => ['Activo', true],
            ] : [(in_array($catalog, ['brands','manufacturers'], true) ? 'active' : 'is_active') => ['Activo', true]];
        @endphp
        @foreach ($flags as $field => [$label, $default])
            <input type="hidden" name="{{ $field }}" value="0">
            <label class="form-check my-3">
                <input class="form-check-input" type="checkbox" name="{{ $field }}" value="1" @checked(old($field, $entry->$field ?? $default))>
                {{ $label }}
            </label>
            @error($field) <div class="text-danger">{{ $message }}</div> @enderror
        @endforeach
    </fieldset>
    <div>
        @unless($readonly ?? false)
            <button class="btn btn-primary">Guardar</button>
        @endunless
        <a class="btn btn-link" href="{{ route("$catalog.index") }}">Volver</a>
    </div>
</form>
@endsection
