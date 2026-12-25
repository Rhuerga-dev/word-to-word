<?php

namespace Tests\Feature;

use App\Services\LookWords;
use App\Services\SentenceParts;
use App\Services\SentencePractice;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Stages 2 and 4 of the path: the content, what must not be missing, near misses, and the comparison word by word. No network. */
class SentencePartsTest extends TestCase
{
    /** @param  array<string, int|array{0: int, 1: list<int>}>  $words  word => accuracy (0 = left out), or [accuracy, sounds] */
    private static function assessed(array $words, array $inserted = []): array
    {
        $all = [];
        foreach ($words as $w => $a) {
            [$accuracy, $sounds] = is_array($a) ? $a : [$a, []];
            $all[] = ['word' => $w, 'accuracy' => $accuracy, 'error' => $accuracy === 0 ? 'Omission' : 'None',
                'phonemes' => array_map(fn ($p) => ['phoneme' => 'x', 'accuracy' => $p], $sounds)];
        }
        foreach ($inserted as $w) {
            $all[] = ['word' => $w, 'accuracy' => 0, 'error' => 'Insertion', 'phonemes' => []];
        }

        return ['scores' => ['pron' => 90], 'words' => $all];
    }

    public function test_every_sentence_is_right_as_written_and_asks_for_each_of_its_parts(): void
    {
        $s = app(SentencePractice::class);
        $verbs = ['s', 'verb'];
        foreach ([2, 4] as $stage) {
            $this->assertCount(20, $s->all($stage));
            foreach ($s->all($stage) as $key => $x) {
                $this->assertMatchesRegularExpression('/^[a-z-]{1,60}$/', $key);
                $this->assertSame(['right', null], $s->grade($key, $x['text']), $key);
                $this->assertNotEmpty($x['picture'], $key);
                $this->assertNotEmpty($x['hint'], $key);
                $this->assertNull($s->clip($key), $key);
                if (isset($x['photo'])) {
                    $this->assertNotNull(app(LookWords::class)->photo($x['photo']), $key);
                }
                // Each word is only once: the comparison is read by word.
                $words = SentenceParts::words($x['text']);
                $this->assertSame($words, array_values(array_unique($words)), $key);
                $forms = array_map(fn ($f) => array_values($f)[0], $x['parts']);
                $this->assertSame(implode(' ', $words), implode(' ', $forms), $key);

                foreach ($x['parts'] as $code => $_) {
                    $this->assertLessThanOrEqual(8, strlen($code));
                    $without = implode(' ', array_diff_key($forms, [$code => 1]));
                    [$result, $missing] = $s->grade($key, $without);
                    $code === 'key' ? $this->assertSame('wrong', $result, $without) : $this->assertSame(['almost', in_array($code, $verbs, true) ? 'verb' : $code], [$result, $missing], $without);
                }
            }
        }
    }

    public static function said(): array
    {
        return [
            ['i-am-tired', "I'm tired", 'right', null], ['i-am-tired', 'I’m so tired.', 'right', null], ['i-am-tired', 'I tired', 'almost', 'am'], ['i-am-tired', 'I is tired', 'almost', 'am'],
            ['i-am-tired', 'I am not tired', 'wrong', null], ['i-am-tired', 'I am happy', 'wrong', null], ['i-am-tired', 'Tired', 'wrong', null],
            ['they-are-happy', "They're happy", 'right', null], ['they-are-happy', 'They is happy', 'almost', 'are'],
            ['this-is-my-car', "It's my car", 'right', null], ['this-is-my-car', 'This my car', 'almost', 'is'], ['this-is-my-car', 'This is car', 'almost', 'my'], ['this-is-my-car', 'Car', 'wrong', null],
            ['she-is-a-doctor', 'She is doctor', 'almost', 'article'], ['she-is-a-doctor', "The woman's a doctor", 'right', null],
            ['the-car-is-red', "It's red", 'right', null], ['the-car-is-red', 'Car is red', 'almost', 'article'],
            ['i-drink-coffee', 'I have coffee', 'right', null], ['i-drink-coffee', 'I drinks coffee', 'almost', 'no-s'], ['i-drink-coffee', 'I am drink coffee', 'almost', 'no-be'],
            ['i-drink-coffee', "I don't drink coffee", 'wrong', null], ['i-drink-coffee', 'I drink tea', 'wrong', null],
            ['she-works-at-night', 'She work at night', 'almost', 's'], ['she-works-at-night', 'She is working at night', 'almost', 's'], ['she-works-at-night', 'She works night', 'almost', 'at'],
            ['i-work-in-miami', 'I work Miami', 'almost', 'in'], ['he-eats-rice', 'He have rice', 'almost', 's'],
            ['i-dont-eat-meat', 'I do not eat meat', 'right', null], ['i-dont-eat-meat', 'I no eat meat', 'almost', 'dont'], ['i-dont-eat-meat', 'I eat meat', 'almost', 'dont'],
            ['he-doesnt-have-a-car', "He don't have a car", 'almost', 'doesnt'], ['he-doesnt-have-a-car', "He doesn't has a car", 'almost', 'no-s'], ['he-doesnt-have-a-car', "He doesn't have car", 'almost', 'article'],
            ['we-watch-tv', 'We watches TV', 'almost', 'no-s'], ['we-watch-tv', 'We watch television', 'right', null],
        ];
    }

