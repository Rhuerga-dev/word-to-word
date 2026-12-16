<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Services\ModuleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** plan-modulos F1: general words get a module, 100 per module by frequency, per course; stable when words are added. */
class ModuleAssignTest extends TestCase
{
    use RefreshDatabase;

    private function words(int $courseId, int $count, string $source = 'ngsl', int $rankFrom = 1, string $prefix = 'w'): void
    {
        $now = now();
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $rows[] = ['course_id' => $courseId, 'word' => "{$prefix}{$courseId}-{$source}-".($rankFrom + $i), 'rank' => $rankFrom + $i,
                'source' => $source, 'translation' => 't', 'example' => 'an *x*', 'created_at' => $now, 'updated_at' => $now];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('words')->insert($chunk);
        }
    }

    private function runMigration(): void
    {
        $migration = include database_path('migrations/2026_12_16_000001_add_module_to_words.php');
        $migration->down();
        $migration->up();
    }

    private function perModule(int $courseId): array
    {
        return DB::table('words')->where('course_id', $courseId)->whereNotNull('module')
            ->groupBy('module')->orderBy('module')->selectRaw('module, count(*) as n')->pluck('n', 'module')
            ->map(fn ($n) => (int) $n)->all();
    }

    public function test_the_migration_gives_100_general_words_per_module_by_rank_per_course(): void
    {
        Course::create(['code' => 'es-en', 'learn' => 'es', 'from' => 'en', 'name' => 'Spanish', 'speech_locale' => 'es-US', 'active' => false]);
        // Inserted in reverse so ids do not follow rank: the order must come from rank.
        foreach (range(250, 1) as $rank) {
            $this->words(1, 1, 'ngsl', $rank);
        }
        $this->words(1, 30, 'freelance', 5000);
        $this->words(1, 20, 'family', 6000);
        $this->words(1, 5, 'personal', 900000);
        $this->words(1, 5, 'unit', 950000);
        $this->words(2, 120, 'starter');

        $this->runMigration();

        $this->assertSame([1 => 100, 2 => 100, 3 => 50], $this->perModule(1));
        $this->assertSame([1 => 100, 2 => 20], $this->perModule(2));
        $this->assertSame(0, DB::table('words')->whereIn('source', ['freelance', 'family', 'personal', 'unit'])->whereNotNull('module')->count());
        $this->assertSame(1, (int) DB::table('words')->where('course_id', 1)->where('rank', 1)->value('module'));
        $this->assertSame(1, (int) DB::table('words')->where('course_id', 1)->where('rank', 100)->value('module'));
        $this->assertSame(2, (int) DB::table('words')->where('course_id', 1)->where('rank', 101)->value('module'));
        $this->assertSame(3, (int) DB::table('words')->where('course_id', 1)->where('rank', 250)->value('module'));
    }

    public function test_same_rank_is_ordered_by_id_so_it_is_always_the_same(): void
    {
        $now = now();
        foreach (range(1, 101) as $i) {
            DB::table('words')->insert(['course_id' => 1, 'word' => "tie{$i}", 'rank' => 7, 'source' => 'ngsl', 'created_at' => $now, 'updated_at' => $now]);
        }
        $this->runMigration();

        $last = DB::table('words')->orderByDesc('id')->first();
        $this->assertSame(2, (int) $last->module);
        $this->assertSame(100, DB::table('words')->where('module', 1)->count());
    }

    public function test_new_words_go_to_the_last_module_and_nothing_is_renumbered(): void
    {
        $this->words(1, 250, 'ngsl', 10);
        $this->runMigration();
        $before = DB::table('words')->orderBy('id')->pluck('module', 'id')->all();

        // A very common word arrives later (rank 1): it does NOT push the others; it joins the last module.
        $this->words(1, 1, 'ngsl', 1, 'late');
        $this->words(1, 60, 'ngsl', 1000, 'more');
        $this->words(1, 3, 'freelance', 7000, 'more');
        $assigned = app(ModuleService::class)->assignMissing(1);

        $this->assertSame(61, $assigned);
        $this->assertSame([1 => 100, 2 => 100, 3 => 100, 4 => 11], $this->perModule(1));
        $this->assertSame(3, (int) DB::table('words')->where('word', 'late1-ngsl-1')->value('module'));
        foreach ($before as $id => $module) {
            $this->assertSame($module, DB::table('words')->where('id', $id)->value('module'));
        }
        $this->assertSame(0, app(ModuleService::class)->assignMissing(1), 'running it again changes nothing');
    }

    public function test_cefr_band_of_each_module(): void
    {
        $m = app(ModuleService::class);
        $this->assertSame('A1', $m->levelOf(1));
        $this->assertSame('A1', $m->levelOf(5));
        $this->assertSame('A2', $m->levelOf(6));
        $this->assertSame('B1', $m->levelOf(11));
        $this->assertSame('B1', $m->levelOf(20));
        $this->assertSame('B2', $m->levelOf(21));
    }
}
