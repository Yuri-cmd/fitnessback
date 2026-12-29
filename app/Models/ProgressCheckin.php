<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProgressCheckin extends Model
{
    public const VIEWS = ['front', 'side', 'back'];

    protected $fillable = ['user_id', 'weight', 'front_path', 'side_path', 'back_path', 'analysis'];

    protected $casts = [
        'weight' => 'float',
        'analysis' => 'array',
    ];

    protected $hidden = ['user_id', 'front_path', 'side_path', 'back_path'];

    /** @return string[] */
    public function photoPaths(): array
    {
        return array_map(fn (string $view) => $this->{"{$view}_path"}, self::VIEWS);
    }
}
