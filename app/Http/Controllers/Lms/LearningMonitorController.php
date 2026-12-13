<?php
// app/Http/Controllers/Lms/LearningMonitorController.php

namespace App\Http\Controllers\Lms;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Lms\Concerns\InteractsWithLms;
use App\Models\LmsCourse;
use App\Models\LmsLesson;
use App\Services\Lms\ActivityService;
use App\Services\Lms\LearningMonitorService;
use App\Services\Messaging\PortalNotifier;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Learning Monitor: what students do in the LMS (term time and holidays).
 * Teachers with "Grade coursework" see their own courses; "Manage courses"
 * sees every course. Also hosts the lesson-player heartbeat (study time).
 */
class LearningMonitorController extends Controller
{
    use InteractsWithLms;

    public function __construct(protected LearningMonitorService $monitor, protected ActivityService $activity)
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        abort_unless($this->canMonitor(), 403);
        $courses = $this->courses()->map(fn ($c) => ['id' => $c->id, 'title' => $c->title, 'holiday' => !empty(($c->settings ?? [])['holiday_programme'])])->values();
        return view('lms.monitor.index', [
            'pagetitle' => 'Learning Monitor',
            'courses'   => $courses,
            'initialCourse' => $request->integer('course') ?: null,
            'isAdmin'   => Auth::user()->can('Manage courses'),
        ]);
    }

    public function data(Request $request)
    {
        abort_unless($this->canMonitor(), 403);
        $courses = $this->scopedCourses($request);
        [$from, $to] = $this->period($request, $courses);
        try {
            return response()->json($this->monitor->build($courses, $from, $to));
        } catch (\Throwable $e) {
            Log::error('Learning monitor failed', ['e' => $e->getMessage(), 'line' => $e->getLine(), 'file' => $e->getFile()]);
            return response()->json(['message' => 'Could not load activity. ' . $e->getMessage()], 500);
        }
    }

    public function student(Request $request, int $student)
    {
        abort_unless($this->canMonitor(), 403);
        $courses = $this->scopedCourses($request);
        abort_unless(DB::table('lms_enrollments')->where('student_id', $student)->whereIn('course_id', $courses->pluck('id'))->exists(), 404);
        [$from, $to] = $this->period($request, $courses);
        return response()->json($this->monitor->student($student, $courses, $from, $to));
    }

    /** Send a portal notification to selected learners (e.g. the inactive ones). */
    public function remind(Request $request)
    {
        abort_unless($this->canMonitor(), 403);
        $data = $request->validate([
            'student_ids'   => 'required|array|min:1|max:500',
            'student_ids.*' => 'integer',
            'title'         => 'required|string|max:150',
            'message'       => 'required|string|max:1000',
            'course_id'     => 'nullable|integer',
        ]);
        // only learners enrolled in courses this user can see
        $courses = $this->courses();
        $allowed = DB::table('lms_enrollments')->whereIn('course_id', $courses->pluck('id'))->whereIn('student_id', $data['student_ids'])
            ->pluck('student_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
        if (!$allowed) return response()->json(['message' => 'None of those students are in your courses.'], 422);

        $url = !empty($data['course_id']) && $courses->contains('id', (int) $data['course_id'])
            ? route('lms.learn.show', (int) $data['course_id']) : route('lms.learn.index');
        try {
            $sent = PortalNotifier::available() ? PortalNotifier::toStudents($allowed, $data['title'], $data['message'], $url, 'notice') : 0;
        } catch (\Throwable $e) {
            Log::warning('LMS reminder failed', ['e' => $e->getMessage()]);
            return response()->json(['message' => 'Notifications are not available right now.'], 500);
        }
        return response()->json(['success' => true, 'message' => "Reminder sent to " . count($allowed) . " student(s)." . ($sent === 0 ? ' (No portal accounts found for them yet.)' : '')]);
    }

    /** Lesson player heartbeat — study time while the lesson is open and the learner is active. */
    public function heartbeat(Request $request, LmsCourse $course, LmsLesson $lesson)
    {
        abort_unless($lesson->course_id === $course->id, 404);
        $sid = $this->currentStudentId();
        if (!$sid || !$course->isEnrolled($sid)) return response()->json(['ok' => false]);
        $seconds = (int) $request->input('seconds', 30);
        return response()->json($this->activity->heartbeat($sid, $course->id, $lesson->id, $seconds));
    }

    // =========================================================================

    protected function canMonitor(): bool
    {
        $u = Auth::user();
        return $u && ($u->can('Manage courses') || $u->can('Grade coursework'));
    }

    protected function courses(): Collection
    {
        $u = Auth::user();
        return LmsCourse::query()
            ->when(!$u->can('Manage courses'), fn ($q) => $q->where('teacher_id', $u->id))
            ->orderBy('title')->get(['id', 'title', 'teacher_id', 'settings', 'session_id', 'term_id', 'schoolclass_id']);
    }

    protected function scopedCourses(Request $request): Collection
    {
        $all = $this->courses();
        $id = $request->integer('course');
        if ($id) {
            $one = $all->where('id', $id)->values();
            abort_if($one->isEmpty(), 403);
            return $one;
        }
        if ($request->input('scope') === 'holiday') {
            return $all->filter(fn ($c) => !empty(($c->settings ?? [])['holiday_programme']))->values();
        }
        return $all;
    }

    /** Period presets: 7d (default), 30d, term, holiday, custom. */
    protected function period(Request $request, Collection $courses): array
    {
        $p = $request->input('period', '7d');
        if ($p === 'custom' && $request->filled(['from', 'to'])) {
            $from = Carbon::parse($request->input('from')); $to = Carbon::parse($request->input('to'));
            if ($to->lt($from)) [$from, $to] = [$to, $from];
            return [$from, $to->min(now())->max($from)];
        }
        if ($p === 'holiday') {
            $win = $courses->map(fn ($c) => $c->settings ?? [])->filter(fn ($s) => !empty($s['holiday_programme']) && !empty($s['holiday_from']));
            if ($win->isNotEmpty()) {
                $from = Carbon::parse($win->min('holiday_from'));
                $to = Carbon::parse($win->max('holiday_until') ?: now())->min(now());
                return [$from, $to->max($from)];
            }
        }
        if ($p === 'term' && \Illuminate\Support\Facades\Schema::hasTable('attendance_term_settings')) {
            $set = DB::table('attendance_term_settings')->where('session_id', \App\Services\Lms\EnrollmentService::currentSessionId())
                ->where('term_id', \App\Services\Lms\EnrollmentService::currentTermId())->first();
            if ($set) return [Carbon::parse($set->resumption_date), Carbon::parse($set->vacation_date)->min(now())];
        }
        $days = $p === '30d' ? 29 : 6;
        return [now()->subDays($days)->startOfDay(), now()];
    }
}
