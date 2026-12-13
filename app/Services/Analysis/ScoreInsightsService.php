<?php
// app/Services/Analysis/ScoreInsightsService.php

namespace App\Services\Analysis;

use App\Models\Schoolsession;
use App\Models\Schoolterm;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Builds the "Academic Insights" report for the Admin Score Entry page.
 *
 * Everything is computed from the terminal score sheets (broadsheets) of one
 * term/session, optionally narrowed to one class. The narrative is generated
 * from the numbers by rules — no external AI service is called.
 *
 * Score scale: ca1, ca2, ca3 and exam are each out of 100;
 * total = ((ca1 + ca2 + ca3) / 3 + exam) / 2.
 */
class ScoreInsightsService
{
    public const PASS_MARK   = 40;
    public const CREDIT_MARK = 50;

    // Scholarship tiers (checked top-down; a student gets the highest tier met)
    public const SCHOLARSHIP_TIERS = [
        ['key' => 'full',    'label' => 'Full Scholarship',    'min_avg' => 80, 'min_lowest' => 60],
        ['key' => 'partial', 'label' => 'Partial Scholarship', 'min_avg' => 75, 'min_lowest' => 50],
        ['key' => 'merit',   'label' => 'Merit Award',         'min_avg' => 70, 'min_lowest' => 40],
    ];

    protected int $termId;
    protected int $sessionId;
    protected ?int $classId;

    public function build(int $termId, int $sessionId, ?int $classId = null): array
    {
        $this->termId    = $termId;
        $this->sessionId = $sessionId;
        $this->classId   = $classId;

        $term    = Schoolterm::find($termId);
        $session = Schoolsession::find($sessionId);

        $all     = $this->loadRows($termId, $sessionId, $classId);
        $entered = $all->filter(fn ($r) => $r->entered)->values();

        $meta = [
            'term'         => $term->term ?? 'Term',
            'session'      => $session->session ?? 'Session',
            'scope'        => $classId ? ($all->first()->class_name ?? 'Selected class') : 'Whole school',
            'class_id'     => $classId,
            'generated_at' => now()->format('D, j M Y · g:i A'),
            'classes'      => $this->classOptions($termId, $sessionId),
        ];

        if ($entered->isEmpty()) {
            $cp = $this->completeness($all, $entered);
            return [
                'empty'        => true,
                'meta'         => $meta,
                'completeness' => $cp,
                'narrative' => [
                    ['t' => 'warn', 'text' => "No scores have been entered for {$meta['scope']} in {$meta['term']} {$meta['session']} yet."],
                    ['t' => 'info', 'text' => "{$cp['sheets_not_started']} score sheets across {$cp['teachers_count']} teacher(s) are waiting — see the Missing Scores list."],
                    ['t' => 'info', 'text' => 'Insights will appear as soon as teachers start entering scores.'],
                ],
            ];
        }

        $students     = $this->studentSummaries($entered);
        $minSubjects  = $this->minSubjectsForRanking($students);
        $ranked       = $students->filter(fn ($s) => $s['subjects'] >= $minSubjects)->sortByDesc('avg')->values();

        $overview     = $this->overview($all, $entered, $students);
        $gradeDist    = $this->gradeDistribution($entered);
        $histogram    = $this->averageHistogram($students);
        $topStudents  = $ranked->take(10)->values();
        $classLeaders = $this->classLeaders($ranked);
        $subjects     = $this->subjectStats($entered);
        $mostFailed   = $this->mostFailedSubjects($entered, $subjects);
        $teachers     = $this->teacherStats($entered);
        $classes      = $this->classStats($entered, $students);
        $causes       = $this->failureCauses($entered);
        $atRisk       = $this->atRiskStudents($students, $entered);
        $gender       = $this->genderStats($students);
        $trend        = $this->trend($students);
        $scholarships = $this->scholarships($ranked);
        $stars        = $this->subjectStars($entered);
        $completeness = $this->completeness($all, $entered);

        $report = [
            'empty'         => false,
            'meta'          => $meta,
            'overview'      => $overview,
            'grade_dist'    => $gradeDist,
            'histogram'     => $histogram,
            'top_students'  => $topStudents,
            'class_leaders' => $classLeaders,
            'subjects'      => $subjects,
            'most_failed'   => $mostFailed,
            'teachers'      => $teachers,
            'classes'       => $classes,
            'causes'        => $causes,
            'at_risk'       => $atRisk,
            'gender'        => $gender,
            'trend'         => $trend,
            'scholarships'  => $scholarships,
            'subject_stars' => $stars,
            'completeness'  => $completeness,
            'min_subjects'  => $minSubjects,
            // Compact per-student records for the console's search commands
            'students'      => $students->map(fn ($s) => [
                'name'   => $s['name'],
                'adm'    => $s['adm'],
                'class'  => $s['class'],
                'avg'    => $s['avg'],
                'fails'  => $s['fails'],
                'scores' => $s['scores'],
            ])->values(),
        ];

        $report['recommendations'] = $this->recommendations($report);
        $report['narrative']       = $this->narrative($report);

        return $report;
    }

    // =========================================================================
    // DATA
    // =========================================================================

