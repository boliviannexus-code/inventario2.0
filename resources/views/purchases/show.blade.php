@extends('layouts.admin')

@section('title', 'Ingreso '.$purchase->reference.' | Inventario POS')
@section('page-title', 'Ingreso '.$purchase->reference)
@section('page-subtitle', 'Detalle de ingreso de stock')

@section('content')
    <div class="card mb-3">
        <div class="card-header">
            <h3 class="card-title">Datos principales</h3>
            @can('purchases.void')
                @if ($purchase->status === 'completed')
                    <div class="card-actions">
                        <form method="POST" action="{{ route('purchases.void', $purchase) }}" data-confirm-void-purchase data-refresh-url="{{ route('purchases.show', $purchase) }}">
                            @csrf
                            <button class="btn btn-outline-danger btn-sm" type="submit">Anular ingreso</button>
                        </form>
                    </div>
                @endif
            @endcan
        </div>
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-3">Laboratorio o distribuidor</dt>
                <dd class="col-sm-9">{{ $purchase->originLabel() }}</dd>
                <dt class="col-sm-3">Almacen destino</dt>
                <dd class="col-sm-9">{{ $purchase->warehouse?->branch?->name }} - {{ $purchase->warehouse?->name }}</dd>
                <dt class="col-sm-3">Fecha</dt>
                <dd class="col-sm-9">{{ $purchase->purchase_date?->format('Y-m-d') }}</dd>
                <dt class="col-sm-3">Estado</dt>
                <dd class="col-sm-9">
                    @if ($purchase->status === 'voided')
                        <span class="badge text-bg-danger">Anulado</span>
                    @elseif($purchase->status==='draft')
                    Borrador
                    @else
                        <span class="badge text-bg-success">Confirmado</span>
                    @endif
                </dd>
                @if ($purchase->entry_type === 'purchase' && $purchase->status === 'completed')
                    <dt class="col-sm-3">Estado de pago</dt><dd class="col-sm-9">{{ $purchase->paymentStatus() }} @can('accounts-payable.view') · <a href="{{ route('accounts-payable.show', $purchase) }}">Ver cuenta y pagos</a>@endcan</dd>
                @endif
                <dt class="col-sm-3">Ingreso</dt><dd class="col-sm-9">{{ $purchase->entryLabel() }} · {{ $purchase->document }}</dd>
                <dt class="col-sm-3">Observaciones</dt>
                <dd class="col-sm-9">{{ $purchase->notes ?: '-' }}</dd>
            </dl>
        </div>
    </div>

    <x-ui.table-card title="Detalle de productos">
        <table class="table table-vcenter">
            <thead>
                <tr>
                    <th>Producto</th>
                    <th>Presentacion</th>
                    <th class="text-end">Cantidad</th>
                    <th class="text-end">Unidades</th>
                    <th class="text-end">Costo por presentación</th>
                    <th class="text-end">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($purchase->details as $detail)
                    <tr>
                        <td>{{ $detail->product?->display_name }} {{ $detail->variant?->name }}
                        @can('products.update')
                            @if($detail->product && $purchase->status==='completed')
                                <div><a href="{{ route('prices.index',['product_id'=>$detail->product_id,'variant_id'=>$detail->product_variant_id]) }}">Revisar precio de venta</a></div>
                            @endif
                        @endcan
                        </td>
                        <td>{{ $detail->presentation_name }} x {{ $detail->units_per_package }}
                        @if($detail->batch_number)<div>Lote {{ $detail->batch_number }}</div>@endif
                        @if($detail->expires_on)<div>Vence {{ $detail->month_only ? substr($detail->expires_on,0,7) : $detail->expires_on }}</div>@endif
                        <div>{{ $detail->location?->name ?? 'General' }}@if($detail->location_level) · Nivel {{ $detail->location_level }}@endif · @if($purchase->status === 'draft' && $detail->base_cost === null) Costo pendiente @else Bs {{ rtrim(rtrim($detail->base_cost ?? '0.00','0'),'.') }} / u. @endif</div></td>
                        <td class="text-end">{{ $detail->package_quantity ?: 'Pendiente' }}</td>
                        <td class="text-end">{{ $detail->quantity }} {{ $detail->product?->legacyDetail?->measurementUnit?->abbreviation }}</td>
                        <td class="text-end">@if($detail->cost_by_total && bccomp(bcmul($detail->unit_price, $detail->package_quantity, 2), $detail->subtotal, 2) !== 0 && $detail->package_quantity)≈ @endif{{ $purchase->status === 'draft' && $detail->base_cost === null ? 'Pendiente' : money_format_decimal($detail->unit_price) }}</td>
                        <td class="text-end">{{ money_format_decimal($detail->subtotal) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <x-slot:footer>
            <div class="d-flex justify-content-between align-items-center w-100">
                <a class="btn btn-outline-secondary" href="{{ route('purchases.index') }}">Volver</a>
                <div class="text-end">
                    <div>Subtotal: <strong>{{ money_format_decimal($purchase->subtotal) }}</strong></div>
                    <div class="fs-3">Total: <strong>{{ money_format_decimal($purchase->total) }}</strong></div>
                </div>
            </div>
        </x-slot:footer>
    </x-ui.table-card>
@endsection
