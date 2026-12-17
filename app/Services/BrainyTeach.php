<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserWord;
use App\Support\CurrentCourse;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * "Teach Brainy a word" (6b): Brainy asks what a word due for review means and the student explains it
 * speaking English. The answer IS the review of that word (FSRS), with the usual review XP (a snack for Brainy).
 *
 * - Only words that are due today (so it can't be farmed) and only in courses that learn English.
 * - Grading: the AI through the panel gateway (right · partly · wrong), capped per student and per day for the
 *   whole app; past the caps, or when the AI fails, a free keyword check against the word's definitions.
 * - right → good, partly → hard, wrong → again. Silence never counts.
 * - Understood words (right/partly) go to Brainy's "taught" list: it uses them when it talks with the student.
 *   That list is part of what Brainy remembers (shown in GET /pet → memory, erased with «Olvidar todo»).
 */
class BrainyTeach
{
    public const GRADES = ['right' => 'good', 'partly' => 'hard', 'wrong' => 'again'];

    public function __construct(
        private SrsService $srs,
        private PetCare $care,
        private XpService $xp,
        private ClaudeService $claude,
    ) {}

    /** Only courses that learn English (the grader and the questions are in English). */
    public function supported(): bool
    {
        return (bool) config('pet.teach.enabled') && app(CurrentCourse::class)->course()->learn === 'en';
    }

    /** Words due today that Brainy can ask about (with a definition). */
    public function dueQuery(User $user)
    {
        return UserWord::with('word')->where('user_id', $user->id)->whereNotNull('introduced_at')
            ->whereDate('next_review', '<=', $this->srs->today($user))
            ->whereHas('word', fn ($q) => $q->where(fn ($q) => $q->whereNotNull('definition')->orWhereNotNull('definition_easy')));
    }

    public function dueCount(User $user): int
    {
        return $this->supported() ? $this->dueQuery($user)->count() : 0;
    }

    /** The next word to ask: oldest due first; words already answered today go last. null = nothing due. */
    public function next(User $user): ?array
    {
        if (! $this->supported()) {
            return null;
        }
        $today = $this->srs->today($user)->toDateString();
        $uw = $this->dueQuery($user)
            ->orderByRaw('CASE WHEN last_reviewed_on IS NOT NULL AND date(last_reviewed_on) = ? THEN 1 ELSE 0 END', [$today])
            ->orderBy('next_review')->orderBy('level')->first();
        if (! $uw) {
            return null;
        }

        return [
            'id' => $uw->word->id,
            'word' => $uw->word->word,
            'question' => self::question($uw->word->word),
            'due' => $this->dueCount($user),
        ];
    }

    /** What Brainy asks (easy English, said out loud). */
    public static function question(string $word): string
    {
        return "What does \"{$word}\" mean? Can you explain it to me in English?";
    }

    /**
     * Grades the student's explanation, counts it as the review of the word and answers as Brainy.
     * $uw must be the student's own, due word (the controller checks it).
     */
    public function answer(User $user, UserWord $uw, string $heard): array
    {
        $word = $uw->word;
        $definition = EarService::definition($word);
        [$result, $method] = $this->grade($user, $word->word, $definition, (string) $word->definition, (string) $word->gloss, (string) $word->translation, $heard);

        $grade = self::GRADES[$result];
        $uw = $this->srs->review($user, $uw, $grade, 'spoken', $result);
        $gained = $this->xp->add($user, $grade === 'again' ? 'review_again' : 'review');
        if ($result !== 'wrong') {
            $this->rememberTaught($user, $word->word);
        }

        return [
            'heard' => $heard,
            'result' => $result,
            'understood' => $result !== 'wrong',
            'grade' => $grade,
            'method' => $method,
            'say' => self::reply($result, $word->word, $definition, (string) $word->example),
            'word' => ['id' => $word->id, 'word' => $word->word, 'definition' => $definition, 'translation' => $word->translation],
            'next_review' => $uw->next_review?->toDateString(),
            'xp_gained' => $gained,
        ];
    }

    /**
     * $aiTurn reserves one AI grading under the caller's own caps (null = Brainy's caps in `pets`).
     *
     * @return array{0: string, 1: string} [right|partly|wrong, ai|keywords]
     */
    public function grade(User $user, string $word, string $definition, string $long, string $gloss, string $translation, string $heard, ?callable $aiTurn = null): array
    {
        if ($this->claude->enabled() && ($aiTurn ? $aiTurn($user) : $this->takeAiTurn($user))) {
            try {
                return [$this->claude->gradeDefinition($word, trim($definition.($long !== '' && $long !== $definition ? " / {$long}" : '')), $heard, $user->cefr_level), 'ai'];
            } catch (Throwable $e) {
                report($e);
            }
        }

        return [self::keywordGrade($word, [$definition, $long, $gloss], $translation, $heard), 'keywords'];
    }

    /** Reserves one AI grading for today if both caps allow it (per student and for the whole app). */
    private function takeAiTurn(User $user): bool
    {
        $day = BrainyTalk::day();
        $row = $this->care->row($user);
        $same = substr((string) ($row->teach_day ?? ''), 0, 10) === $day;
        if (($same ? (int) $row->teach_ai : 0) >= (int) config('pet.teach.daily_ai')
            || (int) DB::table('pets')->where('teach_day', $day)->sum('teach_ai') >= (int) config('pet.teach.global_daily_ai')) {
            return false;
        }
        DB::table('pets')->where('id', $row->id)->update([
            'teach_day' => $day,
            'teach_ai' => $same ? DB::raw('teach_ai + 1') : 1,
            'updated_at' => now(),
        ]);

        return true;
    }

    /** Small, common words that say nothing about a meaning. */
    private const STOP = ['the', 'and', 'for', 'are', 'was', 'were', 'with', 'that', 'this', 'you', 'your', 'have', 'has', 'had',
        'not', 'but', 'from', 'they', 'them', 'their', 'there', 'what', 'when', 'where', 'which', 'who', 'how', 'can', 'will',
        'would', 'could', 'should', 'like', 'mean', 'means', 'meaning', 'word', 'some', 'something', 'someone', 'somebody',
        'thing', 'things', 'very', 'used', 'use', 'uses', 'using', 'about', 'into', 'out', 'its', 'it\'s', 'one', 'when', 'also',
        'make', 'makes', 'do', 'does', 'did', 'get', 'gets', 'is', 'be', 'been', 'being', 'to', 'of', 'in', 'on', 'at', 'a', 'an',
        'or', 'it', 'i', 'me', 'my', 'we', 'he', 'she', 'his', 'her', 'so', 'if', 'than', 'then', 'just', 'know', 'think', 'people',
        'person', 'way', 'kind', 'say', 'said', 'example', 'yes', 'no', 'okay', 'ok', 'um', 'uh', 'well', 'really', 'other', 'more',
        'too', 'all', 'any', 'each', 'own', 'much', 'many'];

    /**
     * Free check when the AI can't be used: shared "meaning" words between the answer and the definitions
     * (compared by their first 5 letters, so leave/leaving match). The word itself doesn't count.
     * 2+ shared → right · 1 shared, or the Spanish translation said → partly · else wrong.
     */
    public static function keywordGrade(string $word, array $definitions, string $translation, string $heard): string
    {
        $stem = fn (string $w) => mb_substr($w, 0, 5);
        $target = $stem(mb_strtolower($word));
        $keys = fn (string $text) => array_values(array_unique(array_filter(array_map($stem, array_filter(
            preg_split('/[^a-z\']+/', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY),
            fn ($w) => mb_strlen($w) >= 3 && ! in_array($w, self::STOP, true),
        )), fn ($s) => $s !== $target)));

        $meaning = $keys(implode(' ', $definitions));
        $said = $keys($heard);
        $shared = count(array_intersect($meaning, $said));
        if ($shared >= 2) {
            return 'right';
        }
        if (self::saidTranslation($translation, $heard)) {
            return 'partly';
        }

        return $shared === 1 ? 'partly' : 'wrong';
    }

    /** Did the answer contain one of the Spanish translations (accents ignored, 3+ letters, whole words)? */
    public static function saidTranslation(string $translation, string $heard): bool
    {
        $plain = fn (string $t) => trim(preg_replace('/[^a-zñ ]+/', ' ', strtr(mb_strtolower($t), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u'])));
        $es = array_filter(array_map($plain, preg_split('/[,;\/]/', $translation) ?: []), fn ($t) => mb_strlen($t) >= 3);
        $answer = ' '.preg_replace('/\s+/', ' ', $plain($heard)).' ';
        foreach ($es as $t) {
            if (str_contains($answer, ' '.$t.' ')) {
                return true;
            }
        }

        return false;
    }

    /** What Brainy says back (easy English). When it understood, it tries the word in the example sentence. */
    public static function reply(string $result, string $word, string $definition, string $example): string
    {
        $try = trim(str_replace('*', '', $example));
        $try = $try !== '' ? " Let me try: {$try}" : '';

        return match ($result) {
            'right' => "Oh, I get it! Thank you!{$try}",
            'partly' => "I think I get it. So \"{$word}\" means: ".rtrim($definition, '.').".{$try}",
            default => "Hmm… I didn't understand. My book says \"{$word}\" means: ".rtrim($definition, '.').'. Can you teach me again next time?',
        };
    }

    /** The words Brainy remembers you taught it (newest first). */
    public function taught(User $user): array
    {
        return self::splitTaught($this->care->row($user)->taught ?? null);
    }

    public static function splitTaught(?string $taught): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $taught) ?: []), fn ($w) => $w !== ''));
    }

    private function rememberTaught(User $user, string $word): void
    {
        $list = array_values(array_filter($this->taught($user), fn ($w) => mb_strtolower($w) !== mb_strtolower($word)));
        array_unshift($list, $word);
        $list = array_slice($list, 0, (int) config('pet.teach.taught_keep', 5));
        DB::table('pets')->where('user_id', $user->id)->update(['taught' => implode("\n", $list), 'updated_at' => now()]);
    }

    /** «Olvidar todo»: Brainy forgets what the student told it and the words they taught it (its learning stays). */
    public function forget(User $user): void
    {
        $this->care->row($user);
        DB::table('pets')->where('user_id', $user->id)->update(['memory' => null, 'taught' => null, 'updated_at' => now()]);
    }
}
