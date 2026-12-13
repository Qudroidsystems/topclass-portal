<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * LMS activity log — every meaningful learner action (opening a course or
 * lesson, study time, completing lessons, quizzes, assignments, discussion).
 * Powers time-on-task, streaks, points/badges, the Learning Monitor and
 * holiday-programme tracking.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('lms_activity')) return;

        Schema::create('lms_activity', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('student_id');                 // studentRegistration.id
            $t->unsignedBigInteger('course_id')->nullable();
            $t->unsignedBigInteger('lesson_id')->nullable();
            $t->string('type', 30);                               // view_course | view_lesson | study | complete_lesson | quiz_attempt | submit_assignment | discussion
            $t->unsignedInteger('seconds')->default(0);           // study time (type = study)
            $t->unsignedSmallInteger('points')->default(0);
            $t->json('meta')->nullable();
            $t->date('activity_date');
            $t->timestamps();

            $t->index(['student_id', 'activity_date']);
            $t->index(['course_id', 'activity_date']);
            $t->index(['type', 'activity_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lms_activity');
    }
};
