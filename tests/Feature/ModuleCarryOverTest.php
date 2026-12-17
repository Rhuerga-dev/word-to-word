<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ModuleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** plan-modulos F1 «Cómo pasan los alumnos que ya hay»: legacy pass, placement skip, current module, daily_new. */
class ModuleCarryOverTest extends TestCase
{
    use RefreshDatabase;

    private ModuleService $modules;

    protected function setUp(): void
    {
        parent::setUp();
        $now = now();
        $rows = [];
        for ($rank = 1; $rank <= 800; $rank++) {   // 8 modules: A1 = 1-5, A2 = 6-8
            $rows[] = ['course_id' => 1, 'word' => "w{$rank}", 'rank' => $rank, 'source' => 'ngsl', 'translation' => 't',
                'example' => 'an *x*', 'module' => intdiv($rank - 1, 100) + 1, 'created_at' => $now, 'updated_at' => $now];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('words')->insert($chunk);
        }
        $this->modules = app(ModuleService::class);
    }

    /** The learner already introduced $count words of $module. */
    private function introduce(User $user, int $module, int $count): void
    {
        $ids = DB::table('words')->where('module', $module)->orderBy('rank')->limit($count)->pluck('id');
        DB::table('user_words')->insert($ids->map(fn ($id) => ['user_id' => $user->id, 'word_id' => $id, 'level' => 1,
            'introduced_at' => '2026-12-01', 'next_review' => '2026-12-20', 'created_at' => now(), 'updated_at' => now()])->all());
    }

    private function rows(User $user): array
    {
        return DB::table('module_progress')->where('user_id', $user->id)->orderBy('module')->get()
            ->mapWithKeys(fn ($r) => [$r->module => $r->status.($r->via ? ":{$r->via}" : '')])->all();
    }

    public function test_80_percent_or_more_is_passed_as_legacy_and_the_first_below_is_current(): void
    {
        $user = User::factory()->create(['cefr_level' => null]);
        $this->introduce($user, 1, 100);
        $this->introduce($user, 2, 80);
        $this->introduce($user, 3, 79);
        $this->introduce($user, 5, 90);   // studied out of order (e.g. a family): also passed

        $this->modules->ensureStarted($user);

        $this->assertSame([1 => 'passed:legacy', 2 => 'passed:legacy', 3 => 'current', 5 => 'passed:legacy'], $this->rows($user));
    }

    public function test_modules_below_the_placement_level_are_skipped_and_studied_ones_passed(): void
    {
        $user = User::factory()->create(['cefr_level' => 'A2']);   // A2 starts at word 501 = module 6
        $this->introduce($user, 1, 3);
        $this->introduce($user, 2, 85);
        $this->introduce($user, 6, 10);

        $this->modules->ensureStarted($user);

        $this->assertSame([1 => 'skipped:placement', 2 => 'passed:legacy', 3 => 'skipped:placement', 4 => 'skipped:placement',
            5 => 'skipped:placement', 6 => 'current'], $this->rows($user));
    }

