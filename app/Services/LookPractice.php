<?php

namespace App\Services;

use App\Models\Course;
use App\Models\User;
use App\Models\Word;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * «Mira y dilo» (23-dic-2026): a picture, no text; the learner says the word in English. Measures whether they know
 * it AND how fast it comes out (reaction) and is said (speak).
 *
 * It is practice over the whole curated list (LookWords), also words not studied yet, so it never touches FSRS: the
 * spoken review of studied words is SpeakReview (mode look). Every answer is a row in look_attempts.
 */
class LookPractice
{
    /**
     * What the speech recognition often writes for one of our words said on its own: digits and homophones.
     * They only count in a short answer (up to 3 words), so «I see» in a sentence is not «eye» or «sea».
     */
    public const HEARD_AS = [
        'one' => ['1', 'won'], 'two' => ['2', 'to', 'too'], 'three' => ['3'], 'four' => ['4', 'for'], 'five' => ['5'],
        'six' => ['6'], 'seven' => ['7'], 'eight' => ['8', 'ate'], 'nine' => ['9'], 'ten' => ['10'], 'hundred' => ['100'],
        'eye' => ['i', 'aye'], 'sea' => ['see', 'c'], 'sun' => ['son'], 'flower' => ['flour'], 'bear' => ['bare'],
        'plane' => ['plain'], 'nose' => ['knows'], 'rain' => ['reign', 'rein'], 'write' => ['right'], 'meat' => ['meet'],
        'tea' => ['t', 'tee'], 'mail' => ['male'], 'blue' => ['blew'], 'red' => ['read'], 'road' => ['rode'],
        'wood' => ['would'], 'peace' => ['piece'], 'hi' => ['high'], 'key' => ['quay'], 'wine' => ['whine'],
    ];

    public function __construct(private LookWords $look) {}

    /**
     * Path stage 1: the easiest words, first the ones a beginner points at every day. Only the order of the new ones; all
     * of them are in the curated list.
     */
    public const EASY = ['water', 'coffee', 'house', 'car', 'dog', 'cat', 'bread', 'phone', 'door', 'book', 'bed', 'egg', 'fish', 'chair', 'tree',
        'bird', 'flower', 'train', 'plane', 'horse', 'milk', 'man', 'woman', 'baby', 'boy', 'girl', 'school', 'bus', 'sun', 'moon',
        'hand', 'eye', 'nose', 'mouth', 'ear', 'foot', 'one', 'two', 'three', 'four', 'five', 'shoe', 'shirt', 'hat', 'key', 'window',
        'rain', 'cake', 'rice', 'chicken', 'cheese', 'orange', 'ball', 'bike', 'star', 'red', 'blue', 'green', 'happy', 'sleep'];

    /** The words that can be played: curated, with a picture, course 1. */
    public function words(): Collection
    {
        return Word::where('course_id', LookWords::COURSE_ID)->whereNotNull('emoji')->whereNotNull('translation')
            ->orderBy('rank')->orderBy('id')->get(['id', 'course_id', 'word', 'translation', 'emoji', 'rank'])
            ->filter(fn (Word $w) => $this->look->allows((int) $w->course_id, (string) $w->word, $w->emoji))->values();
    }

    /**
     * One round: first the words that failed or came out slowly last time, then new ones (most used first), then the
     * ones not seen for longest. Never the same picture twice in a round (house / home).
     *
     * @return array{words: list<array>, avg_reaction_ms: ?int, seen: int, total: int, slow_ms: int}
     */
    public function round(User $user): array
    {
        $size = max(1, (int) config('modules.look.round', 10));
        $slow = (int) config('modules.look.slow_ms', 3000);
        $words = $this->words();
        $last = PracticeLog::words()->last($user);
        $easy = array_flip(self::EASY);

        $weak = $words->filter(fn ($w) => ($a = $last->get($w->id)) && ($a->result !== 'right' || (int) $a->reaction_ms > $slow))
            ->sortBy(fn ($w) => $last[$w->id]->id)->take(intdiv($size, 2));
        // New ones: the easiest first, then with a real photo (stable: the most used order stays inside each group).
        $new = $words->reject(fn ($w) => $last->has($w->id))->sortBy(fn ($w) => $easy[mb_strtolower($w->word)] ?? ($this->look->photo($w->word) === null ? 1001 : 1000));
        $old = $words->filter(fn ($w) => $last->has($w->id))->sortBy(fn ($w) => $last[$w->id]->id);
        $round = $weak->concat($new)->concat($old)->unique('id')->unique('emoji')->take($size)->shuffle();

        return [
            'words' => $round->map(fn ($w) => $this->item($w, $last->get($w->id)))->values()->all(),
            'avg_reaction_ms' => $this->average($user),
            'seen' => $words->filter(fn ($w) => $last->has($w->id))->count(),
            'total' => $words->count(),
            'slow_ms' => $slow,
        ];
    }

    /** Only these words, in this order, with the shape of a round (mistakes, stage test). */
    public function only(User $user, array $ids): array
    {
        $words = $this->words()->keyBy('id');
        $last = PracticeLog::words()->last($user);

        return array_values(array_map(fn ($id) => $this->item($words[$id], $last->get($id)), array_filter($ids, fn ($id) => $words->has($id))));
    }

    private function item(Word $w, ?object $last): array
    {
        return [
            'id' => $w->id, 'word' => $w->word, 'translation' => $w->translation, 'picture' => $w->emoji, 'photo' => $this->look->photo($w->word),
            'last_reaction_ms' => $last && $last->result === 'right' && $last->reaction_ms !== null ? (int) $last->reaction_ms : null,
        ];
    }

    /** Mean reaction of the last 30 right answers with a time, or null. */
    public function average(User $user): ?int
    {
        return PracticeLog::words()->average($user);
    }

    public function allows(Word $word): bool
    {
        return (int) $word->course_id === Course::DEFAULT_ID && $this->look->allows((int) $word->course_id, (string) $word->word, $word->emoji);
    }

    /** @return array{0: string, 1: string} [right|wrong, match|synonym|translation] */
    public function grade(Word $word, string $heard): array
    {
        $said = preg_split('/[^\p{L}\p{N}\']+/u', mb_strtolower($heard), -1, PREG_SPLIT_NO_EMPTY);
        $as = self::HEARD_AS[mb_strtolower((string) $word->word)] ?? [];
        if (count($said) <= 3 && array_intersect($said, $as) !== []) {
            return ['right', 'match'];
        }

        return SpeakReview::gradeSay((string) $word->word, (string) $word->translation, $heard,
            $this->look->accepted((int) $word->course_id, (string) $word->word, $word->emoji) ?? []);
    }

    public function save(User $user, Word $word, string $result, ?int $reactionMs, ?int $speakMs, ?int $score): void
    {
        DB::table('look_attempts')->insert(['user_id' => $user->id, 'word_id' => $word->id, 'result' => $result,
            'reaction_ms' => $reactionMs, 'speak_ms' => $speakMs, 'score' => $score, 'created_at' => now()]);
    }
}
