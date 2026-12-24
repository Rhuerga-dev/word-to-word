<?php

namespace App\Services;

use App\Models\User;
use App\Support\CurrentCourse;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The 0-100 path (docs/contrato-camino.md; numbers in config/journey.php).
 *
 * - The stage lives in `journeys` (no row = stage 1) and only a passed stage test moves it (JourneyTest).
 * - Percent inside a stage: from `from` to one point below `to`, by how many different items of the stage were said right
 *   at least once, out of the goal. That count can only grow, so the percent never goes down. At the goal the test opens.
 * - Today's steps come from what was really practised in the learner's day; nothing is ticked by the app.
 */
class JourneyService
{
    /** Shown while a stage has no content. */
    public const SOON = 'Esta etapa estará lista pronto';

    public const TALK_FIRST = 'Habla un rato con Brainy';

    public function __construct(
        private ModuleService $modules,
        private LookPractice $look,
        private SentencePractice $sentences,
        private SrsService $srs,
        private JourneySuggestions $suggestions,
    ) {}

    /** Same door as /api/look: modules on for this learner, and the English course. */
    public function enabledFor(?User $user): bool
    {
        return $this->modules->enabledFor($user) && app(CurrentCourse::class)->course()->learn === 'en';
    }

    public function stage(User $user): int
    {
        return (int) (DB::table('journeys')->where('user_id', $user->id)->value('stage') ?? 1);
    }

    /** GET /api/journey. */
    public function show(User $user): array
    {
        $number = $this->stage($user);
        $progress = $this->progress($user, $number);
        $needs = $this->needs($user, $number, $progress);

        return [
            'stage' => $this->stageCard($user, $number, $progress, $needs),
            'stages' => collect(config('journey.stages'))->map(fn ($s, $n) => [
                'number' => $n, 'to' => $s['to'], 'level' => $s['level'], 'title' => $s['title'], 'example' => $s['example'],
                'state' => $n < $number ? 'done' : ($n === $number ? 'current' : 'locked'),
                'ready' => $s['practice'] !== null,
            ])->values()->all(),
            'today' => $this->today($user, $number),
            'suggestion' => $this->suggestions->current($user, [
                'day' => $this->srs->today($user), 'stage' => $number, 'practice' => $this->practice($number),
                'ready' => $progress['open'] && $needs === [],
            ]),
        ];
    }

    /** The `stage` object: also what the end of a test returns. */
    public function stageCard(User $user, int $number, ?array $progress = null, ?array $needs = null): array
    {
        $s = config("journey.stages.{$number}");
        $progress ??= $this->progress($user, $number);
        $from = $this->from($number);

        return [
            'number' => $number, 'from' => $from, 'to' => $s['to'], 'level' => $s['level'], 'title' => $s['title'], 'example' => $s['example'],
            'percent' => $from + ($progress['goal'] > 0 ? intdiv(($s['to'] - $from - 1) * min($progress['right'], $progress['goal']), $progress['goal']) : 0),
            'practice' => $this->practice($number),
            'test' => ['unlocked' => $progress['open'], 'needs' => $needs ?? $this->needs($user, $number, $progress)],
        ];
    }

    /** images | sentences. A stage without content yet reviews the sentences of the passed ones. */
    public function practice(int $stage): string
    {
        return config("journey.stages.{$stage}.practice") ?? 'sentences';
    }

    /** Different items of the stage said right at least once, how many open the test, and whether it is open. @return array{right: int, goal: int, open: bool} */
    public function progress(User $user, int $stage): array
    {
        if (config("journey.stages.{$stage}.practice") === null) {
            return ['right' => 0, 'goal' => 0, 'open' => false];
        }
        $items = $this->items($stage);
        $goal = $this->practice($stage) === 'images'
            ? min(count($items), (int) config('journey.goal_words'))
            : (int) ceil(count($items) * (float) config('journey.goal_sentences'));
        $right = count(array_intersect($items, $this->log($stage)->everRight($user)));

        return ['right' => $right, 'goal' => $goal, 'open' => $right >= $goal && count($items) >= (int) config('journey.test.size')];
    }

    /** Word ids (stage 1) or sentence keys that belong to a stage. @return list<int|string> */
    public function items(int $stage): array
    {
        return $this->practice($stage) === 'images' ? $this->look->words()->unique('emoji')->pluck('id')->all() : array_keys($this->sentences->all($stage));
    }

    public function log(int $stage): PracticeLog
    {
        return $this->practice($stage) === 'images' ? PracticeLog::words() : PracticeLog::sentences();
    }

    /** Whether the short chat was done while in this stage (it may take several days). */
    public function talked(User $user, int $stage): bool
    {
        return (int) DB::table('journey_talk_days')->where('user_id', $user->id)->where('stage', $stage)->sum('turns') >= (int) config('journey.talk_turns');
    }

