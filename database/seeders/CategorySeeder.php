<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Services\PharmacyCategories;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(PharmacyCategories $categories): void
    {
        foreach (Company::pluck('id')->push(null) as $companyId) {
            $categories->initialize($companyId);
        }
    }
}
