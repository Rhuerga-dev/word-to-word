<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\User;
use App\Models\Word;
use App\Services\DemoService;
use App\Services\LookPractice;
use App\Services\PronunciationService;
use App\Services\SentencePractice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The 0-100 path (docs/contrato-camino.md): stage, percent, today's steps, the test of a stage and the suggestions. No network. */
class JourneyTest extends TestCase
{
    use RefreshDatabase;

    private const WORDS = ['water' => '💧', 'coffee' => '☕', 'house' => '🏠', 'car' => '🚗', 'dog' => '🐕', 'cat' => '🐱', 'bread' => '🍞', 'phone' => '📱', 'door' => '🚪',
        'book' => '📖', 'bed' => '🛏️', 'egg' => '🥚'];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-23 12:00', config('vocab.timezone')));
        config(['modules.mode' => 'on', 'vocab.whisper.url' => 'http://whisper.test', 'vocab.azure_speech.key' => null, 'vocab.ai_gateway.key' => 'test-key']);
        Http::preventStrayRequests();
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    private function journey(): array
    {
        return $this->getJson('/api/journey')->assertOk()->json();
    }

    private function step(string $id): array
    {
        return collect($this->journey()['today']['steps'])->firstWhere('id', $id);
    }

    /** @return array<string, Word> */
    private function words(): array
    {
        foreach (Word::count() === 0 ? self::WORDS : [] as $w => $emoji) {
            Word::create(['word' => $w, 'rank' => 1, 'source' => 'ngsl', 'translation' => "es-{$w}", 'emoji' => $emoji, 'example' => 'x']);
        }

        return Word::all()->keyBy('word')->all();
    }

    private function look(string $word, string $result = 'right', ?int $ms = 1500): void
    {
        app(LookPractice::class)->save($this->user, $this->words()[$word], $result, $ms, 500, null);
    }

    private function sentence(string $key, string $result = 'right', ?string $missing = null, ?int $ms = 1500): void
    {
        app(SentencePractice::class)->save($this->user, $key, $result, $missing, $ms, 500, null);
    }

    private function atStage(int $stage): void
    {
        DB::table('journeys')->updateOrInsert(['user_id' => $this->user->id], ['stage' => $stage]);
    }

    private function talked(int $stage, int $turns = 4): void
    {
        DB::table('journey_talk_days')->insert(['user_id' => $this->user->id, 'day' => '2026-12-20', 'stage' => $stage, 'turns' => $turns]);
    }

    private function keys(int $stage): array
    {
        return array_keys(app(SentencePractice::class)->all($stage));
    }

    /** At stage 2 with the goal done: the test is open. */
    private function readyForTest(bool $talked = true): void
    {
        $this->atStage(2);
        foreach (array_slice($this->keys(2), 0, 16) as $k) {
            $this->sentence($k);
        }
        if ($talked) {
            $this->talked(2);
        }
    }

    /** One spoken answer of a test: the scorer hears every word, or the transcription hears something else. */
    private function say(string $test, string $key, bool $right = true, ?int $ms = 1500)
    {
        $this->partialMock(PronunciationService::class, function ($m) use ($key, $right) {
            $m->shouldReceive('whisperUp')->andReturn(true);
            $m->shouldReceive('whisper')->andReturn(['text' => $right ? app(SentencePractice::class)->get($key)['text'] : 'Banana']);
        });

        return $this->post("/api/sentences/{$key}", ['audio' => UploadedFile::fake()->createWithContent('v.wav', str_repeat('0', 32044)), 'test' => $test, 'reaction_ms' => $ms], ['Accept' => 'application/json']);
    }

    // ---------- who sees it ----------

