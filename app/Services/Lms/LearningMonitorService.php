<?php
// app/Services/Lms/LearningMonitorService.php

namespace App\Services\Lms;

use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Teacher/admin view of what learners are doing across courses in a period:
 * who is active / slipping / inactive, time on task, lessons, quiz and
 * assignment results, a daily trend, an hour-by-weekday heatmap, a live
 * activity feed and a grading queue.
 */
class LearningMonitorService
{
    public function build(Collection $courses, Carbon $from, Carbon $to): array
    {
        $courseIds = $courses->pluck('id')->all();
        $from = $from->copy()->startOfDay(); $to = $to->copy()->endOfDay();
        $periodDays = max(1, (int) round(abs($from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()))) + 1);

        $enrol = $courseIds ? DB::table('lms_enrollments')->whereIn('course_id', $courseIds)->get(['course_id', 'student_id', 'progress_percent', 'status']) : collect();
        $studentIds = $enrol->pluck('student_id')->map(fn ($v) => (int) $v)->unique()->values();

        $acts = (ActivityService::ready() && $courseIds) ? DB::table('lms_activity')->whereIn('course_id', $courseIds)
            ->whereBetween('activity_date', [$from->toDateString(), $to->toDateString()])
            ->get(['student_id', 'course_id', 'lesson_id', 'type', 'seconds', 'points', 'meta', 'activity_date', 'created_at', 'updated_at']) : collect();
        $lastEver = (ActivityService::ready() && $courseIds) ? DB::table('lms_activity')->whereIn('course_id', $courseIds)
            ->groupBy('student_id')->selectRaw('student_id, MAX(updated_at) last')->pluck('last', 'student_id') : collect();

        // quizzes & assignments in these courses
        $quizIds = $courseIds ? DB::table('lms_quizzes')->whereIn('course_id', $courseIds)->pluck('id') : collect();
        $attempts = $quizIds->isNotEmpty() ? DB::table('lms_quiz_attempts')->whereIn('quiz_id', $quizIds)
            ->whereBetween('submitted_at', [$from, $to])->get(['student_id', 'quiz_id', 'percent', 'passed']) : collect();
        $assignments = $courseIds ? DB::table('lms_assignments')->whereIn('course_id', $courseIds)->where('is_published', 1)->get(['id', 'course_id', 'due_at', 'title', 'max_score']) : collect();
        $subs = $assignments->isNotEmpty() ? DB::table('lms_assignment_submissions')->whereIn('assignment_id', $assignments->pluck('id'))
            ->get(['id', 'assignment_id', 'student_id', 'status', 'score', 'submitted_at', 'graded_at']) : collect();
        $lessonsDone = $courseIds ? DB::table('lms_lesson_progress')->whereIn('course_id', $courseIds)->where('completed', 1)
            ->whereBetween('completed_at', [$from, $to])->get(['student_id']) : collect();

        $info = $this->studentInfo($studentIds->all());

        // ── per-student rows ──────────────────────────────────────────────
        $rows = $studentIds->map(function ($sid) use ($enrol, $acts, $lastEver, $attempts, $assignments, $subs, $lessonsDone, $info, $periodDays, $courses) {
            $a = $acts->where('student_id', $sid);
            $e = $enrol->where('student_id', $sid);
            $myAssign = $assignments->whereIn('course_id', $e->pluck('course_id')->all());
            $dueByNow = $myAssign->filter(fn ($x) => $x->due_at && Carbon::parse($x->due_at)->isPast());
            $mySubs = $subs->where('student_id', $sid);
            $missing = $dueByNow->reject(fn ($x) => $mySubs->contains('assignment_id', $x->id))->count();
            $att = $attempts->where('student_id', $sid);
            $activeDays = $a->pluck('activity_date')->unique()->count();
            $minutes = (int) round($a->where('type', 'study')->sum('seconds') / 60);
            $last = $lastEver[$sid] ?? null;
            $daysSince = $last ? (int) round(abs(now()->startOfDay()->diffInDays(Carbon::parse($last)->startOfDay()))) : null;
            // ~2 active days a week = active; fewer = slipping; none in the period = inactive
            $needed = max(1, (int) ceil(2 * $periodDays / 7));
            $status = $last === null ? 'never' : ($activeDays === 0 ? 'inactive' : ($activeDays >= $needed ? 'active' : 'slipping'));

            return [
                'id' => $sid, 'name' => $info[$sid]['name'] ?? 'Student', 'adm' => $info[$sid]['adm'] ?? null, 'class' => $info[$sid]['class'] ?? '',
                'courses' => $e->count(), 'progress' => (int) round($e->avg('progress_percent') ?? 0),
                'active_days' => $activeDays, 'minutes' => $minutes, 'lessons' => $lessonsDone->where('student_id', $sid)->count(),
                'quizzes' => $att->count(), 'quiz_avg' => $att->isNotEmpty() ? round($att->avg('percent')) : null,
                'submitted' => $mySubs->count(), 'missing' => $missing, 'points' => (int) $a->sum('points'),
                'last_active' => $last, 'days_since' => $daysSince, 'status' => $status,
            ];
        });

