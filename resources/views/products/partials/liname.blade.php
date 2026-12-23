@if($variant?->liname_code)
    @php
        $reference = $references[$variant->liname_code] ?? null;
        $components = $variant->components;
        $component = $components->first();
        $linameMismatch = ! $reference || $components->count() !== 1
            || $component?->ingredient !== $reference['ingredient']
            || ($component?->concentration?->source_name ?? $component?->concentration?->name) !== $reference['strength']
            || ($variant->form?->source_name ?? $variant->form?->name) !== $reference['form']
            || $component?->atq !== $reference['atq'];
    @endphp
    <div class="bg-light rounded p-2 mt-2">
        <strong>LINAME 2026 · {{ $variant->liname_code }}</strong>
        @if(isset($lockedLiname) && $lockedLiname)<div>La composición y la forma farmacéutica de esta variante importada están bloqueadas.</div>@endif
        @if(!empty($linameMismatch))<div class="text-warning">Los datos guardados difieren del catálogo LINAME original. Revísalos antes de usar esta variante.</div>@endif
        @if($reference)
            · ATQ {{ $reference['atq'] }}
            · Precio referencial {{ $reference['reference_price'] }}
            @if($reference['restricted'])<span class="badge text-bg-warning">Uso restringido</span>@endif
            @if($reference['review'])<span class="badge text-bg-warning">Revisar código de origen</span>@endif
            @if($reference['original_form'])<div>Revisar forma original «{{ $reference['original_form'] }}»</div>@endif
            @if($reference['note'])<div>{{ $reference['note'] }}</div>@endif
        @endif
    </div>
@endif
