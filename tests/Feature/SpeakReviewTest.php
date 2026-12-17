<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserWord;
use App\Models\Word;
use App\Services\BrainyTalk;
use App\Services\SpeakReview;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** plan-modulos F4: POST /api/words/{word}/speak-review, the spoken review that grades only the target word. */
class SpeakReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00', config('vocab.timezone')));
        config(['vocab.ai_gateway.key' => 'test-key', 'vocab.srs' => 'fsrs', 'modules.mode' => 'on']);
        Http::preventStrayRequests();
        $this->user = User::factory()->create(['cefr_level' => 'A2']);
        Sanctum::actingAs($this->user);
    }

    private function owned(string $word = 'borrow', ?User $owner = null): UserWord
    {
        $w = Word::create(['word' => $word, 'rank' => 1, 'source' => 'ngsl', 'translation' => 'pedir prestado',
            'definition' => 'to take something from someone and give it back later',
            'definition_easy' => 'To take something for a short time and give it back.',
            'gloss' => 'take and return', 'example' => 'Can I *borrow* your pen?']);

        return UserWord::create(['user_id' => ($owner ?? $this->user)->id, 'word_id' => $w->id, 'level' => 2, 'reviews' => 2,
            'stability' => 5.0, 'difficulty' => 5.0, 'last_reviewed_on' => '2026-12-04', 'next_review' => '2026-12-09',
            'introduced_at' => '2026-11-30']);
    }

    private function speak(UserWord $uw, string $mode, string $heard, array $extra = []): TestResponse
    {
        return $this->postJson("/api/words/{$uw->word_id}/speak-review", ['mode' => $mode, 'heard' => $heard] + $extra);
    }

    private function fakeAi(string $verdict): void
    {
        Http::fake(['*' => Http::response(['reply' => $verdict])]);
    }

    public function test_off_answers_404_and_reviews_nothing(): void
    {
        config(['modules.mode' => 'off']);
        $uw = $this->owned();

        $this->speak($uw, 'say', 'borrow')->assertNotFound();
        $this->assertSame(0, DB::table('review_logs')->count());
        $this->assertSame(2, $uw->fresh()->reviews);
    }

    public function test_testers_mode_only_lets_testers_in(): void
    {
        config(['modules.mode' => 'testers', 'modules.testers' => [$this->user->id + 1000]]);
        $this->speak($this->owned(), 'say', 'borrow')->assertNotFound();
    }

    public function test_another_learners_word_is_404(): void
    {
        $other = User::factory()->create();
        $uw = $this->owned('borrow', $other);

        $this->speak($uw, 'say', 'borrow')->assertNotFound();
        $this->assertSame(0, DB::table('review_logs')->count());
    }

    public function test_say_mode_right_is_good_without_ai_and_logs_a_spoken_review(): void
    {
        $uw = $this->owned();

        $res = $this->speak($uw, 'say', 'I borrowed it')->assertOk()
            ->assertJsonPath('result', 'right')->assertJsonPath('rating', 'good')->assertJsonPath('method', 'match')
            ->assertJsonPath('tip', null);

        Http::assertNothingSent();
        $this->assertNotNull($res->json('next_review'));
        $this->assertNotNull($res->json('feedback'));
        $log = DB::table('review_logs')->sole();
        $this->assertSame('spoken', $log->method);
        $this->assertSame('good', $log->grade);
        $this->assertSame('right', $log->result);
        $this->assertSame(3, $uw->fresh()->reviews);
    }

    public function test_say_mode_wrong_is_again(): void
    {
        $uw = $this->owned();

        $this->speak($uw, 'say', 'lend')->assertOk()
            ->assertJsonPath('result', 'wrong')->assertJsonPath('rating', 'again');

        Http::assertNothingSent();
        $this->assertSame('again', DB::table('review_logs')->value('grade'));
    }

    public function test_say_mode_spanish_translation_is_wrong_with_a_tip(): void
    {
        $uw = $this->owned();

        $this->speak($uw, 'say', 'pedir prestado')->assertOk()
            ->assertJsonPath('result', 'wrong')->assertJsonPath('rating', 'again')->assertJsonPath('method', 'translation')
            ->assertJson(fn ($json) => $json->whereType('tip', 'string')->etc());

        Http::assertNothingSent();
        $this->assertSame('again', DB::table('review_logs')->value('grade'));
    }

    public function test_explain_mode_spanish_is_good_at_the_first_level_without_ai(): void
    {
        $this->fakeAi('WRONG');

        $this->speak($this->owned(), 'explain', 'pedir prestado')->assertOk()
            ->assertJsonPath('result', 'right')->assertJsonPath('rating', 'good')->assertJsonPath('method', 'translation');

        Http::assertNothingSent();
    }

    public function test_explain_mode_spanish_is_hard_at_later_levels(): void
    {
        $this->user->forceFill(['grading_mode' => 'sentence'])->save();
        $this->fakeAi('WRONG');

        $this->speak($this->owned(), 'explain', 'Pedir prestado')->assertOk()
            ->assertJsonPath('result', 'partly')->assertJsonPath('rating', 'hard');
    }

    public function test_explain_mode_uses_the_ai_and_counts_it(): void
    {
        $this->fakeAi('RIGHT');
        $uw = $this->owned();

        $this->speak($uw, 'explain', 'You take a thing and you give it back')->assertOk()
            ->assertJsonPath('result', 'right')->assertJsonPath('rating', 'good')->assertJsonPath('method', 'ai');

        Http::assertSentCount(1);
        $day = BrainyTalk::day();
        $this->assertSame(1, (int) DB::table('daily_counters')->where(['user_id' => $this->user->id, 'name' => SpeakReview::COUNTER, 'day' => $day])->value('count'));
        $this->assertSame(1, (int) DB::table('daily_counters')->where(['user_id' => 0, 'name' => SpeakReview::COUNTER, 'day' => $day])->value('count'));
    }

    public function test_explain_mode_partly_from_ai_is_hard(): void
    {
        $this->fakeAi('PARTLY');
        $this->speak($this->owned(), 'explain', 'something with money maybe')->assertOk()
            ->assertJsonPath('result', 'partly')->assertJsonPath('rating', 'hard');
    }

    public function test_cap_reached_falls_back_to_keywords_without_calling_the_ai(): void
    {
        config(['modules.speak_review.daily_ai' => 1]);
        DB::table('daily_counters')->insert(['user_id' => $this->user->id, 'name' => SpeakReview::COUNTER,
            'day' => BrainyTalk::day(), 'count' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->fakeAi('WRONG');

        $this->speak($this->owned(), 'explain', 'you take something for a short time and give it back')->assertOk()
            ->assertJsonPath('method', 'keywords')->assertJsonPath('result', 'right')->assertJsonPath('rating', 'good');

        Http::assertNothingSent();
    }

    public function test_global_cap_also_stops_the_ai(): void
    {
        config(['modules.speak_review.global_daily_ai' => 5]);
        DB::table('daily_counters')->insert(['user_id' => 0, 'name' => SpeakReview::COUNTER,
            'day' => BrainyTalk::day(), 'count' => 5, 'created_at' => now(), 'updated_at' => now()]);
        $this->fakeAi('RIGHT');

        $this->speak($this->owned(), 'explain', 'I can borrow your pen')->assertOk()
            ->assertJsonPath('method', 'keywords')->assertJsonPath('result', 'partly');

        Http::assertNothingSent();
    }

    public function test_ai_failure_falls_back_to_keywords_and_hides_the_error(): void
    {
        Http::fake(['*' => Http::response('boom', 500)]);

        $res = $this->speak($this->owned(), 'explain', 'no idea')->assertOk()
            ->assertJsonPath('method', 'keywords')->assertJsonPath('result', 'wrong')->assertJsonPath('rating', 'again');
        $this->assertStringNotContainsString('boom', $res->getContent());
    }

    public function test_weak_pronunciation_turns_right_into_hard_with_a_tip(): void
    {
        $uw = $this->owned();

        $this->speak($uw, 'say', 'borrow', ['word_score' => 40])->assertOk()
            ->assertJsonPath('result', 'right')->assertJsonPath('rating', 'hard')
            ->assertJson(fn ($json) => $json->whereType('tip', 'string')->etc());

        $log = DB::table('review_logs')->sole();
        $this->assertSame('hard', $log->grade);
        $this->assertSame(40, (int) $log->word_score);
    }

    public function test_good_pronunciation_stays_good(): void
    {
        $this->speak($this->owned(), 'say', 'borrow', ['word_score' => 90])->assertOk()->assertJsonPath('rating', 'good');
    }

    public function test_silence_is_not_a_review(): void
    {
        $uw = $this->owned();

        $this->speak($uw, 'say', '   ')->assertOk()->assertJsonPath('silent', true);
        $this->assertSame(0, DB::table('review_logs')->count());
    }

    public function test_bad_mode_is_rejected(): void
    {
        $this->speak($this->owned(), 'shout', 'borrow')->assertUnprocessable();
    }

    public function test_word_forms(): void
    {
        $this->assertTrue(SpeakReview::containsForm('study', 'she studied a lot'));
        $this->assertTrue(SpeakReview::containsForm('stop', 'we stopped there'));
        $this->assertTrue(SpeakReview::containsForm('make', 'I am making bread'));
        $this->assertTrue(SpeakReview::containsForm('give up', 'never gives up'));
        $this->assertFalse(SpeakReview::containsForm('car', 'a careful driver'));
    }
}
