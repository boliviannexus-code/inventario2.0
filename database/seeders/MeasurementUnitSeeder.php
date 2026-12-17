<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Services\MeasurementUnitCatalog;
use Illuminate\Database\Seeder;

class MeasurementUnitSeeder extends Seeder
{
    public function run(MeasurementUnitCatalog $catalog): void
    {
        foreach (Company::orderBy('id')->pluck('id')->push(null) as $companyId) {
            $catalog->initialize($companyId);
        }
    }
}
