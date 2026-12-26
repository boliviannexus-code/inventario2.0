<?php

namespace App\Services;

use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MedicineGrouping
{
    public function backfill(): void
    {
        ProductVariant::whereHas('product.productType', fn ($query) => $query->where('code', 'MEDICINE'))
            ->with(['components', 'product'])->orderBy('id')->chunkById(200, function ($variants) {
                foreach ($variants as $variant) {
                    $this->sync($variant);
                }
            });
    }

    private function formulationKeys(ProductVariant $variant): array
    {
        $parts = $variant->components
            ->map(fn ($row) => [IngredientCatalog::key($row->ingredient), (int) $row->concentration_id])
            ->sortBy(fn ($row) => $row[0])->values()->all();
        $form = (int) $variant->pharmaceutical_form_id;
        $key = fn ($id) => hash('sha256', json_encode([$id, $parts], JSON_UNESCAPED_UNICODE));

        // Older form submissions used the text ID, while database reads used an integer.
        return [$key($form), $key((string) $form)];
    }

    private function validSource(ProductVariant $source, object $formulation): bool
    {
        if ($formulation->liname_code && ($source->liname_code !== $formulation->liname_code || ! $this->matchesReference($source, $formulation->liname_code))) return false;

        return $source->pharmaceutical_form_id && $source->components->isNotEmpty()
            && in_array($formulation->identity, $this->formulationKeys($source), true);
    }

    public function source(int $formulationId, ?int $companyId): ?ProductVariant
    {
        $formulation = DB::table('medicine_formulations as f')->join('medicine_groups as g', 'g.id', '=', 'f.medicine_group_id')
            ->where('f.id', $formulationId)->where('g.company_id', $companyId)->select('f.*')->first();
        if (! $formulation) return null;
        return ProductVariant::where('company_id', $companyId)->where('medicine_formulation_id', $formulationId)
            ->with(['components.concentration', 'form'])->orderBy('id')->get()->first(fn ($source) => $this->validSource($source, $formulation));
    }

    public function options(?int $companyId): array
    {
        if (! $companyId) return [];
        $rows = DB::table('medicine_formulations as f')->join('medicine_groups as g', 'g.id', '=', 'f.medicine_group_id')
            ->where('g.company_id', $companyId)->orderBy('g.name')->select('f.id', 'f.identity', 'f.liname_code', 'g.name')->get();
        $sources = ProductVariant::where('company_id', $companyId)->whereIn('medicine_formulation_id', $rows->pluck('id'))
            ->with(['components.concentration', 'form', 'product'])->orderBy('id')->get()->groupBy('medicine_formulation_id');
        $options = [];
        foreach ($rows as $row) {
            $source = ($sources[$row->id] ?? collect())->first(fn ($item) => $this->validSource($item, $row));
            if (! $source) continue;
            $components = $source->components->map(fn ($component) => ['ingredient' => $component->ingredient,
                'concentration_id' => $component->concentration_id, 'atq' => $component->atq])->all();
            $strengths = $source->components->map(fn ($component) => $component->concentration?->name)->filter()->implode(' + ');
            $options[] = ['id' => $row->id, 'label' => implode(' · ', array_filter([$source->product?->name, $source->form?->name, $strengths, $row->liname_code])),
                'form' => $source->pharmaceutical_form_id, 'components' => $components, 'liname_code' => $row->liname_code];
        }
        return $options;
    }

    private function matchesReference(ProductVariant $variant, string $code): bool
    {
        static $references;
        $references ??= app(LinameCatalog::class)->references();
        $reference = $references[$code] ?? null;
        $variant->loadMissing('form', 'components.concentration');
        $component = $variant->components->first();

        return $reference && $variant->components->count() === 1
            && mb_strtolower(Str::squish($component->ingredient)) === mb_strtolower(Str::squish($reference['ingredient']))
            && ($component->concentration?->source_name ?? $component->concentration?->name) === $reference['strength']
            && ($variant->form?->source_name ?? $variant->form?->name) === $reference['form']
            && $component->atq === $reference['atq'];
    }

    public function sync(ProductVariant $variant): void
    {
        $variant->loadMissing('product.productType', 'components');
        $components = $variant->components;
        if ($variant->liname_code && ! $this->matchesReference($variant, $variant->liname_code)) {
            $variant->newQuery()->whereKey($variant->id)->update(['medicine_formulation_id' => null]);
            return;
        }
        $names = $components->map(fn ($component) => mb_strtolower(Str::squish($component->ingredient ?? '')))->sort()->values();
        if (! $variant->company_id || $variant->product?->productType?->code !== 'MEDICINE' || $names->isEmpty() || $names->contains('') || $names->unique()->count() !== $names->count()) {
            $variant->newQuery()->whereKey($variant->id)->update(['medicine_formulation_id' => null]);
            return;
        }
        $identity = hash('sha256', $names->toJson(JSON_UNESCAPED_UNICODE));
        $group = DB::table('medicine_groups')->where('company_id', $variant->company_id)->where('identity', $identity)->first();
        if (! $group) {
            DB::table('medicine_groups')->insertOrIgnore(['company_id' => $variant->company_id, 'identity' => $identity,
                'name' => Str::limit($components->pluck('ingredient')->implode(' + '), 255, ''), 'ingredients' => $names->toJson(JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now()]);
            $group = DB::table('medicine_groups')->where('company_id', $variant->company_id)->where('identity', $identity)->first();
        }
        if (! $variant->pharmaceutical_form_id || $components->contains(fn ($row) => ! $row->concentration_id)) {
            $variant->newQuery()->whereKey($variant->id)->update(['medicine_formulation_id' => null]);
            return;
        }
        [$key, $legacyKey] = $this->formulationKeys($variant);
        $formulation = DB::table('medicine_formulations')->where('medicine_group_id', $group->id)
            ->whereIn('identity', [$key, $legacyKey])
            ->orderByRaw('CASE WHEN identity = ? THEN 0 ELSE 1 END', [$key])->first();
        if (! $formulation) {
            DB::table('medicine_formulations')->insertOrIgnore(['medicine_group_id' => $group->id, 'pharmaceutical_form_id' => $variant->pharmaceutical_form_id,
                'identity' => $key, 'liname_code' => $variant->liname_code, 'created_at' => now(), 'updated_at' => now()]);
            $formulation = DB::table('medicine_formulations')->where('medicine_group_id', $group->id)->where('identity', $key)->first();
        }
        if ($variant->liname_code && $formulation->liname_code && $variant->liname_code !== $formulation->liname_code) {
            $variant->newQuery()->whereKey($variant->id)->update(['medicine_formulation_id' => null]);
            return;
        }
        if ($variant->liname_code && ! $formulation->liname_code) {
            ProductVariant::where('medicine_formulation_id', $formulation->id)->whereKeyNot($variant->id)
                ->with(['form', 'components.concentration'])->get()->each(function ($existing) use ($variant) {
                    if (! $this->matchesReference($existing, $variant->liname_code)) {
                        $existing->newQuery()->whereKey($existing->id)->update(['medicine_formulation_id' => null]);
                    }
                });
            DB::table('medicine_formulations')->where('id', $formulation->id)->whereNull('liname_code')->update(['liname_code' => $variant->liname_code]);
        } elseif ($formulation->liname_code && ! $this->matchesReference($variant, $formulation->liname_code)) {
            $variant->newQuery()->whereKey($variant->id)->update(['medicine_formulation_id' => null]);
            return;
        }
        $variant->newQuery()->whereKey($variant->id)->update(['medicine_formulation_id' => $formulation->id]);
    }
}
