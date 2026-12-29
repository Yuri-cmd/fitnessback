<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MealLog extends Model
{
    protected $fillable = [
        'user_id', 'meal_date', 'meal_type', 'name', 'photo_path',
        'calories', 'protein_g', 'carbs_g', 'fat_g', 'items',
        'score', 'verdict', 'feedback',
    ];

    protected $casts = [
        'meal_date' => 'date:Y-m-d',
        'items' => 'array',
        'calories' => 'integer',
        'protein_g' => 'float',
        'carbs_g' => 'float',
        'fat_g' => 'float',
        'score' => 'integer',
    ];

    protected $hidden = ['photo_path', 'user_id'];

    protected $appends = ['has_photo'];

    public function getHasPhotoAttribute(): bool
    {
        return $this->photo_path !== null;
    }
}