    public function test_only_with_modules_and_in_the_english_course(): void
    {
        $id = '7d9f9c0e-0000-4000-8000-000000000000';
        $all = function (int $status) use ($id) {
            $this->getJson('/api/journey')->assertStatus($status);
            $this->postJson('/api/journey/test')->assertStatus($status);
            $this->postJson("/api/journey/test/{$id}/finish")->assertStatus($status);
            $this->postJson('/api/journey/suggestion', ['id' => 'slow', 'accept' => true])->assertStatus($status);
        };
        config(['modules.mode' => 'off']);
        $all(404);
        config(['modules.mode' => 'testers', 'modules.testers' => [$this->user->id + 1]]);
        $all(404);
        config(['modules.mode' => 'on']);
        $spanish = Course::create(['code' => 'es-en', 'learn' => 'es', 'from' => 'en', 'name' => 'x', 'speech_locale' => 'es-US', 'active' => true]);
        $this->user->forceFill(['course_id' => $spanish->id])->save();
        $all(404);
    }

    public function test_it_needs_a_session(): void
    {
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/journey')->assertUnauthorized();
    }

    public function test_the_demo_has_its_own_path_and_a_quota_for_the_scored_answers(): void
    {
        $this->words();
        $demo = User::factory()->create(['email' => 'demo-x@'.DemoService::DOMAIN]);
        $this->look('car');
        Sanctum::actingAs($demo);
        $j = $this->journey();
        $this->assertSame([1, 0], [$j['stage']['number'], $j['stage']['percent']]);
        for ($i = 0; $i < 55; $i++) {
            $this->postJson('/api/sentences/it-is-raining', ['skipped' => true])->assertOk();
        }
        $this->travel(2)->minutes();   // the per-minute limit starts again, the quota does not
        for ($i = 0; $i < 25; $i++) {
            $this->postJson('/api/sentences/it-is-raining', ['skipped' => true])->assertOk();
        }
        $this->postJson('/api/sentences/it-is-raining', ['skipped' => true])->assertStatus(429)->assertJson(['demo' => true]);
    }

    // ---------- stage and percent ----------

    public function test_a_new_learner_starts_at_stage_one(): void
    {
        $this->words();
        $j = $this->journey();
        $this->assertSame(['number' => 1, 'from' => 0, 'to' => 10, 'level' => 'A1', 'title' => 'Sonidos y primeras palabras', 'example' => 'coffee, dog, house', 'percent' => 0,
            'practice' => 'images', 'test' => ['unlocked' => false, 'needs' => ['Di bien 12 palabras más', 'Habla un rato con Brainy']]], $j['stage']);
        $this->assertSame(range(10, 100, 10), array_column($j['stages'], 'to'));
        $this->assertSame(['current', ...array_fill(0, 9, 'locked')], array_column($j['stages'], 'state'));
        $this->assertSame([true, true, true, true, false, false, false, false, false, false], array_column($j['stages'], 'ready'));
        $this->assertSame(['images', 'sentences', 'talk', 'mistakes'], array_column($j['today']['steps'], 'id'));
        $this->assertFalse($j['today']['done']);
        $this->assertNull($j['suggestion']);
        $this->assertSame(0, DB::table('journeys')->count());   // looking does not write
    }

    public function test_the_percent_grows_with_different_right_answers_never_goes_down_and_stops_before_the_end(): void
    {
        $this->atStage(2);   // 10 → 20; goal: 16 of its 20 sentences
        $seen = [$this->journey()['stage']['percent']];
        foreach ($this->keys(2) as $i => $k) {
            $this->sentence($k);
            $this->sentence($k);                       // the same one again adds nothing
            $this->sentence($k, 'wrong');              // and failing it later takes nothing away
            $seen[] = $this->journey()['stage']['percent'];
            $this->assertSame($i >= 15, $this->journey()['stage']['test']['unlocked']);
        }
        $sorted = $seen;
        sort($sorted);
        $this->assertSame($sorted, $seen);
        $this->assertSame([10, 14, 19, 19], [$seen[0], $seen[8], $seen[16], $seen[20]]);

        $this->sentence('the-dog-is-running');   // another stage's
        $this->assertSame(19, $this->journey()['stage']['percent']);
    }

