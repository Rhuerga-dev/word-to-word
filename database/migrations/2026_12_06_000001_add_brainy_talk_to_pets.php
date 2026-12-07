<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Talk with Brainy" (6-dec-2026). Only adds columns to `pets` (nothing is changed or deleted):
 *  - memory: up to 3 short facts the student told Brainy (one per line, already sanitized, capped length).
 *  - talk_day / talk_turns: how many chat turns the student used that day (per-user and global daily caps).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pets', function (Blueprint $table) {
            $table->text('memory')->nullable();
            $table->date('talk_day')->nullable();
            $table->unsignedSmallInteger('talk_turns')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('pets', function (Blueprint $table) {
            $table->dropColumn(['memory', 'talk_day', 'talk_turns']);
        });
    }
};
