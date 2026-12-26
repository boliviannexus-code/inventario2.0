<?php

namespace App\Services;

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
        private readonly CategoryService $categories,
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

    public function validatePreview(?Product $product, array $data): void
    {
        $this->resolveCategory($product, $data);
        $company = $product?->company_id ?? CompanyContext::id();
        $type = \App\Models\ProductType::where('company_id', $company)->find($data['product_type_id'] ?? $product?->product_type_id);
        $this->variants->validatePreview($company, $data['variant'] ?? [], $type?->tracks_inventory && $type->code !== 'SERVICE');
    }

    private function resolveCategory(?Product $product, array $data): array
    {
        $company = $product?->company_id ?? CompanyContext::id();
        $type = array_key_exists('product_type_id', $data) ? $data['product_type_id'] : $product?->product_type_id;
        $options = $this->categories->productOptions($company);
        $categoryId = (int) $data['category_id'];
        $category = $options[$categoryId] ?? null;
        if (! $category) {
            throw ValidationException::withMessages(['category_id' => 'Selecciona una categoría activa de la empresa.']);
        }
        $root = (int) ($category['parent'] ?? $categoryId);
        $multiple = array_key_exists('subcategory_ids', $data);
        $legacy = array_key_exists('subcategory_id', $data);
        $ids = $multiple ? array_map('intval', $data['subcategory_ids'] ?? [])
            : array_filter([(int) ($data['subcategory_id'] ?? 0)]);
        if (! $multiple && ! $legacy && $categoryId === $product?->category_id) {
            $ids = $product->subcategoryIds();
        } elseif (! $multiple && ! $legacy && $categoryId !== $root) {
            $ids = [$categoryId];
        }
        foreach ($ids as $id) {
            if ((int) ($options[$id]['parent'] ?? 0) !== $root || ($legacy && $categoryId !== $root)) {
                throw ValidationException::withMessages([$multiple ? 'subcategory_ids' : 'subcategory_id' =>
                    'Selecciona subcategorías activas de la misma categoría y empresa.']);
            }
        }
        $allowed = $options[$root]['types'];
        if ($allowed && ! in_array($type, $allowed)) {
            throw ValidationException::withMessages(['category_id' => 'La categoría no corresponde al tipo de producto.']);
        }
        $data['category_id'] = array_shift($ids) ?? $root;
        unset($data['subcategory_id'], $data['subcategory_ids']);

        return [$data, $ids];
    }

    private function save(?Product $product, array $data): Product
    {
        try {
            return DB::transaction(function () use ($product, $data) {
                if ($product) {
                    $product = Product::lockForUpdate()->findOrFail($product->id);
                }
                [$data, $additional] = $this->resolveCategory($product, $data);
                $image = $data['image'] ?? null;
                $remove = $data['remove_image'] ?? false;
                $variant = $data['variant'] ?? null;
                $commercialEditor = ! empty($data['commercial_editor']);
                $commercialFormulation = $data['commercial_formulation'] ?? null;
                unset($data['commercial_editor']);
                unset($data['commercial_formulation']);
                if ($commercialEditor) {
                    $typeId = $data['product_type_id'] ?? $product?->product_type_id;
                    $isMedicine = \App\Models\ProductType::whereKey($typeId)->where('company_id', $product?->company_id ?? CompanyContext::id())->where('code', 'MEDICINE')->exists();
                    if ($isMedicine) {
                        $variant ??= [];
                        if ($commercialFormulation) {
                            if (! $product || empty($variant['new']) || ! $product->variants()->where('medicine_formulation_id', $commercialFormulation)->exists()) {
                                throw ValidationException::withMessages(['variant' => 'Selecciona una forma y concentración registrada para este medicamento.']);
                            }
                            $variant['medicine_formulation_id'] = $commercialFormulation;
                        }
                        $variant['commercial_editor'] = true;
                        $variant['commercial_name'] = $data['name'] ?? null;
                        $variant['manufacturer_id'] = $data['manufacturer_id'] ?? null;
                        $generic = collect($variant['components'] ?? [])->pluck('ingredient')->filter()->implode(' + ');
                        $data['name'] = filled($data['generic_name'] ?? null)
                            ? trim($data['generic_name'])
                            : ($product?->name ?? ($generic ?: ($data['name'] ?? 'Medicamento')));
                        unset($data['manufacturer_id']);
                    }
                }
                unset($data['generic_name']);
                $extras = array_values($data['extras'] ?? []);
                $promoteFirst = ! $product && array_key_exists('primary_configured', $data) && ! $data['primary_configured'] && count($extras);
                unset($data['extras'], $data['primary_configured']);
                if ($promoteFirst) {
                    $first = array_shift($extras);
                    $variant = ['new' => false] + $first + ['batch' => false, 'expiration' => false, 'branches' => []];
                }
                $income = $data['income'] ?? false;
                $incomeIndex = $data['income_extra_index'] ?? null;
                if ($incomeIndex !== null && (! $income || $product || ! $promoteFirst || $incomeIndex >= count($extras) + 1)) {
                    throw ValidationException::withMessages(['income_extra_index' => 'Selecciona una variante válida para ingresar inventario.']);
                }
                unset($data['variant'],$data['image'],$data['remove_image'],$data['income'], $data['income_extra_index']);
                $create = ! $product;
                if ($create) {
                    $product = $this->products->create(CompanyContext::applyToData($this->normalize($data, true)));
                } else {
                    if (array_key_exists('product_type_id', $data) && (int) $data['product_type_id'] !== (int) $product->product_type_id && $product->variants()->exists()) {
                        if ($product->variants()->where(fn ($q) => $q->whereNotNull('liname_code')->orWhereHas('formulation', fn ($f) => $f->whereNotNull('liname_code')))->exists()) {
                            throw ValidationException::withMessages(['product_type_id' => 'No se puede cambiar el tipo de un producto importado de LINAME.']);
                        }
                        if (! $variant || $product->variants()->count() > 1 || ! empty($variant['new']) || $product->inventoryMovements()->exists()) {
                            throw ValidationException::withMessages(['product_type_id' => 'No se puede cambiar el tipo con otras variantes, movimientos o sin reconfigurar el producto.']);
                        }
                    }
                    $product = $this->products->update($product, $this->normalize($data));
                }
                $product->additionalCategories()->sync($additional);
                $product->load('additionalCategories');
                if ($create || $variant !== null || ! $product->variants()->exists()) {
                    $saved = $this->variants->save($product, $variant ?? [], newForm: ! empty($variant['new']) && ! ($commercialEditor && $commercialFormulation));
                    $product->setRelation('registeredVariant', $saved);
                }
                foreach ($extras as $index => $extra) {
                    $copy = array_diff_key($variant ?? [], array_flip(['id', 'sku', 'barcode', 'codes', 'registration', 'valid_until']));
                    if (array_key_exists('base_id', $extra)) {
                        // The commercial editor supplies a complete, independent inventory configuration.
                        $copy = array_diff_key($copy, array_flip(['fractional', 'box', 'blister', 'box_price', 'blister_price', 'purchase_factor', 'prices', 'branches', 'batch', 'expiration']));
                        $extra += ['batch' => false, 'expiration' => false, 'branches' => []];
                    } elseif (isset($extra['price'])) {
                        unset($copy['box_price'], $copy['blister_price'], $copy['prices']);
                    }
                    $extraSaved = $this->variants->save($product, ['new' => true] + $extra + $copy);
                    if ($incomeIndex !== null && $index + 1 === (int) $incomeIndex) {
                        $saved = $extraSaved;
                        $product->setRelation('registeredVariant', $saved);
                    }
                }
                if ($income) {
                    abort_unless(auth()->user()->can('purchases.create'), 403);
                    if (! $product->active || empty($saved) || ($incomeIndex !== null && ! $saved->ready) || ! $saved->packs()->where('is_default_purchase', true)->where('is_active', true)->exists()) {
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
