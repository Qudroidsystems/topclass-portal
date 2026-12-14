<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\StudentAssessmentController;
use App\Services\Api\ResultGate as ResultAccessService;
use App\Services\Api\StudentAccess;
use App\Services\Results\ResultDisplay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mock (practice) exam results for the app: the terms that have mock
 * scores, one term's subjects and summary, and the printable mock result
 * (the same PDF students print on the portal).
 *
 * Same rules as the app's terminal results: the school's "students / parents
 * can view results" switches, the student's "can view assessments" switch
 * (when the school uses it), and the unpaid-fees hold where the school has one.
 */
class MockResultsController extends ApiController
{
    public function index(Request $request, int $student)
    {
        if (!StudentAccess::canView($request->user(), $student)) {
            return $this->fail('This student is not linked to your account.', 403, 'forbidden');
        }
        if (!Schema::hasTable('broadsheetmock')) return $this->ok(['terms' => [], 'selected' => null, 'result' => null]);

        $terms = DB::table('broadsheet_records_mock as br')
            ->join('broadsheetmock as b', 'b.broadsheet_records_mock_id', '=', 'br.id')
            ->join('schoolterm as t', 't.id', '=', 'b.term_id')
            ->join('schoolsession as ss', 'ss.id', '=', 'br.session_id')
            ->leftJoin('schoolclass as c', 'c.id', '=', 'br.schoolclass_id')
            ->leftJoin('schoolarm as a', 'a.id', '=', 'c.arm')
            ->where('br.student_id', $student)
            ->groupBy('br.session_id', 'b.term_id', 'br.schoolclass_id', 't.term', 'ss.session', 'c.schoolclass', 'a.arm')
            ->orderByDesc('br.session_id')->orderByDesc('b.term_id')
            ->get(['br.session_id', 'b.term_id', 'br.schoolclass_id as class_id', 't.term', 'ss.session',
                   DB::raw("TRIM(CONCAT(COALESCE(c.schoolclass,''), ' ', COALESCE(a.arm,''))) as class_name"),
                   DB::raw('COUNT(*) as subjects'), DB::raw('SUM(b.vettedstatus = 1) as vetted'),
                   DB::raw('ROUND(AVG(b.total), 1) as average')]);

        $blocked = $this->blockedMessage($request, $student);
        $gate = app(ResultAccessService::class);

        $terms = $terms->map(function ($t) use ($gate, $student, $blocked) {
            $chk = $blocked ? ['allowed' => false, 'message' => $blocked] : $gate->check($student, (int) $t->term_id, (int) $t->session_id, false);
            return [
                'session_id'   => (int) $t->session_id,
                'session'      => $t->session,
                'term_id'      => (int) $t->term_id,
                'term'         => $t->term,
                'class_id'     => (int) $t->class_id,
                'class_name'   => $t->class_name,
                'subjects'     => (int) $t->subjects,
                'average'      => $this->num($t->average, 1),
                'ready'        => (int) $t->vetted >= (int) $t->subjects,
                'allowed'      => !empty($chk['allowed']),
                'hold_message' => empty($chk['allowed']) ? ($chk['message'] ?? 'This result is on hold.') : null,
            ];
        })->values();

        $selected = $terms->first(fn ($t) => $t['term_id'] == $request->get('term_id') && $t['session_id'] == $request->get('session_id'))
            ?? $terms->first();

        return $this->ok([
            'terms'    => $terms,
            'selected' => $selected,
            'result'   => $selected && $selected['allowed'] ? $this->detail($student, $selected) : null,
        ]);
    }

    /** The printable mock result (PDF) from the portal's own print page. */
    public function pdf(Request $request, int $student)
    {
        if (!StudentAccess::canView($request->user(), $student)) {
            return $this->fail('This student is not linked to your account.', 403, 'forbidden');
        }
        if ($msg = $this->blockedMessage($request, $student)) return $this->fail($msg, 403, 'not_released');

        $termId = (int) $request->get('term_id');
        $sessionId = (int) $request->get('session_id');
        if ($termId && $sessionId) {
            $chk = app(ResultAccessService::class)->check($student, $termId, $sessionId, false);
            if (empty($chk['allowed'])) return $this->fail($chk['message'] ?? 'This result is on hold.', 403, 'result_on_hold');
        }

        return app(StudentAssessmentController::class)->printMockResult($request, $student);
    }

    protected function detail(int $student, array $t): array
    {
        $rows = DB::table('broadsheetmock as b')
            ->join('broadsheet_records_mock as br', 'br.id', '=', 'b.broadsheet_records_mock_id')
            ->join('subject as sj', 'sj.id', '=', 'br.subject_id')
            ->where('br.student_id', $student)->where('br.session_id', $t['session_id'])
            ->where('br.schoolclass_id', $t['class_id'])->where('b.term_id', $t['term_id'])
            ->orderBy('sj.subject')
            ->get(['sj.subject', 'sj.subject_code', 'b.exam', 'b.total', 'b.grade', 'b.remark',
                   'b.subject_position_class as position', 'b.avg as class_average', 'b.cmin', 'b.cmax']);

        $obtained = $rows->sum(fn ($r) => (float) $r->total);
        $obtainable = $rows->count() * 100;
        $best = $rows->sortByDesc(fn ($r) => (float) $r->total)->first();
        $weakest = $rows->sortBy(fn ($r) => (float) $r->total)->first();

        return [
            'subjects' => $rows->map(fn ($r) => [
                'subject'        => $r->subject,
                'subject_code'   => $r->subject_code,
                'exam'           => $this->num($r->exam),
                'total'          => $this->num($r->total),
                'grade'          => $r->grade,
                'remark'         => $r->remark,
                'position_label' => is_numeric($r->position) ? ResultDisplay::ordinal($r->position) : ($r->position ?: null),
                'class_average'  => $this->num($r->class_average),
                'lowest'         => $this->num($r->cmin),
                'highest'        => $this->num($r->cmax),
            ])->values(),
            'summary' => [
                'subjects'   => $rows->count(),
                'obtained'   => round($obtained, 1),
                'obtainable' => $obtainable,
                'percentage' => $obtainable > 0 ? round($obtained / $obtainable * 100, 1) : null,
                'credits'    => $rows->filter(fn ($r) => (float) $r->total >= 50)->count(),
                'best'       => $best ? ['subject' => $best->subject, 'total' => $this->num($best->total)] : null,
                'weakest'    => $weakest && $rows->count() > 1 ? ['subject' => $weakest->subject, 'total' => $this->num($weakest->total)] : null,
            ],
            'pdf_url' => route('api.v1.students.mock-results.pdf', ['student' => $student, 'term_id' => $t['term_id'], 'session_id' => $t['session_id']]),
        ];
    }

    /** Why this viewer may not see mock results at all, or null. */
    protected function blockedMessage(Request $request, int $student): ?string
    {
        if (!ResultDisplay::viewerMaySee($request->user(), $student)) {
            return 'The school has not made results available here yet.';
        }
        $isFamily = StudentAccess::isOwnOrChild($request->user(), $student);
        if ($isFamily && Schema::hasColumn('studentRegistration', 'can_view_assessments')) {
            $can = DB::table('studentRegistration')->where('id', $student)->value('can_view_assessments');
            if ($can !== null && !(bool) $can) return 'The school has not opened mock results for this student yet.';
        }
        return null;
    }
}
