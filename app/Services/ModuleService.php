<?php

namespace App\Services;

use App\Models\Course;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Modules of 100 words by frequency (docs/plan-modulos.md, phase F1).
 *
 * - Every «general» word of a course has `words.module` (1, 2, 3…). Freelance, family, personal and unit-only
 *   words have none: they stay in FSRS as extras.
 * - `module_progress` keeps, per learner and course, which module is current and which were passed or skipped.
 * - Behind the W2W_MODULES switch (config/modules.php). With it off nothing here runs for learners.
 */
class ModuleService
{
    /** Same list as LevelService::general(): these words never get a module. */
    public const EXCLUDED_SOURCES = [LevelService::FREELANCE, LevelService::FAMILY, LevelService::PERSONAL, UnitService::SOURCE];

    public const CURRENT = 'current';

    public const PASSED = 'passed';

    public const SKIPPED = 'skipped';

    public function size(): int
    {
        return max(1, (int) config('modules.size', 100));
    }

    public function passPercent(): int
    {
        return (int) config('modules.pass', 80);
    }

    /** Does this learner see modules? off = nobody, testers = MODULE_TESTERS only, on = everyone. */
    public function enabledFor(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return match (config('modules.mode')) {
            'on' => true,
            'testers' => in_array((int) $user->id, (array) config('modules.testers', []), true),
            default => false,
        };
    }

    // ---------- Assigning words to modules ----------

    /**
     * Gives a module to the general words of a course that have none yet (words added after the migration).
     * They fill the last module up to its size and then open the next one. Never renumbers a word.
     * Returns how many words got a module.
     */
    public function assignMissing(int $courseId): int
    {
        $ids = DB::table('words')->where('course_id', $courseId)->whereNull('module')
            ->whereNotIn('source', self::EXCLUDED_SOURCES)
            ->orderBy('rank')->orderBy('id')->pluck('id');
        if ($ids->isEmpty()) {
            return 0;
        }

        $size = $this->size();
        $last = (int) DB::table('words')->where('course_id', $courseId)->max('module');
        $inLast = $last > 0 ? DB::table('words')->where('course_id', $courseId)->where('module', $last)->count() : $size;

        DB::transaction(function () use ($ids, $size, $courseId, &$last, &$inLast) {
            foreach ($ids as $id) {
                if ($inLast >= $size) {
                    $last++;
                    $inLast = 0;
                }
                DB::table('words')->where('id', $id)->where('course_id', $courseId)->update(['module' => $last]);
                $inLast++;
            }
        });

        return $ids->count();
    }

    public function count(int $courseId): int
    {
        return (int) DB::table('words')->where('course_id', $courseId)->max('module');
    }

    /** CEFR band of a module by its position in the frequency list (A1 = modules 1-5 with size 100…). */
    public function levelOf(int $module): ?string
    {
        $position = ($module - 1) * $this->size() + 1;
        foreach ((array) config('vocab.levels') as $code => $cfg) {
            if ($position >= $cfg['from'] && $position <= $cfg['to']) {
                return $code;
            }
        }

        return null;
    }

    /**
     * Per module of the learner's course: ready words (with translation and example), how many the learner
     * already introduced, and how many are mastered.
     *
     * @return array<int, array{total: int, introduced: int, mastered: int, percent: int}>
     */
    public function stats(User $user): array
    {
        $rows = DB::table('words')
            ->leftJoin('user_words', fn ($j) => $j->on('user_words.word_id', '=', 'words.id')->where('user_words.user_id', '=', $user->id))
            ->where('words.course_id', $this->courseOf($user))
            ->whereNotNull('words.module')
            ->whereNotNull('words.translation')->whereNotNull('words.example')
            ->groupBy('words.module')
            ->selectRaw('words.module as module, count(*) as total,'
                .' sum(case when user_words.introduced_at is not null then 1 else 0 end) as introduced,'
                .' sum(case when user_words.introduced_at is not null and user_words.level >= ? then 1 else 0 end) as mastered',
                [(int) config('vocab.mastered_level')])
            ->get();

        $out = [];
        foreach ($rows as $r) {
            $total = (int) $r->total;
            $introduced = (int) $r->introduced;
            $out[(int) $r->module] = [
                'total' => $total,
                'introduced' => $introduced,
                'mastered' => (int) $r->mastered,
                'percent' => $total ? (int) floor($introduced * 100 / $total) : 0,
            ];
        }

        return $out;
    }

    // ---------- Carry-over of existing learners ----------

