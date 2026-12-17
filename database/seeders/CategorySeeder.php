<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\ProductType;
use App\Services\PharmacyCategories;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(PharmacyCategories $categories): void
    {
        foreach (Company::pluck('id')->push(null) as $companyId) {
            ProductType::initialize($companyId);
            $categories->initialize($companyId);
        }
    }
}
