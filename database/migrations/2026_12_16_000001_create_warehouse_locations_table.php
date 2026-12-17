<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->integer('levels');
            $table->text('detail')->nullable();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE warehouse_locations ADD CHECK (levels > 0)');
        DB::statement('CREATE UNIQUE INDEX warehouse_locations_name_unique ON warehouse_locations (warehouse_id, lower(name))');
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_locations');
    }
};
