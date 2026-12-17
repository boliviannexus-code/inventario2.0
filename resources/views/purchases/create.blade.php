@extends('layouts.admin')
@section('title', 'Ingreso de mercadería | Inventario POS')
@section('page-title', $draft ? 'Editar borrador' : 'Ingreso de mercadería')
@section('content')
@php
    $initial = $draft?->details->map(function($line){
        return ['product_id'=>$line->product_id,'presentation_id'=>$line->presentation_id,'package_quantity'=>$line->package_quantity,'unit_price'=>$line->unit_price,'batch_number'=>$line->batch_number,'expires_on'=>$line->month_only ? substr($line->expires_on,0,7) : $line->expires_on,'warehouse_location_id'=>$line->warehouse_location_id];
    })->all() ?? (request('product_id') ? [request()->only('product_id','presentation_id')] : []);
@endphp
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
<label class="col-md-5">Proveedor<select class="form-select" name="supplier_id" data-selected="{{ old('supplier_id',$draft?->supplier_id) }}" ><option value="">Seleccionar proveedor</option>
</select>
@can('suppliers.create')<a href="{{ route('suppliers.create') }}" target="_blank" rel="noopener" id="new-supplier">Nuevo proveedor ↗</a>@endcan
</label>
<label class="col-md-7">Observaciones o motivo del ajuste<input class="form-control" name="notes" value="{{ old('notes',$draft?->notes) }}"></label>
</div></div>
<div class="card">
<div class="card-body d-flex gap-2 flex-wrap align-items-center">
<div class="flex-fill"><select id="entry-search" aria-label="Agregar producto"></select></div>
@can('products.create')<a class="btn btn-outline-primary" target="_blank" rel="noopener" id="new-product" href="{{ route('products.create') }}">Nuevo producto ↗</a>@endcan
</div>
<div class="px-3 text-danger" role="alert" id="entry-error"></div>
<div class="table-responsive"><table class="table table-vcenter table-sm">
<thead><tr><th>Producto</th><th>Unidad de compra</th><th>Cantidad</th><th>Costo (Bs)</th><th data-batch>Lote</th><th data-expiry>Vence</th><th>Ubicación</th><th>Subtotal</th><th></th></tr></thead>
<tbody></tbody></table></div>
<div class="card-footer d-flex gap-2 align-items-center flex-wrap">
<strong class="me-auto">Total Bs <output id="entry-total">0.00</output></strong>
<a class="btn" href="{{ route('purchases.index') }}">Cancelar</a>
<button class="btn btn-outline-primary" name="action" value="draft" formnovalidate>Guardar borrador</button>
<button class="btn btn-primary" name="action" value="confirm">Confirmar ingreso</button>
</div></div>
</form>
<template id="entry-row">
<tr>
<td><strong></strong><div class="small text-secondary"></div><input type="hidden" data-field="product_id"></td>
<td><select style="min-width:9rem" data-field="presentation_id" required></select><small></small></td>
<td><input style="width:5rem" data-field="package_quantity" type="number" min="1" required></td>
<td><input style="width:7rem" data-field="unit_price" type="number" min="0" step=".01" required></td>
<td data-batch><input style="width:7rem" data-field="batch_number" maxlength="255"></td>
<td data-expiry>
    <input type="date" style="width:11rem" data-field="expires_on" aria-label="Vencimiento">
    <small class="d-block text-warning" aria-live="polite"></small>
    <label class="small text-nowrap"><input type="checkbox" data-month-only> Solo mes y año</label>
</td>
<td><select style="min-width:7rem" data-field="warehouse_location_id"></select></td>
<td class="text-end"><output></output></td>
<td><button type="button" class="btn btn-sm btn-outline-primary">Agregar otro lote</button>
<button type="button" class="btn btn-sm btn-outline-danger" aria-label="Eliminar línea">×</button></td>
</tr>
</template>
@if($draft)
<form class="mt-3" method="POST" action="{{ route('purchases.destroy',$draft) }}" onsubmit="return confirm('¿Eliminar el borrador?')">@csrf @method('DELETE')<button class="btn btn-outline-danger">Eliminar borrador</button></form>
@endif
@endsection
