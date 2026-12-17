<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('measurement_units', function (Blueprint $table) {
            $table->string('type', 40)->default('Cantidad');
        });

        foreach ([
            'Empaque' => ['Caja', 'Blíster', 'Frasco', 'Tubo', 'Paquete'],
            'Masa' => ['Kilogramo', 'Gramo', 'Miligramo', 'Microgramo'],
            'Volumen' => ['Litro', 'Mililitro'],
            'Actividad biológica' => ['Unidad internacional'],
            'Proporción' => ['Porcentaje'],
            'Longitud' => ['Metro'],
        ] as $type => $names) {
            DB::table('measurement_units')->whereIn('name', $names)->update(['type' => $type]);
        }
    }

    public function down(): void
    {
        Schema::table('measurement_units', fn (Blueprint $table) => $table->dropColumn('type'));
    }
};
