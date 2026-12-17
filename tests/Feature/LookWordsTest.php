<?php

namespace Tests\Feature;

use App\Services\LookWords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** «Mira y dilo» (decision 11): sanity checks on the curated list in database/data/look_words.php. */
class LookWordsTest extends TestCase
{
    use RefreshDatabase;

    private const GENERIC = ['thing', 'things', 'animal', 'object', 'stuff', 'something', 'it', 'this', 'that'];

    public function test_every_entry_is_well_formed_and_tight(): void
    {
        $list = (new LookWords)->all();
        $this->assertNotEmpty($list);

        foreach ($list as $word => $entry) {
            $this->assertSame(mb_strtolower(trim($word)), $word, "key «{$word}» must be lowercase");
            $this->assertIsArray($entry['accept'] ?? null, "«{$word}» needs an accept list");
            $this->assertContains($word, $entry['accept'], "«{$word}» must accept itself");
            foreach ($entry['accept'] as $synonym) {
                $this->assertIsString($synonym);
                $this->assertNotSame('', trim($synonym));
                $this->assertNotContains(mb_strtolower($synonym), self::GENERIC, "«{$word}» accepts a generic word");
            }
        }
    }

    /**
     * Every curated word exists in course 1 with an emoji. Checked against a snapshot of course 1
     * (tests/fixtures/look_words_emoji.json, word → emoji), because the test database starts empty.
     */
    public function test_every_curated_word_has_an_emoji_in_course_1(): void
    {
        $snapshot = json_decode(file_get_contents(base_path('tests/fixtures/look_words_emoji.json')), true);

        foreach (array_keys((new LookWords)->all()) as $word) {
            $this->assertArrayHasKey($word, $snapshot, "«{$word}» is not a course-1 word with an emoji");
            $this->assertNotSame('', trim((string) $snapshot[$word]), "«{$word}» has an empty emoji");
        }
    }

    /** Same check against the real database, when it has course-1 words (never in a fresh test database). */
    public function test_every_curated_word_has_an_emoji_in_the_database_when_loaded(): void
    {
        if (! DB::table('words')->where('course_id', LookWords::COURSE_ID)->exists()) {
            $this->markTestSkipped('No course-1 words loaded.');
        }
        $emoji = DB::table('words')->where('course_id', LookWords::COURSE_ID)->pluck('emoji', 'word');

        foreach (array_keys((new LookWords)->all()) as $word) {
            $this->assertNotSame('', trim((string) ($emoji[$word] ?? '')), "«{$word}» has no emoji in course 1");
        }
    }

    public function test_only_course_1_and_only_with_an_emoji(): void
    {
        $look = new LookWords(['dog' => ['accept' => ['dog', 'puppy']]]);

        $this->assertSame(['dog', 'puppy'], $look->accepted(1, 'Dog', '🐕'));
        $this->assertNull($look->accepted(2, 'dog', '🐕'));
        $this->assertNull($look->accepted(1, 'dog', null));
        $this->assertNull($look->accepted(1, 'dog', ' '));
        $this->assertNull($look->accepted(1, 'cat', '🐱'));
        $this->assertNotSame($look->version(), (new LookWords(['dog' => ['accept' => ['dog']]]))->version());
    }
}