    public function test_a_placement_above_every_module_makes_the_last_module_current(): void
    {
        $user = User::factory()->create(['cefr_level' => 'C1']);   // C1 starts far beyond module 8

        $plan = $this->modules->plan($user);
        $this->assertSame(8, $plan['current']);
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], $plan['skipped']);

        $this->modules->ensureStarted($user);

        $this->assertSame([1 => 'skipped:placement', 2 => 'skipped:placement', 3 => 'skipped:placement',
            4 => 'skipped:placement', 5 => 'skipped:placement', 6 => 'skipped:placement', 7 => 'skipped:placement',
            8 => 'current'], $this->rows($user));
        $summary = $this->modules->summary($user);
        $this->assertSame(8, $summary['current']['number']);
        $this->assertNull($summary['next']);
        $this->assertCount(7, $summary['archive']);
        $this->assertNotNull($this->modules->pack($user, 8));
        $this->assertNotNull($this->modules->pack($user, 1));
    }

    public function test_the_highest_module_not_passed_becomes_current_when_others_are_passed(): void
    {
        $user = User::factory()->create(['cefr_level' => 'C1']);
        $this->introduce($user, 8, 90);   // the last one is passed: module 7 is the highest not passed

        $this->modules->ensureStarted($user);

        $rows = $this->rows($user);
        $this->assertSame('current', $rows[7]);
        $this->assertSame('passed:legacy', $rows[8]);
        $this->assertSame('skipped:placement', $rows[6]);
    }

    public function test_all_modules_passed_leaves_no_current_module(): void
    {
        $user = User::factory()->create(['cefr_level' => 'C1']);
        for ($m = 1; $m <= 8; $m++) {
            $this->introduce($user, $m, 100);
        }

        $plan = $this->modules->ensureStarted($user);

        $this->assertNull($plan['current']);
        $this->assertSame([], $plan['skipped']);
        $this->assertSame(array_fill_keys(range(1, 8), 'passed:legacy'), $this->rows($user));
        $this->assertNull($this->modules->summary($user)['current']);
    }

    public function test_a_new_learner_starts_at_module_1(): void
    {
        $user = User::factory()->create(['cefr_level' => 'A1']);
        $this->modules->ensureStarted($user);
        $this->assertSame([1 => 'current'], $this->rows($user));
    }

    public function test_daily_new_10_becomes_20_with_automatic_pace(): void
    {
        $user = User::factory()->create(['daily_new' => 10]);
        $this->modules->ensureStarted($user);

        $user->refresh();
        $this->assertSame(20, (int) $user->daily_new);
        $this->assertTrue($user->daily_new_auto);
        $this->assertDatabaseHas('pace_changes', ['user_id' => $user->id, 'from_daily' => 10, 'to_daily' => 20, 'auto' => true, 'reason' => 'carry_over']);
    }

    public function test_a_daily_new_the_learner_chose_is_kept_without_automatic_pace(): void
    {
        $user = User::factory()->create(['daily_new' => 15]);
        $this->modules->ensureStarted($user);

        $user->refresh();
        $this->assertSame(15, (int) $user->daily_new);
        $this->assertFalse($user->daily_new_auto);
        $this->assertDatabaseHas('pace_changes', ['user_id' => $user->id, 'from_daily' => 15, 'to_daily' => 15, 'auto' => false]);
    }

    public function test_it_runs_only_once(): void
    {
        $user = User::factory()->create(['daily_new' => 10, 'cefr_level' => null]);
        $this->introduce($user, 1, 50);
        $this->modules->ensureStarted($user);
        $first = $this->rows($user);

        // Later: more words learned, and the learner sets 20 by hand. A second call must change nothing.
        $this->introduce($user, 2, 100);
        $user->refresh();
        $this->modules->ensureStarted($user);
        $this->modules->ensureStarted($user);

        $this->assertSame($first, $this->rows($user));
        $this->assertSame([1 => 'current'], $first);
        $this->assertSame(1, DB::table('pace_changes')->where('user_id', $user->id)->count());
        $user->refresh();
        $this->assertSame(20, (int) $user->daily_new);
        $this->assertTrue($user->daily_new_auto, 'the 20 it gave is not mistaken for a chosen value');
    }

    public function test_the_command_previews_by_default_and_writes_only_with_apply(): void
    {
        $user = User::factory()->create(['daily_new' => 10, 'cefr_level' => 'A2']);
        $this->introduce($user, 2, 90);

        $this->artisan('modules:carry-over')->expectsOutputToContain('no se guarda nada')->assertSuccessful();
        $this->artisan('modules:carry-over', ['--dry-run' => true])->assertSuccessful();
        $this->artisan('modules:carry-over', ['--dry-run' => true, '--apply' => true])->assertSuccessful();   // dry-run wins
        $this->assertSame(0, DB::table('module_progress')->count());
        $this->assertSame(0, DB::table('pace_changes')->count());
        $this->assertSame(10, (int) $user->fresh()->daily_new);

        $this->artisan('modules:carry-over', ['--apply' => true])->assertSuccessful();
        $this->assertSame('passed:legacy', $this->rows($user)[2]);
        $this->assertSame('current', $this->rows($user)[6]);
        $this->assertSame(20, (int) $user->fresh()->daily_new);
    }
}
