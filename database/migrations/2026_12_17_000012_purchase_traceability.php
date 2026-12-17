<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_details', function (Blueprint $table) {
            $table->string('batch_number')->nullable();
            $table->date('expires_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_details', fn (Blueprint $table) => $table->dropColumn(['batch_number', 'expires_on']));
    }
};
