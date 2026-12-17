@if ($brand->logo)
    <img src="{{ $brand->logo_url }}" alt="{{ $brand->name }}" width="76" height="44" class="object-fit-contain" loading="lazy">
@else
    —
@endif
