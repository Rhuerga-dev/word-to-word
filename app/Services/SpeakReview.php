<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserWord;
use Illuminate\Support\Facades\DB;

/**
 * Spoken review (docs/plan-modulos.md, F4): the learner answers out loud and only the target word is graded.
 *
 * - say: they see the Spanish and say the English word. Graded with no AI: is the word (or a form of it) there?
 * - look («Mira y dilo», decision 11): they see the word's picture (its emoji) and say the English word. Only for
 *   the curated LookWords list. Graded like say, but close synonyms (dog / puppy) also count as right.
 * - explain: they see the word and explain it or use it in a sentence. The meaning is checked with BrainyTeach's
 *   grader (AI under the speak_review caps in daily_counters; past the caps or if the AI fails, keywords).
 * - Decision 6 (explain only): saying only the Spanish translation is «right» while grading_mode = word, «partly»
 *   after. In say mode the learner already sees the Spanish, so saying it back is «wrong» with a tip (same in look mode).
 * - right → good (hard + tip when the word's pronunciation score is weak), partly → hard, wrong → again.
 * - The grammar of the rest of the sentence never changes the grade.
 */
class SpeakReview
{
    public const MODES = ['say', 'look', 'explain'];

    public const COUNTER = 'speak_review_ai';

    public function __construct(
        private SrsService $srs,
        private BrainyTeach $teach,
        private XpService $xp,
        private LookWords $look,
    ) {}

    /** $uw must be the learner's own introduced word (the controller checks it). $heard is already trimmed, not empty. */
    public function review(User $user, UserWord $uw, string $mode, string $heard, ?int $wordScore = null): array
    {
        $word = $uw->word;
        $target = (string) $word->word;
        $translation = (string) $word->translation;
        $definition = EarService::definition($word);
        $firstLevel = ($user->grading_mode ?? 'word') === 'word';

        $saidWord = self::containsForm($target, $heard);
        $saidSpanish = ! $saidWord && BrainyTeach::saidTranslation($translation, $heard);

        if ($mode === 'say') {
            // No AI. The learner already sees the Spanish, so saying it back is wrong (with a tip to say it in English).
            [$result, $method] = self::gradeSay($target, $translation, $heard);
        } elseif ($mode === 'look') {
            // No AI. The controller already checked the word is in the curated list; its synonyms also count.
            $synonyms = $this->look->accepted((int) $word->course_id, $target, $word->emoji) ?? [];
            [$result, $method] = self::gradeSay($target, $translation, $heard, $synonyms);
        } elseif ($saidSpanish && $firstLevel) {
            // Decision 6 (explain mode only): at the first level the Spanish translation is «right», with no AI.
            [$result, $method] = ['right', 'translation'];
        } elseif ($saidSpanish) {
            // Later levels: the Spanish alone is «partly», but an English explanation next to it can still be right.
            [$result, $method] = $this->gradeMeaning($user, $word, $definition, $translation, $heard);
            $result = $result === 'right' ? 'right' : 'partly';
        } else {
            [$result, $method] = $this->gradeMeaning($user, $word, $definition, $translation, $heard);
            // Free fallback: it can't check a sentence that uses the word, so using it counts as «partly».
            if ($method === 'keywords' && $result === 'wrong' && $saidWord) {
                $result = 'partly';
            }
        }

        $rating = BrainyTeach::GRADES[$result];
        $tip = null;
        $weak = (int) config('modules.speak_review.weak_pronunciation', 70);
        // A synonym is right and «good»: the pronunciation score was measured for the target word, not for what they said.
        $scored = ! in_array($method, ['translation', 'synonym'], true);
        if ($result === 'right' && $scored && $wordScore !== null && $wordScore < $weak) {
            $rating = 'hard';
            $tip = "Bien, pero practica cómo se pronuncia «{$target}»: escúchala y repítela despacio.";
        }
        if ($method === 'translation') {
            $tip = "La próxima vez intenta decirla en inglés: «{$target}».";
        }

        $uw = $this->srs->review($user, $uw, $rating, 'spoken', $result, $scored ? $wordScore : null);
        $gained = $this->xp->add($user, $rating === 'again' ? 'review_again' : 'review');

        return [
            'heard' => $heard,
            'mode' => $mode,
            'result' => $result,
            'rating' => $rating,
            'method' => $method,
            'feedback' => self::feedback($mode, $result, $method, $target, $translation, $definition),
            'tip' => $tip,
            'word_score' => $wordScore,
            'word' => ['id' => $word->id, 'word' => $target, 'translation' => $word->translation, 'definition' => $definition],
            'next_review' => $uw->next_review?->toDateString(),
            'xp_gained' => $gained,
        ];
    }

