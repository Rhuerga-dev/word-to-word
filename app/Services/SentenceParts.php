<?php

namespace App\Services;

use Throwable;

/**
 * Grades a sentence by its parts (path stages 2 and 4, database/data/journey_sentences.php): every sentence says what must
 * not be missing, and the learner is told the ONE thing to fix. Rules only, no AI. Stage 3 (who + is + -ing) keeps its own
 * rules in SentencePractice.
 *
 * Codes of a part, saved in sentence_attempts.missing (8 letters at most):
 *   subject · this · my · am · is · are · article · in/at/to/on · verb · s (third person) · dont · doesnt · key (what the
 *   picture shows: without it the answer is wrong, not almost).
 * And two that are not parts, for something that should not be there: no-s («I drinks») and no-be («I am drink»).
 */
class SentenceParts
{
    /** When several are missing, which one is told first: the grammar of the stage before the small words. */
    private const ORDER = ['dont', 'doesnt', 'am', 'is', 'are', 'no-be', 'verb', 's', 'no-s', 'this', 'my', 'article', 'in', 'at', 'to', 'on', 'subject'];

    private const BE = ['am', 'is', 'are', 'was', 'were'];

    /** Short words said without stress: a low score is normal, only leaving them out counts. */
    private const WEAK = ['article', 'in', 'at', 'to', 'on'];

    /** The final sound of «works» or «I'm» was really said from this score (measured for «the dog's» on 23-dic-2026). */
    private const FINAL = 50;

    /**
     * The -s of the third person, measured with two voices on 23-dic-2026: said = 81 or more (but «eats», whose t-s are
     * hard to score), left out = 55 or less. Below this the transcription decides: it never added an -s that was not said.
     */
    private const FINAL_S = 65;

    /** Lower case words with the contractions opened: «I'm» → i am, «doesn't» → does not. @return list<string> */
    public static function words(string $text): array
    {
        $t = str_replace(['’', '‘'], "'", mb_strtolower($text));
        $t = preg_replace(["/\bcan't\b/", "/\bwon't\b/", "/\bdon'?t\b/", "/\bdoesn'?t\b/", "/n't\b/"], ['can not', 'will not', 'do not', 'does not', ' not'], $t);
        $t = preg_replace(["/\bi'?m\b/", "/\b(you|we|they)'re\b/", "/\b(i|you|we|they)'ve\b/", "/\b([a-z]+)'s\b/"], ['i am', '$1 are', '$1 have', '$1 is'], $t);

        return preg_split("/[^a-z']+/", $t, -1, PREG_SPLIT_NO_EMPTY);
    }

    /** From the text alone. @return array{0: string, 1: ?string} [right|almost|wrong, code|null] */
    public static function grade(array $s, string $heard): array
    {
        $said = self::words($heard);
        $found = self::match(array_map('array_values', $s['parts']), $said);
        $missing = array_values(array_diff(array_keys($s['parts']), $found));
        $negative = isset($s['parts']['dont']) || isset($s['parts']['doesnt']);

        // Without what the picture shows, or saying the opposite, it is another sentence.
        if (in_array('key', $missing, true) || (! $negative && array_intersect(['not', 'never', 'no'], $said) !== [])) {
            return ['wrong', null];
        }
        $verbs = $s['parts']['verb'] ?? $s['parts']['s'] ?? [];
        $extraBe = $verbs !== [] && array_intersect(self::BE, $said) !== []
            && self::has($said, [...array_values($verbs), ...array_filter(array_keys($verbs), 'is_string')]);
        if ($missing === [] && ! $extraBe) {
            return ['right', null];
        }
        // Less than half of it («Car» for «This is my car»): not a small slip.
        if (count($found) * 2 < count($s['parts'])) {
            return ['wrong', null];
        }

        return ['almost', self::first([...array_map(fn ($c) => self::code($s, $c, $said), $missing), ...($extraBe ? ['no-be'] : [])])];
    }

