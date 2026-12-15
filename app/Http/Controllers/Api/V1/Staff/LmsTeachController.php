<?php

namespace App\Http\Controllers\Api\V1\Staff;

use App\Http\Controllers\Api\V1\ApiController;
use App\Models\LmsAssignment;
use App\Models\LmsAssignmentSubmission;
use App\Models\LmsCourse;
use App\Models\LmsLesson;
use App\Models\LmsQuiz;
use App\Models\LmsQuizAttempt;
use App\Services\Lms\EnrollmentService;
use App\Services\Lms\LearningMonitorService;
use App\Services\Lms\ProgressService;
use App\Services\Messaging\PortalNotifier;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Teacher side of the LMS in the app: the Learning Monitor (who is studying,
 * who is slipping, reminders) and grading (assignment submissions and quiz
 * attempts with essay answers).
 *
 * Same rights as the web pages: "Grade coursework" = the teacher's own
 * courses; "Manage courses" = every course.
 */
class LmsTeachController extends ApiController
{
    public function __construct(protected LearningMonitorService $monitor) {}

    // ── Learning Monitor ───────────────────────────────────────────────

    /** GET staff/lms/monitor?course=&period=7d|30d|term|holiday&scope=holiday */
    public function monitor(Request $request)
    {
        if ($deny = $this->deny($request)) return $deny;
        $all = $this->courses($request);
        $courses = $this->scoped($request, $all);
        if ($courses === null) return $this->fail('That course is not yours.', 403, 'forbidden');
        [$from, $to] = $this->period($request, $courses);

        try {
            $d = $this->monitor->build($courses, $from, $to);
        } catch (\Throwable $e) {
            Log::error('API learning monitor failed', ['e' => $e->getMessage()]);
            return $this->fail('Could not load activity.', 500, 'server_error');
        }

        return $this->ok([
            'kpis'      => $d['kpis'] + ['to_grade' => count($this->queue($all))],
            'students'  => collect($d['rows'])->map(fn ($r) => $r + ['last_active' => $this->iso($r['last_active'] ?? null)])->values(),
            'series'    => array_values($d['series']),
            'courses'   => $d['perCourse'],
            'feed'      => collect($d['feed'])->take(40)->map(fn ($f) => $f + ['at' => $this->iso($f['at'] ?? null)])->values(),
            'period'    => $d['period'],
            'tracking'  => $d['tracking'],
        ], null, 200, [
            'course_list' => $all->map(fn ($c) => ['id' => (int) $c->id, 'title' => $c->title, 'holiday' => !empty(($c->settings ?? [])['holiday_programme'])])->values(),
            'is_admin'    => $this->isAdmin($request),
        ]);
    }

    /** GET staff/lms/monitor/students/{student} */
    public function student(Request $request, int $student)
    {
        if ($deny = $this->deny($request)) return $deny;
        $courses = $this->scoped($request, $this->courses($request));
        if ($courses === null) return $this->fail('That course is not yours.', 403, 'forbidden');
        if (!DB::table('lms_enrollments')->where('student_id', $student)->whereIn('course_id', $courses->pluck('id'))->exists()) {
            return $this->fail('This student is not in your courses.', 404, 'not_found');
        }
        [$from, $to] = $this->period($request, $courses);
        $d = $this->monitor->student($student, $courses, $from, $to);
        $d['timeline'] = collect($d['timeline'])->map(fn ($x) => $x + ['at' => $this->iso($x['at'] ?? null)])->values();
        return $this->ok($d);
    }

