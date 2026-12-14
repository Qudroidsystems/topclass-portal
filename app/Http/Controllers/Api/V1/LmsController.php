<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\LmsAssignment;
use App\Models\LmsAssignmentSubmission;
use App\Models\LmsCourse;
use App\Models\LmsDiscussion;
use App\Models\LmsLesson;
use App\Models\LmsLessonProgress;
use App\Models\LmsQuiz;
use App\Models\LmsQuizAttempt;
use App\Services\Api\StudentAccess;
use App\Services\Lms\ActivityService;
use App\Services\Lms\EnrollmentService;
use App\Services\Lms\ProgressService;
use App\Services\Messaging\PortalNotifier;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * E-learning in the app: the learner's hub (streak, points, badges, due
 * work, holiday programme), courses, lessons, quizzes, assignments and
 * discussions — the same rules as the portal's student pages.
 *
 * Everything is under /students/{student}/lms. A parent may look (read only);
 * only the student's own account can study, take quizzes, submit or post.
 */
class LmsController extends ApiController
{
    public function __construct(
        protected ActivityService $activity,
        protected ProgressService $progress,
        protected EnrollmentService $enroller
    ) {}

    // ── Hub ─────────────────────────────────────────────────────────────

    public function hub(Request $request, int $student)
    {
        if ($deny = $this->deny($request, $student)) return $deny;
        if (!Schema::hasTable('lms_courses')) return $this->ok(['enabled' => false]);

        $rows = DB::table('lms_enrollments as e')
            ->join('lms_courses as c', 'c.id', '=', 'e.course_id')
            ->where('e.student_id', $student)->where('c.is_published', true)
            ->when(Schema::hasColumn('lms_courses', 'deleted_at'), fn ($q) => $q->whereNull('c.deleted_at'))
            ->orderByDesc('e.updated_at')
            ->select('c.*', 'e.progress_percent', 'e.status as enrol_status')
            ->get();

        $hub = ['ready' => false];
        try { $hub = $this->activity->hub($student, $rows); } catch (\Throwable $e) { report($e); }

        $teachers = DB::table('users')->whereIn('id', $rows->pluck('teacher_id')->filter()->unique())->pluck('name', 'id');
        $lessonCounts = DB::table('lms_lessons')->whereIn('course_id', $rows->pluck('id'))->where('is_published', true)
            ->groupBy('course_id')->selectRaw('course_id, COUNT(*) n')->pluck('n', 'course_id');

        $courses = $rows->map(fn ($c) => $this->courseCard($c, $teachers, $lessonCounts) + [
            'progress' => (int) ($c->progress_percent ?? 0),
            'status'   => $c->enrol_status,
        ])->values();

        $catalog = $this->isSelf($request, $student)
            ? LmsCourse::where('is_published', true)->where('allow_self_enroll', true)
                ->whereNotIn('id', $rows->pluck('id'))->orderByDesc('id')->limit(20)->get()
                ->map(fn ($c) => $this->courseCard($c, $teachers, $lessonCounts))->values()
            : [];

        return $this->ok([
            'enabled' => true,
            'can_act' => $this->isSelf($request, $student),
            'courses' => $courses,
            'catalog' => $catalog,
            'hub'     => $this->hubForApp($hub),
        ]);
    }

    public function enroll(Request $request, int $student, int $course)
    {
        if ($deny = $this->denyAct($request, $student)) return $deny;
        $c = LmsCourse::where('is_published', true)->find($course);
        if (!$c) return $this->fail('Course not found.', 404, 'not_found');
        if (!$c->allow_self_enroll) return $this->fail('This course is not open for self-enrolment.', 422, 'closed');

        $this->enroller->selfEnroll($c, $student);
        return $this->ok(['course_id' => $c->id], 'You are now enrolled.');
    }

    // ── Course ──────────────────────────────────────────────────────────

