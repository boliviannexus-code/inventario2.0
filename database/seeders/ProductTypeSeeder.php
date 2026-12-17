<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\ProductType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProductTypeSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Company::orderBy('id')->pluck('id')->push(null) as $companyId) {
            DB::transaction(function () use ($companyId) {
                ProductType::initialize($companyId);
            });
        }
    }
}
