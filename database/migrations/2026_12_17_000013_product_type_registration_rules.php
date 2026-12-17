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
            $table->boolean('allows_fraction')->default(false);
            $table->boolean('requires_registration')->default(false);
        });
        DB::table('product_types')->whereIn('code', ['MEDICINE', 'STANDARD'])->update(['allows_fraction' => true]);
        DB::table('product_types')->where('code', 'MEDICINE')->update(['requires_registration' => true]);
    }

    public function down(): void
    {
        Schema::table('product_types', fn (Blueprint $table) => $table->dropColumn(['allows_fraction', 'requires_registration']));
    }
};
