<?php
// app/Services/Analysis/TeacherPerformanceService.php

namespace App\Services\Analysis;

use App\Models\Appraisal\Appraisal;
use App\Models\Appraisal\TeacherObservation;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Teacher scorecard for one term: each metric is scored 0–100 and weighted
 * into a composite. A metric with no data (e.g. the school does not record
 * lesson observations) is left out and the weights are re-balanced, so no
 * teacher is penalised for a feature the school does not use.
 *
 * Teachers are users.id (subjectteacher.staffid). Staff attendance is keyed
 * by staffbioinfo.id, mapped through staffbioinfo.userid.
 */
class TeacherPerformanceService
{
    public const PASS = 40;

    public const METRICS = [
        'results'           => ['Student results',          'ri-bar-chart-2-line',      22, 'Average score and pass rate of every student this teacher scored'],
        'improvement'       => ['Student improvement',      'ri-line-chart-line',        8, 'Change in the same students\' scores in the same subjects since last term'],
        'entry'             => ['Score entry',              'ri-edit-box-line',          8, 'Share of expected scores entered for the teacher\'s classes'],
        'attendance'        => ['School attendance',        'ri-calendar-check-line',   10, 'Days present out of school days (staff clock-in)'],
        'punctuality'       => ['Punctuality',              'ri-time-line',             10, 'Share of days clocked in on time'],
        'lesson_attendance' => ['Lesson attendance',        'ri-door-open-line',        10, 'Scheduled lessons actually taught (spot checks)'],
        'lesson_quality'    => ['Lecture quality',          'ri-presentation-line',     15, 'Average rating from lesson observations'],
        'lesson_notes'      => ['Lesson notes',             'ri-booklet-line',           7, 'Notes submitted for the weeks taught, and approval rate'],
        'lms'               => ['E-learning (LMS)',         'ri-macbook-line',           5, 'Course content published and student work graded'],
        'class_duties'      => ['Class-teacher duties',     'ri-user-star-line',         5, 'Register marked and report comments written (class teachers only)'],
    ];

    protected int $termId;
    protected int $sessionId;
    protected ?array $schoolDaysCache = null;

    // =========================================================================
    // PUBLIC
    // =========================================================================

    /** Composite scores for every teacher with an assignment this term. */
    public function leaderboard(int $termId, int $sessionId, ?array $weights = null): array
    {
        $this->termId = $termId; $this->sessionId = $sessionId;
        $teachers = $this->teachers();
        if ($teachers->isEmpty()) return [];

        $ids = $teachers->keys()->all();
        $all = $this->computeAll($ids, $weights);

        return $teachers->map(fn ($t, $id) => $t + $all[$id])
            ->sortByDesc(fn ($t) => $t['composite'] ?? -1)
            ->values()
            ->map(function ($t, $i) { $t['rank'] = $t['composite'] !== null ? $i + 1 : null; return $t; })
            ->all();
    }

    /** Full scorecard with detail for one teacher. */
    public function scorecard(int $teacherId, int $termId, int $sessionId, ?array $weights = null): array
    {
        $this->termId = $termId; $this->sessionId = $sessionId;
        $teacher = DB::table('users')->where('id', $teacherId)->first(['id', 'name', 'email', 'avatar']);
        $card = $this->computeAll([$teacherId], $weights, true)[$teacherId];

        $all = $this->leaderboard($termId, $sessionId, $weights);
        $mine = collect($all)->firstWhere('id', $teacherId);

        return [
            'teacher'     => ['id' => $teacherId, 'name' => $teacher->name ?? 'Teacher', 'email' => $teacher->email ?? null,
                              'avatar' => !empty($teacher->avatar) ? asset('storage/' . ltrim($teacher->avatar, '/')) : null],
            'term'        => DB::table('schoolterm')->where('id', $termId)->value('term'),
            'session'     => DB::table('schoolsession')->where('id', $sessionId)->value('session'),
            'rank'        => $mine['rank'] ?? null,
            'of'          => collect($all)->whereNotNull('composite')->count(),
            'school_avg'  => round(collect($all)->whereNotNull('composite')->avg('composite') ?? 0, 1),
            'history'     => $this->compositeHistory($teacherId, $weights),
        ] + $card;
    }

    // =========================================================================
    // CORE
    // =========================================================================

