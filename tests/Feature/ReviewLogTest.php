<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserWord;
use App\Models\Word;
use App\Services\SrsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** plan-modulos F1: every FSRS review leaves a row in review_logs, with how it was graded. Grading does not change. */
class ReviewLogTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00', config('vocab.timezone')));
        config(['vocab.srs' => 'fsrs']);
        $this->user = User::factory()->create(['cefr_level' => 'A2']);
        Sanctum::actingAs($this->user);
    }

    private function due(string $word = 'borrow'): UserWord
    {
        $w = Word::create(['word' => $word, 'rank' => 1, 'source' => 'ngsl', 'translation' => 'pedir prestado',
            'definition' => 'to take something from someone and give it back later', 'gloss' => 'take and return',
            'example' => 'Can I *borrow* your pen?']);

        return UserWord::create(['user_id' => $this->user->id, 'word_id' => $w->id, 'level' => 2, 'reviews' => 2, 'stability' => 5.0,
            'difficulty' => 5.0, 'last_reviewed_on' => '2026-12-04', 'next_review' => '2026-12-09', 'introduced_at' => '2026-11-30']);
    }

    public function test_a_button_review_is_logged_as_tap(): void
    {
        $uw = $this->due();
        $r = $this->postJson("/api/words/{$uw->word_id}/review", ['grade' => 'good'])->assertOk();

        $log = DB::table('review_logs')->sole();
        $this->assertSame([$this->user->id, $uw->word_id, 'good', 'tap', '2026-12-10'],
            [(int) $log->user_id, (int) $log->word_id, $log->grade, $log->method, $log->reviewed_on]);
        $this->assertNull($log->result);
        $days = CarbonImmutable::parse('2026-12-10')->diffInDays(CarbonImmutable::parse($r->json('next_review')));
        $this->assertSame((int) $days, (int) $log->interval_days);
    }

    public function test_a_hands_free_review_is_logged_as_voice(): void
    {
        $uw = $this->due();
        $this->postJson("/api/words/{$uw->word_id}/review", ['grade' => 'again', 'method' => 'voice'])->assertOk();
        $this->assertDatabaseHas('review_logs', ['word_id' => $uw->word_id, 'grade' => 'again', 'method' => 'voice', 'interval_days' => 0]);
    }

    public function test_the_client_cannot_claim_other_methods(): void
    {
        $uw = $this->due();
        $this->postJson("/api/words/{$uw->word_id}/review", ['grade' => 'good', 'method' => 'test'])->assertUnprocessable();
        $this->assertSame(0, DB::table('review_logs')->count());
    }

    public function test_logging_does_not_change_the_grading(): void
    {
        $a = $this->due('borrow');
        $b = $this->due('lend');
        $srs = app(SrsService::class);
        $ra = $srs->review($this->user, $a, 'hard');
        $rb = $srs->review($this->user, $b, 'hard', 'spoken', 'partly', 70);

        $this->assertSame($ra->next_review->toDateString(), $rb->next_review->toDateString());
        $this->assertEqualsWithDelta($ra->stability, $rb->stability, 1e-9);
        $this->assertDatabaseHas('review_logs', ['word_id' => $b->word_id, 'method' => 'spoken', 'result' => 'partly', 'word_score' => 70]);
    }

    public function test_a_review_still_works_if_the_history_cannot_be_written(): void
    {
        Schema::drop('review_logs');
        $uw = $this->due();
        $this->postJson("/api/words/{$uw->word_id}/review", ['grade' => 'good'])->assertOk();
        $this->assertSame(3, (int) $uw->fresh()->reviews);
    }

    public function test_teaching_brainy_a_word_is_logged_as_spoken_with_its_result(): void
    {
        config(['vocab.ai_gateway.key' => 'test-key', 'pet.teach.enabled' => true]);
        Http::fake(['*' => Http::response(['reply' => 'RIGHT'])]);
        $uw = $this->due();

        $this->postJson('/api/pet/teach', ['word_id' => $uw->word_id, 'text' => 'you take something and later give it back'])->assertOk();

        $this->assertDatabaseHas('review_logs', ['word_id' => $uw->word_id, 'grade' => 'good', 'method' => 'spoken', 'result' => 'right']);
    }
}
