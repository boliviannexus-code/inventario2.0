@extends('layouts.admin')
@section('title', 'Ingreso de mercadería | Inventario POS')
@section('page-title', $draft ? 'Editar borrador' : 'Ingreso de mercadería')
@section('content')
@php
    $initial = $draft?->details->map(function($line){
        return ['product_id'=>$line->product_id,'presentation_id'=>$line->presentation_id,'package_quantity'=>$line->package_quantity ?: '', 'unit_price'=>$line->base_cost === null || $line->cost_by_total ? '' : $line->unit_price,
            'line_total'=>$line->cost_by_total ? $line->subtotal : null,'batch_number'=>$line->batch_number,'expires_on'=>$line->month_only ? substr($line->expires_on,0,7) : $line->expires_on,'warehouse_location_id'=>$line->warehouse_location_id,'location_level'=>$line->location_level];
    })->all() ?? (request('product_id') ? [request()->only('product_id','presentation_id')] : []);
@endphp
@if($pendingDrafts->isNotEmpty())
<details class="card mb-3 p-3">
    <summary class="fw-semibold">Mis borradores ({{ $pendingDrafts->count() }})</summary>
    @foreach($pendingDrafts as $pending)
        <div class="d-flex align-items-center flex-wrap gap-2 border-top mt-2 pt-2">
            <span class="me-auto">{{ $pending->reference }} · {{ $pending->entryLabel() }} · {{ $pending->warehouse->name }} · {{ $pending->purchase_date->format('d/m/Y') }}</span>
            <a class="btn btn-sm btn-outline-primary" href="{{ route('purchases.edit', $pending) }}">Continuar registro</a>
        </div>
    @endforeach
</details>
@endif
@if($errors->any())<div class="alert alert-danger">{{ implode(' · ', $errors->all()) }}</div>@endif
<form method="POST" action="{{ route('purchases.store') }}" id="entry" data-catalog="{{ route('purchases.catalog') }}" data-today="{{ today('America/La_Paz')->toDateString() }}" data-lines="{{ json_encode(old('items',$initial)) }}">
@csrf
<input type="hidden" name="entry_key" value="{{ old('entry_key',$draft?->entry_key ?? Str::uuid()) }}">
<div class="card mb-3"><div class="card-body row g-2">
<label class="col-md-3">Tipo de ingreso
<select name="entry_type" class="form-select" required disabled>
@foreach(['purchase'=>'Nueva compra','initial'=>'Inventario inicial','adjustment'=>'Ajuste positivo'] as $key=>$label)
<option value="{{ $key }}" @selected(old('entry_type',$draft?->entry_type)===$key)>{{ $label }}</option>
@endforeach
</select>
<small id="initial-hint" class="text-secondary" hidden>El inventario inicial solo está disponible antes del primer movimiento del almacén.</small></label>
<label class="col-md-2">Fecha de ingreso<input class="form-control" name="purchase_date" type="date" required value="{{ old('purchase_date',$draft?->purchase_date?->toDateString() ?? today('America/La_Paz')->toDateString()) }}"></label>
<label class="col-md-4">Sucursal y almacén
<select class="form-select" name="warehouse_id" required>
@foreach($warehouses as $w)
<option value="{{ $w->id }}" @selected(old('warehouse_id',$selected)==$w->id) @disabled($draft && $draft->warehouse_id!==$w->id)>{{ $w->branch?->name }} · {{ $w->name }}</option>
@endforeach
</select></label>
<label class="col-md-3">Documento<input class="form-control" name="document" maxlength="255" value="{{ old('document',$draft?->document) }}"></label>
<div class="col-md-5">
    <label for="entry-origin">Laboratorio o distribuidor</label>
    <select class="form-select" id="entry-origin" name="origin" data-selected="{{ old('origin', $draft?->originKey()) }}">
        <option value="">Seleccionar laboratorio o distribuidor</option>
    </select>
    <div class="d-flex flex-wrap gap-3 mt-1">
        @can('manufacturers.create')<a href="{{ route('manufacturers.create') }}" target="_blank" rel="noopener" id="new-manufacturer">Nuevo laboratorio ↗</a>@endcan
        @can('suppliers.create')<a href="{{ route('suppliers.create') }}" target="_blank" rel="noopener" id="new-supplier">Nuevo distribuidor ↗</a>@endcan
    </div>
