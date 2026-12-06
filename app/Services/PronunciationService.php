<?php

namespace App\Services;

use App\Support\CurrentCourse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Evaluación de pronunciación con Azure AI Speech (Pronunciation Assessment).
 * Recibe audio WAV PCM 16 kHz mono y el texto esperado; devuelve puntajes
 * generales, por palabra y por sonido (fonema IPA).
 *
 * Scoring providers in PRONUNCIATION_ORDER (default "azure,local"): Azure first (F0 free tier), and when it can not
 * (no key, rejected key, quota, outage, circuit open, any error) Brainy's local model on this PC (BrainyPronunciation,
 * English only). Same result array either way; lastProvider() says who scored (for logs and tests, not for the app).
 */
class PronunciationService
{
    private ?string $lastProvider = null;

    /** Can anyone score? (Azure configured, or Brainy's local scoring configured.) */
    public function enabled(): bool
    {
        foreach ($this->order() as $provider) {
            if ($provider === 'azure' && filled(config('vocab.azure_speech.key'))) {
                return true;
            }
            if ($provider === 'local' && app(BrainyPronunciation::class)->enabled()) {
                return true;
            }
        }

        return false;
    }

    /** Who scored the last assess(): "azure", "local" or null. */
    public function lastProvider(): ?string
    {
        return $this->lastProvider;
    }

    /** @return list<string> the scoring providers in order (only "azure" and "local"; never empty). */
    public function order(): array
    {
        $order = array_values(array_unique(array_filter(
            array_map('trim', explode(',', strtolower((string) config('vocab.pronunciation.order', 'azure,local')))),
            fn ($p) => in_array($p, ['azure', 'local'], true)
        )));

        return $order ?: ['azure', 'local'];
    }

    /** Speech to text works with Azure or with the local Whisper. */
    public function canTranscribe(): bool
    {
        return $this->enabled() || filled(config('vocab.whisper.url'));
    }

    /**
     * Sends audio to Azure through the circuit breaker.
     * Rejected key / outage / timeout → AzureSpeechUnavailable (and Azure is not called again for a while).
     */
    private function azurePost(string $url, array $headers, string $wavBytes): Response
    {
        $azure = app(AzureSpeech::class);
        if (! $azure->available()) {
            throw new AzureSpeechUnavailable('Azure Speech no disponible ahora.');
        }
        try {
            $response = Http::withHeaders(['Ocp-Apim-Subscription-Key' => config('vocab.azure_speech.key')] + $headers)
                ->withBody($wavBytes, 'audio/wav; codecs=audio/pcm; samplerate=16000')
                ->connectTimeout(3)
                ->timeout(30)
                ->post($url);
        } catch (ConnectionException) {
            $azure->trip(0);
            throw new AzureSpeechUnavailable('Azure Speech no responde.');
        }
        if ($response->failed()) {
            if (AzureSpeech::isOutage($response->status())) {
                $azure->trip($response->status(), $response->body());
                throw new AzureSpeechUnavailable('Error de Azure Speech: '.$response->status());
            }
            throw new RuntimeException('Error de Azure Speech: '.$response->status());
        }
        $azure->recovered();

        return $response;
    }

    /**
     * Scores the recording with the first provider that can (PRONUNCIATION_ORDER). When every provider fails the
     * first failure goes up as before: AzureSpeechUnavailable → «no disponible» (503), anything else → 502.
     */
    public function assess(string $wavBytes, string $referenceText): array
    {
        $this->lastProvider = null;
        $failure = null;
        foreach ($this->order() as $provider) {
            if ($provider === 'azure') {
                if (! filled(config('vocab.azure_speech.key'))) {
                    continue;
                }
                try {
                    $result = $this->azureAssess($wavBytes, $referenceText);
                    $this->lastProvider = 'azure';

                    return $result;
                } catch (AzureSpeechUnavailable $e) {
                    $failure ??= $e;                    // expected while Azure is down: no report per request
                } catch (Throwable $e) {
                    $failure ??= $e;                    // reported below if someone else scores, or by the controller
                }
            } else {
                $result = app(BrainyPronunciation::class)->assess($wavBytes, $referenceText, $this->locale());
                if ($result !== null) {
                    $this->lastProvider = 'local';
                    if ($failure !== null && ! $failure instanceof AzureSpeechUnavailable) {
                        report($failure);               // an unexpected Azure error: keep it visible in the panel
                    }

                    return $result;
                }
                $failure ??= new AzureSpeechUnavailable('La evaluación local de pronunciación no está disponible.');
            }
        }

        throw $failure ?? new AzureSpeechUnavailable('Falta AZURE_SPEECH_KEY en el archivo .env');
    }

