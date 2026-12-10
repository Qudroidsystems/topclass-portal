<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Former names of students. A row is written when a student's name is changed
 * on the edit form (e.g. after the student writes to the school about a name
 * change), or added by hand for a change made before this table existed.
 * Student searches also match these old names.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('student_name_changes')) {
            return;
        }

        Schema::create('student_name_changes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id')->index();
            $table->string('old_lastname')->nullable();
            $table->string('old_firstname')->nullable();
            $table->string('old_othername')->nullable();
            $table->string('new_lastname')->nullable();
            $table->string('new_firstname')->nullable();
            $table->string('new_othername')->nullable();
            $table->date('changed_on')->nullable();
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->timestamps();

            $table->index('old_lastname');
            $table->index('old_firstname');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_name_changes');
    }
};
