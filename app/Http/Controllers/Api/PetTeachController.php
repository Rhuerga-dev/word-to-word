<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UserWord;
use App\Models\Word;
use App\Services\BrainyTeach;
use App\Services\PetService;
use App\Services\PronunciationService;
use App\Services\SrsService;
use App\Support\CurrentCourse;
use Illuminate\Http\Request;
use Throwable;

/**
 * "Teach Brainy a word" (6b). Always the logged-in student's words and pet.
 *  GET    /pet/teach  → the next word Brainy asks about ({word: null} when nothing is due).
 *  POST   /pet/teach  {word_id, audio | text} → graded answer (an FSRS review) and Brainy's reply.
 *  DELETE /pet/memory → «Olvidar todo»: Brainy forgets what you told it and the words you taught it.
 * The audio is only transcribed by the local Whisper: it is never sent to a third party.
 */
class PetTeachController extends Controller
{
    public function show(Request $request, BrainyTeach $teach)
    {
        abort_unless($teach->supported(), 404, 'Enseñarle palabras a Brainy solo está en el curso de inglés.');

        return ['word' => $teach->next($request->user())];
    }

    public function answer(Request $request, BrainyTeach $teach, PronunciationService $pron, PetService $pet)
    {
        abort_unless($teach->supported(), 404, 'Enseñarle palabras a Brainy solo está en el curso de inglés.');
        $data = $request->validate([
            'word_id' => ['required', 'integer'],
            'audio' => ['sometimes', 'file', 'max:2048'],   // ~60 s of 16 kHz mono WAV
            // Text = what the browser's speech recognition heard (web without server speech). Empty = silence.
            'text' => ['sometimes', 'nullable', 'string', 'max:'.(int) config('pet.teach.max_answer_chars')],
        ]);
        $user = $request->user();

        // Only the student's own word, and only when it is due today (one review per due word: no farming).
        $word = Word::find($data['word_id']);
        $uw = $word ? UserWord::where('user_id', $user->id)->where('word_id', $word->id)->whereNotNull('introduced_at')->first() : null;
        abort_unless($uw, 404, 'Esa palabra no está en tus palabras.');
        abort_if($uw->next_review && $uw->next_review->toDateString() > app(SrsService::class)->today($user)->toDateString(),
            422, 'Esa palabra ya está repasada. Brainy te pregunta otra.');
        $uw->setRelation('word', $word);

        if ($request->hasFile('audio')) {
            abort_unless($pron->whisperUp(), 503, 'Brainy no puede oírte ahora. Inténtalo más tarde.');
            try {
                $heard = $pron->whisper($request->file('audio')->get(), app(CurrentCourse::class)->speechLocale())['text'];
            } catch (Throwable $e) {
                report($e);
                abort(502, 'Brainy no te oyó bien. Intenta otra vez.');
            }
        } else {
            $heard = (string) ($data['text'] ?? '');
        }
        $heard = trim(mb_substr(preg_replace('/\s+/u', ' ', $heard), 0, (int) config('pet.teach.max_answer_chars')));
        if ($heard === '') {
            // Nothing heard: it never counts as a review.
            return ['heard' => '', 'silent' => true];
        }

        return $teach->answer($user, $uw, $heard) + ['next' => $teach->next($user), 'pet' => $pet->state($user)];
    }

    public function forget(Request $request, BrainyTeach $teach, PetService $pet)
    {
        $teach->forget($request->user());

        return $pet->state($request->user());
    }
}
