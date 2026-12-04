<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Natural voices to read words, phrases and tips. Provider order (3-dec-2026, «una sola Brainy», zero spend):
 *   1. Brainy's local voice server (brainy-tts on this PC, Piper: free, ~0.05 s per phrase).
 *   2. Kokoro (only if KOKORO_URL is set).
 *   3. Azure (only if the key works; AzureSpeech is the circuit breaker).
 *   4. Nothing works → AzureSpeechUnavailable → the controller answers 503 {fallback: "device"}.
 * Every audio is kept in storage/app/tts (mp3): the same phrase is never generated twice.
 */
class TtsService
{
    /** Voz por idioma. Se pueden cambiar en el .env. */
    public function voices(): array
    {
        return [
            'en' => config('vocab.tts.voice_en', 'en-US-AvaMultilingualNeural'),
            'es' => config('vocab.tts.voice_es', 'es-MX-DaliaNeural'),
        ];
    }

    public function enabled(): bool
    {
        return (bool) config('vocab.tts.enabled', true)
            && ($this->brainyUp() || filled(config('vocab.azure_speech.key')) || $this->localUp());
    }

    /** Is Brainy's voice server on? (remembered 1 min so we don't ask on every phrase) */
    public function brainyUp(): bool
    {
        $url = config('vocab.tts.brainy_url');
        if (blank($url)) {
            return false;
        }

        return Cache::remember('tts:brainy-up', 60, function () use ($url) {
            try {
                return Http::connectTimeout(1)->timeout(2)->get(rtrim($url, '/').'/health')->successful();
            } catch (\Throwable) {
                return false;
            }
        });
    }

    /** ¿Está encendida la voz local? (se recuerda 1 min para no preguntar en cada frase) */
    public function localUp(): bool
    {
        $url = config('vocab.tts.local_url');
        if (blank($url)) {
            return false;
        }

        return Cache::remember('tts:local-up', 60, function () use ($url) {
            try {
                return Http::connectTimeout(1)->timeout(2)->get(rtrim($url, '/').'/health')->successful();
            } catch (\Throwable) {
                return false;
            }
        });
    }

    /** Proveedor para esta frase: "kokoro" (local) si está encendido, si no "azure". */
    public function provider(?string $wanted = null): string
    {
        $azure = filled(config('vocab.azure_speech.key'));
        if ($wanted === 'azure' && $azure) {
            return 'azure';
        }
        if ($wanted === 'kokoro' || ! $azure) {
            return 'kokoro';
        }

        return $this->localUp() ? 'kokoro' : 'azure';
    }

    /**
     * @param  ?string  $provider  null = best available; "brainy"/"kokoro" = only a local voice (compare in Settings); "azure" = only Azure.
     * @return string ruta del mp3 dentro del disco "local"
     */
    public function audio(string $text, string $lang, bool $slow = false, ?string $provider = null): string
    {
        $lang = $lang === 'es' ? 'es' : 'en';
        if ($provider !== 'azure' && $this->brainyUp()) {
            try {
                return $this->brainy($text, $lang, $slow);
            } catch (\Throwable $e) {
                Cache::put('tts:brainy-up', false, 60);   // it went down: one minute with the next provider
                report($e);
            }
        }
        if ($provider === 'brainy') {
            throw new AzureSpeechUnavailable('La voz de Brainy no responde.');
        }
        if ($this->provider($provider) === 'kokoro') {
            try {
                return $this->local($text, $lang, $slow);
            } catch (\Throwable $e) {
                Cache::put('tts:local-up', false, 60);   // se apagó: un minuto con Azure
                if ($provider === 'kokoro' || blank(config('vocab.azure_speech.key'))) {
                    throw $e;
                }
            }
        }
        $voice = $this->voices()[$lang];
        // El idioma que se aprende (el del curso) se lee algo más despacio: -5%, y -30% en lento.
        // El idioma del alumno va normal, y -20% en lento con pausas en comas y puntos (para las escenas AID).
        $learning = $lang === app(\App\Support\CurrentCourse::class)->course()->learn;
        $rate = $slow ? ($learning ? '-30%' : '-20%') : ($learning ? '-5%' : '0%');
        $path = 'tts/'.hash('sha256', $voice.'|'.$rate.'|'.$text).'.mp3';

        if (Storage::disk('local')->exists($path)) {
            @touch(Storage::disk('local')->path($path));   // usado hoy: tts:prune no lo borra por viejo

            return $path;
        }

        $xmlLang = $lang === 'es' ? 'es-MX' : 'en-US';
        $ssml = '<speak version="1.0" xml:lang="'.$xmlLang.'"><voice name="'.$voice.'">'
            .'<prosody rate="'.$rate.'">'.$this->body($text, $slow).'</prosody></voice></speak>';

        // Azure failed a moment ago (rejected key, outage, timeout): don't wait for it again.
        // The local voice answers if it is on; if not, the app uses the phone's voice.
        $azure = app(AzureSpeech::class);
        if (! $azure->available()) {
            return $this->localOrGiveUp($text, $lang, $slow, $provider);
        }
        $region = config('vocab.azure_speech.region');
        try {
            $response = Http::connectTimeout(3)->timeout(8)->withHeaders([
                'Ocp-Apim-Subscription-Key' => config('vocab.azure_speech.key'),
                'X-Microsoft-OutputFormat' => 'audio-24khz-48kbitrate-mono-mp3',
                'User-Agent' => 'word-to-word',
            ])->withBody($ssml, 'application/ssml+xml')
                ->post("https://{$region}.tts.speech.microsoft.com/cognitiveservices/v1");
        } catch (ConnectionException) {
            $azure->trip(0);   // no network or no answer

            return $this->localOrGiveUp($text, $lang, $slow, $provider);
        }

        if (! $response->successful() || $response->body() === '') {
            if (AzureSpeech::isOutage($response->status())) {
                $azure->trip($response->status());

                return $this->localOrGiveUp($text, $lang, $slow, $provider);
            }
            throw new RuntimeException('Azure TTS respondió '.$response->status());
        }
        $azure->recovered();

        Storage::disk('local')->put($path, $response->body());
        AiUsage::tts($text);   // solo cuando Azure genera audio nuevo (lo cacheado y Kokoro no cuestan)

        return $path;
    }

