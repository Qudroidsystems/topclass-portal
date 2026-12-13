<?php
// app/Http/Controllers/TeacherPerformanceController.php

namespace App\Http\Controllers;

use App\Models\Appraisal\TeacherLessonCheck;
use App\Models\Appraisal\TeacherObservation;
use App\Models\Schoolsession;
use App\Models\Schoolterm;
use App\Services\Analysis\TeacherPerformanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Teacher Performance dashboard: league table + per-teacher scorecard,
 * lesson observations (lecture quality) and lesson attendance spot checks.
 *
 * Permissions:
 *   View teacher-performance     dashboard, scorecards
 *   Record teacher-observation   add/remove observations and lesson checks
 */
class TeacherPerformanceController extends Controller
{
    public function __construct(protected TeacherPerformanceService $service)
    {
        $this->middleware('permission:View teacher-performance')->only(['index', 'leaderboard', 'scorecard', 'options']);
        $this->middleware('permission:Record teacher-observation')->only(['storeObservation', 'destroyObservation', 'storeLessonCheck', 'destroyLessonCheck']);
    }

    public static function currentPeriod(Request $request): array
    {
        $sessionId = $request->integer('sessionid') ?: (Schoolsession::where('status', 'Current')->value('id') ?? Schoolsession::max('id'));
        $termId    = $request->integer('termid') ?: (optional(Schoolterm::current())->id ?? Schoolterm::min('id'));
        return [(int) $termId, (int) $sessionId];
    }

    public function index(Request $request)
    {
        $pagetitle = 'Teacher Performance';
        [$termId, $sessionId] = self::currentPeriod($request);
        $terms    = Schoolterm::orderBy('id')->get(['id', 'term']);
        $sessions = Schoolsession::orderByDesc('id')->get(['id', 'session']);
        $criteria = TeacherObservation::CRITERIA;
        $checkStatuses = TeacherLessonCheck::STATUSES;
        $metrics  = collect(TeacherPerformanceService::METRICS)->map(fn ($m, $k) => ['key' => $k, 'label' => $m[0], 'icon' => $m[1], 'weight' => $m[2], 'about' => $m[3]])->values();
        $canRecord = Auth::user()->can('Record teacher-observation');
        $initialTeacher = $request->integer('teacher') ?: null;

        return view('teacher-performance.index', compact('pagetitle', 'termId', 'sessionId', 'terms', 'sessions', 'criteria', 'checkStatuses', 'metrics', 'canRecord', 'initialTeacher'));
    }

    public function leaderboard(Request $request)
    {
        [$termId, $sessionId] = self::currentPeriod($request);
        try {
            return response()->json(['teachers' => $this->service->leaderboard($termId, $sessionId)]);
        } catch (\Throwable $e) {
            Log::error('Teacher leaderboard failed', ['e' => $e->getMessage(), 'line' => $e->getLine(), 'file' => $e->getFile()]);
            return response()->json(['message' => 'Could not build the league table. ' . $e->getMessage()], 500);
        }
    }

    public function scorecard(Request $request, int $teacher)
    {
        [$termId, $sessionId] = self::currentPeriod($request);
        try {
            return response()->json($this->service->scorecard($teacher, $termId, $sessionId));
        } catch (\Throwable $e) {
            Log::error('Teacher scorecard failed', ['e' => $e->getMessage(), 'line' => $e->getLine(), 'file' => $e->getFile()]);
            return response()->json(['message' => 'Could not build the scorecard. ' . $e->getMessage()], 500);
        }
    }

    /** Classes and subjects a teacher takes this term (for the observation / check forms). */
    public function options(Request $request, int $teacher)
    {
        [$termId, $sessionId] = self::currentPeriod($request);
        $rows = DB::table('subjectteacher')
            ->join('subjectclass', 'subjectclass.subjectteacherid', '=', 'subjectteacher.id')
            ->join('schoolclass', 'schoolclass.id', '=', 'subjectclass.schoolclassid')
            ->leftJoin('schoolarm', 'schoolarm.id', '=', 'schoolclass.arm')
            ->join('subject', 'subject.id', '=', 'subjectteacher.subjectid')
            ->where('subjectteacher.staffid', $teacher)->where('subjectteacher.termid', $termId)->where('subjectteacher.sessionid', $sessionId)
            ->orderBy('schoolclass.schoolclass')
            ->get(['schoolclass.id as class_id', 'schoolclass.schoolclass', 'schoolarm.arm', 'subject.id as subject_id', 'subject.subject']);

        return response()->json($rows->map(fn ($r) => [
            'class_id' => $r->class_id, 'subject_id' => $r->subject_id,
            'label' => $r->subject . ' · ' . trim($r->schoolclass . ' ' . ($r->arm ?? '')),
        ])->unique('label')->values());
    }

