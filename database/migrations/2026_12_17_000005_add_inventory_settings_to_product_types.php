<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_types', function (Blueprint $table) {
            $table->renameColumn('is_active', 'active');
            $table->boolean('tracks_inventory')->default(true);
            $table->boolean('requires_batch')->default(false);
            $table->boolean('requires_expiration')->default(false);
        });

        DB::table('product_types')->where('code', 'SERVICE')->update(['tracks_inventory' => false]);
        DB::table('product_types')->whereIn('code', ['MEDICINE', 'SUPPLEMENT', 'COSMETIC'])
            ->update(['requires_batch' => true, 'requires_expiration' => true]);
        DB::table('product_types')->where('code', 'MEDICAL_DEVICE')->update(['requires_batch' => true]);
    }

    public function down(): void
    {
        Schema::table('product_types', function (Blueprint $table) {
            $table->renameColumn('active', 'is_active');
            $table->dropColumn(['tracks_inventory', 'requires_batch', 'requires_expiration']);
        });
    }
};
