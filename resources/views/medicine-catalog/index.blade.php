@extends('layouts.admin')
@section('title', $title)
@section('page-title', $title)
@section('content')
<x-ui.table-card :title="$title">
    <x-slot:actions>
        @can("$catalog.create")
            <a class="btn btn-primary" href="{{ route("$catalog.create") }}">{{ $catalog === 'manufacturers' ? 'Nuevo laboratorio' : 'Nuevo registro' }}</a>
        @endcan
    </x-slot:actions>
    <table class="table table-hover align-middle" data-datatable data-url="{{ route("datatables.$catalog") }}" data-order='[[{{ $catalog === "product-types" ? 0 : 1 }},"asc"]]' data-columns-id="catalog-columns">
        <thead><tr><th>ID</th><th>Nombre</th>@if ($catalog === 'product-types')<th>Código</th><th>Controla existencias</th><th>Requiere lote</th><th>Requiere vencimiento</th>@elseif ($catalog === 'brands')<th>Logo</th><th>Descripción</th>@elseif ($catalog === 'manufacturers')<th>País</th><th>Sitio web</th>@endif<th>Estado</th><th>Acciones</th></tr></thead>
        <tbody></tbody>
    </table>
    <script type="application/json" id="catalog-columns">
        @if ($catalog === 'manufacturers')
        [{"data":"id","name":"manufacturers.id"},{"data":"name","name":"manufacturers.name"},
            {"data":"country_name","name":"countries.name"},
            {"data":"website","name":"manufacturers.website","defaultContent":"—"},
            {"data":"active","name":"manufacturers.active","searchable":false},
        @else
        [{"data":"id"},{"data":"name"},@if ($catalog === 'product-types')
            {"data":"code"},
            {"data":"tracks_inventory","searchable":false},
            {"data":"requires_batch","searchable":false},
            {"data":"requires_expiration","searchable":false},
            {"data":"active","searchable":false},
        @elseif ($catalog === 'brands')
            {"data":"logo","searchable":false,"orderable":false,"defaultContent":"—"},
            {"data":"description","defaultContent":"—"},
            {"data":"active","searchable":false},
        @else
            {"data":"is_active","searchable":false},
        @endif
        @endif
        {"data":"actions","orderable":false,"searchable":false}]
    </script>
</x-ui.table-card>
@endsection