    public function test_a_stage_without_content_cannot_be_tested_and_the_day_is_review(): void
    {
        $this->atStage(5);
        $j = $this->journey();
        $this->assertSame([40, 'sentences', false, ['Esta etapa estará lista pronto']], [$j['stage']['percent'], $j['stage']['practice'], $j['stage']['test']['unlocked'], $j['stage']['test']['needs']]);
        $this->postJson('/api/journey/test')->assertStatus(422);
        $this->assertCount(10, $this->getJson('/api/sentences')->assertOk()->json('sentences'));
    }

    // ---------- rounds ----------

    public function test_the_round_of_sentences_follows_the_stage_with_a_few_passed_ones(): void
    {
        // Stage 1, which is also what an old app build always sees: the clips.
        $this->assertSame([], array_diff(array_column($this->getJson('/api/sentences')->json('sentences'), 'key'), $this->keys(3)));

        $this->atStage(2);
        $two = $this->getJson('/api/sentences')->json('sentences');
        $this->assertSame(array_slice($this->keys(2), 0, 10), array_column($two, 'key'));
        $this->assertNull($two[0]['clip']);
        $this->assertSame('🚗', $two[0]['picture']);
        $this->assertStringContainsString('/look/car.jpg', $two[0]['photo']);
        $this->assertSame('Es tuyo. Preséntalo.', $two[0]['hint']);

        $this->atStage(4);
        $keys = array_column($this->getJson('/api/sentences')->json('sentences'), 'key');
        $this->assertCount(8, array_intersect($keys, $this->keys(4)));
        $this->assertCount(2, array_intersect($keys, [...$this->keys(2), ...$this->keys(3)]));
    }

    public function test_the_first_words_are_the_easy_ones(): void
    {
        config(['modules.look.round' => 3]);
        $this->words();
        Word::create(['word' => 'world', 'rank' => 0, 'source' => 'ngsl', 'translation' => 'mundo', 'emoji' => '🌍', 'example' => 'x']);
        $this->assertEqualsCanonicalizing(['water', 'coffee', 'house'], array_column($this->getJson('/api/look')->json('words'), 'word'));
    }

    // ---------- today ----------

    public function test_the_steps_are_done_by_what_was_practised_in_the_learners_day(): void
    {
        $this->atStage(2);
        $this->travelTo(CarbonImmutable::parse('2026-12-22 23:50', config('vocab.timezone')));   // yesterday in Miami, today in UTC
        foreach (array_keys(self::WORDS) as $w) {
            $this->look($w);
        }
        $this->travelTo(CarbonImmutable::parse('2026-12-23 00:10', config('vocab.timezone')));
        $this->assertFalse($this->step('images')['done']);
        foreach (['water', 'coffee', 'house', 'car', 'dog', 'cat', 'bread'] as $w) {
            $this->look($w);
            $this->look($w, 'wrong');
        }
        $this->assertFalse($this->step('images')['done']);   // 7 different ones of 8
        $this->look('phone', 'skipped', null);
        $this->assertTrue($this->step('images')['done']);
        $this->assertFalse($this->step('sentences')['done']);
        foreach (array_slice($this->keys(2), 0, 8) as $k) {
            $this->sentence($k);
        }
        $this->assertTrue($this->step('sentences')['done']);
    }

    public function test_a_step_with_nothing_to_do_is_done_and_empty(): void
    {
        $this->assertSame(['id' => 'sentences', 'title' => 'Frases', 'minutes' => 3, 'done' => true, 'empty' => true], $this->step('sentences'));   // stage 1 has no sentences
        $this->assertSame(['id' => 'mistakes', 'title' => 'Lo que fallaste', 'minutes' => 1, 'done' => true, 'count' => 0, 'empty' => true], $this->step('mistakes'));
    }

