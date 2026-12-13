<?php

namespace App\Models\Appraisal;

use Illuminate\Database\Eloquent\Model;

class TeacherLessonCheck extends Model
{
    protected $table = 'teacher_lesson_checks';
    protected $guarded = ['id'];
    protected $casts = ['check_date' => 'date'];

    public const STATUSES = [
        'taught'      => 'Taught (on time)',
        'late'        => 'Taught but late',
        'absent'      => 'Absent from class',
        'substituted' => 'Substitute took the class',
        'excused'     => 'Excused (official duty)',
    ];
}
