<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Word;
use App\Services\CoachService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** plan-modulos F7: weekly coach (rules over review_logs, capped AI tip, one report per week, GET /api/coach). */
class CoachTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, int> word => id */
    private array $words = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Wednesday 16-dec-2026 → ISO week starts Monday 14-dec; window = 10-dec … 16-dec.
        $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00', config('vocab.timezone')));
        config(['vocab.ai_gateway.key' => 'test-key', 'modules.mode' => 'on']);
        Sleep::fake();
        foreach (['borrow', 'though', 'enough', 'weird', 'thorough', 'apple', 'house', 'water', 'green'] as $i => $w) {
            $this->words[$w] = Word::create(['word' => $w, 'rank' => $i + 1, 'source' => 'ngsl', 'translation' => "es-{$w}",
                'example' => "a *{$w}*"])->id;
        }
    }

    private function log(User $user, string $word, string $grade, string $day = '2026-12-15', ?int $score = null): void
    {
        DB::table('review_logs')->insert(['user_id' => $user->id, 'word_id' => $this->words[$word], 'grade' => $grade,
            'method' => 'tap', 'word_score' => $score, 'reviewed_on' => $day, 'created_at' => now()]);
    }

    private function know(User $user, string $word, float $stability): void
    {
        DB::table('user_words')->insert(['user_id' => $user->id, 'word_id' => $this->words[$word], 'level' => 2,
            'stability' => $stability, 'introduced_at' => '2026-12-01', 'next_review' => '2026-12-20',
            'created_at' => now(), 'updated_at' => now()]);
    }

    /** A learner with a typical week: 3 study days, failed words, one weak pronunciation, an old log out of the window. */
    private function learner(): User
    {
        $user = User::factory()->create();
        foreach (['again', 'hard', 'again'] as $g) {
            $this->log($user, 'though', $g, '2026-12-14');
        }
        $this->log($user, 'enough', 'again', '2026-12-15');
        $this->log($user, 'enough', 'hard', '2026-12-16');
        $this->log($user, 'borrow', 'hard', '2026-12-16');
        $this->log($user, 'weird', 'good', '2026-12-16', score: 40);
        $this->log($user, 'apple', 'good', '2026-12-16', score: 95);
        $this->log($user, 'house', 'again', '2026-12-01');   // before the window: ignored
        foreach (['water' => 1.0, 'green' => 9.0, 'house' => 3.0, 'apple' => 50.0] as $w => $s) {
            $this->know($user, $w, $s);
        }

        return $user;
    }

    private function coach(): CoachService
    {
        return app(CoachService::class);
    }

    public function test_rules_pick_the_most_failed_and_weak_words_and_count_the_week(): void
    {
        $stats = $this->coach()->stats($this->learner());

        $this->assertSame(['though', 'enough', 'borrow'], array_column($stats['failed'], 'word'));
        $this->assertSame([3, 2, 1], array_column($stats['failed'], 'fails'));
        $this->assertSame(['weird'], array_column($stats['weak_pronunciation'], 'word'));
        $this->assertSame([8, 2, 3, 3, 3, 25], [$stats['reviews'], $stats['right'], $stats['again'], $stats['hard'],
            $stats['study_days'], $stats['accuracy']]);
        $this->assertSame(['2026-12-10', '2026-12-16'], [$stats['from'], $stats['to']]);
    }

    public function test_five_exercises_failed_first_then_pronunciation_then_weakest_known(): void
    {
        $user = $this->learner();
        $ex = $this->coach()->exercises($user, $this->coach()->stats($user));

        $this->assertCount(5, $ex);
        $this->assertSame(['though', 'enough', 'borrow', 'weird', 'water'],
            array_map(fn ($e) => array_search($e['word_id'], $this->words, true), $ex));
        $this->assertSame(['failed', 'failed', 'failed', 'pronunciation', 'review'], array_column($ex, 'reason'));
    }

    public function test_ai_writes_the_tip_with_only_words_and_numbers(): void
    {
        Http::fake(['*' => Http::response(['reply' => '"Repasa though y enough cada día."'])]);
        $user = $this->learner();

        $this->artisan('coach:weekly')->assertSuccessful();

        $row = DB::table('coach_reports')->sole();
        $this->assertSame([$user->id, '2026-12-14', 'Repasa though y enough cada día.', true],
            [(int) $row->user_id, substr($row->week_start, 0, 10), $row->advice, (bool) $row->ai]);
        $this->assertCount(5, json_decode($row->exercises, true));
        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $req) => str_contains($req['message'], 'most failed words: though, enough, borrow')
            && ! str_contains($req['message'], $user->email) && ! str_contains($req['message'], $user->name));
        $this->assertSame(1, (int) DB::table('daily_counters')->where(['user_id' => $user->id, 'name' => 'coach_ai'])->value('count'));
        $this->assertSame(1, (int) DB::table('daily_counters')->where(['user_id' => 0, 'name' => 'coach_ai'])->value('count'));
    }

    public function test_global_cap_reached_uses_the_template_without_calling_the_ai(): void
    {
        Http::fake();
        config(['coach.ai.global_daily' => 2]);
        DB::table('daily_counters')->insert(['user_id' => 0, 'name' => 'coach_ai', 'day' => '2026-12-16', 'count' => 2]);
        $this->learner();

        $this->artisan('coach:weekly')->assertSuccessful();

        Http::assertNothingSent();
        $row = DB::table('coach_reports')->sole();
        $this->assertFalse((bool) $row->ai);
        $this->assertStringContainsString('though, enough, borrow', $row->advice);
        $this->assertStringContainsString('estudiaste 3 días', $row->advice);
    }

    public function test_per_user_cap_reached_uses_the_template_without_calling_the_ai(): void
    {
        Http::fake(['*' => Http::response(['reply' => 'Consejo de la IA.'])]);
        $user = $this->learner();
        $this->artisan('coach:weekly')->assertSuccessful();
        $this->assertTrue((bool) DB::table('coach_reports')->value('ai'));

        // Same day again: per-learner cap (1) already used.
        $this->artisan('coach:weekly')->assertSuccessful();
        Http::assertSentCount(1);
        $this->assertFalse((bool) DB::table('coach_reports')->where('user_id', $user->id)->value('ai'));
    }

    public function test_ai_error_uses_the_template_and_reports_quietly(): void
    {
        Http::fake(['*' => Http::response('down', 500)]);
        $this->learner();

        $this->artisan('coach:weekly')->assertSuccessful()->doesntExpectOutputToContain('down');

        $row = DB::table('coach_reports')->sole();
        $this->assertFalse((bool) $row->ai);
        $this->assertSame(CoachService::templateAdvice(json_decode($row->stats, true)), $row->advice);
    }

    public function test_no_ai_flag_and_unverified_email_never_call_the_ai(): void
    {
        Http::fake();
        $this->learner();
        $this->artisan('coach:weekly --no-ai')->assertSuccessful();

        $unverified = $this->learner();
        $unverified->forceFill(['email_verified_at' => null])->save();
        $this->artisan('coach:weekly', ['--user' => $unverified->id])->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame(2, DB::table('coach_reports')->where('ai', false)->count());
        $this->assertSame(0, DB::table('daily_counters')->count());
    }

    public function test_one_report_per_learner_and_week(): void
    {
        $user = $this->learner();
        $this->artisan('coach:weekly --no-ai')->assertSuccessful();
        $this->log($user, 'green', 'again', '2026-12-16');
        $this->artisan('coach:weekly --no-ai')->assertSuccessful();

        $row = DB::table('coach_reports')->sole();
        $this->assertSame(9, json_decode($row->stats, true)['reviews']);   // updated, not duplicated

        // Next week → a new row.
        $this->travelTo(CarbonImmutable::parse('2026-12-21 12:00', config('vocab.timezone')));
        $this->log($user, 'green', 'good', '2026-12-21');
        $this->artisan('coach:weekly --no-ai')->assertSuccessful();
        $this->assertSame(['2026-12-14', '2026-12-21'],
            DB::table('coach_reports')->orderBy('week_start')->pluck('week_start')->map(fn ($d) => substr($d, 0, 10))->all());
    }

    public function test_dry_writes_nothing_and_spends_no_ai(): void
    {
        Http::fake();
        $this->learner();

        $this->artisan('coach:weekly --dry')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame(0, DB::table('coach_reports')->count());
        $this->assertSame(0, DB::table('daily_counters')->count());
    }

    public function test_modules_off_does_nothing(): void
    {
        config(['modules.mode' => 'off']);
        Http::fake();
        $user = $this->learner();

        $this->artisan('coach:weekly')->assertSuccessful();
        $this->assertSame(0, DB::table('coach_reports')->count());
        Http::assertNothingSent();

        Sanctum::actingAs($user);
        $this->getJson('/api/coach')->assertNotFound();
    }

    public function test_testers_mode_only_reports_testers(): void
    {
        $tester = $this->learner();
        $other = $this->learner();
        config(['modules.mode' => 'testers', 'modules.testers' => [$tester->id]]);

        $this->artisan('coach:weekly --no-ai')->assertSuccessful();

        $this->assertSame([$tester->id], DB::table('coach_reports')->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        Sanctum::actingAs($other);
        $this->getJson('/api/coach')->assertNotFound();
    }

    public function test_learner_without_reviews_gets_no_report(): void
    {
        User::factory()->create();
        $this->artisan('coach:weekly --no-ai')->assertSuccessful();
        $this->assertSame(0, DB::table('coach_reports')->count());
    }

    public function test_api_needs_login_and_answers_204_without_a_report(): void
    {
        $this->getJson('/api/coach')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/coach')->assertNoContent();
    }

    public function test_api_shows_only_the_learners_own_latest_report(): void
    {
        $mine = $this->learner();
        $other = $this->learner();
        $this->artisan('coach:weekly --no-ai')->assertSuccessful();
        DB::table('coach_reports')->where('user_id', $other->id)->update(['advice' => 'OTHER LEARNER TIP']);
        // An older report of mine must not win over the latest one.
        DB::table('coach_reports')->insert(['user_id' => $mine->id, 'week_start' => '2026-12-07', 'advice' => 'old',
            'stats' => '{}', 'exercises' => '[]', 'ai' => false, 'created_at' => now(), 'updated_at' => now()]);

        Sanctum::actingAs($mine);
        $res = $this->getJson('/api/coach?user_id='.$other->id)->assertOk()
            ->assertJsonPath('week_start', '2026-12-14')
            ->assertJsonPath('ai', false)
            ->assertJsonPath('stats.reviews', 8)
            ->assertJsonPath('exercises.0', ['word_id' => $this->words['though'], 'word' => 'though',
                'translation' => 'es-though', 'reason' => 'failed']);
        $this->assertCount(5, $res->json('exercises'));
        $this->assertStringNotContainsString('OTHER LEARNER TIP', $res->getContent());
    }
}
