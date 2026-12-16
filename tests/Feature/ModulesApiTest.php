<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** plan-modulos F1: GET /api/modules behind the W2W_MODULES switch (off | testers | on). */
class ModulesApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $now = now();
        $rows = [];
        for ($rank = 1; $rank <= 250; $rank++) {
            $rows[] = ['course_id' => 1, 'word' => "w{$rank}", 'rank' => $rank, 'source' => 'ngsl', 'translation' => 't',
                'example' => 'an *x*', 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('words')->insert(array_slice($rows, 0, 125));
        DB::table('words')->insert(array_slice($rows, 125));
    }

    public function test_off_by_default_answers_404_and_writes_nothing(): void
    {
        $this->assertSame('off', config('modules.mode'));
        $user = User::factory()->create(['daily_new' => 10]);
        Sanctum::actingAs($user);

        $this->getJson('/api/modules')->assertNotFound();
        $this->assertSame(0, DB::table('module_progress')->count());
        $this->assertSame(10, (int) $user->fresh()->daily_new);
    }

    public function test_testers_mode_only_for_the_listed_accounts(): void
    {
        $tester = User::factory()->create();
        $other = User::factory()->create();
        config(['modules.mode' => 'testers', 'modules.testers' => [$tester->id]]);

        Sanctum::actingAs($other);
        $this->getJson('/api/modules')->assertNotFound();

        Sanctum::actingAs($tester);
        $this->getJson('/api/modules')->assertOk()->assertJsonPath('current.number', 1);
    }

    public function test_on_shows_current_progress_locked_next_and_archive(): void
    {
        config(['modules.mode' => 'on']);
        $user = User::factory()->create(['cefr_level' => null]);
        $ids = DB::table('words')->orderBy('rank')->limit(100)->pluck('id');
        DB::table('user_words')->insert($ids->map(fn ($id) => ['user_id' => $user->id, 'word_id' => $id, 'level' => 5,
            'introduced_at' => '2026-12-01', 'next_review' => '2026-12-20', 'created_at' => now(), 'updated_at' => now()])->all());
        $extra = DB::table('words')->where('rank', 101)->value('id');
        DB::table('user_words')->insert(['user_id' => $user->id, 'word_id' => $extra, 'level' => 1,
            'introduced_at' => '2026-12-01', 'next_review' => '2026-12-20', 'created_at' => now(), 'updated_at' => now()]);
        Sanctum::actingAs($user);

        $this->getJson('/api/modules')->assertOk()
            ->assertJsonPath('total_modules', 3)
            ->assertJsonPath('current.number', 2)
            ->assertJsonPath('current.level', 'A1')
            ->assertJsonPath('current.total', 100)
            ->assertJsonPath('current.introduced', 1)
            ->assertJsonPath('current.percent', 1)
            ->assertJsonPath('current.test_ready', false)
            ->assertJsonPath('next.number', 3)
            ->assertJsonPath('next.locked', true)
            ->assertJsonPath('archive.0.number', 1)
            ->assertJsonPath('archive.0.status', 'passed')
            ->assertJsonPath('archive.0.via', 'legacy')
            ->assertJsonPath('archive.0.mastered', 100);
    }

    public function test_needs_login(): void
    {
        config(['modules.mode' => 'on']);
        $this->getJson('/api/modules')->assertUnauthorized();
    }
}
