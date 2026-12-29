<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Las versiones anteriores de la app enviaban como reps_done el objetivo de la
 * rutina, no lo que la persona hizo. reps_tracked marca las series cuyas reps
 * sí son reales, para que la sugerencia de carga no use datos inventados.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workout_set_logs', function (Blueprint $table) {
            $table->boolean('reps_tracked')->default(false)->after('reps_done');
        });
    }

    public function down(): void
    {
        Schema::table('workout_set_logs', function (Blueprint $table) {
            $table->dropColumn('reps_tracked');
        });
    }
};
