<?php
// app/Services/Analysis/StudentAcademicProfileService.php

namespace App\Services\Analysis;

use App\Models\Student;
use App\Support\Ranking;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Everything the Student Academic Profile page shows about one student:
 * term-by-term history, subject matrix, latest term report, attendance,
 * conduct, insights, improvement suggestions and suggested comparison peers.
 *
 * Scores come from the terminal score sheets (broadsheets); a score counts
 * only when something was entered (any CA/exam value or an absence mark).
 * Positions are computed live from the class's averages so they are never
 * stale, and students with no scores get no position.
 */
class StudentAcademicProfileService
{
    public const PASS = 40;

    public const TRAITS = [
        'punctuality' => 'Punctuality', 'neatness' => 'Neatness', 'leadership' => 'Leadership',
        'attitude' => 'Attitude', 'reading' => 'Reading', 'honesty' => 'Honesty',
        'cooperation' => 'Cooperation', 'selfcontrol' => 'Self control', 'politeness' => 'Politeness',
        'physicalhealth' => 'Physical health', 'stability' => 'Stability', 'gamesandsports' => 'Games & sports',
        'attentiveness_in_class' => 'Attentiveness', 'class_participation' => 'Class participation',
        'relationship_with_others' => 'Relationships', 'doing_assignment' => 'Assignments',
        'writing_skill' => 'Writing', 'reading_skill' => 'Reading skill', 'spoken_english_communication' => 'Spoken English',
        'hand_writing' => 'Handwriting',
    ];

    // =========================================================================
    // SEARCH
    // =========================================================================

