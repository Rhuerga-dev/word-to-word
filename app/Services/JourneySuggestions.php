<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One suggestion at a time, from rules over the learner's own numbers (config journey.suggest). No AI. `why` always says the
 * numbers. With too little data there is none. They only propose practice (or the test when it is open): never a stage.
 *
 * Order: ready for the test → a piece that is missing again and again → a word failed again and again → a weak sound → slow.
 * Refused = the same one is not offered for 7 days. Accepted = it stays, marked, for the rest of the learner's day.
 */
class JourneySuggestions
{
    /** Codes worth a suggestion → what is said. */
    private const PIECES = [
        'am' => ['Repite las frases con «am».', 'Te faltó'], 'is' => ['Repite las frases con «is».', 'Te faltó'], 'are' => ['Repite las frases con «are».', 'Te faltó'],
        'ing' => ['Repite las frases que terminan en «-ing».', 'Te faltó el «-ing»'], 's' => ['Repite las frases con «he» y «she»: el verbo lleva -s.', 'Te faltó la -s'],
        'article' => ['Repite las frases con «a», «an» y «the».', 'Te faltó'],
        'dont' => ["Repite las frases con «don't».", 'Te faltó'], 'doesnt' => ["Repite las frases con «doesn't».", 'Te faltó'],
    ];

    /** @param  array{day: CarbonImmutable, stage: int, practice: string, ready: bool}  $now */
    public function current(User $user, array $now): ?array
    {
        $answered = DB::table('journey_suggestions')->where('user_id', $user->id)->get()->keyBy('suggestion');
        foreach ($this->rules($user, $now) as $s) {
            $a = $answered->get($s['id']);
            $days = $a ? (int) round(CarbonImmutable::parse($a->day, config('vocab.timezone'))->diffInDays($now['day'], false)) : null;
            if ($a && ! $a->accepted && $days < (int) config('journey.suggest.refused_days', 7)) {
                continue;
            }

            return $s + ['accepted' => $a && $a->accepted && $days === 0];
        }

        return null;
    }

    /** Only the one being offered can be answered: an old or invented id changes nothing. */
    public function answer(User $user, string $id, bool $accept, ?array $offered, CarbonImmutable $day): void
    {
        if ($offered === null || $offered['id'] !== $id) {
            return;
        }
        DB::table('journey_suggestions')->updateOrInsert(['user_id' => $user->id, 'suggestion' => $id], ['accepted' => $accept, 'day' => $day->toDateString()]);
    }

    /** The piece of an accepted «missing-…» of today: the next round starts with those sentences. */
    public function acceptedPiece(User $user, CarbonImmutable $day): ?string
    {
        $id = DB::table('journey_suggestions')->where('user_id', $user->id)->where('accepted', true)->where('day', $day->toDateString())
            ->where('suggestion', 'like', 'missing-%')->value('suggestion');

        return $id ? substr($id, strlen('missing-')) : null;
    }

    /** 3200 → «3,2». */
    public static function seconds(int $ms): string
    {
        return rtrim(rtrim(number_format($ms / 1000, 1, ',', ''), '0'), ',');
    }

