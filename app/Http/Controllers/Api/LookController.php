<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Word;
use App\Services\AzureSpeechUnavailable;
use App\Services\JourneyService;
use App\Services\JourneySuggestions;
use App\Services\JourneyTest;
use App\Services\LookPractice;
use App\Services\PracticeLog;
use App\Services\PronunciationService;
use App\Services\SentencePractice;
use App\Services\SpeakReview;
use App\Services\SrsService;
use App\Services\XpService;
use App\Support\CurrentCourse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * «Mira y dilo»: GET /api/look (a round of pictures) and POST /api/look/{word} (one answer).
 * Checked on 23-dic-2026 with synthetic voices: Whisper alone understood 73 % of the 253 words said on their own;
 * scoring against the expected word accepted 25 of 27 and rejected other words (rhymes like door / store do pass).
 * So the score decides first and the transcription only when it doubts. Behind W2W_MODULES and only in the English course (404 otherwise).
 * `mistakes=1` = only what failed lately; `test=<id>` = this answer belongs to a stage test (JourneyTest).
 */
class LookController extends Controller
{
    public function __construct(private JourneyService $journey, private JourneyTest $tests) {}

    public function index(Request $request, LookPractice $look)
    {
        $this->gate($request);
        $user = $request->user();
        $round = $look->round($user);

        return $request->boolean('mistakes') ? ['words' => $look->only($user, $this->journey->mistakes($user, PracticeLog::words()))] + $round : $round;
    }

    public function answer(Request $request, Word $word, LookPractice $look, PronunciationService $pron, XpService $xp)
    {
        $this->gate($request);
        abort_unless($look->allows($word), 404);
        $data = $request->validate([
            'skipped' => ['sometimes', 'boolean'],                                  // «No la sé»
            'audio' => ['required_without:skipped', 'file', 'max:1024'],            // 16 kHz mono WAV, a few seconds
            'reaction_ms' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:20000'],
            'speak_ms' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:20000'],
            'test' => ['sometimes', 'nullable', 'string', 'max:64'],
        ]);
        $user = $request->user();
        $test = $this->test($request, 'look', $word->id);
        $info = ['word' => $word->word, 'translation' => $word->translation];

        if ($request->boolean('skipped')) {
            $look->save($user, $word, 'skipped', null, null, null);
            $test('skipped', null);

            return $info + ['result' => 'skipped', 'heard' => '', 'score' => null, 'feedback' => "Es «{$word->word}» ({$word->translation}).", 'xp_gained' => 0];
        }
        abort_unless($request->hasFile('audio'), 422, 'Falta el audio.');
        $wav = $request->file('audio')->get();

        // 1. Does it sound like the expected word? Quick, and far better than transcribing a word said on its own.
        $score = $this->score($pron, $wav, (string) $word->word);
        [$result, $method, $heard] = ['right', 'match', (string) $word->word];
        if ($score === null || $score < (int) config('modules.look.accept_score', 60)) {
            // 2. If not: which word was it? It can be a synonym (home / house) or a miss of the first step.
            $heard = $this->hear($pron, $wav, needed: $score === null);
            if ($heard === '') {
                return $info + ['result' => 'silent', 'heard' => '', 'score' => null, 'feedback' => 'No te oí bien. Dilo otra vez, un poco más alto.', 'xp_gained' => 0];
            }
            [$result, $method] = $look->grade($word, $heard);
            if ($result !== 'right') {
                // Why it was rejected, to tell a real mistake from a bad recording. Never the audio.
                Log::warning('look: wrong answer', ['user' => $user->id, 'word' => $word->word, 'heard' => $heard, 'score' => $score,
                    'reaction_ms' => $data['reaction_ms'] ?? null, 'audio_ms' => intdiv(max(0, strlen($wav) - 44), 32)]);
            }
            // A synonym or another word: the score was measured against the expected one, so it says nothing.
            $score = $result === 'right' && $method === 'match' ? $score : null;
        }
        $look->save($user, $word, $result, $data['reaction_ms'] ?? null, $data['speak_ms'] ?? null, $score);
        $test($result, $data['reaction_ms'] ?? null);

        return $info + [
            'result' => $result,
            'heard' => $heard,
            'score' => $score,
            'feedback' => SpeakReview::feedback('look', $result, $method, (string) $word->word, (string) $word->translation, ''),
            'xp_gained' => $result === 'right' ? $xp->add($user, 'pronunciation') : 0,
        ];
    }