    protected function teachers(): Collection
    {
        return DB::table('subjectteacher')
            ->join('users', 'users.id', '=', 'subjectteacher.staffid')
            ->where('subjectteacher.termid', $this->termId)
            ->where('subjectteacher.sessionid', $this->sessionId)
            ->select('users.id', 'users.name')
            ->distinct()
            ->orderBy('users.name')
            ->get()
            ->mapWithKeys(fn ($u) => [(int) $u->id => ['id' => (int) $u->id, 'name' => $u->name]]);
    }

    protected function computeAll(array $ids, ?array $weights, bool $detail = false): array
    {
        $this->rowsCache = null;   // rows are per teacher set — never reuse across calls
        $weights = $this->weights($weights);
        $parts = [
            'results'           => $this->mResults($ids, $detail),
            'improvement'       => $this->mImprovement($ids),
            'entry'             => $this->mEntry($ids, $detail),
            'attendance'        => $this->mAttendance($ids, $detail),
            'lesson_attendance' => $this->mLessonChecks($ids, $detail),
            'lesson_quality'    => $this->mObservations($ids, $detail),
            'lesson_notes'      => $this->mLessonNotes($ids, $detail),
            'lms'               => $this->mLms($ids),
            'class_duties'      => $this->mClassDuties($ids),
        ];
        // punctuality is computed alongside attendance
        $parts['punctuality'] = collect($parts['attendance'])->map(fn ($a) => $a['punctuality'] ?? null)->all();

        $workload = $this->workload($ids);
        $out = [];
        foreach ($ids as $id) {
            $metrics = [];
            $sum = 0; $w = 0;
            foreach (self::METRICS as $key => [$label, $icon, $default, $about]) {
                $m = $parts[$key][$id] ?? null;
                if ($key === 'attendance' && $m) unset($m['punctuality']);
                $score = $m['score'] ?? null;
                $metrics[$key] = ['key' => $key, 'label' => $label, 'icon' => $icon, 'about' => $about,
                    'weight' => $weights[$key] ?? 0, 'score' => $score !== null ? round($score, 1) : null] + ($m ?? ['value' => 'No data']);
                if ($score !== null && ($weights[$key] ?? 0) > 0) { $sum += $score * $weights[$key]; $w += $weights[$key]; }
            }
            $composite = $w > 0 ? round($sum / $w, 1) : null;
            $scored = collect($metrics)->whereNotNull('score');
            $out[$id] = [
                'composite' => $composite,
                'rating'    => Appraisal::ratingFor($composite),
                'coverage'  => $w,
                'metrics'   => $detail ? array_values($metrics) : collect($metrics)->map(fn ($m) => ['score' => $m['score'], 'value' => $m['value'] ?? null])->all(),
                'strengths' => $scored->where('score', '>=', 75)->sortByDesc('score')->take(3)->pluck('label')->values()->all(),
                'concerns'  => $scored->where('score', '<', 50)->sortBy('score')->take(3)->pluck('label')->values()->all(),
                'workload'  => $workload[$id] ?? null,
            ];
        }
        return $out;
    }

    public function weights(?array $custom = null): array
    {
        $w = [];
        foreach (self::METRICS as $k => $m) $w[$k] = (float) ($custom[$k] ?? $m[2]);
        return $w;
    }

    // =========================================================================
    // METRICS
    // =========================================================================

    protected function scoredRows(array $ids): Collection
    {
        return DB::table('broadsheets')
            ->join('broadsheet_records', 'broadsheet_records.id', '=', 'broadsheets.broadsheet_record_id')
            ->join('subject', 'subject.id', '=', 'broadsheet_records.subject_id')
            ->join('schoolclass', 'schoolclass.id', '=', 'broadsheet_records.schoolclass_id')
            ->leftJoin('schoolarm', 'schoolarm.id', '=', 'schoolclass.arm')
            ->whereIn('broadsheets.staff_id', $ids)
            ->where('broadsheets.term_id', $this->termId)
            ->where('broadsheet_records.session_id', $this->sessionId)
            ->get(['broadsheets.staff_id', 'broadsheets.ca1', 'broadsheets.ca2', 'broadsheets.ca3', 'broadsheets.exam', 'broadsheets.total',
                   'broadsheets.absent_fields', 'broadsheet_records.student_id', 'broadsheet_records.subject_id',
                   'subject.subject', 'schoolclass.schoolclass', 'schoolarm.arm'])
            ->map(function ($r) {
                $r->entered = ((float) $r->ca1 + (float) $r->ca2 + (float) $r->ca3 + (float) $r->exam) > 0 || trim((string) $r->absent_fields) !== '';
                $r->score = round((float) $r->total, 1);
                $r->load = $r->subject . ' · ' . trim($r->schoolclass . ' ' . ($r->arm ?? ''));
                return $r;
            });
    }

