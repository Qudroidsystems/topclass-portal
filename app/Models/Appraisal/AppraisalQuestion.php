<?php

namespace App\Models\Appraisal;

use Illuminate\Database\Eloquent\Model;

class AppraisalQuestion extends Model
{
    protected $table = 'appraisal_questions';
    protected $guarded = ['id'];
    protected $casts = ['options' => 'array', 'required' => 'boolean'];

    public const TYPES = [
        'text'     => 'Written answer',
        'rating'   => 'Self-rating (1–5)',
        'yesno'    => 'Yes / No + explanation',
        'number'   => 'Number',
        'choice'   => 'Choose one option',
        'evidence' => 'Answer + file upload',
    ];
}
