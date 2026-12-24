<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a learner did with the words (look_attempts) or the sentences (sentence_attempts) of the path. Read only.
 * An item is a word id or a sentence key.
 */
class PracticeLog
{
    private function __construct(private string $table, private string $item) {}

    public static function words(): self
    {
        return new self('look_attempts', 'word_id');
    }

    public static function sentences(): self
    {
        return new self('sentence_attempts', 'sentence');
    }

    public function rows(User $user): Builder
    {
        return DB::table($this->table)->where('user_id', $user->id);
    }

    /** The last attempt of each item (before a moment), by item. @return Collection<int|string, object> */
    public function last(User $user, ?CarbonImmutable $before = null): Collection
    {
        $ids = $this->rows($user)->when($before, fn ($q) => $q->where('created_at', '<', $before))->groupBy($this->item)->selectRaw('max(id)');

        return DB::table($this->table)->whereIn('id', $ids)->get()->keyBy($this->item);
    }

    /** Mean reaction of the last 30 right answers with a time, or null. */
    public function average(User $user): ?int
    {
        $ms = $this->rows($user)->where('result', 'right')->whereNotNull('reaction_ms')->orderByDesc('id')->limit(30)->pluck('reaction_ms');

        return $ms->isEmpty() ? null : (int) round($ms->avg());
    }

    /** Items said right at least once, ever: it can only grow. @return list<int|string> */
    public function everRight(User $user): array
    {
        return $this->rows($user)->where('result', 'right')->distinct()->pluck($this->item)->all();
    }

    /** Items answered since a moment, right or not. @return list<int|string> */
    public function since(User $user, CarbonImmutable $from): array
    {
        return $this->rows($user)->where('created_at', '>=', $from)->distinct()->pluck($this->item)->all();
    }

    /**
     * Items whose last answer before $day was not right, in the last days: what «Lo que fallaste» asks for that day. It does
     * not change during the day, so the step cannot grow while the learner practises. Most failed first.
     *
     * @return list<int|string>
     */
    public function failedBefore(User $user, CarbonImmutable $day): array
    {
        return $this->mostFailed($user, $this->last($user, $day), $day);
    }

    /** Items whose last answer, also today, was not right. Most failed first. @return list<int|string> */
    public function failedNow(User $user, CarbonImmutable $day): array
    {
        return $this->mostFailed($user, $this->last($user), $day);
    }

    private function mostFailed(User $user, Collection $last, CarbonImmutable $day): array
    {
        $from = $day->subDays((int) config('journey.mistake_days', 14));
        $failed = $last->filter(fn ($a) => $a->result !== 'right' && CarbonImmutable::parse($a->created_at) >= $from);
        $times = $this->rows($user)->where('result', '!=', 'right')->where('created_at', '>=', $from)
            ->groupBy($this->item)->selectRaw("{$this->item} as item, count(*) as n")->pluck('n', 'item');

        return $failed->sortBy([fn ($a, $b) => ($times[$b->{$this->item}] ?? 0) <=> ($times[$a->{$this->item}] ?? 0), fn ($a, $b) => $a->id <=> $b->id])
            ->pluck($this->item)->values()->all();
    }
}