    public function test_the_mistakes_step_asks_for_what_failed_before_today_and_does_not_grow(): void
    {
        $this->atStage(2);
        $this->travelTo(now()->subDays(20));
        $this->look('egg', 'wrong');                          // too old
        $this->travelBack();
        $this->travelTo(CarbonImmutable::parse('2026-12-22 12:00', config('vocab.timezone')));
        $this->look('car', 'wrong');
        $this->look('dog', 'wrong');
        $this->look('dog');                                    // fixed the same day
        $this->sentence('i-am-tired', 'almost', 'am');
        $this->travelTo(CarbonImmutable::parse('2026-12-23 12:00', config('vocab.timezone')));

        $this->assertSame([false, 2, 1, 1], [($s = $this->step('mistakes'))['done'], $s['count'], $s['words'], $s['sentences']]);
        $this->sentence('she-is-happy', 'wrong');              // today's failure is for tomorrow
        $this->assertSame(2, $this->step('mistakes')['count']);
        $this->assertSame(['i-am-tired'], array_column($this->getJson('/api/sentences?mistakes=1')->json('sentences'), 'key'));
        $this->assertSame(['car'], array_column($this->getJson('/api/look?mistakes=1')->json('words'), 'word'));

        $this->sentence('i-am-tired', 'almost', 'am');         // tried again: enough for today, even if it failed
        $this->assertSame(1, $this->step('mistakes')['count']);
        $this->look('car');
        $this->assertTrue(($s = $this->step('mistakes'))['done']);
        $this->assertArrayNotHasKey('empty', $s);
        $this->assertSame([], $this->getJson('/api/look?mistakes=1')->json('words'));
    }

    public function test_the_mistakes_are_five_at_most(): void
    {
        $this->travelTo(now()->subDay());
        foreach (array_keys(self::WORDS) as $w) {
            $this->look($w, 'wrong');
        }
        $this->travelBack();
        $this->travelTo(CarbonImmutable::parse('2026-12-23 12:00', config('vocab.timezone')));
        $this->assertSame(5, $this->step('mistakes')['count']);
        $this->assertCount(5, $this->getJson('/api/look?mistakes=1')->json('words'));
    }

    private function talk(string $text)
    {
        return $this->postJson('/api/pet/talk', ['messages' => [['role' => 'user', 'content' => $text]]]);
    }

