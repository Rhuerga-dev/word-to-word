<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daily caps (plan-modulos F1, used from F4): how many AI calls of each kind were spent per learner and day.
 * user_id = 0 is the whole app (global cap), so there is no foreign key. New table only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_counters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->default(0);   // 0 = whole app
            $table->string('name', 24);                          // speak_review_ai | coach_ai …
            $table->date('day');
            $table->unsignedInteger('count')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'name', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_counters');
    }
};
