<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AzureSpeechUnavailable;
use App\Services\TtsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Throwable;

class TtsController extends Controller
{
    /** Audio mp3 con voz natural. La app usa la voz del navegador si esto falla. */
    public function show(Request $request, TtsService $tts)
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:400'],
            'lang' => ['required', 'in:en,es'],
            'slow' => ['nullable', 'boolean'],
            'provider' => ['nullable', 'in:azure,kokoro,brainy'],   // para comparar voces en Ajustes ("kokoro" = voz local)
        ]);
        abort_unless($tts->enabled(), 503, 'Voces naturales no configuradas.');

        try {
            // «en» = el idioma que se aprende; «es» = el del alumno (ver CurrentCourse::languageFor).
            $path = $tts->audio(trim($data['text']), app(\App\Support\CurrentCourse::class)->languageFor($data['lang']), (bool) ($data['slow'] ?? false), $data['provider'] ?? null);
        } catch (AzureSpeechUnavailable) {
            // Expected while Azure is down (already logged once by AzureSpeech): the app reads it with the phone's voice.
            return self::useDeviceVoice();
        } catch (Throwable $e) {
            report($e);

            return self::useDeviceVoice();
        }

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => 'audio/mpeg',
            'Cache-Control' => 'private, max-age=2592000',
        ]);
    }

    /**
     * No natural voice right now. Both clients already fall back on any non-200 answer
     * (web: the browser's voice; app: the text stays on screen), so this is a 503 with a clear message, never a 502.
     */
    private static function useDeviceVoice()
    {
        return response()->json([
            'message' => 'La voz natural no está disponible ahora mismo.',
            'fallback' => 'device',
        ], 503, ['Retry-After' => '60']);
    }
}
