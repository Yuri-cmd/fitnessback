<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class UserStreak extends Model
{
    protected $fillable = [
        'user_id',
        'workout_streak',
        'water_streak',
        'best_workout_streak',
        'best_water_streak',
        'last_workout_date',
        'last_water_date',
    ];

    protected $casts = [
        'last_workout_date' => 'date',
        'last_water_date'   => 'date',
    ];

    /**
     * Suma un día cumplido ('workout' o 'water'). Contarlo dos veces no cambia nada, y si el
     * día anterior no se cumplió la racha empieza de nuevo.
     */
    public function countDay(string $type, Carbon $day): void
    {
        $last = $this->{"last_{$type}_date"}?->toDateString();
        if ($last === $day->toDateString()) return;

        $streak = $last === $day->copy()->subDay()->toDateString() ? $this->{"{$type}_streak"} + 1 : 1;
        $this->{"{$type}_streak"} = $streak;
        $this->{"best_{$type}_streak"} = max($streak, (int) $this->{"best_{$type}_streak"});
        $this->{"last_{$type}_date"} = $day->toDateString();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
