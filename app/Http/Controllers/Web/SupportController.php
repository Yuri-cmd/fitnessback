<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\SupportMessage;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupportController extends Controller
{
    public function show()
    {
        return view('support', ['subjects' => SupportMessage::SUBJECTS]);
    }

    /** Guarda el mensaje; SendSupportMessagesJob lo envía por correo en menos de un minuto. */
    public function send(Request $request)
    {
        $data = $request->validate([
            'name'    => 'required|string|max:100',
            'email'   => 'required|email|max:255',
            'subject' => ['required', Rule::in(array_keys(SupportMessage::SUBJECTS))],
            'message' => 'required|string|min:10|max:5000',
        ], [
            'required'    => 'Completa todos los campos.',
            'email'       => 'Revisa tu correo electrónico.',
            'message.min' => 'Cuéntanos un poco más: al menos 10 caracteres.',
            'max'         => 'Hay un texto demasiado largo.',
            'in'          => 'Elige un asunto de la lista.',
        ]);

        // El campo oculto «website» solo lo llenan los robots.
        if (! $request->filled('website')) {
            SupportMessage::create($data);
        }

        return back()->with('support_sent', true);
    }
}
