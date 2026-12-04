<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Word;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** tts:purge deletes only one provider + voice from the voice cache; Azure audios and unknown files stay. */
class TtsPurgeTest extends TestCase
{
    use RefreshDatabase;

    /** MPEG-2 layer III frame headers: 22.05 kHz (Piper/Brainy) and 24 kHz (Azure/Kokoro). */
    private const PIPER = "\xFF\xF3\x60\xC4".'piper';

    private const AZURE = "\xFF\xF3\x64\xC4".'azure';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function cacheFile(string $key, string $mp3, ?array $meta = null, ?int $time = null): string
    {
        $path = 'tts/'.hash('sha256', $key).'.mp3';
        Storage::disk('local')->put($path, $mp3);
        if ($meta) {
            Storage::disk('local')->put(substr($path, 0, -4).'.json', json_encode($meta));
        }
        if ($time) {
            touch(Storage::disk('local')->path($path), $time);
        }

        return $path;
    }

    public function test_only_the_asked_voice_is_deleted_and_dry_run_deletes_nothing(): void
    {
        $course = Course::query()->first() ?? Course::factory()->create();
        Word::withoutGlobalScopes()->create(['course_id' => $course->id, 'word' => 'sit', 'rank' => 1]);
        $disk = Storage::disk('local');

        $oldFemale = $this->cacheFile('brainy|en_female|0.95|sit', self::PIPER);                    // legacy, proven by name
        $oldFemaleSlow = $this->cacheFile('brainy|en_female|0.7|Sit', self::PIPER);                 // legacy, capitalised
        $oldSpanish = $this->cacheFile('brainy|fast|1|sit', self::PIPER);                           // other voice
        $unknown = $this->cacheFile('brainy|en_female|0.95|some text nobody knows', self::PIPER);    // can't prove: stays
        $azure = $this->cacheFile('en-US-AvaMultilingualNeural|-5%|sit', self::AZURE);              // Azure: stays
        $newFemale = $this->cacheFile('brainy|en_female|0.95|bring', self::PIPER, ['provider' => 'brainy', 'voice' => 'en_female', 'created_at' => '2026-12-03T20:00:00-05:00']);
        $newMale = $this->cacheFile('brainy|en_male|0.95|bring', self::PIPER, ['provider' => 'brainy', 'voice' => 'en_male', 'created_at' => '2026-12-03T20:00:00-05:00']);
        $beforeSince = $this->cacheFile('brainy|en_female|0.95|x', self::PIPER, ['provider' => 'brainy', 'voice' => 'en_female', 'created_at' => '2026-12-01T10:00:00-05:00']);

        $this->artisan('tts:purge', ['--provider' => 'brainy', '--voice' => 'en_female', '--since' => '2026-12-03 19:35', '--dry-run' => true])
            ->expectsOutputToContain('Se borrarían: 3 audios')
            ->expectsOutputToContain('sin poder probar cuál; no se tocan): 2')
            ->assertSuccessful();
        $this->assertCount(8, array_filter($disk->files('tts'), fn ($f) => str_ends_with($f, '.mp3')));

        $this->artisan('tts:purge', ['--provider' => 'brainy', '--voice' => 'en_female', '--since' => '2026-12-03 19:35'])
            ->expectsOutputToContain('Borrados: 3 audios')->assertSuccessful();

        foreach ([$oldFemale, $oldFemaleSlow, $newFemale] as $gone) {
            $this->assertFalse($disk->exists($gone));
        }
        $this->assertFalse($disk->exists(substr($newFemale, 0, -4).'.json'));
        foreach ([$oldSpanish, $unknown, $azure, $newMale, $beforeSince] as $kept) {
            $this->assertTrue($disk->exists($kept));
        }
    }

    public function test_it_needs_provider_and_voice(): void
    {
        $this->artisan('tts:purge', ['--voice' => 'en_female'])->assertFailed();
    }

    public function test_prune_also_deletes_the_json_next_to_the_mp3(): void
    {
        $path = $this->cacheFile('brainy|en_male|0.95|old', self::PIPER, ['provider' => 'brainy', 'voice' => 'en_male'], now()->subDays(90)->getTimestamp());
        $this->artisan('tts:prune')->assertSuccessful();
        $this->assertFalse(Storage::disk('local')->exists($path));
        $this->assertFalse(Storage::disk('local')->exists(substr($path, 0, -4).'.json'));
    }
}