        $order = ['never' => 0, 'inactive' => 1, 'slipping' => 2, 'active' => 3];
        $rows = $rows->sortBy(fn ($r) => [$order[$r['status']], $r['name']])->values();

        // ── daily series ──────────────────────────────────────────────────
        $series = [];
        foreach (CarbonPeriod::create($from, min($to, now())) as $d) {
            $ds = $d->toDateString(); $day = $acts->where('activity_date', $ds);
            $series[] = ['date' => $ds, 'label' => $d->format('j M'), 'learners' => $day->pluck('student_id')->unique()->count(), 'minutes' => (int) round($day->where('type', 'study')->sum('seconds') / 60)];
        }

        // ── weekday × hour heatmap (events) ───────────────────────────────
        $heat = array_fill(0, 7, array_fill(0, 24, 0));
        foreach ($acts as $x) { $t = Carbon::parse($x->updated_at ?? $x->created_at); $heat[$t->dayOfWeekIso - 1][(int) $t->format('G')]++; }

        // ── feed ─────────────────────────────────────────────────────────
        $lessonTitles = $acts->pluck('lesson_id')->filter()->unique()->isNotEmpty() ? DB::table('lms_lessons')->whereIn('id', $acts->pluck('lesson_id')->filter()->unique())->pluck('title', 'id') : collect();
        $feed = $acts->whereIn('type', ['complete_lesson', 'quiz_attempt', 'submit_assignment', 'discussion', 'study'])
            ->sortByDesc(fn ($x) => $x->updated_at ?? $x->created_at)->take(60)
            ->map(function ($x) use ($info, $courses, $lessonTitles) {
                $m = json_decode($x->meta ?? '{}', true) ?: [];
                return ['student' => $info[$x->student_id]['name'] ?? 'Student', 'class' => $info[$x->student_id]['class'] ?? '', 'type' => $x->type,
                    'course' => $courses->firstWhere('id', $x->course_id)->title ?? '', 'lesson' => $lessonTitles[$x->lesson_id] ?? null,
                    'minutes' => $x->type === 'study' ? round($x->seconds / 60) : null, 'percent' => $m['percent'] ?? null, 'title' => $m['title'] ?? null,
                    'at' => $x->updated_at ?? $x->created_at];
            })->values();

        // ── KPIs ─────────────────────────────────────────────────────────
        $total = $rows->count();
        $kpis = [
            'learners'     => $total,
            'active'       => $rows->where('status', 'active')->count(),
            'slipping'     => $rows->where('status', 'slipping')->count(),
            'inactive'     => $rows->whereIn('status', ['inactive', 'never'])->count(),
            'minutes'      => (int) $rows->sum('minutes'),
            'avg_minutes'  => $total ? round($rows->sum('minutes') / $total) : 0,
            'lessons'      => (int) $rows->sum('lessons'),
            'quiz_attempts'=> $attempts->count(),
            'quiz_avg'     => $attempts->isNotEmpty() ? round($attempts->avg('percent')) : null,
            'submissions'  => $subs->filter(fn ($s) => $s->submitted_at && Carbon::parse($s->submitted_at)->between(now()->parse($from), now()->parse($to)))->count(),
            'to_grade'     => 0,
            'avg_progress' => $total ? round($rows->avg('progress')) : 0,
        ];

        $queue = $this->gradingQueue($courses, $assignments, $subs, $quizIds, $info);
        $kpis['to_grade'] = count($queue);

        $perCourse = $courses->map(function ($c) use ($enrol, $acts, $attempts, $subs, $assignments) {
            $e = $enrol->where('course_id', $c->id);
            $a = $acts->where('course_id', $c->id);
            return ['id' => $c->id, 'title' => $c->title, 'learners' => $e->count(), 'active' => $a->pluck('student_id')->unique()->count(),
                'minutes' => (int) round($a->where('type', 'study')->sum('seconds') / 60), 'progress' => (int) round($e->avg('progress_percent') ?? 0),
                'holiday' => !empty(($c->settings ?? [])['holiday_programme'])];
        })->sortByDesc('active')->values();

