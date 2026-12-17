<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\LookWords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** plan-modulos F3: GET /api/modules/{n}/pack, the module the phone keeps to study without internet. */
class ModulePackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $now = now();
        $rows = [];
        for ($rank = 1; $rank <= 250; $rank++) {
            $rows[] = ['course_id' => 1, 'word' => "w{$rank}", 'rank' => $rank, 'source' => 'ngsl', 'translation' => "t{$rank}",
                'example' => "an *w{$rank}*", 'example_es' => "un t{$rank}", 'definition_easy' => "easy {$rank}",
                'created_at' => $now, 'updated_at' => $now];
        }
        $rows[49]['example'] = null;   // rank 50: not ready, never in a pack
        shuffle($rows);                // the pack must sort by rank, not by insert order
        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('words')->insert($chunk);
        }

        // Words that must never appear: freelance (never gets a module) and another course's module 1.
        DB::table('words')->insert([
            ['course_id' => 1, 'word' => 'invoice', 'rank' => 2, 'source' => 'freelance', 'translation' => 'factura',
                'example' => 'an *invoice*', 'module' => null, 'created_at' => $now, 'updated_at' => $now],
            ['course_id' => 2, 'word' => 'other', 'rank' => 1, 'source' => 'ngsl', 'translation' => 'otro',
                'example' => 'the *other*', 'module' => 1, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    private function learner(): User
    {
        config(['modules.mode' => 'on']);
        $user = User::factory()->create(['cefr_level' => null]);
        Sanctum::actingAs($user);

        return $user;
    }

    private function introduce(User $user, int $howMany, int $level = 1): void
    {
        $ids = DB::table('words')->where('course_id', 1)->where('source', 'ngsl')->whereNotNull('example')
            ->orderBy('rank')->limit($howMany)->pluck('id');
        DB::table('user_words')->insert($ids->map(fn ($id) => ['user_id' => $user->id, 'word_id' => $id, 'level' => $level,
            'introduced_at' => '2026-12-01', 'next_review' => '2026-12-20', 'created_at' => now(), 'updated_at' => now()])->all());
    }

    public function test_off_answers_404_and_writes_nothing(): void
    {
        $this->assertSame('off', config('modules.mode'));
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/modules/1/pack')->assertNotFound();
        $this->assertSame(0, DB::table('module_progress')->count());
    }

    public function test_needs_login(): void
    {
        config(['modules.mode' => 'on']);
        $this->getJson('/api/modules/1/pack')->assertUnauthorized();
    }

    public function test_current_module_has_its_words_in_rank_order_with_progress(): void
    {
        $user = $this->learner();
        $this->getJson('/api/modules')->assertOk()->assertJsonPath('current.number', 1);
        $this->introduce($user, 3, level: 4);
        DB::table('words')->where('word', 'invoice')->update(['module' => 1]);   // even with a module by mistake

        $res = $this->getJson('/api/modules/1/pack')->assertOk()
            ->assertJsonPath('number', 1)
            ->assertJsonPath('level', 'A1')
            ->assertJsonPath('total', 99)
            ->assertJsonCount(99, 'words')
            ->assertJsonPath('words.0.word', 'w1')
            ->assertJsonPath('words.0.translation', 't1')
            ->assertJsonPath('words.0.definition_easy', 'easy 1')
            ->assertJsonPath('words.0.example', 'an *w1*')
            ->assertJsonPath('words.0.example_es', 'un t1')
            ->assertJsonPath('words.0.introduced', true)
            ->assertJsonPath('words.0.level', 4)
            ->assertJsonPath('words.3.introduced', false)
            ->assertJsonPath('words.3.level', 0);

        $words = collect($res->json('words'));
        $this->assertSame($words->pluck('rank')->sort()->values()->all(), $words->pluck('rank')->all());
        $this->assertNotContains(50, $words->pluck('rank')->all());          // no example → not ready
        $this->assertNotContains('invoice', $words->pluck('word')->all());   // freelance never in a module
        $this->assertNotContains('other', $words->pluck('word')->all());     // another course
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $res->json('version'));
    }

    public function test_locked_modules_and_bad_numbers_answer_404(): void
    {
        $this->learner();

        $this->getJson('/api/modules/2/pack')->assertNotFound();   // next, but current is at 0 %
        $this->getJson('/api/modules/3/pack')->assertNotFound();
        $this->getJson('/api/modules/9/pack')->assertNotFound();   // does not exist
        $this->getJson('/api/modules/0/pack')->assertNotFound();
        $this->getJson('/api/modules/abc/pack')->assertNotFound();
        $this->getJson('/api/modules/-1/pack')->assertNotFound();
        $this->getJson('/api/modules/99999999999999999999/pack')->assertNotFound();
    }

    public function test_next_module_opens_at_the_pass_percent(): void
    {
        $user = $this->learner();
        $this->getJson('/api/modules')->assertOk()->assertJsonPath('current.number', 1);   // started at 0 %

        $this->introduce($user, 79);   // 79 of 99 = 79 %
        $this->getJson('/api/modules/2/pack')->assertNotFound();

        $extra = DB::table('words')->where('course_id', 1)->where('source', 'ngsl')->whereNotNull('example')
            ->orderBy('rank')->skip(79)->value('id');
        DB::table('user_words')->insert(['user_id' => $user->id, 'word_id' => $extra, 'level' => 1,
            'introduced_at' => '2026-12-01', 'next_review' => '2026-12-20', 'created_at' => now(), 'updated_at' => now()]);   // 80 %

        $this->getJson('/api/modules/2/pack')->assertOk()->assertJsonPath('number', 2)->assertJsonPath('total', 100)
            ->assertJsonPath('words.0.rank', 101);
        $this->getJson('/api/modules/3/pack')->assertNotFound();   // only one module ahead
    }

    public function test_passed_module_can_be_downloaded_for_review(): void
    {
        $user = $this->learner();
        $this->introduce($user, 99);   // carry-over: module 1 passed via legacy, current = 2

        $this->getJson('/api/modules')->assertOk()->assertJsonPath('current.number', 2)->assertJsonPath('archive.0.status', 'passed');
        $this->getJson('/api/modules/1/pack')->assertOk()->assertJsonPath('total', 99);
        $this->getJson('/api/modules/2/pack')->assertOk();
    }

    public function test_only_the_learners_own_course(): void
    {
        $user = $this->learner();
        $user->forceFill(['course_id' => 2])->save();

        $res = $this->getJson('/api/modules/1/pack')->assertOk()->assertJsonPath('total', 1);
        $this->assertSame(['other'], collect($res->json('words'))->pluck('word')->all());
    }

    public function test_picture_only_for_curated_words_with_an_emoji(): void
    {
        $this->app->instance(LookWords::class, new LookWords(['w1' => ['accept' => ['w1']], 'w3' => ['accept' => ['w3']]]));
        DB::table('words')->where('word', 'w1')->update(['emoji' => '🐕']);
        DB::table('words')->where('word', 'w2')->update(['emoji' => '✋']);   // has an emoji but is not curated
        $this->learner();

        $this->getJson('/api/modules/1/pack')->assertOk()
            ->assertJsonPath('words.0.picture', '🐕')
            ->assertJsonPath('words.1.picture', null)
            ->assertJsonPath('words.2.picture', null);   // curated, but no emoji
    }

    public function test_version_changes_when_the_look_list_changes(): void
    {
        $this->learner();
        $this->app->instance(LookWords::class, new LookWords(['w1' => ['accept' => ['w1']]]));
        $before = $this->getJson('/api/modules/1/pack')->assertOk()->json('version');

        $this->app->instance(LookWords::class, new LookWords(['w1' => ['accept' => ['w1', 'one']]]));
        $this->assertNotSame($before, $this->getJson('/api/modules/1/pack')->json('version'));
    }

    public function test_version_changes_when_a_word_changes(): void
    {
        $this->learner();
        $before = $this->getJson('/api/modules/1/pack')->assertOk()->json('version');
        $this->assertSame($before, $this->getJson('/api/modules/1/pack')->json('version'));

        DB::table('words')->where('word', 'w7')->update(['example' => 'a new *w7*', 'updated_at' => now()->addMinute()]);
        $this->assertNotSame($before, $this->getJson('/api/modules/1/pack')->json('version'));
    }
}
