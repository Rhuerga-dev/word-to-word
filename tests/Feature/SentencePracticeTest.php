<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AzureSpeechUnavailable;
use App\Services\PronunciationService;
use App\Services\SentencePractice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Path stage 3, «¿Qué está pasando?»: rules, the comparison word by word, the round and who can use it. No network. */
class SentencePracticeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['modules.mode' => 'on', 'vocab.whisper.url' => 'http://whisper.test', 'vocab.azure_speech.key' => 'x']);
        Http::preventStrayRequests();
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    public function test_the_text_rules(): void
    {
        $s = app(SentencePractice::class);
        foreach ([
            ['the-dog-is-running', 'The dog is running.', 'right', null], ['the-dog-is-running', "It's running", 'right', null],
            ['the-dog-is-running', 'A puppy is jumping', 'right', null], ['the-dog-is-running', "The dog's running", 'right', null],
            ['the-dog-is-running', 'The dog running', 'almost', 'is'], ['the-dog-is-running', 'Dog run', 'almost', 'is'],
            ['the-dog-is-running', 'The dog is run', 'almost', 'ing'], ['the-dog-is-running', 'Is running', 'almost', 'subject'],
            ['the-dog-is-running', 'The cat is eating', 'wrong', null], ['the-dog-is-running', 'Running', 'wrong', null],
            ['he-is-reading-a-book', 'He is reading', 'right', null], ['it-is-raining', 'It is raining', 'right', null],
        ] as [$k, $heard, $result, $missing]) {
            $this->assertSame([$result, $missing], $s->grade($k, $heard), $heard);
        }
    }

    /** @param  array<string, int>  $words  word => accuracy (0 = left out) */
    private static function assessed(array $words, int $pron = 90, array $phonemes = []): array
    {
        return ['scores' => ['pron' => $pron], 'words' => array_map(fn ($w, $a) => ['word' => $w, 'accuracy' => $a, 'error' => $a === 0 ? 'Omission' : 'None',
            'phonemes' => array_map(fn ($p) => ['phoneme' => 'x', 'accuracy' => $p], $phonemes)], array_keys($words), $words)];
    }

    /** The assessments are the ones the real service gave to synthetic voices (23-dic-2026). */
    public function test_the_comparison_finds_what_is_missing_and_accepts_the_short_form(): void
    {
        $s = app(SentencePractice::class);
        $never = fn () => $this->fail('The transcription was not needed.');
        $go = fn (string $k, array $a, ?array $short = null, ?callable $hear = null) => array_slice($s->judge($k, fn ($t) => str_contains($t, "'s ") ? $short : $a, $hear ?? $never), 0, 2);

        $this->assertSame(['right', null], $go('he-is-sleeping', self::assessed(['he' => 100, 'is' => 100, 'sleeping' => 97])));
        $this->assertSame(['almost', 'is'], $go('he-is-sleeping', self::assessed(['he' => 100, 'is' => 0, 'sleeping' => 97])));
        $this->assertSame(['almost', 'is'], $go('the-dog-is-running', self::assessed(['the' => 97, 'dog' => 97, 'is' => 0, 'running' => 97]), self::assessed(["dog's" => 94], 98, [100, 100, 92, 0])));
        $this->assertSame(['right', null], $go('the-dog-is-running', self::assessed(['the' => 97, 'dog' => 97, 'is' => 0, 'running' => 97]), self::assessed(["dog's" => 100], 99, [100, 100, 100, 100])));
        $this->assertSame(['right', null], $go('he-is-sleeping', self::assessed(['he' => 0, 'is' => 100, 'sleeping' => 97]), self::assessed(["he's" => 100], 99, [100, 100, 100])));
        $this->assertSame(['almost', 'subject'], $go('he-is-sleeping', self::assessed(['he' => 0, 'is' => 100, 'sleeping' => 97]), self::assessed(["he's" => 94], 98, [23, 24, 80]), fn () => 'Is sleeping'));
        $this->assertSame(['right', null], $go('the-dog-is-running', self::assessed(['the' => 0, 'dog' => 0, 'is' => 73, 'running' => 97]), self::assessed(["dog's" => 6], 41, [0, 0, 0, 49]), fn () => "It's running."));
        $this->assertSame(['almost', 'ing'], $go('the-dog-is-running', self::assessed(['the' => 97, 'dog' => 100, 'is' => 100, 'running' => 43]), null, fn () => 'The dog is run.'));
    }

    private function answer(string $key, array $extra = [])
    {
        return $this->post("/api/sentences/{$key}", ['audio' => UploadedFile::fake()->createWithContent('v.wav', str_repeat('0', 32044))] + $extra, ['Accept' => 'application/json']);
    }

    public function test_an_answer_is_saved_with_its_times_and_what_was_missing(): void
    {
        $this->partialMock(PronunciationService::class, fn ($m) => $m->shouldReceive('azureAssess')->andReturn(self::assessed(['he' => 100, 'is' => 0, 'walking' => 97], 75), self::assessed(['he' => 100, 'is' => 98, 'walking' => 97], 93)));
        $this->answer('he-is-walking', ['reaction_ms' => 2100, 'speak_ms' => 900])->assertOk()->assertJson(['result' => 'almost', 'missing' => 'is', 'text' => 'He is walking.', 'score' => null, 'xp_gained' => 0]);
        $this->answer('he-is-walking', ['reaction_ms' => 1500, 'speak_ms' => 950])->assertJson(['result' => 'right', 'score' => 93]);
        $this->assertSame([['almost', 'is', 2100], ['right', null, 1500]], DB::table('sentence_attempts')->orderBy('id')->get()->map(fn ($r) => [$r->result, $r->missing, $r->reaction_ms])->all());
        $this->getJson('/api/sentences')->assertOk()->assertJson(['avg_reaction_ms' => 1500]);
    }

    public function test_without_azure_the_transcription_decides(): void
    {
        $this->partialMock(PronunciationService::class, fn ($m) => $m->shouldReceive('azureAssess')->once()->andThrow(new AzureSpeechUnavailable('x')));
        Http::fake(['whisper.test/*' => Http::response(['text' => 'The cat eating.'])]);
        $this->answer('the-cat-is-eating')->assertJson(['result' => 'almost', 'missing' => 'is']);
    }

    public function test_the_round_brings_failed_ones_first_and_every_sentence_has_its_clip(): void
    {
        $s = app(SentencePractice::class);
        $s->save($this->user, 'the-dog-is-running', 'right', null, 1200, 800, 90);
        $s->save($this->user, 'it-is-raining', 'almost', 'is', 1200, 800, 70);
        $keys = array_column($this->getJson('/api/sentences')->assertOk()->json('sentences'), 'key');
        $this->assertSame('it-is-raining', $keys[0]);
        $this->assertSame('the-dog-is-running', end($keys));
        foreach ($s->all() as $k => $x) {
            $this->assertNotNull($s->clip($k), $k);
            $this->assertSame(['right', null], $s->grade($k, $x['text']), $k);
        }
    }

    public function test_only_with_modules_on_and_known_sentences(): void
    {
        $this->postJson('/api/sentences/nope', ['skipped' => true])->assertNotFound();
        $this->postJson('/api/sentences/it-is-raining', ['skipped' => true])->assertOk()->assertJson(['result' => 'skipped']);
        $this->postJson('/api/sentences/it-is-raining', [])->assertStatus(422);
        config(['modules.mode' => 'off']);
        $this->getJson('/api/sentences')->assertNotFound();
        $this->postJson('/api/sentences/it-is-raining', ['skipped' => true])->assertNotFound();
    }
}
