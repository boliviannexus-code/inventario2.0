@extends('layouts.admin')
@section('title','Vencimientos')
@section('page-title','Vencimientos por lote')
@section('content')
<form class="card card-body mb-3"><div class="row g-2 align-items-end">
@foreach(['product'=>'Producto','lot'=>'Lote','date'=>'Fecha de vencimiento'] as $key=>$label)
<label class="col-md-3">{{ $label }}<input type="{{ $key==='date'?'date':'text' }}" class="form-control" name="{{ $key }}" value="{{ request($key) }}"></label>
@endforeach
<label class="col-md-3">Sucursal<select class="form-select" name="branch"><option value="">Todas</option>
@foreach($warehouses->unique('branch_id') as $w)<option value="{{ $w->branch_id }}" @selected(request('branch')==$w->branch_id)>{{ $w->branch?->name }}</option>@endforeach
</select></label>
<label class="col-md-4">Ubicación<select class="form-select" name="location"><option value="">Todas</option><option value="0" @selected(request('location')==='0')>General</option>
@foreach($warehouses as $w) @foreach($w->locations as $l)<option value="{{ $l->id }}" @selected(request('location')==$l->id)>{{ $w->name }} · {{ $l->name }}</option>@endforeach @endforeach
</select></label>
<label class="col-md-3">Estado<select class="form-select" name="state">
@foreach(['soon'=>'Próximos a vencer','expired'=>'Vencidos','all'=>'Todos'] as $k=>$v)<option value="{{ $k }}" @selected($state===$k)>{{ $v }}</option>@endforeach
</select></label>
<label class="col-md-3">Plazo<select class="form-select" name="days">@foreach([30,60,90] as $days)<option @selected(request('days',90)==$days) value="{{ $days }}">{{ $days }} días</option>@endforeach</select></label>
<div class="col-md-2"><button class="btn btn-primary">Filtrar</button></div>
</div></form>
<div class="card table-responsive"><table class="table">
<thead><tr><th>Producto</th><th>Lote</th><th>Vencimiento</th><th>Sucursal / almacén</th><th>Ubicación</th><th>Unidades base</th><th>Estado</th></tr></thead>
<tbody>@forelse($stock as $row)
<tr><td>{{ $row->product?->name }} · {{ $row->variant?->name }} / {{ $row->presentation?->name }}</td><td>{{ $row->batch->number ?? '—' }}</td><td>{{ $row->batch->expiryLabel() }}</td><td>{{ $row->warehouse?->branch?->name }} · {{ $row->warehouse?->name }}</td><td>{{ $row->location?->name ?? 'General' }}</td><td>{{ (int)$row->quantity }}</td>
<td>@if($row->batch->expires_on < $today->toDateString())<span class="text-danger">Vencido</span>@elseif($row->batch->expires_on <= $until->toDateString())<span class="text-warning">Próximo a vencer</span>@else Vigente @endif</td></tr>
@empty<tr><td colspan="7">Sin existencias para estos filtros.</td></tr>@endforelse</tbody></table>{{ $stock->links() }}</div>
@endsection
