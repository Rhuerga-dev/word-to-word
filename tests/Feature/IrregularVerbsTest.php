<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserWord;
use App\Models\Word;
use App\Services\AzureSpeechUnavailable;
use App\Services\PronunciationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** «Verbos irregulares por familias»: the content is complete and the game gives XP or adds a review. */
class IrregularVerbsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    // ---------- content ----------

    public function test_eight_families_each_with_name_pattern_trick_and_dialogue(): void
    {
        $families = config('verbs.families');
        $this->assertSame(range(1, 8), array_column($families, 'id'));
        foreach ($families as $f) {
            foreach (['name', 'pattern', 'trick'] as $key) {
                $this->assertNotSame('', trim($f[$key] ?? ''), "family {$f['id']}: {$key}");
            }
            $this->assertNotSame('', trim($f['dialogue']['en'] ?? ''));
            $this->assertNotSame('', trim($f['dialogue']['es'] ?? ''));
            $this->assertStringContainsString('*', $f['dialogue']['en'], "family {$f['id']}: mark the verb in the dialogue");
        }
    }

    public function test_every_verb_has_all_its_forms_and_no_duplicates(): void
    {
        $verbs = config('verbs.verbs');
        $this->assertGreaterThanOrEqual(45, count($verbs));
        $bases = array_column($verbs, 'base');
        $this->assertSame(count($bases), count(array_unique($bases)), 'duplicated verb');
        foreach ($verbs as $v) {
            foreach (['base', 'past', 'participle', 'es', 'example', 'example_es'] as $key) {
                $this->assertMatchesRegularExpression('/\S/', (string) ($v[$key] ?? ''), "{$v['base']}: {$key}");
            }
            foreach (['base', 'past', 'participle'] as $form) {
                $this->assertMatchesRegularExpression('/^[a-z]+$/', $v[$form], "{$v['base']}: {$form}");
            }
            $this->assertContains($v['family'], range(1, 8), "{$v['base']}: family");
            // The example shows the past or the participle between *asterisks*.
            preg_match('/\*([^*]+)\*/', $v['example'], $m);
            $forms = array_merge([$v['past'], $v['participle']], $v['past_alt'] ?? [], $v['participle_alt'] ?? []);
            $this->assertContains(strtolower($m[1] ?? ''), $forms, "{$v['base']}: example");
        }
        // Every family has at least 4 verbs to learn.
        foreach (range(1, 8) as $id) {
            $learn = array_filter($verbs, fn ($v) => $v['family'] === $id && ($v['learn'] ?? true));
            $this->assertGreaterThanOrEqual(4, count($learn), "family {$id}");
        }
    }

    public function test_forms_and_traps_are_right(): void
    {
        $v = collect(config('verbs.verbs'))->keyBy('base');
        $this->assertSame(['brought', 'brought', 5], [$v['bring']['past'], $v['bring']['participle'], $v['bring']['family']]);
        $this->assertSame(['drank', 'drunk', 2], [$v['drink']['past'], $v['drink']['participle'], $v['drink']['family']]);
        $this->assertStringContainsString('brang', $v['bring']['trap']);
        $this->assertStringContainsString('drought', $v['drink']['trap']);
        $this->assertSame(['met', 'met'], [$v['meet']['past'], $v['meet']['participle']]);
        $this->assertSame(['flew', 'flown', 6], [$v['fly']['past'], $v['fly']['participle'], $v['fly']['family']]);
        $this->assertSame(['bore', 'borne'], [$v['bear']['past'], $v['bear']['participle']]);
        $this->assertContains('born', $v['bear']['participle_alt']);
        $this->assertStringContainsString('born', collect(config('verbs.families'))->firstWhere('id', 8)['trick']);
        // Every family follows its pattern (spot check of each one).
        $this->assertSame('cost', $v['cost']['past']);
        $this->assertSame('sung', $v['sing']['participle']);
        $this->assertSame('built', $v['build']['past']);
        $this->assertSame('slept', $v['sleep']['past']);
        $this->assertSame('taught', $v['teach']['past']);
        $this->assertSame('thrown', $v['throw']['participle']);
        $this->assertSame('chosen', $v['choose']['participle']);
        $this->assertSame('torn', $v['tear']['participle']);
    }

    // ---------- API ----------

    public function test_index_gives_the_families_and_the_practice_list(): void
    {
        $r = $this->getJson('/api/verbs')->assertOk();
        $this->assertCount(8, $r->json('families'));
        $first = $r->json('families.0');
        $this->assertSame(1, $first['id']);
        $this->assertContains('cut', array_column($first['verbs'], 'base'));
        $this->assertNotContains('quit', array_column($first['verbs'], 'base'), 'practice-only verbs are not in the table');
        $this->assertContains('quit', array_column($r->json('practice'), 'base'));
        $this->assertSame(count(config('verbs.verbs')), count($r->json('practice')));
    }

    public function test_index_needs_a_session(): void
    {
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', '')->getJson('/api/verbs')->assertUnauthorized();
    }

    public function test_spanish_course_has_no_verbs(): void
    {
        $this->assertSame([], config('courses.es-en.verbs.families'));
        $this->assertSame([], config('courses.es-en.verbs.verbs'));
    }

    public function test_a_right_typed_answer_gives_xp_and_no_review(): void
    {
        $r = $this->postJson('/api/verbs/answer', ['verb' => 'bring', 'family' => 5, 'past' => ' Brought '])->assertOk();
        $r->assertJsonPath('correct', true)->assertJsonPath('family_ok', true)->assertJsonPath('past_ok', true)
            ->assertJsonPath('review_added', false)->assertJsonPath('xp_gained', 3);
        $this->assertSame(3, (int) $this->user->fresh()->xp_total);
        $this->assertSame(0, Word::where('source', 'personal')->count());
    }

    public function test_a_wrong_past_adds_the_verb_to_the_reviews_once(): void
    {
        $r = $this->postJson('/api/verbs/answer', ['verb' => 'bring', 'family' => 5, 'past' => 'brang'])->assertOk();
        $r->assertJsonPath('correct', false)->assertJsonPath('family_ok', true)->assertJsonPath('past_ok', false)
            ->assertJsonPath('review_added', true)->assertJsonPath('xp_gained', 0)->assertJsonPath('verb.past', 'brought');

        $word = Word::where('word', 'bring - brought - brought')->firstOrFail();
        $this->assertSame('personal', $word->source);
        $this->assertSame('traer', $word->translation);
        $uw = UserWord::where('user_id', $this->user->id)->where('word_id', $word->id)->firstOrFail();
        $this->assertNotNull($uw->introduced_at);
        $this->assertSame($uw->introduced_at->addDay()->toDateString(), $uw->next_review->toDateString());

        // Failing again does not reset its review schedule.
        $this->postJson('/api/verbs/answer', ['verb' => 'bring', 'family' => 2, 'past' => 'brought'])
            ->assertJsonPath('family_ok', false)->assertJsonPath('review_added', false);
        $this->assertSame(1, UserWord::where('user_id', $this->user->id)->count());
    }

    public function test_a_wrong_family_is_also_a_miss(): void
    {
        $this->postJson('/api/verbs/answer', ['verb' => 'drink', 'family' => 5, 'past' => 'drank'])
            ->assertJsonPath('correct', false)->assertJsonPath('family_ok', false)->assertJsonPath('past_ok', true);
    }

    public function test_alternative_us_forms_are_accepted(): void
    {
        $this->postJson('/api/verbs/answer', ['verb' => 'shrink', 'family' => 2, 'past' => 'shrunk'])->assertJsonPath('correct', true);
    }

    public function test_heard_text_from_the_browser_is_checked_on_the_server(): void
    {
        $this->postJson('/api/verbs/answer', ['verb' => 'teach', 'family' => 5, 'heard' => 'I taught'])->assertJsonPath('past_ok', true);
        $this->postJson('/api/verbs/answer', ['verb' => 'teach', 'family' => 5, 'heard' => 'teached'])->assertJsonPath('past_ok', false);
    }

    public function test_spoken_answer_uses_the_pronunciation_score(): void
    {
        $this->mock(PronunciationService::class, function ($m) {
            $m->shouldReceive('enabled')->andReturn(true);
            $m->shouldReceive('assess')->once()->withArgs(fn ($wav, $ref) => $ref === 'caught')
                ->andReturn(['recognized' => '', 'scores' => ['pron' => 82], 'words' => [['word' => 'caught', 'accuracy' => 82, 'error' => 'None', 'phonemes' => []]]]);
        });
        $this->post('/api/verbs/answer', ['verb' => 'catch', 'family' => 5, 'audio' => UploadedFile::fake()->create('voz.wav', 10, 'audio/wav')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('correct', true)->assertJsonPath('score', 82);
    }

    public function test_spoken_answer_with_a_low_score_is_a_miss(): void
    {
        $this->mock(PronunciationService::class, function ($m) {
            $m->shouldReceive('enabled')->andReturn(true);
            $m->shouldReceive('assess')->andReturn(['recognized' => '', 'scores' => ['pron' => 35], 'words' => []]);
        });
        $this->post('/api/verbs/answer', ['verb' => 'catch', 'family' => 5, 'audio' => UploadedFile::fake()->create('voz.wav', 10, 'audio/wav')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('past_ok', false)->assertJsonPath('review_added', true);
    }

    public function test_spoken_answer_while_scoring_is_down_says_so_and_changes_nothing(): void
    {
        $this->mock(PronunciationService::class, function ($m) {
            $m->shouldReceive('enabled')->andReturn(true);
            $m->shouldReceive('assess')->andThrow(new AzureSpeechUnavailable('down'));
        });
        $this->post('/api/verbs/answer', ['verb' => 'catch', 'family' => 5, 'audio' => UploadedFile::fake()->create('voz.wav', 10, 'audio/wav')], ['Accept' => 'application/json'])
            ->assertStatus(503)->assertJsonPath('available', false);
        $this->assertSame(0, UserWord::count());
    }

    public function test_unknown_verbs_and_missing_answers_are_rejected(): void
    {
        $this->postJson('/api/verbs/answer', ['verb' => 'walk', 'family' => 1, 'past' => 'walked'])->assertUnprocessable();
        $this->postJson('/api/verbs/answer', ['verb' => 'cut', 'family' => 9, 'past' => 'cut'])->assertUnprocessable();
        $this->postJson('/api/verbs/answer', ['verb' => 'cut', 'family' => 1])->assertUnprocessable();
    }

    public function test_the_web_app_has_the_verbs_screen(): void
    {
        $this->assertStringContainsString('/app/verbs.js', file_get_contents(public_path('app/index.html')));
        $this->assertStringContainsString('vbOpen()', file_get_contents(public_path('app/today.js')));
        $js = file_get_contents(public_path('app/verbs.js'));
        foreach (['"/verbs"', '"/verbs/answer"', 'say(', 'recordWav(', 'browserListen('] as $needle) {
            $this->assertStringContainsString($needle, $js);
        }
        $this->assertStringNotContainsString('onclick=', $js);
    }

    public function test_verbs_xp_has_a_daily_cap_and_feeds_brainy(): void
    {
        foreach (range(1, 25) as $i) {
            $this->postJson('/api/verbs/answer', ['verb' => 'cut', 'family' => 1, 'past' => 'cut'])->assertOk();
        }
        $this->assertSame(60, (int) $this->user->fresh()->xp_total);
        $this->assertGreaterThan(0, (int) DB::table('pets')->where('user_id', $this->user->id)->value('vocab_points'));
    }
}
