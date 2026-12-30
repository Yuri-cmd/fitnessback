<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FcmToken extends Model
{
    protected $fillable = ['user_id', 'token', 'platform', 'last_seen_at'];

    protected $casts = ['last_seen_at' => 'datetime'];

    /**
     * Teléfonos registrados en este servidor. Los tokens importados del servidor anterior no
     * cuentan: siguen recibiendo sus avisos desde allá y llegarían dos veces.
     */
    public function scopeRegistered(Builder $query): void
    {
        $query->whereNotNull('last_seen_at');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