    /**
     * Grades the recording, in the order measured for stage 3 (see SentencePractice::judge): the comparison word by word
     * decides, because the transcription repairs the grammar; the transcription only settles what the comparison cannot
     * know (another way to say who, another verb, a different sentence).
     *
     * @param  callable(string): ?array  $compare
     * @param  callable(): string  $hear
     * @return array{0: string, 1: ?string, 2: ?int, 3: string} result, missing, pronunciation, what was understood
     */
    public static function judge(array $s, callable $compare, callable $hear): array
    {
        $byText = function () use ($s, $hear) {
            $heard = $hear();

            return [...self::grade($s, $heard), null, $heard];
        };
        $a = $compare($s['text']);
        if ($a === null) {
            return $byText();
        }
        $score = (int) round($a['scores']['pron'] ?? 0);
        [$heardWords, $inserted] = [[], []];
        foreach ($a['words'] ?? [] as $w) {
            $name = self::plain($w['word']);
            if (($w['error'] ?? 'None') === 'Insertion') {
                $inserted = [...$inserted, ...self::words($name)];
            } else {
                $heardWords[$name] = $w;
            }
        }
        $tokens = self::tokens($s);
        $missing = array_keys(array_filter($tokens, fn ($t, $code) => ! self::said($t, $code, $heardWords), ARRAY_FILTER_USE_BOTH));

        // Third person: the base form scores well, so what tells «works» from «work» is its last sound.
        if (isset($tokens['s'])) {
            $sounds = array_column($heardWords[$tokens['s'][0]]['phonemes'] ?? [], 'accuracy');
            $last = count($sounds) > 1 ? array_pop($sounds) : null;
            if ($last !== null && $last < self::FINAL_S && array_sum($sounds) / count($sounds) >= self::FINAL
                && ($heardWords[$tokens['s'][0]]['error'] ?? 'None') !== 'Omission') {
                $missing = array_values(array_diff($missing, ['s']));
                $noS = ! self::heardWord($hear, $tokens['s'][0]);
            }
        }
        // Another verb, another sentence, a negation or another accepted form («her book»): only the transcription can tell.
        $other = array_merge([], ...array_map(fn ($c) => self::words(implode(' ', $s['parts'][$c])), $missing));
        if (array_intersect(['key', 'verb', 's', 'dont', 'doesnt'], $missing) !== [] || array_intersect(['not', ...$other], $inserted) !== []) {
            return $byText();
        }
        // «Car is red»: only «the» was left out.
        if (in_array('subject', $missing, true) && $tokens['subject'][0] === 'the' && ($heardWords['the']['error'] ?? 'Omission') === 'Omission'
            && self::said([end($tokens['subject'])], 'subject', $heardWords)) {
            $missing = [...array_diff($missing, ['subject']), 'article'];
        }
        if (isset($s['parts']['verb']) || isset($s['parts']['s'])) {
            $extraBe = array_intersect(self::BE, $inserted) !== [];
        }

        $be = array_values(array_intersect(['am', 'is', 'are'], $missing));
        $who = isset($tokens['subject']) ? 'subject' : 'this';
        $noWho = in_array($who, $missing, true);
        // «He sleeping»: with he / she / it the comparison already tells it from «He's» (then «he» is what scores low).
        $sure = $be === ['is'] && in_array(end($tokens[$who]), ['he', 'she', 'it', 'this'], true) && ! $noWho;
        if (($be !== [] || $noWho) && ! $sure && ($short = self::short($s)) !== null && ($b = $compare($short[0])) !== null
            && self::contracted($b, $short[1])) {
            $missing = array_values(array_diff($missing, [...$be, $who]));
            $score = (int) round($b['scores']['pron'] ?? 0);
            $noWho = false;
        }
        $rest = [...array_diff($missing, [$who, 'am', 'is', 'are']), ...(($noS ?? false) ? ['s'] : []), ...(($extraBe ?? false) ? ['no-be'] : [])];
        if ($noWho) {
            // «The woman is happy», «It's my car»: another good way to say who.
            $heard = $hear();
            [$result, $code] = self::grade($s, $heard);
            if ($result === 'right') {
                return $rest === [] ? ['right', null, null, $heard] : ['almost', self::first($rest), null, $heard];
            }

            // What the picture shows was heard, so it is never a wrong sentence here.
            return ['almost', $code ?? self::first($missing), null, $heard];
        }
        $all = [...array_intersect($missing, ['am', 'is', 'are']), ...$rest];
        if ($all === []) {
            return ['right', null, $score, $s['text']];
        }

        return ['almost', self::first($all), $score, self::without($s, $tokens, $all)];
    }

