<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The test of a stage (docs/contrato-camino.md): 10 items, answered through the normal endpoints with `test=<id>`.
 *
 * Everything is decided here with what the server saw: its own 10 items, the first answer of each one (a unique key, so two
 * quick requests cannot both count), what was not answered is wrong, it expires, and it ends once.
 * Passed = enough right, their average reaction under the limit, and the chat with Brainy done during the stage.
 */
class JourneyTest
{
    public function __construct(private JourneyService $journey, private LookPractice $look, private SentencePractice $sentences) {}

    /** Null = the stage has no open test now. */
    public function start(User $user): ?array
    {
        $stage = $this->journey->stage($user);
        if (! $this->journey->progress($user, $stage)['open']) {
            return null;
        }
        // Only what the learner has already met; new items (without an answer yet) just fill the gap.
        $seen = $this->journey->log($stage)->last($user);
        [$met, $new] = collect($this->journey->items($stage))->shuffle()->partition(fn ($i) => $seen->has($i));
        $items = $met->concat($new)->take((int) config('journey.test.size'))->values()->all();
        $words = $this->journey->practice($stage) === 'images';

        $id = (string) Str::uuid();
        DB::table('journey_tests')->where('user_id', $user->id)->whereNull('finished_at')->where('expires_at', '<', now())->delete();
        DB::table('journey_tests')->insert([
            'id' => $id, 'user_id' => $user->id, 'stage' => $stage, 'kind' => $words ? 'look' : 'sentences', 'items' => json_encode($items),
            'expires_at' => now()->addMinutes((int) config('journey.test.ttl_minutes')), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['id' => $id, 'kind' => $words ? 'look' : 'sentences']
            + ($words ? ['words' => $this->look->only($user, $items)] : ['sentences' => $this->sentences->only($user, $items)])
            + ['pass' => ['right' => (int) config('journey.test.right'), 'reaction_ms' => (int) config('journey.test.reaction_ms')]];
    }

    /** Checked before grading, so a wrong id never spends a speech call. 404 = not theirs, unknown or expired. */
    public function check(User $user, string $id, string $kind, int|string $item): void
    {
        $test = $this->open($user, $id);
        abort_unless($test->kind === $kind && in_array((string) $item, array_map(strval(...), json_decode($test->items, true)), true), 422, 'Eso no está en la prueba.');
    }

    /** Keeps the first answer of an item; later ones are practice like any other. */
    public function record(string $id, int|string $item, string $result, ?int $reactionMs): void
    {
        DB::table('journey_test_answers')->insertOrIgnore(['test_id' => $id, 'item' => (string) $item, 'result' => $result,
            'reaction_ms' => $reactionMs, 'created_at' => now()]);
    }

    public function finish(User $user, string $id): array
    {
        $test = $this->open($user, $id);
        $limit = (int) config('journey.test.reaction_ms');
        $need = (int) config('journey.test.right');
        $total = count(json_decode($test->items, true));
        $talked = $this->journey->talked($user, (int) $test->stage);

        [$right, $avg, $passed] = DB::transaction(function () use ($user, $test, $limit, $need, $talked) {
            // Closed first: of two calls at once only one goes on.
            $closed = DB::table('journey_tests')->where('id', $test->id)->whereNull('finished_at')->update(['finished_at' => now(), 'updated_at' => now()]);
            abort_unless($closed === 1, 422, 'Esa prueba ya terminó.');

            $times = DB::table('journey_test_answers')->where('test_id', $test->id)->where('result', 'right')->pluck('reaction_ms');
            // A right answer without a time counts as the limit: leaving the times out cannot make a test pass.
            $avg = $times->isEmpty() ? null : (int) round($times->avg(fn ($ms) => $ms ?? $limit));
            $passed = $times->count() >= $need && $avg < $limit && $talked;
            DB::table('journey_tests')->where('id', $test->id)->update(['right' => $times->count(), 'avg_reaction_ms' => $avg, 'passed' => $passed]);
            $next = (int) $test->stage + 1;
            if ($passed && config("journey.stages.{$next}") !== null) {
                DB::table('journeys')->insertOrIgnore(['user_id' => $user->id, 'stage' => 1, 'created_at' => now(), 'updated_at' => now()]);
                // Only from the stage of this test: an old one can never skip a stage.
                DB::table('journeys')->where('user_id', $user->id)->where('stage', $test->stage)->update(['stage' => $next, 'updated_at' => now()]);
            }

            return [$times->count(), $avg, $passed];
        });
        $stage = $this->journey->stageCard($user, $this->journey->stage($user));

        return ['passed' => $passed, 'right' => $right, 'total' => $total, 'avg_reaction_ms' => $avg,
            'message' => match (true) {
                $passed => "¡Aprobaste! Ahora: {$stage['title']}.",
                $right < $need => "Acertaste {$right} de {$total} y hacen falta {$need}. Practica un poco y repítela cuando quieras.",
                $avg >= $limit => "¡Muy bien, {$right} de {$total}! Ahora más rápido: tardaste ".JourneySuggestions::seconds($avg).' s de media y hay que bajar de '.JourneySuggestions::seconds($limit).'.',
                default => "¡{$right} de {$total} y rápido! Solo te falta hablar un rato con Brainy y repetir la prueba.",
            },
            'stage' => $stage];
    }

    private function open(User $user, string $id): object
    {
        $test = DB::table('journey_tests')->where('id', strtolower($id))->where('user_id', $user->id)->first();
        abort_unless($test, 404);
        abort_if($test->finished_at !== null, 422, 'Esa prueba ya terminó.');
        abort_if(CarbonImmutable::parse($test->expires_at)->isPast(), 404, 'Esa prueba ya caducó. Empieza otra.');

        return $test;
    }
}
