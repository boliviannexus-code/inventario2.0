@extends('layouts.admin')
@section('title', 'Cuentas por pagar | Inventario POS')
@section('page-title', 'Cuentas por pagar')
@section('page-subtitle', 'Distribuidores y laboratorios')
@section('content')
<div class="card mb-3"><div class="card-body">
<form method="GET" class="row g-2 align-items-end">
    <label class="col-md-5">Buscar distribuidor o laboratorio<input class="form-control" name="search" value="{{ $filters['search'] ?? '' }}"></label>
    <label class="col-md-3">Estado<select class="form-select" name="status">@foreach(['all'=>'Todos', 'unknown'=>'Sin información de pago', 'pending'=>'Pendiente', 'partial'=>'Pago parcial', 'overdue'=>'Vencido', 'paid'=>'Pagado'] as $value => $label)<option value="{{ $value }}" @selected(($filters['status'] ?? 'all') === $value)>{{ $label }}</option>@endforeach</select></label>
    <div class="col-md-4"><button class="btn btn-primary">Buscar</button> <a class="btn btn-outline-secondary" href="{{ route('accounts-payable.index') }}">Limpiar</a></div>
</form></div></div>
@forelse ($groups as $group)
<div class="card mb-3"><div class="card-header"><h3 class="card-title">{{ $group['name'] }}</h3></div><div class="card-body">
    <div class="d-flex gap-4 flex-wrap mb-3"><span>Comprado: <strong>Bs {{ money_format_decimal($group['total']) }}</strong></span><span>Pagado: <strong>Bs {{ money_format_decimal($group['paid']) }}</strong></span><span>Saldo conocido: <strong>Bs {{ money_format_decimal($group['balance']) }}</strong></span></div>
    <div class="table-responsive"><table class="table table-vcenter"><thead><tr><th>Ingreso</th><th>Fecha</th><th>Vencimiento</th><th>Estado</th><th>Total</th><th>Saldo</th><th></th></tr></thead><tbody>
    @foreach ($group['items'] as $purchase)<tr><td>{{ $purchase->reference }}<div class="text-secondary">{{ $purchase->document }}</div></td><td>{{ $purchase->purchase_date?->format('d/m/Y') }}</td><td>{{ $purchase->payment_due_date?->format('d/m/Y') ?? '—' }}</td><td>{{ $purchase->paymentStatus() }}</td><td>Bs {{ money_format_decimal($purchase->total) }}</td><td>{{ $purchase->payment_condition ? 'Bs '.money_format_decimal($purchase->paymentBalance()) : 'Desconocido' }}</td><td><a class="btn btn-sm btn-outline-primary" href="{{ route('accounts-payable.show', $purchase) }}">Ver cuenta</a></td></tr>@endforeach
    </tbody></table></div>
</div></div>
@empty
<div class="alert alert-info">No hay compras que coincidan con los filtros.</div>
@endforelse
@endsection
