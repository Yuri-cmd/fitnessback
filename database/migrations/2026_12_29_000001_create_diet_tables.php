<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diet_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('goal'); // lose, maintain, gain
            $table->json('preferences')->nullable();
            $table->unsignedInteger('calories');
            $table->unsignedInteger('protein_g');
            $table->unsignedInteger('carbs_g');
            $table->unsignedInteger('fat_g');
            $table->json('plan');
            $table->timestamps();
        });

        Schema::create('meal_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->date('meal_date');
            $table->string('meal_type'); // breakfast, lunch, dinner, snack
            $table->string('name');
            $table->string('photo_path')->nullable();
            $table->unsignedInteger('calories');
            $table->decimal('protein_g', 6, 1);
            $table->decimal('carbs_g', 6, 1);
            $table->decimal('fat_g', 6, 1);
            $table->json('items')->nullable();
            $table->unsignedTinyInteger('score'); // 1-10
            $table->string('verdict'); // good, regular, improve
            $table->text('feedback');
            $table->timestamps();

            $table->index(['user_id', 'meal_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meal_logs');
        Schema::dropIfExists('diet_plans');
    }
};
