<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;

/** Hora local del usuario según el desfase que envía su teléfono. */
class UserClock
{
    public static function now(User $user): Carbon
    {
        $offset = $user->notificationSetting?->utc_offset;

        return $offset === null ? now() : now()->utcOffset($offset);
    }

    /** Mismo instante, en la zona en que se guardan las fechas. */
    public static function stored(Carbon $local): Carbon
    {
        return $local->copy()->setTimezone(config('app.timezone'));
    }

    /**
     * Inicio y fin del día local, listos para consultar la base.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function today(User $user): array
    {
        $now = self::now($user);

        return [self::stored($now->copy()->startOfDay()), self::stored($now->copy()->endOfDay())];
    }
}
