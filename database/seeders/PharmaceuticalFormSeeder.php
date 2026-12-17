<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\PharmaceuticalForm;
use App\Services\LinameCatalog;
use Illuminate\Database\Seeder;

class PharmaceuticalFormSeeder extends Seeder
{
    public function run(LinameCatalog $catalog): void
    {
        foreach (Company::pluck('id')->push(null) as $id) {
            $catalog->initialize($id, PharmaceuticalForm::class);
        }
    }
}
