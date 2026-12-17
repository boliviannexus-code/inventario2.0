@extends('layouts.admin')

@section('title', 'Editar estante | Inventario POS')
@section('page-title', 'Editar estante')

@section('content')
    <x-ui.card :title="$warehouse->name.' · '.$warehouse->code">
        <form class="card-body" method="POST" action="{{ route('inventory.locations.update', [$warehouse, $location]) }}">
            @csrf
            @method('PUT')
            <div class="row g-3">
                @include('inventory.locations.fields')
            </div>
            <div class="d-flex justify-content-end gap-2 mt-3">
                <a class="btn btn-outline-secondary" href="{{ route('inventory.locations.show', $warehouse) }}">Cancelar</a>
                <button class="btn btn-primary" type="submit">Guardar cambios</button>
            </div>
        </form>
    </x-ui.card>
@endsection