    /** Azure Pronunciation Assessment (the original scoring). */
    public function azureAssess(string $wavBytes, string $referenceText): array
    {
        if (! filled(config('vocab.azure_speech.key'))) {
            throw new AzureSpeechUnavailable('Falta AZURE_SPEECH_KEY en el archivo .env');
        }

        $config = base64_encode(json_encode([
            'ReferenceText' => $referenceText,
            'GradingSystem' => 'HundredMark',
            'Granularity' => 'Phoneme',
            'Dimension' => 'Comprehensive',
            'EnableMiscue' => true,
            'PhonemeAlphabet' => 'IPA',
        ]));

        $region = config('vocab.azure_speech.region');
        $url = "https://{$region}.stt.speech.microsoft.com/speech/recognition/conversation/cognitiveservices/v1"
            .'?language='.$this->locale().'&format=detailed';

        $response = $this->azurePost($url, ['Pronunciation-Assessment' => $config, 'Accept' => 'application/json'], $wavBytes);
        AiUsage::speech('assess', $wavBytes);

        $json = $response->json();
        if (($json['RecognitionStatus'] ?? '') !== 'Success' || empty($json['NBest'][0])) {
            return [
                'recognized' => '',
                'scores' => ['pron' => 0, 'accuracy' => 0, 'fluency' => 0, 'completeness' => 0],
                'words' => [],
                'status' => $json['RecognitionStatus'] ?? 'Unknown',
            ];
        }

        $best = $json['NBest'][0];
        // Azure devuelve los puntajes dentro de PronunciationAssessment (formato nuevo) o directo (formato viejo).
        $pa = $best['PronunciationAssessment'] ?? $best;

        $words = collect($best['Words'] ?? [])->map(function ($w) {
            $wa = $w['PronunciationAssessment'] ?? $w;

            return [
                'word' => $w['Word'] ?? '',
                'accuracy' => (int) round($wa['AccuracyScore'] ?? 0),
                'error' => $wa['ErrorType'] ?? 'None',           // None | Mispronunciation | Omission | Insertion
                'phonemes' => collect($w['Phonemes'] ?? [])->map(fn ($p) => [
                    'phoneme' => $p['Phoneme'] ?? '',
                    'accuracy' => (int) round(($p['PronunciationAssessment'] ?? $p)['AccuracyScore'] ?? 0),
                ])->values()->all(),
            ];
        })->values()->all();

        return [
            'recognized' => $best['Display'] ?? ($best['Lexical'] ?? ''),
            'scores' => [
                'pron' => (int) round($pa['PronScore'] ?? 0),
                'accuracy' => (int) round($pa['AccuracyScore'] ?? 0),
                'fluency' => (int) round($pa['FluencyScore'] ?? 0),
                'completeness' => (int) round($pa['CompletenessScore'] ?? 0),
            ],
            'words' => $words,
            'status' => 'Success',
        ];
    }

    /**
     * Lo que dijo el alumno en una conversación (sin texto esperado), con el momento de cada palabra
     * para medir la fluidez: palabras por minuto y pausas largas.
     *
     * @return array{text: string, words: int, speech_ms: int, long_pauses: int, wpm: int|null}
     */
    /** Desde aquí, el audio largo (narración) va a Whisper aunque no se pida: ahí no se califica palabra por palabra. */
    public const LOCAL_FROM_SECS = 12;

    /** El idioma que se evalúa y se transcribe: el que se aprende en el curso del alumno (antes, siempre en-US). */
    private function locale(): string
    {
        return app(CurrentCourse::class)->speechLocale();
    }

    /**
     * Voz a texto. [$freeSpeech] = habla libre (conversación): se usa Whisper en este Mac (gratis).
     * Lo corto que se califica (repetir, órdenes, errores) sigue en Azure, que no "arregla" lo que dices.
     * Si Whisper no está o falla, Azure como siempre.
     * If Azure can not be used (rejected key, outage), the short audio also goes to Whisper.
     */
    public function transcribe(string $wavBytes, ?string $language = null, bool $freeSpeech = false): array
    {
        $language ??= $this->locale();
        $secs = max(0, (strlen($wavBytes) - 44) / 32000);
        $whisperFirst = $freeSpeech || $secs >= self::LOCAL_FROM_SECS;
        if ($whisperFirst && $this->whisperUp()) {
            try {
                return $this->whisper($wavBytes, $language);
            } catch (Throwable $e) {
                Cache::put('whisper:up', false, 60);   // apagado o colgado: un minuto con Azure
                report($e);
            }
        }

        try {
            return $this->azureTranscribe($wavBytes, $language);
        } catch (AzureSpeechUnavailable $e) {
            if ($whisperFirst || ! $this->whisperUp()) {
                throw $e;   // Whisper already failed (or is not there): nothing else to try
            }
        }

        try {
            return $this->whisper($wavBytes, $language);
        } catch (Throwable $e) {
            Cache::put('whisper:up', false, 60);
            report($e);
            throw new AzureSpeechUnavailable('Ni Azure ni Whisper pueden transcribir ahora.', 0, $e);
        }
    }

    /** ¿Hay Whisper local configurado y no falló hace poco? (WHISPER_URL en el .env). */
    public function whisperUp(): bool
    {
        return filled(config('vocab.whisper.url')) && Cache::get('whisper:up', true) !== false;
    }

