<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invitation codes can carry a course (e.g. es-en for English speakers).
 * Additive only: existing codes keep course_id = null, which means "the course chosen at signup, or the default".
 * If a course is ever deleted, its codes simply go back to null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invitation_codes', function (Blueprint $table) {
            $table->foreignId('course_id')->nullable()->after('note')->constrained('courses')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('invitation_codes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('course_id');
        });
    }
};
