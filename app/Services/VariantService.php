<?php

namespace App\Services;

use App\Models\Concentration;
use App\Models\MeasurementUnit;
use App\Models\Presentation;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\WarehouseLocation;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VariantService
{
    private function check(bool $ok, string $message): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['variant' => $message]);
        }
    }

    public function validatePreview(?int $company, array $input, bool $inventory): void
    {
        $data = $this->validate($company, $input);
        if ($inventory && (isset($data['purchase_id']) || ! empty($data['fractional']))) {
            $this->packSpecifications($company, true, $data);
        }
    }

    private function validate(?int $company, array $input): array
    {
        $catalog = fn ($table) => Rule::exists($table, 'id')->where('company_id', $company)->where('is_active', true)->withoutTrashed();
        $money = 'nullable|numeric|decimal:0,2|min:0|max:9999999999.99';
        $text = 'nullable|string|max:255';
        $count = 'nullable|integer|min:0|max:2147483647';
        $rules = [
            'medicine_formulation_id' => 'nullable|integer',
            'commercial_editor' => 'sometimes|boolean',
            'commercial_name' => 'nullable|string|max:255',
            'manufacturer_id' => ['nullable', 'integer', Rule::exists('manufacturers', 'id')->where('company_id', $company)->where('active', true)->withoutTrashed()],
            'id' => 'nullable|integer', 'new' => 'boolean', 'name' => 'nullable|string|max:100', 'sku' => 'nullable|string|max:80',
            'country_id' => 'nullable|integer|exists:countries,id',
            'base_id' => ['nullable', 'integer', $catalog('measurement_units')],
            'purchase_id' => ['nullable', 'integer', $catalog('measurement_units')],
            'price' => $money, 'box_price' => $money, 'blister_price' => $money,
            'box' => 'nullable|integer|min:2|max:1000000', 'blister' => 'nullable|integer|min:2|max:1000000',
            'purchase_factor' => 'nullable|integer|min:2|max:1000000',
            'components' => 'array|list|max:30', 'components.*' => 'array:ingredient,concentration_id,atq',
            'components.*.ingredient' => $text, 'components.*.atq' => $text,
            'components.*.concentration_id' => ['nullable', 'integer', $catalog('concentrations')],
            'pharmaceutical_form_id' => ['nullable', 'integer', $catalog('pharmaceutical_forms')],
            'dispensing' => ['nullable', 'string', Rule::in(ProductVariant::DISPENSING_OPTIONS)],
            'valid_until' => 'nullable|date_format:Y-m-d',
            'codes' => 'array:base,box,blister,purchase', 'codes.*' => 'nullable|string|max:1000',
            'barcode' => 'nullable|string|max:128',
            'prices' => 'array|list|max:100', 'prices.*' => 'array:name,kind,price',
            'prices.*.kind' => 'required|in:base,box,blister,purchase', 'prices.*.name' => $text, 'prices.*.price' => $money,
            'branches' => 'array', 'branches.*' => 'array:branch_id,warehouse_location_id,location_level,minimum,maximum,reorder',
            'branches.*.branch_id' => ['required', 'integer', 'distinct', $catalog('branches')],
            'branches.*.warehouse_location_id' => 'nullable|integer',
            'branches.*.location_level' => 'nullable|integer|min:1',
            'branches.*.minimum' => $count, 'branches.*.maximum' => $count, 'branches.*.reorder' => $count,
        ];
        foreach (['batch', 'expiration', 'fractional'] as $key) {
            $rules[$key] = 'boolean';
        }
        foreach (['routes', 'release', 'registration', 'storage', 'attributes'] as $key) {
            $rules[$key] = $text;
        }

        return validator($input, $rules, [], [
            'box' => 'unidades por caja', 'blister' => 'unidades por blíster', 'price' => 'precio unitario', 'base_id' => 'unidad base',
            'purchase_id' => 'unidad de compra', 'valid_until' => 'vigencia del registro', 'sku' => 'código interno',
            'branches.*.branch_id' => 'sucursal', 'components.*.concentration_id' => 'concentración',
        ])->validate();
    }

    public function save(Product $product, array $input, bool $newForm = false): ProductVariant
    {
        $company = $product->company_id;
        $type = $product->productType;
        $medicine = $type?->code === 'MEDICINE';
        $inventory = $type?->tracks_inventory && $type->code !== 'SERVICE';
        $data = $this->validate($company, $input);
        $explicitDispensing = array_key_exists('dispensing', $data);
        $default = $product->variants()->where('is_default', true)->first();
        if (! empty($data['id'])) {
            $variant = $product->variants()->find($data['id']);
            $this->check((bool) $variant, 'La variante no pertenece al producto.');
        } else {
            $variant = empty($data['new']) ? $default : null;
        }
        $variant ??= $product->variants()->make(['is_default' => ! $default, 'company_id' => $company]);
        if ($medicine && ! array_key_exists('dispensing', $data) && $default) {
            $data['dispensing'] = $default->dispensing;
        }
        if ($medicine) {
            if (array_key_exists('commercial_name', $data)) $variant->commercial_name = $data['commercial_name'];
            if (array_key_exists('manufacturer_id', $data)) $variant->manufacturer_id = $data['manufacturer_id'];
        }
        $lockedLiname = $variant->exists && (filled($variant->liname_code) || ($variant->medicine_formulation_id && \DB::table('medicine_formulations')->where('id', $variant->medicine_formulation_id)->whereNotNull('liname_code')->exists()));
        $originalForm = $variant->pharmaceutical_form_id;
        $originalComponents = $variant->exists ? $variant->components()->get() : collect();
        $requestedFormulation = $data['medicine_formulation_id'] ?? null;
        if ($requestedFormulation) {
            $this->check($medicine, 'La formulación solo corresponde a medicamentos.');
            $source = app(MedicineGrouping::class)->source((int) $requestedFormulation, $company);
            $this->check((bool) $source, 'La formulación no está disponible para esta empresa.');
            $this->check(! $lockedLiname || $variant->medicine_formulation_id == $requestedFormulation,
                'No se puede cambiar la formulación de una variante LINAME.');
            $this->check(! $variant->exists || ! $variant->medicine_formulation_id || $variant->medicine_formulation_id == $requestedFormulation
                || ! $product->inventoryMovements()->where('product_variant_id', $variant->id)->exists(),
                'No se puede cambiar la formulación de una variante con movimientos.');
            $data['pharmaceutical_form_id'] = $source->pharmaceutical_form_id;
            $data['components'] = $source->components->map->only(['ingredient', 'concentration_id', 'atq'])->all();
        }
        if ($lockedLiname && ! $requestedFormulation) {
            $data['pharmaceutical_form_id'] = $variant->pharmaceutical_form_id;
            $data['components'] = $variant->components()->get()->map->only(['ingredient', 'concentration_id', 'atq'])->all();
        }
        $variant->sku = $data['sku'] ?? $variant->sku ?? 'P-'.strtoupper(Str::random(12));
        $variant->fractional = ! empty($data['fractional']);
        $this->check(! $variant->fractional || ($inventory && $type->allows_fraction), 'Este tipo no permite fraccionar.');
        $variant->batch = $inventory && ($type->requires_batch || ! empty($data['batch']));
        $variant->expiration = $inventory && ($type->requires_expiration || ! empty($data['expiration']));
        $variant->rotation = $variant->expiration ? 'FEFO' : null;
        foreach (['country_id', 'attributes', 'storage', 'registration', 'valid_until', 'pharmaceutical_form_id', 'dispensing', 'routes', 'release'] as $key) {
            if (array_key_exists($key, $data) || in_array($key, ['pharmaceutical_form_id', 'dispensing'], true)) {
                $variant->$key = $data[$key] ?? null;
            }
        }
        if (! $medicine) {
            foreach (['pharmaceutical_form_id', 'dispensing', 'routes', 'release'] as $key) {
                $variant->$key = null;
            }
        }
        $components = $medicine ? collect($data['components'] ?? [])->filter(fn ($row) => filled($row['ingredient'] ?? null)) : collect();
        if ($medicine && ! empty($data['commercial_editor']) && $variant->exists && $variant->medicine_formulation_id && $product->variants()
            ->where('medicine_formulation_id', $variant->medicine_formulation_id)->whereKeyNot($variant->id)->exists()) {
            $identity = fn ($items) => collect($items)->map(fn ($row) => [mb_strtolower(Str::squish($row['ingredient'] ?? '')),
                (int) ($row['concentration_id'] ?? 0), (string) ($row['atq'] ?? '')])->sortBy(fn ($row) => $row[0])->values()->all();
            $this->check((int) $originalForm === (int) $variant->pharmaceutical_form_id && $identity($originalComponents) === $identity($components),
                'Esta forma y concentración tiene varias variantes comerciales. Crea otra forma para cambiar su composición.');
        }
        if ($medicine && $variant->exists && $product->inventoryMovements()->where('product_variant_id', $variant->id)->exists()) {
            $identity = fn ($items) => collect($items)->map(fn ($row) => [mb_strtolower(Str::squish($row['ingredient'] ?? '')),
                (int) ($row['concentration_id'] ?? 0), (string) ($row['atq'] ?? '')])->sortBy(fn ($row) => $row[0])->values()->all();
            $previouslyUnspecified = ! $originalForm && $originalComponents->isEmpty();
            $this->check($previouslyUnspecified || ((int) $originalForm === (int) $variant->pharmaceutical_form_id && $identity($originalComponents) === $identity($components)),
                'No se puede cambiar la composición o forma de una variante con movimientos. Crea otra variante.');
        }
        if ($medicine) {
            foreach ($data['components'] ?? [] as $row) {
                $this->check(! empty($row['ingredient']) || (empty($row['concentration_id']) && empty($row['atq'])), 'Indica el principio activo de cada concentración.');
            }
        }
        $this->check($components->unique(fn ($row) => IngredientCatalog::key($row['ingredient']))->count() === $components->count(), 'Principio activo repetido.');
        if ($components->isNotEmpty() && ! $lockedLiname && ! $requestedFormulation) {
            $catalog = app(IngredientCatalog::class);
            $components = $components->map(function ($row) use ($company, $catalog) {
                $row['ingredient'] = $catalog->remember($company, $row['ingredient']);

                return $row;
            });
        }
        if ($medicine && $newForm && $variant->pharmaceutical_form_id) {
            $composition = fn ($rows) => $rows->map(fn ($row) => [
                IngredientCatalog::key($row['ingredient']),
                (int) ($row['concentration_id'] ?? 0),
            ])->sort()->values()->all();
            $requested = $composition($components);
            $duplicate = $product->variants()
                ->where('pharmaceutical_form_id', $variant->pharmaceutical_form_id)
                ->with('components')->get()
                ->contains(fn ($existing) => $composition($existing->components) === $requested);
            $this->check(! $duplicate, 'Esta forma y concentración ya está registrada para el medicamento. Selecciona la existente o cambia la forma o la concentración.');
        }
        $variant->name = $medicine && ! filled($data['name'] ?? null)
            ? $this->medicineName($variant, $components)
            : ($data['name'] ?? ($variant->is_default ? 'Principal' : null));
        $this->check(filled($variant->name), 'Indica el nombre de la variante.');
        $variant->ready = $variant->readyForSale($type, $data['price'] ?? 0, $data['base_id'] ?? null, $components);
        $variant->save();
        if (! $lockedLiname || $requestedFormulation) {
            $variant->components()->delete();
            $variant->components()->createMany($components);
        }
        app(MedicineGrouping::class)->sync($variant->unsetRelation('components'));
        if ($inventory) {
            $this->branches($variant, $data['branches'] ?? []);
        } else {
            $variant->settings()->delete();
        }
        $disabled = $variant->packs()->where('kind', 'base')->where('is_active', false)->exists();
        $this->packs($variant, $inventory, $data);
        if ($medicine && $explicitDispensing) {
            $others = $product->variants()->whereKeyNot($variant->id)->with(['components', 'packs'])->get();
            foreach ($others as $other) {
                $other->dispensing = $data['dispensing'];
                $base = $other->packs->firstWhere('kind', 'base');
                $other->ready = $other->readyForSale($type, $base?->sale_price ?? 0, $base?->measurement_unit_id, $other->components);
                $other->save();
            }
        }
        if ($disabled) {
            $variant->packs()->update(['is_active' => false]);
        }

        return $variant->unsetRelation('packs');
    }

    private function medicineName(ProductVariant $variant, Collection $components): string
    {
        $ids = $components->pluck('concentration_id')->filter();
        $names = Concentration::whereKey($ids->all())->pluck('name', 'id');
        $strengths = $ids->map(fn ($id) => $names->get($id))->filter()->implode(' + ');
        $name = trim($variant->form?->name.' '.$strengths);

        $base = $name === '' ? 'Sin formulación' : Str::limit($name, 100, '');
        $taken = ProductVariant::where('product_id', $variant->product_id)
            ->when($variant->exists, fn ($query) => $query->whereKeyNot($variant->id))
            ->pluck('name')->flip();
        $candidate = $base;
        for ($i = 2; $taken->has($candidate); $i++) {
            $suffix = " ($i)";
            $candidate = Str::limit($base, 100 - strlen($suffix), '').$suffix;
        }

        return $candidate;
    }

    private function branches(ProductVariant $variant, array $rows): void
    {
        foreach ($rows as $row) {
            if ($id = $row['warehouse_location_id'] ?? null) {
                $location = WarehouseLocation::whereKey($id)->whereHas('warehouse', fn ($q) => $q
                    ->where('company_id', $variant->company_id)->where('branch_id', $row['branch_id'])->where('is_active', true))->first();
                $this->check((bool) $location, 'La ubicación no pertenece a la sucursal.');
                $this->check(isset($row['location_level']) && $row['location_level'] <= $location->levels, 'Selecciona un nivel válido para la ubicación.');
            } else {
                $this->check(empty($row['location_level']), 'Selecciona una ubicación para indicar el nivel.');
                $row['location_level'] = null;
            }
            $saved = $variant->settings()->where('branch_id', $row['branch_id'])->first();
            if ($saved) {
                $row += $saved->only(['maximum', 'reorder']);
            }
            $this->check(($row['maximum'] ?? PHP_INT_MAX) >= max($row['minimum'] ?? 0, $row['reorder'] ?? 0),
                'El máximo debe cubrir el mínimo y el punto de reposición.');
            $key = ['branch_id' => $row['branch_id']];
            if (collect(Arr::except($row, 'branch_id'))->filter(fn ($v) => $v !== null)->isEmpty()) {
                $variant->settings()->where($key)->delete();
            } else {
                $variant->settings()->updateOrCreate($key, $row);
            }
        }
    }

    private function packSpecifications(?int $company, bool $inventory, array $data): array
    {
        $units = MeasurementUnit::where('company_id', $company)->where('is_active', true)->get();
        $base = $inventory ? $units->find($data['base_id'] ?? null) : null;
        $buy = $inventory ? $units->find($data['purchase_id'] ?? null) ?? $base : null;
        $specs = ['base' => [$base, 1, $data['price'] ?? null]];
        if (! empty($data['fractional'])) {
            $box = $units->firstWhere('abbreviation', 'cj');
            $blister = $units->firstWhere('abbreviation', 'bl');
            $this->check($box && $buy?->id === $box->id, 'La venta fraccionada requiere que la unidad de compra sea caja.');
            $this->check($base && $box && $base->type !== 'Empaque' && ! empty($data['box']), 'Selecciona una unidad individual y la cantidad por caja.');
            $specs['box'] = [$box, $data['box'], $data['box_price'] ?? null];
            if (! empty($data['blister'])) {
                $this->check($blister && $data['blister'] < $data['box'] && $data['box'] % $data['blister'] === 0, 'La caja debe contener blísteres completos.');
                $specs['blister'] = [$blister, $data['blister'], $data['blister_price'] ?? null];
            }
        }
        if ($buy && ! in_array($buy->id, collect($specs)->pluck('0.id')->all(), true)) {
            $this->check($base && ! empty($data['purchase_factor']), 'Indica cuántas unidades base contiene la compra.');
            $specs['purchase'] = [$buy, $data['purchase_factor'], null];
        }
        foreach ($data['codes'] ?? [] as $kind => $codes) {
            $this->check(blank($codes) || isset($specs[$kind]), 'El código debe corresponder a una presentación configurada.');
        }
        $prices = collect($data['prices'] ?? [])->filter(fn ($p) => filled($p['name'] ?? null) || isset($p['price']));
        foreach ($prices as $row) {
            $this->check(isset($specs[$row['kind']],$row['name'],$row['price']), 'Completa el nombre, presentación y precio de cada lista.');
        }
        return [$specs, $buy, $prices];
    }

    private function packs(ProductVariant $variant, bool $inventory, array $data): void
    {
        [$specs, $buy, $prices] = $this->packSpecifications($variant->company_id, $inventory, $data);
        foreach ($variant->packs as $old) {
            if (isset($data['codes'])) {
                $old->codes()->delete();
            }
            if (! isset($specs[$old->kind])) {
                $this->ensureUnused($variant, $old);
                $old->forceDelete();
            }
        }
        foreach ($specs as $kind => [$unit,$factor,$price]) {
            $pack = $variant->packs()->firstOrNew(['kind' => $kind]);
            if ($pack->exists && ($pack->measurement_unit_id !== $unit?->id || (int) $factor !== $pack->units_per_package)) {
                $this->ensureUnused($variant, $pack);
            }
            $label = $unit?->name ?? ($inventory ? 'Sin configurar' : 'Servicio');
            $name = Str::limit($label, 100, '').' × '.$factor.($variant->is_default ? '' : ' · '.$variant->name.' #'.$variant->id);
            if ($pack->exists && $pack->measurement_unit_id === $unit?->id && $pack->units_per_package === (int) $factor) {
                $name = $pack->name;
                $presentation = $pack->presentation;
            } else {
                $existing = Presentation::withTrashed()->where('company_id', $variant->company_id)->where('name', $name)->first();
                if ($existing && ($existing->is_template || $existing->trashed())) {
                    $name .= ' · #'.$variant->id.'-'.$kind;
                }
                $presentation = Presentation::firstOrCreate(
                    ['company_id' => $variant->company_id, 'name' => $name],
                    ['units_per_package' => $factor, 'is_active' => true, 'is_template' => false]
                );
            }
            $this->check($presentation?->is_active && ! $presentation->is_template && $presentation->units_per_package === (int) $factor, 'Revisa la presentación en el catálogo.');
            $price ??= $kind !== 'purchase' && isset($data['price']) ? round($factor * $data['price'], 2) : null;
            $this->check($price <= 9999999999.99, 'El precio calculado excede el máximo.');
            $pack->fill(['product_id' => $variant->product_id, 'measurement_unit_id' => $unit?->id, 'presentation_id' => $presentation->id,
                'name' => $name, 'units_per_package' => $factor, 'sale_price' => $price, 'is_default_sale' => $kind === 'base',
                'is_default_purchase' => $inventory && $buy && $unit?->is($buy)])->save();
            if (isset($data['codes'])) {
                $codes = preg_split('/[\s,;]+/u', $data['codes'][$kind] ?? '', -1, PREG_SPLIT_NO_EMPTY);
                if ($kind === 'base' && filled($data['barcode'] ?? null)) {
                    array_unshift($codes, $data['barcode']);
                }
                foreach ($codes as $code) {
                    $this->check(mb_strlen($code) <= 128, 'Código demasiado largo.');
                    $pack->codes()->create(['company_id' => $variant->company_id, 'code' => $code]);
                }
            } elseif ($kind === 'base' && array_key_exists('barcode', $data)) {
                $primary = $pack->codes()->first();
                if (blank($data['barcode'])) {
                    $primary?->delete();
                } elseif ($primary) {
                    $primary->update(['code' => $data['barcode']]);
                } else {
                    $pack->codes()->create(['company_id' => $variant->company_id, 'code' => $data['barcode']]);
                }
            }
            if (! isset($data['prices'])) {
                continue;
            }
            $pack->prices()->delete();
            foreach ($prices->where('kind', $kind) as $row) {
                $pack->prices()->create(Arr::only($row, ['name', 'price']));
            }
        }
    }

    private function ensureUnused(ProductVariant $variant, $pack): void
    {
        $this->check(! $variant->product->inventoryMovements()->where('presentation_id', $pack->presentation_id)->exists(),
            'No puedes cambiar unidades con movimientos de inventario.');
    }
}
