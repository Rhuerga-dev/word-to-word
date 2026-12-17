<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UserWord;
use App\Models\Word;
use App\Services\LookWords;
use App\Services\ModuleService;
use App\Services\PronunciationService;
use App\Services\SpeakReview;
use App\Support\CurrentCourse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * POST /api/words/{word}/speak-review (plan-modulos F4): the spoken review of one of the learner's words.
 * {mode: say|look|explain, heard | audio, word_score?} → result, FSRS rating, feedback, tip and next review.
 * Audio is only transcribed by the local Whisper (never sent to a third party), like «Enséñale una palabra».
 * Behind W2W_MODULES: with modules off it answers 404 and nothing changes.
 */
class SpeakReviewController extends Controller
{
    public function store(Request $request, Word $word, ModuleService $modules, SpeakReview $review, PronunciationService $pron, LookWords $look)
    {
        $user = $request->user();
        abort_unless($modules->enabledFor($user), 404);

        $max = (int) config('modules.speak_review.max_answer_chars', 400);
        $data = $request->validate([
            'mode' => ['required', Rule::in(SpeakReview::MODES)],
            'audio' => ['sometimes', 'file', 'max:2048'],   // ~60 s of 16 kHz mono WAV
            // What the phone's speech recognition heard. Empty = silence.
            'heard' => ['sometimes', 'nullable', 'string', 'max:'.$max],
            // Pronunciation of the word (0-100) if the app already scored it (e.g. POST /words/{word}/pronunciation).
            'word_score' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100'],
        ]);

        // Only the learner's own, introduced word ({word} is already limited to the current course).
        $uw = UserWord::where('user_id', $user->id)->where('word_id', $word->id)->whereNotNull('introduced_at')->first();
        abort_unless($uw, 404, 'Esa palabra no está en tus palabras.');
        $uw->setRelation('word', $word);

        // The meaning check (AI prompt and keywords) is English only.
        abort_if($data['mode'] === 'explain' && app(CurrentCourse::class)->course()->learn !== 'en', 422,
            'Explicar la palabra solo está en el curso de inglés.');

        // «Mira y dilo» (decision 11): only for curated words whose picture clearly shows them.
        abort_if($data['mode'] === 'look' && ! $look->allows((int) $word->course_id, (string) $word->word, $word->emoji), 422,
            'Esta palabra no tiene dibujo para «Mira y dilo».');

        if ($request->hasFile('audio')) {
            abort_unless($pron->whisperUp(), 503, 'No te podemos oír ahora. Repasa con los botones.');
            try {
                $heard = $pron->whisper($request->file('audio')->get(), app(CurrentCourse::class)->speechLocale())['text'];
            } catch (Throwable $e) {
                report($e);
                abort(502, 'No te oímos bien. Intenta otra vez.');
            }
        } else {
            $heard = (string) ($data['heard'] ?? '');
        }
        $heard = trim(mb_substr(preg_replace('/\s+/u', ' ', $heard), 0, $max));
        if ($heard === '') {
            // Nothing heard: it never counts as a review.
            return ['heard' => '', 'silent' => true];
        }

        try {
            return $review->review($user, $uw, $data['mode'], $heard, isset($data['word_score']) ? (int) $data['word_score'] : null);
        } catch (Throwable $e) {
            report($e);
            abort(500, 'No se pudo calificar ahora. Intenta otra vez.');
        }
    }
}
