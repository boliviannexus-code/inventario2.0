<?php

namespace App\Services;

use App\Models\Category;
use App\Repositories\CategoryRepository;
use App\Support\CompanyContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;

class CategoryService
{
    public function __construct(
        private readonly CategoryRepository $categories
    ) {}

    public function paginate(int $perPage = 15): LengthAwarePaginator
    {
        return $this->categories->paginate($perPage);
    }

    public function active(): Collection
    {
        return $this->categories->active();
    }

    public function selectedParent(\Illuminate\Http\Request $request): ?Category
    {
        $id = $request->validate(['parent_id' => ['nullable', 'integer', 'min:1']])['parent_id'] ?? null;

        return $id === null ? null : CompanyContext::scope(Category::query())->findOrFail($id);
    }

    public function parents(?Category $category = null): Collection
    {
        $all = Category::where('company_id', $category?->company_id ?? CompanyContext::id())
            ->with('parent:id,name')->orderBy('name')->get();
        if (! $category) {
            return $all;
        }
        $children = $all->groupBy('parent_id');
        $excluded = [];
        $queue = [$category->id];
        while ($queue) {
            $id = array_pop($queue);
            if (isset($excluded[$id])) {
                continue;
            }
            $excluded[$id] = true;
            foreach ($children->get($id, []) as $child) {
                $queue[] = $child->id;
            }
        }

        return $all->reject(fn ($item) => isset($excluded[$item->id]));
    }

    public function create(array $data): Category
    {
        $category = $this->categories->create(CompanyContext::applyToData($this->normalize($data, true)));

        Log::info('Category created', ['category_id' => $category->id]);

        return $category;
    }

    public function update(Category $category, array $data): Category
    {
        $category = $this->categories->update($category, CompanyContext::applyToData($this->normalize($data)));

        Log::info('Category updated', ['category_id' => $category->id]);

        return $category;
    }

    public function delete(Category $category): bool
    {
        abort_if($category->children()->exists(), 422, 'Reasigne las subcategorías antes de eliminar esta categoría.');
        abort_if($category->products()->exists(), 422, 'Reasigne los productos antes de eliminar esta categoría.');
        $deleted = $this->categories->delete($category);

        Log::warning('Category deleted', ['category_id' => $category->id]);

        return $deleted;
    }

    private function normalize(array $data, ?bool $defaultActive = null): array
    {
        if (array_key_exists('active', $data)) {
            $data['active'] = (bool) $data['active'];
        } elseif ($defaultActive !== null) {
            $data['active'] = $defaultActive;
        }

        return $data;
    }
}
