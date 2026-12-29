<?php

namespace App\Services;

use App\Exceptions\GeminiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiService
{
    private const BASE_URL = 'https://generativelanguage.googleapis.com/v1beta/models';

    /**
     * Pide a Gemini una respuesta JSON que cumpla el esquema indicado.
     *
     * @param  array<int, array<string, mixed>>  $parts  Partes del mensaje (texto y/o imagen).
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public function json(string $system, array $parts, array $schema): array
    {
        $key = config('services.gemini.key');
        if (! $key) {
            throw new GeminiException('El asistente de nutrición no está configurado.');
        }

        @set_time_limit(150);

        try {
            $response = Http::withHeaders(['x-goog-api-key' => $key])
                // Cloudflare corta las peticiones a los 100 s.
                ->timeout(85)
                ->retry(2, 1500, fn ($e) => $e instanceof \Illuminate\Http\Client\RequestException
                    && in_array($e->response->status(), [429, 500, 503], true), throw: false)
                ->post(self::BASE_URL.'/'.config('services.gemini.model').':generateContent', [
                    'systemInstruction' => ['parts' => [['text' => $system]]],
                    'contents' => [['role' => 'user', 'parts' => $parts]],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'responseSchema' => $schema,
                        'temperature' => 0.4,
                    ],
                ]);
        } catch (ConnectionException $e) {
            Log::warning('Gemini sin conexión', ['error' => $e->getMessage()]);
            throw new GeminiException('El asistente tardó demasiado. Inténtalo de nuevo.');
        }

        if ($response->failed()) {
            Log::warning('Gemini error', ['status' => $response->status(), 'body' => $response->json('error.message')]);
            throw new GeminiException('El asistente no está disponible ahora. Inténtalo en unos minutos.');
        }

        $text = collect($response->json('candidates.0.content.parts', []))
            ->reject(fn ($part) => $part['thought'] ?? false)
            ->pluck('text')
            ->implode('');
        $data = json_decode($text, true);

        if (! is_array($data)) {
            Log::warning('Gemini respuesta no válida', ['finish' => $response->json('candidates.0.finishReason')]);
            throw new GeminiException('No pude interpretar la respuesta. Inténtalo de nuevo.');
        }

        return $data;
    }
}
