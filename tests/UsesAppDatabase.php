<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Base en memoria con las tablas de la app, sin las migraciones que solo funcionan en MySQL. */
trait UsesAppDatabase
{
    protected function migrateApp(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        foreach ([
            '0001_01_01_000000_create_users_table',
            '0001_01_01_000001_create_cache_table',
            '2026_04_14_143139_create_user_profiles_table',
            '2026_04_14_143140_create_weight_logs_table',
            '2026_04_14_143141_create_routines_table',
            '2026_04_14_143144_create_routine_logs_table',
            '2026_04_14_143446_create_personal_access_tokens_table',
            '2026_04_14_154045_create_exercises_base_table',
            '2026_04_14_154257_create_routine_exercise_table',
            '2026_05_14_000001_create_workout_set_logs_table',
            '2026_05_14_000002_add_logged_at_to_weight_logs_table',
            '2026_05_14_182230_add_sort_order_to_routine_exercise_table',
            '2026_05_14_212618_add_extra_fields_to_user_profiles_table',
            '2026_05_14_212619_create_water_logs_table',
            '2026_05_14_212621_create_achievements_table',
            '2026_05_14_212623_create_achievement_user_table',
            '2026_05_16_100000_create_fcm_tokens_table',
            '2026_05_19_000001_create_user_streaks_table',
            '2026_05_19_000002_create_notification_settings_table',
            '2026_05_20_000001_add_motivation_fields_to_notification_settings_table',
            '2026_05_20_000002_create_notification_messages_table',
            '2026_05_20_000003_create_notification_types_table',
            '2026_05_22_173316_add_soft_deletes_to_users_table',
            '2026_05_23_000001_add_archived_at_to_routines_table',
            '2026_05_23_000002_add_warmup_fields_to_routine_exercise_table',
            '2026_05_29_000001_add_superset_group_to_routine_exercise',
            '2026_06_18_000001_add_rest_seconds_to_routine_exercise_table',
            '2026_12_29_000001_create_diet_tables',
            '2026_12_30_000001_add_reps_tracked_to_workout_set_logs',
            '2026_12_30_000002_add_adjustment_fields_to_diet_plans',
            '2026_12_30_000003_create_progress_checkins_table',
            '2026_12_31_000001_add_training_and_weekly_features',
            '2026_12_31_000002_add_push_fields',
            '2026_12_31_000003_add_workout_due_date_to_user_streaks',
            '2026_12_31_000004_explain_volume_achievement',
            '2026_12_31_000005_create_support_messages_table',
        ] as $migration) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$migration}.php"]);
        }
        // La migración que agrega esta columna es exclusiva de MySQL.
        Schema::table('notification_messages', fn (Blueprint $t) => $t->unsignedBigInteger('notification_type_id')->nullable());
        config(['services.gemini.key' => 'test-key', 'services.gemini.models' => 'm1']);
    }
}
