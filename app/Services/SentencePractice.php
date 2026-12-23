<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Path stage 3, «¿Qué está pasando?» (docs/plan-camino.md): a short clip, and the learner says what is happening.
 * Graded with rules, no AI: who + is + verb-ing. When only one of the three is missing the answer is «almost», and the
 * learner sees which one. The object («a book») is not required: «He is reading» is good English.
 */
class SentencePractice
{
    /** @var array<string, array{text: string, es: string, subject: list<string>, verb: array<string, string>}> */
    private array $list;

    public function __construct(?array $list = null)
    {
        $this->list = $list ?? require database_path('data/look_sentences.php');
    }

    public function all(): array
    {
        return $this->list;
    }

    public function get(string $key): ?array
    {
        return $this->list[$key] ?? null;
    }

    /** Failed or slow ones first, then new ones (list order = easiest first), then the ones not seen for longest. */
    public function round(User $user): array
    {
        $slow = (int) config('modules.sentences.slow_ms', 4000);
        $last = DB::table('sentence_attempts')->where('user_id', $user->id)
            ->whereIn('id', DB::table('sentence_attempts')->where('user_id', $user->id)->groupBy('sentence')->selectRaw('max(id)'))
            ->get()->keyBy('sentence');
        $keys = collect(array_keys($this->list));
        $weak = $keys->filter(fn ($k) => ($a = $last->get($k)) && ($a->result !== 'right' || (int) $a->reaction_ms > $slow));
        $new = $keys->reject(fn ($k) => $last->has($k));
        $old = $keys->filter(fn ($k) => $last->has($k))->sortBy(fn ($k) => $last[$k]->id);
        $ms = DB::table('sentence_attempts')->where('user_id', $user->id)->where('result', 'right')->whereNotNull('reaction_ms')
            ->orderByDesc('id')->limit(30)->pluck('reaction_ms');

        return [
            'sentences' => $weak->concat($new)->concat($old)->unique()->take(max(1, (int) config('modules.sentences.round', 10)))->map(fn ($k) => [
                'key' => $k, 'text' => $this->list[$k]['text'], 'translation' => $this->list[$k]['es'], 'clip' => $this->clip($k),
                'last_reaction_ms' => ($a = $last->get($k)) && $a->result === 'right' && $a->reaction_ms !== null ? (int) $a->reaction_ms : null,
            ])->values()->all(),
            'avg_reaction_ms' => $ms->isEmpty() ? null : (int) round($ms->avg()),
            'slow_ms' => $slow,
        ];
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

    /** From the text alone. @return array{0: string, 1: ?string} [right|almost|wrong, is|ing|subject|null] */
    public function grade(string $key, string $heard): array
    {
        $s = $this->list[$key];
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
