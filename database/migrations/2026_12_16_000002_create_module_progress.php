<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Modules (plan-modulos F1): one row per learner, course and module they have reached. New table only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('course_id');
            $table->unsignedSmallInteger('module');
            $table->string('status', 10);                         // current | passed | skipped
            $table->string('via', 12)->nullable();                // passed: test | legacy; skipped: placement
            $table->unsignedTinyInteger('best_score')->nullable(); // best module test score, 0-100
            $table->unsignedSmallInteger('attempts')->default(0);  // module tests taken
            $table->text('missed')->nullable();                   // JSON list of word ids failed in the last test
            $table->timestamp('passed_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'course_id', 'module']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_progress');
    }
};
