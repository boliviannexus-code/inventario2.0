<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Country;
use App\Services\PharmacyManufacturers;
use Illuminate\Database\Seeder;

class ManufacturerSeeder extends Seeder
{
    public function run(PharmacyManufacturers $manufacturers): void
    {
        Country::initialize();
        foreach (Company::pluck('id')->push(null) as $companyId) {
            $manufacturers->initialize($companyId);
        }
    }
}