</div>
<label class="col-md-7">Observaciones o motivo del ajuste<input class="form-control" name="notes" value="{{ old('notes',$draft?->notes) }}"></label>
</div></div>
<div class="card mb-3" id="entry-payment"><div class="card-body row g-2">
    <label class="col-md-3">Condición de pago<select class="form-select" name="payment_condition"><option value="cash" @selected(old('payment_condition', $draft?->payment_condition ?? 'cash') === 'cash')>Contado</option><option value="credit" @selected(old('payment_condition', $draft?->payment_condition) === 'credit')>Crédito</option></select></label>
    <label class="col-md-3" id="entry-due">Vencimiento del crédito<input class="form-control" type="date" name="payment_due_date" value="{{ old('payment_due_date', $draft?->payment_due_date?->toDateString()) }}"></label>
    <label class="col-md-3" id="entry-initial">Abono inicial Bs<input class="form-control" type="number" min="0" step="0.01" name="initial_payment" value="{{ old('initial_payment', $draft?->draft_initial_payment ?? 0) }}"></label>
    <label class="col-md-3">Método del pago inicial<input class="form-control" name="initial_payment_method" maxlength="255" value="{{ old('initial_payment_method', $draft?->draft_payment_method ?? 'Efectivo') }}"></label>
</div><div class="card-footer text-secondary">Los pagos se registran independientemente de caja.</div></div>
<div class="card">
<section class="entry-product-picker m-3 p-3 rounded-3" aria-label="Productos del ingreso">
    <div class="d-flex flex-column flex-md-row gap-2 align-items-md-center">
        <button type="button" class="btn btn-primary btn-lg fw-bold" id="entry-add-product" aria-controls="entry-search-ts-dropdown" disabled>
            <i class="ti ti-plus me-2" aria-hidden="true"></i>Agregar producto
        </button>
        <div class="flex-fill entry-product-search">
            <select id="entry-search" aria-label="Buscar producto en el catálogo" aria-describedby="entry-catalog-info"></select>
        </div>
    </div>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2">
        <div class="small text-secondary" id="entry-catalog-info" role="status"></div>
        @can('products.create')
            <a target="_blank" rel="noopener" id="new-product" href="{{ route('products.create') }}">
                Crear producto en el catálogo <i class="ti ti-external-link" aria-hidden="true"></i>
            </a>
        @endcan
    </div>
</section>
<div class="px-3 text-danger" role="alert" id="entry-error"></div>
<div class="px-3 pb-3 d-grid gap-3" id="entry-lines"></div>
<p class="text-secondary text-center px-3" id="entry-empty">Selecciona una presentación en el buscador para agregarla al ingreso.</p>
<div class="card-footer d-flex gap-2 align-items-center flex-wrap">
<strong class="me-auto">Total Bs <output id="entry-total">0.00</output></strong>
<a class="btn" href="{{ route('purchases.index') }}">Cancelar</a>
<button class="btn btn-outline-primary" name="action" value="draft" formnovalidate>Guardar borrador</button>
<button class="btn btn-primary" name="action" value="confirm">Confirmar ingreso</button>
</div></div>
</form>
<dialog id="entry-review" class="border-0 rounded shadow p-0" style="width:34rem;max-width:94vw;margin:auto" aria-labelledby="review-title" aria-describedby="review-summary">
    <div class="p-4">
        <h2 id="review-title" class="h3"></h2>
        <p id="review-summary" class="mb-2"></p>
        <ul id="review-issues" class="mb-3 overflow-auto" style="max-height:32vh"></ul>
        <p id="review-hint" class="small text-secondary mb-0"></p>
    </div>
    <div class="d-flex flex-wrap justify-content-end gap-2 border-top p-3">
        <button type="button" class="btn" data-review-edit>Volver</button>
        <button type="button" class="btn btn-outline-primary" data-review-draft>Guardar y continuar más tarde</button>
        <button type="button" class="btn btn-primary" data-review-confirm>Confirmar ingreso</button>
    </div>
</dialog>
@include('purchases.partials.entry-card')
@if($draft)
<form class="mt-3" method="POST" action="{{ route('purchases.destroy',$draft) }}" onsubmit="return confirm('¿Eliminar el borrador?')">@csrf @method('DELETE')<button class="btn btn-outline-danger">Eliminar borrador</button></form>
@endif
@endsection
