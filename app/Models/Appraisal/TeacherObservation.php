<?php

namespace App\Models\Appraisal;

use Illuminate\Database\Eloquent\Model;

class TeacherObservation extends Model
{
    protected $table = 'teacher_observations';
    protected $guarded = ['id'];
    protected $casts = ['ratings' => 'array', 'observed_on' => 'date', 'shared_with_teacher' => 'boolean', 'overall' => 'float'];

    /** Criteria used to rate a lesson (1 = poor … 5 = excellent). */
    public const CRITERIA = [
        'preparation'   => 'Lesson preparation & plan',
        'knowledge'     => 'Mastery of the subject',
        'delivery'      => 'Clarity of delivery',
        'engagement'    => 'Student engagement & participation',
        'management'    => 'Classroom management & discipline',
        'resources'     => 'Use of teaching aids / ICT',
        'assessment'    => 'Questioning, assessment & feedback',
        'differentiation' => 'Support for weak & strong learners',
        'time'          => 'Time management',
        'professionalism' => 'Professional conduct & appearance',
    ];
}