    /** What to fix, in Spanish. */
    public static function feedback(array $s, ?string $code): string
    {
        $form = fn (string $c) => (string) (array_values($s['parts'][$c] ?? [])[0] ?? '');
        $who = ucfirst($form('subject'));

        return match ($code) {
            null, 'key' => 'No era eso: '.$s['es'],
            'subject' => "Casi. Di también quién o qué: «{$who}…».",
            'this' => 'Casi. Empieza con «This is…».',
            'dont' => "Casi. Aquí va «don't».",
            'doesnt' => "Casi. Con «{$who}» se dice «doesn't».",
            'verb' => 'Casi. Aquí el verbo es «'.($form('verb') ?: $form('s')).'».',
            's' => "Casi. Con «{$who}» el verbo lleva -s: «{$form('s')}».",
            'no-s' => "Casi. Aquí el verbo va sin -s: «{$form('verb')}».",
            'no-be' => 'Casi. Aquí sobra «am», «is» o «are».',
            'article' => 'Casi. Te faltó «'.($form('article') ?: 'the').'».',
            default => 'Casi. Te faltó «'.($form($code) ?: $code).'».',
        };
    }

    // ---------- helpers ----------

    /**
     * The parts found in what was said, in order, as many as possible.
     *
     * @param  array<string, list<string>>  $parts
     * @param  list<string>  $said
     * @return list<string> codes
     */
    private static function match(array $parts, array $said): array
    {
        if ($parts === [] || $said === []) {
            return [];
        }
        $code = array_key_first($parts);
        $rest = array_slice($parts, 1, null, true);
        $best = self::match($rest, $said);   // without this part
        foreach ($parts[$code] as $form) {
            $f = explode(' ', $form);
            for ($i = 0; $i + count($f) <= count($said); $i++) {
                if (array_slice($said, $i, count($f)) === $f) {
                    $with = [$code, ...self::match($rest, array_slice($said, $i + count($f)))];
                    $best = count($with) > count($best) ? $with : $best;
                    break;   // the first place leaves the most room for the others
                }
            }
        }

        return $best;
    }

    /** What exactly is wrong with a missing part, given the words that were said. */
    private static function code(array $s, string $code, array $said): string
    {
        if ($code === 's') {
            $bases = array_filter(array_keys($s['parts']['s']), 'is_string');

            return self::has($said, [...$bases, ...array_map(self::ing(...), $bases)]) ? 's' : 'verb';
        }
        if ($code === 'verb') {
            return self::has($said, array_map(self::third(...), $s['parts']['verb'])) ? 'no-s' : 'verb';
        }
        // «Car is red»: who it is about is there, «the» is not.
        if ($code === 'subject' && str_starts_with($s['parts']['subject'][0], 'the ')) {
            return self::has($said, [substr($s['parts']['subject'][0], 4)]) ? 'article' : 'subject';
        }

        return $code;
    }

    private static function third(string $verb): string
    {
        [$head, $tail] = [strtok($verb, ' '), strstr($verb, ' ') ?: ''];

        return $verb === 'have' ? 'has' : $head.(preg_match('/(ch|sh|s|x)$/', $head) ? 'es' : 's').$tail;
    }

