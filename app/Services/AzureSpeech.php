<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Circuit breaker for Azure Speech (voice, transcription and pronunciation scoring).
 *
 * When Azure rejects the key (401/403), rate-limits (429), fails (5xx) or does not answer,
 * we stop calling it for a while: every phrase would fail the same way and slow the student down.
 * One log line every 10 minutes at most (the panel shows "error" lines, so a rejected key is visible there).
 */
class AzureSpeech
{
    private const DOWN = 'azure-speech:down';

    private const LOGGED = 'azure-speech:logged';

    /** A rejected key does not fix itself: wait longer before trying again. */
    public const AUTH_PAUSE_SECS = 600;

    /** Outages and timeouts usually pass quickly. */
    public const OUTAGE_PAUSE_SECS = 60;

    public const LOG_EVERY_SECS = 600;

    public function configured(): bool
    {
        return filled(config('vocab.azure_speech.key'));
    }

    /** Configured and not failing right now. */
    public function available(): bool
    {
        return $this->configured() && ! Cache::has(self::DOWN);
    }

    /** Should this HTTP status open the circuit? (0 = no answer / timeout) */
    public static function isOutage(int $status): bool
    {
        return $status === 0 || in_array($status, [401, 403, 429], true) || $status >= 500;
    }

    /** Azure failed: stop calling it for a while and log once. */
    public function trip(int $status): void
    {
        $auth = in_array($status, [401, 403], true);
        Cache::put(self::DOWN, ['status' => $status, 'at' => now()->toIso8601String()], $auth ? self::AUTH_PAUSE_SECS : self::OUTAGE_PAUSE_SECS);

        if (Cache::add(self::LOGGED, true, self::LOG_EVERY_SECS)) {
            $msg = self::describe($status);
            // A rejected key needs Reynaldo (renew it in the Azure portal): "error" so the panel shows it.
            $auth ? Log::error($msg) : Log::warning($msg);
        }
    }

    /** Azure answered fine: close the circuit. */
    public function recovered(): void
    {
        Cache::forget(self::DOWN);
        Cache::forget(self::LOGGED);
    }

    /** @return array{ok: bool, status: int|null, message: string} */
    public function status(): array
    {
        if (! $this->configured()) {
            return ['ok' => false, 'status' => null, 'message' => 'Azure Speech: sin clave (AZURE_SPEECH_KEY vacía)'];
        }
        $down = Cache::get(self::DOWN);
        if (! $down) {
            return ['ok' => true, 'status' => null, 'message' => 'Azure Speech: OK'];
        }

        return ['ok' => false, 'status' => (int) $down['status'], 'message' => self::describe((int) $down['status'])];
    }

    /** Asks Azure for a token (free, no audio): returns the HTTP status (0 = no answer). Closes or opens the circuit. */
    public function probe(): int
    {
        if (! $this->configured()) {
            return 0;
        }
        $region = config('vocab.azure_speech.region');
        try {
            $status = Http::connectTimeout(3)->timeout(8)
                ->withHeaders(['Ocp-Apim-Subscription-Key' => config('vocab.azure_speech.key')])
                ->withBody('', 'application/x-www-form-urlencoded')
                ->post("https://{$region}.api.cognitive.microsoft.com/sts/v1.0/issueToken")->status();
        } catch (\Throwable) {
            $status = 0;
        }
        $status >= 200 && $status < 300 ? $this->recovered() : (self::isOutage($status) ? $this->trip($status) : null);

        return $status;
    }

    public static function describe(int $status): string
    {
        return match (true) {
            in_array($status, [401, 403], true) => "Azure Speech: clave rechazada ({$status})",
            $status === 429 => 'Azure Speech: límite de uso alcanzado (429)',
            $status === 0 => 'Azure Speech: no responde (sin red o tiempo agotado)',
            default => "Azure Speech: caído ({$status})",
        };
    }
}
