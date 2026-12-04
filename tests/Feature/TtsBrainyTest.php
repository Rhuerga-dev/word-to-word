<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Brainy's local voice server (brainy-tts) is used first: zero spend, no Azure needed. */
class TtsBrainyTest extends TestCase
{
    use RefreshDatabase;

    private const MP3 = "\xFF\xF3BRAINYMP3";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Cache::flush();
        config([
            'vocab.tts.brainy_url' => 'http://127.0.0.1:8190',
            'vocab.tts.local_url' => null,
            'vocab.azure_speech.key' => 'az-key',
        ]);
        Sanctum::actingAs(User::factory()->create());
    }

    private function brainyOn(int $synthStatus = 200): void
    {
        Http::fake([
            '127.0.0.1:8190/health' => Http::response(['ok' => true]),
            '127.0.0.1:8190/synthesize' => $synthStatus === 200
                ? Http::response(self::MP3, 200, ['Content-Type' => 'audio/mpeg'])
                : Http::response(['error' => 'x'], $synthStatus),
            '*' => Http::response('AZUREMP3', 200),
        ]);
    }

    public function test_brainy_voice_is_used_first_and_azure_is_not_called(): void
    {
        $this->brainyOn();
        $res = $this->get('/api/tts?text=Hello+there&lang=en')->assertOk();
        $this->assertSame('audio/mpeg', $res->headers->get('Content-Type'));
        $this->assertSame(self::MP3, file_get_contents($res->baseResponse->getFile()->getPathname()));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/synthesize')
            && $r['text'] === 'Hello there' && $r['voice'] === 'en_female' && $r['lang'] === 'en'
            && $r['format'] === 'mp3' && $r['speed'] === 0.95);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'microsoft.com'));
    }

    public function test_the_voice_comes_from_config_and_never_a_cloned_one_by_default(): void
    {
        config(['vocab.tts.brainy_voice_en' => 'en_male']);
        $this->brainyOn();
        $this->get('/api/tts?text=Hi&lang=en&slow=1')->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/synthesize') && $r['voice'] === 'en_male' && $r['speed'] === 0.7);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains((string) ($r->data()['voice'] ?? ''), 'clone'));
    }

    public function test_the_same_phrase_is_generated_once(): void
    {
        $this->brainyOn();
        $this->get('/api/tts?text=Good+morning&lang=en')->assertOk();
        $this->get('/api/tts?text=Good+morning&lang=en')->assertOk();
        Http::assertSentCount(2);   // one /health + one /synthesize
        $this->assertCount(1, Storage::disk('local')->files('tts'));
    }

    public function test_when_brainy_fails_azure_answers(): void
    {
        $this->brainyOn(500);
        $this->get('/api/tts?text=Hello&lang=en')->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'tts.speech.microsoft.com'));
    }

    public function test_when_brainy_is_off_and_azure_rejects_the_key_the_phone_voice_is_used(): void
    {
        Http::fake([
            '127.0.0.1:8190/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('off'),
            '*' => Http::response('', 401),
        ]);
        $this->getJson('/api/tts?text=Hello&lang=en')->assertStatus(503)->assertJsonPath('fallback', 'device');
    }

    public function test_without_azure_key_brainy_alone_is_enough(): void
    {
        config(['vocab.azure_speech.key' => null]);
        $this->brainyOn();
        $this->get('/api/tts?text=Hello&lang=en')->assertOk();
        $this->assertTrue(app(\App\Services\TtsService::class)->enabled());
    }

    public function test_forcing_azure_skips_brainy_and_local_choices_use_brainy(): void
    {
        $this->brainyOn();
        $this->get('/api/tts?text=Hello&lang=en&provider=azure')->assertOk();
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/synthesize'));
        $this->get('/api/tts?text=Hello+you&lang=en&provider=brainy')->assertOk();
        $this->get('/api/tts?text=Hello+all&lang=en&provider=kokoro')->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/synthesize') && $r['text'] === 'Hello all');
    }

    public function test_spanish_uses_brainys_spanish_voice(): void
    {
        $this->brainyOn();
        $this->get('/api/tts?text=Hola&lang=es')->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/synthesize') && $r['voice'] === 'fast' && $r['lang'] === 'es');
    }
}
