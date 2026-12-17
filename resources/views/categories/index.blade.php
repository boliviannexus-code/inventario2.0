@extends('layouts.admin')

@section('title', 'Categorías | Inventario POS')
@section('page-title', 'Categorías')
@section('page-subtitle', 'Administración de categorías y subcategorías')

@section('content')
    @if ($parent)
        <nav class="d-flex align-items-center gap-3 mb-3" aria-label="Navegación de categorías">
            <a class="btn btn-outline-secondary btn-sm" href="{{ route('categories.index', ['parent_id' => $parent->parent_id]) }}">
                <i class="ti ti-arrow-left me-1"></i> Volver a {{ $parent->parent?->name ?? 'categorías principales' }}
            </a>
            @if ($parent->parent_id)
                <a href="{{ route('categories.index') }}">Categorías principales</a>
            @endif
        </nav>
    @endif
    <x-ui.table-card :title="$parent ? 'Subcategorías de '.$parent->name : 'Categorías principales'" data-refresh-container>
        <x-slot:actions>
            @can('categories.create')
                <a
                    class="btn btn-primary btn-sm"
                    href="{{ route('categories.create', ['parent_id' => $parent?->id]) }}"
                    data-modal-url="{{ route('categories.create', ['parent_id' => $parent?->id]) }}"
                    data-modal-title="{{ $parent ? 'Nueva subcategoría' : 'Nueva categoría' }}"
                >
                    {{ $parent ? 'Nueva subcategoría' : 'Nueva categoría' }}
                </a>
            @endcan
        </x-slot:actions>

        <table
            class="table table-hover align-middle"
            data-datatable
            data-url="{{ route('datatables.categories', ['parent_id' => $parent?->id]) }}"
            data-order='[[1,"asc"]]'
            data-columns-id="categories-table-columns"
        >
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nombre</th>
                    <th>Subcategorías</th>
                    <th>Descripción</th>
                    <th>Estado</th>
                    <th>Creado</th>
                    <th class="text-end">Acciones</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
        <script type="application/json" id="categories-table-columns">
            [
                {"data":"id","name":"categories.id"},
                {"data":"name","name":"categories.name"},
                {"data":"subcategories","orderable":false,"searchable":false},
                {"data":"description","name":"categories.description","defaultContent":"-"},
                {"data":"active","name":"categories.active","orderable":false,"searchable":false},
                {"data":"created_at","name":"categories.created_at"},
                {"data":"actions","name":"actions","orderable":false,"searchable":false,"className":"text-end"}
            ]
        </script>
    </x-ui.table-card>
@endsection
