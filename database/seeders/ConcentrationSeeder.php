<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Concentration;
use App\Services\LinameCatalog;
use Illuminate\Database\Seeder;

class ConcentrationSeeder extends Seeder
{
    public function run(LinameCatalog $catalog): void
    {
        foreach (Company::pluck('id')->push(null) as $id) {
            $catalog->initialize($id, Concentration::class);
        }
    }
}
