@if($variant?->liname_code)
    @php($reference = $references[$variant->liname_code] ?? null)
    <div class="bg-light rounded p-2 mt-2">
        <strong>LINAME 2026 · {{ $variant->liname_code }}</strong>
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
