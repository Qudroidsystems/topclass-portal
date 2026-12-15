<?php

namespace App\Http\Controllers\Api\V1\Staff;

use App\Http\Controllers\Api\V1\ApiController;
use App\Services\Messaging\PortalNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Subject vetting in the app: the score sheets a teacher is assigned to
 * check (terminal and mock), each student's scores, vetting rows one by one
 * or all at once, and marking the assignment completed or sending it back.
 *
 * Rules (the same on every portal):
 *  - only rows of the vetter's own assignment can be vetted;
 *  - "completed" needs every student vetted (and happens by itself when the
 *    last one is vetted); un-vetting a row reopens it;
 *  - "send back" marks it rejected and tells the subject teacher why.
 */
class VettingController extends ApiController
{
    protected const MODES = [
        'terminal' => ['assign' => 'subject_vettings', 'sheet' => 'broadsheets', 'record' => 'broadsheet_records', 'fk' => 'broadsheet_record_id'],
        'mock'     => ['assign' => 'mock_subject_vettings', 'sheet' => 'broadsheetmock', 'record' => 'broadsheet_records_mock', 'fk' => 'broadsheet_records_mock_id'],
    ];

    public function index(Request $request)
    {
        $mode = $this->mode($request);
        $c = self::MODES[$mode];
        if (!Schema::hasTable($c['assign'])) return $this->ok([], null, 200, ['mode' => $mode, 'counts' => $this->emptyCounts()]);

        $rows = DB::table($c['assign'] . ' as sv')
            ->leftJoin('subjectclass as sjc', 'sjc.id', '=', 'sv.subjectclassid')
            ->leftJoin('schoolclass as sc', 'sc.id', '=', 'sjc.schoolclassid')
            ->leftJoin('schoolarm as arm', 'arm.id', '=', 'sc.arm')
            ->leftJoin('subjectteacher as st', 'st.id', '=', 'sjc.subjectteacherid')
            ->leftJoin('subject as s', 's.id', '=', 'st.subjectid')
            ->leftJoin('users as teacher', 'teacher.id', '=', 'st.staffid')
            ->leftJoin('schoolterm as t', 't.id', '=', 'sv.termid')
            ->leftJoin('schoolsession as ss', 'ss.id', '=', 'sv.sessionid')
            ->where('sv.userid', (string) $request->user()->id)
            ->when($request->filled('session_id'), fn ($q) => $q->where('sv.sessionid', (int) $request->get('session_id')))
            ->when($request->filled('term_id'), fn ($q) => $q->where('sv.termid', (int) $request->get('term_id')))
            ->orderByDesc('sv.sessionid')->orderByDesc('sv.termid')->orderBy('s.subject')->orderBy('sc.schoolclass')
            ->get(['sv.id', 'sv.subjectclassid', 'sv.termid', 'sv.sessionid', 'sv.status', 'sv.updated_at', 'sc.id as class_id',
                   DB::raw("TRIM(CONCAT(COALESCE(sc.schoolclass,''), ' ', COALESCE(arm.arm,''))) as class_name"),
                   's.subject', 's.subject_code', 'teacher.name as teacher', 't.term', 'ss.session']);

        $progress = $this->progress($c, $rows);
        $list = $rows->map(function ($r) use ($progress) {
            $p = $progress["{$r->subjectclassid}_{$r->termid}_{$r->sessionid}"] ?? null;
            $students = (int) ($p->students ?? 0);
            $vetted = (int) ($p->vetted ?? 0);
            return [
                'id'         => (int) $r->id,
                'subject'    => $r->subject,
                'subject_code' => $r->subject_code,
                'class_name' => $r->class_name,
                'teacher'    => $r->teacher,
                'term'       => $r->term,
                'session'    => $r->session,
                'term_id'    => (int) $r->termid,
                'session_id' => (int) $r->sessionid,
                'status'     => in_array($r->status, ['pending', 'completed', 'rejected'], true) ? $r->status : 'pending',
                'students'   => $students,
                'entered'    => (int) ($p->entered ?? 0),
                'vetted'     => $vetted,
                'percent'    => $students ? (int) round($vetted / $students * 100) : 0,
                'broken'     => !$r->subject || !$r->class_id,
                'updated_at' => $r->updated_at ? \Carbon\Carbon::parse($r->updated_at)->toIso8601String() : null,
            ];
        });

        $counts = $this->emptyCounts();
        foreach ($list as $a) $counts[$a['status']]++;

        return $this->ok($list->values(), null, 200, ['mode' => $mode, 'counts' => $counts]);
    }

