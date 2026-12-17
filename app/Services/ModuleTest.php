<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Spoken module test (docs/plan-modulos.md, F5; decision 3).
 *
 * - Who: the current module once its introduced words reach the pass percent, or a skipped module.
 * - What: `modules.test_size` words (30) of the module: the ones the learner failed most first (review_logs «again»
 *   plus the words missed in their last test), then random ones. Say mode: they see the Spanish and say the English.
 * - Grading: SpeakReview::gradeSay (no AI). The test is not a review: no FSRS change, no review_logs row, no XP.
 * - State of a running test: cache only, keyed by learner and token, for `modules.test_ttl_hours` (24 h).
 *   Only the final result is persistent, in module_progress (attempts, best_score, missed, status, passed_at).
 * - Score ≥ modules.pass → module passed (via test); when it was the current module, the next free one becomes current.
 *   Below → it stays as it was (current or skipped), with no cooldown, and the missed words are returned.
 */
class ModuleTest
{
    public function __construct(private ModuleService $modules) {}

    public function size(): int
    {
        return max(1, (int) config('modules.test_size', 30));
    }

    public function ttlHours(): int
    {
        return max(1, (int) config('modules.test_ttl_hours', 24));
    }

    /** Starts a test of module $module. Null = the module can't be tested now (locked, passed, empty…). */
    public function start(User $user, int $module): ?array
    {
        if ($module < 1) {
            return null;
        }
        $this->modules->ensureStarted($user);
        $plan = $this->modules->plan($user);
        if (! $this->canTest($user, $plan, $module)) {
            return null;
        }

        $words = $this->pick($user, $plan['course_id'], $module);
        if ($words->isEmpty()) {
            return null;
        }

        $token = (string) Str::uuid();
        $now = now();
        $expires = $now->copy()->addHours($this->ttlHours());
        Cache::put($this->key($user, $token), [
            'module' => $module,
            'course_id' => $plan['course_id'],
            'words' => $words->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'answers' => [],
            'finished' => false,
            'expires_at' => $expires->getTimestamp(),
        ], $expires);

        return [
            'token' => $token,
            'number' => $module,
            'mode' => 'say',
            'total' => $words->count(),
            'pass' => $this->modules->passPercent(),
            'expires_at' => $expires->toIso8601String(),
            'words' => $words->map(fn ($w) => ['id' => (int) $w->id, 'translation' => $w->translation])->values()->all(),
        ];
    }

    /**
     * Grades one answer of a running test. $heard is already trimmed, not empty.
     *
     * @return array{status: int, body: array}
     */
    public function answer(User $user, int $module, string $token, int $wordId, string $heard): array
    {
        $key = $this->key($user, $token);

        // One answer at a time per test, so the same word can't be counted twice by two quick requests.
        return Cache::lock($key.':lock', 10)->block(5, function () use ($user, $key, $module, $wordId, $heard) {
            $state = Cache::get($key);
            if (! is_array($state) || $state['module'] !== $module || $state['expires_at'] < now()->getTimestamp()) {
                return ['status' => 404, 'body' => ['message' => 'Esa prueba no existe o ya caducó. Empieza otra.']];
            }
            if ($state['finished']) {
                return ['status' => 422, 'body' => ['message' => 'Esa prueba ya terminó.']];
            }
            if (! in_array($wordId, $state['words'], true)) {
                return ['status' => 422, 'body' => ['message' => 'Esa palabra no está en la prueba.']];
            }
            if (array_key_exists($wordId, $state['answers'])) {
                return ['status' => 422, 'body' => ['message' => 'Ya respondiste esa palabra.']];
            }

            $word = DB::table('words')->where('id', $wordId)->first(['id', 'word', 'translation']);
            $target = (string) $word->word;
            $translation = (string) $word->translation;
            [$result, $method] = SpeakReview::gradeSay($target, $translation, $heard);

            $state['answers'][$wordId] = $result === 'right';
            $answered = count($state['answers']);
            $total = count($state['words']);
            $body = [
                'heard' => $heard,
                'result' => $result,
                'correct' => $result === 'right',
                'method' => $method,
                'feedback' => SpeakReview::feedback('say', $result, $method, $target, $translation, ''),
                'tip' => $method === 'translation' ? "La próxima vez intenta decirla en inglés: «{$target}»." : null,
                'word' => ['id' => (int) $word->id, 'word' => $target, 'translation' => $word->translation],
                'answered' => $answered,
                'total' => $total,
                'finished' => $answered >= $total,
            ];

            if ($body['finished']) {
                $state['finished'] = true;
                $body += $this->finish($user, $state);
            }
            Cache::put($key, $state, now()->setTimestamp($state['expires_at']));

            return ['status' => 200, 'body' => $body];
        });
    }

