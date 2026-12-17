@extends('layouts.admin')

@section('title', 'Ubicaciones | Inventario POS')
@section('page-title', 'Ubicaciones')
@section('page-subtitle', 'Selecciona un almacén para consultar sus ubicaciones.')

@section('content')
    <x-ui.table-card title="Almacenes disponibles">
        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th>Código</th>
                    <th>Almacén</th>
                    <th>Empresa</th>
                    <th>Sucursal</th>
                    <th class="text-center">Ubicaciones</th>
                    <th class="text-end">Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($warehouses as $warehouse)
                    <tr>
                        <td><span class="badge text-bg-light">{{ $warehouse->code }}</span></td>
                        <td>{{ $warehouse->name }}</td>
                        <td>{{ $warehouse->company?->name ?? 'Sin empresa' }}</td>
                        <td>{{ $warehouse->branch->name }}</td>
                        <td class="text-center">{{ $warehouse->locations_count }}</td>
                        <td class="text-end">
                            <a class="btn btn-outline-primary btn-sm" href="{{ route('inventory.locations.show', $warehouse) }}">
                                Ver ubicaciones
                            </a>
                        </td>
                    </tr>
                @empty
                    <x-ui.empty-row colspan="6" message="No hay almacenes activos disponibles." />
                @endforelse
            </tbody>
        </table>
        <x-slot:footer>{{ $warehouses->links() }}</x-slot:footer>
    </x-ui.table-card>
@endsection