    public function course(Request $request, int $student, int $course)
    {
        [$c, $err] = $this->openCourse($request, $student, $course);
        if ($err) return $err;

        $sections = DB::table('lms_sections')->where('course_id', $c->id)->where('is_published', true)->orderBy('position')->get(['id', 'title']);
        $lessons  = $c->publishedLessons()->get();
        $done     = $this->doneIds($c->id, $student);

        $lessonRow = fn ($l) => [
            'id'         => $l->id,
            'title'      => $l->title,
            'type'       => $l->type,
            'type_label' => $l->typeLabel(),
            'minutes'    => $l->duration_minutes ? (int) $l->duration_minutes : null,
            'completed'  => in_array((int) $l->id, $done, true),
            'section_id' => $l->section_id ? (int) $l->section_id : null,
        ];

        $grouped = [];
        foreach ($sections as $s) {
            $items = $lessons->where('section_id', $s->id)->values()->map($lessonRow);
            if ($items->isNotEmpty()) $grouped[] = ['id' => (int) $s->id, 'title' => $s->title, 'lessons' => $items];
        }
        $loose = $lessons->filter(fn ($l) => !$l->section_id || !$sections->firstWhere('id', $l->section_id))->values()->map($lessonRow);
        if ($loose->isNotEmpty()) array_unshift($grouped, ['id' => null, 'title' => $grouped ? 'Lessons' : null, 'lessons' => $loose]);

        $next = $lessons->first(fn ($l) => !in_array((int) $l->id, $done, true));
        $enrol = $c->enrollments()->where('student_id', $student)->first();

        $quizzes = $c->quizzes()->where('is_published', true)->orderBy('id')->get()->map(fn ($q) => $this->quizCard($q, $student));
        $subs = LmsAssignmentSubmission::where('student_id', $student)
            ->whereIn('assignment_id', $c->assignments()->pluck('id'))->get()->keyBy('assignment_id');
        $assignments = $c->assignments()->where('is_published', true)->orderByRaw('due_at IS NULL, due_at')->get()
            ->map(fn ($a) => $this->assignmentCard($a, $subs[$a->id] ?? null));

        if ($this->isSelf($request, $student)) $this->activity->log($student, 'view_course', $c->id);

        $teacher = $c->teacher_id ? DB::table('users')->where('id', $c->teacher_id)->value('name') : null;

        return $this->ok([
            'course' => [
                'id'          => $c->id,
                'title'       => $c->title,
                'description' => $c->description ? trim(strip_tags($c->description)) : null,
                'cover_url'   => $c->coverUrl(),
                'teacher'     => $teacher,
                'progress'    => (int) ($enrol->progress_percent ?? 0),
                'lessons'     => $lessons->count(),
                'completed'   => count(array_intersect($done, $lessons->pluck('id')->map(fn ($v) => (int) $v)->all())),
                'next_lesson' => $next ? ['id' => $next->id, 'title' => $next->title] : null,
                'holiday'     => $this->holidayOf($c),
            ],
            'can_act'       => $this->isSelf($request, $student),
            'sections'      => $grouped,
            'quizzes'       => $quizzes->values(),
            'assignments'   => $assignments->values(),
            'live_classes'  => $c->liveClasses()->orderBy('scheduled_at')->get()->map(fn ($l) => [
                'id'           => $l->id,
                'title'        => $l->title,
                'description'  => $l->description,
                'scheduled_at' => $this->iso($l->scheduled_at),
                'minutes'      => $l->duration_minutes ? (int) $l->duration_minutes : null,
                'join_url'     => method_exists($l, 'isJoinable') && $l->isJoinable() ? $l->join_url : null,
                'upcoming'     => method_exists($l, 'isUpcoming') ? $l->isUpcoming() : null,
            ])->values(),
            'announcements' => $c->announcements()->limit(10)->get()->map(fn ($a) => [
                'id' => $a->id, 'title' => $a->title, 'body' => trim(strip_tags((string) $a->body)), 'at' => $this->iso($a->created_at),
            ])->values(),
        ]);
    }

    // ── Lessons ─────────────────────────────────────────────────────────