    public function show(Request $request, int $id)
    {
        $mode = $this->mode($request);
        $c = self::MODES[$mode];
        $a = $this->assignment($request, $c, $id);
        if (!$a) return $this->fail('This vetting assignment is not yours.', 404, 'not_found');

        $cols = ['b.id', 'br.student_id', 'sr.admissionNo', 'sr.firstname', 'sr.lastname', 'sr.othername', 'b.total', 'b.grade', 'b.remark',
                 'b.subject_position_class as position', 'b.vettedstatus', 'b.exam'];
        if ($mode === 'terminal') array_push($cols, 'b.ca1', 'b.ca2', 'b.ca3', 'b.cum', 'b.bf');
        $rows = $this->rows($c, $a)
            ->leftJoin('studentRegistration as sr', 'sr.id', '=', 'br.student_id')
            ->orderBy('sr.lastname')->orderBy('sr.firstname')
            ->get($cols);

        // Score breakdown: Topclass-type portals keep CA1-3 + Exam on the row; CSS Kabba-type keep named assessments.
        $dynamic = $mode === 'terminal' && config('services.mobile.score_model', 'dynamic') !== 'fixed' && Schema::hasTable('broadsheet_assessment_scores');
        $parts = collect();
        if ($dynamic && $rows->isNotEmpty()) {
            $parts = DB::table('broadsheet_assessment_scores as s')->join('assessments as a', 'a.id', '=', 's.assessment_id')
                ->whereIn('s.broadsheet_id', $rows->pluck('id'))->orderBy('a.id')
                ->get(['s.broadsheet_id', 'a.name', 'a.max_score', 's.score'])->groupBy('broadsheet_id');
        }

        $totals = $rows->pluck('total')->filter(fn ($v) => $v !== null)->map(fn ($v) => (float) $v);
        $students = $rows->map(function ($r) use ($mode, $dynamic, $parts) {
            if ($mode === 'mock') $scores = [['name' => 'Exam', 'score' => $this->num($r->exam), 'max' => 100]];
            elseif ($dynamic) $scores = ($parts[$r->id] ?? collect())->map(fn ($p) => ['name' => $p->name, 'score' => $this->num($p->score), 'max' => $this->num($p->max_score)])->values()->all();
            else $scores = [
                ['name' => 'CA 1', 'score' => $this->num($r->ca1), 'max' => 100], ['name' => 'CA 2', 'score' => $this->num($r->ca2), 'max' => 100],
                ['name' => 'CA 3', 'score' => $this->num($r->ca3), 'max' => 100], ['name' => 'Exam', 'score' => $this->num($r->exam), 'max' => 100],
            ];
            $total = $r->total === null ? null : (float) $r->total;
            return [
                'id'         => (int) $r->id,
                'student_id' => (int) $r->student_id,
                'name'       => trim("{$r->lastname} {$r->firstname} {$r->othername}"),
                'admission_no' => $r->admissionNo,
                'scores'     => $scores,
                'total'      => $this->num($total),
                'cum'        => $mode === 'terminal' ? $this->num($r->cum ?? null) : null,
                'grade'      => $r->grade,
                'remark'     => $r->remark,
                'position'   => $r->position,
                'vetted'     => (int) $r->vettedstatus === 1,
                'flags'      => array_values(array_filter([
                    !$total ? 'no_score' : null,
                    $total !== null && $total > 100 ? 'over_100' : null,
                    collect($scores)->contains(fn ($s) => $s['score'] !== null && $s['max'] && $s['score'] > $s['max']) ? 'part_over_max' : null,
                ])),
            ];
        });

        $info = DB::table('subjectclass as sjc')
            ->leftJoin('schoolclass as sc', 'sc.id', '=', 'sjc.schoolclassid')->leftJoin('schoolarm as arm', 'arm.id', '=', 'sc.arm')
            ->leftJoin('subjectteacher as st', 'st.id', '=', 'sjc.subjectteacherid')->leftJoin('subject as s', 's.id', '=', 'st.subjectid')
            ->leftJoin('users as u', 'u.id', '=', 'st.staffid')
            ->where('sjc.id', $this->subjectclassId($a))
            ->first(['s.subject', 'u.name as teacher', DB::raw("TRIM(CONCAT(COALESCE(sc.schoolclass,''), ' ', COALESCE(arm.arm,''))) as class_name")]);

        return $this->ok([
            'id'        => (int) $a->id,
            'mode'      => $mode,
            'status'    => $a->status ?: 'pending',
            'subject'   => $info->subject ?? null,
            'class_name'=> $info->class_name ?? null,
            'teacher'   => $info->teacher ?? null,
            'term'      => DB::table('schoolterm')->where('id', $a->termid)->value('term'),
            'session'   => DB::table('schoolsession')->where('id', $a->sessionid)->value('session'),
            'stats'     => [
                'students' => $students->count(),
                'vetted'   => $students->where('vetted', true)->count(),
                'entered'  => $totals->filter(fn ($v) => $v > 0)->count(),
                'average'  => $totals->count() ? round($totals->avg(), 1) : null,
                'highest'  => $totals->count() ? $totals->max() : null,
                'lowest'   => $totals->count() ? $totals->min() : null,
                'below_40' => $totals->filter(fn ($v) => $v < 40)->count(),
                'flagged'  => $students->filter(fn ($s) => $s['flags'])->count(),
            ],
            'students'  => $students->values(),
        ]);
    }

