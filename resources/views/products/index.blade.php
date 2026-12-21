@extends('layouts.admin')

@section('title', 'Productos | Inventario POS')
@section('page-title', 'Productos')
@section('page-subtitle', 'Catalogo comercial para inventario y POS')

@section('content')
    <x-ui.table-card title="Listado de productos" data-refresh-container>
        <x-slot:actions>
            @can('products.update')
                <a class="btn btn-outline-primary btn-sm" href="{{ route('prices.index') }}">Gestionar precios</a>
            @endcan
            @can('products.create')
                <a
                    class="btn btn-primary btn-sm"
                    href="{{ route('products.create') }}"
                >
                    Nuevo producto
                </a>
            @endcan
        </x-slot:actions>

        <table
            class="table table-hover align-middle"
            data-datatable
            data-url="{{ route('datatables.products') }}"
            data-order='[[0,"desc"]]'
            data-columns-id="products-table-columns"
        >
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Imagen</th>
                    <th>Producto</th>
                    <th>LINAME</th>
                    <th>Marca</th>
                    <th>Laboratorio</th>
                    <th>Tipo</th>
                    <th>Categoría</th>
                    <th>Estado</th>
                    <th class="text-end">Acciones</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
        <script type="application/json" id="products-table-columns">
            [
                {"data":"id","name":"products.id"},
                {"data":"image","name":"image","orderable":false,"searchable":false},
                {"data":"name","name":"products.name"},
                {"data":"liname","name":"liname","orderable":false,"defaultContent":"—"},
                {"data":"brand_name","name":"brands.name","defaultContent":"—"},
                {"data":"manufacturer_name","name":"manufacturers.name","defaultContent":"—"},
                {"data":"type_name","name":"product_types.name","defaultContent":"-"},
                {"data":"category_name","name":"categories.name","defaultContent":"-"},
                {"data":"active","name":"products.active","orderable":false,"searchable":false},
                {"data":"actions","name":"actions","orderable":false,"searchable":false,"className":"text-end"}
            ]
        </script>
    </x-ui.table-card>
@endsection
