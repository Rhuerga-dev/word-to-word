<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Adaptive pace (docs/plan-modulos.md, phase F6): once a week, daily_new may go up or down by one step.
 *
 * Only for learners who see modules (ModuleService::enabledFor), have automatic pace on (daily_new_auto)
 * and were already carried over into modules (so their daily_new is the module-era value).
 *
 * Rules (thresholds in config/pace.php), over the last `window_days` complete days of review_logs,
 * counting only reviews of new or young words (introduced at most `young_days` ago):
 * - fewer than `min_reviews` reviews                     → no change (too little data);
 * - success < `down_accuracy` or due reviews > backlog   → −step;
 * - success ≥ `up_accuracy` and studied ≥ `up_min_days`  → +step;
 * - otherwise                                            → no change.
 * daily_new always stays between `min` and `max`. Every change writes a pace_changes row.
 */
class PaceService
{
    public const REASON_UP = 'weekly_up';

    public const REASON_LOW_ACCURACY = 'weekly_low_accuracy';

    public const REASON_BACKLOG = 'weekly_backlog';

    public const REASON_USER = 'user';

    public function __construct(private ModuleService $modules, private SrsService $srs) {}

    public function min(): int
    {
        return (int) config('pace.min', 5);
    }

    public function max(): int
    {
        return (int) config('pace.max', 40);
    }

    public function clamp(int $daily): int
    {
        return max($this->min(), min($this->max(), $daily));
    }

    /** Is this learner's pace adjusted automatically every week? */
    public function eligible(User $user): bool
    {
        return $this->modules->enabledFor($user)
            && (bool) $user->daily_new_auto
            && DB::table('pace_changes')->where('user_id', $user->id)->where('reason', 'carry_over')->exists();
    }

    /**
     * What the weekly rule says for this learner, without writing anything.
     *
     * @return array{eligible: bool, skip: ?string, reviews: int, accuracy: ?float, days: int, backlog: int,
     *               from: int, to: int, reason: ?string}
     */
    public function evaluate(User $user): array
    {
        $from = (int) $user->daily_new;
        $out = ['eligible' => false, 'skip' => null, 'reviews' => 0, 'accuracy' => null, 'days' => 0, 'backlog' => 0,
            'from' => $from, 'to' => $from, 'reason' => null];

        if (! $this->eligible($user)) {
            return ['skip' => 'not_eligible'] + $out;
        }
        $out['eligible'] = true;

        $since = DB::table('pace_changes')->where('user_id', $user->id)->where('reason', 'like', 'weekly%')
            ->where('created_at', '>', now()->subDays((int) config('pace.min_days_between', 6)))->exists();
        if ($since) {
            return ['skip' => 'recent_change'] + $out;
        }

        $today = $this->srs->today($user);
        $start = $today->subDays((int) config('pace.window_days', 7))->toDateString();
        $youngFrom = $today->subDays((int) config('pace.young_days', 30))->toDateString();

        $logs = DB::table('review_logs')
            ->join('user_words', fn ($j) => $j->on('user_words.word_id', '=', 'review_logs.word_id')
                ->where('user_words.user_id', '=', $user->id))
            ->where('review_logs.user_id', $user->id)
            ->where('review_logs.reviewed_on', '>=', $start)
            ->where('review_logs.reviewed_on', '<', $today->toDateString())
            ->where('user_words.introduced_at', '>=', $youngFrom);

        $reviews = (clone $logs)->count();
        $success = (clone $logs)->whereIn('review_logs.grade', (array) config('pace.success_grades', ['hard', 'good', 'easy']))->count();
        $days = (clone $logs)->distinct()->count('review_logs.reviewed_on');
        $backlog = DB::table('user_words')->where('user_id', $user->id)->whereNotNull('introduced_at')
            ->whereDate('next_review', '<=', $today)->count();

        $accuracy = $reviews > 0 ? round($success / $reviews, 3) : null;
        $out = ['reviews' => $reviews, 'accuracy' => $accuracy, 'days' => $days, 'backlog' => $backlog] + $out;

        if ($reviews < (int) config('pace.min_reviews', 20)) {
            return ['skip' => 'too_little_data'] + $out;
        }

        $step = (int) config('pace.step', 5);
        $reason = null;
        $to = $from;
        if ($accuracy < (float) config('pace.down_accuracy', 0.70)) {
            [$to, $reason] = [$from - $step, self::REASON_LOW_ACCURACY];
        } elseif ($backlog > (int) config('pace.backlog_max', 50)) {
            [$to, $reason] = [$from - $step, self::REASON_BACKLOG];
        } elseif ($accuracy >= (float) config('pace.up_accuracy', 0.90) && $days >= (int) config('pace.up_min_days', 5)) {
            [$to, $reason] = [$from + $step, self::REASON_UP];
        }

        $to = $reason ? $this->clamp($to) : $from;
        if ($to === $from) {
            return ['skip' => $reason ? 'at_limit' : 'no_change', 'reason' => null] + $out;
        }

        return ['to' => $to, 'reason' => $reason] + $out;
    }

    /** Runs the weekly rule for one learner. With $dry nothing is written. Returns the evaluation. */
    public function run(User $user, bool $dry = false): array
    {
        $result = $this->evaluate($user);
        if (! $dry && $result['reason'] !== null) {
            $this->change($user, $result['to'], true, $result['reason'], $result['accuracy']);
        }

        return $result;
    }

    /** Sets daily_new / daily_new_auto and records why. Writes nothing when neither changes. */
    public function change(User $user, int $to, bool $auto, string $reason, ?float $accuracy = null): void
    {
        $from = (int) $user->daily_new;
        if ($from === $to && (bool) $user->daily_new_auto === $auto) {
            return;
        }

        DB::transaction(function () use ($user, $from, $to, $auto, $reason, $accuracy) {
            $user->forceFill(['daily_new' => $to, 'daily_new_auto' => $auto])->save();
            DB::table('pace_changes')->insert([
                'user_id' => $user->id, 'from_daily' => $from, 'to_daily' => $to, 'auto' => $auto,
                'reason' => $reason, 'accuracy' => $accuracy, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    /**
     * PUT /api/settings with modules on: the learner picks daily_new and/or automatic pace.
     * A number sent without daily_new_auto turns automatic pace off (the learner chose it).
     * The module carry-over runs first, so it can never overwrite the learner's choice later.
     */
    public function applySettings(User $user, ?int $daily, ?bool $auto): void
    {
        if ($daily === null && $auto === null) {
            return;
        }
        $this->modules->ensureStarted($user);
        $user->refresh();

        $to = $daily ?? (int) $user->daily_new;
        $auto ??= $daily !== null ? false : (bool) $user->daily_new_auto;
        $this->change($user, $to, $auto, self::REASON_USER);
    }

    /** What GET /api/pace shows: the current value, automatic on/off and the last change (for the in-app notice). */
    public function summary(User $user): array
    {
        $last = DB::table('pace_changes')->where('user_id', $user->id)->orderByDesc('created_at')->orderByDesc('id')->first();

        return [
            'daily_new' => (int) $user->daily_new,
            'auto' => (bool) $user->daily_new_auto,
            'min' => $this->min(),
            'max' => $this->max(),
            'step' => (int) config('pace.step', 5),
            'last_change' => $last ? [
                'from' => (int) $last->from_daily,
                'to' => (int) $last->to_daily,
                'auto' => (bool) $last->auto,
                'reason' => $last->reason,
                'accuracy' => $last->accuracy === null ? null : (float) $last->accuracy,
                'at' => Carbon::parse($last->created_at)->toIso8601String(),
            ] : null,
        ];
    }
}