    protected ?Collection $rowsCache = null;
    protected function rows(array $ids): Collection
    {
        return $this->rowsCache ??= $this->scoredRows($ids);
    }

    protected function mResults(array $ids, bool $detail): array
    {
        $out = [];
        foreach ($this->rows($ids)->where('entered', true)->groupBy('staff_id') as $tid => $g) {
            $pass = $this->pct($g->where('score', '>=', self::PASS)->count(), $g->count());
            $avg  = round($g->avg('score'), 1);
            $out[(int) $tid] = [
                'score'  => 0.6 * $pass + 0.4 * $avg,
                'value'  => "{$avg}% avg · {$pass}% pass",
                'detail' => ['students' => $g->count(), 'average' => $avg, 'pass_rate' => $pass,
                             'distinctions' => $this->pct($g->where('score', '>=', 70)->count(), $g->count())],
                'loads'  => $detail ? $g->groupBy('load')->map(fn ($x, $k) => [
                    'label' => $k, 'students' => $x->count(), 'average' => round($x->avg('score'), 1),
                    'pass_rate' => $this->pct($x->where('score', '>=', self::PASS)->count(), $x->count()),
                    'failed' => $x->where('score', '<', self::PASS)->count(),
                ])->sortBy('pass_rate')->values()->all() : null,
            ];
        }
        return $out;
    }

    protected function mImprovement(array $ids): array
    {
        [$pt, $ps] = $this->previousPeriod();
        if (!$pt) return [];
        $cur = $this->rows($ids)->where('entered', true);
        if ($cur->isEmpty()) return [];

        $prev = DB::table('broadsheets')
            ->join('broadsheet_records', 'broadsheet_records.id', '=', 'broadsheets.broadsheet_record_id')
            ->where('broadsheets.term_id', $pt)->where('broadsheet_records.session_id', $ps)
            ->whereIn('broadsheet_records.student_id', $cur->pluck('student_id')->unique())
            ->where('broadsheets.total', '>', 0)
            ->get(['broadsheet_records.student_id', 'broadsheet_records.subject_id', 'broadsheets.total'])
            ->mapWithKeys(fn ($r) => [$r->student_id . '-' . $r->subject_id => (float) $r->total]);

        $out = [];
        foreach ($cur->groupBy('staff_id') as $tid => $g) {
            $deltas = $g->map(fn ($r) => isset($prev[$r->student_id . '-' . $r->subject_id]) ? $r->score - $prev[$r->student_id . '-' . $r->subject_id] : null)->filter(fn ($d) => $d !== null);
            if ($deltas->count() < 5) continue;
            $d = round($deltas->avg(), 1);
            $out[(int) $tid] = [
                'score' => max(0, min(100, 50 + $d * 4)),
                'value' => ($d >= 0 ? '+' : '') . $d . ' pts per student',
                'detail' => ['compared' => $deltas->count(), 'improved' => $deltas->filter(fn ($x) => $x > 0)->count(), 'declined' => $deltas->filter(fn ($x) => $x < 0)->count()],
            ];
        }
        return $out;
    }

    protected function mEntry(array $ids, bool $detail): array
    {
        $out = [];
        foreach ($this->rows($ids)->groupBy('staff_id') as $tid => $g) {
            $rate = $this->pct($g->where('entered', true)->count(), $g->count());
            $out[(int) $tid] = ['score' => $rate, 'value' => "{$rate}% entered", 'detail' => ['expected' => $g->count(), 'entered' => $g->where('entered', true)->count()]];
        }
        // Assigned teachers with no score rows at all
        $assigned = DB::table('subjectteacher')->whereIn('staffid', $ids)->where('termid', $this->termId)->where('sessionid', $this->sessionId)->pluck('staffid')->unique();
        foreach ($assigned as $tid) {
            $out[(int) $tid] ??= ['score' => 0, 'value' => 'No scores entered', 'detail' => ['expected' => null, 'entered' => 0]];
        }
        return $out;
    }

