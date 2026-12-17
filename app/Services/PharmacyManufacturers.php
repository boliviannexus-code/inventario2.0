<?php

namespace App\Services;

use App\Models\Country;
use App\Models\Manufacturer;
use RuntimeException;

class PharmacyManufacturers
{
    public function initialize(?int $companyId): void
    {
        $national = json_decode(file_get_contents(database_path('manufacturers-bo.json')), true, flags: JSON_THROW_ON_ERROR);
        $international = json_decode(file_get_contents(database_path('manufacturers-international.json')), true, flags: JSON_THROW_ON_ERROR);
        $byCountry = [$national['country'] => $national['names']];
        foreach ($international['manufacturers'] as $record) {
            $byCountry[$record['country']][] = $record['name'];
        }

        $countries = Country::pluck('id', 'code');
        $existing = Manufacturer::withTrashed()->where('company_id', $companyId)
            ->get(['country_id', 'name'])
            ->mapWithKeys(fn ($lab) => [$this->key($lab->country_id, $lab->name) => true]);
        $now = now();
        $rows = [];
        foreach ($byCountry as $code => $names) {
            $countryId = $countries[$code] ?? throw new RuntimeException("País de laboratorio desconocido: $code");
            foreach ($names as $name) {
                $key = $this->key($countryId, $name);
                if (isset($existing[$key])) {
                    continue;
                }
                $existing[$key] = true;
                $rows[] = [
                    'company_id' => $companyId, 'name' => $name, 'country_id' => $countryId,
                    'active' => true, 'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }
        Manufacturer::insertOrIgnore($rows);
    }

    private function key(int $countryId, string $name): string
    {
        return $countryId.'|'.mb_strtolower(trim(trim($name), ' "'));
    }
}
