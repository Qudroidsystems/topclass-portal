<?php

namespace App\Models\Appraisal;

use Illuminate\Database\Eloquent\Model;

class AppraisalAnswer extends Model
{
    protected $table = 'appraisal_answers';
    protected $guarded = ['id'];
    protected $casts = ['reviewer_score' => 'float'];

    public function question() { return $this->belongsTo(AppraisalQuestion::class, 'question_id'); }
}