    public function search(string $q, int $limit = 15): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) return [];

        $like  = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
        $parts = preg_split('/\s+/', $q);

        $rows = DB::table('studentRegistration')
            ->leftJoin('studentpicture', 'studentpicture.studentid', '=', 'studentRegistration.id')
            ->where(function ($w) use ($like, $parts) {
                $w->where('studentRegistration.admissionNo', 'like', $like)
                  ->orWhere(function ($n) use ($parts) {
                      foreach ($parts as $p) {
                          $pl = '%' . str_replace(['%', '_'], ['\%', '\_'], $p) . '%';
                          $n->where(fn ($x) => $x->where('studentRegistration.firstname', 'like', $pl)
                              ->orWhere('studentRegistration.lastname', 'like', $pl)
                              ->orWhere('studentRegistration.othername', 'like', $pl));
                      }
                  });
            })
            ->orderBy('studentRegistration.lastname')
            ->limit($limit * 2)
            ->get([
                'studentRegistration.id', 'studentRegistration.admissionNo', 'studentRegistration.firstname',
                'studentRegistration.lastname', 'studentRegistration.othername', 'studentRegistration.student_status',
                'studentpicture.picture',
            ])
            ->unique('id')->take($limit);

        $classes = $this->latestClasses($rows->pluck('id')->all());

        return $rows->map(fn ($r) => [
            'id'      => (int) $r->id,
            'name'    => $this->fullName($r),
            'adm'     => $r->admissionNo,
            'class'   => $classes[$r->id] ?? '',
            'status'  => $r->student_status,
            'photo'   => $this->photoUrl($r->picture),
        ])->values()->all();
    }

    // =========================================================================
    // PROFILE
    // =========================================================================

    public function build(int $studentId, bool $withPeers = true): ?array
    {
        $st = DB::table('studentRegistration')
            ->leftJoin('studentpicture', 'studentpicture.studentid', '=', 'studentRegistration.id')
            ->where('studentRegistration.id', $studentId)
            ->first(['studentRegistration.*', 'studentpicture.picture']);
        if (!$st) return null;

        $rows    = $this->scoreRows($studentId);
        $periods = $this->periods($rows);
        $latest  = $periods->last();

        $current = $this->currentEnrolment($studentId);

        $profile = [
            'student' => [
                'id'          => (int) $st->id,
                'name'        => $this->fullName($st),
                'adm'         => $st->admissionNo,
                'gender'      => $st->gender ?? null,
                'dob'         => $st->dateofbirth ?? ($st->dob ?? null),
                'status'      => $st->student_status ?? null,
                'is_leaver'   => Student::isExitStatus($st->student_status ?? null),
                'photo'       => $this->photoUrl($st->picture ?? null),
                'class'       => $current['class'] ?? ($latest['class'] ?? ''),
                'class_id'    => $current['class_id'] ?? ($latest['class_id'] ?? null),
                'term'        => $current['term'] ?? null,
                'session'     => $current['session'] ?? null,
            ],
            'periods'  => $periods->values()->all(),
            'has_data' => $periods->isNotEmpty(),
        ];

        if ($periods->isEmpty()) {
            $profile['suggestions'] = [[
                'priority' => 'info', 'category' => 'Data', 'icon' => 'ri-information-line',
                'title' => 'No scores recorded yet',
                'text' => 'Once teachers enter scores for this student, the profile, comparisons and suggestions will appear here.',
            ]];
            $profile['peers'] = $withPeers && $profile['student']['class_id']
                ? $this->peerSuggestions($studentId, null, []) : [];
            return $profile;
        }

        $matrix      = $this->subjectMatrix($rows, $periods);
        $latestRows  = $rows->where('pkey', $latest['key'])->values();
        $reports     = $rows->groupBy('pkey')->map(fn ($g, $k) => $this->termReport($g, $periods->firstWhere('key', $k)))->all();
        $report      = $reports[$latest['key']] ?? [];
        $attendance  = $this->attendance($studentId, $periods);
        $conduct     = $this->conduct($studentId, $periods);
        $mock        = $this->mockHistory($studentId);
        $insights    = $this->insights($rows, $periods, $matrix, $latestRows, $attendance);

        $profile += [
            'latest'      => $latest,
            'matrix'      => $matrix,
            'report'      => $report,
            'reports'     => $reports,
            'attendance'  => $attendance,
            'conduct'     => $conduct,
            'mock'        => $mock,
            'insights'    => $insights,
        ];
        $profile['suggestions'] = $this->suggestions($profile);
        $profile['peers'] = $withPeers ? $this->peerSuggestions($studentId, $latest, $insights['weakest'] ?? []) : [];

        return $profile;
    }

    // =========================================================================
    // DATA
    // =========================================================================

    protected function scoreRows(int $studentId): Collection
    {
        return DB::table('broadsheets')
            ->join('broadsheet_records', 'broadsheet_records.id', '=', 'broadsheets.broadsheet_record_id')
            ->join('subject', 'subject.id', '=', 'broadsheet_records.subject_id')
            ->join('schoolclass', 'schoolclass.id', '=', 'broadsheet_records.schoolclass_id')
            ->leftJoin('schoolarm', 'schoolarm.id', '=', 'schoolclass.arm')
            ->leftJoin('classcategories', 'classcategories.id', '=', 'schoolclass.classcategoryid')
            ->leftJoin('schoolterm', 'schoolterm.id', '=', 'broadsheets.term_id')
            ->leftJoin('schoolsession', 'schoolsession.id', '=', 'broadsheet_records.session_id')
            ->leftJoin('users', 'users.id', '=', 'broadsheets.staff_id')
            ->where('broadsheet_records.student_id', $studentId)
            ->orderBy('broadsheets.id')
            ->get([
                'broadsheets.id', 'broadsheets.ca1', 'broadsheets.ca2', 'broadsheets.ca3', 'broadsheets.exam',
                'broadsheets.total', 'broadsheets.cum', 'broadsheets.grade', 'broadsheets.remark',
                'broadsheets.avg as class_avg', 'broadsheets.cmin', 'broadsheets.cmax',
                'broadsheets.subject_position_class_total as pos_total', 'broadsheets.arm_position',
                'broadsheets.absent_fields', 'broadsheets.term_id',
                'broadsheet_records.session_id', 'broadsheet_records.subject_id',
                'subject.subject', 'schoolclass.id as class_id', 'schoolclass.schoolclass', 'schoolarm.arm',
                'classcategories.is_senior', 'schoolterm.term', 'schoolsession.session', 'users.name as teacher',
            ])
            ->map(function ($r) {
                $ca = [(float) $r->ca1, (float) $r->ca2, (float) $r->ca3];
                $absent = array_values(array_filter(array_map('trim', explode(',', (string) $r->absent_fields))));
                $r->entered   = (array_sum($ca) + (float) $r->exam) > 0 || !empty($absent);
                $r->ca_avg    = round(array_sum($ca) / 3, 1);
                $r->exam      = (float) $r->exam;
                $r->score     = round((float) $r->total, 1);
                $r->absent    = $absent;
                $r->is_senior = (bool) $r->is_senior;
                $r->letter    = $this->letter($r->score, $r->is_senior);
                $r->grade     = $r->grade ?: $this->fullGrade($r->score, $r->is_senior);
                $r->class_name= trim($r->schoolclass . ' ' . ($r->arm ?? ''));
                $r->pkey      = $r->session_id . '-' . $r->term_id;
                return $r;
            })
            ->filter(fn ($r) => $r->entered)
            ->keyBy(fn ($r) => $r->pkey . '-' . $r->subject_id)   // one row per period+subject
            ->values();
    }

    /** One entry per term the student has scores in, oldest first, with live class position. */
    protected function periods(Collection $rows): Collection
    {
        return $rows->groupBy('pkey')->map(function ($g, $key) {
            $f = $g->first();
            $avg = round($g->avg('score'), 1);
            [$pos, $size, $classAvg, $classTop] = $this->classStanding((int) $f->class_id, (int) $f->term_id, (int) $f->session_id, $avg);
            return [
                'key'        => $key,
                'term_id'    => (int) $f->term_id,
                'session_id' => (int) $f->session_id,
                'term'       => $f->term,
                'session'    => $f->session,
                'label'      => $this->shortTerm($f->term) . ' ' . $f->session,
                'class'      => $f->class_name,
                'class_id'   => (int) $f->class_id,
                'is_senior'  => $f->is_senior,
                'average'    => $avg,
                'total'      => round($g->sum('score'), 1),
                'subjects'   => $g->count(),
                'passed'     => $g->where('score', '>=', self::PASS)->count(),
                'failed'     => $g->where('score', '<', self::PASS)->count(),
                'a_count'    => $g->where('letter', 'A')->count(),
                'best'       => ($b = $g->sortByDesc('score')->first()) ? ['subject' => $b->subject, 'score' => $b->score] : null,
                'weakest'    => ($w = $g->sortBy('score')->first()) ? ['subject' => $w->subject, 'score' => $w->score] : null,
                'position'   => $pos,
                'position_label' => Ranking::ordinal($pos),
                'class_size' => $size,
                'class_avg'  => $classAvg,
                'class_top'  => $classTop,
                'percentile' => ($pos && $size) ? round((1 - ($pos - 1) / max(1, $size)) * 100) : null,
            ];
        })->sortBy(fn ($p) => [$p['session_id'], $p['term_id']])->values();
    }

    /** Live position in the class (all arms ranked separately — position is per arm). */
    protected function classStanding(int $classId, int $termId, int $sessionId, float $myAvg): array
    {
        $avgs = DB::table('broadsheets')
            ->join('broadsheet_records', 'broadsheet_records.id', '=', 'broadsheets.broadsheet_record_id')
            ->where('broadsheet_records.schoolclass_id', $classId)
            ->where('broadsheets.term_id', $termId)
            ->where('broadsheet_records.session_id', $sessionId)
            ->where(fn ($q) => $q->where('broadsheets.ca1', '>', 0)->orWhere('broadsheets.ca2', '>', 0)
                ->orWhere('broadsheets.ca3', '>', 0)->orWhere('broadsheets.exam', '>', 0))
            ->groupBy('broadsheet_records.student_id')
            ->selectRaw('broadsheet_records.student_id as sid, AVG(broadsheets.total) as a')
            ->pluck('a', 'sid')
            ->map(fn ($v) => round((float) $v, 1));

        if ($avgs->isEmpty()) return [null, 0, null, null];

        $higher = $avgs->filter(fn ($a) => $a > $myAvg + 0.0001)->count();
        return [$higher + 1, $avgs->count(), round($avgs->avg(), 1), $avgs->max()];
    }

    protected function subjectMatrix(Collection $rows, Collection $periods): array
    {
        $keys = $periods->pluck('key')->all();
        return $rows->groupBy('subject')->map(function ($g, $subject) use ($keys, $periods) {
            $cells = [];
            foreach ($keys as $k) {
                $r = $g->firstWhere('pkey', $k);
                $cells[$k] = $r ? ['score' => $r->score, 'grade' => $r->grade, 'letter' => $r->letter] : null;
            }
            $scores = $g->sortBy(fn ($r) => array_search($r->pkey, $keys))->pluck('score')->values();
            $last   = $scores->last();
            $prev   = $scores->count() > 1 ? $scores[$scores->count() - 2] : null;
            return [
                'subject' => $subject,
                'cells'   => $cells,
                'average' => round($scores->avg(), 1),
                'best'    => $scores->max(),
                'latest'  => $last,
                'change'  => $prev !== null ? round($last - $prev, 1) : null,
                'trend'   => $this->slope($scores->all()),
                'terms'   => $scores->count(),
            ];
        })->sortByDesc('average')->values()->all();
    }

    /**
     * Live per-subject class statistics for one class/term: average, highest,
     * lowest and every scored total (for positions). Students without a score
     * are left out, so they neither drag the average down nor take positions.
     */
    protected function classSubjectStats(int $classId, int $termId, int $sessionId): array
    {
        return DB::table('broadsheets')
            ->join('broadsheet_records', 'broadsheet_records.id', '=', 'broadsheets.broadsheet_record_id')
            ->where('broadsheet_records.schoolclass_id', $classId)
            ->where('broadsheets.term_id', $termId)
            ->where('broadsheet_records.session_id', $sessionId)
            ->where('broadsheets.total', '>', 0)
            ->get(['broadsheet_records.subject_id', 'broadsheets.total'])
            ->groupBy('subject_id')
            ->map(function ($g) {
                $t = $g->pluck('total')->map(fn ($v) => round((float) $v, 1));
                return ['avg' => round($t->avg(), 1), 'max' => $t->max(), 'min' => $t->min(), 'totals' => $t->all()];
            })->all();
    }

    protected function termReport(Collection $rows, array $period): array
    {
        $stats = $this->classSubjectStats($period['class_id'], $period['term_id'], $period['session_id']);
        $pos = function ($r) use ($stats) {
            $st = $stats[$r->subject_id] ?? null;
            if (!$st || !Ranking::hasScore($r->score)) return null;
            return Ranking::ordinal(1 + count(array_filter($st['totals'], fn ($t) => $t > $r->score + 0.0001)));
        };
        return $rows->sortBy('subject')->map(fn ($r) => [
            'subject'   => $r->subject,
            'teacher'   => $r->teacher,
            'ca1'       => (float) $r->ca1, 'ca2' => (float) $r->ca2, 'ca3' => (float) $r->ca3,
            'ca_avg'    => $r->ca_avg,
            'exam'      => $r->exam,
            'total'     => $r->score,
            'cum'       => $r->cum !== null ? round((float) $r->cum, 1) : null,
            'grade'     => $r->grade,
            'letter'    => $r->letter,
            'remark'    => $r->remark ?: $this->remark($r->letter),
            'position'  => $pos($r),
            'of'        => count($stats[$r->subject_id]['totals'] ?? []),
            'class_avg' => $stats[$r->subject_id]['avg'] ?? null,
            'highest'   => $stats[$r->subject_id]['max'] ?? null,
            'lowest'    => $stats[$r->subject_id]['min'] ?? null,
            'absent'    => $r->absent,
        ])->values()->all();
    }

    protected function attendance(int $studentId, Collection $periods): array
    {
        $out = [];
        $hasSummary = Schema::hasTable('attendance_summaries');
        $hasDaily   = Schema::hasTable('student_attendance');

        foreach ($periods as $p) {
            $row = null;
            if ($hasSummary) {
                $s = DB::table('attendance_summaries')->where('student_id', $studentId)
                    ->where('term_id', $p['term_id'])->where('session_id', $p['session_id'])->first();
                if ($s && $s->total_school_days > 0) {
                    $row = ['days' => (int) $s->total_school_days, 'present' => (int) $s->days_present, 'absent' => (int) $s->days_absent,
                        'late' => (int) $s->days_late, 'excused' => (int) $s->days_excused + (int) $s->days_sick_leave,
                        'rate' => round((float) $s->attendance_percentage, 1)];
                }
            }
            if (!$row && $hasDaily) {
                $d = DB::table('student_attendance')->where('student_id', $studentId)
                    ->where('term_id', $p['term_id'])->where('session_id', $p['session_id'])
                    ->selectRaw("COUNT(*) as n, SUM(status='present') as present, SUM(status='absent') as absent,
                                 SUM(status='late') as late, SUM(status IN ('excused','sick_leave')) as excused")
                    ->first();
                if ($d && $d->n > 0) {
                    $present = (int) $d->present + (int) $d->late;
                    $row = ['days' => (int) $d->n, 'present' => $present, 'absent' => (int) $d->absent, 'late' => (int) $d->late,
                        'excused' => (int) $d->excused, 'rate' => round($present / $d->n * 100, 1)];
                }
            }
            $out[] = ['key' => $p['key'], 'label' => $p['label'], 'average' => $p['average']] + ($row ?? ['days' => 0, 'rate' => null]);
        }

        $known = collect($out)->whereNotNull('rate');
        return [
            'terms'   => $out,
            'overall' => $known->isNotEmpty() ? round($known->avg('rate'), 1) : null,
            'latest'  => $known->last(),
        ];
    }

    protected function conduct(int $studentId, Collection $periods): array
    {
        if (!Schema::hasTable('studentpersonalityprofiles')) return [];
        $cols = Schema::getColumnListing('studentpersonalityprofiles');

        $out = [];
        foreach ($periods->reverse() as $p) {
            $r = DB::table('studentpersonalityprofiles')->where('studentid', $studentId)
                ->where('termid', $p['term_id'])->where('sessionid', $p['session_id'])
                ->orderByDesc('id')->first();
            if (!$r) continue;
            $traits = [];
            foreach (self::TRAITS as $col => $label) {
                if (in_array($col, $cols) && $r->$col !== null && $r->$col !== '') {
                    $traits[] = ['trait' => $label, 'value' => $r->$col, 'score' => $this->traitScore($r->$col)];
                }
            }
            $out[] = [
                'label'     => $p['label'],
                'traits'    => $traits,
                'teacher'   => $r->classteachercomment ?? null,
                'principal' => $r->principalscomment ?? null,
                'guidance'  => in_array('guidance_counsellor_comment', $cols) ? ($r->guidance_counsellor_comment ?? null) : null,
                'absent'    => in_array('no_of_times_school_absent', $cols) ? ($r->no_of_times_school_absent ?? null) : null,
            ];
        }
        return $out;
    }

    protected function mockHistory(int $studentId): array
    {
        if (!Schema::hasTable('broadsheetmock')) return [];
        return DB::table('broadsheetmock')
            ->join('broadsheet_records_mock', 'broadsheet_records_mock.id', '=', 'broadsheetmock.broadsheet_records_mock_id')
            ->join('subject', 'subject.id', '=', 'broadsheet_records_mock.subject_id')
            ->leftJoin('schoolterm', 'schoolterm.id', '=', 'broadsheetmock.term_id')
            ->leftJoin('schoolsession', 'schoolsession.id', '=', 'broadsheet_records_mock.session_id')
            ->where('broadsheet_records_mock.student_id', $studentId)
            ->where('broadsheetmock.total', '>', 0)
            ->get(['broadsheetmock.total', 'broadsheetmock.grade', 'subject.subject', 'schoolterm.term', 'schoolsession.session',
                   'broadsheetmock.term_id', 'broadsheet_records_mock.session_id'])
            ->groupBy(fn ($r) => $r->session_id . '-' . $r->term_id)
            ->map(fn ($g) => [
                'label'    => $this->shortTerm($g->first()->term) . ' ' . $g->first()->session,
                'average'  => round($g->avg('total'), 1),
                'subjects' => $g->sortByDesc('total')->map(fn ($r) => ['subject' => $r->subject, 'score' => round((float) $r->total, 1), 'grade' => $r->grade])->values()->all(),
                'order'    => [$g->first()->session_id, $g->first()->term_id],
            ])->sortBy('order')->values()->all();
    }

    // =========================================================================
    // INSIGHTS + SUGGESTIONS
    // =========================================================================

    protected function insights(Collection $rows, Collection $periods, array $matrix, Collection $latestRows, array $attendance): array
    {
        $avgs  = $periods->pluck('average')->all();
        $trend = $this->slope($avgs);
        $m     = collect($matrix);

        $caAvg   = round($latestRows->avg('ca_avg'), 1);
        $examAvg = round($latestRows->avg('exam'), 1);

        $scores = $latestRows->pluck('score');
        $mean   = $scores->avg();
        $sd     = $scores->count() > 1 ? round(sqrt($scores->map(fn ($x) => ($x - $mean) ** 2)->sum() / $scores->count()), 1) : 0;

        $improved = $m->whereNotNull('change')->sortByDesc('change')->first();
        $declined = $m->whereNotNull('change')->sortBy('change')->first();

        $latestBySubject = $latestRows->sortBy('score');

        return [
            'trend'           => $trend,
            'trend_label'     => $trend > 1.5 ? 'Improving' : ($trend < -1.5 ? 'Declining' : 'Steady'),
            'best_ever'       => $periods->sortByDesc('average')->first(),
            'strengths'       => $latestRows->sortByDesc('score')->take(3)->map(fn ($r) => ['subject' => $r->subject, 'score' => $r->score, 'grade' => $r->grade])->values()->all(),
            'weakest'         => $latestBySubject->take(3)->map(fn ($r) => ['subject' => $r->subject, 'score' => $r->score, 'grade' => $r->grade, 'subject_id' => $r->subject_id])->values()->all(),
            'ca_avg'          => $caAvg,
            'exam_avg'        => $examAvg,
            'ca_exam_gap'     => round($caAvg - $examAvg, 1),
            'consistency_sd'  => $sd,
            'consistency'     => $sd <= 8 ? 'Very consistent' : ($sd <= 15 ? 'Fairly consistent' : 'Uneven across subjects'),
            'most_improved'   => $improved && $improved['change'] > 0 ? $improved : null,
            'most_declined'   => $declined && $declined['change'] < 0 ? $declined : null,
            'absences'        => $latestRows->sum(fn ($r) => count($r->absent)),
            'above_class_avg' => $latestRows->filter(fn ($r) => $r->class_avg !== null && $r->score > (float) $r->class_avg)->count(),
            'subjects_latest' => $latestRows->count(),
        ];
    }

    /** Rule-based, specific improvement suggestions. */
    protected function suggestions(array $p): array
    {
        $out = [];
        $add = function ($priority, $category, $icon, $title, $text) use (&$out) {
            $out[] = compact('priority', 'category', 'icon', 'title', 'text');
        };

        $ins    = $p['insights'];
        $latest = $p['latest'];
        $name   = explode(' ', $p['student']['name'])[1] ?? $p['student']['name'];
        $senior = $latest['is_senior'];

        // Failed / weak subjects with a concrete target
        foreach ($p['report'] as $r) {
            if ($r['total'] >= 50) continue;
            $target = $r['total'] < 40 ? 40 : 50;
            $need   = round($target - $r['total'], 1);
            $why = $r['exam'] + 15 <= $r['ca_avg']
                ? 'CA is fair but the exam pulled the score down — practise past questions under timed conditions.'
                : ($r['ca_avg'] + 15 <= $r['exam']
                    ? 'Exam is fair but tests/assignments are weak — submit every assignment and revise before each test.'
                    : 'Low in both tests and exam — needs extra lessons on the foundation topics of this subject.');
            $add($r['total'] < 40 ? 'high' : 'medium', 'Subject', 'ri-book-2-line',
                "{$r['subject']}: {$r['total']}% → aim for {$target}%+",
                "Needs about {$need} more points to " . ($target == 40 ? 'pass' : 'reach a credit') . ". {$why}"
                . ($r['teacher'] ? " Speak with {$r['teacher']} for a short catch-up plan." : ''));
        }

        // Exam vs CA pattern overall
        if ($ins['ca_exam_gap'] >= 10) {
            $add('high', 'Exam technique', 'ri-timer-line', 'Exam scores trail class work by ' . $ins['ca_exam_gap'] . ' points',
                "{$name} understands topics during the term (CA avg {$ins['ca_avg']}%) but under-performs in exams (avg {$ins['exam_avg']}%). Weekly timed practice, revision timetables and exam-day routines will convert class work into exam marks.");
        } elseif ($ins['ca_exam_gap'] <= -10) {
            $add('medium', 'Continuous assessment', 'ri-task-line', 'Class tests trail exams by ' . abs($ins['ca_exam_gap']) . ' points',
                "Exam average is {$ins['exam_avg']}% but CA is only {$ins['ca_avg']}%. Missing or rushed assignments and tests are costing marks that are easy to win back.");
        }

        // Trend
        if ($ins['trend_label'] === 'Declining') {
            $add('high', 'Trend', 'ri-arrow-down-circle-line', 'Results are sliding term on term',
                'The average has fallen by about ' . abs($ins['trend']) . ' points per term. A parent–teacher meeting to find the cause (workload, distraction, health, home) is recommended.');
        } elseif ($ins['trend_label'] === 'Improving') {
            $add('good', 'Trend', 'ri-arrow-up-circle-line', 'Keep the momentum',
                'The average is rising by about ' . $ins['trend'] . ' points per term. Recognise the effort and keep the same study routine.');
        }

        if ($ins['most_declined']) {
            $d = $ins['most_declined'];
            $add('medium', 'Subject', 'ri-arrow-right-down-line', "{$d['subject']} dropped " . abs($d['change']) . ' points',
                "From the previous term to the latest. Check what changed in this subject (topics, teacher, attendance).");
        }

        // Attendance
        $att = $p['attendance']['latest'] ?? null;
        if ($att && $att['rate'] !== null && $att['rate'] < 90) {
            $add($att['rate'] < 75 ? 'high' : 'medium', 'Attendance', 'ri-calendar-close-line', "Attendance is {$att['rate']}%",
                "Missed {$att['absent']} of {$att['days']} school days" . ($att['late'] ? " and was late {$att['late']} times" : '') . '. Every missed day is lost teaching — aim for 95%+.');
        }
        if ($ins['absences'] > 0) {
            $add('high', 'Attendance', 'ri-file-forbid-line', "Missed {$ins['absences']} assessment(s) this term",
                'Absent tests or exams score zero. Arrange make-up assessments where the school allows.');
        }

        // Conduct
        $conduct = $p['conduct'][0] ?? null;
        if ($conduct) {
            $low = collect($conduct['traits'])->filter(fn ($t) => $t['score'] !== null && $t['score'] <= 2)->pluck('trait');
            if ($low->isNotEmpty()) {
                $add('medium', 'Conduct', 'ri-user-heart-line', 'Work on: ' . $low->take(3)->implode(', '),
                    'These were rated low on the latest report. Small, specific goals agreed with the class teacher usually help.');
            }
        }

        // Consistency
        if ($ins['consistency_sd'] > 15 && $ins['strengths']) {
            $add('medium', 'Balance', 'ri-scales-3-line', 'Big gap between strong and weak subjects',
                "Strong in {$ins['strengths'][0]['subject']} ({$ins['strengths'][0]['score']}%) but weak elsewhere. Move some study time from strong subjects to the weakest ones.");
        }

        // Grade boundary nudges
        foreach ($p['report'] as $r) {
            $next = $this->nextBoundary($r['total'], $senior);
            if ($next && $r['total'] >= 50 && $next['need'] <= 3) {
                $add('good', 'Quick win', 'ri-focus-3-line', "{$r['subject']}: {$next['need']} points from {$next['grade']}",
                    "Scored {$r['total']}%. A little more effort moves this to {$next['grade']}.");
            }
        }

        // Strengths
        if ($ins['strengths']) {
            $good = collect($ins['strengths'])->where('score', '>=', 60);
            if ($good->isNotEmpty()) {
                $s = $good->map(fn ($x) => "{$x['subject']} ({$x['score']}%)")->implode(', ');
                $add('good', 'Strength', 'ri-star-smile-line', 'Build on strengths', "Best subjects: {$s}. Consider clubs, competitions or olympiads in these areas.");
            } elseif ($ins['strengths'][0]['score'] < 40) {
                $s = collect($ins['strengths'])->take(2)->map(fn ($x) => "{$x['subject']} ({$x['score']}%)")->implode(' and ');
                $add('medium', 'Recovery plan', 'ri-seedling-line', 'Start the recovery with the closest subjects',
                    "{$s} are nearest to the pass mark. Early wins there rebuild confidence before tackling the harder subjects.");
            }
        }

        // Position
        if ($latest['position'] && $latest['class_size']) {
            if ($latest['position'] <= 3) {
                $add('good', 'Recognition', 'ri-trophy-line', "{$latest['position_label']} of {$latest['class_size']} in {$latest['class']}",
                    'Excellent standing — eligible for merit recognition. Keep stretching with harder practice questions.');
            } elseif ($latest['percentile'] !== null && $latest['percentile'] < 25) {
                $add('high', 'Standing', 'ri-alarm-warning-line', "In the bottom quarter of the class ({$latest['position_label']} of {$latest['class_size']})",
                    'A structured support plan (extra lessons, study buddy, weekly check-ins) is recommended for next term.');
            }
        }

        $order = ['high' => 0, 'medium' => 1, 'good' => 2, 'info' => 3];
        usort($out, fn ($a, $b) => $order[$a['priority']] <=> $order[$b['priority']]);
        return $out;
    }

    /**
     * Suggested comparison students from the latest class:
     * class leader, the students just above and below, a "study buddy"
     * who is strong where this student is weakest, and the arm-mate with
     * the most similar average last term.
     */
    protected function peerSuggestions(int $studentId, ?array $latest, array $weakest): array
    {
        if (!$latest) return [];

        $class = DB::table('broadsheets')
            ->join('broadsheet_records', 'broadsheet_records.id', '=', 'broadsheets.broadsheet_record_id')
            ->join('studentRegistration', 'studentRegistration.id', '=', 'broadsheet_records.student_id')
            ->where('broadsheet_records.schoolclass_id', $latest['class_id'])
            ->where('broadsheets.term_id', $latest['term_id'])
            ->where('broadsheet_records.session_id', $latest['session_id'])
            ->where(fn ($q) => $q->where('broadsheets.ca1', '>', 0)->orWhere('broadsheets.ca2', '>', 0)
                ->orWhere('broadsheets.ca3', '>', 0)->orWhere('broadsheets.exam', '>', 0))
            ->get(['broadsheet_records.student_id as sid', 'broadsheet_records.subject_id', 'broadsheets.total',
                   'studentRegistration.firstname', 'studentRegistration.lastname', 'studentRegistration.othername']);

        $avgs = $class->groupBy('sid')->map(fn ($g) => [
            'id'   => (int) $g->first()->sid,
            'name' => $this->fullName($g->first()),
            'avg'  => round($g->avg('total'), 1),
        ])->sortByDesc('avg')->values();

        $meIdx = $avgs->search(fn ($s) => $s['id'] === $studentId);
        $out = [];
        $push = function ($s, $reason, $icon) use (&$out, $studentId) {
            if (!$s || $s['id'] === $studentId || isset($out[$s['id']])) return;
            $out[$s['id']] = $s + ['reason' => $reason, 'icon' => $icon];
        };

        $push($avgs->first(), 'Class leader — the benchmark', 'ri-vip-crown-2-line');
        if ($meIdx !== false) {
            $push($avgs[$meIdx - 1] ?? null, 'Just above in the class — the next target', 'ri-arrow-up-line');
            $push($avgs[$meIdx + 1] ?? null, 'Just below in the class', 'ri-arrow-down-line');
        }
        if ($weak = $weakest[0] ?? null) {
            $buddy = $class->where('subject_id', $weak['subject_id'])
                ->filter(fn ($r) => (int) $r->sid !== $studentId && !isset($out[(int) $r->sid]))
                ->sortByDesc('total')->first();
            if ($buddy) {
                $s = $avgs->firstWhere('id', (int) $buddy->sid);
                $push($s, "Study buddy — strong in {$weak['subject']} (" . round((float) $buddy->total, 1) . "%)", 'ri-team-line');
            }
        }
        if ($meIdx !== false) {
            $me = $avgs[$meIdx];
            $closest = $avgs->filter(fn ($s) => $s['id'] !== $studentId && !isset($out[$s['id']]))
                ->sortBy(fn ($s) => abs($s['avg'] - $me['avg']))->first();
            $push($closest, 'Similar average — a fair rival', 'ri-sword-line');
        }

        $classLabel = $latest['class'];
        return collect($out)->values()->map(fn ($s) => $s + ['class' => $classLabel])->all();
    }

    // =========================================================================
    // HELPERS
    // =========================================================================

    protected function latestClasses(array $ids): array
    {
        if (!$ids) return [];
        return DB::table('studentclass')
            ->join('schoolclass', 'schoolclass.id', '=', 'studentclass.schoolclassid')
            ->leftJoin('schoolarm', 'schoolarm.id', '=', 'schoolclass.arm')
            ->whereIn('studentclass.studentId', $ids)
            ->orderByRaw('CAST(studentclass.sessionid AS UNSIGNED) asc, CAST(studentclass.termid AS UNSIGNED) asc')
            ->get(['studentclass.studentId', 'schoolclass.schoolclass', 'schoolarm.arm'])
            ->mapWithKeys(fn ($r) => [$r->studentId => trim($r->schoolclass . ' ' . ($r->arm ?? ''))])
            ->all();
    }

    protected function currentEnrolment(int $studentId): array
    {
        $r = DB::table('studentclass')
            ->join('schoolclass', 'schoolclass.id', '=', 'studentclass.schoolclassid')
            ->leftJoin('schoolarm', 'schoolarm.id', '=', 'schoolclass.arm')
            ->leftJoin('schoolterm', 'schoolterm.id', '=', 'studentclass.termid')
            ->leftJoin('schoolsession', 'schoolsession.id', '=', 'studentclass.sessionid')
            ->where('studentclass.studentId', $studentId)
            ->orderByRaw('CAST(studentclass.sessionid AS UNSIGNED) desc, CAST(studentclass.termid AS UNSIGNED) desc')
            ->first(['schoolclass.id', 'schoolclass.schoolclass', 'schoolarm.arm', 'schoolterm.term', 'schoolsession.session']);
        return $r ? ['class' => trim($r->schoolclass . ' ' . ($r->arm ?? '')), 'class_id' => (int) $r->id, 'term' => $r->term, 'session' => $r->session] : [];
    }

    protected function fullName($r): string
    {
        return trim(ucwords(strtolower(trim(($r->lastname ?? '') . ' ' . ($r->firstname ?? '') . ' ' . ($r->othername ?? '')))));
    }

    protected function photoUrl(?string $pic): ?string
    {
        if (!$pic || $pic === 'unnamed.jpg') return null;
        return str_contains($pic, '/') ? asset('storage/' . ltrim($pic, '/')) : asset('storage/student_avatars/' . $pic);
    }

    protected function shortTerm(?string $term): string
    {
        $t = strtolower((string) $term);
        return str_contains($t, 'first') ? '1st Term' : (str_contains($t, 'second') ? '2nd Term' : (str_contains($t, 'third') ? '3rd Term' : (string) $term));
    }

    protected function letter(float $s, bool $senior): string
    {
        if ($senior) return $s >= 75 ? 'A' : ($s >= 65 ? 'B' : ($s >= 50 ? 'C' : ($s >= 45 ? 'D' : ($s >= 40 ? 'E' : 'F'))));
        return $s >= 70 ? 'A' : ($s >= 60 ? 'B' : ($s >= 50 ? 'C' : ($s >= 40 ? 'D' : 'F')));
    }

    protected function fullGrade(float $s, bool $senior): string
    {
        if (!$senior) return $this->letter($s, false);
        foreach ([[75, 'A1'], [70, 'B2'], [65, 'B3'], [60, 'C4'], [55, 'C5'], [50, 'C6'], [45, 'D7'], [40, 'E8']] as [$min, $g]) {
            if ($s >= $min) return $g;
        }
        return 'F9';
    }

    protected function nextBoundary(float $s, bool $senior): ?array
    {
        $bands = $senior ? [[40, 'E8'], [45, 'D7'], [50, 'C6'], [55, 'C5'], [60, 'C4'], [65, 'B3'], [70, 'B2'], [75, 'A1']]
                         : [[40, 'D'], [50, 'C'], [60, 'B'], [70, 'A']];
        foreach ($bands as [$min, $g]) {
            if ($s < $min) return ['grade' => $g, 'need' => round($min - $s, 1)];
        }
        return null;
    }

    protected function remark(string $letter): string
    {
        return ['A' => 'Excellent', 'B' => 'Very good', 'C' => 'Good', 'D' => 'Pass', 'E' => 'Pass', 'F' => 'Fail'][$letter] ?? '';
    }

    /** Personality ratings are stored as 1-5, letters (A-E) or words. */
    protected function traitScore($v): ?int
    {
        $v = strtolower(trim((string) $v));
        if (is_numeric($v)) return max(1, min(5, (int) round((float) $v)));
        $map = ['a' => 5, 'b' => 4, 'c' => 3, 'd' => 2, 'e' => 1, 'excellent' => 5, 'very good' => 4, 'good' => 3, 'fair' => 2, 'poor' => 1];
        return $map[$v] ?? null;
    }

    /** Least-squares slope per step (points per term). */
    protected function slope(array $ys): float
    {
        $n = count($ys);
        if ($n < 2) return 0.0;
        $xs = range(0, $n - 1);
        $mx = array_sum($xs) / $n; $my = array_sum($ys) / $n;
        $num = 0; $den = 0;
        foreach ($ys as $i => $y) { $num += ($xs[$i] - $mx) * ($y - $my); $den += ($xs[$i] - $mx) ** 2; }
        return $den ? round($num / $den, 1) : 0.0;
    }
}
