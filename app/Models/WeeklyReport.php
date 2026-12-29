<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WeeklyReport extends Model
{
    protected $fillable = ['user_id', 'week_start', 'stats', 'analysis'];

    protected $casts = [
        'week_start' => 'date:Y-m-d',
        'stats' => 'array',
        'analysis' => 'array',
    ];

    protected $hidden = ['user_id'];
}
