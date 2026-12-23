<div class="table-responsive mt-3">
    <table class="table table-sm mb-0">
        <thead><tr><th>Presentación</th><th>Códigos de barras</th><th class="text-end">Precio de venta</th></tr></thead>
        <tbody>
        @foreach($variant->packs as $pack)
            <tr>
                <td>{{ $pack->unit?->name ?? $pack->name }} @if($pack->unit) × {{ $pack->units_per_package }} @endif</td>
                <td>{{ $pack->codes->implode('code', ', ') ?: '—' }}</td>
                <td class="text-end">
                    {{ $pack->kind === 'purchase' ? 'Solo compra' : ($pack->sale_price !== null ? number_format($pack->sale_price, 2) : 'Sin precio') }}
                    @foreach($pack->prices as $price)
                        <div class="text-muted">{{ $price->name }} · {{ number_format($price->price, 2) }}</div>
                    @endforeach
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
