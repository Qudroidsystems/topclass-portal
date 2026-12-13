<?php

namespace App\Models\Appraisal;

use Illuminate\Database\Eloquent\Model;

class AppraisalCycle extends Model
{
    protected $table = 'appraisal_cycles';
    protected $guarded = ['id'];
    protected $casts = ['weights' => 'array', 'teacher_ids' => 'array', 'show_scorecard' => 'boolean', 'opens_on' => 'date', 'closes_on' => 'date'];

    /** Default weight of each part of the final appraisal score. */
    public const DEFAULT_WEIGHTS = ['metrics' => 60, 'answers' => 40];

    public function questions() { return $this->hasMany(AppraisalQuestion::class, 'cycle_id')->orderBy('position'); }
    public function appraisals() { return $this->hasMany(Appraisal::class, 'cycle_id'); }

    public function isOpen(): bool
    {
        if ($this->status !== 'open') return false;
        $today = now()->startOfDay();
        if ($this->opens_on && $today->lt($this->opens_on)) return false;
        if ($this->closes_on && $today->gt($this->closes_on)) return false;
        return true;
    }

    public function includesTeacher(int $userId): bool
    {
        return empty($this->teacher_ids) || in_array($userId, array_map('intval', $this->teacher_ids), true);
    }

    /** A sensible starter set an admin can load and edit. */
    public static function recommendedQuestions(): array
    {
        return [
            ['Teaching & Learning', 'Describe the topics you covered this term in each class. Were all scheme-of-work topics completed? If not, what remains and why?', 'text', 10],
            ['Teaching & Learning', 'Which teaching methods worked best for your students this term? Give one specific example.', 'text', 5],
            ['Teaching & Learning', 'Rate how well you delivered your lessons this term.', 'rating', 5],
            ['Student Results', 'Explain the results of your weakest class or subject this term. What do you think caused it?', 'text', 10],
            ['Student Results', 'What have you done (or will you do) to help students who failed your subject?', 'text', 10],
            ['Student Results', 'Name students who made outstanding progress and how you supported them.', 'text', 5],
            ['Attendance & Punctuality', 'Explain any days you were absent or late this term.', 'text', 5],
            ['Attendance & Punctuality', 'Did you miss any of your scheduled lessons? How were they covered?', 'text', 5],
            ['Records & Duties', 'Were all your lesson notes submitted and approved on time?', 'yesno', 5],
            ['Records & Duties', 'Were all your scores entered before the deadline? If not, why?', 'text', 5],
            ['Records & Duties', 'List extra duties you performed (club, sports, events, committees, supervision).', 'text', 5],
            ['Professional Growth', 'What training, course or workshop did you attend this term? Upload any certificate.', 'evidence', 5],
            ['Professional Growth', 'What support do you need from the school to perform better next term?', 'text', 0],
            ['Goals', 'Set two measurable goals for next term (e.g. "raise JSS 2 Maths pass rate from 55% to 70%").', 'text', 5],
        ];
    }
}
