<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Weekly coach (docs/plan-modulos.md, F7): looks at the learner's last 7 days of review_logs, gives one short tip
 * in simple Spanish and 5 words to practise. Stored in coach_reports, one row per learner and ISO week.
 *
 * - The numbers and the 5 exercises come from free rules (no AI).
 * - Only the tip may be written by the AI, and only under two daily caps (per learner and for the whole app),
 *   counted in daily_counters. The prompt has only words and numbers: no name, email or anything personal.
 * - Caps reached, AI off or AI failure → a fixed Spanish template. Errors are reported, never shown.
 * - Behind W2W_MODULES (ModuleService::enabledFor): with modules off for a learner it does nothing.
 */
class CoachService
{
    private const FAILED_GRADES = ['again', 'hard'];

    private const RIGHT_GRADES = ['good', 'easy'];

    public function __construct(private ModuleService $modules, private ClaudeService $claude) {}

    /** The learner's study day (same clock as the rest of the app). */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(config('vocab.timezone'))->startOfDay();
    }

    /** Monday of the ISO week of $day: the key of a report. */
    public static function weekStart(?CarbonImmutable $day = null): string
    {
        return ($day ?? self::today())->startOfWeek(CarbonImmutable::MONDAY)->toDateString();
    }

    /** Learners who get a weekly report: modules enabled for them, not demo accounts. */
    public function learners(?int $onlyId = null): Collection
    {
        if (config('modules.mode') === 'off') {
            return collect();
        }
        $query = User::query()->orderBy('id');
        if ($onlyId !== null) {
            $query->where('id', $onlyId);
        }
        if (config('modules.mode') === 'testers') {
            $query->whereIn('id', (array) config('modules.testers', []));
        }

        return $query->get()->filter(fn (User $u) => $this->modules->enabledFor($u) && ! DemoService::isDemo($u))->values();
    }

    /**
     * The numbers the rules look at, for the last `coach.days` days ending today.
     *
     * @return array{from: string, to: string, reviews: int, right: int, again: int, hard: int, accuracy: int,
     *               study_days: int, failed: list<array{word_id: int, word: string, fails: int}>,
     *               weak_pronunciation: list<array{word_id: int, word: string, score: int}>}
     */
    public function stats(User $user): array
    {
        $to = self::today();
        $from = $to->subDays(max(1, (int) config('coach.days', 7)) - 1);
        $logs = DB::table('review_logs')->where('user_id', $user->id)
            ->whereBetween('reviewed_on', [$from->toDateString(), $to->toDateString()]);
        $top = max(1, (int) config('coach.top_words', 5));

        $totals = (clone $logs)->selectRaw('count(*) as reviews, count(distinct reviewed_on) as days,'
            ." sum(case when grade in ('good', 'easy') then 1 else 0 end) as ok,"
            ." sum(case when grade = 'again' then 1 else 0 end) as again,"
            ." sum(case when grade = 'hard' then 1 else 0 end) as hard")->first();
        $reviews = (int) ($totals->reviews ?? 0);

        // Most failed (again or hard): most fails first, then the most recently failed, then id (stable order).
        $failed = (clone $logs)->whereIn('grade', self::FAILED_GRADES)
            ->groupBy('word_id')
            ->selectRaw('word_id, count(*) as fails, max(id) as last_id')
            ->orderByDesc('fails')->orderByDesc('last_id')->orderBy('word_id')
            ->limit($top)->get();

        // Weak pronunciation: average word_score of the week under the threshold, lowest first.
        $weak = (clone $logs)->whereNotNull('word_score')
            ->groupBy('word_id')
            ->selectRaw('word_id, avg(word_score) as score')
            ->havingRaw('avg(word_score) < ?', [(int) config('coach.weak_score', 70)])
            ->orderBy('score')->orderBy('word_id')
            ->limit($top)->get();

        $names = DB::table('words')->whereIn('id', $failed->pluck('word_id')->merge($weak->pluck('word_id'))->unique())
            ->pluck('word', 'id');

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'reviews' => $reviews,
            'right' => (int) ($totals->ok ?? 0),
            'again' => (int) ($totals->again ?? 0),
            'hard' => (int) ($totals->hard ?? 0),
            'accuracy' => $reviews ? (int) round(((int) $totals->ok) * 100 / $reviews) : 0,
            'study_days' => (int) ($totals->days ?? 0),
            'failed' => $failed->filter(fn ($r) => isset($names[$r->word_id]))->map(fn ($r) => [
                'word_id' => (int) $r->word_id, 'word' => (string) $names[$r->word_id], 'fails' => (int) $r->fails,
            ])->values()->all(),
            'weak_pronunciation' => $weak->filter(fn ($r) => isset($names[$r->word_id]))->map(fn ($r) => [
                'word_id' => (int) $r->word_id, 'word' => (string) $names[$r->word_id], 'score' => (int) round((float) $r->score),
            ])->values()->all(),
        ];
    }

    /**
     * The 5 words to practise: most failed first, then weak pronunciation, then the learner's weakest
     * introduced words (lowest FSRS stability, due soonest). No repeats. Fewer only if the learner has fewer words.
     *
     * @return list<array{word_id: int, reason: string}>
     */
    public function exercises(User $user, array $stats): array
    {
        $want = max(1, (int) config('coach.exercises', 5));
        $picked = [];
        foreach ([['failed', $stats['failed']], ['pronunciation', $stats['weak_pronunciation']]] as [$reason, $rows]) {
            foreach ($rows as $row) {
                $picked[$row['word_id']] ??= $reason;
            }
        }
        if (count($picked) < $want) {
            $more = DB::table('user_words')->where('user_id', $user->id)->whereNotNull('introduced_at')
                ->whereNotIn('word_id', array_keys($picked))
                ->orderByRaw('stability is null, stability')->orderBy('next_review')->orderBy('word_id')
                ->limit($want - count($picked))->pluck('word_id');
            foreach ($more as $id) {
                $picked[(int) $id] = 'review';
            }
        }

        $out = [];
        foreach (array_slice($picked, 0, $want, true) as $id => $reason) {
            $out[] = ['word_id' => (int) $id, 'reason' => $reason];
        }

        return $out;
    }

    /**
     * Builds this week's report. Saves it unless $dry. Same week again → updates the same row (never a second one).
     * Returns null when modules are off for the learner or they did not review anything in the window.
     *
     * @return array{week_start: string, stats: array, advice: string, exercises: list<array>, ai: bool, saved: bool}|null
     */
    public function build(User $user, bool $useAi = true, bool $dry = false): ?array
    {
        if (! $this->modules->enabledFor($user)) {
            return null;
        }
        $stats = $this->stats($user);
        if ($stats['reviews'] === 0) {
            return null;
        }
        $exercises = $this->exercises($user, $stats);

        $advice = null;
        // A dry run never spends AI nor counts a turn.
        if ($useAi && ! $dry) {
            $advice = $this->aiAdvice($user, $stats);
        }
        $ai = $advice !== null;
        $advice ??= self::templateAdvice($stats);

        $week = self::weekStart();
        if (! $dry) {
            $now = now();
            DB::table('coach_reports')->upsert([[
                'user_id' => $user->id,
                'week_start' => $week,
                'stats' => json_encode($stats, JSON_UNESCAPED_UNICODE),
                'advice' => $advice,
                'exercises' => json_encode($exercises),
                'ai' => $ai,
                'created_at' => $now,
                'updated_at' => $now,
            ]], ['user_id', 'week_start'], ['stats', 'advice', 'exercises', 'ai', 'updated_at']);
        }

        return ['week_start' => $week, 'stats' => $stats, 'advice' => $advice, 'exercises' => $exercises, 'ai' => $ai, 'saved' => ! $dry];
    }

    /** What GET /api/coach shows: the learner's latest report (null = none yet). Always the learner's own. */
    public function latest(User $user): ?array
    {
        $row = DB::table('coach_reports')->where('user_id', $user->id)->orderByDesc('week_start')->first();
        if (! $row) {
            return null;
        }
        $exercises = json_decode((string) $row->exercises, true) ?: [];
        $words = DB::table('words')->whereIn('id', array_column($exercises, 'word_id'))
            ->get(['id', 'word', 'translation'])->keyBy('id');

        return [
            'week_start' => substr((string) $row->week_start, 0, 10),
            'advice' => (string) $row->advice,
            'ai' => (bool) $row->ai,
            'stats' => json_decode((string) $row->stats, true) ?: [],
            // Words deleted since the report are left out.
            'exercises' => array_values(array_filter(array_map(fn ($e) => isset($words[$e['word_id']]) ? [
                'word_id' => (int) $e['word_id'],
                'word' => $words[$e['word_id']]->word,
                'translation' => $words[$e['word_id']]->translation,
                'reason' => $e['reason'],
            ] : null, $exercises))),
            'updated_at' => (string) $row->updated_at,
        ];
    }

    // ---------- the tip ----------

    /** The AI tip, or null (AI off, caps reached, failure, empty or too long) so the caller uses the template. */
    private function aiAdvice(User $user, array $stats): ?string
    {
        // Nothing paid before the email is verified (security rules).
        if (! config('coach.ai.enabled') || ! $this->claude->enabled() || $user->email_verified_at === null
            || ! $this->takeAiTurn($user)) {
            return null;
        }
        try {
            $text = $this->coachTip($stats);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
        $text = trim(preg_replace('/\s+/u', ' ', trim($text, " \t\n\r\"'«»")));

        return $text !== '' && mb_strlen($text) <= (int) config('coach.ai.max_chars', 400) ? $text : null;
    }

    /** Named so ai_usage records the kind «coachTip». Only words and numbers go out. */
    private function coachTip(array $stats): string
    {
        $system = 'You are a kind English coach for a Spanish speaker. Write ONE short tip (max 2 sentences, under 300 characters) '
            .'in very simple Spanish, based only on the numbers and words below. Be warm and concrete. No greeting, no name, '
            .'no lists, no markdown. Write only the tip.';
        $failed = implode(', ', array_column($stats['failed'], 'word')) ?: 'none';
        $weak = implode(', ', array_column($stats['weak_pronunciation'], 'word')) ?: 'none';
        $prompt = "Week of study:\n"
            ."- study days: {$stats['study_days']} of ".max(1, (int) config('coach.days', 7))."\n"
            ."- reviews: {$stats['reviews']}, right: {$stats['accuracy']}%\n"
            ."- most failed words: {$failed}\n"
            ."- words with weak pronunciation: {$weak}";

        return $this->claude->message($system, [['role' => 'user', 'content' => $prompt]], 200);
    }

    /** Reserves one AI tip for today if both caps allow it (daily_counters: this learner and user_id 0 = the app). */
    private function takeAiTurn(User $user): bool
    {
        $name = (string) config('coach.ai.counter', 'coach_ai');
        $day = self::today()->toDateString();
        $perUser = (int) config('coach.ai.per_user_daily', 1);
        $global = (int) config('coach.ai.global_daily', 100);

        return DB::transaction(function () use ($user, $name, $day, $perUser, $global) {
            $count = fn (int $id) => (int) DB::table('daily_counters')->where(['user_id' => $id, 'name' => $name, 'day' => $day])
                ->lockForUpdate()->value('count');
            if ($count($user->id) >= $perUser || $count(0) >= $global) {
                return false;
            }
            $now = now();
            foreach ([$user->id, 0] as $id) {
                DB::table('daily_counters')->insertOrIgnore(['user_id' => $id, 'name' => $name, 'day' => $day, 'count' => 0,
                    'created_at' => $now, 'updated_at' => $now]);
                DB::table('daily_counters')->where(['user_id' => $id, 'name' => $name, 'day' => $day])
                    ->update(['count' => DB::raw('count + 1'), 'updated_at' => $now]);
            }

            return true;
        });
    }

    /** Free rule-based tip in simple Spanish (caps reached, AI off or AI failure). */
    public static function templateAdvice(array $stats): string
    {
        $days = (int) $stats['study_days'];
        $failed = array_slice(array_column($stats['failed'], 'word'), 0, 3);
        $weak = array_slice(array_column($stats['weak_pronunciation'], 'word'), 0, 3);

        $parts = [];
        if ($days < 4) {
            $parts[] = $days === 1
                ? 'Esta semana estudiaste 1 día. Un poco cada día ayuda más que mucho de una vez: prueba con 10 minutos diarios.'
                : "Esta semana estudiaste {$days} días. Un poco cada día ayuda más que mucho de una vez: prueba con 10 minutos diarios.";
        }
        if ($failed) {
            $parts[] = 'Las palabras que más te costaron: '.implode(', ', $failed).'. Repásalas en los ejercicios y dilas en voz alta en una frase.';
        } elseif ($weak) {
            $parts[] = 'Puedes mejorar cómo dices '.implode(', ', $weak).': escúchalas y repítelas despacio.';
        }
        if (! $parts) {
            $parts[] = "¡Muy bien! Estudiaste {$days} días y acertaste el {$stats['accuracy']} % de tus repasos. Sigue así.";
        }

        return implode(' ', $parts);
    }
}