    /** POST staff/vetting/{id}/vet { mode, vetted: bool, ids?: [score row ids] } — no ids = every row. */
    public function vet(Request $request, int $id)
    {
        $data = $request->validate(['vetted' => 'required|boolean', 'ids' => 'nullable|array', 'ids.*' => 'integer']);
        $mode = $this->mode($request);
        $c = self::MODES[$mode];
        $a = $this->assignment($request, $c, $id);
        if (!$a) return $this->fail('This vetting assignment is not yours.', 404, 'not_found');

        $ids = $this->rows($c, $a)->when(!empty($data['ids']), fn ($q) => $q->whereIn('b.id', $data['ids']))->pluck('b.id');
        $set = ['vettedstatus' => $data['vetted'] ? 1 : 0];
        if (Schema::hasColumn($c['sheet'], 'vettedby')) $set['vettedby'] = $request->user()->id;
        if (Schema::hasColumn($c['sheet'], 'updated_at')) $set['updated_at'] = now();
        DB::table($c['sheet'])->whereIn('id', $ids)->update($set);

        return $this->ok(['updated' => $ids->count()] + $this->sync($c, $a),
            $data['vetted'] ? ($ids->count() === 1 ? 'Vetted.' : "{$ids->count()} students vetted.") : 'Marked not vetted.');
    }

    /** POST staff/vetting/{id}/status { mode, status: completed|rejected|pending, note? } */
    public function status(Request $request, int $id)
    {
        $data = $request->validate(['status' => 'required|in:completed,rejected,pending', 'note' => 'nullable|string|max:1000']);
        $mode = $this->mode($request);
        $c = self::MODES[$mode];
        $a = $this->assignment($request, $c, $id);
        if (!$a) return $this->fail('This vetting assignment is not yours.', 404, 'not_found');

        if ($data['status'] === 'completed') {
            $p = $this->counts($c, $a);
            if ($p['students'] > 0 && $p['vetted'] < $p['students']) {
                return $this->fail("Only {$p['vetted']} of {$p['students']} students are vetted. Vet every student before marking this complete.", 422, 'not_all_vetted');
            }
        }
        if ($data['status'] === 'rejected' && trim((string) ($data['note'] ?? '')) === '') {
            return $this->fail('Say what the subject teacher should correct.', 422, 'note_required');
        }

        $this->saveStatus($c, $a, $data['status']);

        if ($data['status'] === 'rejected') {
            try {
                $info = DB::table('subjectclass as sjc')->join('subjectteacher as st', 'st.id', '=', 'sjc.subjectteacherid')
                    ->leftJoin('subject as s', 's.id', '=', 'st.subjectid')->leftJoin('schoolclass as sc', 'sc.id', '=', 'sjc.schoolclassid')
                    ->leftJoin('schoolarm as arm', 'arm.id', '=', 'sc.arm')
                    ->where('sjc.id', $this->subjectclassId($a))
                    ->first(['st.staffid', 's.subject', DB::raw("TRIM(CONCAT(COALESCE(sc.schoolclass,''), ' ', COALESCE(arm.arm,''))) as class_name")]);
                if ($info && $info->staffid) {
                    PortalNotifier::toUsers([(int) $info->staffid],
                        ($mode === 'mock' ? 'Mock scores' : 'Scores') . " sent back: {$info->subject} — {$info->class_name}",
                        $request->user()->name . ' (vetting): ' . trim($data['note']), null, 'system');
                }
            } catch (\Throwable $e) {
                Log::warning('Vetting send-back notice failed', ['error' => $e->getMessage()]);
            }
        }

        return $this->ok(['status' => $data['status']] + $this->counts($c, $a), match ($data['status']) {
            'completed' => 'Marked as completed.',
            'rejected'  => 'Sent back to the subject teacher for corrections.',
            default     => 'Reopened for vetting.',
        });
    }