    /** The local transcription. $needed = there was no score either, so without it nothing can be decided (503 / 502). */
    private function hear(PronunciationService $pron, string $wav, bool $needed): string
    {
        abort_if($needed && ! $pron->whisperUp(), 503, 'No te podemos oír ahora. Prueba en un rato.');
        try {
            return mb_substr(trim($pron->whisper($wav, app(CurrentCourse::class)->speechLocale())['text']), 0, 200);
        } catch (Throwable $e) {
            report($e);
            abort(502, 'No te oímos bien. Intenta otra vez.');
        }
    }

    /** GET /api/sentences: a round for the learner's stage of the path. */
    public function sentences(Request $request, SentencePractice $sentences, JourneySuggestions $suggestions, SrsService $srs)
    {
        $this->gate($request);
        $user = $request->user();
        $round = $sentences->round($user, $this->journey->stage($user), $suggestions->acceptedPiece($user, $srs->today($user)));

        return $request->boolean('mistakes') ? ['sentences' => $sentences->only($user, $this->journey->mistakes($user, PracticeLog::sentences()))] + $round : $round;
    }

    /** POST /api/sentences/{key}: the learner says the sentence. */
    public function sentence(Request $request, string $key, SentencePractice $sentences, PronunciationService $pron, XpService $xp)
    {
        $this->gate($request);
        $s = $sentences->get($key);
        abort_unless($s, 404);
        $data = $request->validate([
            'skipped' => ['sometimes', 'boolean'],
            'audio' => ['required_without:skipped', 'file', 'max:1024'],
            'reaction_ms' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:20000'],
            'speak_ms' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:20000'],
            'test' => ['sometimes', 'nullable', 'string', 'max:64'],
        ]);
        $user = $request->user();
        $test = $this->test($request, 'sentences', $key);
        $info = ['text' => $s['text'], 'translation' => $s['es']];
        if ($request->boolean('skipped')) {
            $sentences->save($user, $key, 'skipped', null, null, null, null);
            $test('skipped', null);

            return $info + ['result' => 'skipped', 'missing' => null, 'heard' => '', 'score' => null, 'feedback' => $sentences->feedback($key, 'skipped', null), 'xp_gained' => 0];
        }
        abort_unless($request->hasFile('audio'), 422, 'Falta el audio.');
        $wav = $request->file('audio')->get();
        $down = false;
        $compare = function (string $text) use ($pron, $wav, &$down): ?array {
            // Azure only: the local scorer does not say which word is missing.
            if ($down || ! filled(config('vocab.azure_speech.key'))) {
                return null;
            }
            try {
                return $pron->azureAssess($wav, $text);
            } catch (AzureSpeechUnavailable) {
                $down = true;
            } catch (Throwable $e) {
                report($e);
                $down = true;
            }

            return null;
        };
        [$result, $missing, $score, $heard] = $sentences->judge($key, $compare, fn () => $this->hear($pron, $wav, needed: true));
        if (trim($heard) === '') {
            return $info + ['result' => 'silent', 'missing' => null, 'heard' => '', 'score' => null, 'feedback' => 'No te oí bien. Dilo otra vez, un poco más alto.', 'xp_gained' => 0];
        }
        if ($result !== 'right') {
            Log::warning('sentence: not right', ['user' => $user->id, 'sentence' => $key, 'result' => $result, 'missing' => $missing, 'heard' => $heard, 'score' => $score]);
        }
        $sentences->save($user, $key, $result, $missing, $data['reaction_ms'] ?? null, $data['speak_ms'] ?? null, $score);
        $test($result, $data['reaction_ms'] ?? null);

        return $info + ['result' => $result, 'missing' => $missing, 'heard' => $heard, 'score' => $result === 'right' ? $score : null,
            'feedback' => $sentences->feedback($key, $result, $missing), 'xp_gained' => $result === 'right' ? $xp->add($user, 'pronunciation') : 0];
    }

    private function gate(Request $request): void
    {
        abort_unless($this->journey->enabledFor($request->user()), 404);
    }

    /**
     * What to do with the result when the answer belongs to a stage test (nothing when it does not). The test is checked now,
     * before any speech call. A silent answer is never recorded: it can be said again.
     *
     * @return callable(string, ?int): void
     */
    private function test(Request $request, string $kind, int|string $item): callable
    {
        $id = $request->input('test');
        if (! filled($id)) {
            return fn () => null;
        }
        $id = strtolower($id);
        $this->tests->check($request->user(), $id, $kind, $item);

        return fn (string $result, ?int $reactionMs) => $this->tests->record($id, $item, $result, $reactionMs);
    }

    /** Pronunciation 0-100 against the expected word, or null when it cannot be scored now. */
    private function score(PronunciationService $pron, string $wav, string $word): ?int
    {
        if (! $pron->enabled()) {
            return null;
        }
        try {
            return (int) round($pron->assess($wav, $word)['scores']['pron']);
        } catch (AzureSpeechUnavailable) {
            return null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
