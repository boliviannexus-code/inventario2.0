@extends('layouts.admin')
@section('title', 'Cuenta '.$purchase->reference.' | Inventario POS')
@section('page-title', 'Cuenta del ingreso '.$purchase->reference)
@section('content')
@if ($errors->any())<div class="alert alert-danger">{{ implode(' · ', $errors->all()) }}</div>@endif
<div class="card mb-3"><div class="card-body">
    <h3>{{ $purchase->originLabel() }}</h3>
    <div class="d-flex gap-4 flex-wrap"><span>Total: <strong>Bs {{ money_format_decimal($purchase->total) }}</strong></span><span>Pagado: <strong>Bs {{ money_format_decimal($purchase->paidAmount()) }}</strong></span><span>Saldo: <strong>{{ $purchase->payment_condition ? 'Bs '.money_format_decimal($purchase->paymentBalance()) : 'Desconocido' }}</strong></span><span>Estado: <strong>{{ $purchase->paymentStatus() }}</strong></span></div>
    <div class="mt-2">Fecha del ingreso: {{ $purchase->purchase_date?->format('d/m/Y') }} · Condición: {{ match($purchase->payment_condition) {'cash' => 'Contado', 'credit' => 'Crédito', default => 'Sin clasificar'} }} · Vencimiento: {{ $purchase->payment_due_date?->format('d/m/Y') ?? '—' }}</div>
    @can('purchases.view')<a href="{{ route('purchases.show', $purchase) }}">Ver ingreso</a>@endcan
</div></div>
@can('accounts-payable.pay')
@if (! $purchase->payment_condition)
<div class="card mb-3"><div class="card-body"><h3>Clasificar compra anterior</h3><p>Registra la condición y luego agrega los pagos conocidos con sus fechas reales.</p>
<form method="POST" action="{{ route('accounts-payable.classify', $purchase) }}" class="row g-2 align-items-end">@csrf
<label class="col-md-3">Condición<select class="form-select" name="payment_condition" required><option value="cash">Contado</option><option value="credit">Crédito</option></select></label>
<label class="col-md-3">Vencimiento si es crédito<input class="form-control" type="date" name="payment_due_date"></label><div class="col-md-3"><button class="btn btn-primary">Guardar condición</button></div></form></div></div>
@elseif (bccomp($purchase->paymentBalance(), '0', 2) > 0)
<div class="card mb-3"><div class="card-body"><h3>Registrar pago</h3><form method="POST" action="{{ route('accounts-payable.pay', $purchase) }}" class="row g-2 align-items-end">@csrf
<label class="col-md-2">Monto Bs<input class="form-control" name="amount" type="number" min="0.01" max="{{ $purchase->paymentBalance() }}" step="0.01" required></label>
<label class="col-md-2">Fecha<input class="form-control" name="paid_on" type="date" value="{{ today('America/La_Paz')->toDateString() }}" required></label>
<label class="col-md-3">Método de pago<input class="form-control" name="method" maxlength="255" required></label>
<label class="col-md-3">Referencia (opcional)<input class="form-control" name="reference" maxlength="255"></label>
<div class="col-md-2"><button class="btn btn-primary">Registrar</button></div></form><small class="text-secondary">Este pago no modifica caja.</small></div></div>
@endif
@endcan
<div class="card"><div class="card-header"><h3 class="card-title">Historial de pagos</h3></div><div class="table-responsive"><table class="table table-vcenter"><thead><tr><th>Fecha</th><th>Monto</th><th>Método</th><th>Referencia</th><th>Responsable</th><th>Estado</th><th></th></tr></thead><tbody>
@forelse ($purchase->payments as $payment)<tr><td>{{ $payment->paid_on?->format('d/m/Y') }}</td><td>Bs {{ money_format_decimal($payment->amount) }}</td><td>{{ $payment->method }}</td><td>{{ $payment->reference ?: '—' }}</td><td>{{ $payment->user?->name }}</td><td>@if($payment->voided_at) Anulado · {{ $payment->void_reason }} · {{ $payment->voidedBy?->name }} @else Vigente @endif</td><td>
@can('accounts-payable.void') @if(! $payment->voided_at)<form method="POST" action="{{ route('accounts-payable.void', [$purchase, $payment]) }}" class="d-flex gap-1">@csrf<input name="void_reason" class="form-control form-control-sm" placeholder="Motivo de anulación" required maxlength="1000"><button class="btn btn-sm btn-outline-danger">Anular</button></form>@endif @endcan
</td></tr>@empty<tr><td colspan="7" class="text-center text-secondary">Sin pagos registrados.</td></tr>@endforelse
</tbody></table></div><div class="card-footer"><a class="btn btn-outline-secondary" href="{{ route('accounts-payable.index') }}">Volver a cuentas</a></div></div>
@endsection