    protected function loadRows(int $termId, int $sessionId, ?int $classId): Collection
    {
        $rows = DB::table('broadsheets')
            ->join('broadsheet_records', 'broadsheet_records.id', '=', 'broadsheets.broadsheet_record_id')
            ->join('studentRegistration', 'studentRegistration.id', '=', 'broadsheet_records.student_id')
            ->join('subject', 'subject.id', '=', 'broadsheet_records.subject_id')
            ->join('schoolclass', 'schoolclass.id', '=', 'broadsheet_records.schoolclass_id')
            ->leftJoin('schoolarm', 'schoolarm.id', '=', 'schoolclass.arm')
            ->leftJoin('classcategories', 'classcategories.id', '=', 'schoolclass.classcategoryid')
            ->leftJoin('users', 'users.id', '=', 'broadsheets.staff_id')
            ->where('broadsheets.term_id', $termId)
            ->where('broadsheet_records.session_id', $sessionId)
            ->when($classId, fn ($q) => $q->where('broadsheet_records.schoolclass_id', $classId))
            ->where(function ($q) {
                $q->whereNull('studentRegistration.student_status')
                  ->orWhereNotIn('studentRegistration.student_status', Student::EXIT_STATUSES);
            })
            ->orderBy('broadsheets.id')
            ->get([
                'broadsheets.id',
                'broadsheet_records.student_id',
                'studentRegistration.admissionNo as adm',
                'studentRegistration.firstname',
                'studentRegistration.lastname',
                'studentRegistration.othername',
                'studentRegistration.gender',
                'broadsheet_records.subject_id',
                'subject.subject as subject',
                'schoolclass.id as class_id',
                'schoolclass.schoolclass',
                'schoolarm.arm',
                'classcategories.is_senior',
                'broadsheets.staff_id',
                'users.name as teacher',
                'broadsheets.ca1',
                'broadsheets.ca2',
                'broadsheets.ca3',
                'broadsheets.exam',
                'broadsheets.total',
                'broadsheets.absent_fields',
            ]);

        // One row per student + subject (keep the latest if a sheet was duplicated)
        return $rows->keyBy(fn ($r) => $r->student_id . '-' . $r->subject_id)
            ->values()
            ->map(function ($r) {
                $ca = [(float) $r->ca1, (float) $r->ca2, (float) $r->ca3];
                $exam = (float) $r->exam;
                $absent = array_values(array_filter(array_map('trim', explode(',', (string) $r->absent_fields))));

                $r->entered    = ($ca[0] + $ca[1] + $ca[2] + $exam) > 0 || !empty($absent);
                $r->ca_avg     = round(array_sum($ca) / 3, 1);
                $r->exam       = $exam;
                $r->score      = round((float) $r->total, 1);
                $r->absent     = $absent;
                $r->is_senior  = (bool) $r->is_senior;
                $r->class_name = trim($r->schoolclass . ' ' . ($r->arm ?? ''));
                $r->name       = trim(ucwords(strtolower(
                    trim($r->lastname . ' ' . $r->firstname . ' ' . ($r->othername ?? ''))
                )));
                $r->teacher    = $r->teacher ?: 'Unassigned';
                $r->letter     = $this->letter($r->score, $r->is_senior);
                return $r;
            });
    }

    protected function classOptions(int $termId, int $sessionId): array
    {
        return DB::table('broadsheet_records')
            ->join('broadsheets', 'broadsheets.broadsheet_record_id', '=', 'broadsheet_records.id')
            ->join('schoolclass', 'schoolclass.id', '=', 'broadsheet_records.schoolclass_id')
            ->leftJoin('schoolarm', 'schoolarm.id', '=', 'schoolclass.arm')
            ->where('broadsheets.term_id', $termId)
            ->where('broadsheet_records.session_id', $sessionId)
            ->select('schoolclass.id', 'schoolclass.schoolclass', 'schoolarm.arm')
            ->distinct()
            ->orderBy('schoolclass.schoolclass')
            ->orderBy('schoolarm.arm')
            ->get()
            ->map(fn ($c) => ['id' => $c->id, 'name' => trim($c->schoolclass . ' ' . ($c->arm ?? ''))])
            ->all();
    }

    protected function letter(float $score, bool $senior): string
    {
        if ($senior) {
            if ($score >= 75) return 'A';
            if ($score >= 65) return 'B';
            if ($score >= 50) return 'C';
            if ($score >= 45) return 'D';
            if ($score >= 40) return 'E';
            return 'F';
        }
        if ($score >= 70) return 'A';
        if ($score >= 60) return 'B';
        if ($score >= 50) return 'C';
        if ($score >= 40) return 'D';
        return 'F';
    }

    protected function studentSummaries(Collection $rows): Collection
    {
        return $rows->groupBy('student_id')->map(function (Collection $g) {
            $first  = $g->first();
            $sorted = $g->sortByDesc('score')->values();
            $best   = $sorted->first();
            $worst  = $sorted->last();

            return [
                'id'        => (int) $first->student_id,
                'name'      => $first->name,
                'adm'       => $first->adm,
                'gender'    => strtoupper(substr((string) $first->gender, 0, 1)),
                'class'     => $first->class_name,
                'class_id'  => (int) $first->class_id,
                'avg'       => round($g->avg('score'), 1),
                'subjects'  => $g->count(),
                'fails'     => $g->where('score', '<', self::PASS_MARK)->count(),
                'a_count'   => $g->where('letter', 'A')->count(),
                'lowest'    => $worst->score,
                'best'      => ['subject' => $best->subject, 'score' => $best->score],
                'weakest'   => ['subject' => $worst->subject, 'score' => $worst->score],
                'absences'  => $g->sum(fn ($r) => count($r->absent)),
                'scores'    => $sorted->mapWithKeys(fn ($r) => [$r->subject => $r->score])->all(),
            ];
        })->values();
    }