    public function lesson(Request $request, int $student, int $course, int $lesson)
    {
        [$c, $err] = $this->openCourse($request, $student, $course);
        if ($err) return $err;
        $l = LmsLesson::where('course_id', $c->id)->where('is_published', true)->find($lesson);
        if (!$l) return $this->fail('Lesson not found.', 404, 'not_found');

        $lessons = $c->publishedLessons()->get()->values();
        $idx  = $lessons->search(fn ($x) => $x->id === $l->id);
        $prev = $idx !== false && $idx > 0 ? $lessons[$idx - 1] : null;
        $next = $idx !== false && $idx < $lessons->count() - 1 ? $lessons[$idx + 1] : null;
        $done = $this->doneIds($c->id, $student);

        if ($this->isSelf($request, $student)) $this->activity->log($student, 'view_lesson', $c->id, $l->id);

        $hasFile = $l->attachment_path && Storage::disk('public')->exists($l->attachment_path);
        $mediaUrl = $hasFile ? URL::temporarySignedRoute('api.v1.lms.media', now()->addHours(6), ['lesson' => $l->id, 'student' => $student]) : null;

        $exam = null;
        if ($l->type === 'cbt' && $l->exam_id && Schema::hasTable('exams')) {
            $e = DB::table('exams')->where('id', $l->exam_id)->first();
            if ($e) $exam = ['id' => (int) $e->id, 'title' => $e->title ?? $e->name ?? 'Test', 'url' => url('/lms/learn/' . $c->id . '/lesson/' . $l->id)];
        }

        return $this->ok([
            'lesson' => [
                'id'          => $l->id,
                'title'       => $l->title,
                'type'        => $l->type,
                'type_label'  => $l->typeLabel(),
                'minutes'     => $l->duration_minutes ? (int) $l->duration_minutes : null,
                'content_html'=> $l->content ?: null,
                'video_url'   => $l->type === 'video_embed' ? $l->video_url : null,
                'embed_url'   => $l->type === 'video_embed' ? $l->embedUrl() : null,
                'media_url'   => $mediaUrl,
                'file_name'   => $hasFile ? ($l->attachment_name ?: basename($l->attachment_path)) : null,
                'file_ext'    => $hasFile ? strtolower(pathinfo($l->attachment_name ?: $l->attachment_path, PATHINFO_EXTENSION)) : null,
                'join_url'    => $l->type === 'live' ? ($l->video_url ?: null) : null,
                'exam'        => $exam,
                'completed'   => in_array((int) $l->id, $done, true),
            ],
            'course'   => ['id' => $c->id, 'title' => $c->title],
            'position' => ['index' => $idx === false ? null : $idx + 1, 'total' => $lessons->count()],
            'prev'     => $prev ? ['id' => $prev->id, 'title' => $prev->title] : null,
            'next'     => $next ? ['id' => $next->id, 'title' => $next->title] : null,
            'quizzes'  => $l->quizzes()->where('is_published', true)->get()->map(fn ($q) => $this->quizCard($q, $student))->values(),
            'discussions' => LmsDiscussion::where('course_id', $c->id)->where('lesson_id', $l->id)->count(),
            'can_act'  => $this->isSelf($request, $student),
            'heartbeat_seconds' => 30,
        ]);
    }

    /** Streams an uploaded lesson file / video (signed link, so video players and viewers can open it). */
    public function media(Request $request, int $lesson)
    {
        $l = LmsLesson::where('is_published', true)->find($lesson);
        $sid = (int) $request->query('student');
        if (!$l || !$l->attachment_path || !Storage::disk('public')->exists($l->attachment_path)) abort(404);
        $enrolled = DB::table('lms_enrollments')->where('course_id', $l->course_id)->where('student_id', $sid)->exists();
        if (!$enrolled && !$l->is_preview) abort(403);

        return response()->file(Storage::disk('public')->path($l->attachment_path), [
            'Content-Disposition' => 'inline; filename="' . addslashes($l->attachment_name ?: 'file') . '"',
        ]);
    }

    public function complete(Request $request, int $student, int $course, int $lesson)
    {
        if ($deny = $this->denyAct($request, $student)) return $deny;
        [$c, $err] = $this->openCourse($request, $student, $course);
        if ($err) return $err;
        $l = LmsLesson::where('course_id', $c->id)->where('is_published', true)->find($lesson);
        if (!$l) return $this->fail('Lesson not found.', 404, 'not_found');

        $completed = $request->boolean('completed', true);
        $wasDone = LmsLessonProgress::where('lesson_id', $l->id)->where('student_id', $student)->where('completed', true)->exists();
        $this->progress->markLesson($c, $l, $student, $completed);
        if ($completed && !$wasDone) {
            $this->activity->log($student, 'complete_lesson', $c->id, $l->id, ['title' => $l->title]);
        }

        $progress = (int) ($c->enrollments()->where('student_id', $student)->value('progress_percent') ?? 0);
        return $this->ok(['completed' => $completed, 'progress' => $progress,
            'points' => $completed && !$wasDone ? ActivityService::POINTS['complete_lesson'] : 0],
            $completed ? 'Lesson marked complete.' : 'Lesson marked not done.');
    }

