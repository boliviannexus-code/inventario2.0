<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Services\PharmacyBrands;
use Illuminate\Database\Seeder;

class BrandSeeder extends Seeder
{
    public function run(PharmacyBrands $brands): void
    {
        foreach (Company::pluck('id')->push(null) as $companyId) {
            $brands->initialize($companyId);
        }
    }
}
