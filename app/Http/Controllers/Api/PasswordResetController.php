<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\PasswordCodeMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Recuperar la contraseña con un código de 6 dígitos que llega por correo. */
class PasswordResetController extends Controller
{
    private const MINUTES = 15;

    private const CODES_PER_HOUR = 3;

    private const TRIES_PER_HOUR = 10;

    public function sendCode(Request $request)
    {
        $email = $request->validate(['email' => 'required|string|email|max:255'])['email'];

        // Con «log» el correo todavía no está configurado: mejor decirlo que dejar esperando un código.
        if (config('mail.default') === 'log') return $this->mailUnavailable();

        if (RateLimiter::hit($this->key('codes', $email), 3600) > self::CODES_PER_HOUR) {
            return response()->json(['message' => 'Ya te enviamos varios códigos. Espera un rato antes de pedir otro.'], 429);
        }

        if ($user = User::where('email', $email)->first()) {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $user->email],
                ['token' => Hash::make($code), 'created_at' => now()],
            );
            try {
                Mail::to($user->email)->send(new PasswordCodeMail(explode(' ', $user->name)[0], $code, self::MINUTES));
            } catch (\Throwable $e) {
                Log::error('PasswordCodeMail: ' . $e->getMessage());
                RateLimiter::decrement($this->key('codes', $email), 3600);

                return $this->mailUnavailable();
            }
        }

        // La misma respuesta exista o no la cuenta, para no revelar quién usa la app.
        return response()->json(['message' => 'Si hay una cuenta con ese correo, te enviamos un código.']);
    }

    public function reset(Request $request)
    {
        $data = $request->validate([
            'email'    => 'required|string|email|max:255',
            'code'     => 'required|string|max:10',
            'password' => 'required|string|min:8|max:255',
        ]);

        // Se cuenta antes de comprobar: así tampoco sirve probar muchos códigos a la vez.
        $tries = $this->key('tries', $data['email']);
        if (RateLimiter::hit($tries, 3600) > self::TRIES_PER_HOUR) {
            return response()->json(['message' => 'Demasiados intentos. Espera un rato y pide un código nuevo.'], 429);
        }

        $sent = DB::table('password_reset_tokens')->where('email', $data['email'])->first();
        $user = User::where('email', $data['email'])->first();
        if (! $user || ! $sent
            || Carbon::parse($sent->created_at)->addMinutes(self::MINUTES)->isPast()
            || ! Hash::check($data['code'], $sent->token)) {
            throw ValidationException::withMessages(['code' => ['El código no es correcto o ya venció.']]);
        }

        $user->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
        DB::table('password_reset_tokens')->where('email', $data['email'])->delete();
        RateLimiter::clear($tries);

        // Quien tuviera la contraseña anterior queda fuera, en la app y en la web.
        $user->tokens()->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();

        return response()->json([
            'token' => $user->createToken('auth_token')->plainTextToken,
            'name'  => $user->name,
        ]);
    }

    private function key(string $what, string $email): string
    {
        return "password-{$what}:" . Str::lower($email);
    }

    private function mailUnavailable()
    {
        return response()->json([
            'message' => 'Ahora no podemos enviar correos. Escríbenos a ' . config('mail.support_address') . ' y te ayudamos.',
        ], 503);
    }
}
