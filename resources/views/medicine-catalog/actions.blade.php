<div class="d-flex gap-2">
    <a class="btn btn-sm btn-outline-primary" href="{{ route("$catalog.show",$entry) }}">Ver</a>
    @if(!($entry instanceof \App\Models\Manufacturer && $entry->isGeneric()))
    @can("$catalog.update")
        <a class="btn btn-sm btn-outline-secondary" href="{{ route("$catalog.edit",$entry) }}">Editar</a>
    @endcan
    @unless ($catalog === 'product-types' && isset(\App\Models\ProductType::DEFAULTS[$entry->code]))
    @can("$catalog.delete")
        <form method="post" action="{{ route("$catalog.destroy",$entry) }}" onsubmit="return confirm('¿Eliminar este registro?')">
            @csrf
            @method('DELETE')
            <button class="btn btn-sm btn-outline-danger">Eliminar</button>
        </form>
    @endcan
    @endunless
    @endif
</div>
