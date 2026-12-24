<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The sentences of the path (docs/plan-camino.md): a picture or a short clip, and the learner says the sentence.
 * Stages 2 and 4 are graded by their parts (SentenceParts). Stage 3, «¿Qué está pasando?», with the rules of this class.
 * All of them without AI. Stage 3: who + is + verb-ing. When only one of the three is missing the answer is «almost», and the
 * learner sees which one. The object («a book») is not required: «He is reading» is good English.
 */
class SentencePractice
{
    /** The stage with clips, and the only one old app builds can show. */
    public const CLIPS = 3;

    /** @var array<int, array<string, array>> stage => key => sentence */
    private array $stages;

    /** @var array<string, array> every sentence by its key */
    private array $list;

    public function __construct()
    {
        $this->stages = [self::CLIPS => require database_path('data/look_sentences.php')] + require database_path('data/journey_sentences.php');
        ksort($this->stages);
        $this->list = array_merge(...array_values($this->stages));
    }

    /** The sentences of a stage ([] when it has none). */
    public function all(int $stage = self::CLIPS): array
    {
        return $this->stages[$stage] ?? [];
    }

    /** The codes that must not be missing in a sentence: what a suggestion like «repite las frases con is» looks for. @return list<string> */
    public function pieces(string $key): array
    {
        $s = $this->list[$key];

        return isset($s['parts']) ? array_keys($s['parts']) : ['subject', 'is', 'ing'];
    }

    public function get(string $key): ?array
    {
        return $this->list[$key] ?? null;
    }

    /**
     * A round for the learner's stage: failed or slow ones first, then new ones (list order = easiest first), then the ones
     * not seen for longest, and at the end a few of the stages already passed.
     * At stage 1 (words) there are no sentences yet: it serves the clips, as before the path. Old app builds only know
     * clips and cannot take the stage test, so they always get this.
     *
     * @param  ?string  $piece  put first the sentences with this piece (an accepted suggestion)
     */
    public function round(User $user, int $stage = 1, ?string $piece = null): array
    {
        $size = max(1, (int) config('modules.sentences.round', 10));
        $last = PracticeLog::sentences()->last($user);
        $main = array_keys($this->all($stage));
        $passed = $stage === 1 ? [] : array_merge(...array_map(fn ($n) => array_keys($this->all($n)), range(1, $stage - 1)));
        if ($main === []) {
            [$main, $passed] = [$passed ?: array_keys($this->all()), []];   // stage 1, or a stage without content yet: review
        }
        if ($piece !== null) {
            $with = array_filter([...$main, ...$passed], fn ($k) => in_array($piece, $this->pieces($k), true));
            $keys = $this->order($with, $last)->concat($this->order($main, $last));
        } else {
            $review = $this->order($passed, $last)->take(min(count($passed), (int) config('journey.review_items', 2)));
            $keys = $this->order($main, $last)->take($size - $review->count())->concat($review);
        }

        return [
            'sentences' => $keys->unique()->take($size)->map(fn ($k) => $this->item($k, $last->get($k)))->values()->all(),
            'avg_reaction_ms' => PracticeLog::sentences()->average($user),
            'slow_ms' => (int) config('modules.sentences.slow_ms', 4000),
        ];
    }

    /** Only these sentences, in this order, with the shape of a round (mistakes, stage test). */
    public function only(User $user, array $keys): array
    {
        $last = PracticeLog::sentences()->last($user);

        return array_map(fn ($k) => $this->item($k, $last->get($k)), array_values(array_filter($keys, fn ($k) => isset($this->list[$k]))));
    }

    private function item(string $key, ?object $last): array
    {
        $s = $this->list[$key];

        return [
            'key' => $key, 'text' => $s['text'], 'translation' => $s['es'], 'clip' => $this->clip($key),
            'last_reaction_ms' => $last && $last->result === 'right' && $last->reaction_ms !== null ? (int) $last->reaction_ms : null,
            // Stages 2 and 4 have no clip: an emoji, maybe a photo, and a cue in Spanish.
            'picture' => $s['picture'] ?? null,
            'photo' => isset($s['photo']) ? app(LookWords::class)->photo($s['photo']) : null,
            'hint' => $s['hint'] ?? null,
        ];
    }

    private function order(array $keys, Collection $last): Collection
    {
        $slow = (int) config('modules.sentences.slow_ms', 4000);
        $keys = collect($keys)->values();
        $weak = $keys->filter(fn ($k) => ($a = $last->get($k)) && ($a->result !== 'right' || (int) $a->reaction_ms > $slow));
        $new = $keys->reject(fn ($k) => $last->has($k));
        $old = $keys->filter(fn ($k) => $last->has($k))->sortBy(fn ($k) => $last[$k]->id);

        return $weak->concat($new)->concat($old)->unique()->values();
    }

    public function clip(string $key): ?string
    {
        $file = "look/clips/{$key}.webp";
        $path = public_path($file);

        return is_file($path) ? rtrim((string) config('app.url'), '/').'/'.$file.'?v='.filemtime($path) : null;
    }