    private static function ing(string $verb): string
    {
        return (str_ends_with($verb, 'e') ? substr($verb, 0, -1) : $verb).'ing';
    }

    /** @param  list<string>  $forms  words or phrases */
    private static function has(array $said, array $forms): bool
    {
        $text = ' '.implode(' ', $said).' ';
        foreach ($forms as $f) {
            if (str_contains($text, " {$f} ")) {
                return true;
            }
        }

        return false;
    }

    private static function first(array $codes): ?string
    {
        foreach (self::ORDER as $c) {
            if (in_array($c, $codes, true)) {
                return $c;
            }
        }

        return $codes[0] ?? null;
    }

    private static function plain(string $word): string
    {
        return trim(str_replace('’', "'", mb_strtolower($word)), " .,!?'");
    }

    /** Which written words of the sentence are each part: «I don't work» → subject [i], dont [don't], verb [work]. @return array<string, list<string>> */
    private static function tokens(array $s): array
    {
        $written = array_map(self::plain(...), explode(' ', $s['text']));
        $out = [];
        $i = 0;
        foreach ($s['parts'] as $code => $forms) {
            $left = count(explode(' ', array_values($forms)[0]));
            while ($left > 0 && isset($written[$i])) {
                $left -= count(self::words($written[$i]));
                $out[$code][] = $written[$i++];
            }
        }

        return $out;
    }

    /** @param  list<string>  $tokens */
    private static function said(array $tokens, string $code, array $heard): bool
    {
        foreach ($tokens as $t) {
            $w = $heard[$t] ?? null;
            if ($w === null || ($w['error'] ?? 'None') === 'Omission') {
                return false;
            }
            if (in_array($code, self::WEAK, true) ? (int) $w['accuracy'] === 0 : (($w['error'] ?? 'None') !== 'None' || (int) $w['accuracy'] < 55)) {
                return false;
            }
        }

        return true;
    }

    /** The short form and its contracted word: «I'm tired.», i'm. Null when there is none («This is», or no am / is / are). @return array{0: string, 1: string}|null */
    private static function short(array $s): ?array
    {
        foreach (['am' => "'m", 'is' => "'s", 'are' => "'re"] as $be => $end) {
            if (isset($s['parts'][$be], $s['parts']['subject'])) {
                $short = preg_replace("/ {$be} /", $end.' ', $s['text'], 1);

                return [$short, self::plain(explode($end, $short)[0]).$end];
            }
        }

        return null;
    }

    /** Whether the contraction was really said: the word itself and its last sound. */
    private static function contracted(array $a, string $word): bool
    {
        $word = last(explode(' ', $word));   // «the car's» → car's
        foreach ($a['words'] ?? [] as $w) {
            if (self::plain($w['word']) === $word) {
                $p = array_column($w['phonemes'] ?? [], 'accuracy');

                return ($w['error'] ?? 'None') === 'None' && count($p) > 1 && array_pop($p) >= self::FINAL && array_sum($p) / count($p) >= self::FINAL;
            }
        }

        return false;
    }

    /** Without a transcription there is no proof that it was said. */
    private static function heardWord(callable $hear, string $word): bool
    {
        try {
            return in_array($word, self::words($hear()), true);
        } catch (Throwable) {
            return false;
        }
    }

    /** What was understood when something was left out: the sentence without it. */
    private static function without(array $s, array $tokens, array $codes): string
    {
        $out = [];
        foreach ($tokens as $code => $words) {
            if ($code === 's' && in_array('s', $codes, true)) {
                $out[] = (string) array_key_first($s['parts']['s']);
            } elseif (! in_array($code, $codes, true)) {
                $out = [...$out, ...($code === 'subject' && in_array('article', $codes, true) && $words[0] === 'the' ? array_slice($words, 1) : $words)];
            }
        }

        return implode(' ', $out);
    }
}
