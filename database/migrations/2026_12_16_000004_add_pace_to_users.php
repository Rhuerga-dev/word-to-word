<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adaptive pace (plan-modulos F1). Only adds two columns; daily_new itself is NOT touched here:
 * the 10 → 20 carry-over happens per learner in ModuleService::ensureStarted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('daily_new_auto')->default(true);      // weekly pace may change daily_new
            $table->string('grading_mode', 10)->default('word');   // word | sentence (strict mode, future)
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['daily_new_auto', 'grading_mode']);
        });
    }
};
