<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Review history (plan-modulos F1): one row per FSRS review, to measure weekly accuracy later. New table only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('word_id')->constrained()->cascadeOnDelete();
            $table->string('grade', 6);                            // again | hard | good | easy
            $table->string('method', 8);                           // tap | voice | spoken | test
            $table->string('result', 8)->nullable();               // spoken/test: right | partly | wrong
            $table->unsignedTinyInteger('word_score')->nullable(); // pronunciation of the word, 0-100
            $table->unsignedSmallInteger('interval_days')->nullable(); // days until the next review
            $table->date('reviewed_on');                           // the learner's study day
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'reviewed_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_logs');
    }
};
