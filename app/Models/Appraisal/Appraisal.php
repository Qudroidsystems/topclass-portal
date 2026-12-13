<?php

namespace App\Models\Appraisal;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Appraisal extends Model
{
    protected $table = 'appraisals';
    protected $guarded = ['id'];
    protected $casts = [
        'metrics' => 'array', 'goals' => 'array', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime',
        'acknowledged_at' => 'datetime', 'metrics_score' => 'float', 'answers_score' => 'float', 'final_score' => 'float',
    ];

    public const STATUSES = [
        'draft'        => 'In progress',
        'submitted'    => 'Submitted — awaiting review',
        'returned'     => 'Returned for more detail',
        'reviewed'     => 'Reviewed — awaiting acknowledgement',
        'acknowledged' => 'Completed',
    ];

    public function cycle() { return $this->belongsTo(AppraisalCycle::class, 'cycle_id'); }
    public function answers() { return $this->hasMany(AppraisalAnswer::class, 'appraisal_id'); }
    public function teacher() { return $this->belongsTo(User::class, 'teacher_id'); }

    public function canEdit(): bool
    {
        return in_array($this->status, ['draft', 'returned'], true) && $this->cycle && $this->cycle->isOpen();
    }

    public static function ratingFor(?float $score): ?string
    {
        if ($score === null) return null;
        return match (true) {
            $score >= 85 => 'Outstanding',
            $score >= 70 => 'Exceeds expectations',
            $score >= 55 => 'Meets expectations',
            $score >= 40 => 'Needs improvement',
            default      => 'Unsatisfactory',
        };
    }
}
