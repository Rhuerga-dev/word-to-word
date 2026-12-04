<?php

namespace App\Console\Commands;

use App\Models\Word;
use App\Services\TtsService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes from the voice cache (storage/app/private/tts) ONLY the audios made by one provider + voice,
 * e.g. `tts:purge --provider=brainy --voice=en_female --since="2026-12-03T19:35-05:00" --dry-run`.
 *
 * How it knows who made an audio:
 *  - New audios have a <hash>.json next to them (provider, voice, created_at).
 *  - Older audios have no .json: the file name is sha256("brainy|<voice>|<speed>|<text>"), so we rebuild that name
 *    for every word/phrase W2W knows (all courses) and the voice asked for. Only an exact match counts as proof;
 *    anything else is left alone. Azure audios (24 kHz) never match a Brainy name, so they are never touched.
 *  - --since: with a .json its created_at; without one, the file time (last use), so it can only include more.
 */
class PurgeTts extends Command
{
    protected $signature = 'tts:purge
        {--provider= : brainy, azure or kokoro (required)}
        {--voice= : voice name, e.g. en_female (required)}
        {--since= : only audios from this moment on; app time zone (UTC) unless it has an offset, e.g. "2026-12-03T19:35-05:00"}
        {--texts= : optional file with extra texts to try for old audios (one per line)}
        {--dry-run : only count, delete nothing}';

    protected $description = 'Borra de la caché de voz solo los audios de un proveedor y una voz';

    /** Speeds W2W has asked Brainy for (learning lang 0.95 / slow 0.7, own lang 1.0 / slow 0.8). */
    private const BRAINY_SPEEDS = [0.95, 0.7, 1.0, 0.8];

    public function handle(): int
    {
        $provider = (string) $this->option('provider');
        $voice = (string) $this->option('voice');
        if (! in_array($provider, ['brainy', 'azure', 'kokoro'], true) || $voice === '') {
            $this->error('Hace falta --provider=brainy|azure|kokoro y --voice=<voz>.');

            return self::INVALID;
        }
        $since = $this->option('since') ? CarbonImmutable::parse($this->option('since'), config('app.timezone')) : null;
        $dry = (bool) $this->option('dry-run');
        $disk = Storage::disk('local');

        $legacy = $provider === 'brainy' ? $this->legacyBrainyNames($voice) : [];
        $counts = ['meta' => 0, 'legacy' => 0, 'kept' => 0, 'unknown' => 0];
        $bytes = 0;

        foreach ($disk->files('tts') as $mp3) {
            if (! str_ends_with($mp3, '.mp3')) {
                continue;
            }
            $metaPath = TtsService::metaPath($mp3);
            $meta = $disk->exists($metaPath) ? json_decode((string) $disk->get($metaPath), true) : null;

            if (is_array($meta)) {
                $match = ($meta['provider'] ?? null) === $provider && ($meta['voice'] ?? null) === $voice;
                $when = isset($meta['created_at']) ? CarbonImmutable::parse($meta['created_at']) : null;
                $kind = 'meta';
            } else {
                $match = isset($legacy[basename($mp3, '.mp3')]);
                $when = CarbonImmutable::createFromTimestamp($disk->lastModified($mp3), config('app.timezone'));
                $kind = 'legacy';
                if (! $match && $this->isPiper($disk->path($mp3))) {
                    $counts['unknown']++;   // made by Brainy, but we can't prove which voice: left alone
                }
            }

            if (! $match || ($since && $when && $when->lt($since))) {
                $counts['kept']++;

                continue;
            }
            $counts[$kind]++;
            $bytes += $disk->size($mp3);
            if (! $dry) {
                $disk->delete([$mp3, $metaPath]);
            }
        }

        $total = $counts['meta'] + $counts['legacy'];
        $this->info(($dry ? '[simulación] Se borrarían' : 'Borrados').": {$total} audios de {$provider}/{$voice}"
            ." ({$counts['meta']} con ficha .json, {$counts['legacy']} antiguos identificados por su nombre), "
            .round($bytes / 1024).' KB. Se quedan: '.$counts['kept'].'.');
        if ($counts['unknown']) {
            $this->warn("Otros audios de Brainy (otra voz o sin poder probar cuál; no se tocan): {$counts['unknown']}.");
        }

        return self::SUCCESS;
    }

    /** Old file names (sha256 without .mp3) Brainy's voice would have had for every text W2W knows. */
    private function legacyBrainyNames(string $voice): array
    {
        $texts = [];
        $columns = ['word', 'phrase', 'example', 'example_es', 'translation', 'sentence_long', 'definition', 'definition_easy', 'gloss'];
        Word::withoutGlobalScopes()->select($columns)->chunk(1000, function ($words) use (&$texts, $columns) {
            foreach ($words as $w) {
                foreach ($columns as $c) {
                    if (filled($w->{$c})) {
                        $texts[trim((string) $w->{$c})] = true;
                    }
                }
            }
        });
        if ($file = $this->option('texts')) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $texts[trim($line)] = true;
            }
        }

        $names = [];
        foreach (array_keys($texts) as $text) {
            foreach (array_unique([$text, mb_strtolower($text), ucfirst(mb_strtolower($text))]) as $t) {
                foreach (self::BRAINY_SPEEDS as $speed) {
                    $names[hash('sha256', 'brainy|'.$voice.'|'.$speed.'|'.$t)] = true;
                }
            }
        }

        return $names;
    }

    /** Piper (Brainy) makes 22.05 kHz mp3s; Azure and Kokoro make 24 kHz. Reads the first MPEG frame header. */
    private function isPiper(string $file): bool
    {
        $head = (string) @file_get_contents($file, false, null, 0, 4096);
        $pos = 0;
        if (str_starts_with($head, 'ID3') && strlen($head) >= 10) {
            $size = (ord($head[6]) << 21) | (ord($head[7]) << 14) | (ord($head[8]) << 7) | ord($head[9]);
            $pos = 10 + $size;
        }
        for ($i = $pos; $i < strlen($head) - 3; $i++) {
            if (ord($head[$i]) === 0xFF && (ord($head[$i + 1]) & 0xE0) === 0xE0) {
                $version = (ord($head[$i + 1]) >> 3) & 0x03;     // 2 = MPEG-2
                $rateIndex = (ord($head[$i + 2]) >> 2) & 0x03;   // MPEG-2: 0 = 22050, 1 = 24000

                return $version === 2 && $rateIndex === 0;
            }
        }

        return false;
    }
}
