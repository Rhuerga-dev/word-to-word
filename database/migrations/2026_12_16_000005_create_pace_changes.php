<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Adaptive pace (plan-modulos F1): every change of daily_new and why. New table only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pace_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('from_daily');
            $table->unsignedSmallInteger('to_daily');
            $table->boolean('auto');                       // daily_new_auto after the change
            $table->string('reason', 24);                  // carry_over | weekly | user
            $table->float('accuracy')->nullable();         // weekly review accuracy 0-1, when it applies
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pace_changes');
    }
};