    public function test_the_chat_counts_real_turns_by_day_and_never_keeps_the_text(): void
    {
        $this->atStage(2);
        Http::fake(['*' => Http::response(['reply' => "Nice! How are you?\nUSED: none"])]);
        $this->assertSame(['topic' => 'Quién eres y cómo estás hoy', 'goal_turns' => 4, 'turns' => 0], array_slice($this->step('talk'), 4));
        $this->talk('Yes')->assertOk();                         // one word is not a turn at this stage
        $this->talk("I'm tired")->assertOk();
        $this->assertSame(1, $this->step('talk')['turns']);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r['message'], 'who the student is and how they feel today'));
        for ($i = 0; $i < 3; $i++) {
            $this->talk('This is my house')->assertOk();
        }
        $this->assertTrue($this->step('talk')['done']);
        $this->assertSame([['day' => '2026-12-23', 'stage' => 2, 'turns' => 4]], DB::table('journey_talk_days')->get(['day', 'stage', 'turns'])->map(fn ($r) => (array) $r)->all());
        $this->assertNotContains('Habla un rato con Brainy', $this->journey()['stage']['test']['needs']);

        // Done: Brainy goes back to a free chat.
        Http::fake(['*' => Http::response(['reply' => "Nice!\nUSED: none"])]);
        $this->travelTo(now()->addDay());
        $this->assertSame([false, 0], [$this->step('talk')['done'], $this->step('talk')['turns']]);
        $this->assertNotContains('Habla un rato con Brainy', $this->journey()['stage']['test']['needs']);   // already done in this stage
    }

    public function test_without_modules_the_chat_is_the_same_and_counts_nothing(): void
    {
        config(['modules.mode' => 'off']);
        Http::fake(['*' => Http::response(['reply' => "Nice!\nUSED: none"])]);
        $this->talk('This is my house')->assertOk();
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r['message'], "Topic of today's short chat"));
        $this->assertSame(0, DB::table('journey_talk_days')->count());
    }

    public function test_a_tired_brainy_or_no_ai_does_not_block_the_day_but_the_test_still_asks_for_the_chat(): void
    {
        $this->words();
        $this->assertFalse($this->step('talk')['done']);
        config(['vocab.ai_gateway.key' => null]);
        $s = $this->step('talk');
        $this->assertSame([true, true, true], [$s['done'], $s['empty'], $s['unavailable']]);
        $this->assertContains('Habla un rato con Brainy', $this->journey()['stage']['test']['needs']);

        config(['vocab.ai_gateway.key' => 'test-key', 'pet.talk.daily_turns' => 0]);
        $this->assertTrue($this->step('talk')['done']);
        config(['pet.talk.daily_turns' => 20, 'pet.talk.global_daily_turns' => 0]);
        $this->assertTrue($this->step('talk')['done']);
    }

    // ---------- the test of a stage ----------

    public function test_the_test_is_closed_until_the_goal(): void
    {
        $this->atStage(2);
        $this->postJson('/api/journey/test')->assertStatus(422);
        $this->assertSame(0, DB::table('journey_tests')->count());
    }

    public function test_passing_moves_to_the_next_stage(): void
    {
        $this->readyForTest();
        $t = $this->postJson('/api/journey/test')->assertOk()->json();
        $this->assertSame(['sentences', ['right' => 8, 'reaction_ms' => 2000]], [$t['kind'], $t['pass']]);
        $this->assertCount(10, array_unique(array_column($t['sentences'], 'key')));
        $this->assertSame([], array_diff(array_column($t['sentences'], 'key'), array_slice($this->keys(2), 0, 16)));   // only what was practised
        $this->assertArrayHasKey('hint', $t['sentences'][0]);
        foreach ($t['sentences'] as $i => $s) {
            $this->say($t['id'], $s['key'], $i < 8)->assertOk()->assertJson(['result' => $i < 8 ? 'right' : 'wrong']);
        }
        $r = $this->postJson("/api/journey/test/{$t['id']}/finish")->assertOk()->json();
        $this->assertSame([true, 8, 10, 1500, 3, 20], [$r['passed'], $r['right'], $r['total'], $r['avg_reaction_ms'], $r['stage']['number'], $r['stage']['percent']]);
        $this->assertSame(['done', 'done', 'current'], array_slice(array_column($this->journey()['stages'], 'state'), 0, 3));

        // It cannot be finished again, nor used to answer.
        $this->postJson("/api/journey/test/{$t['id']}/finish")->assertStatus(422);
        $this->say($t['id'], $t['sentences'][0]['key'])->assertStatus(422);
        $this->assertSame(3, $this->journey()['stage']['number']);
    }

    public function test_the_words_test_of_stage_one(): void
    {
        foreach (array_keys(self::WORDS) as $w) {
            $this->look($w);
        }
        $this->talked(1);
        $t = $this->postJson('/api/journey/test')->assertOk()->json();
        $this->assertSame('look', $t['kind']);
        $this->partialMock(PronunciationService::class, function ($m) {
            $m->shouldReceive('enabled')->andReturn(true);
            $m->shouldReceive('assess')->andReturn(['scores' => ['pron' => 92], 'words' => []]);
        });
        foreach ($t['words'] as $w) {
            $this->post("/api/look/{$w['id']}", ['audio' => UploadedFile::fake()->createWithContent('v.wav', str_repeat('0', 32044)), 'test' => $t['id'], 'reaction_ms' => 900], ['Accept' => 'application/json'])
                ->assertJson(['result' => 'right']);
        }
        $this->postJson("/api/journey/test/{$t['id']}/finish")->assertJson(['passed' => true, 'right' => 10, 'stage' => ['number' => 2, 'percent' => 10]]);
    }

    public function test_only_the_first_answer_counts_and_what_is_not_answered_is_wrong(): void
    {
        $this->readyForTest();
        $t = $this->postJson('/api/journey/test')->json();
        $keys = array_column($t['sentences'], 'key');
        foreach (array_slice($keys, 0, 7) as $k) {
            $this->say($t['id'], $k);
            $this->say($t['id'], $k)->assertOk();              // a repeat adds nothing
        }
        $this->say($t['id'], $keys[7], false);
        $this->say($t['id'], $keys[7])->assertOk()->assertJson(['result' => 'right']);   // practice, but not for the test
        $this->postJson("/api/sentences/{$keys[8]}", ['skipped' => true, 'test' => $t['id']])->assertOk();
        $r = $this->postJson("/api/journey/test/{$t['id']}/finish")->json();
        $this->assertSame([false, 7, 10, 2], [$r['passed'], $r['right'], $r['total'], $r['stage']['number']]);
        $this->assertStringContainsString('Acertaste 7 de 10', $r['message']);
        $this->assertSame(9, DB::table('journey_test_answers')->count());
    }

    public function test_a_silent_answer_can_be_said_again(): void
    {
        $this->readyForTest();
        $t = $this->postJson('/api/journey/test')->json();
        $this->partialMock(PronunciationService::class, function ($m) {
            $m->shouldReceive('whisperUp')->andReturn(true);
            $m->shouldReceive('whisper')->andReturn(['text' => '']);
        });
        $this->post("/api/sentences/{$t['sentences'][0]['key']}", ['audio' => UploadedFile::fake()->createWithContent('v.wav', 'x'), 'test' => $t['id']], ['Accept' => 'application/json'])->assertJson(['result' => 'silent']);
        $this->assertSame(0, DB::table('journey_test_answers')->count());
    }

    public function test_items_of_outside_and_other_learners_tests_are_rejected_before_the_audio_is_heard(): void
    {
        $this->readyForTest();
        $t = $this->postJson('/api/journey/test')->json();
        $outside = array_values(array_diff($this->keys(2), array_column($t['sentences'], 'key')))[0];
        $this->postJson("/api/sentences/{$outside}", ['skipped' => true, 'test' => $t['id']])->assertStatus(422);
        $word = $this->words()['car'];
        $this->postJson("/api/look/{$word->id}", ['skipped' => true, 'test' => $t['id']])->assertStatus(422);
        $before = DB::table('sentence_attempts')->count();

        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/sentences/{$t['sentences'][0]['key']}", ['skipped' => true, 'test' => $t['id']])->assertNotFound();
        $this->postJson("/api/journey/test/{$t['id']}/finish")->assertNotFound();
        $this->postJson("/api/sentences/{$t['sentences'][0]['key']}", ['skipped' => true, 'test' => 'nope'])->assertNotFound();
        $this->assertSame($before, DB::table('sentence_attempts')->count());
        $this->assertNull(DB::table('journey_tests')->value('finished_at'));
    }

    public function test_it_expires(): void
    {
        $this->readyForTest();
        $t = $this->postJson('/api/journey/test')->json();
        $this->travel(61)->minutes();
        $this->postJson("/api/sentences/{$t['sentences'][0]['key']}", ['skipped' => true, 'test' => $t['id']])->assertNotFound();
        $this->postJson("/api/journey/test/{$t['id']}/finish")->assertNotFound();
    }

    public function test_slow_without_times_or_without_the_chat_does_not_pass(): void
    {
        $this->readyForTest(talked: false);
        $run = function (?int $ms) {
            $t = $this->postJson('/api/journey/test')->json();
            foreach ($t['sentences'] as $s) {
                $this->say($t['id'], $s['key'], true, $ms);
            }

            return $this->postJson("/api/journey/test/{$t['id']}/finish")->assertOk()->json();
        };
        $r = $run(1200);
        $this->assertFalse($r['passed']);
        $this->assertStringContainsString('Brainy', $r['message']);
        $this->talked(1);                                       // a chat of another stage does not count
        $this->assertFalse($run(1200)['passed']);

        $this->talked(2);
        $this->travel(2)->minutes();
        $r = $run(2000);                                        // exactly the limit is not under it
        $this->assertFalse($r['passed']);
        $this->assertStringContainsString('más rápido', $r['message']);
        $this->travel(2)->minutes();
        $this->assertFalse($run(null)['passed']);
        $this->travel(2)->minutes();
        $this->assertTrue($run(1999)['passed']);
    }

    public function test_an_old_test_cannot_skip_a_stage(): void
    {
        $this->readyForTest();
        $tests = [$this->postJson('/api/journey/test')->json(), $this->postJson('/api/journey/test')->json()];
        foreach ($tests as $t) {
            foreach ($t['sentences'] as $s) {
                $this->say($t['id'], $s['key']);
            }
            $this->assertSame(3, $this->postJson("/api/journey/test/{$t['id']}/finish")->json('stage.number'));
        }
    }

    // ---------- suggestions ----------

    private function suggestion(): ?array
    {
        return $this->journey()['suggestion'];
    }

    /** $wrong sentences without a piece among $total. */
    private function missed(string $code, int $wrong, int $total): void
    {
        for ($i = 0; $i < $total; $i++) {
            $k = $this->keys(2)[$i];
            $i < $wrong ? $this->sentence($k, 'almost', $code) : $this->sentence($k);
        }
    }

    public function test_a_piece_that_is_missing_again_and_again(): void
    {
        $this->atStage(2);
        $this->missed('is', 4, 9);
        $this->assertNull($this->suggestion());                 // 9 answers: too little data
        $this->sentence($this->keys(2)[10]);
        $this->assertSame(['id' => 'missing-is', 'text' => 'Repite las frases con «is».', 'why' => 'Te faltó en 4 de tus últimas 10 frases.', 'action' => 'sentences', 'accepted' => false], $this->suggestion());
    }

    public function test_two_misses_are_not_a_pattern(): void
    {
        $this->atStage(2);
        $this->missed('s', 2, 12);
        $this->assertNull($this->suggestion());
    }

    public function test_accepting_marks_it_and_the_next_round_starts_with_those_sentences(): void
    {
        $this->atStage(2);
        $this->missed('article', 4, 10);
        $r = $this->postJson('/api/journey/suggestion', ['id' => 'missing-article', 'accept' => true])->assertOk()->json();
        $this->assertTrue($r['suggestion']['accepted']);
        $this->assertSame(2, $r['stage']['number']);
        $first = array_column($this->getJson('/api/sentences')->json('sentences'), 'key');
        $this->assertEqualsCanonicalizing(['it-is-a-dog', 'it-is-a-flower', 'it-is-an-egg', 'she-is-a-doctor', 'he-is-a-teacher'], array_slice($first, 0, 5));
        $this->travelTo(now()->addDay());
        $this->assertFalse($this->suggestion()['accepted']);
    }

    public function test_refused_is_not_offered_for_seven_days_and_the_next_one_takes_its_place(): void
    {
        config(['journey.suggest.window_days' => 30]);
        $this->atStage(2);
        $this->missed('is', 4, 10);
        foreach (range(1, 3) as $_) {
            $this->look('car', 'wrong');
        }
        $this->postJson('/api/journey/suggestion', ['id' => 'slow', 'accept' => false])->assertOk();   // not the one offered
        $this->assertSame(0, DB::table('journey_suggestions')->count());
        $r = $this->postJson('/api/journey/suggestion', ['id' => 'missing-is', 'accept' => false])->assertOk()->json('suggestion');
        $this->assertSame(['Repasa la palabra «car».', 'La fallaste 3 veces en los últimos 14 días.', 'mistakes'], [$r['text'], $r['why'], $r['action']]);
        $this->travelTo(now()->addDays(6));
        $this->assertNotSame('missing-is', $this->suggestion()['id']);
        $this->travelTo(now()->addDay());
        $this->assertSame('missing-is', $this->suggestion()['id']);
        $this->postJson('/api/journey/suggestion', ['accept' => false])->assertStatus(422);
    }

    public function test_a_word_failed_three_times_only_until_it_comes_out_right(): void
    {
        $this->look('bread', 'wrong');
        $this->look('bread', 'skipped', null);
        $this->assertNull($this->suggestion());
        $this->look('bread', 'wrong');
        $this->assertStringContainsString('«bread»', $this->suggestion()['text']);
        $this->look('bread');
        $this->assertNull($this->suggestion());
    }

    public function test_slow_reactions(): void
    {
        foreach (array_slice(array_keys(self::WORDS), 0, 9) as $w) {
            $this->look($w, 'right', 3400);
        }
        $this->assertNull($this->suggestion());
        $this->look('book', 'right', 3400);
        $this->assertSame(['slow', 'images', 'Tardas 3,4 s de media en tus últimos 10 aciertos; la meta es bajar de 2.'], [($s = $this->suggestion())['id'], $s['action'], $s['why']]);
    }

    public function test_a_weak_sound_only_while_it_keeps_failing(): void
    {
        $row = ['user_id' => $this->user->id, 'phoneme' => 'θ', 'last_word' => 'think', 'created_at' => now()];
        DB::table('phoneme_errors')->insert($row + ['count' => 4, 'updated_at' => now()]);
        $this->assertNull($this->suggestion());
        DB::table('phoneme_errors')->update(['count' => 7]);
        $this->assertSame(['sound-θ', 'sounds', 'Te ha salido flojo 7 veces.'], [($s = $this->suggestion())['id'], $s['action'], $s['why']]);
        DB::table('phoneme_errors')->update(['updated_at' => now()->subDays(9)]);
        $this->assertNull($this->suggestion());
    }

    public function test_good_results_offer_the_test_but_only_when_nothing_is_missing(): void
    {
        $this->readyForTest(talked: false);
        $this->assertNull($this->suggestion());
        $this->talked(2);
        $this->assertSame(['test-2', 'test', 'Acertaste 10 de tus últimas 10 y tardas 1,5 s.'], [($s = $this->suggestion())['id'], $s['action'], $s['why']]);
        $this->postJson('/api/journey/suggestion', ['id' => 'test-2', 'accept' => true])->assertJsonPath('stage.number', 2);   // it never skips a stage
    }

    // ---------- the rest of the app ----------

    public function test_reset_starts_the_path_again_and_deleting_the_account_takes_it_all(): void
    {
        $this->readyForTest();
        $t = $this->postJson('/api/journey/test')->json();
        $this->postJson("/api/sentences/{$t['sentences'][0]['key']}", ['skipped' => true, 'test' => $t['id']])->assertOk();
        $this->postJson('/api/reset', ['password' => 'password'])->assertNoContent();
        $this->assertSame([1, 0], [$this->journey()['stage']['number'], $this->journey()['stage']['percent']]);
        $this->assertSame(0, DB::table('journey_test_answers')->count());

        $this->readyForTest();
        $this->user->delete();
        foreach (['journeys', 'journey_tests', 'journey_talk_days', 'journey_suggestions'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
    }

    public function test_the_fixed_texts_have_their_english(): void
    {
        $en = json_decode(file_get_contents(base_path('lang/en.json')), true);
        foreach (config('journey.stages') as $s) {
            $this->assertArrayHasKey($s['title'], $en);
            $this->assertArrayHasKey($s['topic'], $en);
        }
        foreach (['Imágenes', 'Frases', 'Úsalo con Brainy', 'Lo que fallaste', 'Habla un rato con Brainy', 'Esta etapa estará lista pronto', 'Ya puedes hacer la prueba de esta etapa.'] as $text) {
            $this->assertArrayHasKey($text, $en);
        }
    }
}
