<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class NotificationSetting extends Model
{
    protected $fillable = [
        'user_id',
        'workout_reminder_enabled',
        'workout_reminder_time',
        'water_reminder_enabled',
        'water_reminder_times',
        'water_goal_glasses',
        'morning_motivation_enabled',
        'morning_motivation_time',
        'evening_motivation_enabled',
        'evening_motivation_time',
        'birthday_notification_enabled',
        'utc_offset',
        'training_days',
        'weigh_in_reminder_enabled',
        'weigh_in_reminder_time',
        'meal_reminder_enabled',
        'meal_reminder_time',
        'weekly_report_enabled',
        'checkin_reminder_enabled',
    ];

    protected $casts = [
        'workout_reminder_enabled'     => 'boolean',
        'water_reminder_enabled'       => 'boolean',
        'water_reminder_times'         => 'array',
        'water_goal_glasses'           => 'integer',
        'morning_motivation_enabled'   => 'boolean',
        'evening_motivation_enabled'   => 'boolean',
        'birthday_notification_enabled' => 'boolean',
        'utc_offset'                   => 'integer',
        'training_days'                => 'array',
        'weigh_in_reminder_enabled'    => 'boolean',
        'meal_reminder_enabled'        => 'boolean',
        'weekly_report_enabled'        => 'boolean',
        'checkin_reminder_enabled'     => 'boolean',
    ];

    /** Sin días elegidos, cualquiera puede ser de entrenamiento. */
    public function isTrainingDay(Carbon $day): bool
    {
        return ! $this->training_days || in_array($day->dayOfWeekIso, $this->training_days);
    }

    /**
     * Configuraciones cuya hora guardada en $column (o la hora fija $time) es
     * ahora mismo en la hora local de cada usuario. Sin zona horaria no se sabe
     * qué hora es para esa persona, así que no se le avisa.
     */
    public function scopeDueNow(Builder $query, ?string $column, ?string $time = null, bool $json = false): void
    {
        $offsets = self::query()->whereNotNull('utc_offset')->distinct()->pluck('utc_offset');

        $query->where(function (Builder $q) use ($offsets, $column, $time, $json) {
            $q->whereRaw('1 = 0');
            foreach ($offsets as $offset) {
                $now = now()->utcOffset($offset)->format('H:i');
                if ($column === null && $now !== $time) continue;

                $q->orWhere(function (Builder $w) use ($offset, $column, $now, $json) {
                    $w->where('utc_offset', $offset);
                    if ($column !== null) {
                        $json ? $w->whereJsonContains($column, $now) : $w->where($column, $now);
                    }
                });
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
