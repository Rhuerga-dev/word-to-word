<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Word;
use App\Services\AzureSpeechUnavailable;
use App\Services\LookPractice;
use App\Services\LookWords;
use App\Services\PronunciationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** «Mira y dilo»: the round, the grade of a word said on its own, the times and who can use it. No network. */
class LookPracticeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['modules.mode' => 'on', 'vocab.whisper.url' => 'http://whisper.test', 'vocab.azure_speech.key' => null]);
        Http::preventStrayRequests();
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    private function word(string $word, string $emoji, string $es = 'x', int $rank = 1): Word
    {
        return Word::create(['word' => $word, 'rank' => $rank, 'source' => 'ngsl', 'translation' => $es, 'emoji' => $emoji, 'example' => 'x']);
    }

    private function say(Word $w, string $heard, array $extra = [])
    {
        Http::swap(new Factory);   // the first fake would answer every later call too
        Http::preventStrayRequests();
        Http::fake(['whisper.test/*' => Http::response(['text' => $heard])]);

        return $this->post("/api/look/{$w->id}", ['audio' => UploadedFile::fake()->createWithContent('v.wav', str_repeat('0', 32044))] + $extra, ['Accept' => 'application/json']);
    }

    public function test_a_right_answer_keeps_both_times_and_never_touches_the_reviews(): void
    {
        $car = $this->word('car', '🚗', 'coche');
        $this->say($car, 'Car.', ['reaction_ms' => 1240, 'speak_ms' => 410])->assertOk()
            ->assertJson(['result' => 'right', 'word' => 'car', 'score' => null]);
        $this->assertDatabaseHas('look_attempts', ['user_id' => $this->user->id, 'word_id' => $car->id, 'result' => 'right', 'reaction_ms' => 1240, 'speak_ms' => 410]);
        $this->assertSame(0, DB::table('review_logs')->count());
        $this->assertSame(0, DB::table('user_words')->count());
        $this->getJson('/api/look')->assertOk()->assertJson(['avg_reaction_ms' => 1240, 'seen' => 1, 'total' => 1])
            ->assertJsonPath('words.0.last_reaction_ms', 1240);
    }

    private function score(?int $score): void
    {
        $this->partialMock(PronunciationService::class, function ($m) use ($score) {
            $m->shouldReceive('enabled')->andReturn(true);
            $score === null ? $m->shouldReceive('assess')->andThrow(new AzureSpeechUnavailable('x'))
                : $m->shouldReceive('assess')->andReturn(['scores' => ['pron' => $score], 'words' => []]);
        });
    }

    public function test_the_score_against_the_word_decides_first_and_the_transcription_only_when_it_doubts(): void
    {
        $house = $this->word('house', '🏠', 'casa');
        $this->score(91);
        $this->say($house, 'Hows it going')->assertJson(['result' => 'right', 'score' => 91]);
        Http::assertNothingSent();   // no need to transcribe
        $this->score(12);
        $this->say($house, 'Home')->assertJson(['result' => 'right', 'score' => null]);   // a synonym: the score is not about it
        $this->say($house, 'House.')->assertJson(['result' => 'right', 'score' => 12]);
    }

    public function test_a_low_score_and_another_word_is_wrong(): void
    {
        $this->score(12);
        $this->say($this->word('house', '🏠', 'casa'), 'Table')->assertJson(['result' => 'wrong', 'score' => null, 'heard' => 'Table']);
    }

    public function test_without_the_scorer_the_transcription_decides(): void
    {
        $this->score(null);
        $this->say($this->word('house', '🏠', 'casa'), 'House')->assertJson(['result' => 'right', 'score' => null]);
    }

    public function test_wrong_skipped_and_silent(): void
    {
        $car = $this->word('car', '🚗', 'coche');
        $this->say($car, 'Table')->assertJson(['result' => 'wrong']);
        $this->postJson("/api/look/{$car->id}", ['skipped' => true])->assertOk()->assertJson(['result' => 'skipped', 'word' => 'car']);
        $this->assertSame(['wrong', 'skipped'], DB::table('look_attempts')->orderBy('id')->pluck('result')->all());
        $this->postJson("/api/look/{$car->id}", ['skipped' => false])->assertStatus(422);
        $this->postJson("/api/look/{$car->id}", [])->assertStatus(422);
    }

    public function test_silence_is_not_an_answer(): void
    {
        $this->say($this->word('car', '🚗'), '')->assertOk()->assertJson(['result' => 'silent']);
        $this->assertSame(0, DB::table('look_attempts')->count());
    }

    public function test_digits_homophones_and_synonyms_count_but_only_alone(): void
    {
        $look = app(LookPractice::class);
        $g = fn (string $w, string $e, string $heard) => $look->grade(new Word(['word' => $w, 'emoji' => $e, 'translation' => 'zz'])->forceFill(['course_id' => 1]), $heard)[0];
        $this->assertSame('right', $g('two', '2️⃣', '2.'));
        $this->assertSame('right', $g('eye', '👁️', 'I'));
        $this->assertSame('right', $g('sun', '☀️', 'Son.'));
        $this->assertSame('right', $g('house', '🏠', 'Home'));
        $this->assertSame('wrong', $g('eye', '👁️', 'I do not know it'));
        $this->assertSame('wrong', $g('sun', '☀️', 'moon'));
        // Every entry of the map is a word of the curated list (a typo there would never be noticed).
        $this->assertSame([], array_diff(array_keys(LookPractice::HEARD_AS), array_keys(app(LookWords::class)->all())));
    }

    public function test_the_round_brings_back_failed_and_slow_words_and_never_repeats_a_picture(): void
    {
        config(['modules.look.round' => 4]);
        $w = [];
        foreach ([['car', '🚗'], ['train', '🚆'], ['water', '💧'], ['school', '🏫'], ['house', '🏠'], ['home', '🏠'], ['money', '💰']] as $i => [$t, $e]) {
            $w[$t] = $this->word($t, $e, 'x', $i + 1);
        }
        $look = app(LookPractice::class);
        $look->save($this->user, $w['car'], 'right', 900, 300, 90);
        $look->save($this->user, $w['train'], 'right', 4200, 300, 90);   // knows it, slowly
        $look->save($this->user, $w['water'], 'wrong', 1000, 300, null);
        $words = collect($look->round($this->user)['words'])->pluck('word');
        $this->assertCount(4, $words);
        $this->assertContains('train', $words);
        $this->assertContains('water', $words);
        $this->assertNotContains('car', $words);
        $this->assertContains('school', $words);
        $this->assertCount(1, $words->intersect(['house', 'home']));
    }

    public function test_new_words_with_a_photo_come_first_and_every_photo_has_its_word_and_credit(): void
    {
        config(['modules.look.round' => 2, 'app.url' => 'https://w2w.test']);
        $this->word('school', '🏫', 'escuela', 1);
        $this->word('question', '❓', 'pregunta', 2);
        $this->word('car', '🚗', 'coche', 90);
        $words = collect(app(LookPractice::class)->round($this->user)['words'])->keyBy('word');
        $this->assertStringStartsWith('https://w2w.test/look/car.jpg?v=', $words['car']['photo']);

        $list = app(LookWords::class)->all();
        $credits = json_decode(file_get_contents(public_path('look/credits.json')), true);
        foreach (glob(public_path('look/*.jpg')) as $f) {
            $name = basename($f, '.jpg');
            $this->assertArrayHasKey($name, $list);
            $this->assertArrayHasKey($name, $credits);
            $this->assertLessThan(150_000, filesize($f), $name);
        }
    }

    public function test_only_with_modules_on_and_words_with_a_picture(): void
    {
        $plain = $this->word('although', '🤷');
        $this->postJson("/api/look/{$plain->id}", ['skipped' => true])->assertNotFound();
        $car = $this->word('car', '🚗');
        $this->say($car, 'car', ['reaction_ms' => 99999])->assertStatus(422);
        config(['modules.mode' => 'off']);
        $this->getJson('/api/look')->assertNotFound();
        $this->postJson("/api/look/{$car->id}", ['skipped' => true])->assertNotFound();
    }
}
