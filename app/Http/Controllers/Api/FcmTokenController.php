<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FcmToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FcmTokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'token'    => 'required|string',
            'platform' => 'sometimes|string|in:ios,android',
        ]);

        // El token identifica al teléfono: si cambió de cuenta, pasa a la que lo usa ahora.
        FcmToken::updateOrCreate(
            ['token' => $request->token],
            [
                'user_id'      => $request->user()->id,
                'platform'     => $request->input('platform', 'ios'),
                'last_seen_at' => now(),
            ]
        );

        return response()->json(['message' => 'Token guardado']);
    }

    public function destroy(Request $request): JsonResponse
    {
        $request->validate(['token' => 'required|string']);

        $request->user()->fcmTokens()
            ->where('token', $request->token)
            ->delete();

        return response()->json(['message' => 'Token eliminado']);
    }
}
