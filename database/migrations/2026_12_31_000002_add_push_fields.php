<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fcm_tokens', function (Blueprint $table) {
            // Última vez que la app se registró en este servidor. Nulo = token importado del anterior.
            $table->timestamp('last_seen_at')->nullable();
        });

        Schema::table('notification_settings', function (Blueprint $table) {
            $table->boolean('checkin_reminder_enabled')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('fcm_tokens', fn (Blueprint $table) => $table->dropColumn('last_seen_at'));
        Schema::table('notification_settings', fn (Blueprint $table) => $table->dropColumn('checkin_reminder_enabled'));
    }
};
