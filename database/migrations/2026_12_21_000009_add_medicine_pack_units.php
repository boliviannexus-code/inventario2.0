<?php

use App\Models\Company;
use App\Services\MeasurementUnitCatalog;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $catalog = app(MeasurementUnitCatalog::class);
        foreach (Company::query()->pluck('id')->push(null) as $companyId) {
            $catalog->initialize($companyId, preserveExisting: true);
        }
    }

    public function down(): void
    {
        // Existing variants may already reference these units.
    }
};
