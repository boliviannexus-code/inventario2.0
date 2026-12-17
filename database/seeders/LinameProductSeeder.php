<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Services\LinameProductImporter;
use Illuminate\Database\Seeder;
use RuntimeException;

class LinameProductSeeder extends Seeder
{
    public function run(LinameProductImporter $importer): void
    {
        if (Company::count() !== 1) {
            throw new RuntimeException('Seleccione una empresa con php artisan liname:importar ID_EMPRESA.');
        }
        $counts = $importer->import(Company::sole()->id);
        $this->command?->info("Se crearon {$counts['products']} productos y {$counts['variants']} variantes.");
    }
}