    /** Current at the pass percent, or skipped → the learner may take the test. */
    private function canTest(User $user, array $plan, int $module): bool
    {
        if (in_array($module, $plan['skipped'], true)) {
            return true;
        }

        return $module === $plan['current']
            && ($this->modules->stats($user)[$module]['percent'] ?? 0) >= $this->modules->passPercent();
    }

    /** Failed most first (review_logs «again» + missed in the last test), then random; up to test_size. */
    private function pick(User $user, int $courseId, int $module)
    {
        $words = DB::table('words')->where('course_id', $courseId)->where('module', $module)
            ->whereNotIn('source', ModuleService::EXCLUDED_SOURCES)
            ->whereNotNull('translation')->whereNotNull('example')
            ->get(['id', 'translation']);

        $fails = DB::table('review_logs')->where('user_id', $user->id)->where('grade', 'again')
            ->whereIn('word_id', $words->pluck('id'))
            ->groupBy('word_id')->selectRaw('word_id, count(*) as n')->pluck('n', 'word_id')
            ->map(fn ($n) => (int) $n)->all();
        $missed = json_decode((string) DB::table('module_progress')->where('user_id', $user->id)
            ->where('course_id', $courseId)->where('module', $module)->value('missed'), true) ?: [];
        foreach ($missed as $id) {
            $fails[(int) $id] = ($fails[(int) $id] ?? 0) + 1;
        }

        [$failed, $rest] = $words->shuffle()->partition(fn ($w) => ($fails[(int) $w->id] ?? 0) > 0);
        $failed = $failed->sortByDesc(fn ($w) => $fails[(int) $w->id]);

        return $failed->concat($rest)->take($this->size())->values();
    }

    /** Saves the final result in module_progress and, on a pass of the current module, opens the next one. */
    private function finish(User $user, array $state): array
    {
        $total = count($state['words']);
        $right = count(array_filter($state['answers']));
        $score = $total ? (int) floor($right * 100 / $total) : 0;
        $passed = $score >= $this->modules->passPercent();
        $missedIds = array_values(array_map('intval', array_keys(array_filter($state['answers'], fn ($ok) => ! $ok))));
        $module = $state['module'];
        $courseId = $state['course_id'];

        $next = DB::transaction(function () use ($user, $courseId, $module, $score, $passed, $missedIds) {
            $now = now();
            $where = ['user_id' => $user->id, 'course_id' => $courseId, 'module' => $module];
            $row = DB::table('module_progress')->where($where)->lockForUpdate()->first();
            if (! $row) {
                return null;   // progress was reset meanwhile: nothing to save
            }
            $update = [
                'attempts' => (int) $row->attempts + 1,
                'best_score' => max((int) ($row->best_score ?? 0), $score),
                'missed' => json_encode($missedIds),
                'updated_at' => $now,
            ];
            if ($passed && $row->status !== ModuleService::PASSED) {
                $update += ['status' => ModuleService::PASSED, 'via' => 'test', 'passed_at' => $now];
            }
            DB::table('module_progress')->where($where)->update($update);

            if (! $passed || $row->status !== ModuleService::CURRENT) {
                return null;
            }
            // The next module without a row (legacy-passed ones are already behind) becomes current.
            $taken = DB::table('module_progress')->where('user_id', $user->id)->where('course_id', $courseId)
                ->where('module', '>', $module)->pluck('module')->map(fn ($m) => (int) $m)->all();
            $count = $this->modules->count($courseId);
            for ($m = $module + 1; $m <= $count; $m++) {
                if (! in_array($m, $taken, true)) {
                    DB::table('module_progress')->insert([
                        'user_id' => $user->id, 'course_id' => $courseId, 'module' => $m, 'status' => ModuleService::CURRENT,
                        'created_at' => $now, 'updated_at' => $now,
                    ]);

                    return $m;
                }
            }

            return null;
        });

        $missed = DB::table('words')->whereIn('id', $missedIds)->orderBy('rank')->orderBy('id')
            ->get(['id', 'word', 'translation'])
            ->map(fn ($w) => ['id' => (int) $w->id, 'word' => $w->word, 'translation' => $w->translation])->all();

        return [
            'score' => $score,
            'right' => $right,
            'passed' => $passed,
            'next_module' => $next,
            'missed' => $missed,
        ];
    }

    private function key(User $user, string $token): string
    {
        return "module_test:{$user->id}:{$token}";
    }
}