    /**
     * What ensureStarted would do for this learner, without writing anything.
     *
     * Rules (plan «Cómo pasan los alumnos que ya hay»), per module of their course, in order:
     * 1. 80 % or more of its words already introduced → passed (via legacy), no test.
     * 2. Below the learner's CEFR level (placement) and under 80 % → skipped (via placement); they may take the test.
     * 3. The first remaining module → current. Later ones stay locked (no row), except those passed by rule 1.
     * 4. No module left for rule 3 (placement above every module, e.g. C1) → the highest module that is not passed
     *    becomes current instead of skipped. Every module passed → no current module.
     * Plus daily_new, only the first time ever: 10 (the old default) → 20 with automatic pace; any other
     * value was chosen by the learner and is kept, with automatic pace off.
     *
     * @return array{started: bool, course_id: int, modules: int, current: ?int, passed: list<int>, skipped: list<int>,
     *               daily_new: array{from: int, to: int, auto: bool, pending: bool}}
     */
    public function plan(User $user): array
    {
        $courseId = $this->courseOf($user);
        $started = $this->started($user);
        $count = $this->count($courseId);
        $stats = $this->stats($user);
        $from = $this->levelStart($user);

        $passed = $skipped = [];
        $current = null;
        if ($started) {
            $rows = DB::table('module_progress')->where('user_id', $user->id)->where('course_id', $courseId)->get();
            $passed = $rows->where('status', self::PASSED)->pluck('module')->map(fn ($m) => (int) $m)->sort()->values()->all();
            $skipped = $rows->where('status', self::SKIPPED)->pluck('module')->map(fn ($m) => (int) $m)->sort()->values()->all();
            $current = ($c = $rows->firstWhere('status', self::CURRENT)) ? (int) $c->module : null;
        } else {
            for ($m = 1; $m <= $count; $m++) {
                $percent = $stats[$m]['percent'] ?? 0;
                if (($stats[$m]['total'] ?? 0) > 0 && $percent >= $this->passPercent()) {
                    $passed[] = $m;
                } elseif ($from !== null && $m * $this->size() < $from) {
                    $skipped[] = $m;
                } elseif ($current === null) {
                    $current = $m;
                }
            }
            // Rule 4: placement above every module (e.g. C1) leaves nothing current. The highest module that is
            // not passed becomes current instead of skipped, so the learner still gets new words.
            if ($current === null && $skipped) {
                $current = array_pop($skipped);
            }
        }

        $daily = (int) $user->daily_new;
        $pending = ! $this->paceCarriedOver($user);
        $wasDefault = $daily === (int) config('modules.old_daily_default', 10);

        return [
            'started' => $started,
            'course_id' => $courseId,
            'modules' => $count,
            'current' => $current,
            'passed' => $passed,
            'skipped' => $skipped,
            'daily_new' => $pending
                ? ['from' => $daily, 'to' => $wasDefault ? (int) config('modules.new_daily', 20) : $daily, 'auto' => $wasDefault, 'pending' => true]
                : ['from' => $daily, 'to' => $daily, 'auto' => (bool) $user->daily_new_auto, 'pending' => false],
        ];
    }