    /**
     * Say-mode grading, no AI: is the word (or a form of it) in what was heard? Saying the Spanish back is wrong.
     * Also used by the module test (F5) and by look mode, which passes the accepted synonyms (or their forms).
     *
     * @param  list<string>  $synonyms
     * @return array{0: string, 1: string} [right|wrong, match|synonym|translation]
     */
    public static function gradeSay(string $target, string $translation, string $heard, array $synonyms = []): array
    {
        $saidSynonym = fn () => collect($synonyms)->contains(fn ($s) => self::containsForm((string) $s, $heard));

        return match (true) {
            self::containsForm($target, $heard) => ['right', 'match'],
            $saidSynonym() => ['right', 'synonym'],
            BrainyTeach::saidTranslation($translation, $heard) => ['wrong', 'translation'],
            default => ['wrong', 'match'],
        };
    }

    /** @return array{0: string, 1: string} [right|partly|wrong, ai|keywords] */
    private function gradeMeaning(User $user, $word, string $definition, string $translation, string $heard): array
    {
        return $this->teach->grade($user, (string) $word->word, $definition, (string) $word->definition, (string) $word->gloss,
            $translation, $heard, fn (User $u) => $this->takeAiTurn($u));
    }

    /** Reserves one AI check for today if both caps allow it (per learner and for the whole app, user_id 0). */
    public function takeAiTurn(User $user): bool
    {
        $day = BrainyTalk::day();
        $count = fn (int $userId) => (int) DB::table('daily_counters')
            ->where(['user_id' => $userId, 'name' => self::COUNTER, 'day' => $day])->value('count');
        if ($count($user->id) >= (int) config('modules.speak_review.daily_ai')
            || $count(0) >= (int) config('modules.speak_review.global_daily_ai')) {
            return false;
        }
        foreach ([$user->id, 0] as $userId) {
            $key = ['user_id' => $userId, 'name' => self::COUNTER, 'day' => $day];
            DB::table('daily_counters')->insertOrIgnore($key + ['count' => 0, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('daily_counters')->where($key)->update(['count' => DB::raw('count + 1'), 'updated_at' => now()]);
        }

        return true;
    }

    /**
     * Is the word, or a regular form of it, in what was heard? (borrow → borrows, borrowed, borrowing;
     * study → studies, studied; make → making; stop → stopped). Whole words only; phrases match as a whole.
     */
    public static function containsForm(string $word, string $heard): bool
    {
        $norm = fn (string $t) => ' '.trim(preg_replace('/[^\p{L}\']+/u', ' ', str_replace('’', '\'', mb_strtolower($t)))).' ';
        $text = $norm($heard);
        $target = trim($norm($word));
        if ($target === '') {
            return false;
        }
        foreach (self::forms($target) as $form) {
            if (str_contains($text, ' '.$form.' ')) {
                return true;
            }
        }

        return false;
    }

    /** Regular English forms of a word (for a phrase, of its first word: «give up» → «gave up» is not covered). */
    public static function forms(string $word): array
    {
        $parts = explode(' ', $word, 2);
        $head = $parts[0];
        $rest = isset($parts[1]) ? ' '.$parts[1] : '';
        $forms = [$head, $head.'s', $head.'es', $head.'ed', $head.'d', $head.'ing', $head.'\'s'];
        if (preg_match('/[^aeiou]y$/', $head)) {
            $stem = mb_substr($head, 0, -1);
            $forms = array_merge($forms, [$stem.'ies', $stem.'ied']);
        }
        if (str_ends_with($head, 'e') && mb_strlen($head) > 2) {
            $forms[] = mb_substr($head, 0, -1).'ing';
        }
        if (preg_match('/[^aeiou][aeiou]([bdgklmnprt])$/', $head, $m)) {
            $forms = array_merge($forms, [$head.$m[1].'ed', $head.$m[1].'ing']);
        }

        return array_values(array_unique(array_map(fn ($f) => $f.$rest, $forms)));
    }

    /** Short feedback in Spanish (the app's language). */
    public static function feedback(string $mode, string $result, string $method, string $word, string $translation, string $definition): string
    {
        $meaning = rtrim($definition, '.');
        if ($method === 'translation') {
            return match ($result) {
                'right' => "¡Bien! «{$word}» es «{$translation}».",
                'partly' => "Casi: dijiste la traducción. En inglés es «{$word}».",
                default => "Dijiste la palabra en español. En inglés es «{$word}».",
            };
        }
        if ($method === 'synonym') {
            return "¡Bien! También se dice «{$word}».";
        }
        if ($mode === 'say' || $mode === 'look') {
            return $result === 'right'
                ? "¡Bien! Dijiste «{$word}»."
                : "No era esa. La palabra es «{$word}» ({$translation}).";
        }

        return match ($result) {
            'right' => "¡Bien! Sabes qué significa «{$word}».",
            'partly' => "Casi. «{$word}» significa: {$meaning}.",
            default => "No del todo. «{$word}» significa: {$meaning}.",
        };
    }
}
