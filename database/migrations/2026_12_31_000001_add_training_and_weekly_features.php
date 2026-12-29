<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workout_set_logs', function (Blueprint $table) {
            // Repeticiones en reserva (0 a 3). Nulo si no se registró.
            $table->unsignedTinyInteger('rir')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            // Último día de la semana de descarga más reciente.
            $table->date('deload_until')->nullable();
        });

        Schema::create('favorite_meals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('name', 120);
            $table->string('meal_type', 20);
            $table->unsignedInteger('calories');
            $table->decimal('protein_g', 6, 1);
            $table->decimal('carbs_g', 6, 1);
            $table->decimal('fat_g', 6, 1);
            $table->json('items');
            $table->unsignedTinyInteger('score');
            $table->string('verdict', 20);
            $table->timestamps();

            $table->unique(['user_id', 'name']);
        });

        Schema::create('weekly_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->date('week_start');
            $table->json('stats');
            $table->json('analysis');
            $table->timestamps();

            $table->unique(['user_id', 'week_start']);
        });

        Schema::table('notification_settings', function (Blueprint $table) {
            // Minutos respecto a UTC del teléfono; nulo = hora del servidor.
            $table->smallInteger('utc_offset')->nullable();
            // Días ISO (1 = lunes). Nulo = todos los días.
            $table->json('training_days')->nullable();
            $table->boolean('weigh_in_reminder_enabled')->default(true);
            $table->string('weigh_in_reminder_time', 5)->default('07:30');
            $table->boolean('meal_reminder_enabled')->default(true);
            $table->string('meal_reminder_time', 5)->default('14:30');
            $table->boolean('weekly_report_enabled')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('notification_settings', function (Blueprint $table) {
            $table->dropColumn([
                'utc_offset', 'training_days', 'weigh_in_reminder_enabled', 'weigh_in_reminder_time',
                'meal_reminder_enabled', 'meal_reminder_time', 'weekly_report_enabled',
            ]);
        });
        Schema::dropIfExists('weekly_reports');
        Schema::dropIfExists('favorite_meals');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('deload_until'));
        Schema::table('workout_set_logs', fn (Blueprint $table) => $table->dropColumn('rir'));
    }
};