    #[DataProvider('said')]
    public function test_near_misses_and_other_good_ways(string $key, string $heard, string $result, ?string $missing): void
    {
        $this->assertSame([$result, $missing], app(SentencePractice::class)->grade($key, $heard), $heard);
    }

    public function test_the_feedback_names_the_one_thing_in_spanish(): void
    {
        $s = app(SentencePractice::class);
        $this->assertSame('Casi. Te faltó «am».', $s->feedback('i-am-tired', 'almost', 'am'));
        $this->assertSame('Casi. Con «She» el verbo lleva -s: «works».', $s->feedback('she-works-at-night', 'almost', 's'));
        $this->assertSame("Casi. Con «He» se dice «doesn't».", $s->feedback('he-doesnt-have-a-car', 'almost', 'doesnt'));
        $this->assertSame('Casi. Te faltó «an».', $s->feedback('it-is-an-egg', 'almost', 'article'));
        $this->assertSame('Casi. Te faltó «the».', $s->feedback('the-car-is-red', 'almost', 'article'));
        $this->assertSame('No era eso: Yo tomo café.', $s->feedback('i-drink-coffee', 'wrong', null));
        $this->assertSame('Casi. El verbo termina en «-ing».', $s->feedback('he-is-walking', 'almost', 'ing'));
    }

    /** The comparison comes first: the transcription would «repair» the sentence, so it is not even asked. */
    public function test_the_comparison_finds_what_was_left_out_without_the_transcription(): void
    {
        $s = app(SentencePractice::class);
        $never = fn () => $this->fail('The transcription was not needed.');
        $go = fn (string $k, array $a, ?array $short = null) => $s->judge($k, fn ($t) => $t === $s->get($k)['text'] ? $a : $short, $never);

        $this->assertSame(['right', null, 90, 'I am tired.'], $go('i-am-tired', self::assessed(['i' => 95, 'am' => 90, 'tired' => 97])));
        // «I tired» against «I'm tired»: the final m is not there. «I'm tired»: it is.
        $this->assertSame(['almost', 'am', 90, 'i tired'], $go('i-am-tired', self::assessed(['i' => 95, 'am' => 0, 'tired' => 97]), self::assessed(["i'm" => [70, [100, 5]]])));
        $this->assertSame(['right', null], array_slice($go('i-am-tired', self::assessed(['i' => 40, 'am' => 0, 'tired' => 97]), self::assessed(["i'm" => [97, [100, 90]]])), 0, 2));
        $this->assertSame(['right', null], array_slice($go('the-car-is-red', self::assessed(['the' => 90, 'car' => 90, 'is' => 0, 'red' => 97]), self::assessed(["car's" => [97, [100, 90, 90]]])), 0, 2));
        $this->assertSame('is', $go('she-is-happy', self::assessed(['she' => 95, 'is' => 0, 'happy' => 97]))[1]);
        $this->assertSame('is', $go('this-is-my-car', self::assessed(['this' => 95, 'is' => 0, 'my' => 90, 'car' => 97]))[1]);
        $this->assertSame('article', $go('she-is-a-doctor', self::assessed(['she' => 95, 'is' => 90, 'a' => 0, 'doctor' => 97]))[1]);
        $this->assertSame('article', $go('the-car-is-red', self::assessed(['the' => 0, 'car' => 95, 'is' => 90, 'red' => 97]))[1]);
        // A weak «a» is normal English: only leaving it out counts.
        $this->assertSame('right', $go('she-is-a-doctor', self::assessed(['she' => 95, 'is' => 90, 'a' => 30, 'doctor' => 97]))[0]);
        // «work» for «works»: everything sounds right but the end.
        $this->assertSame(['almost', 's', 90, 'she work at night'], $go('she-works-at-night', self::assessed(['she' => 95, 'works' => [78, [100, 100, 95, 10]], 'at' => 90, 'night' => 97])));
        $this->assertSame('right', $go('she-works-at-night', self::assessed(['she' => 95, 'works' => [92, [100, 100, 95, 70]], 'at' => 90, 'night' => 97]))[0]);
        $this->assertSame('no-be', $go('i-drink-coffee', self::assessed(['i' => 95, 'drink' => 90, 'coffee' => 90], ['am']))[1]);
    }

