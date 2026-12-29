<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('diet_plans', function (Blueprint $table) {
            // Calorías calculadas por la fórmula al crear el plan; la diferencia
            // con `calories` es el ajuste acumulado según el progreso real.
            $table->unsignedInteger('base_calories')->nullable()->after('calories');
            $table->timestamp('adjusted_at')->nullable()->after('plan');
            $table->json('adjustments')->nullable()->after('adjusted_at');
        });
    }

    public function down(): void
    {
        Schema::table('diet_plans', function (Blueprint $table) {
            $table->dropColumn(['base_calories', 'adjusted_at', 'adjustments']);
        });
    }
};
