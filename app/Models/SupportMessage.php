<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un mensaje del formulario web de Soporte. Se guarda antes de enviarlo, así que no se pierde. */
class SupportMessage extends Model
{
    public const SUBJECTS = [
        'bug' => 'Reportar un error',
        'account' => 'Problema con mi cuenta',
        'feature' => 'Sugerencia de mejora',
        'data' => 'Solicitud de eliminación de datos',
        'other' => 'Otro',
    ];

    protected $fillable = ['name', 'email', 'subject', 'message', 'emailed_at'];

    protected $casts = ['emailed_at' => 'datetime'];
}
