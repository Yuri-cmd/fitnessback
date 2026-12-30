<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * El nombre con mayúscula inicial en cada palabra, aunque se haya escrito de otra forma:
     * «yuri MARROQUÍN» → «Yuri Marroquín». La app sigue la misma regla.
     */
    protected function name(): Attribute
    {
        return Attribute::get(fn (?string $name) => preg_replace_callback('/[^\s-]+/u', function (array $match) {
            $word = $match[0];
            $rest = mb_substr($word, 1);

            return mb_strtoupper(mb_substr($word, 0, 1)) . ($word === mb_strtoupper($word) ? mb_strtolower($rest) : $rest);
        }, trim((string) $name)));
    }

    /**
     * Get the user's profile.
     */
    public function profile()
    {
        return $this->hasOne(UserProfile::class);
    }

    /**
     * Get the user's weight logs.
     */
    public function weightLogs()
    {
        return $this->hasMany(WeightLog::class);
    }

    /**
     * Get the user's routines.
     */
    public function routines()
    {
        return $this->hasMany(Routine::class);
    }

    public function goals()
    {
        return $this->hasMany(Goal::class);
    }

    public function waterLogs()
    {
        return $this->hasMany(WaterLog::class);
    }

    public function achievements()
    {
        return $this->belongsToMany(Achievement::class)->withPivot('earned_at')->withTimestamps();
    }

    public function dietPlans()
    {
        return $this->hasMany(DietPlan::class);
    }

    public function progressCheckins()
    {
        return $this->hasMany(ProgressCheckin::class);
    }

    public function favoriteMeals()
    {
        return $this->hasMany(FavoriteMeal::class);
    }

    public function weeklyReports()
    {
        return $this->hasMany(WeeklyReport::class);
    }

    public function mealLogs()
    {
        return $this->hasMany(MealLog::class);
    }

    public function fcmTokens()
    {
        return $this->hasMany(FcmToken::class)->registered();
    }

    public function routineLogs()
    {
        return $this->hasMany(RoutineLog::class);
    }

    public function streak()
    {
        return $this->hasOne(UserStreak::class);
    }

    public function notificationSetting()
    {
        return $this->hasOne(NotificationSetting::class);
    }
}