        return compact('kpis', 'rows', 'series', 'heat', 'feed', 'queue', 'perCourse') + [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'days' => $periodDays],
            'tracking' => ActivityService::ready(),
        ];
    }

    /** Ungraded assignment submissions and quiz attempts waiting for manual marking. */
    protected function gradingQueue(Collection $courses, Collection $assignments, Collection $subs, Collection $quizIds, array $info): array
    {
        $out = [];
        foreach ($subs->where('status', 'submitted') as $s) {
            $a = $assignments->firstWhere('id', $s->assignment_id);
            if (!$a) continue;
            $out[] = ['kind' => 'assignment', 'title' => $a->title, 'course' => $courses->firstWhere('id', $a->course_id)->title ?? '', 'student' => $info[$s->student_id]['name'] ?? 'Student',
                'class' => $info[$s->student_id]['class'] ?? '', 'at' => $s->submitted_at, 'late' => $a->due_at && $s->submitted_at && $s->submitted_at > $a->due_at,
                'url' => route('lms.assignments.submissions', [$a->course_id, $a->id])];
        }
        if ($quizIds->isNotEmpty() && Schema::hasColumn('lms_quiz_attempts', 'needs_review')) {
            $quizzes = DB::table('lms_quizzes')->whereIn('id', $quizIds)->get(['id', 'title', 'course_id'])->keyBy('id');
            foreach (DB::table('lms_quiz_attempts')->whereIn('quiz_id', $quizIds)->where('needs_review', 1)->get(['quiz_id', 'student_id', 'submitted_at']) as $t) {
                $q = $quizzes[$t->quiz_id];
                $out[] = ['kind' => 'quiz', 'title' => $q->title, 'course' => $courses->firstWhere('id', $q->course_id)->title ?? '', 'student' => $info[$t->student_id]['name'] ?? 'Student',
                    'class' => $info[$t->student_id]['class'] ?? '', 'at' => $t->submitted_at, 'late' => false, 'url' => route('lms.quizzes.review', [$q->course_id, $q->id])];
            }
        }
        usort($out, fn ($a, $b) => strcmp((string) $a['at'], (string) $b['at']));   // oldest first
        return $out;
    }

    /** Name, admission no. and latest class for each student. */
    public function studentInfo(array $ids): array
    {
        if (!$ids) return [];
        $names = DB::table('studentRegistration')->whereIn('id', $ids)->get(['id', 'firstname', 'lastname', 'othername', 'admissionNo']);
        $classes = DB::table('studentclass')->join('schoolclass', 'schoolclass.id', '=', 'studentclass.schoolclassid')
            ->leftJoin('schoolarm', 'schoolarm.id', '=', 'schoolclass.arm')->whereIn('studentclass.studentId', $ids)
            ->orderByRaw('CAST(studentclass.sessionid AS UNSIGNED) asc, CAST(studentclass.termid AS UNSIGNED) asc')
            ->get(['studentclass.studentId', 'schoolclass.schoolclass', 'schoolarm.arm'])
            ->mapWithKeys(fn ($r) => [(int) $r->studentId => trim($r->schoolclass . ' ' . ($r->arm ?? ''))]);
        $out = [];
        foreach ($names as $n) {
            $out[(int) $n->id] = ['name' => trim(ucwords(strtolower($n->lastname . ' ' . $n->firstname))), 'adm' => $n->admissionNo, 'class' => $classes[(int) $n->id] ?? ''];
        }
        return $out;
    }

    /** One student's activity timeline across the given courses. */
    public function student(int $studentId, Collection $courses, Carbon $from, Carbon $to): array
    {
        $ids = $courses->pluck('id')->all();
        $acts = ActivityService::ready() ? DB::table('lms_activity')->where('student_id', $studentId)->whereIn('course_id', $ids)
            ->whereBetween('activity_date', [$from->toDateString(), $to->toDateString()])->orderByDesc('updated_at')->get() : collect();
        $lessonTitles = DB::table('lms_lessons')->whereIn('id', $acts->pluck('lesson_id')->filter()->unique())->pluck('title', 'id');
        $enrol = DB::table('lms_enrollments')->where('student_id', $studentId)->whereIn('course_id', $ids)->get(['course_id', 'progress_percent', 'status']);
        $byDay = [];
        foreach (CarbonPeriod::create($from, min($to->copy(), now())) as $d) {
            $day = $acts->where('activity_date', $d->toDateString());
            $byDay[] = ['label' => $d->format('j M'), 'minutes' => (int) round($day->where('type', 'study')->sum('seconds') / 60), 'events' => $day->count()];
        }
        return [
            'info' => $this->studentInfo([$studentId])[$studentId] ?? ['name' => 'Student'],
            'courses' => $enrol->map(fn ($e) => ['title' => $courses->firstWhere('id', $e->course_id)->title ?? '', 'progress' => (int) $e->progress_percent, 'status' => $e->status])->values(),
            'by_day' => $byDay,
            'timeline' => $acts->take(80)->map(function ($x) use ($courses, $lessonTitles) {
                $m = json_decode($x->meta ?? '{}', true) ?: [];
                return ['type' => $x->type, 'course' => $courses->firstWhere('id', $x->course_id)->title ?? '', 'lesson' => $lessonTitles[$x->lesson_id] ?? null,
                    'minutes' => $x->type === 'study' ? round($x->seconds / 60, 1) : null, 'percent' => $m['percent'] ?? null, 'title' => $m['title'] ?? null,
                    'points' => $x->points, 'at' => $x->updated_at ?? $x->created_at];
            })->values(),
        ];
    }
}
