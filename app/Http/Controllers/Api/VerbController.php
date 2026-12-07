<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserWord;
use App\Models\Word;
use App\Services\AzureSpeechUnavailable;
use App\Services\LevelService;
use App\Services\PronunciationService;
use App\Services\SrsService;
use App\Services\XpService;
use App\Support\CoursePack;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * «Verbos irregulares por familias»: the content (config/verbs.php, per course) and the game «¿De qué familia es?».
 *
 * The audio of every form comes from the normal voice endpoint (GET /api/tts): stored audio → Azure → local voice.
 * A right answer gives 'verbs' XP (which also feeds Brainy); a wrong one adds «base - past - participle»
 * to the student's own words, so it comes back in the normal reviews (FSRS).
 */
class VerbController extends Controller
{
    public function __construct(private SrsService $srs) {}

    /** Families with their learn table, plus every verb for the game. */
    public function index(PronunciationService $pron)
    {
        $verbs = collect(self::verbs());

        return [
            'families' => collect(self::families())->map(fn ($f) => $f + [
                'verbs' => $verbs->where('family', $f['id'])->where('learn', true)->values()->all(),
            ])->values()->all(),
            'practice' => $verbs->values()->all(),
            'rounds' => (int) config('verbs.game_rounds', 10),
            'spoken' => $pron->enabled(),
        ];
    }

    /**
     * One answer of the game: the family the student picked and the past, typed («past»), heard by the browser
     * («heard», what it understood) or spoken («audio», scored here with the pronunciation pipeline).
     */
    public function answer(Request $request, PronunciationService $pron, XpService $xp)
    {
        $data = $request->validate([
            'verb' => ['required', 'string', Rule::in(array_column(self::verbs(), 'base'))],
            'family' => ['required', 'integer', 'min:1', 'max:8'],
            'past' => ['nullable', 'string', 'max:40', 'required_without_all:heard,audio'],
            'heard' => ['nullable', 'string', 'max:200'],
            'audio' => ['nullable', 'file', 'max:2048'],
        ]);
        $verb = collect(self::verbs())->firstWhere('base', $data['verb']);
        $accepted = array_merge([$verb['past']], $verb['past_alt']);
        $score = null;

        if ($request->hasFile('audio')) {
            if (! $pron->enabled()) {
                return PronunciationController::scoringUnavailable();
            }
            try {
                $result = $pron->assess($request->file('audio')->get(), $verb['past']);
            } catch (AzureSpeechUnavailable) {
                return PronunciationController::scoringUnavailable();
            } catch (Throwable $e) {
                report($e);
                abort(502, 'No se pudo evaluar el audio ahora. Intenta otra vez.');
            }
            $score = (int) $result['scores']['pron'];
            $omitted = collect($result['words'])->contains(fn ($w) => ($w['error'] ?? '') === 'Omission');
            $pastOk = ! $omitted && $score >= (int) config('verbs.spoken_pass', 60);
        } elseif (filled($data['heard'] ?? null)) {
            $pastOk = count(array_intersect(self::tokens($data['heard']), $accepted)) > 0;
        } else {
            $pastOk = in_array(implode(' ', self::tokens($data['past'])), $accepted, true);
        }

        $familyOk = (int) $data['family'] === $verb['family'];
        $correct = $familyOk && $pastOk;
        $user = $request->user();

        return [
            'correct' => $correct,
            'family_ok' => $familyOk,
            'past_ok' => $pastOk,
            'score' => $score,
            'verb' => $verb,
            'xp_gained' => $correct ? $xp->add($user, 'verbs') : 0,
            'review_added' => $correct ? false : $this->addToReviews($user, $verb),
        ];
    }

    /** The missed verb joins the student's words (like «add my own word»): first review tomorrow. */
    private function addToReviews(User $user, array $verb): bool
    {
        $word = Word::firstOrCreate(['word' => "{$verb['base']} - {$verb['past']} - {$verb['participle']}"], [
            'rank' => 900000, 'source' => LevelService::PERSONAL,
            'translation' => $verb['es'], 'example' => $verb['example'], 'example_es' => $verb['example_es'],
        ]);
        $uw = UserWord::firstOrNew(['user_id' => $user->id, 'word_id' => $word->id]);
        if ($uw->introduced_at) {
            return false;   // already in the reviews: FSRS keeps its own schedule
        }
        $today = $this->srs->today($user);
        $uw->fill(['level' => 0, 'introduced_at' => $today, 'next_review' => $today->addDay()])->save();

        return true;
    }

    /** @return list<string> lower-case words, letters only */
    private static function tokens(?string $text): array
    {
        return array_values(array_filter(preg_split('/\s+/', strtolower(preg_replace("/[^A-Za-z\\s]/", ' ', (string) $text)))));
    }

    /** @return list<array{id:int,name:string,pattern:string,trick:string,dialogue:array}> */
    public static function families(): array
    {
        return array_values((array) CoursePack::get('verbs.families', []));
    }

    /** Every verb with its defaults filled in (learn = true, no alternatives, no trap). */
    public static function verbs(): array
    {
        return array_map(fn ($v) => $v + ['learn' => true, 'past_alt' => [], 'participle_alt' => [], 'trap' => null, 'example_es' => ''],
            array_values((array) CoursePack::get('verbs.verbs', [])));
    }
}
