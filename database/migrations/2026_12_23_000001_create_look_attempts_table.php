<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** «Mira y dilo»: one row per answer, with how long it took to react and to say the word. New table only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('look_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('word_id')->constrained()->cascadeOnDelete();
            $table->string('result', 8);                            // right | wrong | skipped
            $table->unsignedSmallInteger('reaction_ms')->nullable(); // picture on screen → starts to speak
            $table->unsignedSmallInteger('speak_ms')->nullable();    // starts to speak → stops
            $table->unsignedTinyInteger('score')->nullable();        // pronunciation 0-100, only when right
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'word_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('look_attempts');
    }
};
