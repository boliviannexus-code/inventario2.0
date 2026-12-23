<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class IngredientCatalog
{
    private array $liname = [];

    public function __construct(LinameCatalog $catalog)
    {
        foreach ($catalog->rows() as [, $name]) {
            $this->liname[self::key($name)] ??= $name;
        }
    }

    public static function key(string $name): string
    {
        return mb_strtolower(Str::squish($name));
    }

    public function options(?int $company): array
    {
        $manual = DB::table('active_ingredients')->where('company_id', $company)->get(['name', 'normalized_name', 'description'])->keyBy('normalized_name');
        $names = $this->liname + $manual->pluck('name', 'normalized_name')->all();
        natcasesort($names);
        $options = [];
        foreach ($names as $key => $name) {
            $option = ['name' => $name, 'source' => isset($this->liname[$key]) ? 'LINAME' : 'Propio'];
            if (! isset($this->liname[$key]) && isset($manual[$key]->description)) {
                $option['description'] = $manual[$key]->description;
            }
            $options[] = $option;
        }

        return $options;
    }

    public function create(?int $company, string $name, ?string $description): array
    {
        $name = Str::squish($name);
        $key = self::key($name);
        if (isset($this->liname[$key]) || ! DB::table('active_ingredients')->insertOrIgnore([
            'company_id' => $company, 'normalized_name' => $key, 'name' => $name,
            'description' => $description, 'created_at' => now(),
        ])) {
            throw ValidationException::withMessages(['name' => 'Este principio activo ya existe. Selecciónalo en la lista.']);
        }

        return ['name' => $name, 'description' => $description, 'source' => 'Propio'];
    }

    public function remember(?int $company, string $name): string
    {
        $key = self::key($name);
        if (isset($this->liname[$key])) {
            return $this->liname[$key];
        }
        $identity = ['company_id' => $company, 'normalized_name' => $key];
        DB::table('active_ingredients')->insertOrIgnore($identity + ['name' => Str::squish($name), 'created_at' => now()]);

        return DB::table('active_ingredients')->where($identity)->value('name');
    }
}
