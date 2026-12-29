<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DietPlan extends Model
{
    protected $fillable = [
        'user_id', 'goal', 'preferences',
        'calories', 'protein_g', 'carbs_g', 'fat_g', 'plan',
    ];

    protected $casts = [
        'preferences' => 'array',
        'plan' => 'array',
        'calories' => 'integer',
        'protein_g' => 'integer',
        'carbs_g' => 'integer',
        'fat_g' => 'integer',
    ];
}
