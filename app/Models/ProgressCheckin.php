<?php

namespace App\Models;

use App\Services\UserClock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class ProgressCheckin extends Model
{
    public const VIEWS = ['front', 'side', 'back'];

    private const INTERVAL_DAYS = 7;

    protected $fillable = ['user_id', 'weight', 'front_path', 'side_path', 'back_path', 'analysis'];

    protected $casts = [
        'weight' => 'float',
        'analysis' => 'array',
    ];

    protected $hidden = ['user_id', 'front_path', 'side_path', 'back_path'];

    /** Día en que toca el siguiente control, desde las 00:00 en hora local del usuario. */
    public function nextDueAt(User $user): Carbon
    {
        return UserClock::local($user, $this->created_at)->startOfDay()->addDays(self::INTERVAL_DAYS);
    }

    /** @return string[] */
    public function photoPaths(): array
    {
        return array_map(fn (string $view) => $this->{"{$view}_path"}, self::VIEWS);
    }
}
