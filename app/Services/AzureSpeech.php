<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Circuit breaker for Azure Speech (voice, transcription and pronunciation scoring).
 *
 * When Azure rejects the key (401/403), rate-limits (429), runs out of free quota (403 «quota», F0 tier),
 * fails (5xx) or does not answer, we stop calling it for a while: every phrase would fail the same way and slow the student down.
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

    /** 403 «quota exceeded» (free F0 tier used up): wait at least this long, normally until the next full hour. */
    public const QUOTA_MIN_PAUSE_SECS = 300;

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

    /** 403 because the free quota is used up (not a bad key)? Azure says «quota» in the body. */
    public static function isQuota(int $status, string $body = ''): bool
    {
        return $status === 403 && stripos(substr($body, 0, 2000), 'quota') !== false;
    }

    /** Azure failed: stop calling it for a while and log once. $body = Azure's answer (to tell quota from a bad key). */
    public function trip(int $status, string $body = ''): void
    {
        $quota = self::isQuota($status, $body);
        $auth = ! $quota && in_array($status, [401, 403], true);
        $pause = match (true) {
            $quota => max(self::QUOTA_MIN_PAUSE_SECS, (int) now()->diffInSeconds(now()->addHour()->startOfHour(), true)),
            $auth => self::AUTH_PAUSE_SECS,
            default => self::OUTAGE_PAUSE_SECS,   // 429 too: a short pause
        };
        Cache::put(self::DOWN, ['status' => $status, 'quota' => $quota, 'at' => now()->toIso8601String()], $pause);

        if (Cache::add(self::LOGGED, true, self::LOG_EVERY_SECS)) {
            $msg = self::describe($status, $quota);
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

        return ['ok' => false, 'status' => (int) $down['status'], 'message' => self::describe((int) $down['status'], (bool) ($down['quota'] ?? false))];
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

    public static function describe(int $status, bool $quota = false): string
    {
        return match (true) {
            $quota => "Azure Speech: cuota gratis agotada ({$status}), se usa la voz local",
            in_array($status, [401, 403], true) => "Azure Speech: clave rechazada ({$status})",
            $status === 429 => 'Azure Speech: límite de uso alcanzado (429)',
            $status === 0 => 'Azure Speech: no responde (sin red o tiempo agotado)',
            default => "Azure Speech: caído ({$status})",
        };
    }
}
