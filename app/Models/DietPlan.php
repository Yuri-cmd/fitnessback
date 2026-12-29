<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DietPlan extends Model
{
    protected $fillable = [
        'user_id', 'goal', 'preferences',
        'calories', 'base_calories', 'protein_g', 'carbs_g', 'fat_g', 'plan',
        'adjusted_at', 'adjustments',
    ];

    protected $casts = [
        'preferences' => 'array',
        'plan' => 'array',
        'adjustments' => 'array',
        'adjusted_at' => 'datetime',
        'base_calories' => 'integer',
        'calories' => 'integer',
        'protein_g' => 'integer',
        'carbs_g' => 'integer',
        'fat_g' => 'integer',
    ];
}
