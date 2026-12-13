<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Teacher Performance & Appraisal.
 *
 *  teacher_observations   lesson observations (lecture quality, rated per criterion)
 *  teacher_lesson_checks  spot checks of scheduled lessons (taught / late / absent)
 *  appraisal_cycles       an appraisal period set up by the admin
 *  appraisal_questions    the questions teachers answer for a cycle
 *  appraisals             one per teacher per cycle (status, scores, review)
 *  appraisal_answers      a teacher's answer to one question (+ reviewer score)
 */
return new class extends Migration
{
    private array $permissions = [
        'View teacher-performance'    => 'Teacher Performance',
        'Record teacher-observation'  => 'Teacher Performance',
        'Manage teacher-appraisal'    => 'Teacher Appraisal',
        'Review teacher-appraisal'    => 'Teacher Appraisal',
        'View my-appraisal'           => 'My Appraisal',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('teacher_observations')) {
            Schema::create('teacher_observations', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('teacher_id')->index();      // users.id
                $t->unsignedBigInteger('observer_id')->nullable();  // users.id
                $t->date('observed_on');
                $t->unsignedBigInteger('session_id')->nullable();
                $t->unsignedBigInteger('term_id')->nullable();
                $t->unsignedBigInteger('schoolclass_id')->nullable();
                $t->unsignedBigInteger('subject_id')->nullable();
                $t->string('topic')->nullable();
                $t->unsignedSmallInteger('minutes_late')->nullable();
                $t->json('ratings')->nullable();                    // {criterion_key: 1..5}
                $t->decimal('overall', 3, 2)->nullable();           // average of ratings (1..5)
                $t->text('strengths')->nullable();
                $t->text('improvements')->nullable();
                $t->text('comments')->nullable();
                $t->boolean('shared_with_teacher')->default(true);
                $t->timestamps();
                $t->index(['session_id', 'term_id']);
            });
        }

        if (!Schema::hasTable('teacher_lesson_checks')) {
            Schema::create('teacher_lesson_checks', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('teacher_id')->index();
                $t->unsignedBigInteger('checked_by')->nullable();
                $t->date('check_date');
                $t->string('period', 60)->nullable();
                $t->unsignedBigInteger('session_id')->nullable();
                $t->unsignedBigInteger('term_id')->nullable();
                $t->unsignedBigInteger('schoolclass_id')->nullable();
                $t->unsignedBigInteger('subject_id')->nullable();
                $t->string('status', 20)->default('taught');        // taught | late | absent | substituted | excused
                $t->unsignedSmallInteger('minutes_late')->nullable();
                $t->string('note', 500)->nullable();
                $t->timestamps();
                $t->index(['session_id', 'term_id']);
            });
        }

        if (!Schema::hasTable('appraisal_cycles')) {
            Schema::create('appraisal_cycles', function (Blueprint $t) {
                $t->id();
                $t->string('title');
                $t->unsignedBigInteger('session_id')->nullable();
                $t->unsignedBigInteger('term_id')->nullable();
                $t->date('opens_on')->nullable();
                $t->date('closes_on')->nullable();
                $t->string('status', 20)->default('draft');         // draft | open | closed
                $t->text('instructions')->nullable();
                $t->json('weights')->nullable();                    // metric key => weight
                $t->json('teacher_ids')->nullable();                // null = every teacher with an assignment
                $t->boolean('show_scorecard')->default(true);       // teachers see their own metrics
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('appraisal_questions')) {
            Schema::create('appraisal_questions', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('cycle_id')->index();
                $t->string('section', 120)->nullable();
                $t->text('question');
                $t->text('help')->nullable();
                $t->string('type', 20)->default('text');            // text | rating | yesno | number | choice | evidence
                $t->json('options')->nullable();
                $t->boolean('required')->default(true);
                $t->unsignedSmallInteger('max_score')->default(5);  // points the reviewer can award
                $t->unsignedInteger('position')->default(0);
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('appraisals')) {
            Schema::create('appraisals', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('cycle_id')->index();
                $t->unsignedBigInteger('teacher_id')->index();
                $t->string('status', 20)->default('draft');         // draft | submitted | returned | reviewed | acknowledged
                $t->timestamp('submitted_at')->nullable();
                $t->unsignedBigInteger('reviewer_id')->nullable();
                $t->timestamp('reviewed_at')->nullable();
                $t->json('metrics')->nullable();                    // scorecard snapshot at review time
                $t->decimal('metrics_score', 5, 2)->nullable();
                $t->decimal('answers_score', 5, 2)->nullable();
                $t->decimal('final_score', 5, 2)->nullable();
                $t->string('rating', 40)->nullable();
                $t->text('reviewer_comment')->nullable();
                $t->text('return_reason')->nullable();
                $t->json('goals')->nullable();                      // [{goal, due}]
                $t->text('teacher_comment')->nullable();
                $t->timestamp('acknowledged_at')->nullable();
                $t->timestamps();
                $t->unique(['cycle_id', 'teacher_id']);
            });
        }

        if (!Schema::hasTable('appraisal_answers')) {
            Schema::create('appraisal_answers', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('appraisal_id')->index();
                $t->unsignedBigInteger('question_id')->index();
                $t->longText('answer')->nullable();
                $t->unsignedTinyInteger('self_rating')->nullable();
                $t->string('file_path')->nullable();
                $t->string('file_name')->nullable();
                $t->decimal('reviewer_score', 5, 2)->nullable();
                $t->text('reviewer_note')->nullable();
                $t->timestamps();
                $t->unique(['appraisal_id', 'question_id']);
            });
        }

        $this->seedPermissions();
    }

    private function seedPermissions(): void
    {
        if (!Schema::hasTable('permissions')) return;
        $now = now();
        $ids = [];
        foreach ($this->permissions as $name => $title) {
            $id = DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->value('id')
                ?? DB::table('permissions')->insertGetId(['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
            if (Schema::hasColumn('permissions', 'title')) DB::table('permissions')->where('id', $id)->update(['title' => $title]);
            $ids[$name] = $id;
        }

        if (Schema::hasTable('roles') && Schema::hasTable('role_has_permissions')) {
            $admin = DB::table('roles')->whereIn('name', ['Super Admin', 'Admin', 'Administrator', 'super-admin', 'admin'])->pluck('id');
            foreach ($admin as $rid) foreach ($ids as $pid) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $pid, 'role_id' => $rid]);
            }
            // Teachers answer their own appraisal
            $teacherRoles = DB::table('roles')->where(fn ($q) => $q->where('name', 'like', '%teacher%')->orWhere('name', 'like', '%staff%'))->pluck('id');
            foreach ($teacherRoles as $rid) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $ids['View my-appraisal'], 'role_id' => $rid]);
            }
        }
        try { app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions(); } catch (\Throwable $e) {}
    }

    public function down(): void
    {
        foreach (['appraisal_answers', 'appraisals', 'appraisal_questions', 'appraisal_cycles', 'teacher_lesson_checks', 'teacher_observations'] as $t) {
            Schema::dropIfExists($t);
        }
        if (Schema::hasTable('permissions')) {
            $ids = DB::table('permissions')->whereIn('name', array_keys($this->permissions))->pluck('id');
            if (Schema::hasTable('role_has_permissions')) DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
            if (Schema::hasTable('model_has_permissions')) DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }
    }
};