    /** Ignore students with only one or two scores so far when ranking. */
    protected function minSubjectsForRanking(Collection $students): int
    {
        $counts = $students->pluck('subjects')->sort()->values();
        $median = $counts[(int) floor($counts->count() / 2)] ?? 1;
        return max(1, min($median, max(3, (int) floor($median * 0.6))));
    }

    // =========================================================================
    // SECTIONS
    // =========================================================================

    protected function overview(Collection $all, Collection $rows, Collection $students): array
    {
        $n = $rows->count();
        return [
            'students'        => $students->count(),
            'subjects'        => $rows->pluck('subject')->unique()->count(),
            'classes'         => $rows->pluck('class_id')->unique()->count(),
            'teachers'        => $rows->pluck('staff_id')->unique()->count(),
            'scores'          => $n,
            'average'         => round($rows->avg('score'), 1),
            'pass_rate'       => $this->pct($rows->where('score', '>=', self::PASS_MARK)->count(), $n),
            'credit_rate'     => $this->pct($rows->where('score', '>=', self::CREDIT_MARK)->count(), $n),
            'distinction_rate'=> $this->pct($rows->where('letter', 'A')->count(), $n),
            'failed_papers'   => $rows->where('score', '<', self::PASS_MARK)->count(),
            'clean_pass'      => $students->where('fails', 0)->count(),
            'clean_pass_rate' => $this->pct($students->where('fails', 0)->count(), $students->count()),
            'highest'         => $rows->max('score'),
            'lowest'          => $rows->min('score'),
        ];
    }

