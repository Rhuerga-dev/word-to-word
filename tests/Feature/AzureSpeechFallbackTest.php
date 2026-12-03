<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Word;
use App\Services\AzureSpeech;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Azure Speech rejected the key (401) on 03/12: students got 502s. Now:
 * voice → local voice or "use the phone's voice" (503), speech to text → local Whisper,
 * pronunciation score → friendly message; Azure is not called again for 10 min and it is logged once.
 */
class AzureSpeechFallbackTest extends TestCase
{
    use RefreshDatabase;

    private int $azureCalls = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['vocab.azure_speech.key' => 'az-key', 'vocab.tts.local_url' => null, 'vocab.whisper.url' => 'http://127.0.0.1:8178']);
        Cache::flush();
        Sanctum::actingAs(User::factory()->create());
    }

    /** Azure answers 401 to everything; Whisper works. */
    private function azureRejectsTheKey(): void
    {
        Http::fake(function (HttpRequest $r) {
            if (str_contains($r->url(), '127.0.0.1:8178')) {
                return Http::response(['text' => ' Hello there.', 'segments' => [['text' => ' Hello there.', 'no_speech_prob' => 0, 'avg_logprob' => -0.1, 'words' => []]]]);
            }
            $this->azureCalls++;

            return Http::response('', 401);
        });
    }

    private function wav(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('voz.wav', str_repeat("\0", 44 + 32000 * 2));
    }

    public function test_voice_tells_the_app_to_use_the_phone_voice_instead_of_a_502(): void
    {
        $this->azureRejectsTheKey();
        $this->getJson('/api/tts?text=Hello+there&lang=en')
            ->assertStatus(503)
            ->assertJsonPath('fallback', 'device')
            ->assertJsonPath('message', 'La voz natural no está disponible ahora mismo.');
    }

    public function test_voice_uses_the_local_voice_when_azure_rejects_the_key(): void
    {
        config(['vocab.tts.local_url' => 'http://127.0.0.1:8880']);
        Http::fake([
            '127.0.0.1:8880/health' => Http::response(['ok' => true]),
            '127.0.0.1:8880/tts' => Http::response('LOCALMP3'),
            '*' => Http::response('', 401),
        ]);
        app(AzureSpeech::class)->trip(401);
        // Normal path: the local voice answers.
        $this->get('/api/tts?text=Hello+again&lang=en')->assertOk();
        // Forced Azure ("compare voices" in Settings) does not pretend: phone voice.
        $this->get('/api/tts?text=Hello&lang=en&provider=azure')->assertStatus(503);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'microsoft.com'));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/tts'));
    }

    public function test_already_cached_phrases_still_play_while_azure_is_down(): void
    {
        $this->azureRejectsTheKey();
        app(AzureSpeech::class)->trip(401);
        $voice = config('vocab.tts.voice_en', 'en-US-AvaMultilingualNeural');
        Storage::disk('local')->put('tts/'.hash('sha256', $voice.'|-5%|Hello there').'.mp3', 'MP3');

        $this->get('/api/tts?text=Hello+there&lang=en')->assertOk();
        $this->assertSame(0, $this->azureCalls);
    }

    public function test_the_circuit_breaker_stops_calling_azure_and_logs_once(): void
    {
        Log::spy();
        $this->azureRejectsTheKey();

        foreach (['One', 'Two', 'Three', 'Four'] as $t) {
            $this->getJson('/api/tts?lang=en&text='.$t)->assertStatus(503);
        }
        $this->assertSame(1, $this->azureCalls);   // only the first phrase asked Azure
        Log::shouldHaveReceived('error')->once()->with('Azure Speech: clave rechazada (401)');

        // 10 minutes later Azure is tried again (maybe the key was renewed), still one line per 10 min.
        $this->travel(601)->seconds();
        $this->getJson('/api/tts?lang=en&text=Five')->assertStatus(503);
        $this->assertSame(2, $this->azureCalls);
        Log::shouldHaveReceived('error')->twice();
    }

    public function test_outages_are_a_warning_and_pause_only_a_minute(): void
    {
        Log::spy();
        Http::fake(['*' => Http::response('', 500)]);
        app(AzureSpeech::class)->trip(500);
        $this->assertFalse(app(AzureSpeech::class)->available());
        Log::shouldHaveReceived('warning')->once()->with('Azure Speech: caído (500)');
        $this->travel(61)->seconds();
        $this->assertTrue(app(AzureSpeech::class)->available());
    }

    public function test_speech_to_text_falls_back_to_local_whisper(): void
    {
        $this->azureRejectsTheKey();
        // Short commands (normally Azure) go to Whisper when Azure rejects the key.
        $this->post('/api/speech/transcribe', ['audio' => $this->wav()], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('text', 'Hello there.');
        // And the next one goes straight to Whisper.
        $this->post('/api/speech/transcribe', ['audio' => $this->wav()], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(1, $this->azureCalls);
    }

    public function test_speech_to_text_without_whisper_is_a_clear_503(): void
    {
        config(['vocab.whisper.url' => null]);
        $this->azureRejectsTheKey();
        $this->post('/api/speech/transcribe', ['audio' => $this->wav()], ['Accept' => 'application/json'])
            ->assertStatus(503)->assertJsonPath('available', false);
    }

    public function test_pronunciation_score_gives_a_friendly_message_not_a_502(): void
    {
        $this->azureRejectsTheKey();
        $msg = 'La evaluación de pronunciación no está disponible ahora mismo. Puedes seguir con el ejercicio.';

        $this->post('/api/pronunciation/assess', ['text' => 'Think three.', 'audio' => $this->wav()], ['Accept' => 'application/json'])
            ->assertStatus(503)->assertJsonPath('message', $msg)->assertJsonPath('available', false);

        $word = Word::create(['word' => 'think', 'rank' => 1, 'source' => 'ngsl', 'translation' => 'pensar', 'example' => 'I *think* so.']);
        $this->post("/api/words/{$word->id}/pronunciation", ['target' => 'word', 'audio' => $this->wav()], ['Accept' => 'application/json'])
            ->assertStatus(503)->assertJsonPath('message', $msg);

        // Tips already answered "not available": still the same.
        $this->post('/api/pronunciation/tips', ['text' => 'Think three.', 'audio' => $this->wav()], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('available', false);

        $this->assertSame(1, $this->azureCalls);   // the circuit breaker kept the other calls away from Azure
    }

    public function test_a_good_answer_closes_the_circuit_and_the_status_command_reports_it(): void
    {
        $azure = app(AzureSpeech::class);
        $azure->trip(401);
        $this->assertSame('Azure Speech: clave rechazada (401)', $azure->status()['message']);
        $this->artisan('speech:status')->expectsOutput('Azure Speech: clave rechazada (401)')->assertFailed();

        Http::fake(['*/sts/v1.0/issueToken' => Http::response('token')]);
        $this->artisan('speech:status --probe')->expectsOutput('200')->assertSuccessful();
        $this->assertTrue($azure->available());
        $this->artisan('speech:status')->expectsOutput('Azure Speech: OK')->assertSuccessful();
    }
}