    protected function schoolDays(): array
    {
        if ($this->schoolDaysCache !== null) return $this->schoolDaysCache;
        $this->schoolDaysCache = [];
        if (!Schema::hasTable('attendance_term_settings')) return [];
        $set = DB::table('attendance_term_settings')->where('term_id', $this->termId)->where('session_id', $this->sessionId)->first();
        if (!$set || !$set->resumption_date) return [];

        $start = Carbon::parse($set->resumption_date);
        $end   = Carbon::parse($set->vacation_date ?: now())->min(now());
        if ($end->lt($start)) return [];

        $holidays = [];
        if (Schema::hasTable('attendance_holidays')) {
            foreach (DB::table('attendance_holidays')->where('term_id', $this->termId)->where('session_id', $this->sessionId)->get() as $h) {
                foreach (CarbonPeriod::create($h->holiday_date, $h->holiday_end_date ?: $h->holiday_date) as $d) $holidays[$d->toDateString()] = true;
            }
        }
        $days = [];
        foreach (CarbonPeriod::create($start, $end) as $d) {
            if ($d->isWeekend() || isset($holidays[$d->toDateString()])) continue;
            $days[] = $d->toDateString();
        }
        return $this->schoolDaysCache = $days;
    }

    protected function mAttendance(array $ids, bool $detail): array
    {
        if (!Schema::hasTable('staff_attendance') || !Schema::hasTable('staffbioinfo')) return [];
        $days = $this->schoolDays();
        if (!$days) return [];

        $bio = DB::table('staffbioinfo')->whereIn('userid', $ids)->pluck('userid', 'id');   // staffbio.id => users.id
        if ($bio->isEmpty()) return [];

        $time = Schema::hasTable('staff_attendance_time_settings') ? DB::table('staff_attendance_time_settings')->first() : null;
        $lateAt = Carbon::parse($time->late_time ?? '08:00:00')->addMinutes((int) ($time->grace_minutes ?? 0))->format('H:i:s');

        $rows = DB::table('staff_attendance')
            ->whereIn('staff_id', $bio->keys())
            ->whereBetween('attendance_date', [reset($days), end($days)])
            ->get(['staff_id', 'attendance_date', 'time_in', 'status']);

        $out = [];
        foreach ($rows->groupBy(fn ($r) => (int) $bio[$r->staff_id]) as $uid => $g) {
            $g = $g->filter(fn ($r) => in_array(Carbon::parse($r->attendance_date)->toDateString(), $days, true))->unique('attendance_date');
            $present = $g->count();
            $rate = $this->pct($present, count($days));
            $timed = $g->filter(fn ($r) => $r->time_in);
            $onTime = $timed->filter(fn ($r) => $r->status !== 'late' && $r->time_in <= $lateAt)->count();
            $late = $g->where('status', 'late')->count() + $timed->filter(fn ($r) => $r->status !== 'late' && $r->time_in > $lateAt)->count();
            $avgIn = $timed->isNotEmpty() ? gmdate('H:i', (int) $timed->avg(fn ($r) => strtotime('1970-01-01 ' . $r->time_in . ' UTC'))) : null;

            $out[(int) $uid] = [
                'score'  => min(100, $rate),
                'value'  => "{$present}/" . count($days) . " days ({$rate}%)",
                'detail' => ['school_days' => count($days), 'present' => $present, 'absent' => max(0, count($days) - $present)],
                'punctuality' => $timed->isEmpty() ? null : [
                    'score' => $this->pct($onTime, $timed->count()),
                    'value' => "{$late} late · avg arrival {$avgIn}",
                    'detail' => ['on_time' => $onTime, 'late' => $late, 'avg_arrival' => $avgIn, 'late_after' => substr($lateAt, 0, 5)],
                    'days' => $detail ? $g->sortBy('attendance_date')->map(fn ($r) => ['date' => Carbon::parse($r->attendance_date)->toDateString(), 'in' => $r->time_in ? substr($r->time_in, 0, 5) : null,
                        'late' => $r->status === 'late' || ($r->time_in && $r->time_in > $lateAt)])->values()->all() : null,
                ],
            ];
        }
        // Teachers with a bio record but no clock-ins at all
        foreach ($bio as $uid) {
            $out[(int) $uid] ??= ['score' => 0, 'value' => '0/' . count($days) . ' days recorded', 'detail' => ['school_days' => count($days), 'present' => 0, 'absent' => count($days)], 'punctuality' => null];
        }
        return $out;
    }