    public function heartbeat(Request $request, int $student, int $course, int $lesson)
    {
        if ($deny = $this->denyAct($request, $student)) return $deny;
        $c = LmsCourse::find($course);
        if (!$c || !$c->isEnrolled($student) || !LmsLesson::where('course_id', $course)->whereKey($lesson)->exists()) {
            return $this->fail('Lesson not found.', 404, 'not_found');
        }
        return $this->ok($this->activity->heartbeat($student, $c->id, $lesson, (int) $request->input('seconds', 30)));
    }

    // ── Quizzes ─────────────────────────────────────────────────────────

    /** Starts a quiz: the questions without the answers. */
    public function quiz(Request $request, int $student, int $course, int $quiz)
    {
        if ($deny = $this->denyAct($request, $student)) return $deny;
        [$c, $err] = $this->openCourse($request, $student, $course);
        if ($err) return $err;
        $q = LmsQuiz::where('course_id', $c->id)->where('is_published', true)->find($quiz);
        if (!$q) return $this->fail('Quiz not found.', 404, 'not_found');
        if (!$q->isOpen()) return $this->fail('This quiz is not open right now.' . ($q->availabilityNote() ? ' ' . $q->availabilityNote() . '.' : ''), 422, 'closed');
        $left = $q->attemptsLeft($student);
        if ($left !== null && $left <= 0) return $this->fail('You have used all your attempts for this quiz.', 422, 'no_attempts');

        $questions = $q->questions()->get();
        if ($q->shuffle) $questions = $questions->shuffle();

        return $this->ok([
            'quiz' => [
                'id'            => $q->id,
                'title'         => $q->title,
                'description'   => $q->description ? trim(strip_tags($q->description)) : null,
                'time_limit'    => $q->time_limit_minutes ? (int) $q->time_limit_minutes : null,
                'pass_mark'     => (int) $q->pass_mark,
                'attempts_left' => $left,
                'attempt_no'    => $q->attemptsUsed($student) + 1,
                'total_points'  => (float) $questions->sum('points'),
            ],
            'started_at' => now()->toIso8601String(),
            'questions'  => $questions->values()->map(fn ($qn, $i) => [
                'id'        => $qn->id,
                'number'    => $i + 1,
                'type'      => $qn->type,
                'question'  => $qn->question,
                'image_url' => $qn->imageUrl(),
                'options'   => $qn->isChoice() ? array_values((array) ($qn->type === 'boolean' && empty($qn->options) ? ['True', 'False'] : $qn->options)) : [],
                'points'    => (float) $qn->points,
            ]),
        ]);
    }

