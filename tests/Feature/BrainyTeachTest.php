<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\User;
use App\Models\UserWord;
use App\Models\Word;
use App\Services\BrainyTalk;
use App\Services\BrainyTeach;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** 6b «Enséñale una palabra»: Brainy asks what a due word means; the spoken answer is graded and is an FSRS review. */
class BrainyTeachTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00', config('vocab.timezone')));
        config(['vocab.ai_gateway.key' => 'test-key', 'vocab.srs' => 'fsrs', 'vocab.whisper.url' => 'http://whisper.test', 'pet.teach.enabled' => true]);
        $this->user = User::factory()->create(['cefr_level' => 'A2']);
        Sanctum::actingAs($this->user);
    }

    private function due(string $word, string $due = '2026-12-09', array $extra = []): UserWord
    {
        $w = Word::create($extra + ['word' => $word, 'rank' => 1, 'source' => 'ngsl', 'translation' => 'pedir prestado',
            'definition' => 'to take something from someone and give it back later',
            'definition_easy' => 'To take something for a short time and give it back.',
            'gloss' => 'take and return', 'example' => 'Can I *borrow* your pen?']);

        return UserWord::create(['user_id' => $this->user->id, 'word_id' => $w->id, 'level' => 2, 'reviews' => 2, 'stability' => 5.0,
            'difficulty' => 5.0, 'last_reviewed_on' => '2026-12-04', 'next_review' => $due, 'introduced_at' => '2026-11-30']);
    }

    private function fakeAi(string $verdict): void
    {
        Http::fake(['*' => Http::response(['reply' => $verdict])]);
    }

    private function answer(UserWord $uw, string $text): TestResponse
    {
        return $this->postJson('/api/pet/teach', ['word_id' => $uw->word_id, 'text' => $text]);
    }

    public function test_brainy_asks_about_the_oldest_due_word_and_the_pet_says_how_many(): void
    {
        $this->due('borrow', '2026-12-09');
        $this->due('abandon', '2026-12-05');
        $this->due('later', '2026-12-20');   // not due

        $r = $this->getJson('/api/pet/teach')->assertOk();
        $this->assertSame('abandon', $r->json('word.word'));
        $this->assertStringContainsString('What does "abandon" mean?', $r->json('word.question'));
        $this->assertSame(2, $r->json('word.due'));

        $pet = $this->getJson('/api/pet')->assertOk();
        $this->assertSame(2, $pet->json('teach.due'));
        $this->assertSame(['facts' => [], 'taught' => []], $pet->json('memory'));
    }

    public function test_nothing_due_means_no_word(): void
    {
        $this->due('later', '2026-12-20');
        $this->getJson('/api/pet/teach')->assertOk()->assertJson(['word' => null]);
    }

    public function test_a_right_answer_is_a_good_fsrs_review_and_brainy_learns_the_word(): void
    {
        $uw = $this->due('borrow');
        $this->fakeAi('RIGHT');

        $r = $this->answer($uw, 'it means you take something and later you give it back')->assertOk();
        $r->assertJson(['result' => 'right', 'understood' => true, 'grade' => 'good', 'method' => 'ai']);
        $this->assertStringContainsString('Can I borrow your pen?', $r->json('say'));
        $this->assertGreaterThan(0, $r->json('xp_gained'));

        $uw->refresh();
        $this->assertSame(3, $uw->reviews);
        $this->assertSame(0, (int) $uw->fails);
        $this->assertGreaterThan(5.0, $uw->stability);                     // FSRS: memory got stronger
        $this->assertGreaterThan('2026-12-10', $uw->next_review->toDateString());
        $this->assertSame('2026-12-10', $uw->last_reviewed_on->toDateString());
        $this->assertSame(['borrow'], $this->getJson('/api/pet')->json('memory.taught'));

        // The grader got the word, its meaning and what the student said (text only, through the gateway).
        Http::assertSent(fn (HttpRequest $req) => str_contains($req['message'], 'Word: borrow')
            && str_contains($req['message'], 'give it back later') && str_contains($req['message'], 'later you give it back'));
    }

    public function test_a_wrong_answer_is_again_and_brainy_shows_the_easy_definition(): void
    {
        $uw = $this->due('borrow');
        $this->fakeAi('WRONG');

        $r = $this->answer($uw, 'it is a kind of animal')->assertOk();
        $r->assertJson(['result' => 'wrong', 'understood' => false, 'grade' => 'again']);
        $this->assertStringContainsString("I didn't understand", $r->json('say'));
        $this->assertSame('To take something for a short time and give it back.', $r->json('word.definition'));
        $this->assertSame('pedir prestado', $r->json('word.translation'));

        $uw->refresh();
        $this->assertSame(1, (int) $uw->fails);
        $this->assertSame(0, $uw->level);
        $this->assertSame([], $this->getJson('/api/pet')->json('memory.taught'));
    }

    public function test_partly_is_a_hard_review(): void
    {
        $uw = $this->due('borrow');
        $this->fakeAi('PARTLY');
        $this->answer($uw, 'pedir prestado')->assertOk()->assertJson(['result' => 'partly', 'grade' => 'hard', 'understood' => true]);
    }

    public function test_when_the_ai_is_down_the_keyword_check_grades(): void
    {
        $uw = $this->due('borrow');
        Http::fake(['*' => Http::response('down', 500)]);

        $this->answer($uw, 'you take it and give it back later')->assertOk()
            ->assertJson(['result' => 'right', 'grade' => 'good', 'method' => 'keywords']);
    }

    public function test_without_ai_key_the_keyword_check_grades_and_nothing_is_called(): void
    {
        config(['vocab.ai_gateway.key' => null]);
        Http::fake();
        $uw = $this->due('borrow');

        $this->answer($uw, 'I have no idea')->assertOk()->assertJson(['result' => 'wrong', 'grade' => 'again', 'method' => 'keywords']);
        Http::assertNothingSent();
    }

    public function test_past_the_daily_ai_cap_the_keyword_check_grades(): void
    {
        config(['pet.teach.daily_ai' => 1]);
        $a = $this->due('borrow');
        $b = $this->due('abandon', '2026-12-09', ['definition' => 'to leave and never come back', 'definition_easy' => 'To leave and not return.', 'gloss' => 'leave', 'translation' => 'abandonar']);
        $this->fakeAi('RIGHT');

        $this->answer($a, 'you take it and give it back')->assertJson(['method' => 'ai']);
        $this->answer($b, 'to leave and not come back')->assertJson(['method' => 'keywords', 'result' => 'right']);
        Http::assertSentCount(1);
    }

    public function test_the_global_daily_ai_cap_counts_every_student(): void
    {
        config(['pet.teach.global_daily_ai' => 3]);
        $other = User::factory()->create();
        DB::table('pets')->insert(['user_id' => $other->id, 'teach_day' => BrainyTalk::day(), 'teach_ai' => 3, 'created_at' => now(), 'updated_at' => now()]);
        $uw = $this->due('borrow');
        Http::fake();

        $this->answer($uw, 'take and give back')->assertJson(['method' => 'keywords']);
        Http::assertNothingSent();
    }

    public function test_only_due_own_words_count_and_silence_never_counts(): void
    {
        $later = $this->due('later', '2026-12-20');
        $this->answer($later, 'something')->assertStatus(422);

        $other = User::factory()->create();
        $theirs = UserWord::create(['user_id' => $other->id, 'word_id' => Word::create(['word' => 'theirs', 'rank' => 2, 'source' => 'ngsl', 'definition' => 'x'])->id,
            'level' => 1, 'next_review' => '2026-12-01', 'introduced_at' => '2026-11-01']);
        $this->postJson('/api/pet/teach', ['word_id' => $theirs->word_id, 'text' => 'x'])->assertNotFound();

        $uw = $this->due('borrow');
        $this->answer($uw, '   ')->assertOk()->assertJson(['silent' => true]);
        $this->assertSame(2, $uw->fresh()->reviews);

        // Once answered it is not due any more: a second answer is refused (no farming).
        $this->fakeAi('RIGHT');
        $this->answer($uw, 'take and give back')->assertOk();
        $this->answer($uw, 'take and give back')->assertStatus(422);
    }

    public function test_audio_goes_only_to_the_local_whisper(): void
    {
        $uw = $this->due('borrow');
        Http::fake([
            'whisper.test/*' => Http::response(['text' => 'You take it and give it back later.', 'segments' => [['text' => 'You take it and give it back later.']]]),
            '*' => Http::response(['reply' => 'RIGHT']),
        ]);
        $wav = UploadedFile::fake()->createWithContent('voz.wav', str_repeat("\0", 32044));

        $this->post('/api/pet/teach', ['word_id' => $uw->word_id, 'audio' => $wav], ['Accept' => 'application/json'])
            ->assertOk()->assertJson(['heard' => 'You take it and give it back later.', 'result' => 'right']);
        Http::assertSent(fn (HttpRequest $req) => str_starts_with($req->url(), 'http://whisper.test/inference'));
        Http::assertNotSent(fn (HttpRequest $req) => str_contains($req->url(), 'microsoft') || str_contains($req->url(), 'azure'));
    }

    public function test_without_whisper_audio_is_refused_and_never_sent_elsewhere(): void
    {
        config(['vocab.whisper.url' => null, 'vocab.azure_speech.key' => 'azure-key']);
        Http::fake();
        $uw = $this->due('borrow');
        $wav = UploadedFile::fake()->createWithContent('voz.wav', str_repeat("\0", 32044));

        $this->post('/api/pet/teach', ['word_id' => $uw->word_id, 'audio' => $wav], ['Accept' => 'application/json'])->assertStatus(503);
        Http::assertNothingSent();
        $this->assertSame(2, $uw->fresh()->reviews);
    }

    public function test_the_spanish_course_has_no_teach_exercise(): void
    {
        $spanish = Course::create(['code' => 'es-en', 'learn' => 'es', 'from' => 'en', 'name' => 'Spanish', 'speech_locale' => 'es-US', 'active' => false]);
        $this->user->forceFill(['course_id' => $spanish->id])->save();

        $this->getJson('/api/pet/teach')->assertNotFound();
        $this->assertSame(['due' => 0, 'available' => false], $this->getJson('/api/pet')->json('teach'));
    }

    public function test_teach_is_off_by_default(): void
    {
        config(['pet.teach.enabled' => false]);

        $this->getJson('/api/pet/teach')->assertNotFound();
        $this->postJson('/api/pet/teach', ['word_id' => 1, 'text' => 'x'])->assertNotFound();
        $this->assertFalse($this->getJson('/api/pet')->json('teach.available'));
    }

    public function test_brainy_uses_the_taught_word_when_talking(): void
    {
        $uw = $this->due('borrow');
        $this->fakeAi('RIGHT');
        $this->answer($uw, 'take and give back')->assertOk();

        $this->assertStringContainsString('"borrow"', $this->getJson('/api/pet')->json('talk.opener'));

        Http::fake(['*' => Http::response(['reply' => "Nice!\nFEEDBACK: Bien.\nUSED: none"])]);
        $this->postJson('/api/pet/talk', ['messages' => [['role' => 'user', 'content' => 'I went to the park today']]])->assertOk();
        Http::assertSent(fn (HttpRequest $req) => str_contains($req['message'], 'Words the student taught you') && str_contains($req['message'], 'borrow'));
    }

    public function test_olvidar_todo_erases_facts_and_taught_words_but_not_the_learning(): void
    {
        $uw = $this->due('borrow');
        $this->fakeAi('RIGHT');
        $this->answer($uw, 'take and give back')->assertOk();
        DB::table('pets')->where('user_id', $this->user->id)->update(['memory' => 'likes coffee']);
        $this->assertSame(['likes coffee'], $this->getJson('/api/pet')->json('memory.facts'));

        $r = $this->deleteJson('/api/pet/memory')->assertOk();
        $this->assertSame(['facts' => [], 'taught' => []], $r->json('memory'));
        $this->assertSame(3, $uw->fresh()->reviews);   // the review stays
    }

    public function test_keyword_grade(): void
    {
        $defs = ['To take something for a short time and give it back.', 'to take something from someone and give it back later', 'take and return'];
        $this->assertSame('right', BrainyTeach::keywordGrade('borrow', $defs, 'pedir prestado', 'you take it and then you return it'));
        $this->assertSame('partly', BrainyTeach::keywordGrade('borrow', $defs, 'pedir prestado', 'it is like pedir prestado'));
        $this->assertSame('partly', BrainyTeach::keywordGrade('borrow', $defs, 'pedir prestado', 'you take it'));
        $this->assertSame('wrong', BrainyTeach::keywordGrade('borrow', $defs, 'pedir prestado', 'borrow means borrowing something'));
        $this->assertSame('wrong', BrainyTeach::keywordGrade('borrow', $defs, 'pedir prestado', "I don't know"));
    }
}
