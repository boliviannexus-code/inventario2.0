<a class="btn btn-outline-primary btn-sm text-nowrap"
   href="{{ route('categories.index', ['parent_id' => $category->id]) }}"
   aria-label="Ver subcategorías de {{ $category->name }} ({{ $category->children_count }})">
    <i class="ti ti-folder-open me-1"></i> Subcategorías ({{ $category->children_count }})
</a>
