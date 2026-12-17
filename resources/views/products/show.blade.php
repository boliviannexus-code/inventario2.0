@extends('layouts.admin')

@section('title', 'Detalle producto | Inventario POS')
@section('page-title', 'Detalle producto')
@section('page-subtitle', 'Consulta de informacion del producto')

@section('content')
    <x-ui.card title="Informacion del producto">
        <div class="card-body">
            @include('products.partials.show')
        </div>

        <x-slot:footer>
            <a class="btn btn-outline-secondary" href="{{ route('products.index') }}">Volver</a>
        </x-slot:footer>
    </x-ui.card>
@endsection
