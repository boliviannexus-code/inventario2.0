<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Repositories\ProductRepository;
use App\Support\CompanyContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ProductService
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly VariantService $variants
    ) {}

    public function paginate(int $perPage = 15): LengthAwarePaginator
    {
        return $this->products->paginate($perPage);
    }

    public function active(): Collection
    {
        return $this->products->active();
    }

    public function create(array $data): Product
    {
        return $this->save(null, $data);
    }

    public function update(Product $product, array $data): Product
    {
        return $this->save($product, $data);
    }

    private function resolveCategory(?Product $product, array $data): array
    {
        $company = $product?->company_id ?? CompanyContext::id();
        $type = array_key_exists('product_type_id', $data) ? $data['product_type_id'] : $product?->product_type_id;
        $selected = $data['subcategory_id'] ?? $data['category_id'];
        $query = Category::where('company_id', $company)->where('active', true);
        $root = (clone $query)->find($selected);
        while ($root?->parent_id) {
            $root = (clone $query)->find($root->parent_id);
        }
        if (! $root) {
            throw ValidationException::withMessages(['category_id' => 'Selecciona una categoría activa de la empresa.']);
        }
        if (array_key_exists('subcategory_id', $data) && ($root->id !== (int) $data['category_id'] || (int) $data['subcategory_id'] === $root->id)) {
            throw ValidationException::withMessages(['subcategory_id' => 'La subcategoría no pertenece a la categoría seleccionada.']);
        }
        $allowed = $root->productTypes()->pluck('product_types.id');
        if ($allowed->isNotEmpty() && ! $allowed->contains($type)) {
            throw ValidationException::withMessages(['category_id' => 'La categoría no corresponde al tipo de producto.']);
        }
        $data['category_id'] = $selected;
        unset($data['subcategory_id']);

        return $data;
    }

    private function save(?Product $product, array $data): Product
    {
        try {
            return DB::transaction(function () use ($product, $data) {
                $data = $this->resolveCategory($product, $data);
                $image = $data['image'] ?? null;
                $remove = $data['remove_image'] ?? false;
                $variant = $data['variant'] ?? null;
                $income = $data['income'] ?? false;
                unset($data['variant'],$data['image'],$data['remove_image'],$data['income']);
                $create = ! $product;
                if ($create) {
                    $product = $this->products->create(CompanyContext::applyToData($this->normalize($data, true)));
                } else {
                    $product = Product::lockForUpdate()->findOrFail($product->id);
                    if (array_key_exists('product_type_id', $data) && (int) $data['product_type_id'] !== (int) $product->product_type_id && $product->variants()->exists()) {
                        if (! $variant || $product->variants()->count() > 1 || ! empty($variant['new']) || $product->inventoryMovements()->exists()) {
                            throw ValidationException::withMessages(['product_type_id' => 'No se puede cambiar el tipo con otras variantes, movimientos o sin reconfigurar el producto.']);
                        }
                    }
                    $product = $this->products->update($product, $this->normalize($data));
                }
                if ($create || $variant !== null || ! $product->variants()->exists()) {
                    $saved = $this->variants->save($product, $variant ?? []);
                    $product->setRelation('registeredVariant', $saved);
                }
                if ($income) {
                    abort_unless(auth()->user()->can('purchases.create'), 403);
                    if (! $product->active || empty($saved) || ! $saved->packs()->where('is_default_purchase', true)->exists()) {
                        throw ValidationException::withMessages(['variant' => 'Activa el producto y selecciona la unidad de inventario para registrar el ingreso.']);
                    }
                }
                if ($image instanceof UploadedFile || $remove) {
                    $this->deleteProductImage($product);
                    $product->image = null;
                    if ($image instanceof UploadedFile) {
                        $this->attachProductImage($product, $image);
                    }
                    $product->save();
                    $product->load('media');
                }

                return $product;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['variant' => 'Ya existe el código de barras, código interno, nombre de variante o lista de precios.']);
        }
    }

    public function delete(Product $product): bool
    {
        $deleted = DB::transaction(function () use ($product) {
            foreach ($product->packs as $pack) {
                $pack->codes()->delete();
            }
            $this->deleteProductImage($product);

            return $this->products->delete($product);
        });

        Log::warning('Product deleted', ['product_id' => $product->id]);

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

    private function attachProductImage(Product $product, UploadedFile $image): void
    {
        $media = $product
            ->addMedia($image)
            ->usingName($product->name)
            ->toMediaCollection(Product::IMAGE_COLLECTION, 'public');

        $product->image = $media->getPathRelativeToRoot(Product::IMAGE_CONVERSION);
    }

    private function deleteProductImage(Product $product): void
    {
        $product->clearMediaCollection(Product::IMAGE_COLLECTION);

        if ($product->image) {
            Storage::disk('public')->delete($product->image);
        }
    }
}
