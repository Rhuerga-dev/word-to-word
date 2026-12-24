<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The 0-100 path: the learner's stage, their stage tests, chat turns per day and answered suggestions. New tables only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journeys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('stage')->default(1);       // no row = stage 1
            $table->timestamps();
        });

        Schema::create('journey_tests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('stage');
            $table->string('kind', 10);                              // look | sentences
            $table->text('items');                                   // JSON: word ids or sentence keys
            $table->timestamp('expires_at');
            $table->timestamp('finished_at')->nullable();
            $table->unsignedTinyInteger('right')->nullable();
            $table->unsignedSmallInteger('avg_reaction_ms')->nullable();
            $table->boolean('passed')->nullable();
            $table->timestamps();
        });

        Schema::create('journey_test_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('test_id')->constrained('journey_tests')->cascadeOnDelete();
            $table->string('item', 60);
            $table->string('result', 8);                             // right | almost | wrong | skipped
            $table->unsignedSmallInteger('reaction_ms')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['test_id', 'item']);                     // only the first answer counts
        });

        // Only how many turns, never what was said. Per stage too: the test asks for the chat «during the stage».
        Schema::create('journey_talk_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day');                                     // the learner's day (SrsService::today)
            $table->unsignedTinyInteger('stage');
            $table->unsignedSmallInteger('turns')->default(0);
            $table->unique(['user_id', 'day', 'stage']);
        });

        Schema::create('journey_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('suggestion', 80);                        // missing-is, word-12, sentence-…, sound-θ, slow, test
            $table->boolean('accepted');
            $table->date('day');                                     // the learner's day of the answer
            $table->unique(['user_id', 'suggestion']);
        });
    }

    public function down(): void
    {
        foreach (['journey_suggestions', 'journey_talk_days', 'journey_test_answers', 'journey_tests', 'journeys'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
