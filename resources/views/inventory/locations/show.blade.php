@extends('layouts.admin')

@section('title', 'Ubicaciones | Inventario POS')
@section('page-title', 'Ubicaciones')
@section('page-subtitle', 'Espacios de almacenamiento por almacén')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <a class="btn btn-outline-secondary btn-sm" href="{{ route('inventory.locations.index') }}">
            <i class="ti ti-arrow-left me-1"></i> Volver a almacenes
        </a>
        @can('inventory.movements')
            <button class="btn btn-primary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#location-form"
                aria-expanded="{{ $errors->any() ? 'true' : 'false' }}" aria-controls="location-form">
                <i class="ti ti-plus me-1"></i> Nueva ubicación
            </button>
        @endcan
    </div>

    @can('inventory.movements')
        <div id="location-form" class="collapse {{ $errors->any() ? 'show' : '' }}">
            <x-ui.card title="Nueva ubicación" class="mb-3">
                <form class="card-body" method="POST" action="{{ route('inventory.locations.store', $warehouse) }}">
                    @csrf
                    <div class="row g-3">
                        @include('inventory.locations.fields')
                        <div class="col-12">
                            <label for="detail" class="form-label">Detalle (opcional)</label>
                            <textarea id="detail" name="detail" rows="2" maxlength="2000" placeholder="Ej. Pasillo 2, junto a la entrada"
                                class="form-control @error('detail') is-invalid @enderror">{{ old('detail') }}</textarea>
                            @error('detail') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>
                    <div class="d-flex justify-content-end gap-2 mt-3">
                        <button type="button" class="btn btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#location-form">Cancelar</button>
                        <button class="btn btn-primary" type="submit">Guardar ubicación</button>
                    </div>
                </form>
            </x-ui.card>
        </div>
    @endcan

    <x-ui.table-card :title="$warehouse->name.' · '.$warehouse->code">
        <div class="px-3 py-2 text-muted">{{ $warehouse->company?->name ?? 'Sin empresa' }} · {{ $warehouse->branch->name }}</div>
        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th>Nombre</th>
                    <th class="text-center">Niveles</th>
                    <th>Detalle</th>
                    @can('inventory.movements')
                        <th class="text-end">Acciones</th>
                    @endcan
                </tr>
            </thead>
            <tbody>
                @forelse ($locations as $location)
                    <tr>
                        <td class="text-wrap text-break">{{ $location->name }}</td>
                        <td class="text-center">{{ $location->levels }}</td>
                        <td class="text-wrap text-break">{{ $location->detail ?? '—' }}</td>
                        @can('inventory.movements')
                            <td class="text-end">
                                <a class="btn btn-outline-primary btn-sm" href="{{ route('inventory.locations.edit', [$warehouse, $location]) }}">Editar</a>
                            </td>
                        @endcan
                    </tr>
                @empty
                    <x-ui.empty-row :colspan="auth()->user()->can('inventory.movements') ? 4 : 3" message="Este almacén aún no tiene ubicaciones." />
                @endforelse
            </tbody>
        </table>
        <x-slot:footer>{{ $locations->links() }}</x-slot:footer>
    </x-ui.table-card>
@endsection
