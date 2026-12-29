<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FavoriteMeal extends Model
{
    protected $fillable = [
        'user_id', 'name', 'meal_type', 'calories', 'protein_g', 'carbs_g', 'fat_g', 'items', 'score', 'verdict',
    ];

    protected $casts = [
        'items' => 'array',
        'calories' => 'integer',
        'protein_g' => 'float',
        'carbs_g' => 'float',
        'fat_g' => 'float',
        'score' => 'integer',
    ];

    protected $hidden = ['user_id'];
}