    public function submitQuiz(Request $request, int $student, int $course, int $quiz)
    {
        if ($deny = $this->denyAct($request, $student)) return $deny;
        [$c, $err] = $this->openCourse($request, $student, $course);
        if ($err) return $err;
        $q = LmsQuiz::where('course_id', $c->id)->where('is_published', true)->find($quiz);
        if (!$q) return $this->fail('Quiz not found.', 404, 'not_found');
        // a little grace after the window closes, for answers sent as time ran out
        if (!$q->isOpen() && !($q->available_until && now()->lte(Carbon::parse($q->available_until)->addMinutes(2)))) {
            return $this->fail('This quiz is not open right now.', 422, 'closed');
        }
        $left = $q->attemptsLeft($student);
        if ($left !== null && $left <= 0) return $this->fail('No attempts remaining.', 422, 'no_attempts');

        $answers = (array) $request->input('answers', []);
        $questions = $q->questions()->get();
        $partial = (bool) $q->allow_partial;

        $score = 0.0; $max = 0.0; $stored = []; $marks = []; $needsReview = false;
        foreach ($questions as $qn) {
            $max += $qn->points;
            $ans = $answers[$qn->id] ?? $answers[(string) $qn->id] ?? null;
            if ($qn->isChoice()) {
                $sel = is_array($ans) ? $ans : ($ans === null || $ans === '' ? [] : [$ans]);
                $sel = array_values(array_filter(array_map('intval', $sel), fn ($v) => $v >= 0));
                $stored[$qn->id] = $sel;
                $awarded = $qn->award($sel, $partial);
            } else {
                $text = is_array($ans) ? implode(' ', $ans) : (string) $ans;
                $stored[$qn->id] = $text;
                $awarded = $qn->award($text, $partial);
                if ($qn->isManual()) $needsReview = true;
            }
            $marks[$qn->id] = $awarded;
            $score += $awarded;
        }

        $percent = $max > 0 ? (int) round($score / $max * 100) : 0;
        $passed = !$needsReview && $percent >= (int) $q->pass_mark;
        $passedBefore = LmsQuizAttempt::where('quiz_id', $q->id)->where('student_id', $student)->where('passed', true)->exists();

        $startedAt = now();
        try { if ($request->filled('started_at')) $startedAt = Carbon::parse($request->input('started_at')); } catch (\Throwable $e) {}

        $attempt = LmsQuizAttempt::create(array_filter([
            'quiz_id'      => $q->id,
            'student_id'   => $student,
            'answers'      => $stored,
            'marks'        => $marks,
            'score'        => $score,
            'max_score'    => $max,
            'percent'      => $percent,
            'passed'       => $passed,
            'needs_review' => Schema::hasColumn('lms_quiz_attempts', 'needs_review') ? $needsReview : null,
            'attempt_no'   => $q->attemptsUsed($student) + 1,
            'started_at'   => $startedAt,
            'submitted_at' => now(),
        ], fn ($v) => $v !== null));

        $bonus = (!$passedBefore && $passed ? 15 : 0) + (!$passedBefore && $percent >= 90 && !$needsReview ? 10 : 0);
        $points = ($attempt->attempt_no <= 3 ? ActivityService::POINTS['quiz_attempt'] : 0) + $bonus;
        $this->activity->log($student, 'quiz_attempt', $c->id, $q->lesson_id,
            ['title' => $q->title, 'percent' => $percent, 'passed' => $passed, 'attempt' => $attempt->attempt_no, 'needs_review' => $needsReview], $points);

        if ($passed && $q->lesson_id) {
            $lesson = LmsLesson::find($q->lesson_id);
            if ($lesson && (int) $lesson->course_id === (int) $c->id) $this->progress->markLesson($c, $lesson, $student, true);
        }

        $msg = $needsReview
            ? 'Submitted. Some answers need your teacher to mark them — your final score will show once marked.'
            : "You scored {$percent}%.";

        return $this->ok($this->attemptPayload($q, $attempt) + ['points' => $points], $msg);
    }

    public function attempt(Request $request, int $student, int $course, int $quiz, int $attempt)
    {
        if ($deny = $this->deny($request, $student)) return $deny;
        $q = LmsQuiz::where('course_id', $course)->find($quiz);
        $a = $q ? LmsQuizAttempt::where('quiz_id', $q->id)->where('student_id', $student)->find($attempt) : null;
        if (!$a) return $this->fail('Result not found.', 404, 'not_found');
        return $this->ok($this->attemptPayload($q, $a));
    }

    // ── Assignments ─────────────────────────────────────────────────────

    public function submitAssignment(Request $request, int $student, int $course, int $assignment)
    {
        if ($deny = $this->denyAct($request, $student)) return $deny;
        [$c, $err] = $this->openCourse($request, $student, $course);
        if ($err) return $err;
        $a = LmsAssignment::where('course_id', $c->id)->where('is_published', true)->find($assignment);
        if (!$a) return $this->fail('Assignment not found.', 404, 'not_found');

        $request->validate([
            'body' => 'nullable|string|max:20000',
            'file' => 'nullable|file|max:51200',
        ]);
        $body = $a->allow_text ? trim((string) $request->input('body')) : '';
        $file = $a->allow_file ? $request->file('file') : null;
        if ($body === '' && !$file) {
            return $this->fail($a->allow_file && $a->allow_text ? 'Type your answer or attach a file.' : ($a->allow_file ? 'Attach your file.' : 'Type your answer.'), 422, 'empty');
        }

        $sub = LmsAssignmentSubmission::firstOrNew(['assignment_id' => $a->id, 'student_id' => $student]);
        if ($sub->exists && $sub->status === 'graded') {
            return $this->fail('This work has already been marked.', 422, 'graded');
        }
        $first = !$sub->exists;
        if ($a->allow_text) $sub->body = $body !== '' ? $body : $sub->body;
        if ($file) {
            if ($sub->file_path) Storage::disk('public')->delete($sub->file_path);
            $sub->file_path = $file->store('lms/submissions', 'public');
            $sub->file_name = $file->getClientOriginalName();
        }
        $sub->status = 'submitted';
        $sub->score = null;
        $sub->graded_at = null;
        $sub->submitted_at = now();
        $sub->save();

        $onTime = !$a->due_at || now()->lte($a->due_at);
        $points = $first ? ActivityService::POINTS['submit_assignment'] + ($onTime ? 5 : 0) : 0;
        $this->activity->log($student, 'submit_assignment', $c->id, $a->lesson_id ?? null,
            ['title' => $a->title, 'on_time' => $onTime, 'resubmission' => !$first], $points);

        return $this->ok($this->assignmentCard($a, $sub) + ['points' => $points], $first ? 'Assignment submitted.' : 'Your new answer has been submitted.');
    }

