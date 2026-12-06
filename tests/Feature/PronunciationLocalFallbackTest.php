<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Word;
use App\Services\AzureSpeech;
use App\Services\BrainyPronunciation;
use App\Services\PronunciationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Pronunciation score (6-dec-2026): Azure first; when Azure can not (no key, 401/403/429, outage, circuit open, an
 * error), Brainy's local model (POST 127.0.0.1:8191/task, brainy.pronunciation); when both fail, the usual
 * «no disponible». The app gets the same JSON either way.
 */
class PronunciationLocalFallbackTest extends TestCase
{
    use RefreshDatabase;

    private string $secretFile;

    private int $azureCalls = 0;

    /** @var list<array> */
    private array $brainyBodies = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->secretFile = tempnam(sys_get_temp_dir(), 'brainy-secret');
        file_put_contents($this->secretFile, "test-door-secret\n");
        config([
            'vocab.azure_speech.key' => 'az-key',
            'vocab.whisper.url' => null,
            'vocab.pronunciation.order' => 'azure,local',
            'vocab.pronunciation.brainy_url' => 'http://127.0.0.1:8191',
            'vocab.pronunciation.brainy_secret_file' => $this->secretFile,
        ]);
        Sanctum::actingAs(User::factory()->create());
    }

    protected function tearDown(): void
    {
        @unlink($this->secretFile);
        parent::tearDown();
    }

    private function wav(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('voz.wav', 'RIFF'.str_repeat("\0", 44 + 32000));
    }

    private function azureOk(): array
    {
        return ['RecognitionStatus' => 'Success', 'NBest' => [[
            'Display' => 'I have a big ship.',
            'PronunciationAssessment' => ['PronScore' => 91, 'AccuracyScore' => 90, 'FluencyScore' => 95, 'CompletenessScore' => 100],
            'Words' => [['Word' => 'ship', 'PronunciationAssessment' => ['AccuracyScore' => 88, 'ErrorType' => 'None'],
                'Phonemes' => [['Phoneme' => 'ʃ', 'PronunciationAssessment' => ['AccuracyScore' => 90]]]]],
        ]]];
    }

    private function brainyOk(): array
    {
        return [
            'status' => 'Success',
            'scores' => ['pron' => 72, 'accuracy' => 66, 'fluency' => 100, 'completeness' => 100],
            'words' => [
                ['word' => 'big', 'accuracy' => 95, 'error' => 'None', 'phonemes' => [
                    ['phoneme' => 'b', 'accuracy' => 97], ['phoneme' => 'ɪ', 'accuracy' => 95], ['phoneme' => 'ɡ', 'accuracy' => 93]]],
                ['word' => 'ship', 'accuracy' => 35, 'error' => 'Mispronunciation', 'phonemes' => [
                    ['phoneme' => 'ʃ', 'accuracy' => 98], ['phoneme' => 'ɪ', 'accuracy' => 12], ['phoneme' => 'p', 'accuracy' => 96]]],
                ['word' => 'car', 'accuracy' => 80, 'error' => 'None', 'phonemes' => [
                    ['phoneme' => 'k', 'accuracy' => 90], ['phoneme' => 'ɑːɹ', 'accuracy' => 70]]],
            ],
            'heard' => 'b ɪ ɡ ʃ iː p', 'audio_seconds' => 1.2, 'provider' => 'local', 'model' => 'wav2vec2-lv-60-espeak-cv-ft',
            'segundos' => 0.4, 'private' => true,
        ];
    }

    private array|int|string $azureAnswer = 401;

    private array|int|string $brainyAnswer = 'down';

    private bool $faked = false;

    /** $azure / $brainy: an array = JSON 200, an int = that status, 'down' = no connection. Can be changed mid-test. */
    private function fake(array|int|string $azure, array|int|string $brainy): void
    {
        [$this->azureAnswer, $this->brainyAnswer] = [$azure, $brainy];
        if ($this->faked) {
            return;                                   // Http::fake stacks: register the closure once
        }
        $this->faked = true;
        Http::fake(function (HttpRequest $r) {
            if (str_contains($r->url(), '127.0.0.1:8191')) {
                $this->brainyBodies[] = ['url' => $r->url(), 'key' => $r->header('X-Brainy-Key')[0] ?? null, 'data' => $r->data()];
                $brainy = $this->brainyAnswer;
                if ($brainy === 'down') {
                    throw new ConnectionException('refused');
                }

                return is_array($brainy) ? Http::response($brainy) : Http::response(['error' => 'x'], $brainy);
            }
            $this->azureCalls++;
            $azure = $this->azureAnswer;
            if ($azure === 'down') {
                throw new ConnectionException('timeout');
            }

            return is_array($azure) ? Http::response($azure) : Http::response('', $azure);
        });
    }

    private function assessLab()
    {
        return $this->post('/api/pronunciation/assess', ['text' => 'I have a big ship', 'audio' => $this->wav()], ['Accept' => 'application/json']);
    }

    public function test_azure_ok_scores_with_azure_and_never_asks_brainy(): void
    {
        $this->fake($this->azureOk(), $this->brainyOk());
        $this->assessLab()->assertOk()->assertJsonPath('score', 91)->assertJsonPath('assessment.recognized', 'I have a big ship.');
        $this->assertSame(1, $this->azureCalls);
        $this->assertSame([], $this->brainyBodies);
    }

    public function test_the_service_says_who_scored(): void
    {
        $pron = app(PronunciationService::class);
        $this->fake($this->azureOk(), $this->brainyOk());
        $pron->assess('RIFFwav', 'I have a big ship');
        $this->assertSame('azure', $pron->lastProvider());
        Cache::flush();
        $this->fake(403, $this->brainyOk());
        $pron->assess('RIFFwav', 'I have a big ship');
        $this->assertSame('local', $pron->lastProvider());
    }

    public function test_azure_rejected_key_falls_back_to_brainy_with_the_same_json(): void
    {
        $this->fake(401, $this->brainyOk());
        $res = $this->assessLab()->assertOk();
        $res->assertJsonPath('score', 72)
            ->assertJsonPath('assessment.status', 'Success')
            ->assertJsonPath('assessment.recognized', '')
            ->assertJsonPath('assessment.scores', ['pron' => 72, 'accuracy' => 66, 'fluency' => 100, 'completeness' => 100])
            ->assertJsonPath('assessment.words.1.word', 'ship')
            ->assertJsonPath('assessment.words.1.error', 'Mispronunciation')
            ->assertJsonPath('assessment.words.1.phonemes.1', ['phoneme' => 'ɪ', 'accuracy' => 12]);
        // Exactly the keys the app reads from Azure's result: nothing more, nothing less.
        $this->assertSame(['recognized', 'scores', 'words', 'status'], array_keys($res->json('assessment')));
        $this->assertSame(['word', 'accuracy', 'error', 'phonemes'], array_keys($res->json('assessment.words.0')));
        // eSpeak's «ɑːɹ» becomes Azure's two sounds.
        $this->assertSame([['phoneme' => 'k', 'accuracy' => 90], ['phoneme' => 'ɑ', 'accuracy' => 70], ['phoneme' => 'ɹ', 'accuracy' => 70]],
            $res->json('assessment.words.2.phonemes'));

        $this->assertCount(1, $this->brainyBodies);
        $sent = $this->brainyBodies[0];
        $this->assertSame('http://127.0.0.1:8191/task', $sent['url']);
        $this->assertSame('test-door-secret', $sent['key']);
        $this->assertSame(['brainy', 'pronunciation', 'I have a big ship', 'en-US'],
            [$sent['data']['app'], $sent['data']['task'], $sent['data']['text'], $sent['data']['language']]);
        $this->assertSame(base64_encode('RIFF'.str_repeat("\0", 44 + 32000)), $sent['data']['audio']);
    }

    public function test_every_azure_failure_falls_back(): void
    {
        foreach ([403, 429, 500, 'down', 400] as $azure) {
            Cache::flush();
            $this->brainyBodies = [];
            $this->fake($azure, $this->brainyOk());
            $this->assessLab()->assertOk()->assertJsonPath('score', 72);
            $this->assertCount(1, $this->brainyBodies, "Azure $azure");
        }
    }

    public function test_circuit_open_goes_straight_to_brainy(): void
    {
        $this->fake($this->azureOk(), $this->brainyOk());
        app(AzureSpeech::class)->trip(401);
        $this->assessLab()->assertOk()->assertJsonPath('score', 72);
        $this->assertSame(0, $this->azureCalls);
    }

    public function test_without_an_azure_key_the_local_score_still_works(): void
    {
        config(['vocab.azure_speech.key' => null]);
        $this->fake($this->azureOk(), $this->brainyOk());
        $this->assertTrue(app(PronunciationService::class)->enabled());
        $this->assessLab()->assertOk()->assertJsonPath('score', 72);
        $this->assertSame(0, $this->azureCalls);
    }

    public function test_both_down_is_the_usual_not_available(): void
    {
        foreach (['down', 502, 503, 404, 422, 401] as $brainy) {
            Cache::flush();
            $this->fake(401, $brainy);
            $this->assessLab()->assertStatus(503)
                ->assertJsonPath('available', false)
                ->assertJsonPath('message', 'La evaluación de pronunciación no está disponible ahora mismo. Puedes seguir con el ejercicio.');
        }
    }

    public function test_an_unexpected_azure_error_with_brainy_down_is_still_a_502(): void
    {
        $this->fake(400, 'down');
        $this->assessLab()->assertStatus(502);
    }

    public function test_a_brainy_outage_is_remembered_for_a_minute(): void
    {
        $this->fake(401, 'down');
        $this->assessLab()->assertStatus(503);
        $this->assessLab()->assertStatus(503);
        $this->assertCount(1, $this->brainyBodies, 'the second student does not wait for a dead Brainy');
        $this->travel(BrainyPronunciation::DOWN_SECS + 1)->seconds();
        $this->assessLab()->assertStatus(503);
        $this->assertCount(2, $this->brainyBodies);
    }

    public function test_order_is_configurable(): void
    {
        config(['vocab.pronunciation.order' => 'local,azure']);
        $this->fake($this->azureOk(), $this->brainyOk());
        $this->assessLab()->assertOk()->assertJsonPath('score', 72);
        $this->assertSame(0, $this->azureCalls);

        config(['vocab.pronunciation.order' => 'azure']);
        $this->brainyBodies = [];
        $this->fake(401, $this->brainyOk());
        $this->assessLab()->assertStatus(503);
        $this->assertSame([], $this->brainyBodies, '"azure" alone = the old behaviour');

        config(['vocab.pronunciation.order' => 'nonsense']);
        $this->assertSame(['azure', 'local'], app(PronunciationService::class)->order());
    }

    public function test_without_the_secret_or_url_brainy_is_off(): void
    {
        $this->fake(401, $this->brainyOk());
        config(['vocab.pronunciation.brainy_secret_file' => $this->secretFile.'-missing']);
        $this->assessLab()->assertStatus(503);
        config(['vocab.pronunciation.brainy_secret_file' => $this->secretFile, 'vocab.pronunciation.brainy_url' => '']);
        $this->assessLab()->assertStatus(503);
        $this->assertSame([], $this->brainyBodies);
        config(['vocab.azure_speech.key' => null]);
        $this->assertFalse(app(PronunciationService::class)->enabled());
    }

    public function test_only_english_goes_to_brainy(): void
    {
        $this->assertTrue(BrainyPronunciation::supports('en-US'));
        $this->assertTrue(BrainyPronunciation::supports('en-GB'));
        $this->assertFalse(BrainyPronunciation::supports('es-MX'));
        $this->assertNull(app(BrainyPronunciation::class)->assess('x', 'hola', 'es-MX'));
    }

    public function test_no_match_from_brainy_is_azure_no_match(): void
    {
        $this->fake(401, ['status' => 'NoMatch', 'scores' => ['pron' => 0, 'accuracy' => 0, 'fluency' => 0, 'completeness' => 0],
            'words' => [['word' => 'ship', 'accuracy' => 0, 'error' => 'Omission', 'phonemes' => []]]]);
        $this->assessLab()->assertOk()->assertJsonPath('score', 0)
            ->assertJsonPath('assessment.status', 'NoMatch')
            ->assertJsonPath('assessment.words', []);
    }

    public function test_the_word_endpoint_and_tips_use_brainy_too_and_feed_the_workshop(): void
    {
        $this->fake(429, $this->brainyOk());
        $word = Word::create(['word' => 'ship', 'rank' => 1, 'translation' => 'barco']);
        $this->post("/api/words/{$word->id}/pronunciation", ['target' => 'word', 'audio' => $this->wav()], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('score', 72);
        $this->post('/api/pronunciation/tips', ['text' => 'I have a big ship', 'audio' => $this->wav()], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('available', true)
            ->assertJsonPath('words.0.word', 'ship')
            ->assertJsonPath('words.0.phonemes', ['ɪ']);
        $this->assertTrue(DB::table('phoneme_errors')->where('phoneme', 'ɪ')->exists());
    }

    public function test_out_of_range_or_odd_values_from_brainy_are_clamped(): void
    {
        $shape = BrainyPronunciation::toAzureShape(['status' => 'Success', 'scores' => ['pron' => 140, 'accuracy' => -3],
            'words' => [['word' => 'x', 'accuracy' => 101, 'error' => 'Weird', 'phonemes' => [['phoneme' => 'iː', 'accuracy' => 55.6], 'junk']], 'junk']]);
        $this->assertSame(['pron' => 100, 'accuracy' => 0, 'fluency' => 0, 'completeness' => 0], $shape['scores']);
        $this->assertSame([['word' => 'x', 'accuracy' => 100, 'error' => 'None', 'phonemes' => [['phoneme' => 'i', 'accuracy' => 56]]]], $shape['words']);
    }
}
