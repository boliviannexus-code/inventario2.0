@extends('layouts.admin')

@php($heading = $duplicate ? 'Duplicar variante' : ($new ? 'Agregar variante' : (request()->boolean('manage') ? 'Editar variante' : 'Editar producto')))
@section('title', $heading.' | Inventario POS')
@section('page-title', $heading)
@section('page-subtitle', $product->name)

@section('content')
    <x-ui.form-panel :action="route('products.update', $product)" method="PUT" enctype="multipart/form-data">
        @include('products._form')
    </x-ui.form-panel>
@endsection
