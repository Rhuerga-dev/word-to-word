<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Local, free pronunciation score from Brainy («una sola puerta»: POST http://127.0.0.1:8191/task, task
 * brainy.pronunciation). Used when Azure can not score (no key, rejected key, quota, outage, circuit open).
 *
 * Brainy runs a phoneme model (wav2vec2) on this PC: the audio never leaves it and is never stored there.
 * It is English only and gives accuracy per word and per sound; fluency is only "long pauses" (no prosody), so it is
 * a backup, not a replacement for Azure.
 *
 * Auth: the shared secret in ~/.config/brainy/service.secret (X-Brainy-Key), like the jewelry demo and Pulse.
 * It is never copied into .env, logged or shown. Empty BRAINY_DOOR_URL turns this off.
 *
 * assess() returns the same array PronunciationService builds from Azure, or null when Brainy can not answer
 * (off, no secret, down, busy, bad audio, an old Brainy without the task = 404). It never throws.
 */
class BrainyPronunciation
{
    private const DOWN = 'brainy-pron:down';

    /** Brainy did not answer (down, timeout, 5xx): don't make the next students wait for it either. */
    public const DOWN_SECS = 60;

    /**
     * eSpeak's IPA (what Brainy's model uses) → the en-US IPA Azure gives (what the app, the workshop and the
     * phoneme_errors table already use). A few eSpeak symbols are two Azure sounds (ɑːɹ → ɑ + ɹ).
     */
    public const AZURE_IPA = [
        'iː' => ['i'], 'uː' => ['u'], 'ɑː' => ['ɑ'], 'ɔː' => ['ɔ'], 'ɒ' => ['ɑ'], 'ɜː' => ['ɝ'], 'ɜ' => ['ɝ'],
        'ɐ' => ['ə'], 'ᵻ' => ['ɪ'], 'ɨ' => ['ɪ'], 'ɾ' => ['t'], 'ʔ' => ['t'], 'r' => ['ɹ'], 'ɫ' => ['l'],
        'n̩' => ['n'], 'l̩' => ['l'], 'əl' => ['ə', 'l'], 'g' => ['ɡ'], 'e' => ['eɪ'], 'o' => ['oʊ'], 'əʊ' => ['oʊ'],
        'ɑːɹ' => ['ɑ', 'ɹ'], 'ɔːɹ' => ['ɔ', 'ɹ'], 'oːɹ' => ['ɔ', 'ɹ'], 'ɪɹ' => ['ɪ', 'ɹ'], 'ɛɹ' => ['ɛ', 'ɹ'],
        'ʊɹ' => ['ʊ', 'ɹ'], 'aɪɚ' => ['aɪ', 'ɚ'], 'aɪə' => ['aɪ', 'ə'], 'iə' => ['i', 'ə'], 'ʊə' => ['ʊ', 'ə'],
        'eə' => ['ɛ', 'ə'],
    ];

    public function url(): string
    {
        return rtrim((string) config('vocab.pronunciation.brainy_url', ''), '/');
    }

    /** Configured: a door URL and a readable secret. */
    public function enabled(): bool
    {
        return $this->url() !== '' && $this->secret() !== null;
    }

    /** Configured and did not fail a moment ago. */
    public function available(): bool
    {
        return $this->enabled() && ! Cache::has(self::DOWN);
    }

    /** Only English for now (Brainy's model and eSpeak voice). */
    public static function supports(string $locale): bool
    {
        return str_starts_with(strtolower($locale), 'en');
    }

    public function assess(string $wavBytes, string $referenceText, string $locale = 'en-US'): ?array
    {
        if (! $this->available() || ! self::supports($locale)) {
            return null;
        }
        $timeout = (int) config('vocab.pronunciation.brainy_timeout', 25);
        try {
            $response = Http::timeout($timeout)
                ->connectTimeout(2)
                ->withHeaders(['X-Brainy-Key' => (string) $this->secret()])
                ->acceptJson()
                ->post($this->url().'/task', [
                    'app' => 'brainy',
                    'task' => 'pronunciation',
                    'text' => $referenceText,
                    'language' => $locale,
                    'audio' => base64_encode($wavBytes),
                    'timeout' => $timeout,
                ]);
        } catch (ConnectionException) {
            Cache::put(self::DOWN, true, self::DOWN_SECS);

            return null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        $data = $response->json();
        if (! $response->successful() || ! is_array($data) || ! isset($data['status'], $data['scores'])) {
            // 404 = Brainy without the task yet · 401 = secret mismatch · 422 = bad audio · 503 busy · 502/500 failed.
            if ($response->serverError() && $response->status() !== 503) {
                Cache::put(self::DOWN, true, self::DOWN_SECS);
            }
            Log::info('Brainy pronunciation unavailable', ['status' => $response->status()]);

            return null;
        }
        AiUsage::local('brainy', 'assess', $wavBytes);

        return self::toAzureShape($data);
    }

    /** Brainy's answer → exactly the array PronunciationService::assess() returns for Azure. */
    public static function toAzureShape(array $data): array
    {
        $scores = (array) ($data['scores'] ?? []);
        $score = fn (string $k) => max(0, min(100, (int) round((float) ($scores[$k] ?? 0))));
        $errors = ['None', 'Mispronunciation', 'Omission', 'Insertion'];

        $words = collect((array) ($data['words'] ?? []))->filter(fn ($w) => is_array($w))->map(function ($w) use ($errors) {
            $phonemes = [];
            foreach ((array) ($w['phonemes'] ?? []) as $p) {
                if (! is_array($p)) {
                    continue;
                }
                $acc = max(0, min(100, (int) round((float) ($p['accuracy'] ?? 0))));
                foreach (self::AZURE_IPA[(string) ($p['phoneme'] ?? '')] ?? [(string) ($p['phoneme'] ?? '')] as $symbol) {
                    $phonemes[] = ['phoneme' => $symbol, 'accuracy' => $acc];
                }
            }

            return [
                'word' => (string) ($w['word'] ?? ''),
                'accuracy' => max(0, min(100, (int) round((float) ($w['accuracy'] ?? 0)))),
                'error' => in_array($w['error'] ?? 'None', $errors, true) ? $w['error'] : 'None',
                'phonemes' => $phonemes,
            ];
        })->values()->all();

        $success = ($data['status'] ?? '') === 'Success';

        return [
            // Brainy scores sounds, it does not write down words: no text (like Azure when it hears nothing).
            'recognized' => '',
            'scores' => $success
                ? ['pron' => $score('pron'), 'accuracy' => $score('accuracy'), 'fluency' => $score('fluency'), 'completeness' => $score('completeness')]
                : ['pron' => 0, 'accuracy' => 0, 'fluency' => 0, 'completeness' => 0],
            'words' => $success ? $words : [],
            'status' => $success ? 'Success' : (string) ($data['status'] ?? 'NoMatch'),
        ];
    }

    /** The shared secret, or null if the file is missing, unreadable or empty. Never logged. */
    private function secret(): ?string
    {
        $path = (string) config('vocab.pronunciation.brainy_secret_file', '');
        if ($path === '') {
            $home = getenv('HOME') ?: (function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['dir'] ?? '') : '');
            if ($home === '') {
                return null;
            }
            $path = rtrim($home, '/').'/.config/brainy/service.secret';
        }
        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }
        $value = trim((string) @file_get_contents($path));

        return $value !== '' ? $value : null;
    }
}