    /** POST staff/lms/monitor/remind { student_ids[], title, message, course_id? } */
    public function remind(Request $request)
    {
        if ($deny = $this->deny($request)) return $deny;
        $data = $request->validate([
            'student_ids'   => 'required|array|min:1|max:500',
            'student_ids.*' => 'integer',
            'title'         => 'required|string|max:150',
            'message'       => 'required|string|max:1000',
            'course_id'     => 'nullable|integer',
        ]);
        $courses = $this->courses($request);
        $allowed = DB::table('lms_enrollments')->whereIn('course_id', $courses->pluck('id'))->whereIn('student_id', $data['student_ids'])
            ->pluck('student_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
        if (!$allowed) return $this->fail('None of those students are in your courses.', 422, 'none_allowed');

        $url = !empty($data['course_id']) && $courses->contains('id', (int) $data['course_id'])
            ? $this->safeRoute('lms.learn.show', (int) $data['course_id']) : $this->safeRoute('lms.learn.index');
        try {
            $sent = PortalNotifier::available() ? PortalNotifier::toStudents($allowed, $data['title'], $data['message'], $url, 'notice') : 0;
        } catch (\Throwable $e) {
            Log::warning('API LMS reminder failed', ['e' => $e->getMessage()]);
            return $this->fail('Notifications are not available right now.', 500, 'server_error');
        }
        return $this->ok(['students' => count($allowed), 'sent' => $sent],
            'Reminder sent to ' . count($allowed) . ' student(s).' . ($sent === 0 ? ' (No portal accounts found for them yet.)' : ''));
    }

    // ── Grading ────────────────────────────────────────────────────────

    /** GET staff/lms/grading — everything waiting to be marked, oldest first. */
    public function grading(Request $request)
    {
        if ($deny = $this->deny($request)) return $deny;
        $courses = $this->courses($request);
        $items = $this->queue($courses);
        return $this->ok($items, null, 200, [
            'assignments' => collect($items)->where('kind', 'assignment')->count(),
            'quizzes'     => collect($items)->where('kind', 'quiz')->count(),
        ]);
    }

    /** GET staff/lms/courses/{course}/assignments/{assignment}/submissions */
    public function submissions(Request $request, int $course, int $assignment)
    {
        if ($deny = $this->deny($request)) return $deny;
        [$c, $a] = $this->assignment($request, $course, $assignment);
        if (!$a) return $this->fail('Assignment not found.', 404, 'not_found');

        $subs = DB::table('lms_assignment_submissions')->where('assignment_id', $a->id)->get();
        $enrolled = DB::table('lms_enrollments')->where('course_id', $c->id)->pluck('student_id')->map(fn ($v) => (int) $v);
        $info = $this->monitor->studentInfo($enrolled->merge($subs->pluck('student_id'))->unique()->values()->all());
        $rubric = $a->hasRubric() ? array_values(array_map(fn ($r) => ['name' => $r['name'] ?? ($r['label'] ?? 'Criterion'), 'max' => (float) ($r['max'] ?? 0)], $a->rubric)) : [];

        $rows = $subs->map(function ($s) use ($info, $a) {
            $late = $a->due_at && $s->submitted_at && Carbon::parse($s->submitted_at)->gt($a->due_at);
            return [
                'id'           => (int) $s->id,
                'student_id'   => (int) $s->student_id,
                'name'         => $info[$s->student_id]['name'] ?? 'Student',
                'adm'          => $info[$s->student_id]['adm'] ?? null,
                'class'        => $info[$s->student_id]['class'] ?? '',
                'body'         => $s->body,
                'file'         => $s->file_path ? ['name' => $s->file_name ?: basename($s->file_path), 'url' => $this->fileUrl($s->file_path)] : null,
                'submitted_at' => $this->iso($s->submitted_at),
                'late'         => $late,
                'status'       => $s->status,
                'score'        => $this->num($s->score),
                'feedback'     => $s->feedback,
                'rubric_scores'=> array_values((array) (json_decode($s->rubric_scores ?? 'null', true) ?? [])),
                'graded_at'    => $this->iso($s->graded_at),
            ];
        })->sortBy(fn ($r) => [$r['status'] === 'submitted' ? 0 : 1, $r['submitted_at'] ?? ''])->values();

        $submitted = $subs->pluck('student_id')->map(fn ($v) => (int) $v)->all();
        $missing = $enrolled->reject(fn ($id) => in_array($id, $submitted, true))->map(fn ($id) => [
            'student_id' => $id, 'name' => $info[$id]['name'] ?? 'Student', 'class' => $info[$id]['class'] ?? '',
        ])->sortBy('name')->values();

        return $this->ok([
            'assignment' => [
                'id' => (int) $a->id, 'course_id' => (int) $c->id, 'course' => $c->title, 'title' => $a->title,
                'instructions' => $a->instructions, 'max_score' => $this->num($a->max_score), 'due_at' => $this->iso($a->due_at),
                'rubric' => $rubric,
            ],
            'submissions' => $rows,
            'not_submitted' => $missing,
            'counts' => [
                'enrolled' => $enrolled->count(), 'submitted' => $subs->count(),
                'to_grade' => $subs->where('status', 'submitted')->count(), 'graded' => $subs->where('status', 'graded')->count(),
            ],
        ]);
    }

    /** POST staff/lms/courses/{course}/assignments/{assignment}/submissions/{submission}/grade { score | rubric_scores[], feedback } */
    public function gradeSubmission(Request $request, int $course, int $assignment, int $submission)
    {
        if ($deny = $this->deny($request)) return $deny;
        [$c, $a] = $this->assignment($request, $course, $assignment);
        $s = $a ? LmsAssignmentSubmission::where('id', $submission)->where('assignment_id', $a->id)->first() : null;
        if (!$s) return $this->fail('Submission not found.', 404, 'not_found');

        $rubricScores = null;
        if ($a->hasRubric()) {
            $request->validate(['rubric_scores' => 'nullable|array', 'feedback' => 'nullable|string|max:5000']);
            $rubricScores = [];
            $score = 0.0;
            foreach (array_values($a->rubric) as $i => $crit) {
                $max = (float) ($crit['max'] ?? 0);
                $val = max(0, min($max, (float) $request->input("rubric_scores.$i", 0)));
                $rubricScores[$i] = $val;
                $score += $val;
            }
            $feedback = $request->input('feedback');
        } else {
            $data = $request->validate([
                'score'    => 'required|numeric|min:0|max:' . $a->max_score,
                'feedback' => 'nullable|string|max:5000',
            ]);
            $score = (float) $data['score'];
            $feedback = $data['feedback'] ?? null;
        }

        $s->update([
            'score' => $score, 'rubric_scores' => $rubricScores, 'feedback' => $feedback,
            'status' => 'graded', 'graded_by' => $request->user()->id, 'graded_at' => now(),
        ]);

        try {
            $userId = DB::table('users')->where('student_id', $s->student_id)->value('id');
            if ($userId) {
                $shown = rtrim(rtrim(number_format($score, 2), '0'), '.');
                PortalNotifier::toUsers([(int) $userId], 'Assignment graded',
                    "Your submission for \"{$a->title}\" was graded: {$shown}/" . (float) $a->max_score . '.',
                    $this->safeRoute('lms.learn.show', $c->id), 'result');
            }
        } catch (\Throwable $e) {}

        return $this->ok(['id' => (int) $s->id, 'score' => $this->num($score), 'status' => 'graded'], 'Grade saved.');
    }

    /** GET staff/lms/courses/{course}/quizzes/{quiz}/review — attempts waiting for essay marks. */
    public function quizReview(Request $request, int $course, int $quiz)
    {
        if ($deny = $this->deny($request)) return $deny;
        [$c, $q] = $this->quiz($request, $course, $quiz);
        if (!$q) return $this->fail('Quiz not found.', 404, 'not_found');

        $questions = $q->questions()->get();
        $essays = $questions->where('type', 'essay')->values();
        $attempts = LmsQuizAttempt::where('quiz_id', $q->id)->where('needs_review', true)->orderBy('submitted_at')->get();
        $info = $this->monitor->studentInfo($attempts->pluck('student_id')->map(fn ($v) => (int) $v)->unique()->values()->all());

        return $this->ok([
            'quiz' => [
                'id' => (int) $q->id, 'course_id' => (int) $c->id, 'course' => $c->title, 'title' => $q->title,
                'pass_mark' => (int) $q->pass_mark, 'max_score' => $this->num($questions->sum('points')),
            ],
            'questions' => $essays->map(fn ($x) => ['id' => (int) $x->id, 'question' => $x->question, 'points' => $this->num($x->points), 'explanation' => $x->explanation])->values(),
            'attempts' => $attempts->map(function ($t) use ($info, $essays) {
                $ans = is_array($t->answers) ? $t->answers : [];
                $marks = is_array($t->marks) ? $t->marks : [];
                $essayMarks = 0.0;
                foreach ($essays as $e) $essayMarks += (float) ($marks[$e->id] ?? 0);
                return [
                    'id' => (int) $t->id,
                    'student_id' => (int) $t->student_id,
                    'name' => $info[$t->student_id]['name'] ?? 'Student',
                    'class' => $info[$t->student_id]['class'] ?? '',
                    'submitted_at' => $this->iso($t->submitted_at),
                    'auto_score' => $this->num((float) $t->score - $essayMarks),
                    'max_score' => $this->num($t->max_score),
                    'answers' => $essays->map(fn ($e) => [
                        'question_id' => (int) $e->id,
                        'answer' => is_array($ans[$e->id] ?? null) ? implode(', ', $ans[$e->id]) : (string) ($ans[$e->id] ?? ''),
                        'marks' => array_key_exists($e->id, $marks) ? $this->num($marks[$e->id]) : null,
                    ])->values(),
                ];
            })->values(),
        ]);
    }

    /** POST staff/lms/courses/{course}/quizzes/{quiz}/attempts/{attempt}/grade { marks: {question_id: points} } */
    public function gradeAttempt(Request $request, int $course, int $quiz, int $attempt)
    {
        if ($deny = $this->deny($request)) return $deny;
        [$c, $q] = $this->quiz($request, $course, $quiz);
        $t = $q ? LmsQuizAttempt::where('id', $attempt)->where('quiz_id', $q->id)->first() : null;
        if (!$t) return $this->fail('Attempt not found.', 404, 'not_found');
        $request->validate(['marks' => 'nullable|array', 'marks.*' => 'nullable|numeric|min:0']);

        $questions = $q->questions()->get()->keyBy('id');
        $marks = is_array($t->marks) ? $t->marks : [];
        foreach ((array) $request->input('marks', []) as $qid => $pts) {
            if (!isset($questions[$qid])) continue;
            $marks[$qid] = max(0, min((float) $questions[$qid]->points, (float) $pts));
        }
        $score = array_sum(array_map('floatval', $marks));
        $maxScore = (float) ($t->max_score ?: $questions->sum('points'));
        $percent = $maxScore > 0 ? (int) round($score / $maxScore * 100) : 0;
        $passed = $percent >= (int) $q->pass_mark;

        $t->update([
            'marks' => $marks, 'score' => $score, 'percent' => $percent, 'passed' => $passed,
            'needs_review' => false, 'graded_by' => $request->user()->id, 'graded_at' => now(),
        ]);

        try {
            $userId = DB::table('users')->where('student_id', $t->student_id)->value('id');
            if ($userId) {
                PortalNotifier::toUsers([(int) $userId], 'Quiz graded', "Your attempt at \"{$q->title}\" was graded: {$percent}%.",
                    $this->safeRoute('lms.learn.show', $c->id), 'result');
            }
        } catch (\Throwable $e) {}

        if ($passed && $q->lesson_id) {
            $lesson = LmsLesson::find($q->lesson_id);
            if ($lesson && (int) $lesson->course_id === (int) $c->id) {
                try { app(ProgressService::class)->markLesson($c, $lesson, (int) $t->student_id, true); } catch (\Throwable $e) {}
            }
        }

        return $this->ok(['id' => (int) $t->id, 'score' => $this->num($score), 'percent' => $percent, 'passed' => $passed], 'Attempt graded.');
    }

    // ── helpers ─────────────────────────────────────────────────────────

    protected function isAdmin(Request $request): bool
    {
        try { return $request->user()->can('Manage courses'); } catch (\Throwable $e) { return false; }
    }

    protected function deny(Request $request)
    {
        $u = $request->user();
        $ok = false;
        try { $ok = $u->can('Manage courses') || $u->can('Grade coursework'); } catch (\Throwable $e) {}
        if (!Schema::hasTable('lms_courses')) return $this->fail('E-learning is not set up on this portal.', 404, 'not_available');
        return $ok ? null : $this->fail('You do not have access to e-learning grading.', 403, 'forbidden');
    }

    /** Courses this user may monitor and grade. */
    protected function courses(Request $request): Collection
    {
        $admin = $this->isAdmin($request);
        return LmsCourse::query()
            ->when(!$admin, fn ($q) => $q->where('teacher_id', $request->user()->id))
            ->orderBy('title')->get(['id', 'title', 'teacher_id', 'settings', 'session_id', 'term_id', 'schoolclass_id']);
    }

    /** null = asked for a course that is not theirs. */
    protected function scoped(Request $request, Collection $all): ?Collection
    {
        $id = $request->integer('course');
        if ($id) {
            $one = $all->where('id', $id)->values();
            return $one->isEmpty() ? null : $one;
        }
        if ($request->input('scope') === 'holiday') {
            return $all->filter(fn ($c) => !empty(($c->settings ?? [])['holiday_programme']))->values();
        }
        return $all;
    }

    /** Same presets as the web monitor: 7d (default), 30d, term, holiday. */
    protected function period(Request $request, Collection $courses): array
    {
        $p = $request->input('period', '7d');
        if ($p === 'holiday') {
            $win = $courses->map(fn ($c) => $c->settings ?? [])->filter(fn ($s) => !empty($s['holiday_programme']) && !empty($s['holiday_from']));
            if ($win->isNotEmpty()) {
                $from = Carbon::parse($win->min('holiday_from'));
                $to = Carbon::parse($win->max('holiday_until') ?: now())->min(now());
                return [$from, $to->max($from)];
            }
        }
        if ($p === 'term' && Schema::hasTable('attendance_term_settings')) {
            try {
                $set = DB::table('attendance_term_settings')->where('session_id', EnrollmentService::currentSessionId())
                    ->where('term_id', EnrollmentService::currentTermId())->first();
                if ($set) return [Carbon::parse($set->resumption_date), Carbon::parse($set->vacation_date)->min(now())];
            } catch (\Throwable $e) {}
        }
        $days = $p === '30d' ? 29 : 6;
        return [now()->subDays($days)->startOfDay(), now()];
    }

    protected function grantedCourse(Request $request, int $course): ?LmsCourse
    {
        $c = LmsCourse::find($course);
        if (!$c) return null;
        if ($this->isAdmin($request)) return $c;
        return (int) $c->teacher_id === (int) $request->user()->id ? $c : null;
    }

    protected function assignment(Request $request, int $course, int $assignment): array
    {
        $c = $this->grantedCourse($request, $course);
        $a = $c ? LmsAssignment::where('id', $assignment)->where('course_id', $c->id)->first() : null;
        return [$c, $a];
    }

    protected function quiz(Request $request, int $course, int $quiz): array
    {
        $c = $this->grantedCourse($request, $course);
        $q = $c ? LmsQuiz::where('id', $quiz)->where('course_id', $c->id)->first() : null;
        return [$c, $q];
    }

    /** Ungraded submissions + attempts needing essay marks, with the ids the app needs. */
    protected function queue(Collection $courses): array
    {
        $ids = $courses->pluck('id')->all();
        if (!$ids) return [];
        $titles = $courses->pluck('title', 'id');
        $out = [];

        $assignments = DB::table('lms_assignments')->whereIn('course_id', $ids)->get(['id', 'course_id', 'title', 'due_at', 'max_score'])->keyBy('id');
        $subs = $assignments->isEmpty() ? collect() : DB::table('lms_assignment_submissions')
            ->whereIn('assignment_id', $assignments->keys())->where('status', 'submitted')->get(['id', 'assignment_id', 'student_id', 'submitted_at']);

        $quizzes = DB::table('lms_quizzes')->whereIn('course_id', $ids)->get(['id', 'course_id', 'title'])->keyBy('id');
        $attempts = ($quizzes->isEmpty() || !Schema::hasColumn('lms_quiz_attempts', 'needs_review')) ? collect()
            : DB::table('lms_quiz_attempts')->whereIn('quiz_id', $quizzes->keys())->where('needs_review', 1)->get(['id', 'quiz_id', 'student_id', 'submitted_at']);

        $info = $this->monitor->studentInfo($subs->pluck('student_id')->merge($attempts->pluck('student_id'))->map(fn ($v) => (int) $v)->unique()->values()->all());

        foreach ($subs as $s) {
            $a = $assignments[$s->assignment_id];
            $out[] = [
                'kind' => 'assignment', 'course_id' => (int) $a->course_id, 'course' => $titles[$a->course_id] ?? '',
                'item_id' => (int) $a->id, 'entry_id' => (int) $s->id, 'title' => $a->title,
                'student' => $info[$s->student_id]['name'] ?? 'Student', 'class' => $info[$s->student_id]['class'] ?? '',
                'at' => $this->iso($s->submitted_at), 'late' => $a->due_at && $s->submitted_at && Carbon::parse($s->submitted_at)->gt(Carbon::parse($a->due_at)),
            ];
        }
        foreach ($attempts as $t) {
            $q = $quizzes[$t->quiz_id];
            $out[] = [
                'kind' => 'quiz', 'course_id' => (int) $q->course_id, 'course' => $titles[$q->course_id] ?? '',
                'item_id' => (int) $q->id, 'entry_id' => (int) $t->id, 'title' => $q->title,
                'student' => $info[$t->student_id]['name'] ?? 'Student', 'class' => $info[$t->student_id]['class'] ?? '',
                'at' => $this->iso($t->submitted_at), 'late' => false,
            ];
        }
        usort($out, fn ($a, $b) => strcmp((string) $a['at'], (string) $b['at']));
        return $out;
    }

    protected function fileUrl(string $path): string
    {
        try { return Storage::disk('public')->url($path); } catch (\Throwable $e) { return asset('storage/' . ltrim($path, '/')); }
    }

    protected function safeRoute(string $name, ...$params): ?string
    {
        try { return route($name, $params); } catch (\Throwable $e) { return null; }
    }

    protected function iso($v): ?string
    {
        if (!$v) return null;
        try { return Carbon::parse($v)->toIso8601String(); } catch (\Throwable $e) { return null; }
    }
}
