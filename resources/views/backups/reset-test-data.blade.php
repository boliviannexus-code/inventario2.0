@extends('layouts.admin')
@section('title', 'Restablecer datos de prueba | Inventario POS')
@section('page-title', 'Restablecer datos de prueba')
@section('page-subtitle', 'Limpieza de datos operativos por empresa')
@section('content')
<a href="{{ route('backups.index') }}" class="btn btn-outline-secondary mb-3">Volver a respaldos</a>
@if(session('error'))<div class="alert alert-danger" role="alert">{{ session('error') }}</div>@endif
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body">
    <h2 class="card-title">Eliminar datos de prueba</h2>
    <p>Se eliminarán los productos, variantes, precios, inventario y movimientos de la empresa seleccionada, además de sus compras, pagos, ventas, cajas y gastos de caja. Esta acción no distingue datos reales de datos de prueba.</p>
    <p>Se conservarán los usuarios, empresas, sucursales, almacenes y catálogos de configuración. Antes de eliminar se creará un respaldo de la base de datos; las imágenes y archivos no están incluidos en ese respaldo.</p>
    <form method="POST" action="{{ route('backups.reset-test-data.store') }}">
        @csrf
        <label class="form-label" for="company_id">Empresa</label>
        <select class="form-select mb-3" id="company_id" name="company_id" required>
            <option value="">Selecciona una empresa</option>
            @foreach($companies as $company)<option value="{{ $company->id }}" @selected(old('company_id') == $company->id)>{{ $company->name }}</option>@endforeach
        </select>
        <label class="form-label" for="confirmation">Escribe RESTABLECER para confirmar</label>
        <input class="form-control mb-3" id="confirmation" name="confirmation" autocomplete="off" required>
        <label class="form-label" for="password">Tu contraseña</label>
        <input class="form-control mb-3" id="password" name="password" type="password" autocomplete="current-password" required>
        <button class="btn btn-danger" type="submit">Restablecer datos de la empresa</button>
    </form>
</div></div>
@endsection