    // ── Discussions ─────────────────────────────────────────────────────

    public function discussions(Request $request, int $student, int $course)
    {
        [$c, $err] = $this->openCourse($request, $student, $course);
        if ($err) return $err;
        $lessonId = $request->integer('lesson_id') ?: null;

        $posts = LmsDiscussion::with(['author', 'replies.author'])
            ->where('course_id', $c->id)->whereNull('parent_id')
            ->when($lessonId, fn ($q) => $q->where('lesson_id', $lessonId))
            ->orderByDesc('is_pinned')->latest()->limit(60)->get();

        $me = $request->user()->id;
        $teacherId = (int) $c->teacher_id;
        $map = fn ($p) => [
            'id'        => $p->id,
            'author'    => $p->author->name ?? 'Someone',
            'is_teacher'=> (int) $p->user_id === $teacherId,
            'mine'      => (int) $p->user_id === (int) $me,
            'body'      => $p->body,
            'at'        => $this->iso($p->created_at),
            'pinned'    => (bool) ($p->is_pinned ?? false),
        ];

        return $this->ok($posts->map(fn ($p) => $map($p) + ['replies' => $p->replies->map($map)->values()])->values());
    }

    public function postDiscussion(Request $request, int $student, int $course)
    {
        if ($deny = $this->denyAct($request, $student)) return $deny;
        [$c, $err] = $this->openCourse($request, $student, $course);
        if ($err) return $err;
        $data = $request->validate([
            'body'      => 'required|string|max:5000',
            'lesson_id' => 'nullable|integer',
            'parent_id' => 'nullable|integer',
        ]);
        if (!empty($data['lesson_id']) && !$c->lessons()->where('id', $data['lesson_id'])->exists()) $data['lesson_id'] = null;
        $parent = !empty($data['parent_id']) ? LmsDiscussion::where('course_id', $c->id)->find($data['parent_id']) : null;

        $post = LmsDiscussion::create([
            'course_id' => $c->id,
            'lesson_id' => $data['lesson_id'] ?? ($parent->lesson_id ?? null),
            'user_id'   => $request->user()->id,
            'parent_id' => $parent?->id,
            'body'      => $data['body'],
        ]);
        $this->activity->log($student, 'discussion', $c->id, $post->lesson_id, ['reply' => (bool) $parent]);

        if ($parent && (int) $parent->user_id !== (int) $request->user()->id) {
            try {
                PortalNotifier::toUsers([(int) $parent->user_id], 'New reply in ' . $c->title,
                    mb_substr(strip_tags($post->body), 0, 200), route('lms.learn.show', $c), 'notice');
            } catch (\Throwable $e) {}
        }

        return $this->ok(['id' => $post->id], 'Posted.', 201);
    }

    // ── helpers ─────────────────────────────────────────────────────────

    protected function deny(Request $request, int $student)
    {
        if (!StudentAccess::canView($request->user(), $student)) {
            return $this->fail('This student is not linked to your account.', 403, 'forbidden');
        }
        return null;
    }

    /** Studying, quizzes, submissions and posts: the student's own account only. */
    protected function denyAct(Request $request, int $student)
    {
        if (!$this->isSelf($request, $student)) {
            return $this->fail('Only the student can do this from their own account.', 403, 'student_only');
        }
        return null;
    }

