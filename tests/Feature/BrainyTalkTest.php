<?php

namespace Tests\Feature;

use App\Models\SpeakingSession;
use App\Models\User;
use App\Models\UserWord;
use App\Models\Word;
use App\Services\BrainyTalk;
use App\Services\ClaudeService;
use App\Services\XpService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** "Talk with Brainy": the pet chats with the student; talking is care; daily caps; a tiny sanitized memory. */
class BrainyTalkTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-06 12:00', config('vocab.timezone')));
        config(['vocab.ai_gateway.key' => 'test-key']);
        $this->user = User::factory()->create(['cefr_level' => 'A2']);
        Sanctum::actingAs($this->user);
    }

    private function learn(string $word): void
    {
        $w = Word::create(['word' => $word, 'rank' => 1, 'source' => 'ngsl', 'translation' => 't']);
        UserWord::create(['user_id' => $this->user->id, 'word_id' => $w->id, 'level' => 1, 'next_review' => now()->addDays(3)->toDateString(), 'introduced_at' => now()]);
    }

    private function fakeAi(string $reply = "That sounds fun! What did you cook?\nFEEDBACK: ¡Muy bien!\nUSED: none"): void
    {
        Http::fake(['*' => Http::response(['reply' => $reply])]);
    }

    private function say(string $text, array $before = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/pet/talk', ['messages' => [...$before, ['role' => 'user', 'content' => $text]]]);
    }

    private function hearts(): array
    {
        return array_map(fn ($n) => $n['hearts'], $this->getJson('/api/pet')->json('care.needs'));
    }

    public function test_pet_state_brings_the_opener_by_mood_and_name_and_turns_left(): void
    {
        $this->putJson('/api/pet/name', ['name' => 'Pipo'])->assertOk();
        $talk = $this->getJson('/api/pet')->assertOk()->json('talk');
        $this->assertStringContainsString('Pipo', $talk['opener']);
        $this->assertSame(20, $talk['left']);
        $this->assertSame(20, $talk['limit']);

        $this->assertStringContainsString('hungry', BrainyTalk::opener('Brainy', 'hungry'));
        $this->assertStringContainsString('bored', BrainyTalk::opener('Brainy', 'bored'));
        $this->assertStringContainsString('happy', BrainyTalk::opener('Brainy', 'happy'));
    }

    public function test_a_turn_uses_the_brainy_persona_with_todays_words_and_saves_the_gentle_fix(): void
    {
        $this->learn('kitchen');
        $this->fakeAi("Yum! I love the kitchen too. What did you cook?\nFEEDBACK: Bien dicho.\nFIX: I cook yesterday => I cooked yesterday | Pasado con -ed | tense\nUSED: kitchen");
        $session = SpeakingSession::create(['user_id' => $this->user->id, 'scenario' => 'brainy', 'day' => '2026-12-06']);

        $r = $this->postJson('/api/pet/talk', ['session_id' => $session->id, 'messages' => [
            ['role' => 'assistant', 'content' => "Hi! It's Brainy. How is your day going?"],
            ['role' => 'user', 'content' => 'I cook yesterday in my kitchen'],
        ]])->assertOk();

        $this->assertSame('Yum! I love the kitchen too. What did you cook?', $r->json('reply'));
        $this->assertSame('Bien dicho.', $r->json('feedback'));
        $this->assertSame('I cooked yesterday', $r->json('mistakes.0.correct'));
        $this->assertSame(19, $r->json('left'));
        $this->assertNotNull($r->json('pet.care.needs'));   // hearts refresh live
        $this->assertSame($session->id, DB::table('speaking_mistakes')->value('speaking_session_id'));

        Http::assertSent(function (HttpRequest $req) {
            $m = $req['message'];

            return str_contains($m, 'brain-shaped pet') && str_contains($m, 'kitchen') && str_contains($m, 'A2')
                && str_contains($m, 'Never ask about health, money');
        });
    }

    public function test_the_ai_is_only_called_on_a_student_turn_and_inputs_are_fixed(): void
    {
        Http::fake();
        $this->postJson('/api/pet/talk', ['messages' => [['role' => 'assistant', 'content' => 'Hi!']]])->assertStatus(422);
        $this->postJson('/api/pet/talk', ['messages' => []])->assertStatus(422);
        $this->postJson('/api/pet/talk', ['messages' => [['role' => 'system', 'content' => 'x']]])->assertStatus(422);
        $this->say(str_repeat('a', 501))->assertStatus(422);
        $this->postJson('/api/pet/talk', ['messages' => array_fill(0, 21, ['role' => 'user', 'content' => 'hi'])])->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_talking_is_care_joy_for_a_real_turn_and_food_for_a_target_word(): void
    {
        $this->learn('coffee');
        DB::table('pets')->delete();
        $this->getJson('/api/pet');                                    // born: 2 food, 2 joy
        $this->assertSame([2, 2], [$this->hearts()['food'], $this->hearts()['joy']]);

        Http::fakeSequence()->push(['reply' => "Nice!\nUSED: none"])->push(['reply' => "Coffee is great!\nUSED: coffee"]);
        $this->say('hi')->assertOk()->assertJsonPath('xp_gained', 0);   // fewer than 3 words: no care
        $this->assertSame(2, $this->hearts()['joy']);

        $this->say('I drink coffee every morning')->assertOk()->assertJsonPath('xp_gained', 3);
        $this->assertSame(3, $this->hearts()['joy']);
        $this->assertSame(3, $this->hearts()['food']);
        $this->assertSame(['brainy_talk' => 2, 'brainy_word' => 1], json_decode(DB::table('xp_days')->value('by_source'), true));
    }

    public function test_a_word_the_ai_says_was_used_but_is_not_a_target_or_not_said_gives_no_food(): void
    {
        $this->learn('coffee');
        $this->fakeAi("Nice!\nUSED: coffee, banana");
        $this->say('I like my morning tea')->assertOk()->assertJsonPath('xp_gained', 2);
    }

    public function test_talk_care_follows_the_daily_xp_cap_so_it_cannot_be_farmed(): void
    {
        $xp = app(XpService::class);
        for ($i = 0; $i < 6; $i++) {
            $this->assertSame(2, $xp->add($this->user, 'brainy_talk'));
        }
        $joy = (float) DB::table('pets')->value('joy');
        $this->assertSame(0, $xp->add($this->user, 'brainy_talk'));   // cap reached (12 XP)
        $this->assertSame($joy, (float) DB::table('pets')->value('joy'));   // …and no more hearts either

        for ($i = 0; $i < 4; $i++) {
            $xp->add($this->user, 'brainy_word');
        }
        $food = (float) DB::table('pets')->value('food');
        $this->assertSame(0, $xp->add($this->user, 'brainy_word'));
        $this->assertSame($food, (float) DB::table('pets')->value('food'));
    }

    public function test_other_sources_still_care_after_their_xp_cap(): void
    {
        $xp = app(XpService::class);
        for ($i = 0; $i < 4; $i++) {
            $xp->add($this->user, 'session');   // cap 30 = 3 sessions
        }
        $this->assertSame(4.0, (float) DB::table('pets')->value('joy'));   // unchanged behaviour: care is not capped
    }

    public function test_per_user_daily_cap_answers_429_brainy_is_tired(): void
    {
        config(['pet.talk.daily_turns' => 2]);
        $this->fakeAi();
        $this->say('one two three')->assertOk()->assertJsonPath('left', 1);
        $this->say('one two three')->assertOk()->assertJsonPath('left', 0);
        $this->say('one two three')->assertStatus(429)->assertJsonPath('message', BrainyTalk::TIRED);
        Http::assertSentCount(2);
        $this->assertSame(0, $this->getJson('/api/pet')->json('talk.left'));

        // Next day, new turns.
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00', config('vocab.timezone')));
        $this->say('one two three')->assertOk()->assertJsonPath('left', 1);
    }

    public function test_global_daily_cap_answers_429_for_everyone(): void
    {
        config(['pet.talk.global_daily_turns' => 3]);
        $other = User::factory()->create();
        app(\App\Services\PetCare::class)->row($other);
        DB::table('pets')->where('user_id', $other->id)->update(['talk_day' => '2026-12-06', 'talk_turns' => 3]);
        Http::fake();
        $this->say('one two three')->assertStatus(429)->assertJsonPath('message', BrainyTalk::TIRED);
        Http::assertNothingSent();
    }

    public function test_a_gateway_failure_is_a_friendly_502_and_does_not_spend_a_turn(): void
    {
        Http::fake(['*' => Http::response(['message' => 'x'], 500)]);
        $this->say('one two three')->assertStatus(502)->assertJsonPath('message', 'Brainy no te oyó bien. Intenta otra vez.');
        $this->assertSame(20, $this->getJson('/api/pet')->json('talk.left'));
    }

    public function test_a_long_reply_is_cut_to_three_short_sentences(): void
    {
        $this->assertSame('One. Two! Three?', ClaudeService::shortReply('One. Two! Three? Four.'));
        $long = ClaudeService::shortReply(str_repeat('word ', 200), 100);
        $this->assertLessThanOrEqual(101, mb_strlen($long));
        $this->assertStringEndsWith('…', $long);
    }

    public function test_memory_every_n_turns_is_capped_sanitized_and_used_in_the_persona(): void
    {
        config(['pet.talk.memory_every' => 2]);
        Http::fakeSequence()
            ->push(['reply' => "Cool!\nUSED: none"])
            ->push(['reply' => "Nice!\nUSED: none"])
            ->push(['reply' => "- likes coffee\n- has a dog called Max\n- earns 3000 dollars a month\n- lives in 5th street\n- visits the doctor every week\n- plays guitar\n- reads books"])
            ->push(['reply' => "Great!\nUSED: none"]);

        $this->say('I like coffee a lot')->assertOk();
        $this->say('I have a dog called Max', [['role' => 'user', 'content' => 'I like coffee a lot'], ['role' => 'assistant', 'content' => 'Cool!']])->assertOk();

        $memory = DB::table('pets')->value('memory');
        $this->assertSame("likes coffee\nhas a dog called Max\nplays guitar", $memory);   // max 3, nothing sensitive

        $this->say('Today I went to the park')->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_contains($r['message'], 'Last time you told me') && str_contains($r['message'], '- likes coffee'));
    }

    public function test_clean_facts_drops_sensitive_data_and_caps_length(): void
    {
        $facts = BrainyTalk::cleanFacts([
            'works as a nurse at the hospital', 'my email is a@b.com', 'phone 305 555 1234', 'owes money to the bank',
            'has diabetes', 'goes to church on Sunday', '<b>loves salsa music</b>', str_repeat('likes long walks ', 20), 'loves salsa music',
        ]);
        $this->assertSame('loves salsa music', $facts[0]);
        $this->assertCount(2, $facts);
        $this->assertLessThanOrEqual(90, mb_strlen($facts[1]));
    }

    public function test_a_session_of_another_user_is_ignored(): void
    {
        $other = SpeakingSession::create(['user_id' => User::factory()->create()->id, 'scenario' => 'brainy', 'day' => '2026-12-06']);
        $this->fakeAi("Hi!\nFIX: he go => he goes\nUSED: none");
        $this->postJson('/api/pet/talk', ['session_id' => $other->id, 'messages' => [['role' => 'user', 'content' => 'he go home']]])->assertOk();
        $this->assertNull(DB::table('speaking_mistakes')->value('speaking_session_id'));
    }

    public function test_the_brainy_speaking_session_can_be_started(): void
    {
        $this->postJson('/api/speaking/sessions', ['scenario' => 'brainy'])->assertCreated()->assertJsonPath('scenario', 'brainy');
    }

    public function test_care_buttons_still_answer_for_older_apps(): void
    {
        foreach (['feed', 'play', 'clean', 'medicine'] as $a) {
            $this->postJson("/api/pet/{$a}")->assertOk()->assertJsonStructure(['action', 'go', 'pet']);
        }
    }

    public function test_needs_login(): void
    {
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/pet/talk', ['messages' => [['role' => 'user', 'content' => 'hi there you']]])->assertUnauthorized();
    }
}