    protected function mLessonChecks(array $ids, bool $detail): array
    {
        if (!Schema::hasTable('teacher_lesson_checks')) return [];
        $rows = DB::table('teacher_lesson_checks')
            ->leftJoin('subject', 'subject.id', '=', 'teacher_lesson_checks.subject_id')
            ->leftJoin('schoolclass', 'schoolclass.id', '=', 'teacher_lesson_checks.schoolclass_id')
            ->leftJoin('schoolarm', 'schoolarm.id', '=', 'schoolclass.arm')
            ->whereIn('teacher_lesson_checks.teacher_id', $ids)
            ->where('teacher_lesson_checks.term_id', $this->termId)->where('teacher_lesson_checks.session_id', $this->sessionId)
            ->orderByDesc('check_date')
            ->get(['teacher_lesson_checks.*', 'subject.subject', 'schoolclass.schoolclass', 'schoolarm.arm']);
        $val = ['taught' => 1, 'late' => 0.5, 'substituted' => 0.25, 'absent' => 0];

        $out = [];
        foreach ($rows->groupBy('teacher_id') as $tid => $g) {
            $counted = $g->filter(fn ($r) => isset($val[$r->status]));
            if ($counted->isEmpty()) continue;
            $score = $counted->sum(fn ($r) => $val[$r->status]) / $counted->count() * 100;
            $c = $g->countBy('status');
            $out[(int) $tid] = [
                'score' => $score,
                'value' => ($c['taught'] ?? 0) . ' taught · ' . ($c['late'] ?? 0) . ' late · ' . ($c['absent'] ?? 0) . ' missed',
                'detail' => ['checks' => $g->count()] + $c->all(),
                'records' => $detail ? $g->map(fn ($r) => ['id' => $r->id, 'date' => Carbon::parse($r->check_date)->toDateString(), 'period' => $r->period, 'status' => $r->status,
                    'minutes_late' => $r->minutes_late, 'class' => trim(($r->schoolclass ?? '') . ' ' . ($r->arm ?? '')), 'subject' => $r->subject, 'note' => $r->note])->values()->all() : null,
            ];
        }
        return $out;
    }

    protected function mObservations(array $ids, bool $detail): array
    {
        if (!Schema::hasTable('teacher_observations')) return [];
        $rows = DB::table('teacher_observations')
            ->leftJoin('users as o', 'o.id', '=', 'teacher_observations.observer_id')
            ->leftJoin('subject', 'subject.id', '=', 'teacher_observations.subject_id')
            ->leftJoin('schoolclass', 'schoolclass.id', '=', 'teacher_observations.schoolclass_id')
            ->leftJoin('schoolarm', 'schoolarm.id', '=', 'schoolclass.arm')
            ->whereIn('teacher_observations.teacher_id', $ids)
            ->where('teacher_observations.term_id', $this->termId)->where('teacher_observations.session_id', $this->sessionId)
            ->orderByDesc('observed_on')
            ->get(['teacher_observations.*', 'o.name as observer', 'subject.subject', 'schoolclass.schoolclass', 'schoolarm.arm']);

        $out = [];
        foreach ($rows->groupBy('teacher_id') as $tid => $g) {
            $overall = round($g->avg('overall'), 2);
            $crit = [];
            foreach (TeacherObservation::CRITERIA as $k => $label) {
                $vals = $g->map(fn ($r) => json_decode($r->ratings ?? '{}', true)[$k] ?? null)->filter();
                if ($vals->isNotEmpty()) $crit[] = ['key' => $k, 'label' => $label, 'avg' => round($vals->avg(), 2)];
            }
            $out[(int) $tid] = [
                'score' => max(0, ($overall - 1) / 4 * 100),
                'value' => "{$overall}/5 from {$g->count()} observation" . ($g->count() > 1 ? 's' : ''),
                'detail' => ['observations' => $g->count(), 'overall' => $overall],
                'criteria' => $detail ? $crit : null,
                'records' => $detail ? $g->map(fn ($r) => [
                    'id' => $r->id, 'date' => Carbon::parse($r->observed_on)->toDateString(), 'observer' => $r->observer, 'overall' => (float) $r->overall,
                    'class' => trim(($r->schoolclass ?? '') . ' ' . ($r->arm ?? '')), 'subject' => $r->subject, 'topic' => $r->topic,
                    'minutes_late' => $r->minutes_late, 'ratings' => json_decode($r->ratings ?? '{}', true),
                    'strengths' => $r->strengths, 'improvements' => $r->improvements, 'comments' => $r->comments,
                ])->values()->all() : null,
            ];
        }
        return $out;
    }

