@extends('layouts.admin')

@php
    $expectedCash = (float) ($cashSummary['available'] ?? 0);
    $countedCash = $cashRegister->closing_amount !== null ? (float) $cashRegister->closing_amount : null;
    $difference = $countedCash !== null ? $countedCash - $expectedCash : null;
@endphp

@section('title', 'Detalle de caja | Inventario POS')
@section('page-title', 'Detalle de caja')
@section('page-subtitle', 'Movimientos desde la apertura '.($cashRegister->opened_at?->format('Y-m-d H:i') ?? ''))

@section('content')
    <div class="d-flex justify-content-end mb-3">
        <a class="btn btn-outline-secondary" href="{{ route('sales.index') }}">
            <i class="ti ti-arrow-left"></i>
            Volver
        </a>
    </div>

    @if (auth()->user()->hasRole('super_admin') && auth()->user()->company_id && (int) auth()->user()->company_id === (int) $cashRegister->pointOfSale?->company_id && $cashRegister->status === 'open')
        <div class="card mb-3"><div class="card-body">
            <form method="POST" action="{{ route('sales.cash-registers.close', $cashRegister) }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-4"><label class="form-label" for="admin-closing-amount">Efectivo contado para cerrar esta caja</label>
                    <input class="form-control" id="admin-closing-amount" type="number" min="0" step="0.01" name="closing_amount" value="{{ old('closing_amount', number_format($expectedCash, 2, '.', '')) }}" required>
                    @error('closing_amount')<div class="text-danger">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3"><button class="btn btn-warning" type="submit">Cerrar caja del usuario</button></div>
            </form>
        </div></div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-xl-3">
            <x-ui.stat-card label="Base inicial" :value="money_format_decimal($cashSummary['opening'] ?? 0)" icon="ti ti-cash" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-ui.stat-card label="Ventas" :value="money_format_decimal($cashSummary['sales_total'] ?? 0)" icon="ti ti-receipt" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-ui.stat-card label="Egresos" :value="money_format_decimal($cashSummary['expenses'] ?? 0)" icon="ti ti-cash-banknote-off" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-ui.stat-card label="Efectivo esperado" :value="money_format_decimal($expectedCash)" icon="ti ti-report-money" />
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-3 align-items-center">
                <div class="col-md-3">
                    <div class="text-body-secondary">Punto de venta</div>
                    <div class="fw-semibold">{{ $cashRegister->pointOfSale?->name ?? '-' }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-body-secondary">Usuario</div>
                    <div class="fw-semibold">{{ $cashRegister->user?->name ?? '-' }}</div>
                </div>
                <div class="col-md-2">
                    <div class="text-body-secondary">Estado</div>
                    <span class="badge text-bg-{{ $cashRegister->status === 'open' ? 'success' : 'secondary' }}">
                        {{ $cashRegister->status === 'open' ? 'Abierta' : 'Cerrada' }}
                    </span>
                </div>
                <div class="col-md-2">
                    <div class="text-body-secondary">Contado cierre</div>
                    <div class="fw-semibold">{{ $countedCash !== null ? money_format_decimal($countedCash) : '-' }}</div>
                </div>
                <div class="col-md-2">
                    <div class="text-body-secondary">Diferencia</div>
                    <div class="fw-semibold {{ $difference !== null && abs($difference) > 0.009 ? 'text-danger' : '' }}">
                        {{ $difference !== null ? money_format_decimal($difference) : '-' }}
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <x-ui.table-card title="Pagos por metodo">
                <table class="table table-sm table-vcenter mb-0">
                    <thead>
                        <tr>
                            <th>Metodo</th>
                            <th class="text-end">Pagos</th>
                            <th class="text-end">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse (($cashSummary['payments'] ?? []) as $payment)
                            <tr>
                                <td>{{ $payment['name'] }}</td>
                                <td class="text-end">{{ $payment['payments_count'] }}</td>
                                <td class="text-end fw-semibold">{{ money_format_decimal($payment['total']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td class="text-center text-body-secondary" colspan="3">Sin pagos registrados.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table-card>
        </div>

        <div class="col-lg-7">
            <x-ui.table-card title="Egresos">
                <table class="table table-sm table-vcenter mb-0">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Encargado</th>
                            <th>Método de pago</th>
                            <th>Detalle</th>
                            <th class="text-end">Monto</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse (($cashSummary['expense_details'] ?? []) as $expense)
                            <tr>
                                <td>{{ $expense->spent_at?->format('Y-m-d H:i') }}</td>
                                <td>{{ $expense->responsible_name }}<div class="small text-secondary">Registrado por {{ $expense->user?->name ?? '-' }}</div></td>
                                <td>{{ $expense->payment_method_name }}</td>
                                <td>{{ $expense->detail }}</td>
                                <td class="text-end fw-semibold">{{ money_format_decimal($expense->amount) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td class="text-center text-body-secondary" colspan="5">Sin egresos registrados.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table-card>
        </div>
    </div>

    <x-ui.table-card title="Ventas de la caja" class="mt-3">
        <x-slot:actions>
            <input class="form-control" type="search" data-sale-search placeholder="Buscar producto o comprobante" aria-label="Buscar producto o comprobante">
        </x-slot:actions>
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Comprobante</th>
                    <th>Usuario</th>
                    <th>Productos</th>
                    <th>Estado</th>
                    <th>Pagos</th>
                    <th class="text-end">Total</th>
                    <th class="text-end">Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse (($cashSummary['sales'] ?? []) as $sale)
                    <tr data-sale-row>
                        <td>{{ $sale->sale_date?->format('Y-m-d H:i') }}</td>
                        <td class="fw-semibold">{{ $sale->receipt_number }}</td>
                        <td>{{ $sale->user?->name ?? '-' }}</td>
                        <td>{{ $sale->details->pluck('product.display_name')->filter()->implode(', ') }}
                            @foreach($sale->allocations as $move)
                                @if($move->product_variant_id || $move->batch || $move->source_supplier_id || $move->source_manufacturer_id)
                                    <div class="small text-secondary">{{ $move->product?->name }} @if($move->variant) · {{ $move->variant->name }} @endif · {{ $move->originLabel() }}
                                        @if($move->batch) · Lote {{ $move->batch->number ?? '—' }} · {{ $move->batch->expiryLabel() }} @endif
                                        · {{ $move->location?->name ?? 'General' }} · {{ -$move->package_quantity }} × {{ $move->presentation_name }}
                                    </div>
                                @endif
                            @endforeach
                        </td>
                        <td>
                            @if ($sale->status === 'voided')
                                <span class="badge text-bg-danger">Anulada</span>
                            @else
                                <span class="badge text-bg-success">Completada</span>
                            @endif
                        </td>
                        <td>
                            @foreach ($sale->payments as $payment)
                                <span class="badge bg-blue-lt me-1 mb-1">{{ $payment->payment_method_name }} {{ money_format_decimal($payment->amount) }}</span>
                            @endforeach
                        </td>
                        <td class="text-end fw-semibold {{ $sale->status === 'voided' ? 'text-body-secondary text-decoration-line-through' : '' }}">{{ money_format_decimal($sale->total) }}</td>
                        <td class="text-end">
                            @can('sales.void')
                                @if ($sale->status !== 'voided')
                                    <form method="POST" action="{{ route('sales.void', $sale) }}" data-confirm-void-sale data-refresh-url="{{ route('sales.cash-registers.show', $cashRegister) }}">
                                        @csrf
                                        <button class="btn btn-outline-danger btn-sm" type="submit">Anular</button>
                                    </form>
                                @else
                                    <span class="text-body-secondary">-</span>
                                @endif
                            @else
                                <span class="text-body-secondary">-</span>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td class="text-center text-body-secondary py-4" colspan="8">Sin ventas registradas.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </x-ui.table-card>
@endsection
