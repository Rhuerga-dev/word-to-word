<?php

namespace App\Services;

use App\Models\Course;
use Illuminate\Support\Str;

/**
 * «Mira y dilo» (docs/plan-modulos.md, decision 11): the curated list of words a learner can name from their emoji.
 *
 * - Only course 1 (learning English): the list is keyed by the English word.
 * - A word qualifies when it is in the list AND has an emoji in words.emoji.
 * - The list lives in database/data/look_words.php. Tests can bind their own instance with another list.
 */
class LookWords
{
    public const COURSE_ID = Course::DEFAULT_ID;

    /** @var array<string, array{accept: list<string>}> */
    private array $list;

    /** @param  array<string, array{accept: list<string>}>|null  $list  null = the curated file */
    public function __construct(?array $list = null)
    {
        $this->list = $list ?? require database_path('data/look_words.php');
    }

    /** @return array<string, array{accept: list<string>}> */
    public function all(): array
    {
        return $this->list;
    }

    /** Synonyms accepted for this word, or null when the word cannot be used in look mode. */
    public function accepted(int $courseId, string $word, ?string $emoji): ?array
    {
        if ($courseId !== self::COURSE_ID || trim((string) $emoji) === '') {
            return null;
        }
        $entry = $this->list[mb_strtolower(trim($word))] ?? null;

        return $entry === null ? null : array_values($entry['accept'] ?? []);
    }

    public function allows(int $courseId, string $word, ?string $emoji): bool
    {
        return $this->accepted($courseId, $word, $emoji) !== null;
    }

    /**
     * The real photo of a word (public/look/<word>.jpg, credits in public/look/credits.json), or null = the emoji.
     * The file's date goes in the URL, so a replaced photo is never served from the phone's cache.
     */
    public function photo(string $word): ?string
    {
        $file = 'look/'.Str::slug($word).'.jpg';
        $path = public_path($file);

        return is_file($path) ? rtrim((string) config('app.url'), '/').'/'.$file.'?v='.filemtime($path) : null;
    }

    /** Changes whenever the list changes (part of the module pack version, so phones download again). */
    public function version(): string
    {
        return substr(sha1(json_encode($this->list)), 0, 12);
    }
}
