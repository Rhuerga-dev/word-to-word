<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UserWord;
use App\Models\Word;
use App\Services\AzureSpeechUnavailable;
use App\Services\PronunciationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class PronunciationController extends Controller
{
    /**
     * Dos formas de uso:
     *  - con archivo "audio" (WAV 16 kHz): se califica en el servidor con Azure.
     *  - con "score" (0-100): el navegador ya calificó (modo sin Azure) y solo se guarda.
     * "target" = word | sentence | text
     *  - text: una palabra suelta de la frase (repaso de palabras mal pronunciadas), enviada en "text".
     */
    public function store(Request $request, Word $word, PronunciationService $pron, \App\Services\XpService $xp)
    {
        $data = $request->validate([
            'target' => ['required', 'in:word,sentence,text'],
            // Curso de inglés: solo letras sin acentos (como siempre). Otros cursos: letras de cualquier idioma (á, ñ…).
            'text' => ['required_if:target,text', 'nullable', 'string', 'max:64', app(\App\Support\CurrentCourse::class)->course()->learn === 'en' ? "regex:/^[A-Za-z][A-Za-z'’\\- ]*$/u" : "regex:/^[\\p{L}][\\p{L}'’\\- ]*$/u"],
            'audio' => ['nullable', 'file', 'max:2048'],
            'score' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);

        $reference = match ($data['target']) {
            'word' => $word->word,
            'text' => trim($data['text']),
            default => str_replace('*', '', (string) $word->example),
        };

        if ($request->hasFile('audio')) {
            abort_unless($pron->enabled(), 503, 'La evaluación de pronunciación no está configurada (AZURE_SPEECH_KEY).');
            try {
                $result = $pron->assess($request->file('audio')->get(), $reference);
            } catch (AzureSpeechUnavailable) {
                return self::scoringUnavailable();
            } catch (Throwable $e) {
                report($e);
                abort(502, 'No se pudo evaluar el audio ahora. Intenta otra vez.');
            }
            $score = $result['scores']['pron'];
            $this->logWeakSounds($request->user()->id, $result['words']);
        } else {
            abort_if(! isset($data['score']), 422, 'Envía "audio" o "score".');
            $score = (int) $data['score'];
            $result = null;
        }

        if ($data['target'] === 'word') {
            $uw = UserWord::firstOrNew(['user_id' => $request->user()->id, 'word_id' => $word->id]);
            $uw->last_pron_score = $score;
            $uw->best_pron_score = max((int) $uw->best_pron_score, $score);
            $uw->save();
        }

        $xp->add($request->user(), 'pronunciation');

        return ['reference' => $reference, 'score' => $score, 'assessment' => $result];
    }

    /**
     * Cuando no se te entiende al repetir: qué palabras y qué sonidos fallaron, para darte la técnica.
     * No suma XP. Los sonidos flojos también van al Taller de pronunciación.
     * Sin Azure devuelve available=false y la app usa pistas por la ortografía.
     */
    public function tips(Request $request, PronunciationService $pron)
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:200'],
            'audio' => ['required', 'file', 'max:3072'],
        ]);
        $text = trim(preg_replace('/\s+/', ' ', preg_replace("/[^A-Za-z'’ ]/u", ' ', $data['text'])));
        if ($text === '' || ! $pron->enabled()) {
            return ['available' => false, 'words' => []];
        }

        try {
            $result = $pron->assess($request->file('audio')->get(), $text);
        } catch (AzureSpeechUnavailable) {
            return ['available' => false, 'words' => []];   // expected while Azure is down: no report per request
        } catch (Throwable $e) {
            report($e);

            return ['available' => false, 'words' => []];
        }
        $this->logWeakSounds($request->user()->id, $result['words']);

        $words = collect($result['words'])
            ->filter(fn ($w) => $w['word'] !== '' && ($w['accuracy'] < 70 || in_array($w['error'], ['Mispronunciation', 'Omission'], true)))
            ->sortBy('accuracy')
            ->take(3)
            ->map(fn ($w) => [
                'word' => $w['word'],
                'accuracy' => $w['accuracy'],
                'error' => $w['error'],
                // Los sonidos de esa palabra que salieron flojos, del peor al mejor.
                'phonemes' => collect($w['phonemes'])->filter(fn ($p) => $p['phoneme'] !== '' && $p['accuracy'] < 60)
                    ->sortBy('accuracy')->pluck('phoneme')->unique()->values()->all(),
            ])->values()->all();

        return ['available' => true, 'score' => $result['scores']['pron'], 'words' => $words];
    }

    /** Guarda los sonidos con puntaje bajo para ver cuáles te cuestan. */
    private function logWeakSounds(int $userId, array $words): void
    {
        foreach ($words as $w) {
            foreach ($w['phonemes'] as $p) {
                if ($p['phoneme'] === '' || $p['accuracy'] >= 60) {
                    continue;
                }
                DB::table('phoneme_errors')->updateOrInsert(
                    ['user_id' => $userId, 'phoneme' => $p['phoneme']],
                    ['last_word' => $w['word'], 'updated_at' => now(), 'created_at' => now()]
                );
                DB::table('phoneme_errors')
                    ->where(['user_id' => $userId, 'phoneme' => $p['phoneme']])
                    ->increment('count');
            }
        }
    }

    /**
     * Pronunciation scoring is Azure only. While Azure is down: a friendly message (not a 502) that every client
     * already shows; the app's word drill and shadowing move on by themselves.
     */
    public static function scoringUnavailable()
    {
        return response()->json([
            'message' => 'La evaluación de pronunciación no está disponible ahora mismo. Puedes seguir con el ejercicio.',
            'available' => false,
        ], 503, ['Retry-After' => '60']);
    }
}
