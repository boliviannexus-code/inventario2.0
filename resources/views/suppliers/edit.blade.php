@extends('layouts.admin')

@section('title', 'Editar distribuidor | Inventario POS')
@section('page-title', 'Editar distribuidor')
@section('page-subtitle', 'Actualizacion de datos de distribuidor')

@section('content')
    <x-ui.form-panel :action="route('suppliers.update', $supplier)" method="PUT">
        @include('suppliers._form')
    </x-ui.form-panel>
@endsection