    protected function mLessonNotes(array $ids, bool $detail): array
    {
        if (!Schema::hasTable('lesson_notes')) return [];
        $inUse = DB::table('lesson_notes')->where('term_id', $this->termId)->where('session_id', $this->sessionId)->exists();
        if (!$inUse) return [];

        $weeks = max(1, min(14, (int) ceil(count($this->schoolDays()) / 5)));
        $loads = DB::table('subjectteacher')->join('subjectclass', 'subjectclass.subjectteacherid', '=', 'subjectteacher.id')
            ->whereIn('subjectteacher.staffid', $ids)->where('subjectteacher.termid', $this->termId)->where('subjectteacher.sessionid', $this->sessionId)
            ->select('subjectteacher.staffid', 'subjectteacher.subjectid')->distinct()->get()->groupBy('staffid')->map->count();

        $notes = DB::table('lesson_notes')->whereIn('teacher_id', $ids)->where('term_id', $this->termId)->where('session_id', $this->sessionId)
            ->get(['teacher_id', 'status', 'week_no', 'subject_id', 'created_at', 'reviewed_at']);

        $out = [];
        foreach ($ids as $tid) {
            $g = $notes->where('teacher_id', $tid);
            $expected = ($loads[$tid] ?? 0) * $weeks;
            if (!$expected && $g->isEmpty()) continue;
            $submitted = $g->where('status', '!=', 'draft')->count();
            $approved  = $g->whereIn('status', ['approved', 'delivered'])->count();
            $returned  = $g->where('status', 'returned')->count();
            $cover = $expected ? min(100, $submitted / $expected * 100) : 100;
            $apr   = $submitted ? $approved / $submitted * 100 : 0;
            $out[$tid] = [
                'score' => 0.6 * $cover + 0.4 * $apr,
                'value' => "{$submitted}/{$expected} submitted · {$approved} approved",
                'detail' => ['expected' => $expected, 'submitted' => $submitted, 'approved' => $approved, 'returned' => $returned, 'drafts' => $g->where('status', 'draft')->count(), 'weeks' => $weeks],
            ];
        }
        return $out;
    }

