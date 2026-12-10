<?php

namespace App\Http\Controllers;

use App\Models\Broadsheets;
use App\Models\CompulsorySubjectClass;
use App\Models\ParentRegistration;
use App\Models\PromotionSetting;
use App\Models\PromotionStatus;
use App\Models\Schoolclass;
use App\Models\SchoolInformation;
use App\Models\Schoolsession;
use App\Models\Schoolterm;
use App\Models\Student;
use App\Models\Studentclass;
use App\Models\StudentCurrentTerm;
use App\Services\PromotionEvaluator;
use App\Services\StudentExitService;
use Throwable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class PromotionController extends Controller
{
    protected PromotionEvaluator $promotionEvaluator;

    public function __construct(PromotionEvaluator $promotionEvaluator)
    {
        $this->middleware('permission:View promotion',   ['only' => ['index', 'getStudentDetails', 'studentList']]);
        $this->middleware('permission:Update promotion', ['only' => ['update', 'destroy', 'bulkPromote', 'advanceTerm']]);
        $this->promotionEvaluator = $promotionEvaluator;
    }

    // =========================================================================
    // INDEX
    // =========================================================================

    public function index(Request $request): View|JsonResponse
    {
        $pagetitle   = 'Student Promotion Management';
        $allstudents = new LengthAwarePaginator([], 0, 10);

        $hasFilters = $request->filled('schoolclassid')
            && $request->filled('sessionid')
            && $request->filled('termid')
            && $request->input('schoolclassid') !== 'ALL'
            && $request->input('sessionid')     !== 'ALL';

        if ($hasFilters) {
            $schoolclassId = (int) $request->input('schoolclassid');
            $sessionId     = (int) $request->input('sessionid');
            $termId        = (int) $request->input('termid');

            $averageBasis = $request->input('average_basis', $request->input('grade_basis', 'total'));
            if (!in_array($averageBasis, ['total', 'cum'], true)) {
                $averageBasis = 'total';
            }

            try {
                $shouldSkipEvaluator = $this->classHasNoApplicableSetting(
                    $schoolclassId, $sessionId, $termId
                );

                // Live class position (competition-ranked, broadsheet-derived
                // cohort — same reasoning as the transcript fix: Studentclass
                // enrolment only gets a row once a student is formally
                // advanced via this screen, so scoping the ranking cohort by
                // Studentclass would silently exclude anyone scored for this
                // term but not yet promoted into it). Computed once per
                // class/session/term/basis combo, not per student.
                $classPositions = $this->buildClassPositions(
                    $schoolclassId, $sessionId, $termId, $averageBasis
                );

                $query = Studentclass::query()
                    ->where('studentclass.schoolclassid', $schoolclassId)
                    ->where('studentclass.sessionid',     $sessionId)
                    // A promotion writes one row per term (1-3) of the new
                    // session, so keep one row per student or each promoted
                    // student is listed three times.
                    ->whereIn('studentclass.id', Studentclass::oneRowPerStudent($schoolclassId, $sessionId))
                    // NOTE: deliberately NOT filtering by studentclass.termid
                    // here. studentclass is one row per student per
                    // class+session (not one row per term), so its termid
                    // column does not reliably mean "this row's scores
                    // belong to term X" — filtering on it excluded almost
                    // every student. The term-mismatch bug between the
                    // table and the promotion modal is instead fixed
                    // client-side in index.blade.php: openPromotionModal()
                    // always uses the currently selected #idterm value for
                    // its AJAX call, rather than trusting this row's own
                    // (unreliable) termid column. Do not reintroduce a
                    // termid filter here without confirming how
                    // studentclass rows are created/updated across terms.
                    ->leftJoin('studentRegistration', 'studentRegistration.id', '=', 'studentclass.studentId')
                    ->leftJoin('studentpicture',      'studentpicture.studentid', '=', 'studentRegistration.id')
                    ->leftJoin('schoolclass',         'schoolclass.id',           '=', 'studentclass.schoolclassid')
                    ->leftJoin('schoolarm',           'schoolarm.id',             '=', 'schoolclass.arm')
                    ->leftJoin('schoolsession',       'schoolsession.id',         '=', 'studentclass.sessionid');

                // Students who have left the school drop out from the term
                // they left onwards (they still show for earlier terms).
                StudentExitService::excludeLeavers($query, $sessionId, $termId);

                if ($search = $request->input('search')) {
                    $query->where(function ($q) use ($search) {
                        $q->where('studentRegistration.admissionNo', 'like', "%{$search}%")
                          ->orWhere('studentRegistration.firstname',  'like', "%{$search}%")
                          ->orWhere('studentRegistration.lastname',   'like', "%{$search}%")
                          ->orWhere('studentRegistration.othername',  'like', "%{$search}%")
                          ->orWhereIn('studentRegistration.id', \App\Models\StudentNameChange::studentIdsMatching($search));
                    });
                }

                $allstudents = $query->select([
                    'studentRegistration.student_status as student_status',
                    'studentRegistration.exit_date      as exit_date',
                    'studentRegistration.id           as stid',
                    'studentRegistration.admissionNo  as admissionno',
                    'studentRegistration.firstname    as firstname',
                    'studentRegistration.lastname     as lastname',
                    'studentRegistration.othername    as othername',
                    'studentRegistration.gender       as gender',
                    'studentpicture.picture           as picture',
                    'studentclass.schoolclassid       as schoolclassID',
                    'studentclass.sessionid           as sessionid',
                    'studentclass.termid              as termid',
                    'schoolclass.schoolclass          as schoolclass',
                    'schoolarm.arm                    as schoolarm',
                    'schoolsession.session            as session',
                ])->latest('studentclass.created_at')->paginate(100);

                $allstudents->getCollection()->transform(
                    function ($student) use (
                        $schoolclassId, $sessionId, $termId, $shouldSkipEvaluator, $averageBasis, $classPositions
                    ) {
                        $scores = $this->getStudentScores(
                            $student->stid, $schoolclassId, $sessionId, $termId
                        );
                        $overallAverage = $this->promotionEvaluator->computeOverallAverage(
                            $scores,
                            $averageBasis
                        );

                        if ($shouldSkipEvaluator) {
                            $student->promotion_recommendation =
                                $this->promotionEvaluator->awaitingResult(
                                    $overallAverage,
                                    'No matching promotion setting',
                                    $schoolclassId
                                );
                        } else {
                            $student->promotion_recommendation =
                                $this->promotionEvaluator->evaluate(
                                    studentId:      $student->stid,
                                    schoolclassid:  $schoolclassId,
                                    termid:         $termId,
                                    sessionid:      $sessionId,
                                    scores:         $scores,
                                    overallAverage: $overallAverage
                                );
                        }

                        $student->overall_average = $overallAverage;
                        $student->average_basis   = $averageBasis;
                        $student->position        = $this->formatOrdinal(
                            $classPositions[(int) $student->stid] ?? null
                        );

                        $existing = PromotionStatus::where('studentId',     $student->stid)
                            ->where('schoolclassid', $schoolclassId)
                            ->where('sessionid',     $sessionId)
                            ->where('termid',        $termId)
                            ->first();

                        $student->promotion_status = $existing?->promotionStatus;
                        $student->promotion_id     = $existing?->id;

                        return $student;
                    }
                );

            } catch (Throwable $e) {
                Log::error('Promotion index query failed', [
                    'request' => $request->all(),
                    'error'   => $e->getMessage(),
                    'class'   => get_class($e),
                    'file'    => $e->getFile(),
                    'line'    => $e->getLine(),
                    'trace'   => $e->getTraceAsString(),
                ]);
                $allstudents = new LengthAwarePaginator([], 0, 10);

                if ($request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => app()->hasDebugModeEnabled() ?? config('app.debug')
                            ? $e->getMessage()
                            : 'Failed to load students. Please check the selected class, session, and term.',
                    ], 500);
                }
            }
        }

        $schoolsessions = Schoolsession::get();
        $schoolclasses  = Schoolclass::leftJoin('schoolarm', 'schoolarm.id', '=', 'schoolclass.arm')
            ->get(['schoolclass.id', 'schoolclass.schoolclass', 'schoolarm.arm']);
        $terms          = Schoolterm::orderBy('term')->get();

        if ($request->ajax()) {
            return response()->json([
                'tableBody'    => view('promotions.partials.student_rows', compact('allstudents'))->render(),
                'pagination'   => $allstudents->links('pagination::bootstrap-5')->render(),
                'studentCount' => $allstudents->total(),
            ]);
        }

        return view('promotions.index', compact(
            'allstudents', 'schoolsessions', 'schoolclasses', 'terms', 'pagetitle'
        ));
    }

    // =========================================================================
    // STUDENT DETAILS (modal payload)
    // =========================================================================

    public function getStudentDetails($studentId, $schoolclassId, $sessionId, $termId): JsonResponse
    {
        try {
            $student = Student::where('studentRegistration.id', $studentId)
                ->leftJoin('studentpicture', 'studentpicture.studentid', '=', 'studentRegistration.id')
                ->select([
                    'studentRegistration.id           as stid',
                    'studentRegistration.admissionNo  as admissionno',
                    'studentRegistration.firstname    as firstname',
                    'studentRegistration.lastname     as lastname',
                    'studentRegistration.othername    as othername',
                    'studentRegistration.gender       as gender',
                    'studentpicture.picture           as picture',
                ])
                ->first();

            if (!$student) {
                return response()->json(['success' => false, 'message' => 'Student not found'], 404);
            }

            $averageBasis = request()->input('average_basis', request()->input('grade_basis', 'total'));
            if (!in_array($averageBasis, ['total', 'cum'], true)) {
                $averageBasis = 'total';
            }

            $scores         = $this->getStudentScores($studentId, $schoolclassId, $sessionId, $termId);
            $overallAverage = $this->promotionEvaluator->computeOverallAverage($scores, $averageBasis);

            $shouldSkipEvaluator = $this->classHasNoApplicableSetting(
                (int) $schoolclassId, (int) $sessionId, (int) $termId
            );

            $promotionResult = $shouldSkipEvaluator
                ? $this->promotionEvaluator->awaitingResult(
                    $overallAverage,
                    'No matching promotion setting',
                    (int) $schoolclassId
                )
                : $this->promotionEvaluator->evaluate(
                    studentId:      (int) $studentId,
                    schoolclassid:  (int) $schoolclassId,
                    termid:         (int) $termId,
                    sessionid:      (int) $sessionId,
                    scores:         $scores,
                    overallAverage: $overallAverage
                );

            $compulsoryQuery = CompulsorySubjectClass::where('schoolclassid', $schoolclassId)
                ->where(function ($q) use ($termId, $sessionId) {
                    $q->where(function ($q2) use ($termId, $sessionId) {
                        $q2->where('termid', $termId)->where('sessionid', $sessionId);
                    })->orWhere(function ($q2) use ($sessionId) {
                        $q2->whereNull('termid')->where('sessionid', $sessionId);
                    })->orWhere(function ($q2) {
                        $q2->whereNull('termid')->whereNull('sessionid');
                    });
                })
                ->with('subject')
                ->get();

            $compulsorySubjectIds = $compulsoryQuery->pluck('subjectId')->toArray();

            $appliedRule  = $promotionResult['applied_rule'] ?? null;
            $ruleSubjects = [];
            if ($appliedRule && isset($promotionResult['settings_id'])) {
                $settings = PromotionSetting::find($promotionResult['settings_id']);
                if ($settings && is_array($settings->promotion_rules)) {
                    foreach ($settings->promotion_rules as $rule) {
                        if (($rule['rule_name'] ?? null) === $appliedRule['name']) {
                            foreach ($rule['compulsory_section']['subjects'] ?? [] as $subject) {
                                $ruleSubjects[$subject['subject_id']] = $subject['min_grade'] ?? null;
                            }
                            break;
                        }
                    }
                }
            }

            $allSubjects = [];

            foreach ($scores as $score) {
                $isCompulsory     = in_array($score->subject_id, $compulsorySubjectIds);
                $minGradeFromRule = $ruleSubjects[$score->subject_id] ?? null;
                $minGradeFromComp = $compulsoryQuery->firstWhere('subjectId', $score->subject_id)?->min_grade;
                $requiredMinGrade = $minGradeFromRule ?? $minGradeFromComp ?? null;

                $passStatus = $this->determinePassStatus(
                    $score->grade, $requiredMinGrade, $isCompulsory
                );

                $allSubjects[] = [
                    'subject_id'         => $score->subject_id,
                    'subject_name'       => $score->subject_name,
                    'subject_code'       => $score->subject_code ?? '',
                    'total'              => $score->total,
                    'cum'                => $score->cum ?? null,
                    'grade'              => $score->grade,
                    'is_compulsory'      => $isCompulsory,
                    'required_min_grade' => $requiredMinGrade,
                    'pass_status'        => $passStatus,
                    'pass_status_label'  => $this->getPassStatusLabel($passStatus),
                    'pass_status_class'  => $this->getPassStatusClass($passStatus),
                ];
            }

            foreach ($compulsoryQuery as $compulsory) {
                $alreadyAdded = collect($allSubjects)->firstWhere('subject_id', $compulsory->subjectId);
                if (!$alreadyAdded && $compulsory->subject) {
                    $minGradeFromRule = $ruleSubjects[$compulsory->subjectId] ?? null;
                    $requiredMinGrade = $minGradeFromRule ?? $compulsory->min_grade;

                    $allSubjects[] = [
                        'subject_id'         => $compulsory->subjectId,
                        'subject_name'       => $compulsory->subject->subject ?? 'Unknown',
                        'subject_code'       => $compulsory->subject->subject_code ?? '',
                        'total'              => null,
                        'cum'                => null,
                        'grade'              => null,
                        'is_compulsory'      => true,
                        'required_min_grade' => $requiredMinGrade,
                        'pass_status'        => 'not_sat',
                        'pass_status_label'  => 'Not Attempted',
                        'pass_status_class'  => 'secondary',
                    ];
                }
            }

            usort($allSubjects, function ($a, $b) {
                if ($a['is_compulsory'] !== $b['is_compulsory']) {
                    return $b['is_compulsory'] - $a['is_compulsory'];
                }
                return strcmp($a['subject_name'], $b['subject_name']);
            });

            $compulsorySubjectsWithStatus = $compulsoryQuery->map(
                function ($cs) use ($scores, $ruleSubjects) {
                    $scoreEntry       = $scores->firstWhere('subject_id', $cs->subjectId);
                    $studentGrade     = $scoreEntry?->grade ?? null;
                    $studentTotal     = $scoreEntry?->total ?? null;
                    $studentCum       = $scoreEntry?->cum ?? null;
                    $minGradeFromRule = $ruleSubjects[$cs->subjectId] ?? null;
                    $requiredMinGrade = $minGradeFromRule ?? $cs->min_grade;

                    $passStatus = $scoreEntry === null
                        ? 'not_sat'
                        : ($this->gradePassFail($studentGrade, $requiredMinGrade) ? 'pass' : 'fail');

                    $ruleRequirement = $minGradeFromRule
                        ? "Rule requires: ≥ {$minGradeFromRule}"
                        : ($cs->min_grade ? "Default: ≥ {$cs->min_grade}" : 'No requirement');

                    return [
                        'csc_id'             => $cs->id,
                        'subject_id'         => $cs->subjectId,
                        'subject'            => $cs->subject?->subject ?? 'N/A',
                        'subject_code'       => $cs->subject?->subject_code ?? '',
                        'required_min_grade' => $requiredMinGrade,
                        'rule_requirement'   => $ruleRequirement,
                        'student_grade'      => $studentGrade,
                        'student_total'      => $studentTotal,
                        'student_cum'        => $studentCum,
                        'pass_status'        => $passStatus,
                        'pass_status_label'  => $this->getPassStatusLabel($passStatus),
                        'pass_status_class'  => $this->getPassStatusClass($passStatus),
                    ];
                }
            );

            $passedCompulsory = $compulsorySubjectsWithStatus->where('pass_status', 'pass')->count();
            $failedCompulsory = $compulsorySubjectsWithStatus->where('pass_status', 'fail')->count();
            $notSatCompulsory = $compulsorySubjectsWithStatus->where('pass_status', 'not_sat')->count();

            $creditGrades = $this->getCreditGrades($schoolclassId);
            $creditCount  = $scores->filter(fn ($s) => in_array($s->grade, $creditGrades))->count();

            // Bio-data + parent/guardian contact — a lightweight, separate
            // lookup rather than relying on $student (which was fetched
            // above with only a handful of display columns selected).
            // 'permanent_address' does not exist on studentRegistration —
            // the real home-address column is 'home_address2' (the original
            // 'home_address' column was renamed to 'future_ambition' back in
            // migration 2025_09_10_152943). Aliased back to permanent_address
            // here so the JSON contract this endpoint already returns, and
            // the JS reading response.data.student_bio.permanent_address,
            // both stay unchanged.
            $studentBio = Student::where('id', $studentId)
                ->select(['gender', 'dateofbirth', 'admission_date', 'phone_number', 'home_address2 as permanent_address'])
                ->first();

            $parentInfo = ParentRegistration::where('studentId', $studentId)
                ->select(['father', 'father_phone', 'mother', 'mother_phone', 'parent_email'])
                ->first();

            // Full class history: every class/session/term this student has
            // ever been enrolled in (Studentclass), newest first, each
            // carrying whatever promotion decision/recommendation was saved
            // for that exact class/session/term. Matched manually against
            // PromotionStatus (rather than an Eloquent relation) since the
            // match is on 3 columns together, not a single foreign key.
            $classHistory = Studentclass::where('studentId', $studentId)
                ->with(['schoolclass.armRelation', 'term', 'session'])
                ->orderByDesc('sessionid')
                ->orderByDesc('termid')
                ->get();

            $historyStatuses = PromotionStatus::where('studentId', $studentId)->get();

            $classHistoryData = $classHistory->map(function ($row) use ($historyStatuses) {
                $status = $historyStatuses->first(fn ($p) =>
                    (int) $p->schoolclassid === (int) $row->schoolclassid
                    && (int) $p->sessionid === (int) $row->sessionid
                    && (int) $p->termid === (int) $row->termid
                );

                return [
                    'session'          => $row->session?->session,
                    'class'            => $row->schoolclass?->schoolclass,
                    'arm'              => $row->schoolclass?->armRelation?->arm,
                    'term'             => $row->term?->term,
                    'promotion_status' => $status?->promotionStatus,
                ];
            })->values();

            return response()->json([
                'success'             => true,
                'student'             => $student,
                'student_bio'         => $studentBio,
                'parent_info'         => $parentInfo,
                'class_history'       => $classHistoryData,
                'promotion_result'    => $promotionResult,
                'overall_average'     => $overallAverage,
                'average_basis'       => $averageBasis,
                'all_subjects'        => $allSubjects,
                'compulsory_subjects' => $compulsorySubjectsWithStatus,
                'statistics'          => [
                    'total_subjects'     => count($allSubjects),
                    'compulsory_count'   => $compulsoryQuery->count(),
                    'passed_compulsory'  => $passedCompulsory,
                    'failed_compulsory'  => $failedCompulsory,
                    'not_sat_compulsory' => $notSatCompulsory,
                    'credit_count'       => $creditCount,
                ],
                'scores_count'        => $scores->count(),
            ]);

        } catch (Throwable $e) {
            Log::error('getStudentDetails failed', [
                'student_id' => $studentId,
                'error'      => $e->getMessage(),
                'class'      => get_class($e),
                'file'       => $e->getFile(),
                'line'       => $e->getLine(),
                'trace'      => $e->getTraceAsString(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to get student details: ' . $e->getMessage(),
            ], 500);
        }
    }

    // =========================================================================
    // UPDATE (single student)
    // =========================================================================

    public function update(Request $request, $studentId): JsonResponse
    {
        $request->validate([
            'new_schoolclassid' => 'required|exists:schoolclass,id',
            'new_sessionid'     => 'required|exists:schoolsession,id',
            'new_termid'        => 'required|integer|min:1|max:3',
            'promotion'         => 'boolean',
            'repeat'            => 'boolean',
            'trial'             => 'boolean',
            'see_principal'     => 'boolean',
        ]);

        if ($request->boolean('promotion') && $request->boolean('repeat')) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot select both promotion and repeat.',
            ], 422);
        }

        $promotionStatus = match (true) {
            $request->boolean('promotion')     => 'PROMOTED',
            $request->boolean('trial')         => 'TRIAL',
            $request->boolean('see_principal') => 'SEE_PRINCIPAL',
            $request->boolean('repeat')        => 'REPEAT',
            default                            => 'PARENTS_TO_SEE_PRINCIPAL',
        };

        $leftAs = $this->exitStatusOf((int) $studentId);
        if ($leftAs) {
            return response()->json([
                'success' => false,
                'message' => "This student is marked as {$leftAs}. Reactivate them from Former Students before promoting.",
            ], 422);
        }

        try {
            $newClassId   = $request->new_schoolclassid;
            $newSessionId = $request->new_sessionid;
            $newTermId    = $request->new_termid;

            // Precomputed once for all 3 terms of the target class/session —
            // applyPromotionDecision() decides how many of them it actually
            // needs to write to.
            $classPositionsByTerm = [
                1 => $this->buildClassPositions($newClassId, $newSessionId, 1, 'total'),
                2 => $this->buildClassPositions($newClassId, $newSessionId, 2, 'total'),
                3 => $this->buildClassPositions($newClassId, $newSessionId, 3, 'total'),
            ];

            DB::transaction(function () use (
                $studentId, $newClassId, $newSessionId, $newTermId, $promotionStatus, $classPositionsByTerm
            ) {
                $this->applyPromotionDecision(
                    $studentId, $newClassId, $newSessionId, $newTermId, $promotionStatus, $classPositionsByTerm
                );
            });

            return response()->json(['success' => true, 'message' => 'Promotion updated successfully.']);

        } catch (Throwable $e) {
            Log::error('Promotion update failed', [
                'studentId' => $studentId,
                'request'   => $request->all(),
                'error'     => $e->getMessage(),
                'class'     => get_class($e),
            ]);
            return response()->json(['success' => false, 'message' => 'Failed to update promotion.'], 500);
        }
    }

    // =========================================================================
    // DESTROY
    // =========================================================================

    public function destroy(Request $request, $studentId): JsonResponse
    {
        $request->validate([
            'schoolclassid' => 'required|exists:schoolclass,id',
            'sessionid'     => 'required|exists:schoolsession,id',
            'termid'        => 'required|integer|min:1|max:3',
        ]);

        try {
            DB::transaction(function () use ($studentId, $request) {
                Studentclass::where('studentId',     $studentId)
                    ->where('schoolclassid', $request->input('schoolclassid'))
                    ->where('sessionid',     $request->input('sessionid'))
                    ->where('termid',        $request->input('termid'))
                    ->delete();

                PromotionStatus::where('studentId',     $studentId)
                    ->where('schoolclassid', $request->input('schoolclassid'))
                    ->where('sessionid',     $request->input('sessionid'))
                    ->where('termid',        $request->input('termid'))
                    ->delete();
            });

            return response()->json(['success' => true, 'message' => 'Student removed successfully from class.']);

        } catch (Throwable $e) {
            Log::error('Student removal failed', [
                'studentId' => $studentId,
                'error'     => $e->getMessage(),
                'class'     => get_class($e),
            ]);
            return response()->json(['success' => false, 'message' => 'Failed to remove student.'], 500);
        }
    }

    // =========================================================================
    // BULK PROMOTE
    // =========================================================================

    public function bulkPromote(Request $request): JsonResponse
    {
        $request->validate([
            'student_ids'       => 'required|array',
            'student_ids.*'     => 'exists:studentRegistration,id',
            'new_schoolclassid' => 'required|exists:schoolclass,id',
            'new_sessionid'     => 'required|exists:schoolsession,id',
            'new_termid'        => 'required|integer|min:1|max:3',
            'promotion_type'    => 'required|in:promoted,trial,see_principal,repeat,repeated',
        ]);

        $successCount = 0;
        $failCount    = 0;

        $promotionStatus = match ($request->promotion_type) {
            'promoted'      => 'PROMOTED',
            'trial'         => 'TRIAL',
            'see_principal' => 'SEE_PRINCIPAL',
            'repeat', 'repeated' => 'REPEAT',
            default         => 'PARENTS_TO_SEE_PRINCIPAL',
        };

        // Precomputed once for all 3 terms of the target class/session —
        // applyPromotionDecision() decides how many of them it actually
        // needs to write to, per student.
        $classPositionsByTerm = [
            1 => $this->buildClassPositions($request->new_schoolclassid, $request->new_sessionid, 1, 'total'),
            2 => $this->buildClassPositions($request->new_schoolclassid, $request->new_sessionid, 2, 'total'),
            3 => $this->buildClassPositions($request->new_schoolclassid, $request->new_sessionid, 3, 'total'),
        ];

        $leaverCount = 0;

        foreach ($request->student_ids as $studentId) {
            if ($this->exitStatusOf((int) $studentId)) {
                $leaverCount++;
                continue;
            }
            try {
                DB::transaction(function () use ($studentId, $request, $promotionStatus, $classPositionsByTerm) {
                    $this->applyPromotionDecision(
                        $studentId,
                        $request->new_schoolclassid,
                        $request->new_sessionid,
                        $request->new_termid,
                        $promotionStatus,
                        $classPositionsByTerm
                    );
                });
                $successCount++;
            } catch (Throwable $e) {
                $failCount++;
                Log::error('Bulk promotion failed for student', [
                    'studentId' => $studentId,
                    'error'     => $e->getMessage(),
                    'class'     => get_class($e),
                ]);
            }
        }

        return response()->json([
            'success'       => true,
            'message'       => "{$successCount} students promoted successfully. {$failCount} failed."
                . ($leaverCount ? " {$leaverCount} skipped because they have left the school." : ''),
            'success_count' => $successCount,
            'fail_count'    => $failCount,
            'leaver_count'  => $leaverCount,
        ]);
    }

    // =========================================================================
    // ADVANCE TERM (same class/session, term = current + 1 — a lighter-
    // weight quick action for the common per-term case, so staff no longer
    // have to re-pick class/session/term in the general bulk modal just to
    // move students from, say, Term 1 to Term 2 of the same class/session)
    // =========================================================================

    public function advanceTerm(Request $request): JsonResponse
    {
        $request->validate([
            'student_ids'    => 'required|array',
            'student_ids.*'  => 'exists:studentRegistration,id',
            'schoolclassid'  => 'required|exists:schoolclass,id',
            'sessionid'      => 'required|exists:schoolsession,id',
            'current_termid' => 'required|integer|min:1|max:3',
        ]);

        $currentTermId = (int) $request->current_termid;

        if ($currentTermId >= 3) {
            return response()->json([
                'success' => false,
                'message' => 'Term 3 is the last term of the session — use Bulk Promote to move students into a new class/session instead.',
            ], 422);
        }

        $newTermId     = $currentTermId + 1;
        $schoolclassId = $request->schoolclassid;
        $sessionId     = $request->sessionid;

        $successCount = 0;
        $failCount    = 0;

        // Same class/session for everyone in the batch, so this is computed
        // once, not per student.
        $classPositions = $this->buildClassPositions($schoolclassId, $sessionId, $newTermId, 'total');

        $leaverCount = 0;

        foreach ($request->student_ids as $studentId) {
            if ($this->exitStatusOf((int) $studentId)) {
                $leaverCount++;
                continue;
            }
            try {
                DB::transaction(function () use (
                    $studentId, $schoolclassId, $sessionId, $newTermId, $classPositions
                ) {
                    $existingClass = Studentclass::where('studentId', $studentId)
                        ->where('sessionid', $sessionId)
                        ->where('termid',    $newTermId)
                        ->first();

                    if ($existingClass) {
                        $existingClass->update(['schoolclassid' => $schoolclassId]);
                    } else {
                        Studentclass::create([
                            'studentId'     => $studentId,
                            'schoolclassid' => $schoolclassId,
                            'sessionid'     => $sessionId,
                            'termid'        => $newTermId,
                        ]);
                    }

                    $livePosition = $this->formatOrdinal($classPositions[(int) $studentId] ?? null);

                    // 'ADVANCED' is a distinct status from the promotion
                    // decisions (PROMOTED/TRIAL/SEE_PRINCIPAL/REPEAT/
                    // PARENTS_TO_SEE_PRINCIPAL) written by update()/
                    // bulkPromote() — this is a same-class term rollover,
                    // not a promotion/repeat decision, and is rendered with
                    // its own badge in the promotion table.
                    PromotionStatus::updateOrCreate(
                        [
                            'studentId'     => $studentId,
                            'schoolclassid' => $schoolclassId,
                            'sessionid'     => $sessionId,
                            'termid'        => $newTermId,
                        ],
                        [
                            'promotionStatus' => 'ADVANCED',
                            'classstatus'     => 'CURRENT',
                            'position'        => $livePosition,
                            'evaluated_at'    => now(),
                        ]
                    );

                    DB::table('student_current_term')
                        ->where('studentId', $studentId)
                        ->update(['is_current' => false]);

                    StudentCurrentTerm::updateOrCreate(
                        [
                            'studentId'     => $studentId,
                            'schoolclassId' => $schoolclassId,
                            'termId'        => $newTermId,
                            'sessionId'     => $sessionId,
                        ],
                        ['is_current' => true]
                    );
                });
                $successCount++;
            } catch (Throwable $e) {
                $failCount++;
                Log::error('Advance term failed for student', [
                    'studentId' => $studentId,
                    'error'     => $e->getMessage(),
                    'class'     => get_class($e),
                ]);
            }
        }

        return response()->json([
            'success'       => true,
            'message'       => "{$successCount} student(s) advanced to Term {$newTermId}. {$failCount} failed."
                . ($leaverCount ? " {$leaverCount} skipped because they have left the school." : ''),
            'success_count' => $successCount,
            'fail_count'    => $failCount,
        ]);
    }

    // =========================================================================
    // PRIVATE HELPERS
    // =========================================================================

    /** The student's leaving status (Left, Transferred, ...) or null if still in school. */
    private function exitStatusOf(int $studentId): ?string
    {
        $status = DB::table('studentRegistration')->where('id', $studentId)->value('student_status');

        return Student::isExitStatus($status) ? $status : null;
    }

    /**
     * Writes the Studentclass enrolment + PromotionStatus decision for a
     * single student's promotion (shared by update() and bulkPromote()),
     * then syncs student_current_term.
     *
     * A real promotion is a whole-session event: when the student has NO
     * existing enrolment at all in $newSessionId, this registers them for
     * all 3 terms of that session up front (Studentclass + PromotionStatus
     * rows for terms 1, 2 and 3, all carrying the same decision) instead of
     * just the one term picked in the form — otherwise terms 2 and 3 of the
     * new session would have no enrolment row until someone manually fixed
     * it later, which is exactly the per-term gap the rest of this round of
     * fixes targets. When the student already has SOME enrolment in
     * $newSessionId (e.g. this is just a same-session class/arm correction,
     * not a real promotion), only the single selected term is touched.
     *
     * $classPositionsByTerm: [1 => [studentId => rank], 2 => [...], 3 =>
     * [...]] for the target class/session, precomputed by the caller so a
     * bulk operation doesn't re-run buildClassPositions() per student.
     */
    private function applyPromotionDecision(
        int $studentId,
        int $newClassId,
        int $newSessionId,
        int $newTermId,
        string $promotionStatus,
        array $classPositionsByTerm
    ): void {
        $isNewSession = ! Studentclass::where('studentId', $studentId)
            ->where('sessionid', $newSessionId)
            ->exists();

        $termsToWrite = $isNewSession ? [1, 2, 3] : [$newTermId];

        foreach ($termsToWrite as $t) {
            $existingClass = Studentclass::where('studentId', $studentId)
                ->where('sessionid', $newSessionId)
                ->where('termid',    $t)
                ->first();

            if ($existingClass) {
                $existingClass->update(['schoolclassid' => $newClassId]);
            } else {
                Studentclass::create([
                    'studentId'     => $studentId,
                    'schoolclassid' => $newClassId,
                    'sessionid'     => $newSessionId,
                    'termid'        => $t,
                ]);
            }

            $livePosition = $this->formatOrdinal($classPositionsByTerm[$t][(int) $studentId] ?? null);

            PromotionStatus::updateOrCreate(
                [
                    'studentId'     => $studentId,
                    'schoolclassid' => $newClassId,
                    'sessionid'     => $newSessionId,
                    'termid'        => $t,
                ],
                [
                    'promotionStatus' => $promotionStatus,
                    'classstatus'     => 'CURRENT',
                    'position'        => $livePosition,
                    'evaluated_at'    => now(),
                ]
            );
        }

        DB::table('student_current_term')
            ->where('studentId', $studentId)
            ->update(['is_current' => false]);

        StudentCurrentTerm::updateOrCreate(
            [
                'studentId'     => $studentId,
                'schoolclassId' => $newClassId,
                'termId'        => $newTermId,
                'sessionId'     => $newSessionId,
            ],
            ['is_current' => true]
        );
    }

    /**
     * Live class position, ranked by competition rank (ties share a rank;
     * the next distinct value resumes at its 1-indexed sorted position) —
     * same rule as TranscriptController::competitionRank(). The cohort and
     * scores come straight from broadsheet data for this exact
     * class/session/term, not from Studentclass: Studentclass only gets a
     * row for a student once they're formally advanced via this screen (or
     * the general bulk-promote modal), which in practice happens roughly
     * once a year — scoping the ranking cohort by it would silently exclude
     * every student who has real scores for a term they were never
     * "promoted" into, which is exactly the per-term gap this fix targets.
     *
     * Returns [studentId => rank].
     */
    private function buildClassPositions(int $schoolclassId, int $sessionId, int $termId, string $basis): array
    {
        // Raw components, not the stored broadsheets.total/cum columns —
        // those go stale (only refreshed when someone re-saves that exact
        // score entry) and were making every position on this screen rank
        // against numbers far smaller than the real scores. Healed live
        // here the same way as TranscriptController::buildClassTermHealing().
        $rows = DB::table('broadsheets')
            ->join('broadsheet_records', 'broadsheet_records.id', '=', 'broadsheets.broadsheet_record_id')
            ->where('broadsheet_records.schoolclass_id', $schoolclassId)
            ->where('broadsheets.term_id',               $termId)
            ->where('broadsheet_records.session_id',     $sessionId)
            ->select([
                'broadsheet_records.student_id as student_id',
                'broadsheets.ca1  as ca1',
                'broadsheets.ca2  as ca2',
                'broadsheets.ca3  as ca3',
                'broadsheets.exam as exam',
                'broadsheets.bf   as bf',
            ])
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $sums   = [];
        $counts = [];

        foreach ($rows as $row) {
            $healed = $this->healTotalAndCum(
                (float) ($row->ca1  ?? 0),
                (float) ($row->ca2  ?? 0),
                (float) ($row->ca3  ?? 0),
                (float) ($row->exam ?? 0),
                (float) ($row->bf   ?? 0),
                $termId
            );

            if ($healed['total'] <= 0) {
                continue; // not actually sat
            }

            $sid   = (int) $row->student_id;
            $value = $basis === 'cum' ? $healed['cum'] : $healed['total'];

            $sums[$sid]   = ($sums[$sid]   ?? 0) + $value;
            $counts[$sid] = ($counts[$sid] ?? 0) + 1;
        }

        $valuesById = [];
        foreach ($sums as $sid => $sum) {
            $valuesById[$sid] = round($sum / $counts[$sid], 2);
        }

        return $this->competitionRank($valuesById);
    }

    /**
     * Same healing formula as TranscriptController::buildClassTermHealing():
     * total = round(((ca1+ca2+ca3)/3 + exam) / 2, 1); cum carries forward
     * from bf for terms after the first. Shared by buildClassPositions() and
     * getStudentScores() so the two never drift apart.
     */
    private function healTotalAndCum(float $ca1, float $ca2, float $ca3, float $exam, float $bf, int $termId): array
    {
        $caAvg = ($ca1 + $ca2 + $ca3) / 3;
        $total = round(($caAvg + $exam) / 2, 1);
        $cum   = $termId == 1 ? $total : round(($bf + $total) / 2, 2);

        return ['total' => $total, 'cum' => $cum];
    }

    /**
     * Competition ranking: ties share a rank; the next distinct value
     * resumes at its 1-indexed sorted position (e.g. 90,90,80 → 1,1,3).
     */
    private function competitionRank(array $valuesById): array
    {
        if (empty($valuesById)) {
            return [];
        }

        arsort($valuesById);

        $ranks     = [];
        $position  = 0;
        $prevValue = null;
        $prevRank  = null;

        foreach ($valuesById as $studentId => $value) {
            $position++;
            $rank = ($prevValue !== null && $value == $prevValue) ? $prevRank : $position;

            $ranks[$studentId] = $rank;
            $prevValue = $value;
            $prevRank  = $rank;
        }

        return $ranks;
    }

    private function formatOrdinal(?int $position): ?string
    {
        if ($position === null) {
            return null;
        }

        if ($position % 100 >= 11 && $position % 100 <= 13) {
            return "{$position}th";
        }

        return match ($position % 10) {
            1       => "{$position}st",
            2       => "{$position}nd",
            3       => "{$position}rd",
            default => "{$position}th",
        };
    }

    private function classHasNoApplicableSetting(
        int $schoolclassId,
        int $sessionId,
        int $termId
    ): bool {
        $activeSettings = PromotionSetting::where('schoolclass_id', $schoolclassId)
            ->where('is_active', true)
            ->get(['id', 'session_id', 'term_id']);

        if ($activeSettings->isEmpty()) {
            return true;
        }

        foreach ($activeSettings as $setting) {
            $sid = $setting->session_id;
            $tid = $setting->term_id;

            if ($sid == $sessionId && $tid == $termId)             return false;
            if ($sid == $sessionId && $tid === null)               return false;
            if ($sid === null      && $tid == $termId)             return false;
            if ($sid === null      && $tid === null)               return false;
            if ($sid !== null && $sid != $sessionId && $tid === null) return false;
        }

        return true;
    }

    private function getStudentScores($studentId, $schoolclassId, $sessionId, $termId)
    {
        try {
            $rows = Broadsheets::where('broadsheet_records.student_id', $studentId)
                ->where('broadsheets.term_id',               $termId)
                ->where('broadsheet_records.session_id',     $sessionId)
                ->where('broadsheet_records.schoolclass_id', $schoolclassId)
                ->join('broadsheet_records', 'broadsheet_records.id', '=', 'broadsheets.broadsheet_record_id')
                ->join('subject',            'subject.id',             '=', 'broadsheet_records.subject_id')
                ->select([
                    'subject.id           as subject_id',
                    'subject.subject      as subject_name',
                    'subject.subject_code as subject_code',
                    'broadsheets.ca1      as ca1',
                    'broadsheets.ca2      as ca2',
                    'broadsheets.ca3      as ca3',
                    'broadsheets.exam     as exam',
                    'broadsheets.bf       as bf',
                    'broadsheets.grade    as grade',
                ])
                ->get();

            // Healed total/cum, not the stored (stale) broadsheets.total/cum
            // columns — this is what was making Overall Avg on this screen
            // read far too low: computeOverallAverage() trusts whatever
            // 'total' each score carries, and the stored column wasn't kept
            // in sync with the real ca1/ca2/ca3/exam entries.
            return $rows->map(function ($row) use ($termId) {
                $healed = $this->healTotalAndCum(
                    (float) ($row->ca1  ?? 0),
                    (float) ($row->ca2  ?? 0),
                    (float) ($row->ca3  ?? 0),
                    (float) ($row->exam ?? 0),
                    (float) ($row->bf   ?? 0),
                    $termId
                );

                $row->total = $healed['total'];
                $row->cum   = $healed['cum'];

                return $row;
            });

        } catch (Throwable $e) {
            Log::error('getStudentScores failed', [
                'student_id' => $studentId,
                'error'      => $e->getMessage(),
                'class'      => get_class($e),
            ]);
            return collect();
        }
    }

    /**
     * Thin wrapper — delegates to PromotionEvaluator so both controllers share one formula.
     * $basis: 'total' (default) or 'cum'
     */
    private function calculateOverallAverage($scores, string $basis = 'total'): ?float
    {
        return $this->promotionEvaluator->computeOverallAverage($scores, $basis);
    }

    private function determinePassStatus(?string $grade, ?string $requiredMinGrade, bool $isCompulsory): string
    {
        if (!$isCompulsory) {
            if ($grade === null || $grade === '') return 'optional_not_sat';
            return in_array(strtoupper(trim($grade)), ['F', 'F9', 'E8'], true)
                ? 'optional_fail'
                : 'optional_pass';
        }

        if (!$grade) return 'not_sat';
        return $this->gradePassFail($grade, $requiredMinGrade) ? 'pass' : 'fail';
    }

    private function getPassStatusLabel(string $status): string
    {
        return match ($status) {
            'pass',    'optional_pass'    => 'Passed',
            'fail',    'optional_fail'    => 'Failed',
            'not_sat', 'optional_not_sat' => 'Not Attempted',
            default                      => 'Unknown',
        };
    }

    private function getPassStatusClass(string $status): string
    {
        return match ($status) {
            'pass',    'optional_pass'    => 'success',
            'fail',    'optional_fail'    => 'danger',
            'not_sat', 'optional_not_sat' => 'warning',
            default                      => 'secondary',
        };
    }

    private function gradePassFail(?string $studentGrade, ?string $minGrade): bool
    {
        if ($studentGrade === null) return false;

        $gradeOrder = [
            'F9' => 0, 'E8' => 1, 'D7' => 2,
            'C6' => 3, 'C5' => 4, 'C4' => 5,
            'B3' => 6, 'B2' => 7, 'A1' => 8,
            'F'  => 0, 'D'  => 2, 'C'  => 5,
            'B'  => 7, 'A'  => 8,
        ];

        $sg = strtoupper(trim($studentGrade));

        if ($minGrade) {
            $mg          = strtoupper(trim($minGrade));
            $studentRank = $gradeOrder[$sg] ?? -1;
            $minRank     = $gradeOrder[$mg] ?? 0;
            return $studentRank >= $minRank;
        }

        return !in_array($sg, ['F', 'F9'], true);
    }

    private function getCreditGrades($schoolclassId): array
    {
        $classCategory = DB::table('schoolclass_classcategory')
            ->join('classcategories', 'classcategories.id', '=', 'schoolclass_classcategory.classcategory_id')
            ->where('schoolclass_classcategory.schoolclass_id', $schoolclassId)
            ->select('classcategories.is_senior')
            ->first();

        return ($classCategory && $classCategory->is_senior)
            ? ['A1', 'B2', 'B3', 'C4', 'C5', 'C6']
            : ['A', 'B', 'C'];
    }

    // =========================================================================
    // STUDENT LIST — printable, grouped by System Recommendation.
    // Scope: 'class' (one class/arm), 'class_wide' (all arms of one class
    // level), or 'school' (every class/arm). Same idea as
    // BroadsheetController::studentList() / student_list.blade.php, but the
    // grouping key here is the LIVE PromotionEvaluator recommendation (same
    // source as the "System Recommendation" column on this screen), not the
    // saved PromotionStatus decision.
    // =========================================================================

    public function studentList(Request $request): View|RedirectResponse
    {
        try {
            $validated = $request->validate([
                'scope'                => 'required|in:class,class_wide,school',
                'schoolclassid'        => 'required_if:scope,class,class_wide|nullable|integer|exists:schoolclass,id',
                'sessionid'            => 'required|integer|exists:schoolsession,id',
                'termid'               => 'required|integer',
                'average_basis'        => 'nullable|in:total,cum',
                'recommendation_order' => 'nullable|array',
                'list_fields'          => 'nullable|array',
                'show_photos'          => 'nullable',
                'show_sn'              => 'nullable',
            ]);

            $scope        = $validated['scope'];
            $sessionId    = (int) $validated['sessionid'];
            $termId       = (int) $validated['termid'];
            $averageBasis = $request->input('average_basis', 'total');
            if (!in_array($averageBasis, ['total', 'cum'], true)) {
                $averageBasis = 'total';
            }

            if ($scope === 'school') {
                // Whole-school runs one evaluator pass per class — can be a
                // lot of classes/students, same reasoning as
                // BroadsheetController::exportPdf() bumping these limits.
                ini_set('max_execution_time', 600);
                ini_set('memory_limit', '1024M');
                $classesInScope = Schoolclass::with('armRelation')
                    ->orderBy('schoolclass')->orderBy('arm')->get();
                $scopeLabel = 'Whole School';
            } elseif ($scope === 'class_wide') {
                $anchor = Schoolclass::with('armRelation')->findOrFail((int) $validated['schoolclassid']);
                $classesInScope = Schoolclass::with('armRelation')
                    ->where('schoolclass', $anchor->schoolclass)
                    ->orderBy('arm')->get();
                $scopeLabel = $anchor->schoolclass . ' — All Arms';
            } else {
                $anchor = Schoolclass::with('armRelation')->findOrFail((int) $validated['schoolclassid']);
                $classesInScope = collect([$anchor]);
                $scopeLabel = trim($anchor->schoolclass . ' ' . ($anchor->armRelation->arm ?? ''));
            }

            $recommendationOrder = $request->input('recommendation_order', [
                'promoted', 'trial', 'see_principal', 'repeat', 'awaiting',
            ]);

            $listFields = $request->input('list_fields', []);
            if (empty($listFields)) {
                $listFields = ['admissionno', 'firstname', 'lastname', 'gender', 'overall_average', 'position'];
            }
            if ($scope !== 'class' && !in_array('arm', $listFields, true)) {
                $listFields[] = 'arm';
            }

            $showPhotos = filter_var($request->input('show_photos', false), FILTER_VALIDATE_BOOLEAN);
            $showSn     = filter_var($request->input('show_sn', true), FILTER_VALIDATE_BOOLEAN);

            $classGroups    = [];
            $overallGrouped = [];
            foreach ($recommendationOrder as $status) {
                $overallGrouped[$status] = 0;
            }
            $overallGrouped['__other'] = 0;
            $grandTotal = 0;

            foreach ($classesInScope as $schoolclass) {
                $schoolclassId = (int) $schoolclass->id;

                $shouldSkipEvaluator = $this->classHasNoApplicableSetting($schoolclassId, $sessionId, $termId);
                $classPositions      = $this->buildClassPositions($schoolclassId, $sessionId, $termId, $averageBasis);

                // DISTINCT matters here: a whole-session promotion (see
                // applyPromotionDecision()) can write up to 3 studentclass
                // rows per student (one per term) for the same
                // schoolclassid+sessionid pair. None of the columns
                // selected below vary across those rows, so DISTINCT
                // collapses them back to one row per student instead of
                // listing/recommending the same student 2-3 times.
                $students = Studentclass::query()
                    ->where('studentclass.schoolclassid', $schoolclassId)
                    ->where('studentclass.sessionid',     $sessionId)
                    ->leftJoin('studentRegistration', 'studentRegistration.id', '=', 'studentclass.studentId')
                    ->leftJoin('studentpicture',      'studentpicture.studentid', '=', 'studentRegistration.id')
                    ->select([
                        'studentRegistration.id          as stid',
                        'studentRegistration.admissionNo as admissionno',
                        'studentRegistration.firstname    as firstname',
                        'studentRegistration.lastname     as lastname',
                        'studentRegistration.gender       as gender',
                        'studentRegistration.dateofbirth  as dateofbirth',
                        'studentpicture.picture           as picture',
                    ])
                    ->distinct()
                    ->get();

                if ($students->isEmpty()) {
                    continue;
                }

                $armLabel = $schoolclass->armRelation->arm ?? null;

                $grouped = [];
                foreach ($recommendationOrder as $status) {
                    $grouped[$status] = [];
                }
                $grouped['__other'] = [];

                foreach ($students as $stu) {
                    $scores         = $this->getStudentScores($stu->stid, $schoolclassId, $sessionId, $termId);
                    $overallAverage = $this->promotionEvaluator->computeOverallAverage($scores, $averageBasis);

                    if ($shouldSkipEvaluator) {
                        $rec = $this->promotionEvaluator->awaitingResult(
                            $overallAverage, 'No matching promotion setting', $schoolclassId
                        );
                    } else {
                        $rec = $this->promotionEvaluator->evaluate(
                            studentId:      $stu->stid,
                            schoolclassid:  $schoolclassId,
                            termid:         $termId,
                            sessionid:      $sessionId,
                            scores:         $scores,
                            overallAverage: $overallAverage
                        );
                    }

                    $status = $rec['status'] ?? 'awaiting';
                    $row = [
                        'id'               => $stu->stid,
                        'admissionno'      => $stu->admissionno,
                        'firstname'        => $stu->firstname,
                        'lastname'         => $stu->lastname,
                        'gender'           => $stu->gender,
                        'dateofbirth'      => $stu->dateofbirth,
                        'picture'          => $stu->picture,
                        'arm'              => $armLabel,
                        'overall_average'  => $overallAverage,
                        'position'         => $this->formatOrdinal($classPositions[(int) $stu->stid] ?? null),
                        'promotion_status' => $status,
                        'promotion_label'  => $rec['status_label'] ?? $rec['label'] ?? 'Awaiting Decision',
                    ];

                    if (array_key_exists($status, $grouped)) {
                        $grouped[$status][] = $row;
                    } else {
                        $grouped['__other'][] = $row;
                    }

                    if (array_key_exists($status, $overallGrouped)) {
                        $overallGrouped[$status]++;
                    } else {
                        $overallGrouped['__other']++;
                    }
                    $grandTotal++;
                }

                $grouped = array_filter($grouped, fn ($g) => count($g) > 0);
                if (empty($grouped)) {
                    continue;
                }

                $classGroups[] = [
                    'schoolclassid' => $schoolclassId,
                    'schoolclass'   => $schoolclass->schoolclass,
                    'arm'           => $armLabel,
                    'label'         => trim($schoolclass->schoolclass . ' ' . $armLabel),
                    'grouped'       => $grouped,
                    'totalStudents' => array_sum(array_map('count', $grouped)),
                ];
            }

            $overallGrouped = array_filter($overallGrouped, fn ($c) => $c > 0);

            $schoolInfo    = SchoolInformation::getActiveSchool() ?? new \stdClass();
            $schoolsession = Schoolsession::find($sessionId);
            $schoolterm    = Schoolterm::find($termId);

            return view('promotions.student_list', [
                'scope'               => $scope,
                'scopeLabel'          => $scopeLabel,
                'classGroups'         => $classGroups,
                'overallGrouped'      => $overallGrouped,
                'recommendationOrder' => $recommendationOrder,
                'grandTotal'          => $grandTotal,
                'listFields'          => $listFields,
                'showPhotos'          => $showPhotos,
                'showSn'              => $showSn,
                'schoolInfo'          => $schoolInfo,
                'schoolLogoBase64'    => $this->getLogoBase64($schoolInfo),
                'schoolsession'       => $schoolsession,
                'schoolterm'          => $schoolterm,
                'averageBasis'        => $averageBasis,
                'generatedAt'         => now()->format('d M Y, H:i'),
                'pagetitle'           => 'Student Promotion List',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->back()->withErrors($e->errors())->with('error', 'Invalid input.');
        } catch (Throwable $e) {
            Log::error('Promotion student list error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return redirect()->back()->with('error', 'Failed to generate student list: ' . $e->getMessage());
        }
    }

    /**
     * Same lookup BroadsheetController::getLogoBase64() uses — kept as its
     * own copy here rather than sharing a base controller, so this
     * controller's behaviour never shifts if that one changes.
     */
    private function getLogoBase64($schoolInfo): string
    {
        $placeholder = 'data:image/svg+xml;base64,' . base64_encode(
            '<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80" viewBox="0 0 80 80">'
            . '<rect width="80" height="80" rx="40" fill="#1e3a5f"/>'
            . '<text x="40" y="45" text-anchor="middle" fill="white" font-family="Arial" font-size="14" font-weight="bold">SCH</text>'
            . '</svg>'
        );

        if (!$schoolInfo || empty($schoolInfo->school_logo)) {
            return $placeholder;
        }

        foreach ([
            storage_path('app/public/' . $schoolInfo->school_logo),
            public_path('storage/' . $schoolInfo->school_logo),
            public_path($schoolInfo->school_logo),
        ] as $path) {
            if (file_exists($path) && filesize($path) > 100) {
                return 'data:' . (mime_content_type($path) ?: 'image/jpeg')
                    . ';base64,' . base64_encode(file_get_contents($path));
            }
        }

        return $placeholder;
    }
}