    public function test_the_transcription_settles_what_the_comparison_cannot_know(): void
    {
        $s = app(SentencePractice::class);
        $go = fn (string $k, array $a, string $heard) => array_slice($s->judge($k, fn ($t) => $t === $s->get($k)['text'] ? $a : null, fn () => $heard), 0, 2);

        $this->assertSame(['right', null], $go('she-is-happy', self::assessed(['she' => 0, 'is' => 90, 'happy' => 95]), 'The woman is happy.'));
        $this->assertSame(['right', null], $go('i-drink-coffee', self::assessed(['i' => 95, 'drink' => 10, 'coffee' => 95]), 'I have coffee.'));
        $this->assertSame(['wrong', null], $go('i-drink-coffee', self::assessed(['i' => 95, 'drink' => 90, 'coffee' => 5]), 'I drink tea.'));
        $this->assertSame(['wrong', null], $go('i-drink-coffee', self::assessed(['i' => 95, 'drink' => 90, 'coffee' => 95], ["don't"]), "I don't drink coffee."));
        $this->assertSame(['almost', 'doesnt'], $go('he-doesnt-have-a-car', self::assessed(['he' => 95, "doesn't" => 20, 'have' => 95, 'a' => 90, 'car' => 95]), "He don't have a car."));
        $this->assertSame(['right', null], $go('i-live-in-a-house', self::assessed(['i' => 95, 'live' => 95, 'in' => 95, 'a' => 0, 'house' => 95], ['my']), 'I live in my house.'));
        // A key of two words («every night»): both are needed, and the -s still counts.
        $this->assertSame(['right', null], $go('she-reads-every-night', self::assessed(['she' => 95, 'reads' => 95, 'every' => 95, 'night' => 95]), 'She reads every night.'));
        $reads = (require database_path('data/journey_sentences.php'))[4]['she-reads-every-night'];
        $this->assertSame(['right', null], SentenceParts::grade($reads, 'She reads a book every night.'));
        $this->assertSame(['almost', 's'], SentenceParts::grade($reads, 'She read every night.'));
        $this->assertSame(['wrong', null], SentenceParts::grade($reads, 'She reads.'));
        // «It car»: the repaired transcription cannot hide that «my» was left out.
        $this->assertSame(['almost', 'my'], $go('this-is-my-car', self::assessed(['this' => 0, 'is' => 90, 'my' => 0, 'car' => 95]), "It's my car."));
        // Nothing understood by the comparison, or the service down: the text rules alone.
        $this->assertSame(['almost', 's'], $go('she-works-at-night', ['scores' => ['pron' => 0], 'words' => []], 'She work at night'));
        $this->assertSame(['almost', 'am'], array_slice($s->judge('i-am-tired', fn () => null, fn () => 'I tired'), 0, 2));
    }

    public function test_a_doubtful_final_s_is_settled_by_the_transcription(): void
    {
        $s = app(SentencePractice::class);
        $words = fn (int $final) => self::assessed(['he' => 95, 'eats' => [97, [100, 90, $final]], 'rice' => 97]);
        $judge = fn (int $final, callable $hear) => array_slice($s->judge('he-eats-rice', fn () => $words($final), $hear), 0, 2);

        $this->assertSame(['right', null], $judge(81, fn () => $this->fail('A clear -s needs no transcription.')));
        $this->assertSame(['almost', 's'], $judge(55, fn () => 'He eat rice.'));
        $this->assertSame(['right', null], $judge(46, fn () => 'He eats rice.'));
        $this->assertSame(['almost', 's'], $judge(46, fn () => throw new \RuntimeException('whisper down')));
    }
}