    /**
     * The first time a learner opens Modules: writes their module rows and carries over daily_new.
     * Safe to call every time: once started it changes nothing. Existing data (user_words, levels…) is never touched.
     */
    public function ensureStarted(User $user): array
    {
        $this->assignMissing($this->courseOf($user));
        $plan = $this->plan($user);
        if ($plan['started'] && ! $plan['daily_new']['pending']) {
            return $plan;
        }

        DB::transaction(function () use ($user, $plan) {
            $now = now();
            if (! $plan['started']) {
                $rows = [];
                foreach ($plan['passed'] as $m) {
                    $rows[] = ['module' => $m, 'status' => self::PASSED, 'via' => 'legacy', 'passed_at' => $now];
                }
                foreach ($plan['skipped'] as $m) {
                    $rows[] = ['module' => $m, 'status' => self::SKIPPED, 'via' => 'placement', 'passed_at' => null];
                }
                if ($plan['current'] !== null) {
                    $rows[] = ['module' => $plan['current'], 'status' => self::CURRENT, 'via' => null, 'passed_at' => null];
                }
                foreach ($rows as $row) {
                    DB::table('module_progress')->insertOrIgnore($row + [
                        'user_id' => $user->id, 'course_id' => $plan['course_id'], 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }

            if ($plan['daily_new']['pending']) {
                $d = $plan['daily_new'];
                $user->forceFill(['daily_new' => $d['to'], 'daily_new_auto' => $d['auto']])->save();
                DB::table('pace_changes')->insert([
                    'user_id' => $user->id, 'from_daily' => $d['from'], 'to_daily' => $d['to'], 'auto' => $d['auto'],
                    'reason' => 'carry_over', 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        });

        return ['applied' => true] + $plan;
    }

    /** What GET /api/modules shows: the current module, the locked next one and the archive. */
    public function summary(User $user): array
    {
        $this->ensureStarted($user);
        $plan = $this->plan($user);
        $stats = $this->stats($user);
        $rows = DB::table('module_progress')->where('user_id', $user->id)->where('course_id', $plan['course_id'])
            ->orderBy('module')->get()->keyBy('module');

        $card = function (int $m) use ($stats) {
            $s = $stats[$m] ?? ['total' => 0, 'introduced' => 0, 'mastered' => 0, 'percent' => 0];

            return ['number' => $m, 'level' => $this->levelOf($m)] + $s;
        };

        $current = $plan['current'] !== null
            ? $card($plan['current']) + ['test_ready' => ($stats[$plan['current']]['percent'] ?? 0) >= $this->passPercent()]
            : null;
        $nextNumber = $plan['current'] !== null && $plan['current'] < $plan['modules'] ? $plan['current'] + 1 : null;

        return [
            'size' => $this->size(),
            'pass' => $this->passPercent(),
            'total_modules' => $plan['modules'],
            'current' => $current,
            'next' => $nextNumber ? ['number' => $nextNumber, 'level' => $this->levelOf($nextNumber), 'locked' => true] : null,
            'archive' => $rows->whereIn('status', [self::PASSED, self::SKIPPED])->values()->map(fn ($r) => $card((int) $r->module) + [
                'status' => $r->status,
                'via' => $r->via,
                'best_score' => $r->best_score === null ? null : (int) $r->best_score,
            ])->all(),
        ];
    }

    /**
     * What GET /api/modules/{n}/pack gives the phone to study module n without internet (plan-modulos F3).
     * Allowed: the current module, the next one once the current is at the pass percent, and passed or
     * skipped modules (review). Anything else is locked → null (the controller answers 404).
     * Always the learner's own course. Same word filter as stats(): only words with translation and example.
     * Audio is not stored per word: the phone asks GET /api/tts for each text, as everywhere else.
     * picture: the word's emoji only when it can be used in «Mira y dilo» (LookWords), else null.
     */
    public function pack(User $user, int $module): ?array
    {
        if ($module < 1) {
            return null;
        }
        $this->ensureStarted($user);
        $plan = $this->plan($user);
        if (! $this->canDownload($user, $plan, $module)) {
            return null;
        }

        $words = DB::table('words')
            ->leftJoin('user_words', fn ($j) => $j->on('user_words.word_id', '=', 'words.id')->where('user_words.user_id', '=', $user->id))
            ->where('words.course_id', $plan['course_id'])
            ->where('words.module', $module)
            ->whereNotIn('words.source', self::EXCLUDED_SOURCES)
            ->whereNotNull('words.translation')->whereNotNull('words.example')
            ->orderBy('words.rank')->orderBy('words.id')
            ->get(['words.id', 'words.word', 'words.rank', 'words.translation', 'words.definition_easy', 'words.example',
                'words.example_es', 'words.emoji', 'words.updated_at', 'user_words.introduced_at', 'user_words.level']);

        // The curated look list is part of the version: editing it makes phones download the pack again.
        $look = app(LookWords::class);
        $version = substr(sha1($words->pluck('id')->implode(',').'|'.$words->max('updated_at').'|'.$look->version()), 0, 16);

        return [
            'number' => $module,
            'level' => $this->levelOf($module),
            'total' => $words->count(),
            'version' => $version,
            'words' => $words->map(fn ($w) => [
                'id' => (int) $w->id,
                'word' => $w->word,
                'rank' => (int) $w->rank,
                'translation' => $w->translation,
                'definition_easy' => $w->definition_easy,
                'example' => $w->example,
                'example_es' => $w->example_es,
                'introduced' => $w->introduced_at !== null,
                'level' => (int) ($w->level ?? 0),
                'picture' => $look->allows($plan['course_id'], (string) $w->word, $w->emoji) ? $w->emoji : null,
            ])->all(),
        ];
    }

    /** Current, next (when the current is at the pass percent), passed or skipped → the phone may download it. */
    private function canDownload(User $user, array $plan, int $module): bool
    {
        if ($module === $plan['current'] || in_array($module, $plan['passed'], true) || in_array($module, $plan['skipped'], true)) {
            return true;
        }
        if ($plan['current'] === null || $module !== $plan['current'] + 1 || $module > $plan['modules']) {
            return false;
        }

        return ($this->stats($user)[$plan['current']]['percent'] ?? 0) >= $this->passPercent();
    }

    // ---------- helpers ----------

    private function courseOf(User $user): int
    {
        return (int) ($user->course_id ?: Course::DEFAULT_ID);
    }

    private function started(User $user): bool
    {
        return DB::table('module_progress')->where('user_id', $user->id)->where('course_id', $this->courseOf($user))->exists();
    }

    private function paceCarriedOver(User $user): bool
    {
        return DB::table('pace_changes')->where('user_id', $user->id)->where('reason', 'carry_over')->exists();
    }

    /** Position in the general frequency list where the learner's CEFR level starts (null = no level). */
    private function levelStart(User $user): ?int
    {
        $from = $user->cefr_level ? config("vocab.levels.{$user->cefr_level}.from") : null;

        return $from ? (int) $from : null;
    }
}
