<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_details', fn (Blueprint $table) => $table->boolean('cost_by_total')->default(false));
    }

    public function down(): void
    {
        Schema::table('purchase_details', fn (Blueprint $table) => $table->dropColumn('cost_by_total'));
    }
};
