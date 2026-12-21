<?php

namespace Database\Seeders;

use App\Services\PresentationCatalog;
use Illuminate\Database\Seeder;

class PresentationSeeder extends Seeder
{
    public function run(PresentationCatalog $catalog): void
    {
        $catalog->initializeEmptyCompanies();
    }
}
