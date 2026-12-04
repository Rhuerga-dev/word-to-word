<?php

namespace App\Services;

use App\Support\CurrentCourse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Natural voices to read words, phrases and tips. Provider order (3-dec-2026, Azure F0 = free tier):
 *   0. Already saved by any provider → served as is (Azure is never asked twice for the same phrase).
 *   1. Azure (only if the key is set and the circuit breaker in AzureSpeech is closed; 429 / quota used up opens it).
 *   2. Brainy's local voice server (brainy-tts on this PC; voice W2W_TTS_VOICE, en_male by default).
 *   3. Kokoro (only if KOKORO_URL is set).
 *   4. Nothing works → AzureSpeechUnavailable → the controller answers 503 {fallback: "device"}.
 * TTS_AZURE_FIRST=false in .env puts the local voices first again (Azure only as a backup).
 * Every audio is kept in storage/app/tts (mp3): the same phrase is never generated twice.
 * Cache keys always contain the provider and the voice (Azure's voice names are Azure-only, e.g. en-US-AvaMultilingualNeural),
 * so changing the voice never serves an old audio. Next to each new mp3 a small <hash>.json says who made it
 * (provider, voice, lang, speed, created_at): `tts:purge` uses it to delete one voice's audios only.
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

    /**
     * @param  ?string  $provider  null = best available; "brainy"/"kokoro" = only a local voice (compare in Settings); "azure" = only Azure.
     * @return string ruta del mp3 dentro del disco "local"
     */
    public function audio(string $text, string $lang, bool $slow = false, ?string $provider = null): string
    {
        $lang = $lang === 'es' ? 'es' : 'en';
        $path = match (true) {
            $provider === 'azure' => $this->azure($text, $lang, $slow),
            $provider !== null => $this->localVoice($text, $lang, $slow, $provider),
            (bool) config('vocab.tts.azure_first', true) => $this->anyCached($text, $lang, $slow)
                ?? $this->azure($text, $lang, $slow)
                ?? $this->localVoice($text, $lang, $slow, null),
            default => $this->localVoice($text, $lang, $slow, null) ?? $this->azure($text, $lang, $slow),
        };

        // Nothing could speak: the controller answers 503 {fallback: "device"} and the app uses the phone's voice.
        return $path ?? throw new AzureSpeechUnavailable('Voz natural no disponible ahora.');
    }

    /**
     * Already saved by ANY provider (current voices)? Then it is served without asking anyone:
     * the free Azure quota (F0) is never spent on a phrase we already have.
     */
    private function anyCached(string $text, string $lang, bool $slow): ?string
    {
        foreach ([$this->azurePath($text, $lang, $slow), $this->brainyPath($text, $lang, $slow), $this->kokoroPath($text, $lang, $slow)] as $path) {
            if ($this->cached($path)) {
                return $path;
            }
        }

        return null;
    }

    /** Local voices: Brainy (brainy-tts) first, then Kokoro (KOKORO_URL). null = none answered. */
    private function localVoice(string $text, string $lang, bool $slow, ?string $provider): ?string
    {
        if ($this->brainyUp()) {
            try {
                return $this->brainy($text, $lang, $slow);
            } catch (\Throwable $e) {
                Cache::put('tts:brainy-up', false, 60);   // it went down: one minute with the next provider
                report($e);
            }
        }
        if ($provider !== 'brainy' && $this->localUp()) {
            try {
                return $this->local($text, $lang, $slow);
            } catch (\Throwable) {
                Cache::put('tts:local-up', false, 60);   // se apagó: un minuto sin ella
            }
        }

        return null;
    }

    /** The Azure voice name and speaking rate for this phrase. */
    private function azureVoice(string $lang, bool $slow): array
    {
        // El idioma que se aprende (el del curso) se lee algo más despacio: -5%, y -30% en lento.
        // El idioma del alumno va normal, y -20% en lento con pausas en comas y puntos (para las escenas AID).
        $learning = $lang === app(CurrentCourse::class)->course()->learn;

        return [$this->voices()[$lang], $slow ? ($learning ? '-30%' : '-20%') : ($learning ? '-5%' : '0%')];
    }

    private function azurePath(string $text, string $lang, bool $slow): string
    {
        [$voice, $rate] = $this->azureVoice($lang, $slow);

        // Old key without the «azure|» prefix on purpose: keeps every audio Azure already made.
        return 'tts/'.hash('sha256', $voice.'|'.$rate.'|'.$text).'.mp3';
    }

    /**
     * Azure through the circuit breaker (AzureSpeech). null = can not be used now (no key, circuit open,
     * quota used up, outage, timeout or an unexpected error): the caller moves on to the local voice at once.
     */
    private function azure(string $text, string $lang, bool $slow): ?string
    {
        $path = $this->azurePath($text, $lang, $slow);
        if ($this->cached($path)) {
            return $path;   // already made: never asked again (it also plays while Azure is down)
        }
        $azure = app(AzureSpeech::class);
        if (! $azure->available()) {
            return null;
        }

        [$voice, $rate] = $this->azureVoice($lang, $slow);
        $xmlLang = $lang === 'es' ? 'es-MX' : 'en-US';
        $ssml = '<speak version="1.0" xml:lang="'.$xmlLang.'"><voice name="'.$voice.'">'
            .'<prosody rate="'.$rate.'">'.$this->body($text, $slow).'</prosody></voice></speak>';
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

            return null;
        }

        if (! $response->successful() || $response->body() === '') {
            if (AzureSpeech::isOutage($response->status())) {
                $azure->trip($response->status(), $response->body());   // 429 / 403 quota / bad key / 5xx

                return null;
            }
            report(new RuntimeException('Azure TTS respondió '.$response->status()));

            return null;
        }
        $azure->recovered();

        $this->keep($path, $response->body(), ['provider' => 'azure', 'voice' => $voice, 'lang' => $lang, 'speed' => $rate]);
        AiUsage::tts($text);   // solo cuando Azure genera audio nuevo (lo cacheado y las voces locales no cuestan)

        return $path;
    }

    /**
     * Brainy's voice server (brainy-tts, 127.0.0.1:8190): Piper voices, mp3. Never a cloned voice: we ask by a
     * public voice name (W2W_TTS_VOICE / W2W_TTS_VOICE_ES) and lang, and the server never picks a cloned voice that way.
     * Speed like the Azure voice: the language being learned a bit slower (0.95, slow 0.7), the student's own 1.0 / 0.8.
     */
    private function brainy(string $text, string $lang, bool $slow): string
    {
        [$voice, $speed] = $this->brainyVoice($lang, $slow);
        $path = $this->brainyPath($text, $lang, $slow);
        if ($this->cached($path)) {
            return $path;
        }
        $res = Http::connectTimeout(1)->timeout(15)->post(rtrim(config('vocab.tts.brainy_url'), '/').'/synthesize', [
            'text' => $text, 'voice' => $voice, 'lang' => $lang, 'speed' => $speed, 'format' => 'mp3',
        ]);
        if (! $res->successful() || $res->body() === '' || ! str_contains((string) $res->header('Content-Type'), 'audio/mpeg')) {
            throw new RuntimeException('La voz de Brainy respondió '.$res->status());
        }
        $this->keep($path, $res->body(), ['provider' => 'brainy', 'voice' => $voice, 'lang' => $lang, 'speed' => $speed]);

        return $path;
    }

    /** Brainy's voice name (W2W_TTS_VOICE, en_male by default; en_kokoro_m also exists in brainy-tts) and speed. */
    private function brainyVoice(string $lang, bool $slow): array
    {
        $voice = (string) config($lang === 'es' ? 'vocab.tts.brainy_voice_es' : 'vocab.tts.brainy_voice_en');
        $learning = $lang === app(CurrentCourse::class)->course()->learn;

        return [$voice, $slow ? ($learning ? 0.7 : 0.8) : ($learning ? 0.95 : 1.0)];
    }

    private function brainyPath(string $text, string $lang, bool $slow): string
    {
        [$voice, $speed] = $this->brainyVoice($lang, $slow);

        return 'tts/'.hash('sha256', 'brainy|'.$voice.'|'.$speed.'|'.$text).'.mp3';
    }

    private function kokoroPath(string $text, string $lang, bool $slow): string
    {
        // tts-local has one fixed voice per language, so provider + lang is provider + voice here.
        return 'tts/'.hash('sha256', 'kokoro|'.$lang.'|'.($slow ? 1 : 0).'|'.$text).'.mp3';
    }

    /** Voz local Kokoro (tts-local/server.py en este Mac). */
    private function local(string $text, string $lang, bool $slow): string
    {
        $path = $this->kokoroPath($text, $lang, $slow);
        if ($this->cached($path)) {
            return $path;
        }
        $res = Http::connectTimeout(1)->timeout(20)->post(rtrim(config('vocab.tts.local_url'), '/').'/tts', compact('text', 'lang', 'slow'));
        if (! $res->successful() || $res->body() === '') {
            throw new RuntimeException('La voz local respondió '.$res->status());
        }
        $this->keep($path, $res->body(), ['provider' => 'kokoro', 'voice' => 'tts-local-'.$lang, 'lang' => $lang, 'speed' => $slow ? 'slow' : 'normal']);

        return $path;
    }

    /** Is this audio already saved? If so, mark it as used today (tts:prune deletes audios unused for long). */
    private function cached(string $path): bool
    {
        if (! Storage::disk('local')->exists($path)) {
            return false;
        }
        @touch(Storage::disk('local')->path($path));

        return true;
    }

    /** Save the mp3 and, next to it, who made it (<hash>.json): provider, voice, lang, speed, when. Never the user. */
    private function keep(string $path, string $mp3, array $meta): void
    {
        $disk = Storage::disk('local');
        $disk->put($path, $mp3);
        $disk->put(self::metaPath($path), json_encode($meta + ['created_at' => now()->toIso8601String()]));
    }

    /** tts/<hash>.mp3 → tts/<hash>.json */
    public static function metaPath(string $mp3Path): string
    {
        return substr($mp3Path, 0, -4).'.json';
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
