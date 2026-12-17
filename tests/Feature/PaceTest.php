<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PaceService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** plan-modulos F6: adaptive pace (weekly rule, pace:weekly, GET /api/pace, PUT /api/settings). */
class PaceTest extends TestCase
{
    use RefreshDatabase;

    private int $wordSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00', config('vocab.timezone')));
        config(['modules.mode' => 'on']);
    }

    /** A learner already carried over into modules, with automatic pace. */
    private function learner(int $daily = 20, bool $auto = true): User
    {
        $user = User::factory()->create(['daily_new' => $daily]);
        $user->forceFill(['daily_new_auto' => $auto])->save();
        DB::table('pace_changes')->insert(['user_id' => $user->id, 'from_daily' => 10, 'to_daily' => $daily, 'auto' => $auto,
            'reason' => 'carry_over', 'created_at' => now()->subDays(30), 'updated_at' => now()->subDays(30)]);

        return $user->fresh();
    }

    /**
     * $reviews reviews of young words spread over $days days of the last week; $right of them graded good.
     * $due = how many of those words are due today (backlog).
     */
    private function history(User $user, int $reviews, int $right, int $days, int $due = 0): void
    {
        for ($i = 0; $i < $reviews; $i++) {
            $this->wordSeq++;
            $wordId = DB::table('words')->insertGetId(['word' => "w{$this->wordSeq}", 'rank' => $this->wordSeq, 'source' => 'ngsl',
                'created_at' => now(), 'updated_at' => now()]);
            DB::table('user_words')->insert(['user_id' => $user->id, 'word_id' => $wordId, 'level' => 1,
                'introduced_at' => '2026-12-01', 'next_review' => $i < $due ? '2026-12-13' : '2026-12-30',
                'created_at' => now(), 'updated_at' => now()]);
            DB::table('review_logs')->insert(['user_id' => $user->id, 'word_id' => $wordId,
                'grade' => $i < $right ? 'good' : 'again', 'method' => 'tap',
                'reviewed_on' => CarbonImmutable::parse('2026-12-14')->subDays(1 + $i % $days)->toDateString(), 'created_at' => now()]);
        }
    }

    private function weekly(User $user): array
    {
        return app(PaceService::class)->run($user->fresh());
    }

    // ---------- Weekly rule ----------

    public function test_high_accuracy_and_regular_study_goes_up_and_writes_a_pace_change(): void
    {
        $user = $this->learner(20);
        $this->history($user, 30, 28, 5);

        $r = $this->weekly($user);

        $this->assertSame(PaceService::REASON_UP, $r['reason']);
        $this->assertSame(25, (int) $user->fresh()->daily_new);
        $row = DB::table('pace_changes')->where('reason', PaceService::REASON_UP)->sole();
        $this->assertSame([20, 25, 1], [(int) $row->from_daily, (int) $row->to_daily, (int) $row->auto]);
        $this->assertEqualsWithDelta(0.933, (float) $row->accuracy, 0.001);
    }

    public function test_high_accuracy_but_few_study_days_does_not_go_up(): void
    {
        $user = $this->learner(20);
        $this->history($user, 30, 30, 4);

        $this->assertNull($this->weekly($user)['reason']);
        $this->assertSame(20, (int) $user->fresh()->daily_new);
    }

    public function test_low_accuracy_goes_down(): void
    {
        $user = $this->learner(20);
        $this->history($user, 30, 18, 5); // 60 %

        $this->assertSame(PaceService::REASON_LOW_ACCURACY, $this->weekly($user)['reason']);
        $this->assertSame(15, (int) $user->fresh()->daily_new);
    }

    public function test_a_big_backlog_goes_down_even_with_good_accuracy(): void
    {
        config(['pace.backlog_max' => 10]);
        $user = $this->learner(20);
        $this->history($user, 30, 30, 6, due: 11);

        $this->assertSame(PaceService::REASON_BACKLOG, $this->weekly($user)['reason']);
        $this->assertSame(15, (int) $user->fresh()->daily_new);
    }

    public function test_middle_accuracy_changes_nothing(): void
    {
        $user = $this->learner(20);
        $this->history($user, 30, 24, 6); // 80 %

        $this->assertNull($this->weekly($user)['reason']);
        $this->assertSame(20, (int) $user->fresh()->daily_new);
        $this->assertSame(0, DB::table('pace_changes')->where('reason', '!=', 'carry_over')->count());
    }

    public function test_too_little_data_changes_nothing(): void
    {
        $user = $this->learner(20);
        $this->history($user, 10, 10, 5);

        $r = $this->weekly($user);
        $this->assertSame('too_little_data', $r['skip']);
        $this->assertSame(20, (int) $user->fresh()->daily_new);
    }

    public function test_never_goes_above_40_or_below_5(): void
    {
        $top = $this->learner(38);
        $this->history($top, 30, 30, 7);
        $this->weekly($top);
        $this->assertSame(40, (int) $top->fresh()->daily_new);

        $atTop = $this->learner(40);
        $this->history($atTop, 30, 30, 7);
        $this->assertSame('at_limit', $this->weekly($atTop)['skip']);
        $this->assertSame(40, (int) $atTop->fresh()->daily_new);

        $low = $this->learner(7);
        $this->history($low, 30, 5, 5);
        $this->weekly($low);
        $this->assertSame(5, (int) $low->fresh()->daily_new);

        $atLow = $this->learner(5);
        $this->history($atLow, 30, 5, 5);
        $this->weekly($atLow);
        $this->assertSame(5, (int) $atLow->fresh()->daily_new);
        $this->assertSame(0, DB::table('pace_changes')->where('user_id', $atLow->id)->where('reason', 'like', 'weekly%')->count());
    }

    public function test_a_second_run_in_the_same_week_does_nothing(): void
    {
        $user = $this->learner(20);
        $this->history($user, 30, 30, 5);
        $this->weekly($user);
        $this->weekly($user);

        $this->assertSame(25, (int) $user->fresh()->daily_new);
    }

    public function test_auto_off_is_left_untouched(): void
    {
        $user = $this->learner(20, auto: false);
        $this->history($user, 30, 30, 7);

        $this->artisan('pace:weekly')->assertSuccessful();
        $this->assertSame(20, (int) $user->fresh()->daily_new);
    }

    public function test_learner_not_carried_over_yet_is_left_untouched(): void
    {
        $user = User::factory()->create(['daily_new' => 10]); // daily_new_auto defaults to true
        $this->history($user, 30, 30, 7);

        $this->artisan('pace:weekly')->assertSuccessful();
        $this->assertSame(10, (int) $user->fresh()->daily_new);
    }

    // ---------- Command ----------

    public function test_command_applies_and_respects_user_option(): void
    {
        $a = $this->learner(20);
        $this->history($a, 30, 30, 5);
        $b = $this->learner(20);
        $this->history($b, 30, 30, 5);

        $this->artisan('pace:weekly', ['--user' => $a->id])->assertSuccessful();

        $this->assertSame(25, (int) $a->fresh()->daily_new);
        $this->assertSame(20, (int) $b->fresh()->daily_new);
    }

    public function test_dry_run_writes_nothing(): void
    {
        $user = $this->learner(20);
        $this->history($user, 30, 30, 5);
        $before = DB::table('pace_changes')->count();

        $this->artisan('pace:weekly', ['--dry' => true])->expectsOutputToContain('20 → 25')->assertSuccessful();

        $this->assertSame(20, (int) $user->fresh()->daily_new);
        $this->assertSame($before, DB::table('pace_changes')->count());
    }

    public function test_modules_off_does_nothing(): void
    {
        $user = $this->learner(20);
        $this->history($user, 30, 30, 5);
        config(['modules.mode' => 'off']);

        $this->artisan('pace:weekly')->assertSuccessful();
        $this->assertSame(20, (int) $user->fresh()->daily_new);
    }

    public function test_testers_mode_only_changes_testers(): void
    {
        $tester = $this->learner(20);
        $this->history($tester, 30, 30, 5);
        $other = $this->learner(20);
        $this->history($other, 30, 30, 5);
        config(['modules.mode' => 'testers', 'modules.testers' => [$tester->id]]);

        $this->artisan('pace:weekly')->assertSuccessful();
        $this->assertSame(25, (int) $tester->fresh()->daily_new);
        $this->assertSame(20, (int) $other->fresh()->daily_new);
    }

    public function test_the_command_is_scheduled_weekly(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($e) => str_contains((string) $e->command, 'pace:weekly'));
        $this->assertCount(1, $events);
        $this->assertSame('0 5 * * 1', $events->first()->expression);
    }

    // ---------- API ----------

    public function test_get_pace_shows_value_auto_and_last_change(): void
    {
        $user = $this->learner(20);
        $this->history($user, 30, 30, 5);
        $this->weekly($user);
        Sanctum::actingAs($user->fresh());

        $this->getJson('/api/pace')->assertOk()
            ->assertJsonPath('daily_new', 25)
            ->assertJsonPath('auto', true)
            ->assertJsonPath('min', 5)
            ->assertJsonPath('max', 40)
            ->assertJsonPath('last_change.from', 20)
            ->assertJsonPath('last_change.to', 25)
            ->assertJsonPath('last_change.reason', 'weekly_up');
    }

    public function test_get_pace_is_404_when_modules_are_off_for_the_learner(): void
    {
        config(['modules.mode' => 'off']);
        Sanctum::actingAs($this->learner());
        $this->getJson('/api/pace')->assertNotFound();

        $other = $this->learner();
        config(['modules.mode' => 'testers', 'modules.testers' => [$other->id + 1]]);
        Sanctum::actingAs($other);
        $this->getJson('/api/pace')->assertNotFound();
    }

    public function test_get_pace_needs_login(): void
    {
        $this->getJson('/api/pace')->assertUnauthorized();
    }

    public function test_settings_manual_number_turns_auto_off_and_logs_it(): void
    {
        $user = $this->learner(20);
        Sanctum::actingAs($user);

        $this->putJson('/api/settings', ['daily_new' => 30])->assertOk()->assertJsonPath('daily_new', 30);

        $fresh = $user->fresh();
        $this->assertSame([30, false], [(int) $fresh->daily_new, (bool) $fresh->daily_new_auto]);
        $row = DB::table('pace_changes')->where('reason', 'user')->sole();
        $this->assertSame([20, 30, 0], [(int) $row->from_daily, (int) $row->to_daily, (int) $row->auto]);
    }

    public function test_settings_number_with_auto_keeps_auto_on_and_auto_alone_can_be_toggled(): void
    {
        $user = $this->learner(20);
        Sanctum::actingAs($user);

        $this->putJson('/api/settings', ['daily_new' => 15, 'daily_new_auto' => true])->assertOk();
        $this->assertSame([15, true], [(int) $user->fresh()->daily_new, (bool) $user->fresh()->daily_new_auto]);

        $this->putJson('/api/settings', ['daily_new_auto' => false])->assertOk();
        $this->assertSame([15, false], [(int) $user->fresh()->daily_new, (bool) $user->fresh()->daily_new_auto]);
        $this->assertSame(2, DB::table('pace_changes')->where('reason', 'user')->count());
    }

    public function test_settings_validation_with_modules_on(): void
    {
        $user = $this->learner(20);
        Sanctum::actingAs($user);

        $this->putJson('/api/settings', ['daily_new' => 4])->assertUnprocessable()->assertJsonValidationErrors('daily_new');
        $this->putJson('/api/settings', ['daily_new' => 41])->assertUnprocessable()->assertJsonValidationErrors('daily_new');
        $this->putJson('/api/settings', ['daily_new' => 'ten'])->assertUnprocessable()->assertJsonValidationErrors('daily_new');
        $this->putJson('/api/settings', ['daily_new_auto' => 'maybe'])->assertUnprocessable()->assertJsonValidationErrors('daily_new_auto');
        $this->assertSame(20, (int) $user->fresh()->daily_new);
        $this->assertSame(0, DB::table('pace_changes')->where('reason', 'user')->count());
    }

    public function test_settings_before_opening_modules_is_not_overwritten_by_the_carry_over(): void
    {
        $user = User::factory()->create(['daily_new' => 10]);
        Sanctum::actingAs($user);

        $this->putJson('/api/settings', ['daily_new' => 10])->assertOk();
        $this->getJson('/api/modules')->assertOk();

        $this->assertSame([10, false], [(int) $user->fresh()->daily_new, (bool) $user->fresh()->daily_new_auto]);
    }

    public function test_settings_with_modules_off_work_as_before(): void
    {
        config(['modules.mode' => 'off']);
        $user = User::factory()->create(['daily_new' => 10]);
        Sanctum::actingAs($user);

        $this->putJson('/api/settings', ['daily_new' => 50, 'daily_new_auto' => false])->assertOk()->assertJsonPath('daily_new', 50);
        $this->putJson('/api/settings', ['daily_new' => 51])->assertUnprocessable();

        $this->assertSame([50, true], [(int) $user->fresh()->daily_new, (bool) $user->fresh()->daily_new_auto]);
        $this->assertSame(0, DB::table('pace_changes')->count());
        $this->assertSame(0, DB::table('module_progress')->count());
    }
}