    /**
     * Grades the recording. Measured on 23-dic-2026 with synthetic voices: the transcription «repairs» the learner's
     * mistakes («He sleeping» came back as «He's sleeping»), while comparing with the expected sentence told word by word
     * that «is» was missing in 9 of 9. So the comparison decides and the transcription is only asked when it doubts.
     *
     * @param  callable(string): ?array  $compare  sentence → assessment (scores, words[word, accuracy, error, phonemes]) or null when down
     * @param  callable(): string  $hear  the transcription
     * @return array{0: string, 1: ?string, 2: ?int, 3: string} result, missing, pronunciation, what was understood
     */
    public function judge(string $key, callable $compare, callable $hear): array
    {
        if (isset($this->list[$key]['parts'])) {
            return SentenceParts::judge($this->list[$key], $compare, $hear);
        }
        $text = $this->list[$key]['text'];
        $a = $compare($text);
        if ($a === null) {
            $heard = $hear();

            return [...$this->grade($key, $heard), null, $heard];
        }
        $said = [];
        foreach ($a['words'] ?? [] as $w) {
            $said[mb_strtolower($w['word'])] = ($w['error'] ?? 'None') === 'None' && (int) $w['accuracy'] >= 55;
        }
        $words = self::words($text);
        $at = (int) array_search('is', $words, true);
        $who = $words[$at - 1];
        [$subject, $is, $verb] = [$said[$who] ?? false, $said['is'] ?? false, $said[$words[$at + 1]] ?? false];
        $score = (int) round($a['scores']['pron'] ?? 0);

        if (! $verb) {
            // Another verb («jumping»), the bare verb («run») or something else.
            $heard = $hear();

            return [...$this->grade($key, $heard), null, $heard];
        }
        if ($subject && $is) {
            return ['right', null, $score, $text];
        }
        // «He sleeping»: with a pronoun the comparison already tells it from «He's». «The dog's running» needs a second look.
        $pronoun = in_array($who, ['he', 'she', 'it'], true);
        if ($subject && $pronoun) {
            return ['almost', 'is', $score, implode(' ', array_diff($words, ['is']))];
        }
        $short = preg_replace('/ is /', "'s ", $text, 1);
        if (($b = $compare($short)) !== null && self::contracted($b, $who)) {
            return ['right', null, (int) round($b['scores']['pron'] ?? 0), $short];
        }
        if ($subject) {
            return ['almost', 'is', $score, implode(' ', array_diff($words, ['is']))];
        }
        $heard = $hear();   // «It's running», «A puppy is running»

        return $this->grade($key, $heard)[0] === 'right' ? ['right', null, null, $heard] : ['almost', 'subject', $score, $heard];
    }

    /** Whether «who's» was really said: the name itself and the final s, sound by sound. */
    private static function contracted(array $a, string $who): bool
    {
        foreach ($a['words'] ?? [] as $w) {
            if (str_replace('’', "'", mb_strtolower($w['word'])) === $who."'s") {
                $p = array_column($w['phonemes'] ?? [], 'accuracy');

                return ($w['error'] ?? 'None') === 'None' && count($p) > 1 && array_pop($p) >= 50 && array_sum($p) / count($p) >= 50;
            }
        }

        return false;
    }

    /** From the text alone. @return array{0: string, 1: ?string} [right|almost|wrong, is|ing|subject|null, or a code of SentenceParts] */
    public function grade(string $key, string $heard): array
    {
        $s = $this->list[$key];
        if (isset($s['parts'])) {
            return SentenceParts::grade($s, $heard);
        }
        $w = self::words($heard);
        $verbAt = self::first($w, array_values($s['verb']));
        $baseAt = $verbAt === null ? self::first($w, array_merge(array_keys($s['verb']), array_map(fn ($v) => $v.'s', array_keys($s['verb'])))) : null;
        $at = $verbAt ?? $baseAt;
        if ($at === null) {
            return ['wrong', null];
        }
        $before = array_slice($w, 0, $at);
        $who = self::first($before, $s['subject']) !== null;
        // «is» right before the verb («is slowly running» also counts; «are» does not).
        $is = in_array('is', array_slice($before, -2), true);
        $missing = array_keys(array_filter(['subject' => ! $who, 'is' => ! $is, 'ing' => $verbAt === null]));

        return match (count($missing)) {
            0 => ['right', null],
            1 => ['almost', $missing[0]],
            // «Dog run»: the picture was understood, so it is still almost; the verb is what to fix first.
            2 => $who ? ['almost', 'is'] : ['wrong', null],
            default => ['wrong', null],
        };
    }

    /** Lower case words, contractions opened: «he's» → he is, «the dog's running» → the dog is running. @return list<string> */
    public static function words(string $t): array
    {
        $t = str_replace(['’', '‘'], "'", mb_strtolower($t));
        $t = preg_replace("/\b([a-z]+)'s\b/", '$1 is', $t);

        return preg_split("/[^a-z']+/", $t, -1, PREG_SPLIT_NO_EMPTY);
    }

    private static function first(array $words, array $any): ?int
    {
        foreach ($words as $i => $w) {
            if (in_array($w, $any, true)) {
                return $i;
            }
        }

        return null;
    }

    /** What to tell the learner, in Spanish. */
    public function feedback(string $key, string $result, ?string $missing): string
    {
        $text = $this->list[$key]['text'];

        return match (true) {
            $result === 'right' => '¡Muy bien!',
            $result === 'skipped' => $this->list[$key]['es'],
            isset($this->list[$key]['parts']) => SentenceParts::feedback($this->list[$key], $missing),
            $missing === 'is' => 'Casi. Te faltó «is».',
            $missing === 'ing' => 'Casi. El verbo termina en «-ing».',
            $missing === 'subject' => 'Casi. Di también quién: '.implode(' ', array_slice(explode(' ', rtrim($text, '.')), 0, 2)).'…',
            default => 'No era eso: '.$this->list[$key]['es'],
        };
    }

    public function save(User $user, string $key, string $result, ?string $missing, ?int $reactionMs, ?int $speakMs, ?int $score): void
    {
        DB::table('sentence_attempts')->insert(['user_id' => $user->id, 'sentence' => $key, 'result' => $result, 'missing' => $missing,
            'reaction_ms' => $reactionMs, 'speak_ms' => $speakMs, 'score' => $score, 'created_at' => now()]);
    }
}
