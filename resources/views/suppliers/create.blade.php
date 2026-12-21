@extends('layouts.admin')

@section('title', 'Nuevo distribuidor | Inventario POS')
@section('page-title', 'Nuevo distribuidor')
@section('page-subtitle', 'Registro administrativo de distribuidores')

@section('content')
    <x-ui.form-panel :action="route('suppliers.store')">
        @include('suppliers._form', ['supplier' => null])
    </x-ui.form-panel>
@endsection
