<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;

/** Hora local del usuario según el desfase que envía su teléfono. */
class UserClock
{
    /** Su teléfono ya informó la hora local. Si no, se usa la del servidor. */
    public static function isKnown(User $user): bool
    {
        return $user->notificationSetting?->utc_offset !== null;
    }

    public static function now(User $user): Carbon
    {
        return self::local($user, now());
    }

    /** El mismo instante, expresado en la hora local del usuario. */
    public static function local(User $user, Carbon $at): Carbon
    {
        $offset = $user->notificationSetting?->utc_offset;

        return $offset === null ? $at->copy() : $at->copy()->utcOffset($offset);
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
