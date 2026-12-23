<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Path stage 3: one row per spoken sentence, with its times and what was missing. New table only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sentence_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('sentence', 60);                          // key of database/data/look_sentences.php
            $table->string('result', 8);                             // right | almost | wrong | skipped
            $table->string('missing', 8)->nullable();                // almost: is | ing | subject
            $table->unsignedSmallInteger('reaction_ms')->nullable();
            $table->unsignedSmallInteger('speak_ms')->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'sentence', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sentence_attempts');
    }
};