    protected function gradeDistribution(Collection $rows): array
    {
        $out = [];
        foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $l) {
            $c = $rows->where('letter', $l)->count();
            $out[] = ['grade' => $l, 'count' => $c, 'pct' => $this->pct($c, $rows->count())];
        }
        return $out;
    }

    protected function averageHistogram(Collection $students): array
    {
        $bins = [];
        foreach (range(0, 90, 10) as $lo) {
            $hi = $lo === 90 ? 100.01 : $lo + 10;
            $bins[] = [
                'label' => $lo === 90 ? '90+' : "{$lo}-" . ($lo + 9),
                'count' => $students->filter(fn ($s) => $s['avg'] >= $lo && $s['avg'] < $hi)->count(),
            ];
        }
        return $bins;
    }

    protected function classLeaders(Collection $ranked): array
    {
        return $ranked->groupBy('class')->map(fn ($g, $class) => [
            'class'     => $class,
            'leader'    => $g->first(),
            'runner_up' => $g->get(1),
        ])->sortBy('class', SORT_NATURAL)->values()->all();
    }

    protected function subjectStats(Collection $rows): array
    {
        return $rows->groupBy('subject')->map(function ($g, $subject) {
            $n = $g->count();
            return [
                'subject'   => $subject,
                'entries'   => $n,
                'average'   => round($g->avg('score'), 1),
                'pass_rate' => $this->pct($g->where('score', '>=', self::PASS_MARK)->count(), $n),
                'fails'     => $g->where('score', '<', self::PASS_MARK)->count(),
                'fail_rate' => $this->pct($g->where('score', '<', self::PASS_MARK)->count(), $n),
                'a_rate'    => $this->pct($g->where('letter', 'A')->count(), $n),
            ];
        })->sortByDesc('average')->values()->all();
    }

    protected function mostFailedSubjects(Collection $rows, array $subjects): array
    {
        return collect($subjects)
            ->where('fails', '>', 0)
            ->sortByDesc('fails')
            ->take(6)
            ->map(function ($s) use ($rows) {
                $failed = $rows->where('subject', $s['subject'])->where('score', '<', self::PASS_MARK);
                $s['by_class'] = $failed->groupBy('class_name')->map(fn ($g, $class) => [
                    'class'    => $class,
                    'teacher'  => $g->pluck('teacher')->unique()->implode(', '),
                    'count'    => $g->count(),
                    'students' => $g->sortBy('score')->map(fn ($r) => ['name' => $r->name, 'score' => $r->score])->values()->all(),
                ])->sortByDesc('count')->values()->all();
                return $s;
            })->values()->all();
    }

    protected function teacherStats(Collection $rows): array
    {
        $list = $rows->groupBy('staff_id')->map(function ($g) {
            $n = $g->count();
            return [
                'teacher'   => $g->first()->teacher,
                'entries'   => $n,
                'average'   => round($g->avg('score'), 1),
                'pass_rate' => $this->pct($g->where('score', '>=', self::PASS_MARK)->count(), $n),
                'fails'     => $g->where('score', '<', self::PASS_MARK)->count(),
                'loads'     => $g->groupBy(fn ($r) => $r->subject . ' · ' . $r->class_name)->map(fn ($x, $k) => [
                    'label'     => $k,
                    'average'   => round($x->avg('score'), 1),
                    'pass_rate' => $this->pct($x->where('score', '>=', self::PASS_MARK)->count(), $x->count()),
                ])->sortBy('pass_rate')->values()->all(),
            ];
        })->values();

        $eligible = $list->where('entries', '>=', 10);
        if ($eligible->count() < 3) $eligible = $list;

        return [
            'top'     => $eligible->sortByDesc(fn ($t) => [$t['pass_rate'], $t['average']])->take(5)->values()->all(),
            'support' => $eligible->sortBy(fn ($t) => [$t['pass_rate'], $t['average']])->take(5)->values()->all(),
            'all'     => $list->sortByDesc('average')->values()->all(),
        ];
    }

    protected function classStats(Collection $rows, Collection $students): array
    {
        return $rows->groupBy('class_name')->map(function ($g, $class) use ($students) {
            $st = $students->where('class', $class);
            return [
                'class'     => $class,
                'students'  => $st->count(),
                'average'   => round($g->avg('score'), 1),
                'pass_rate' => $this->pct($g->where('score', '>=', self::PASS_MARK)->count(), $g->count()),
                'clean'     => $st->where('fails', 0)->count(),
                'at_risk'   => $st->where('fails', '>=', 3)->count(),
            ];
        })->sortByDesc('average')->values()->all();
    }

    /** Why papers were failed, from the shape of each failed score. */
    protected function failureCauses(Collection $rows): array
    {
        $failed = $rows->where('score', '<', self::PASS_MARK);
        $counts = ['absent' => 0, 'exam' => 0, 'ca' => 0, 'both' => 0];

        foreach ($failed as $r) {
            $counts[$this->causeOf($r)]++;
        }

        $labels = [
            'absent' => ['Missed assessments', 'Marked absent for a test or the exam'],
            'exam'   => ['Weak exam despite fair CA', 'Exam score 15+ points below CA average'],
            'ca'     => ['Weak continuous assessment', 'CA average 15+ points below exam'],
            'both'   => ['Weak in CA and exam alike', 'Consistently low across all assessments'],
        ];

        $total = max(1, $failed->count());
        return collect($counts)->map(fn ($c, $k) => [
            'key'   => $k,
            'label' => $labels[$k][0],
            'hint'  => $labels[$k][1],
            'count' => $c,
            'pct'   => $this->pct($c, $total),
        ])->sortByDesc('count')->values()->all();
    }

    protected function causeOf($r): string
    {
        if (!empty($r->absent)) return 'absent';
        if ($r->ca_avg - $r->exam >= 15) return 'exam';
        if ($r->exam - $r->ca_avg >= 15) return 'ca';
        return 'both';
    }

    protected function atRiskStudents(Collection $students, Collection $rows): array
    {
        $byStudent = $rows->groupBy('student_id');

        return $students->where('fails', '>=', 3)
            ->sortByDesc(fn ($s) => [$s['fails'], -$s['avg']])
            ->take(25)
            ->map(function ($s) use ($byStudent) {
                $failed = $byStudent[$s['id']]->where('score', '<', self::PASS_MARK);
                $causes = $failed->map(fn ($r) => $this->causeOf($r))->countBy()->sortDesc();
                $main   = $causes->keys()->first();

                $why = [
                    'absent' => 'Missed tests or exams — attendance follow-up needed.',
                    'exam'   => 'Does fine in class work but collapses in exams — exam preparation and revision support.',
                    'ca'     => 'Exam is fair but class work/tests are weak — assignment and test completion needs monitoring.',
                    'both'   => 'Consistently weak in tests and exams — needs remedial lessons in core topics.',
                ][$main] ?? '';

                $s['failed_subjects'] = $failed->sortBy('score')->map(fn ($r) => [
                    'subject' => $r->subject,
                    'score'   => $r->score,
                    'teacher' => $r->teacher,
                ])->values()->all();
                $s['diagnosis'] = $why;
                return $s;
            })->values()->all();
    }

    protected function genderStats(Collection $students): array
    {
        $out = [];
        foreach (['M' => 'Male', 'F' => 'Female'] as $k => $label) {
            $g = $students->where('gender', $k);
            if ($g->isEmpty()) continue;
            $top = $g->sortByDesc('avg')->first();
            $out[] = [
                'gender'     => $label,
                'students'   => $g->count(),
                'average'    => round($g->avg('avg'), 1),
                'clean_rate' => $this->pct($g->where('fails', 0)->count(), $g->count()),
                'top'        => ['name' => $top['name'], 'class' => $top['class'], 'avg' => $top['avg']],
            ];
        }
        return $out;
    }

    /** Compare each student's average with their previous term. */
    protected function trend(Collection $students): array
    {
        [$prevTermId, $prevSessionId, $label] = $this->previousPeriod();
        if (!$prevTermId) {
            return ['available' => false, 'label' => null, 'improvers' => [], 'decliners' => []];
        }

        $prev = DB::table('broadsheets')
            ->join('broadsheet_records', 'broadsheet_records.id', '=', 'broadsheets.broadsheet_record_id')
            ->where('broadsheets.term_id', $prevTermId)
            ->where('broadsheet_records.session_id', $prevSessionId)
            ->whereIn('broadsheet_records.student_id', $students->pluck('id'))
            ->where(fn ($q) => $q->where('broadsheets.ca1', '>', 0)->orWhere('broadsheets.ca2', '>', 0)
                ->orWhere('broadsheets.ca3', '>', 0)->orWhere('broadsheets.exam', '>', 0))
            ->groupBy('broadsheet_records.student_id')
            ->selectRaw('broadsheet_records.student_id as sid, AVG(broadsheets.total) as avg')
            ->pluck('avg', 'sid');

        if ($prev->isEmpty()) {
            return ['available' => false, 'label' => $label, 'improvers' => [], 'decliners' => []];
        }

        $moves = $students->filter(fn ($s) => isset($prev[$s['id']]))->map(fn ($s) => [
            'name'  => $s['name'],
            'class' => $s['class'],
            'from'  => round((float) $prev[$s['id']], 1),
            'to'    => $s['avg'],
            'delta' => round($s['avg'] - (float) $prev[$s['id']], 1),
        ]);

        return [
            'available'   => true,
            'label'       => $label,
            'compared'    => $moves->count(),
            'improved'    => $moves->where('delta', '>', 0)->count(),
            'declined'    => $moves->where('delta', '<', 0)->count(),
            'avg_delta'   => round($moves->avg('delta'), 1),
            'improvers'   => $moves->where('delta', '>', 0)->sortByDesc('delta')->take(8)->values()->all(),
            'decliners'   => $moves->where('delta', '<', 0)->sortBy('delta')->take(8)->values()->all(),
        ];
    }

    protected function previousPeriod(): array
    {
        $terms = Schoolterm::orderBy('id')->pluck('term', 'id');
        $ids   = $terms->keys()->values();
        $pos   = $ids->search($this->termId);

        if ($pos !== false && $pos > 0) {
            $tid = $ids[$pos - 1];
            return [$tid, $this->sessionId, $terms[$tid]];
        }

        $prevSession = Schoolsession::where('id', '<', $this->sessionId)->orderByDesc('id')->first();
        if ($prevSession && $ids->isNotEmpty()) {
            $tid = $ids->last();
            return [$tid, $prevSession->id, $terms[$tid] . ' ' . $prevSession->session];
        }

        return [null, null, null];
    }

    protected function scholarships(Collection $ranked): array
    {
        $out = [];
        $taken = [];
        foreach (self::SCHOLARSHIP_TIERS as $tier) {
            $list = $ranked->filter(fn ($s) => !isset($taken[$s['id']])
                    && $s['avg'] >= $tier['min_avg']
                    && $s['lowest'] >= $tier['min_lowest'])
                ->values();
            foreach ($list as $s) $taken[$s['id']] = true;

            $out[] = [
                'key'      => $tier['key'],
                'label'    => $tier['label'],
                'criteria' => "Average ≥ {$tier['min_avg']}% and no subject below {$tier['min_lowest']}%",
                'students' => $list->map(fn ($s) => [
                    'name' => $s['name'], 'class' => $s['class'], 'avg' => $s['avg'],
                    'lowest' => $s['lowest'], 'a_count' => $s['a_count'], 'subjects' => $s['subjects'],
                ])->all(),
            ];
        }
        return $out;
    }

    protected function subjectStars(Collection $rows): array
    {
        return $rows->groupBy('subject')->map(function ($g, $subject) {
            $top = $g->sortByDesc('score')->first();
            return ['subject' => $subject, 'name' => $top->name, 'class' => $top->class_name, 'score' => $top->score];
        })->sortByDesc('score')->values()->all();
    }

    /**
     * What is missing: teacher assignments with no/partial scores, classes and
     * arms with no scores, students with no scores or missing subjects.
     *
     * Built from the subject-teacher assignments and the term's enrolment as
     * well as the score sheets, because a sheet nobody has opened may have no
     * rows at all.
     */
    protected function completeness(Collection $all, Collection $entered): array
    {
        $termId = $this->termId; $sessionId = $this->sessionId; $classId = $this->classId;

        // ── Enrolment for the term ────────────────────────────────────────
        $enrolled = DB::table('studentclass')
            ->join('studentRegistration', 'studentRegistration.id', '=', 'studentclass.studentId')
            ->join('schoolclass', 'schoolclass.id', '=', 'studentclass.schoolclassid')
            ->leftJoin('schoolarm', 'schoolarm.id', '=', 'schoolclass.arm')
            ->where('studentclass.termid', $termId)
            ->where('studentclass.sessionid', $sessionId)
            ->when($classId, fn ($q) => $q->where('studentclass.schoolclassid', $classId))
            ->where(function ($q) {
                $q->whereNull('studentRegistration.student_status')
                  ->orWhereNotIn('studentRegistration.student_status', Student::EXIT_STATUSES);
            })
            ->get([
                'studentRegistration.id as student_id',
                'studentRegistration.admissionNo as adm',
                'studentRegistration.firstname', 'studentRegistration.lastname', 'studentRegistration.othername',
                'schoolclass.id as class_id', 'schoolclass.schoolclass', 'schoolarm.arm',
            ])
            ->unique('student_id')
            ->map(function ($r) {
                $r->class_name = trim($r->schoolclass . ' ' . ($r->arm ?? ''));
                $r->name = trim(ucwords(strtolower(trim($r->lastname . ' ' . $r->firstname . ' ' . ($r->othername ?? '')))));
                return $r;
            });

        $enrolledByClass = $enrolled->groupBy('class_id')->map->count();

        // ── Subject-teacher assignments for the term ──────────────────────
        $assignments = DB::table('subjectteacher')
            ->join('subjectclass', 'subjectclass.subjectteacherid', '=', 'subjectteacher.id')
            ->join('schoolclass', 'schoolclass.id', '=', 'subjectclass.schoolclassid')
            ->leftJoin('schoolarm', 'schoolarm.id', '=', 'schoolclass.arm')
            ->join('subject', 'subject.id', '=', 'subjectteacher.subjectid')
            ->leftJoin('users', 'users.id', '=', 'subjectteacher.staffid')
            ->where('subjectteacher.termid', $termId)
            ->where('subjectteacher.sessionid', $sessionId)
            ->when($classId, fn ($q) => $q->where('subjectclass.schoolclassid', $classId))
            ->get([
                'subjectclass.id as subjectclass_id',
                'subjectteacher.staffid as teacher_id',
                'users.name as teacher',
                'subject.id as subject_id',
                'subject.subject',
                'schoolclass.id as class_id',
                'schoolclass.schoolclass',
                'schoolarm.arm',
            ])
            ->unique('subjectclass_id');

        $rowsBySheet = $all->groupBy(fn ($r) => $r->subject_id . '-' . $r->class_id);

        $sheets = $assignments->map(function ($a) use ($rowsBySheet, $enrolledByClass) {
            $rows       = $rowsBySheet->get($a->subject_id . '-' . $a->class_id, collect());
            $registered = $rows->count();
            $done       = $rows->where('entered', true)->count();
            $expected   = $registered ?: (int) ($enrolledByClass[$a->class_id] ?? 0);
            $status     = $expected === 0 ? 'no_students'
                        : ($done === 0 ? 'not_started' : ($done >= $expected ? 'complete' : 'partial'));
            return [
                'teacher_id' => (int) $a->teacher_id,
                'teacher'    => $a->teacher ?: 'Unassigned',
                'subject'    => $a->subject,
                'class'      => trim($a->schoolclass . ' ' . ($a->arm ?? '')),
                'class_id'   => (int) $a->class_id,
                'expected'   => $expected,
                'entered'    => $done,
                'missing'    => max(0, $expected - $done),
                'rate'       => $this->pct($done, $expected),
                'status'     => $status,
                'no_rows'    => $registered === 0,
            ];
        })->values();

        // Teachers with sheets not started / partly entered
        $teachers = $sheets->whereIn('status', ['not_started', 'partial'])
            ->groupBy('teacher_id')
            ->map(fn ($g) => [
                'teacher'     => $g->first()['teacher'],
                'not_started' => $g->where('status', 'not_started')->count(),
                'partial'     => $g->where('status', 'partial')->count(),
                'missing'     => $g->sum('missing'),
                'sheets'      => $g->sortBy([['status', 'asc'], ['class', 'asc']])->values()->all(),
            ])
            ->sortByDesc(fn ($t) => [$t['not_started'], $t['missing']])
            ->values();

        // Classes / arms
        $enteredByClass = $entered->groupBy('class_id')->map->count();
        $classIds = $enrolledByClass->keys()->merge($sheets->pluck('class_id'))->unique();
        $classes = $classIds->map(function ($cid) use ($sheets, $enrolled, $enrolledByClass, $enteredByClass) {
            $cs   = $sheets->where('class_id', $cid);
            $name = $cs->first()['class'] ?? optional($enrolled->firstWhere('class_id', $cid))->class_name ?? 'Class';
            $exp  = $cs->sum('expected');
            $done = $cs->sum('entered');
            return [
                'class'       => $name,
                'students'    => (int) ($enrolledByClass[$cid] ?? 0),
                'subjects'    => $cs->count(),
                'not_started' => $cs->where('status', 'not_started')->count(),
                'complete'    => $cs->where('status', 'complete')->count(),
                'expected'    => $exp,
                'entered'     => $done,
                'rate'        => $this->pct($done, $exp),
                'no_scores'   => (int) ($enteredByClass[$cid] ?? 0) === 0,
                'no_subjects' => $cs->isEmpty(),
            ];
        })->sortBy(fn ($c) => [$c['rate'], $c['class']])->values();

        // Students
        $rowsByStudent   = $all->groupBy('student_id');
        $noSubjects      = [];
        $noScores        = [];
        $missingSubjects = [];
        foreach ($enrolled as $st) {
            $rows = $rowsByStudent->get($st->student_id);
            $base = ['name' => $st->name, 'adm' => $st->adm, 'class' => $st->class_name];
            if (!$rows || $rows->isEmpty()) { $noSubjects[] = $base; continue; }
            $empty = $rows->where('entered', false);
            if ($empty->count() === $rows->count()) {
                $noScores[] = $base + ['registered' => $rows->count()];
            } elseif ($empty->isNotEmpty()) {
                $missingSubjects[] = $base + [
                    'missing'  => $empty->map(fn ($r) => ['subject' => $r->subject, 'teacher' => $r->teacher])->values()->all(),
                    'entered'  => $rows->count() - $empty->count(),
                    'of'       => $rows->count(),
                ];
            }
        }
        $sortByClass = fn ($a, $b) => strnatcmp($a['class'] . $a['name'], $b['class'] . $b['name']);
        usort($noSubjects, $sortByClass);
        usort($noScores, $sortByClass);
        usort($missingSubjects, fn ($a, $b) => count($b['missing']) <=> count($a['missing']) ?: strnatcmp($a['class'], $b['class']));

        $expected = $sheets->sum('expected');
        $done     = $sheets->sum('entered');
        if ($sheets->isEmpty()) {           // no assignments recorded: fall back to sheet rows
            $expected = $all->count();
            $done     = $all->where('entered', true)->count();
        }

        return [
            'expected'            => $expected,
            'entered'             => $done,
            'pending'             => max(0, $expected - $done),
            'rate'                => $this->pct($done, $expected),
            'sheets_total'        => $sheets->count(),
            'sheets_complete'     => $sheets->where('status', 'complete')->count(),
            'sheets_partial'      => $sheets->where('status', 'partial')->count(),
            'sheets_not_started'  => $sheets->where('status', 'not_started')->count(),
            'sheets_no_students'  => $sheets->where('status', 'no_students')->values()->all(),
            'teachers'            => $teachers->all(),
            'teachers_count'      => $teachers->count(),
            'classes'             => $classes->all(),
            'classes_no_scores'   => $classes->where('no_scores', true)->values()->all(),
            'students_enrolled'   => $enrolled->count(),
            'students_no_scores'  => $noScores,
            'students_no_subjects'=> $noSubjects,
            'students_missing'    => array_slice($missingSubjects, 0, 400),
            'students_missing_count' => count($missingSubjects),
        ];
    }

    // =========================================================================
    // RECOMMENDATIONS + NARRATIVE
    // =========================================================================

    protected function recommendations(array $r): array
    {
        $o   = $r['overview'];
        $out = [];

        if ($mf = $r['most_failed'][0] ?? null) {
            $cls = $mf['by_class'][0] ?? null;
            $out[] = "Run a remedial clinic for {$mf['subject']} — {$mf['fails']} failed papers ({$mf['fail_rate']}%)"
                . ($cls ? ", starting with {$cls['class']} ({$cls['count']} students, {$cls['teacher']})." : '.');
        }

        $cause = $r['causes'][0] ?? null;
        if ($cause && $cause['count'] > 0) {
            $out[] = match ($cause['key']) {
                'exam'   => "Exam performance is the main gap ({$cause['pct']}% of failures) — schedule revision weeks and mock exams before the next exam.",
                'ca'     => "Weak class tests drive {$cause['pct']}% of failures — tighten assignment submission and test monitoring.",
                'absent' => "Absences explain {$cause['pct']}% of failures — follow up with parents of students who missed assessments.",
                default  => "{$cause['pct']}% of failures are students weak across the board — group them for extra lessons in foundation topics.",
            };
        }

        if (count($r['at_risk']) > 0) {
            $n = count($r['at_risk']);
            $out[] = "Invite parents of the {$n} student" . ($n > 1 ? 's' : '') . " who failed 3 or more subjects for a progress meeting.";
        }

        if ($t = $r['teachers']['support'][0] ?? null) {
            if ($t['pass_rate'] < $o['pass_rate'] - 10) {
                $out[] = "Offer support to {$t['teacher']} — pass rate {$t['pass_rate']}% against a school rate of {$o['pass_rate']}%.";
            }
        }

        $sch = collect($r['scholarships'])->sum(fn ($t) => count($t['students']));
        if ($sch > 0) {
            $out[] = "Review the {$sch} scholarship/award candidate" . ($sch > 1 ? 's' : '') . " with the management and recognise them publicly.";
        }

        $cp = $r['completeness'];
        if ($cp['teachers_count'] > 0) {
            $out[] = "Chase {$cp['teachers_count']} teacher" . ($cp['teachers_count'] > 1 ? 's' : '') . " with unfinished score sheets ({$cp['sheets_not_started']} not started, {$cp['sheets_partial']} partly entered) — see Missing Scores.";
        }
        if (count($cp['students_no_subjects']) > 0) {
            $out[] = count($cp['students_no_subjects']) . " enrolled student(s) are not registered for any subject — register them so they get a result.";
        }

        return $out;
    }

    protected function narrative(array $r): array
    {
        $o = $r['overview'];
        $m = $r['meta'];
        $lines = [];
        $say = function (string $t, string $text) use (&$lines) { $lines[] = ['t' => $t, 'text' => $text]; };

        $say('sys', "Loading {$o['scores']} scores · {$o['students']} students · {$o['subjects']} subjects · {$o['classes']} classes");
        $say('sys', "Scope: {$m['scope']} — {$m['term']}, {$m['session']}");

        // Health
        $mood = $o['pass_rate'] >= 80 ? 'strong' : ($o['pass_rate'] >= 60 ? 'fair' : 'worrying');
        $say('info', "Overall performance is {$mood}: average score {$o['average']}%, pass rate {$o['pass_rate']}%, credit rate {$o['credit_rate']}%.");
        $say('info', "{$o['clean_pass']} of {$o['students']} students ({$o['clean_pass_rate']}%) passed every subject; {$o['distinction_rate']}% of all papers earned an A.");

        // Best
        if ($b = $r['top_students'][0] ?? null) {
            $say('success', "🏆 Best student: {$b['name']} ({$b['class']}) with an average of {$b['avg']}% across {$b['subjects']} subjects — strongest in {$b['best']['subject']} ({$b['best']['score']}).");
            if ($b2 = $r['top_students'][1] ?? null) {
                $gap = round($b['avg'] - $b2['avg'], 1);
                $say('success', "Runner-up: {$b2['name']} ({$b2['class']}), {$b2['avg']}% — {$gap} points behind.");
            }
        }

        // Classes
        $cl = collect($r['classes']);
        if ($cl->count() > 1) {
            $top = $cl->first();
            $low = $cl->last();
            $say('info', "Top class: {$top['class']} (average {$top['average']}%, pass rate {$top['pass_rate']}%). Lowest: {$low['class']} ({$low['average']}%).");
        }

        // Subjects
        $subs = collect($r['subjects']);
        if ($subs->count() > 1) {
            $say('info', "Best-performing subject: {$subs->first()['subject']} ({$subs->first()['average']}% avg). Weakest: {$subs->last()['subject']} ({$subs->last()['average']}% avg).");
        }

        if ($mf = $r['most_failed'][0] ?? null) {
            $cls = $mf['by_class'][0] ?? null;
            $say('danger', "⚠ Most failed subject: {$mf['subject']} — {$mf['fails']} failures ({$mf['fail_rate']}% of entries)."
                . ($cls ? " Highest in {$cls['class']} ({$cls['count']} students, taught by {$cls['teacher']})." : ''));
        }

        // Causes
        $c = $r['causes'][0] ?? null;
        if ($c && $o['failed_papers'] > 0) {
            $say('insight', "Why students failed: of {$o['failed_papers']} failed papers, {$c['pct']}% were \"" . lcfirst($c['label']) . "\" ({$c['hint']}).");
        }

        // At risk
        $ar = count($r['at_risk']);
        if ($ar > 0) {
            $names = collect($r['at_risk'])->take(3)->map(fn ($s) => "{$s['name']} ({$s['fails']})")->implode(', ');
            $say('danger', "{$ar} student" . ($ar > 1 ? 's' : '') . " failed 3 or more subjects. Most affected: {$names}.");
        } else {
            $say('success', 'No student failed 3 or more subjects. 👏');
        }

        // Gender
        if (count($r['gender']) === 2) {
            [$a, $b] = $r['gender'];
            $lead = $a['average'] >= $b['average'] ? $a : $b;
            $diff = abs($a['average'] - $b['average']);
            $say('insight', $diff < 1
                ? "Boys and girls are performing almost equally ({$a['average']}% vs {$b['average']}%)."
                : "{$lead['gender']} students lead by {$diff} points ({$a['gender']} {$a['average']}% · {$b['gender']} {$b['average']}%).");
        }

        // Trend
        $tr = $r['trend'];
        if ($tr['available']) {
            $dir = $tr['avg_delta'] >= 0 ? 'up' : 'down';
            $say('insight', "Compared with {$tr['label']}: {$tr['improved']} students improved, {$tr['declined']} declined; overall {$dir} " . abs($tr['avg_delta']) . ' points.');
            if ($i = $tr['improvers'][0] ?? null) {
                $say('success', "🚀 Most improved: {$i['name']} ({$i['class']}) — {$i['from']}% → {$i['to']}% (+{$i['delta']}).");
            }
            if ($d = $tr['decliners'][0] ?? null) {
                $say('warn', "Biggest drop: {$d['name']} ({$d['class']}) — {$d['from']}% → {$d['to']}% ({$d['delta']}). Worth a conversation.");
            }
        }

        // Teachers
        if ($t = $r['teachers']['top'][0] ?? null) {
            $say('success', "Top teacher result: {$t['teacher']} — {$t['pass_rate']}% pass rate over {$t['entries']} scores (avg {$t['average']}%).");
        }

        // Scholarships
        $sch = collect($r['scholarships']);
        $full = count($sch->firstWhere('key', 'full')['students'] ?? []);
        $partial = count($sch->firstWhere('key', 'partial')['students'] ?? []);
        $merit = count($sch->firstWhere('key', 'merit')['students'] ?? []);
        if ($full + $partial + $merit > 0) {
            $say('success', "🎓 Scholarship watch: {$full} full, {$partial} partial and {$merit} merit-award candidates.");
        } else {
            $say('info', 'No student meets the scholarship criteria yet (average ≥ 70% with no failed subject).');
        }

        // Data quality
        $cp = $r['completeness'];
        if ($cp['pending'] > 0) {
            $say('warn', "Data check: {$cp['rate']}% of expected scores are in; {$cp['pending']} are still empty, so figures may still change.");
        }
        if ($cp['sheets_not_started'] > 0) {
            $first = collect($cp['teachers'])->first();
            $eg = $first ? collect($first['sheets'])->where('status', 'not_started')->take(2)->map(fn ($x) => "{$x['subject']} {$x['class']}")->implode(', ') : '';
            $say('warn', "{$cp['sheets_not_started']} score sheets have not been started by {$cp['teachers_count']} teacher(s)" . ($first ? " — e.g. {$first['teacher']}: {$eg}." : '.'));
        }
        if (count($cp['classes_no_scores']) > 0) {
            $say('danger', 'Classes/arms with no scores at all: ' . collect($cp['classes_no_scores'])->pluck('class')->implode(', ') . '.');
        }
        $ns = count($cp['students_no_scores']) + count($cp['students_no_subjects']);
        if ($ns > 0) {
            $say('warn', "{$ns} enrolled student(s) have no scores yet" . (count($cp['students_no_subjects']) ? ' (' . count($cp['students_no_subjects']) . ' not registered for any subject)' : '') . '; ' . $cp['students_missing_count'] . ' more are missing some subjects.');
        }

        $say('sys', 'Analysis complete. Type "help" below to query the data.');

        return $lines;
    }

    protected function pct(int|float $part, int|float $whole): float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : 0.0;
    }
}
