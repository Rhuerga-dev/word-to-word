<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** plan-modulos F5: POST /api/modules/{n}/test and /test/answer, the spoken module test that unlocks the next one. */
class ModuleTestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $now = now();
        $rows = [];
        for ($rank = 1; $rank <= 250; $rank++) {
            // Letters only: the grader ignores digits («w1» would read as «w»). rank 12 → «zzbc» / «trbc».
            $tag = strtr((string) $rank, '0123456789', 'abcdefghij');
            $rows[] = ['course_id' => 1, 'word' => "zz{$tag}", 'rank' => $rank, 'source' => 'ngsl', 'translation' => "tr{$tag}",
                'example' => "an *zz{$tag}*", 'created_at' => $now, 'updated_at' => $now];
        }
        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('words')->insert($chunk);
        }
    }

    private function learner(?string $cefr = null): User
    {
        config(['modules.mode' => 'on']);
        $user = User::factory()->create(['cefr_level' => $cefr]);
        Sanctum::actingAs($user);

        return $user;
    }

    /** Starts modules at 0 % (module 1 current) and then introduces the first $howMany words of module 1. */
    private function readyForTest(User $user, int $howMany = 80): void
    {
        $this->getJson('/api/modules')->assertOk()->assertJsonPath('current.number', 1);
        $ids = DB::table('words')->orderBy('rank')->limit($howMany)->pluck('id');
        DB::table('user_words')->insert($ids->map(fn ($id) => ['user_id' => $user->id, 'word_id' => $id, 'level' => 2,
            'stability' => 5.0, 'difficulty' => 5.0, 'introduced_at' => '2026-12-01', 'next_review' => '2026-12-20',
            'created_at' => now(), 'updated_at' => now()])->all());
    }

    private function english(int $wordId): string
    {
        return (string) DB::table('words')->where('id', $wordId)->value('word');
    }

    private function answer(string $token, int $wordId, string $heard, int $module = 1): TestResponse
    {
        return $this->postJson("/api/modules/{$module}/test/answer", ['token' => $token, 'word_id' => $wordId, 'heard' => $heard]);
    }

    /** Answers every word of a started test: the first $right ones right, the rest wrong. Returns the last response. */
    private function answerAll(array $test, int $right): TestResponse
    {
        $last = null;
        foreach ($test['words'] as $i => $w) {
            $heard = $i < $right ? 'I think it is '.$this->english($w['id']) : 'no idea';
            $last = $this->answer($test['token'], $w['id'], $heard, $test['number'])->assertOk();
        }

        return $last;
    }

    private function progress(User $user, int $module): ?object
    {
        return DB::table('module_progress')->where('user_id', $user->id)->where('module', $module)->first();
    }

    public function test_off_answers_404_and_writes_nothing(): void
    {
        $this->assertSame('off', config('modules.mode'));
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/modules/1/test')->assertNotFound();
        $this->answer((string) Str::uuid(), 1, 'w1')->assertNotFound();
        $this->assertSame(0, DB::table('module_progress')->count());
    }

    public function test_locked_modules_cannot_start_a_test(): void
    {
        $user = $this->learner();
        $this->readyForTest($user, 79);   // current at 79 %: not yet

        $this->postJson('/api/modules/1/test')->assertNotFound();
        $this->postJson('/api/modules/2/test')->assertNotFound();
        $this->postJson('/api/modules/0/test')->assertNotFound();
        $this->postJson('/api/modules/9/test')->assertNotFound();

        DB::table('user_words')->insert(['user_id' => $user->id, 'word_id' => DB::table('words')->where('rank', 80)->value('id'),
            'level' => 1, 'introduced_at' => '2026-12-01', 'created_at' => now(), 'updated_at' => now()]);
        $this->postJson('/api/modules/1/test')->assertOk();
        $this->postJson('/api/modules/2/test')->assertNotFound();   // the next one opens only through the test
    }

    public function test_thirty_words_with_the_failed_ones_first(): void
    {
        $user = $this->learner();
        $this->readyForTest($user);
        $id = fn (int $rank) => (int) DB::table('words')->where('rank', $rank)->value('id');
        $log = fn (int $rank, string $grade) => DB::table('review_logs')->insert(['user_id' => $user->id, 'word_id' => $id($rank),
            'grade' => $grade, 'method' => 'tap', 'reviewed_on' => '2026-12-10', 'created_at' => now()]);
        $log(99, 'again');
        $log(99, 'again');
        $log(90, 'again');
        $log(95, 'again');
        $log(60, 'good');   // a good review is not a failure
        $log(150, 'again'); // another module: never in this test

        $res = $this->postJson('/api/modules/1/test')->assertOk()
            ->assertJsonPath('number', 1)->assertJsonPath('mode', 'say')
            ->assertJsonPath('total', 30)->assertJsonCount(30, 'words')->assertJsonPath('pass', 80);
        $this->assertTrue(Str::isUuid($res->json('token')));

        $ids = collect($res->json('words'))->pluck('id');
        $this->assertSame($id(99), $ids[0]);
        $this->assertEqualsCanonicalizing([$id(90), $id(95)], [$ids[1], $ids[2]]);
        $this->assertSame(30, $ids->unique()->count());
        $this->assertSame(30, DB::table('words')->whereIn('id', $ids)->where('module', 1)->count());
        $this->assertSame(['id', 'translation'], array_keys($res->json('words.0')));   // the English word is not given away
        $this->assertSame('trjj', $res->json('words.0.translation'));
    }

    public function test_right_and_wrong_answers_change_no_fsrs_state_and_log_no_review(): void
    {
        $user = $this->learner();
        $this->readyForTest($user);
        $test = $this->postJson('/api/modules/1/test')->assertOk()->json();
        $before = DB::table('user_words')->where('user_id', $user->id)->orderBy('id')->get()->toArray();
        $xp = $user->fresh()->xp;

        [$a, $b, $c] = array_slice($test['words'], 0, 3);
        $this->answer($test['token'], $a['id'], 'it is '.$this->english($a['id']).'s')->assertOk()
            ->assertJsonPath('result', 'right')->assertJsonPath('correct', true)
            ->assertJsonPath('feedback', '¡Bien! Dijiste «'.$this->english($a['id']).'».')
            ->assertJsonPath('answered', 1)->assertJsonPath('total', 30)->assertJsonPath('finished', false)
            ->assertJsonMissingPath('score');
        $this->answer($test['token'], $b['id'], 'something else')->assertOk()
            ->assertJsonPath('result', 'wrong')->assertJsonPath('correct', false)
            ->assertJsonPath('word.word', $this->english($b['id']))
            ->assertJsonPath('feedback', 'No era esa. La palabra es «'.$this->english($b['id']).'» ('.$b['translation'].').');
        // Saying the Spanish back (they already see it) is wrong, with a tip.
        $this->answer($test['token'], $c['id'], $c['translation'])->assertOk()
            ->assertJsonPath('result', 'wrong')->assertJsonPath('method', 'translation')
            ->assertJsonPath('tip', 'La próxima vez intenta decirla en inglés: «'.$this->english($c['id']).'».');

        $this->assertEquals($before, DB::table('user_words')->where('user_id', $user->id)->orderBy('id')->get()->toArray());
        $this->assertSame(0, DB::table('review_logs')->count());
        $this->assertSame($xp, $user->fresh()->xp);
    }

    public function test_a_word_can_be_answered_only_once_and_must_be_in_the_test(): void
    {
        $user = $this->learner();
        $this->readyForTest($user);
        $test = $this->postJson('/api/modules/1/test')->assertOk()->json();
        $w = $test['words'][0];

        $this->answer($test['token'], $w['id'], 'nope')->assertOk();
        $this->answer($test['token'], $w['id'], $this->english($w['id']))->assertUnprocessable();

        $outside = (int) DB::table('words')->where('module', 1)->whereNotIn('id', collect($test['words'])->pluck('id'))->value('id');
        $this->answer($test['token'], $outside, 'whatever')->assertUnprocessable();

        // Silence is not an answer: the word can still be answered.
        $next = $test['words'][1];
        $this->answer($test['token'], $next['id'], '  ')->assertOk()->assertJsonPath('silent', true);
        $this->answer($test['token'], $next['id'], $this->english($next['id']))->assertOk()->assertJsonPath('answered', 2);
    }

    public function test_passing_at_80_percent_unlocks_the_next_module(): void
    {
        $user = $this->learner();
        $this->readyForTest($user);
        $this->getJson('/api/modules/2/pack')->assertOk();   // at 80 % the next one can be downloaded already…
        $this->postJson('/api/modules/2/test')->assertNotFound();   // …but not tested
        $test = $this->postJson('/api/modules/1/test')->assertOk()->json();

        $last = $this->answerAll($test, 24)   // 24 / 30 = 80 %
            ->assertJsonPath('finished', true)->assertJsonPath('score', 80)->assertJsonPath('right', 24)
            ->assertJsonPath('passed', true)->assertJsonPath('next_module', 2)->assertJsonCount(6, 'missed');

        $row = $this->progress($user, 1);
        $this->assertSame('passed', $row->status);
        $this->assertSame('test', $row->via);
        $this->assertNotNull($row->passed_at);
        $this->assertSame(80, (int) $row->best_score);
        $this->assertSame(1, (int) $row->attempts);
        $this->assertEqualsCanonicalizing(collect($last->json('missed'))->pluck('id')->all(), json_decode($row->missed, true));
        $this->assertSame('current', $this->progress($user, 2)->status);

        $this->getJson('/api/modules')->assertOk()->assertJsonPath('current.number', 2)->assertJsonPath('next.number', 3)
            ->assertJsonPath('archive.0.number', 1)->assertJsonPath('archive.0.best_score', 80);
        $this->getJson('/api/modules/2/pack')->assertOk();
        $this->getJson('/api/modules/1/pack')->assertOk();    // passed: still there to review
        $this->getJson('/api/modules/3/pack')->assertNotFound();

        // A finished test takes no more answers, and a passed module has no new test.
        $this->answer($test['token'], $test['words'][0]['id'], 'again')->assertUnprocessable();
        $this->postJson('/api/modules/1/test')->assertNotFound();
    }

    public function test_failing_keeps_the_module_current_and_lists_the_missed_words(): void
    {
        $user = $this->learner();
        $this->readyForTest($user);
        $test = $this->postJson('/api/modules/1/test')->assertOk()->json();

        $last = $this->answerAll($test, 23)   // 23 / 30 = 76 %
            ->assertJsonPath('finished', true)->assertJsonPath('score', 76)->assertJsonPath('passed', false)
            ->assertJsonPath('next_module', null)->assertJsonCount(7, 'missed');
        $missedIds = collect($test['words'])->slice(23)->pluck('id')->all();
        $this->assertEqualsCanonicalizing($missedIds, collect($last->json('missed'))->pluck('id')->all());
        $this->assertArrayHasKey('word', $last->json('missed.0'));
        $this->assertArrayHasKey('translation', $last->json('missed.0'));

        $row = $this->progress($user, 1);
        $this->assertSame('current', $row->status);
        $this->assertNull($row->passed_at);
        $this->assertSame(76, (int) $row->best_score);
        $this->assertSame(1, (int) $row->attempts);
        $this->assertNull($this->progress($user, 2));
        $this->getJson('/api/modules')->assertOk()->assertJsonPath('current.number', 1);

        // No cooldown: a new test starts at once, with last time's missed words first.
        $again = $this->postJson('/api/modules/1/test')->assertOk()->json();
        $this->assertEqualsCanonicalizing($missedIds, collect($again['words'])->take(7)->pluck('id')->all());
    }

    public function test_expired_unknown_or_other_learners_tokens_answer_404(): void
    {
        $user = $this->learner();
        $this->readyForTest($user);
        $test = $this->postJson('/api/modules/1/test')->assertOk()->json();
        $w = $test['words'][0]['id'];

        $this->answer((string) Str::uuid(), $w, 'x')->assertNotFound();
        $this->answer($test['token'], $w, 'x', module: 2)->assertNotFound();   // token of another module
        $this->postJson('/api/modules/1/test/answer', ['token' => 'not-a-uuid', 'word_id' => $w, 'heard' => 'x'])->assertUnprocessable();

        $other = User::factory()->create();
        Sanctum::actingAs($other);
        $this->answer($test['token'], $w, $this->english($w))->assertNotFound();

        Sanctum::actingAs($user);
        $this->travel(25)->hours();
        $this->answer($test['token'], $w, $this->english($w))->assertNotFound();
        $this->assertSame(0, (int) $this->progress($user, 1)->attempts);
    }

    public function test_a_skipped_module_can_be_passed_through_the_test(): void
    {
        $user = $this->learner('A2');   // modules 1-3 are below A2 → skipped
        $this->getJson('/api/modules')->assertOk();
        $this->assertSame('skipped', $this->progress($user, 1)->status);

        $test = $this->postJson('/api/modules/1/test')->assertOk()->assertJsonPath('total', 30)->json();
        $this->answerAll($test, 30)->assertJsonPath('score', 100)->assertJsonPath('passed', true)
            ->assertJsonPath('next_module', null)->assertJsonCount(0, 'missed');

        $row = $this->progress($user, 1);
        $this->assertSame('passed', $row->status);
        $this->assertSame('test', $row->via);
        $this->assertSame(100, (int) $row->best_score);
        $this->assertSame('skipped', $this->progress($user, 2)->status);   // the others stay as they were
        $this->assertSame(3, DB::table('module_progress')->where('user_id', $user->id)->count());
    }

    public function test_failing_a_skipped_module_keeps_it_skipped(): void
    {
        $user = $this->learner('A2');
        $this->getJson('/api/modules')->assertOk();
        $test = $this->postJson('/api/modules/2/test')->assertOk()->json();

        $this->answerAll($test, 0)->assertJsonPath('score', 0)->assertJsonPath('passed', false);
        $row = $this->progress($user, 2);
        $this->assertSame('skipped', $row->status);
        $this->assertSame(1, (int) $row->attempts);
    }
}