    protected function isSelf(Request $request, int $student): bool
    {
        return (int) ($request->user()->student_id ?? 0) === $student;
    }

    /** [course, null] when the student may open it, or [null, error response]. */
    protected function openCourse(Request $request, int $student, int $courseId): array
    {
        if ($deny = $this->deny($request, $student)) return [null, $deny];
        $c = LmsCourse::where('is_published', true)->find($courseId);
        if (!$c) return [null, $this->fail('Course not found.', 404, 'not_found')];
        if (!$c->isEnrolled($student)) return [null, $this->fail('You are not enrolled in this course.', 403, 'not_enrolled')];
        if ($c->feesGateOn() && EnrollmentService::owesFees($student, $c->session_id, $c->term_id)) {
            return [null, $this->fail('Access to “' . $c->title . '” is on hold until school fees are cleared. Please contact the bursary.', 403, 'fees_hold')];
        }
        return [$c, null];
    }

    protected function doneIds(int $courseId, int $student): array
    {
        return LmsLessonProgress::where('course_id', $courseId)->where('student_id', $student)
            ->where('completed', true)->pluck('lesson_id')->map(fn ($v) => (int) $v)->all();
    }

    protected function courseCard($c, $teachers, $lessonCounts): array
    {
        $model = $c instanceof LmsCourse ? $c : (new LmsCourse)->forceFill((array) $c);
        return [
            'id'          => (int) $c->id,
            'title'       => $c->title,
            'description' => $c->description ? Str::limit(trim(strip_tags($c->description)), 220) : null,
            'cover_url'   => $model->coverUrl(),
            'teacher'     => $teachers[$c->teacher_id] ?? ($c->teacher_id ? DB::table('users')->where('id', $c->teacher_id)->value('name') : null),
            'lessons'     => (int) ($lessonCounts[$c->id] ?? DB::table('lms_lessons')->where('course_id', $c->id)->where('is_published', true)->count()),
            'holiday'     => $this->holidayOf($c),
        ];
    }

    protected function holidayOf($c): ?array
    {
        $s = is_array($c->settings ?? null) ? $c->settings : (json_decode($c->settings ?? '{}', true) ?: []);
        if (empty($s['holiday_programme']) || empty($s['holiday_until'])) return null;
        return ['from' => $s['holiday_from'] ?? null, 'until' => $s['holiday_until'], 'weekly_minutes' => (int) ($s['holiday_weekly_minutes'] ?? ActivityService::DEFAULT_WEEKLY_MINUTES)];
    }

    protected function quizCard(LmsQuiz $q, int $student): array
    {
        $best = $q->bestAttempt($student);
        $last = LmsQuizAttempt::where('quiz_id', $q->id)->where('student_id', $student)->latest('id')->first();
        $left = $q->attemptsLeft($student);
        return [
            'id'            => $q->id,
            'title'         => $q->title,
            'lesson_id'     => $q->lesson_id ? (int) $q->lesson_id : null,
            'questions'     => $q->questions()->count(),
            'time_limit'    => $q->time_limit_minutes ? (int) $q->time_limit_minutes : null,
            'pass_mark'     => (int) $q->pass_mark,
            'open'          => $q->isOpen(),
            'note'          => $q->availabilityNote(),
            'attempts_used' => $q->attemptsUsed($student),
            'attempts_left' => $left,
            'can_start'     => $q->isOpen() && ($left === null || $left > 0),
            'best_percent'  => $best ? (int) $best->percent : null,
            'passed'        => $best ? (bool) $best->passed : false,
            'last_attempt_id' => $last?->id,
            'needs_review'  => (bool) ($last->needs_review ?? false),
        ];
    }

    protected function assignmentCard(LmsAssignment $a, ?LmsAssignmentSubmission $s): array
    {
        $state = 'pending';
        if ($s) $state = $s->isGraded() ? 'graded' : ($s->status === 'returned' ? 'returned' : 'submitted');
        elseif ($a->due_at && now()->gt($a->due_at)) $state = 'overdue';

        return [
            'id'           => $a->id,
            'title'        => $a->title,
            'instructions' => $a->instructions ? trim(strip_tags($a->instructions)) : null,
            'due_at'       => $this->iso($a->due_at),
            'max_score'    => $this->num($a->max_score),
            'allow_text'   => (bool) $a->allow_text,
            'allow_file'   => (bool) $a->allow_file,
            'state'        => $state,
            'submission'   => $s ? [
                'body'         => $s->body,
                'file_name'    => $s->file_name,
                'submitted_at' => $this->iso($s->submitted_at),
                'score'        => $this->num($s->score),
                'feedback'     => $s->feedback,
                'graded_at'    => $this->iso($s->graded_at),
            ] : null,
        ];
    }

