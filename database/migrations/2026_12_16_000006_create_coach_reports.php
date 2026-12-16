<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Weekly coach (plan-modulos F1, used from F7): one report per learner and week. New table only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coach_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('week_start');
            $table->text('stats')->nullable();      // JSON: the numbers the rules looked at
            $table->text('advice')->nullable();     // the tip shown to the learner
            $table->text('exercises')->nullable();  // JSON: the 5 exercises
            $table->boolean('ai')->default(false);  // true = the advice was written by the AI
            $table->timestamps();
            $table->unique(['user_id', 'week_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coach_reports');
    }
};