    /** @return iterable<array{id: string, text: string, why: string, action: string}> from the most to the least important */
    private function rules(User $user, array $now): iterable
    {
        $c = config('journey.suggest');
        $since = now()->subDays((int) $c['window_days']);
        $latest = fn (PracticeLog $log): Collection => $log->rows($user)->where('created_at', '>=', $since)->orderByDesc('id')->limit((int) $c['last_answers'])->get();
        $practice = $latest($now['practice'] === 'images' ? PracticeLog::words() : PracticeLog::sentences());
        $enough = (int) $c['min_answers'];

        $ten = $practice->take(10);
        $right = $ten->where('result', 'right');
        $avg = self::average($right);
        if ($now['ready'] && $practice->count() >= $enough && $right->count() >= (int) config('journey.test.right') && $avg !== null && $avg < (int) config('journey.test.reaction_ms')) {
            yield ['id' => "test-{$now['stage']}", 'text' => 'Ya puedes hacer la prueba de esta etapa.',
                'why' => "Acertaste {$right->count()} de tus últimas 10 y tardas ".self::seconds($avg).' s.', 'action' => 'test'];
        }

        // Skipped ones say nothing about what was missing.
        $sentences = $latest(PracticeLog::sentences())->where('result', '!=', 'skipped');
        $n = $sentences->count();
        foreach ($sentences->whereNotNull('missing')->countBy('missing')->sortDesc() as $code => $times) {
            if (isset(self::PIECES[$code]) && $n >= $enough && $times >= (int) $c['missing_times'] && $times / $n >= (float) $c['missing_share']) {
                [$text, $what] = self::PIECES[$code];
                yield ['id' => "missing-{$code}", 'text' => $text, 'why' => "{$what} en {$times} de tus últimas {$n} frases.", 'action' => 'sentences'];
            }
        }

        yield from $this->failedItems($user, (int) $c['item_fails']);

        // The count of a sound adds up for ever, so only one that failed again these days.
        $sound = DB::table('phoneme_errors')->where('user_id', $user->id)->whereNull('mastered_on')->whereNotNull('last_word')
            ->where('updated_at', '>=', $since)->where('count', '>=', (int) $c['sound_fails'])->orderByDesc('count')->first();
        if ($sound) {
            yield ['id' => "sound-{$sound->phoneme}", 'text' => "Practica un sonido que te cuesta, el de «{$sound->last_word}».",
                'why' => "Te ha salido flojo {$sound->count} veces.", 'action' => 'sounds'];
        }

        $timed = $practice->where('result', 'right')->whereNotNull('reaction_ms');
        $avg = self::average($timed);
        if ($timed->count() >= $enough && $avg >= (int) $c['slow_ms']) {
            yield ['id' => 'slow', 'text' => 'Repite lo que ya sabes, pero más rápido.',
                'why' => 'Tardas '.self::seconds($avg)." s de media en tus últimos {$timed->count()} aciertos; la meta es bajar de ".self::seconds((int) config('journey.test.reaction_ms')).'.',
                'action' => $now['practice']];
        }
    }

    /** The word or sentence failed most times lately, if the last answer was not right either. */
    private function failedItems(User $user, int $min): iterable
    {
        $days = (int) config('journey.mistake_days', 14);
        $found = [];
        foreach (['word' => PracticeLog::words(), 'sentence' => PracticeLog::sentences()] as $kind => $log) {
            $item = $kind === 'word' ? 'word_id' : 'sentence';
            foreach ($log->rows($user)->where('created_at', '>=', now()->subDays($days))->orderBy('id')->get()->groupBy($item) as $id => $rows) {
                $fails = $rows->where('result', '!=', 'right')->count();
                if ($fails >= $min && $rows->last()->result !== 'right') {
                    $found[] = [$kind, $id, $fails];
                }
            }
        }
        usort($found, fn ($a, $b) => $b[2] <=> $a[2]);
        foreach ($found as [$kind, $id, $fails]) {
            $name = $kind === 'word' ? DB::table('words')->where('id', $id)->value('word') : (app(SentencePractice::class)->get((string) $id)['text'] ?? null);
            if ($name !== null) {
                yield ['id' => "{$kind}-{$id}", 'text' => 'Repasa '.($kind === 'word' ? 'la palabra' : 'la frase').' «'.rtrim($name, '.').'».',
                    'why' => "La fallaste {$fails} veces en los últimos {$days} días.", 'action' => 'mistakes'];
            }
        }
    }

    private static function average(Collection $rows): ?int
    {
        $ms = $rows->whereNotNull('reaction_ms')->avg('reaction_ms');

        return $ms === null ? null : (int) round($ms);
    }
}