    protected function attemptPayload(LmsQuiz $q, LmsQuizAttempt $a): array
    {
        $answers = (array) ($a->answers ?? []);
        $marks = (array) ($a->marks ?? []);
        $review = (bool) ($a->needs_review ?? false);

        return [
            'attempt' => [
                'id'           => $a->id,
                'attempt_no'   => (int) $a->attempt_no,
                'score'        => $this->num($a->score),
                'max_score'    => $this->num($a->max_score),
                'percent'      => (int) $a->percent,
                'passed'       => (bool) $a->passed,
                'needs_review' => $review,
                'submitted_at' => $this->iso($a->submitted_at),
            ],
            'quiz' => [
                'id' => $q->id, 'title' => $q->title, 'pass_mark' => (int) $q->pass_mark,
                'attempts_left' => $q->attemptsLeft((int) $a->student_id),
                'can_retry' => $q->isOpen() && (($l = $q->attemptsLeft((int) $a->student_id)) === null || $l > 0) && !$a->passed,
            ],
            'questions' => $q->questions()->get()->values()->map(function ($qn, $i) use ($answers, $marks, $review) {
                $given = $answers[$qn->id] ?? $answers[(string) $qn->id] ?? null;
                $awarded = $marks[$qn->id] ?? $marks[(string) $qn->id] ?? null;
                return [
                    'id'          => $qn->id,
                    'number'      => $i + 1,
                    'type'        => $qn->type,
                    'question'    => $qn->question,
                    'image_url'   => $qn->imageUrl(),
                    'options'     => $qn->isChoice() ? array_values((array) ($qn->type === 'boolean' && empty($qn->options) ? ['True', 'False'] : $qn->options)) : [],
                    'selected'    => $qn->isChoice() ? array_values(array_map('intval', (array) $given)) : [],
                    'answer'      => $qn->isChoice() ? null : (is_array($given) ? implode(' ', $given) : $given),
                    'correct'     => $qn->isChoice() ? array_values(array_map('intval', (array) ($qn->correct ?? []))) : [],
                    'accepted'    => in_array($qn->type, ['short_answer', 'fill_blank'], true) ? array_values((array) ($qn->accepted_answers ?? [])) : [],
                    'points'      => (float) $qn->points,
                    'awarded'     => $qn->isManual() && $review ? null : $this->num($awarded),
                    'is_right'    => $qn->isManual() ? null : ((float) $awarded >= (float) $qn->points && $qn->points > 0),
                    'explanation' => $qn->explanation,
                ];
            }),
        ];
    }

    /** The web hub, without web links and with ISO dates. */
    protected function hubForApp(array $hub): array
    {
        if (empty($hub['ready'])) return ['ready' => false];
        $strip = function (array $rows) {
            return array_values(array_map(function ($r) {
                unset($r['url']);
                foreach (['due', 'at'] as $k) if (array_key_exists($k, $r)) $r[$k] = $this->iso($r[$k]);
                return $r;
            }, $rows));
        };
        $badges = array_map(function ($b) {
            $b['icon'] = str_replace(['ri-', '-line', '-fill'], '', $b['icon']); // e.g. "fire", "medal"
            return $b;
        }, $hub['badges'] ?? []);

        return [
            'ready'       => true,
            'stats'       => $hub['stats'],
            'badges'      => $badges,
            'due'         => $strip($hub['due'] ?? []),
            'feedback'    => $strip($hub['feedback'] ?? []),
            'holiday'     => $hub['holiday'] ?? null,
            'leaderboard' => array_values($hub['leaderboard'] ?? []),
        ];
    }

    protected function iso($v): ?string
    {
        if (!$v) return null;
        try { return Carbon::parse($v)->toIso8601String(); } catch (\Throwable $e) { return null; }
    }
}