    // ── helpers ─────────────────────────────────────────────────────────

    protected function mode(Request $request): string
    {
        return $request->input('mode') === 'mock' ? 'mock' : 'terminal';
    }

    protected function emptyCounts(): array
    {
        return ['pending' => 0, 'completed' => 0, 'rejected' => 0];
    }

    protected function assignment(Request $request, array $c, int $id): ?object
    {
        if (!Schema::hasTable($c['assign'])) return null;
        return DB::table($c['assign'])->where('id', $id)->where('userid', (string) $request->user()->id)->first();
    }

    /** subjectclassid is spelled subjectclassId in some migrations. */
    protected function subjectclassId(object $a): int
    {
        $x = array_change_key_case((array) $a, CASE_LOWER);
        return (int) ($x['subjectclassid'] ?? 0);
    }

    protected function rows(array $c, object $a)
    {
        return DB::table($c['sheet'] . ' as b')
            ->join($c['record'] . ' as br', 'br.id', '=', 'b.' . $c['fk'])
            ->where('b.subjectclass_id', $this->subjectclassId($a))
            ->where('b.term_id', $a->termid)
            ->where('br.session_id', $a->sessionid);
    }

    protected function counts(array $c, object $a): array
    {
        $q = $this->rows($c, $a);
        $students = (clone $q)->count();
        $vetted = (clone $q)->where('b.vettedstatus', 1)->count();
        return ['students' => $students, 'vetted' => $vetted, 'percent' => $students ? (int) round($vetted / $students * 100) : 0];
    }

    protected function progress(array $c, $rows)
    {
        $ids = $rows->pluck('subjectclassid')->filter()->unique()->values();
        if ($ids->isEmpty()) return collect();
        return DB::table($c['sheet'] . ' as b')->join($c['record'] . ' as br', 'br.id', '=', 'b.' . $c['fk'])
            ->whereIn('b.subjectclass_id', $ids)
            ->groupBy('b.subjectclass_id', 'b.term_id', 'br.session_id')
            ->get(['b.subjectclass_id', 'b.term_id', 'br.session_id', DB::raw('COUNT(*) as students'),
                   DB::raw('SUM(CASE WHEN b.vettedstatus = 1 THEN 1 ELSE 0 END) as vetted'),
                   DB::raw('SUM(CASE WHEN b.total > 0 THEN 1 ELSE 0 END) as entered')])
            ->keyBy(fn ($p) => "{$p->subjectclass_id}_{$p->term_id}_{$p->session_id}");
    }

    protected function saveStatus(array $c, object $a, string $status): void
    {
        $set = ['status' => $status];
        if (Schema::hasColumn($c['assign'], 'updated_at')) $set['updated_at'] = now();
        DB::table($c['assign'])->where('id', $a->id)->update($set);
        $a->status = $status;
    }

    /** All vetted → completed (unless sent back); a row un-vetted → back to pending. */
    protected function sync(array $c, object $a): array
    {
        $p = $this->counts($c, $a);
        $all = $p['students'] > 0 && $p['vetted'] === $p['students'];
        if ($all && !in_array($a->status, ['completed', 'rejected'], true)) $this->saveStatus($c, $a, 'completed');
        elseif (!$all && $a->status === 'completed') $this->saveStatus($c, $a, 'pending');
        return ['status' => $a->status ?: 'pending'] + $p;
    }
}