    /** Azure can not be used: the local voice if it is on, otherwise give up (the app uses the phone's voice). */
    private function localOrGiveUp(string $text, string $lang, bool $slow, ?string $provider): string
    {
        if ($provider !== 'azure' && $this->localUp()) {
            try {
                return $this->local($text, $lang, $slow);
            } catch (\Throwable) {
                Cache::put('tts:local-up', false, 60);
            }
        }

        throw new AzureSpeechUnavailable('Voz natural no disponible ahora.');
    }

    /**
     * Brainy's voice server (brainy-tts, 127.0.0.1:8190): Piper voices, mp3. Never a cloned voice: we ask by a
     * public voice name (W2W_TTS_VOICE / W2W_TTS_VOICE_ES) and lang, and the server never picks a cloned voice that way.
     * Speed like the Azure voice: the language being learned a bit slower (0.95, slow 0.7), the student's own 1.0 / 0.8.
     */
    private function brainy(string $text, string $lang, bool $slow): string
    {
        $voice = (string) config($lang === 'es' ? 'vocab.tts.brainy_voice_es' : 'vocab.tts.brainy_voice_en');
        $learning = $lang === app(\App\Support\CurrentCourse::class)->course()->learn;
        $speed = $slow ? ($learning ? 0.7 : 0.8) : ($learning ? 0.95 : 1.0);
        $path = 'tts/'.hash('sha256', 'brainy|'.$voice.'|'.$speed.'|'.$text).'.mp3';
        if (Storage::disk('local')->exists($path)) {
            @touch(Storage::disk('local')->path($path));

            return $path;
        }
        $res = Http::connectTimeout(1)->timeout(15)->post(rtrim(config('vocab.tts.brainy_url'), '/').'/synthesize', [
            'text' => $text, 'voice' => $voice, 'lang' => $lang, 'speed' => $speed, 'format' => 'mp3',
        ]);
        if (! $res->successful() || $res->body() === '' || ! str_contains((string) $res->header('Content-Type'), 'audio/mpeg')) {
            throw new RuntimeException('La voz de Brainy respondió '.$res->status());
        }
        Storage::disk('local')->put($path, $res->body());

        return $path;
    }

    /** Voz local Kokoro (tts-local/server.py en este Mac). */
    private function local(string $text, string $lang, bool $slow): string
    {
        $path = 'tts/'.hash('sha256', 'kokoro|'.$lang.'|'.($slow ? 1 : 0).'|'.$text).'.mp3';
        if (Storage::disk('local')->exists($path)) {
            @touch(Storage::disk('local')->path($path));

            return $path;
        }
        $res = Http::connectTimeout(1)->timeout(20)->post(rtrim(config('vocab.tts.local_url'), '/').'/tts', compact('text', 'lang', 'slow'));
        if (! $res->successful() || $res->body() === '') {
            throw new RuntimeException('La voz local respondió '.$res->status());
        }
        Storage::disk('local')->put($path, $res->body());

        return $path;
    }

    /** Texto escapado; en modo lento agrega pausas después de comas, dos puntos y puntos. */
    private function body(string $text, bool $slow): string
    {
        $safe = htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        if (! $slow) {
            return $safe;
        }

        return preg_replace(
            ['/([,;:])\s+/u', '/([.!?¡¿])\s+/u'],
            ['$1<break time="350ms"/> ', '$1<break time="650ms"/> '],
            $safe
        );
    }
}
