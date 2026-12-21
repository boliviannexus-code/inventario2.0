<?php

use App\Services\PresentationCatalog;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(PresentationCatalog::class)->initializeEmptyCompanies();
    }

    public function down(): void
    {
        // Preserve presentations that may already be linked to inventory or sales.
    }
};
