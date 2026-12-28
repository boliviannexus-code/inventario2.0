<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::table('users')->update(['cash_code_hash' => null, 'cash_code_fingerprint' => null]);
            Schema::table('users', function (Blueprint $table): void {
                $table->dropUnique(['cash_code_fingerprint']);
                $table->unique(['company_id', 'cash_code_fingerprint'], 'users_company_cash_pin_unique');
            });
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Los PIN restablecidos no se pueden recuperar.');
    }
};
