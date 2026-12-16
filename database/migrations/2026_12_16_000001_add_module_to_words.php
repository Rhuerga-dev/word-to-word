<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modules (plan-modulos F1): every «general» word gets a module number, 100 words per module, by frequency.
 *
 * - Per course: each course numbers its own modules from 1.
 * - Only general words: not freelance, family, personal (added by one learner) or unit-only words
 *   (same list as LevelService::general()). Those stay with module = null.
 * - Order: rank, then id (so two words with the same rank always land in the same place).
 * - Stable: this only fills words that have no module yet. Words added later go to the last module
 *   (ModuleService::assignMissing); nothing is ever renumbered.
 *
 * Self-contained on purpose (no app classes): a migration must keep working even if the code changes later.
 * Only adds a column and fills it; down() drops it.
 */
return new class extends Migration
{
    private const SIZE = 100;

    private const EXCLUDED = ['freelance', 'family', 'personal', 'unit'];

    public function up(): void
    {
        Schema::table('words', function (Blueprint $table) {
            $table->unsignedSmallInteger('module')->nullable();
            $table->index('module');   // not (course_id, module): it would block undoing the courses migration on SQLite
        });

        DB::transaction(function () {
            foreach (DB::table('words')->distinct()->pluck('course_id') as $courseId) {
                $ids = DB::table('words')->where('course_id', $courseId)->whereNull('module')
                    ->whereNotIn('source', self::EXCLUDED)
                    ->orderBy('rank')->orderBy('id')->pluck('id');
                foreach ($ids->chunk(self::SIZE)->values() as $i => $chunk) {
                    DB::table('words')->whereIn('id', $chunk->values()->all())->update(['module' => $i + 1]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('words', function (Blueprint $table) {
            $table->dropIndex(['module']);
        });
        Schema::table('words', function (Blueprint $table) {
            $table->dropColumn('module');
        });
    }
};
