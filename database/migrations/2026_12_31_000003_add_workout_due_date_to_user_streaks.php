<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OLD = 'Llevas {racha} {dias} seguidos entrenando. ¡Hoy no puede ser la excepción! 💥';

    private const NEW = 'Llevas {racha} {dias} de entreno sin fallar. ¡Hoy no puede ser la excepción! 💥';

    public function up(): void
    {
        Schema::table('user_streaks', function (Blueprint $table) {
            // Último día para volver a entrenar sin perder la racha. Vacío: falta calcularla del historial.
            $table->date('workout_due_date')->nullable()->after('last_workout_date');
        });

        // La racha ya no son días de calendario seguidos.
        DB::table('notification_messages')->where('body', self::OLD)->update(['body' => self::NEW]);
    }

    public function down(): void
    {
        DB::table('notification_messages')->where('body', self::NEW)->update(['body' => self::OLD]);
        Schema::table('user_streaks', fn (Blueprint $table) => $table->dropColumn('workout_due_date'));
    }
};
