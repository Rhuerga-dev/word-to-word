<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserWord;
use App\Models\Word;
use App\Services\PetCare;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Decided by Reynaldo (2026-12-10): Brainy's brain stage NEVER goes down. Once reached, it stays,
 * even if the student's points drop. GET /api/pet keeps the same keys; the bar of a kept stage is 0.
 */
class PetNeverDownTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00', config('vocab.timezone')));
        $this->user = User::factory()->create(['cefr_level' => 'B1']);
        Sanctum::actingAs($this->user);
    }

    /** Sets the student's learned words to exactly $n (1 point each; reviews in the future, so no mess). */
    private function words(int $n): void
    {
        $have = UserWord::where('user_id', $this->user->id)->count();
        if ($n < $have) {
            UserWord::where('user_id', $this->user->id)->orderByDesc('id')->limit($have - $n)->delete();
        }
        $day = today(config('vocab.timezone'))->addDays(5)->toDateString();
        for ($i = $have; $i < $n; $i++) {
            $word = Word::create(['word' => 'w'.uniqid(), 'rank' => 1, 'source' => 'ngsl', 'translation' => 't']);
            UserWord::create(['user_id' => $this->user->id, 'word_id' => $word->id, 'level' => 1, 'next_review' => $day, 'introduced_at' => now()]);
        }
    }

    private function pet(): array
    {
        return $this->getJson('/api/pet')->assertOk()->json();
    }

    public function test_the_stage_stays_when_points_drop_and_the_bar_restarts_at_zero(): void
    {
        $this->words(70);                                // 70 points → «curious» (60–180)
        $pet = $this->pet();
        $this->assertSame('curious', $pet['stage']['key']);
        $this->assertEqualsWithDelta(10 / 120, $pet['stage']['progress'], 0.001);

        foreach ([20, 0] as $points) {                   // drops into «sprout», then to nothing
            $this->words($points);
            $pet = $this->pet();
            $this->assertSame($points, $pet['points']);
            $this->assertSame(['index' => 2, 'key' => 'curious', 'count' => 5, 'from' => 60, 'next' => 180, 'progress' => 0], $pet['stage']);
        }
        $this->assertSame(2, (int) DB::table('pets')->where('user_id', $this->user->id)->value('stage_max'));
    }

    public function test_it_grows_again_normally_and_records_each_stage_once(): void
    {
        $this->words(20);
        $this->assertSame('sprout', $this->pet()['stage']['key']);
        $this->words(5);
        $this->assertSame('sprout', $this->pet()['stage']['key']);
        $this->words(60);
        $this->assertSame('curious', $this->pet()['stage']['key']);
        for ($i = 0; $i < 3; $i++) {                     // asking again and again changes nothing
            $pet = $this->pet();
        }
        $this->assertSame(['sprout', 'curious'], array_column($pet['care']['history'], 'stage'));
    }

    public function test_a_request_holding_an_old_row_never_lowers_the_stage_or_drops_history(): void
    {
        // Another request already took Brainy to «chatty» while this one still holds the row it read before.
        $care = app(PetCare::class);
        $stale = $care->row($this->user);                // stage_max 0, history null
        $history = json_encode([['stage' => 'sprout', 'at' => '2026-12-01'], ['stage' => 'chatty', 'at' => '2026-12-10']]);
        DB::table('pets')->where('id', $stale->id)->update(['stage_max' => 3, 'history' => $history]);

        $grow = new \ReflectionMethod(PetCare::class, 'grow');
        $row = $grow->invoke($care, $this->user, $stale, 1, array_keys(config('pet.stages')), CarbonImmutable::now());

        $this->assertSame(3, (int) $row->stage_max);
        $saved = DB::table('pets')->where('id', $stale->id)->first();
        $this->assertSame(3, (int) $saved->stage_max);
        $this->assertSame(['sprout', 'chatty'], array_column(json_decode($saved->history, true), 'stage'));
    }

    public function test_a_stale_request_with_a_higher_stage_still_keeps_the_history_of_the_other(): void
    {
        $care = app(PetCare::class);
        $care->state($this->user, 1, array_keys(config('pet.stages')));    // «sprout» recorded
        $stale = DB::table('pets')->where('user_id', $this->user->id)->first();
        $care->state($this->user, 2, array_keys(config('pet.stages')));    // another request: «curious»

        $grow = new \ReflectionMethod(PetCare::class, 'grow');
        $row = $grow->invoke($care, $this->user, $stale, 3, array_keys(config('pet.stages')), CarbonImmutable::now());

        $this->assertSame(3, (int) $row->stage_max);
        $saved = DB::table('pets')->where('id', $stale->id)->first();
        $this->assertSame(['sprout', 'curious', 'chatty'], array_column(json_decode($saved->history, true), 'stage'));
    }
}