    /**
     * Voz a texto con whisper-server (whisper.cpp, modelo large-v3-turbo en memoria).
     * audio_ctx: para frases cortas solo se mira la parte con audio (la mitad de tiempo); 1500 = 30 s.
     */
    public function whisper(string $wavBytes, ?string $language = null): array
    {
        $language ??= $this->locale();
        $secs = max(0, (strlen($wavBytes) - 44) / 32000);
        $fields = ['response_format' => 'verbose_json', 'language' => strtolower(substr($language, 0, 2)), 'temperature' => '0'];
        if ($secs < 29) {
            $fields['audio_ctx'] = (string) min(1500, max(512, (int) (ceil(($secs + 1.5) * 50 / 64) * 64)));
        }

        $json = Http::timeout($secs > 20 ? 90 : 20)->connectTimeout(1)
            ->attach('file', $wavBytes, 'audio.wav')
            ->post(rtrim(config('vocab.whisper.url'), '/').'/inference', $fields)
            ->throw()->json();
        if (! is_array($json) || ! array_key_exists('text', $json)) {
            throw new RuntimeException('Respuesta rara de Whisper');
        }
        AiUsage::local('whisper', 'transcribe', $wavBytes);

        // Whisper se inventa frases con silencio o ruido ("Thank you for watching"): esos trozos se descartan.
        $segments = collect($json['segments'] ?? [])->reject(fn ($s) => ($s['no_speech_prob'] ?? 0) > 0.6 && ($s['avg_logprob'] ?? 0) < -0.8);
        $text = isset($json['segments']) ? $segments->pluck('text')->implode(' ') : (string) $json['text'];
        $text = trim(preg_replace('/\s+/', ' ', $text));
        if (preg_match('/^\[?(blank_audio|music|silence|inaudible)\]?$/i', $text)) {
            $text = '';
        }

        $timeline = $segments->flatMap(fn ($s) => $s['words'] ?? [])
            ->filter(fn ($w) => preg_match('/[A-Za-z0-9]/', $w['word'] ?? ''))
            ->map(fn ($w) => ['start' => (int) round(($w['start'] ?? 0) * 1000), 'end' => (int) round(($w['end'] ?? 0) * 1000)])
            ->values()->all();

        return ['text' => $text] + self::fluency($timeline);
    }

    /** Voz a texto con Azure (de pago). */
    public function azureTranscribe(string $wavBytes, ?string $language = null): array
    {
        $language ??= $this->locale();
        if (! $this->enabled()) {
            throw new AzureSpeechUnavailable('Falta AZURE_SPEECH_KEY en el archivo .env');
        }

        $region = config('vocab.azure_speech.region');
        $url = "https://{$region}.stt.speech.microsoft.com/speech/recognition/conversation/cognitiveservices/v1"
            .'?language='.$language.'&format=detailed&wordLevelTimestamps=true&profanity=raw';

        $response = $this->azurePost($url, ['Accept' => 'application/json'], $wavBytes);
        AiUsage::speech('transcribe', $wavBytes);

        $json = $response->json();
        $best = $json['NBest'][0] ?? null;
        if (($json['RecognitionStatus'] ?? '') !== 'Success' || ! $best) {
            return ['text' => ''] + self::fluency([]);
        }

        // Azure da el inicio y la duración de cada palabra en unidades de 100 ns.
        $timeline = collect($best['Words'] ?? [])->map(fn ($w) => [
            'start' => (int) round(($w['Offset'] ?? 0) / 10000),
            'end' => (int) round((($w['Offset'] ?? 0) + ($w['Duration'] ?? 0)) / 10000),
        ])->values()->all();

        return ['text' => trim($best['Display'] ?? ($best['Lexical'] ?? ''))] + self::fluency($timeline);
    }

    /**
     * Ritmo de una frase a partir de cuándo empieza y termina cada palabra (ms).
     *
     * @param  array<int, array{start: int, end: int}>  $timeline
     * @return array{words: int, speech_ms: int, long_pauses: int, wpm: int|null}
     */
    public static function fluency(array $timeline): array
    {
        $n = count($timeline);
        if ($n === 0) {
            return ['words' => 0, 'speech_ms' => 0, 'long_pauses' => 0, 'wpm' => null];
        }
        $limit = (int) config('speaking.long_pause_ms', 700);
        $pauses = 0;
        for ($i = 1; $i < $n; $i++) {
            if ($timeline[$i]['start'] - $timeline[$i - 1]['end'] >= $limit) {
                $pauses++;
            }
        }
        $ms = max(0, $timeline[$n - 1]['end'] - $timeline[0]['start']);

        return [
            'words' => $n,
            'speech_ms' => $ms,
            'long_pauses' => $pauses,
            // Con menos de 3 palabras el ritmo no dice nada.
            'wpm' => $n >= 3 && $ms > 0 ? (int) round($n / ($ms / 60000)) : null,
        ];
    }
}
