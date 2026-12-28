<?php

use App\Support\CashCode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('cash_code_hash')->nullable();
            $table->string('cash_code_fingerprint', 64)->nullable()->unique();
        });

        DB::table('users')->whereNotNull('cash_code')->orderBy('id')->chunkById(100, function ($users): void {
            foreach ($users as $user) {
                DB::table('users')->where('id', $user->id)->update([
                    'cash_code_hash' => Hash::make(CashCode::normalize($user->cash_code)),
                    'cash_code_fingerprint' => CashCode::fingerprint($user->cash_code),
                ]);
            }
        });

        DB::table('audits')->where('auditable_type', 'App\\Models\\User')->orderBy('id')->chunkById(100, function ($audits): void {
            foreach ($audits as $audit) {
                $changes = [];
                foreach (['old_values', 'new_values'] as $column) {
                    $values = json_decode($audit->$column ?? '', true);
                    if (is_array($values) && array_key_exists('cash_code', $values)) {
                        unset($values['cash_code']);
                        $changes[$column] = json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    }
                }
                if ($changes !== []) DB::table('audits')->where('id', $audit->id)->update($changes);
            }
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['cash_code']);
            $table->dropColumn('cash_code');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('No se pueden recuperar los códigos secretos a partir de sus hashes.');
    }
};
