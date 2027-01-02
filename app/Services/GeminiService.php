<?php

namespace App\Services;

use App\Exceptions\GeminiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GeminiService
{
    private const BASE_URL = 'https://generativelanguage.googleapis.com/v1beta/models';

    /** Cloudflare corta a los 100 s: todo el intento debe terminar antes. */
    private const TOTAL_BUDGET_SECONDS = 80;

    /** Lo normal son 2 a 10 s. Un modelo que tarda más está colgado: se prueba el siguiente. */
    private const ATTEMPT_SECONDS = 40;

    /** Saturación o error temporal: se prueba el siguiente modelo. */
    private const TEMPORARY = [429, 500, 502, 503, 504];

    /**
     * Pide a Gemini una respuesta JSON que cumpla el esquema indicado.
     * Si un modelo está saturado, prueba el siguiente de la lista.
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

        @set_time_limit(self::TOTAL_BUDGET_SECONDS + 20);
        $deadline = microtime(true) + self::TOTAL_BUDGET_SECONDS;

        foreach ($this->models() as $model) {
            $remaining = (int) floor($deadline - microtime(true));
            if ($remaining < 10) {
                break;
            }

            try {
                $response = Http::withHeaders(['x-goog-api-key' => $key])
                    ->connectTimeout(10)
                    ->timeout(min($remaining, self::ATTEMPT_SECONDS))
                    ->post(self::BASE_URL."/{$model}:generateContent", [
                        'systemInstruction' => ['parts' => [['text' => $system]]],
                        'contents' => [['role' => 'user', 'parts' => $parts]],
                        'generationConfig' => [
                            'responseMimeType' => 'application/json',
                            'responseSchema' => $schema,
                            'temperature' => 0.4,
                            'thinkingConfig' => ['thinkingLevel' => config('services.gemini.thinking')],
                        ],
                    ]);
            } catch (ConnectionException $e) {
                Log::warning('Gemini sin respuesta', ['model' => $model, 'error' => $e->getMessage()]);

                continue;
            }

            if (in_array($response->status(), self::TEMPORARY, true)) {
                Log::warning('Gemini saturado', [
                    'model' => $model,
                    'status' => $response->status(),
                    'body' => Str::limit((string) $response->json('error.message'), 400),
                ]);

                continue;
            }

            if ($response->failed()) {
                Log::warning('Gemini error', [
                    'model' => $model,
                    'status' => $response->status(),
                    'body' => $response->json('error.message'),
                ]);
                throw new GeminiException('El asistente no está disponible ahora. Inténtalo en unos minutos.');
            }

            $text = collect($response->json('candidates.0.content.parts', []))
                ->reject(fn ($part) => $part['thought'] ?? false)
                ->pluck('text')
                ->implode('');
            $data = json_decode($text, true);

            if (is_array($data)) {
                return $data;
            }

            Log::warning('Gemini respuesta no válida', [
                'model' => $model,
                'finish' => $response->json('candidates.0.finishReason'),
            ]);
        }

        throw new GeminiException('El asistente está muy ocupado ahora. Inténtalo en un momento.');
    }

    /** @return string[] */
    private function models(): array
    {
        return array_values(array_filter(array_map(
            'trim',
            explode(',', (string) config('services.gemini.models'))
        )));
    }
}
