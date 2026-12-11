<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Teach Brainy a word" (6b, 10-dec-2026). Only adds columns to `pets` (nothing is changed or deleted):
 *  - taught: the last words the student taught Brainy (one per line, newest first, capped), so Brainy can use them.
 *  - teach_day / teach_ai: how many answers were graded by the AI that day (per-user and global daily caps;
 *    past the cap the free keyword check grades instead).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pets', function (Blueprint $table) {
            $table->text('taught')->nullable();
            $table->date('teach_day')->nullable();
            $table->unsignedSmallInteger('teach_ai')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('pets', function (Blueprint $table) {
            $table->dropColumn(['taught', 'teach_day', 'teach_ai']);
        });
    }
};
