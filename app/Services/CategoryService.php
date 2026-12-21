<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductType;
use App\Repositories\CategoryRepository;
use App\Support\CompanyContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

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

    public function selectedParent(Request $request): ?Category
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

    public function productOptions(?int $company): array
    {
        $all = Category::where('company_id', $company)->where('active', true)->orderBy('name')
            ->with('productTypes:id')->get()->keyBy('id');
        $options = [];
        foreach ($all as $category) {
            $root = $category;
            $path = [];
            while ($root->parent_id) {
                array_unshift($path, $root->name);
                $root = $all->get($root->parent_id);
                if (! $root) {
                    continue 2;
                }
            }
            $options[$category->id] = [
                'value' => (string) $category->id,
                'text' => $path ? implode(' › ', $path) : $category->name,
                'name' => $category->name,
                'parent' => $path ? (string) $root->id : null,
                'types' => $path ? [] : $root->productTypes->modelKeys(),
            ];
        }

        return $options;
    }

    public function types(?Category $category = null): Collection
    {
        return ProductType::where('company_id', $category?->company_id ?? CompanyContext::id())->orderBy('name')->get();
    }

    public function create(array $data): Category
    {
        return $this->save(null, $data);
    }

    public function update(Category $category, array $data): Category
    {
        return $this->save($category, $data);
    }

    private function save(?Category $category, array $data): Category
    {
        return DB::transaction(function () use ($category, $data) {
            $moving = $category && array_key_exists('parent_id', $data)
                && (int) $category->parent_id !== (int) $data['parent_id'];
            $ids = $data['product_type_ids'] ?? null;
            unset($data['product_type_ids']);
            $category = $category
                ? $this->categories->update($category, $this->normalize($data))
                : $this->categories->create(CompanyContext::applyToData($this->normalize($data, true)));
            if ($category->parent_id) {
                $category->productTypes()->detach();
            } elseif ($ids !== null) {
                $category->productTypes()->sync($ids);
            }
            $groups = Category::where('company_id', $category->company_id)->get(['id', 'parent_id'])->keyBy('id');
            $root = $category;
            while ($root->parent_id) {
                $root = $groups->get($root->parent_id);
            }
            $allowed = $root->productTypes()->pluck('product_types.id');
            if ($moving || $allowed->isNotEmpty()) {
                $children = $groups->groupBy('parent_id');
                $tree = [$category->id];
                for ($i = 0; $i < count($tree); $i++) {
                    foreach ($children->get($tree[$i], []) as $child) {
                        $tree[] = $child->id;
                    }
                }
                $affected = Product::where('company_id', $category->company_id)
                    ->where(fn ($q) => $q->whereIn('category_id', $tree)
                        ->orWhereHas('additionalCategories', fn ($sub) => $sub->whereIn('categories.id', $tree)));
                if ($moving) {
                    $linked = (clone $affected)->has('additionalCategories')->with('additionalCategories:id')->get();
                    foreach ($linked as $product) {
                        foreach ($product->categoryIds() as $id) {
                            $member = $groups->get($id);
                            while ($member?->parent_id) {
                                $member = $groups->get($member->parent_id);
                            }
                            if ($member?->id !== $root->id || $id === $root->id) {
                                throw ValidationException::withMessages(['parent_id' => 'El cambio separaría las subcategorías de un mismo producto. Reasígnalas primero.']);
                            }
                        }
                    }
                }
                if ($allowed->isNotEmpty() && $affected->whereNotIn('product_type_id', $allowed)->exists()) {
                    throw ValidationException::withMessages(['product_type_ids' => 'Existen productos incompatibles en esta categoría o sus subcategorías.']);
                }
            }

            return $category;
        });
    }

    public function delete(Category $category): bool
    {
        abort_if($category->children()->exists(), 422, 'Reasigne las subcategorías antes de eliminar esta categoría.');
        abort_if($category->products()->exists() || $category->additionalProducts()->exists(), 422, 'Reasigne los productos antes de eliminar esta categoría.');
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
