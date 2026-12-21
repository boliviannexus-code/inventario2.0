<?php

use App\Models\Company;
use App\Services\MeasurementUnitCatalog;
use App\Services\PresentationCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('presentations', function (Blueprint $table) {
            $table->boolean('is_template')->default(true);
            $table->foreignId('measurement_unit_id')->nullable()->constrained()->nullOnDelete();
        });
        DB::table('presentations')->whereIn('id', DB::table('product_presentations')->select('presentation_id'))
            ->update(['is_template' => false]);
        foreach (Company::query()->pluck('id') as $companyId) {
            app(MeasurementUnitCatalog::class)->initialize($companyId, preserveExisting: true);
            app(PresentationCatalog::class)->installTemplates($companyId);
        }
    }

    public function down(): void
    {
        Schema::table('presentations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('measurement_unit_id');
            $table->dropColumn('is_template');
        });
    }
};
