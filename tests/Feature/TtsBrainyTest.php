<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TtsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Brainy's local voice server (brainy-tts): the free backup when Azure (first, F0 free tier) can not answer. */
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

    /** Azure can not be used (no key): Brainy speaks. */
    private function withoutAzure(): void
    {
        config(['vocab.azure_speech.key' => null]);
    }

    public function test_azure_is_used_first_and_brainy_is_not_called(): void
    {
        $this->brainyOn();
        $res = $this->get('/api/tts?text=Hello+there&lang=en')->assertOk();
        $this->assertSame('AZUREMP3', file_get_contents($res->baseResponse->getFile()->getPathname()));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'tts.speech.microsoft.com'));
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/synthesize'));
    }

    public function test_azure_first_can_be_turned_off_to_go_back_to_local_voices(): void
    {
        config(['vocab.tts.azure_first' => false]);
        $this->brainyOn();
        $this->get('/api/tts?text=Hello+there&lang=en')->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/synthesize'));
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'microsoft.com'));
    }

    public function test_brainy_voice_is_used_when_azure_can_not(): void
    {
        $this->withoutAzure();
        $this->brainyOn();
        $res = $this->get('/api/tts?text=Hello+there&lang=en')->assertOk();
        $this->assertSame('audio/mpeg', $res->headers->get('Content-Type'));
        $this->assertSame(self::MP3, file_get_contents($res->baseResponse->getFile()->getPathname()));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/synthesize')
            && $r['text'] === 'Hello there' && $r['voice'] === 'en_male' && $r['lang'] === 'en'
            && $r['format'] === 'mp3' && $r['speed'] === 0.95);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'microsoft.com'));
    }

    public function test_the_voice_comes_from_config_and_never_a_cloned_one_by_default(): void
    {
        $this->withoutAzure();
        config(['vocab.tts.brainy_voice_en' => 'en_female']);
        $this->brainyOn();
        $this->get('/api/tts?text=Hi&lang=en&slow=1')->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/synthesize') && $r['voice'] === 'en_female' && $r['speed'] === 0.7);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains((string) ($r->data()['voice'] ?? ''), 'clone'));
    }

    public function test_the_same_phrase_is_generated_once(): void
    {
        $this->withoutAzure();
        $this->brainyOn();
        $this->get('/api/tts?text=Good+morning&lang=en')->assertOk();
        $this->get('/api/tts?text=Good+morning&lang=en')->assertOk();
        Http::assertSentCount(2);   // one /health + one /synthesize
        $mp3 = array_values(array_filter(Storage::disk('local')->files('tts'), fn ($f) => str_ends_with($f, '.mp3')));
        $this->assertCount(1, $mp3);
        $meta = json_decode(Storage::disk('local')->get(TtsService::metaPath($mp3[0])), true);
        $this->assertSame(['brainy', 'en_male', 'en', 0.95], [$meta['provider'], $meta['voice'], $meta['lang'], $meta['speed']]);
        $this->assertArrayNotHasKey('text', $meta);   // the .json never keeps what was said
    }

    public function test_the_default_english_voice_is_en_male(): void
    {
        $this->assertSame('en_male', (require base_path('config/vocab.php'))['tts']['brainy_voice_en']);
    }

    public function test_changing_the_voice_never_serves_the_old_audio(): void
    {
        $this->withoutAzure();
        $this->brainyOn();
        config(['vocab.tts.brainy_voice_en' => 'en_female']);
        $this->get('/api/tts?text=sit&lang=en')->assertOk();
        config(['vocab.tts.brainy_voice_en' => 'en_male']);
        $this->get('/api/tts?text=sit&lang=en')->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/synthesize') && $r['voice'] === 'en_female');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/synthesize') && $r['voice'] === 'en_male');
        $this->assertCount(2, array_filter(Storage::disk('local')->files('tts'), fn ($f) => str_ends_with($f, '.mp3')));
    }

    public function test_when_azure_is_down_and_brainy_fails_the_phone_voice_is_used(): void
    {
        $this->withoutAzure();
        $this->brainyOn(500);
        $this->getJson('/api/tts?text=Hello&lang=en')->assertStatus(503)->assertJsonPath('fallback', 'device');
    }

    public function test_a_custom_local_voice_like_kokoro_inside_brainy_can_be_chosen(): void
    {
        config(['vocab.tts.brainy_voice_en' => 'en_kokoro_m']);
        $this->withoutAzure();
        $this->brainyOn();
        $this->get('/api/tts?text=Hello&lang=en')->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/synthesize') && $r['voice'] === 'en_kokoro_m');
    }

    public function test_when_brainy_is_off_and_azure_rejects_the_key_the_phone_voice_is_used(): void
    {
        Http::fake([
            '127.0.0.1:8190/*' => fn () => throw new ConnectionException('off'),
            '*' => Http::response('', 401),
        ]);
        $this->getJson('/api/tts?text=Hello&lang=en')->assertStatus(503)->assertJsonPath('fallback', 'device');
    }

    public function test_without_azure_key_brainy_alone_is_enough(): void
    {
        config(['vocab.azure_speech.key' => null]);
        $this->brainyOn();
        $this->get('/api/tts?text=Hello&lang=en')->assertOk();
        $this->assertTrue(app(TtsService::class)->enabled());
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
        $this->withoutAzure();
        $this->brainyOn();
        $this->get('/api/tts?text=Hola&lang=es')->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/synthesize') && $r['voice'] === 'fast' && $r['lang'] === 'es');
    }
}