    protected function mLms(array $ids): array
    {
        if (!Schema::hasTable('lms_courses')) return [];
        $courses = DB::table('lms_courses')->whereIn('teacher_id', $ids)
            ->where(fn ($q) => $q->whereNull('session_id')->orWhere('session_id', $this->sessionId))
            ->when(Schema::hasColumn('lms_courses', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->get(['id', 'teacher_id', 'is_published']);
        if ($courses->isEmpty()) return [];

        $cids = $courses->pluck('id');
        $lessons = DB::table('lms_lessons')->whereIn('course_id', $cids)->select('course_id', DB::raw('COUNT(*) n'))->groupBy('course_id')->pluck('n', 'course_id');
        $assign  = Schema::hasTable('lms_assignments') ? DB::table('lms_assignments')->whereIn('course_id', $cids)->select('course_id', DB::raw('COUNT(*) n'))->groupBy('course_id')->pluck('n', 'course_id') : collect();
        $quiz    = Schema::hasTable('lms_quizzes') ? DB::table('lms_quizzes')->whereIn('course_id', $cids)->select('course_id', DB::raw('COUNT(*) n'))->groupBy('course_id')->pluck('n', 'course_id') : collect();
        $subs = Schema::hasTable('lms_assignment_submissions') ? DB::table('lms_assignment_submissions')
            ->join('lms_assignments', 'lms_assignments.id', '=', 'lms_assignment_submissions.assignment_id')
            ->whereIn('lms_assignments.course_id', $cids)
            ->get(['lms_assignments.course_id', 'lms_assignment_submissions.status', 'lms_assignment_submissions.submitted_at', 'lms_assignment_submissions.graded_at']) : collect();

        $out = [];
        foreach ($courses->groupBy('teacher_id') as $tid => $cs) {
            $ids2 = $cs->pluck('id');
            $content = $ids2->sum(fn ($c) => ($lessons[$c] ?? 0) + ($assign[$c] ?? 0) + ($quiz[$c] ?? 0));
            $s = $subs->whereIn('course_id', $ids2->all());
            $graded = $s->whereIn('status', ['graded', 'returned']);
            $gradedPct = $s->count() ? $graded->count() / $s->count() * 100 : null;
            $turn = $graded->filter(fn ($x) => $x->graded_at && $x->submitted_at)->map(fn ($x) => abs(Carbon::parse($x->submitted_at)->diffInHours(Carbon::parse($x->graded_at))) / 24);
            $out[(int) $tid] = [
                'score' => $gradedPct === null ? min(100, $content * 8) : 0.4 * min(100, $content * 8) + 0.6 * $gradedPct,
                'value' => "{$cs->count()} course(s) · {$content} items" . ($s->count() ? ' · ' . round($gradedPct) . '% graded' : ''),
                'detail' => ['courses' => $cs->count(), 'published' => $cs->where('is_published', 1)->count(), 'lessons' => $ids2->sum(fn ($c) => $lessons[$c] ?? 0),
                    'assignments' => $ids2->sum(fn ($c) => $assign[$c] ?? 0), 'quizzes' => $ids2->sum(fn ($c) => $quiz[$c] ?? 0),
                    'submissions' => $s->count(), 'graded' => $graded->count(), 'turnaround_days' => $turn->isNotEmpty() ? round($turn->avg(), 1) : null],
            ];
        }
        return $out;
    }

    protected function mClassDuties(array $ids): array
    {
        if (!Schema::hasTable('class_teacher')) return [];
        $ct = DB::table('class_teacher')->whereIn('staffid', $ids)->where('termid', $this->termId)->where('sessionid', $this->sessionId)->get(['staffid', 'schoolclassid']);
        if ($ct->isEmpty()) return [];
        $days = count($this->schoolDays());

        $out = [];
        foreach ($ct->groupBy('staffid') as $tid => $g) {
            $classIds = $g->pluck('schoolclassid')->unique();
            $marked = ($days && Schema::hasTable('student_attendance'))
                ? DB::table('student_attendance')->whereIn('schoolclass_id', $classIds)->where('term_id', $this->termId)->where('session_id', $this->sessionId)
                    ->select('schoolclass_id', DB::raw('COUNT(DISTINCT attendance_date) d'))->groupBy('schoolclass_id')->pluck('d', 'schoolclass_id')
                : collect();
            $regRate = $days ? min(100, $classIds->avg(fn ($c) => ($marked[$c] ?? 0) / $days * 100)) : null;

            $students = DB::table('studentclass')->whereIn('schoolclassid', $classIds)->where('termid', $this->termId)->where('sessionid', $this->sessionId)->pluck('studentId')->unique();
            $commented = Schema::hasTable('studentpersonalityprofiles') ? DB::table('studentpersonalityprofiles')->whereIn('studentid', $students)
                ->where('termid', $this->termId)->where('sessionid', $this->sessionId)->whereNotNull('classteachercomment')->where('classteachercomment', '!=', '')
                ->distinct()->count('studentid') : 0;
            $comRate = $students->count() ? $this->pct($commented, $students->count()) : null;

            $parts = array_filter([$regRate, $comRate], fn ($x) => $x !== null);
            if (!$parts) continue;
            $out[(int) $tid] = [
                'score' => array_sum($parts) / count($parts),
                'value' => ($regRate !== null ? 'register ' . round($regRate) . '%' : '') . ($comRate !== null ? ($regRate !== null ? ' · ' : '') . "comments {$comRate}%" : ''),
                'detail' => ['classes' => $classIds->count(), 'register_rate' => $regRate !== null ? round($regRate, 1) : null, 'comment_rate' => $comRate, 'students' => $students->count()],
            ];
        }
        return $out;
    }

    protected function workload(array $ids): array
    {
        $out = [];
        $loads = DB::table('subjectteacher')->join('subjectclass', 'subjectclass.subjectteacherid', '=', 'subjectteacher.id')
            ->whereIn('subjectteacher.staffid', $ids)->where('subjectteacher.termid', $this->termId)->where('subjectteacher.sessionid', $this->sessionId)
            ->get(['subjectteacher.staffid', 'subjectteacher.subjectid', 'subjectclass.schoolclassid']);
        $periods = collect();
        if (Schema::hasTable('timetable_slots') && Schema::hasTable('timetable_settings')) {
            $periods = DB::table('timetable_slots')->join('timetable_settings', 'timetable_settings.id', '=', 'timetable_slots.setting_id')
                ->whereIn('timetable_slots.teacher_id', $ids)->where('timetable_settings.session_id', $this->sessionId)
                ->where(fn ($q) => $q->whereNull('timetable_settings.term_id')->orWhere('timetable_settings.term_id', $this->termId))
                ->where('timetable_slots.is_free', 0)
                ->select('timetable_slots.teacher_id', DB::raw('COUNT(*) n'))->groupBy('timetable_slots.teacher_id')->pluck('n', 'teacher_id');
        }
        foreach ($ids as $id) {
            $l = $loads->where('staffid', $id);
            $out[$id] = ['subjects' => $l->pluck('subjectid')->unique()->count(), 'classes' => $l->pluck('schoolclassid')->unique()->count(),
                'students' => $this->rows($ids)->where('staff_id', $id)->pluck('student_id')->unique()->count(), 'periods_per_week' => $periods[$id] ?? null];
        }
        return $out;
    }

    /** Composite for each of the last few terms (results-based metrics only where older data is thin). */
    protected function compositeHistory(int $teacherId, ?array $weights): array
    {
        $terms = DB::table('broadsheets')
            ->join('broadsheet_records', 'broadsheet_records.id', '=', 'broadsheets.broadsheet_record_id')
            ->where('broadsheets.staff_id', $teacherId)->where('broadsheets.total', '>', 0)
            ->select('broadsheets.term_id', 'broadsheet_records.session_id')->distinct()
            ->orderByDesc('broadsheet_records.session_id')->orderByDesc('broadsheets.term_id')->limit(6)->get()->reverse();

        $keepT = $this->termId; $keepS = $this->sessionId;
        $out = [];
        foreach ($terms as $t) {
            $this->termId = (int) $t->term_id; $this->sessionId = (int) $t->session_id;
            $this->rowsCache = null; $this->schoolDaysCache = null;
            $c = $this->computeAll([$teacherId], $weights)[$teacherId];
            $out[] = [
                'label' => $this->termShort(DB::table('schoolterm')->where('id', $t->term_id)->value('term')) . ' ' . DB::table('schoolsession')->where('id', $t->session_id)->value('session'),
                'composite' => $c['composite'],
                'results' => $c['metrics']['results']['score'] ?? null,
            ];
        }
        $this->termId = $keepT; $this->sessionId = $keepS; $this->rowsCache = null; $this->schoolDaysCache = null;
        return $out;
    }

    // =========================================================================
    // HELPERS
    // =========================================================================

    protected function previousPeriod(): array
    {
        $ids = DB::table('schoolterm')->orderBy('id')->pluck('id')->values();
        $pos = $ids->search($this->termId);
        if ($pos !== false && $pos > 0) return [$ids[$pos - 1], $this->sessionId];
        $ps = DB::table('schoolsession')->where('id', '<', $this->sessionId)->orderByDesc('id')->value('id');
        return $ps && $ids->isNotEmpty() ? [$ids->last(), $ps] : [null, null];
    }

    protected function termShort(?string $t): string
    {
        $t = strtolower((string) $t);
        return str_contains($t, 'first') ? '1st' : (str_contains($t, 'second') ? '2nd' : (str_contains($t, 'third') ? '3rd' : (string) $t));
    }

    protected function pct($a, $b): float
    {
        return $b > 0 ? round($a / $b * 100, 1) : 0.0;
    }
}
