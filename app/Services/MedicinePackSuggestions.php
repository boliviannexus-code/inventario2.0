<?php

namespace App\Services;

use App\Models\PharmaceuticalForm;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class MedicinePackSuggestions
{
    public function forCompany(?int $companyId): array
    {
        $forms = PharmaceuticalForm::where('company_id', $companyId)->where('is_active', true)->get();
        $templates = collect(app(PresentationCatalog::class)->templates($companyId));
        $result = [];
        foreach ($this->codesForForms($forms) as $id => $codes) {
            $result[$id] = $templates->whereIn('code', $codes)
                ->filter(fn ($item) => $item['fractional'] || $item['factor'] === 1)->values()->all();
        }

        return $result;
    }

    public function codesForForms(Collection $forms): array
    {
        $suggestions = [];
        foreach ($forms as $form) {
            $name = Str::lower(Str::ascii(trim($form->source_name ?: $form->name)));
            $solid = Str::startsWith($name, ['comprimido', 'capsula']);
            $codes = match (true) {
                $solid => ['und', 'un', str_starts_with($name, 'capsula') ? 'cap' : 'comp', 'cj', 'bl'],
                str_contains($name, 'inyectable') => ['amp', 'vial'],
                $name === 'plegable frasco vial' => ['vial'],
                Str::startsWith($name, ['crema', 'pomada', 'unguento', 'gel', 'pasta o pomada']) => ['tubo'],
                str_starts_with($name, 'solucion oftalmica') || str_contains($name, 'gotas') => ['got'],
                Str::startsWith($name, ['jarabe', 'suspension', 'solucion oral', 'emulsion oral', 'locion']) => ['fco'],
                default => [],
            };

            if ($codes) {
                $suggestions[$form->id] = $codes;
            }
        }

        return $suggestions;
    }
}