    /**
     * Called by BrainyTalk after each answered turn. Only counts, never keeps the text. It must never break the chat.
     */
    public function countTurn(User $user, string $said): void
    {
        try {
            if (! $this->enabledFor($user)) {
                return;
            }
            $stage = $this->stage($user);
            // «I'm» is two words. A number written as a digit still counts as one.
            if (max(count(SentenceParts::words($said)), BrainyTalk::words($said)) < (int) config("journey.stages.{$stage}.talk_words", 2)) {
                return;
            }
            $key = ['user_id' => $user->id, 'day' => $this->srs->today($user)->toDateString(), 'stage' => $stage];
            DB::table('journey_talk_days')->insertOrIgnore($key + ['turns' => 0]);
            DB::table('journey_talk_days')->where($key)->increment('turns');
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** What Brainy should steer the chat to, until today's short chat is done. Null = a free chat, as always. */
    public function talkTopic(User $user): ?string
    {
        try {
            return $this->enabledFor($user) && $this->turnsToday($user) < (int) config('journey.talk_turns')
                ? config('journey.stages.'.$this->stage($user).'.talk_en') : null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Items to repeat for GET /api/look?mistakes=1 and /api/sentences?mistakes=1: those of the step first; when they are done, today's. */
    public function mistakes(User $user, PracticeLog $log): array
    {
        $day = $this->dayStart();
        $left = array_values(array_diff($log->failedBefore($user, $day), $log->since($user, $day)));

        return array_slice($left ?: $log->failedNow($user, $day), 0, (int) config('journey.mistake_items', 5));
    }

    // ---------- helpers ----------

    private function from(int $stage): int
    {
        return $stage === 1 ? 0 : (int) config('journey.stages.'.($stage - 1).'.to');
    }

    /** What is still missing to pass, in Spanish. The chat does not close the test, but without it the stage is not passed. @return list<string> */
    private function needs(User $user, int $stage, array $progress): array
    {
        if ($progress['goal'] === 0) {
            return [self::SOON];
        }
        $left = $progress['goal'] - $progress['right'];
        $what = $this->practice($stage) === 'images' ? ['palabra', 'palabras'] : ['frase', 'frases'];

        return array_values(array_filter([
            $left > 0 ? "Di bien {$left} ".($left === 1 ? "{$what[0]} más" : "{$what[1]} más") : null,
            $this->talked($user, $stage) ? null : self::TALK_FIRST,
        ]));
    }

    /**
     * When the learner's day started, in UTC like created_at. The «next day» button for tests (day_offset, off in
     * production) moves the calendar, not the clock, so it does not empty these steps.
     */
    private function dayStart(): CarbonImmutable
    {
        return CarbonImmutable::today(config('vocab.timezone'))->utc();
    }

    private function turnsToday(User $user): int
    {
        return (int) DB::table('journey_talk_days')->where('user_id', $user->id)->where('day', $this->srs->today($user)->toDateString())->sum('turns');
    }

    private function today(User $user, int $stage): array
    {
        $steps = [
            $this->practiceStep($user, 'images', 'Imágenes', 2, count($this->items(1)), PracticeLog::words(), (int) config('modules.look.round', 10)),
            // Stage 1 is only words: no sentence has been taught yet.
            $this->practiceStep($user, 'sentences', 'Frases', 3, $stage === 1 ? 0 : count($this->sentences->all(2)), PracticeLog::sentences(),
                (int) config('modules.sentences.round', 10)),
            $this->talkStep($user, $stage),
            $this->mistakesStep($user),
        ];

        return ['done' => ! in_array(false, array_column($steps, 'done'), true), 'steps' => $steps];
    }

    private function practiceStep(User $user, string $id, string $title, int $minutes, int $available, PracticeLog $log, int $round): array
    {
        $step = ['id' => $id, 'title' => $title, 'minutes' => $minutes];
        if ($available === 0) {
            return $step + ['done' => true, 'empty' => true];
        }
        $goal = (int) ceil(min($available, $round) * (float) config('journey.step_share', 0.8));

        return $step + ['done' => count($log->since($user, $this->dayStart())) >= $goal];
    }

    /** Brainy tired (a daily cap) or without AI: the step does not block the day. The stage test still asks for the chat. */
    private function talkStep(User $user, int $stage): array
    {
        $goal = (int) config('journey.talk_turns');
        $turns = $this->turnsToday($user);
        $step = ['id' => 'talk', 'title' => 'Úsalo con Brainy', 'minutes' => 4, 'done' => $turns >= $goal,
            'topic' => config("journey.stages.{$stage}.topic"), 'goal_turns' => $goal, 'turns' => $turns];
        if (! $step['done'] && ! app(BrainyTalk::class)->available($user)) {
            return ['done' => true] + $step + ['empty' => true, 'unavailable' => true];
        }

        return $step;
    }

    private function mistakesStep(User $user): array
    {
        $day = $this->dayStart();
        [$failed, $left] = [[], []];
        foreach (['words' => PracticeLog::words(), 'sentences' => PracticeLog::sentences()] as $kind => $log) {
            $items = $log->failedBefore($user, $day);
            $failed[$kind] = count($items);
            $left[$kind] = count(array_diff($items, $log->since($user, $day)));
        }
        $goal = min((int) config('journey.mistake_items', 5), array_sum($failed));
        $count = max(0, $goal - (array_sum($failed) - array_sum($left)));

        // words / sentences: where the pending ones are, because each kind has its own round.
        return ['id' => 'mistakes', 'title' => 'Lo que fallaste', 'minutes' => 1, 'done' => $count === 0, 'count' => $count]
            + ($count > 0 ? $left : []) + ($goal === 0 ? ['empty' => true] : []);
    }
}