    public function storeObservation(Request $request)
    {
        $keys = array_keys(TeacherObservation::CRITERIA);
        $data = $request->validate([
            'teacher_id'     => 'required|integer|exists:users,id',
            'observed_on'    => 'required|date|before_or_equal:today',
            'termid'         => 'required|integer|exists:schoolterm,id',
            'sessionid'      => 'required|integer|exists:schoolsession,id',
            'schoolclass_id' => 'nullable|integer|exists:schoolclass,id',
            'subject_id'     => 'nullable|integer|exists:subject,id',
            'topic'          => 'nullable|string|max:255',
            'minutes_late'   => 'nullable|integer|min:0|max:300',
            'ratings'        => 'required|array|min:3',
            'ratings.*'      => 'integer|min:1|max:5',
            'strengths'      => 'nullable|string|max:3000',
            'improvements'   => 'nullable|string|max:3000',
            'comments'       => 'nullable|string|max:3000',
            'shared_with_teacher' => 'nullable|boolean',
        ]);
        $ratings = array_intersect_key($data['ratings'], array_flip($keys));
        if (count($ratings) < 3) {
            return response()->json(['message' => 'Rate at least three criteria.'], 422);
        }

        $obs = TeacherObservation::create([
            'teacher_id'     => $data['teacher_id'],
            'observer_id'    => Auth::id(),
            'observed_on'    => $data['observed_on'],
            'term_id'        => $data['termid'],
            'session_id'     => $data['sessionid'],
            'schoolclass_id' => $data['schoolclass_id'] ?? null,
            'subject_id'     => $data['subject_id'] ?? null,
            'topic'          => $data['topic'] ?? null,
            'minutes_late'   => $data['minutes_late'] ?? null,
            'ratings'        => $ratings,
            'overall'        => round(array_sum($ratings) / count($ratings), 2),
            'strengths'      => $data['strengths'] ?? null,
            'improvements'   => $data['improvements'] ?? null,
            'comments'       => $data['comments'] ?? null,
            'shared_with_teacher' => $request->boolean('shared_with_teacher', true),
        ]);

        return response()->json(['success' => true, 'message' => 'Observation saved.', 'id' => $obs->id]);
    }

    public function destroyObservation(int $id)
    {
        TeacherObservation::whereKey($id)->delete();
        return response()->json(['success' => true]);
    }

    public function storeLessonCheck(Request $request)
    {
        $data = $request->validate([
            'teacher_id'     => 'required|integer|exists:users,id',
            'check_date'     => 'required|date|before_or_equal:today',
            'termid'         => 'required|integer|exists:schoolterm,id',
            'sessionid'      => 'required|integer|exists:schoolsession,id',
            'period'         => 'nullable|string|max:60',
            'schoolclass_id' => 'nullable|integer|exists:schoolclass,id',
            'subject_id'     => 'nullable|integer|exists:subject,id',
            'status'         => 'required|in:' . implode(',', array_keys(TeacherLessonCheck::STATUSES)),
            'minutes_late'   => 'nullable|integer|min:0|max:300',
            'note'           => 'nullable|string|max:500',
        ]);

        TeacherLessonCheck::create([
            'teacher_id' => $data['teacher_id'], 'checked_by' => Auth::id(), 'check_date' => $data['check_date'],
            'term_id' => $data['termid'], 'session_id' => $data['sessionid'], 'period' => $data['period'] ?? null,
            'schoolclass_id' => $data['schoolclass_id'] ?? null, 'subject_id' => $data['subject_id'] ?? null,
            'status' => $data['status'], 'minutes_late' => $data['status'] === 'late' ? ($data['minutes_late'] ?? null) : null,
            'note' => $data['note'] ?? null,
        ]);

        return response()->json(['success' => true, 'message' => 'Lesson check saved.']);
    }

    public function destroyLessonCheck(int $id)
    {
        TeacherLessonCheck::whereKey($id)->delete();
        return response()->json(['success' => true]);
    }
}
