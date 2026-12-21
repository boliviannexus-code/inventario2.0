@extends('layouts.admin')

@section('title', 'Detalle distribuidor | Inventario POS')
@section('page-title', 'Detalle distribuidor')
@section('page-subtitle', 'Consulta de informacion del distribuidor')

@section('content')
    <x-ui.card title="Informacion del distribuidor">
        <div class="card-body">
            @include('suppliers.partials.show')
        </div>

        <x-slot:footer>
            <a class="btn btn-outline-secondary" href="{{ route('suppliers.index') }}">Volver</a>
        </x-slot:footer>
    </x-ui.card>
@endsection
