<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Studentclass;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * End-of-term report comments from the app: the class teacher's comment
 * (plus guidance comment, other-activities remark and days absent) and the
 * principal's comment, with each student's term figures and ready-made
 * templates.
 *
 * Who may write what — the same as the portal:
 *  - class teacher comments: the class's class teacher (classteacher for the
 *    session) or staff with "View student-report";
 *  - principal's comment: "Update my-principals-comment", or a teacher the
 *    principal assigned to this class for the term (principalscomments).
 * Saving only changes the fields sent, so a class teacher's save never clears
 * the principal's comment (or the other way round).
 */
class CommentsController extends ApiController
{
    /** GET results/comments — the classes this user can write comments for. */
    public function classes(Request $request)
    {
        [$termId, $sessionId] = $this->period($request);
        $user = $request->user();

        $teacherIds = $this->can($user, 'View student-report') ? null
            : DB::table('classteacher')->where('staffid', $user->id)->where('sessionid', $sessionId)->pluck('schoolclassid')->map(fn ($v) => (int) $v)->all();
        $principalAll = $this->can($user, 'Update my-principals-comment');
        $principalIds = $principalAll ? null
            : (Schema::hasTable('principalscomments')
                ? DB::table('principalscomments')->where('staffId', $user->id)->where('sessionid', $sessionId)->where('termid', $termId)->pluck('schoolclassid')->map(fn ($v) => (int) $v)->all()
                : []);

        $all = $teacherIds === null || $principalIds === null;
        $ids = $all ? null : array_values(array_unique(array_merge($teacherIds, $principalIds)));
        if ($ids !== null && !$ids) return $this->ok([], null, 200, $this->meta($termId, $sessionId));

        $classes = DB::table('schoolclass as c')->leftJoin('schoolarm as a', 'a.id', '=', 'c.arm')
            ->when($ids !== null, fn ($q) => $q->whereIn('c.id', $ids))
            ->orderBy('c.schoolclass')->orderBy('a.arm')
            ->get(['c.id', DB::raw("TRIM(CONCAT(COALESCE(c.schoolclass,''), ' ', COALESCE(a.arm,''))) as name")]);

        $counts = DB::table('studentpersonalityprofiles')->where('termid', $termId)->where('sessionid', $sessionId)
            ->groupBy('schoolclassid')
            ->get(['schoolclassid', DB::raw("SUM(COALESCE(classteachercomment,'') <> '') as t"), DB::raw("SUM(COALESCE(principalscomment,'') <> '') as p")])
            ->keyBy('schoolclassid');

        $rows = $classes->map(function ($c) use ($termId, $sessionId, $teacherIds, $principalIds, $counts) {
            $students = Studentclass::enrolledIn((int) $c->id, $sessionId, $termId)->count();
            if (!$students) return null;
            $t = $teacherIds === null || in_array((int) $c->id, $teacherIds, true);
            $p = $principalIds === null || in_array((int) $c->id, $principalIds, true);
            return [
                'class_id'           => (int) $c->id,
                'class_name'         => $c->name,
                'students'           => $students,
                'can_teacher'        => $t,
                'can_principal'      => $p,
                'teacher_comments'   => (int) ($counts[$c->id]->t ?? 0),
                'principal_comments' => (int) ($counts[$c->id]->p ?? 0),
            ];
        })->filter()->values();

        return $this->ok($rows, null, 200, $this->meta($termId, $sessionId));
    }

    /** GET results/classes/{class}/comments?term_id&session_id */
    public function show(Request $request, int $class)
    {
        [$termId, $sessionId] = $this->period($request);
        [$canT, $canP] = $this->rights($request->user(), $class, $termId, $sessionId);
        if (!$canT && !$canP) return $this->fail('You cannot write comments for this class.', 403, 'forbidden');

        $students = Studentclass::enrolledIn($class, $sessionId, $termId)
            ->join('studentRegistration as s', 's.id', '=', 'studentclass.studentId')
            ->leftJoin('studentpicture as pic', 'pic.studentid', '=', 's.id')
            ->orderBy('s.lastname')->orderBy('s.firstname')
            ->get(['s.id', 's.firstname', 's.lastname', 's.othername', 's.admissionNo', 's.gender', 'pic.picture'])
            ->unique('id')->values();
        $ids = $students->pluck('id')->map(fn ($v) => (int) $v)->all();

        $profiles = DB::table('studentpersonalityprofiles')->whereIn('studentid', $ids)
            ->where('schoolclassid', $class)->where('termid', $termId)->where('sessionid', $sessionId)
            ->orderBy('id')->get()->keyBy('studentid');

        $scores = DB::table('broadsheets as b')->join('broadsheet_records as br', 'br.id', '=', 'b.broadsheet_record_id')
            ->join('subject as sj', 'sj.id', '=', 'br.subject_id')
            ->whereIn('br.student_id', $ids)->where('br.session_id', $sessionId)->where('br.schoolclass_id', $class)->where('b.term_id', $termId)
            ->get(['br.student_id', 'sj.subject', 'b.total'])->groupBy('student_id');

        $positions = Schema::hasTable('promotionStatus')
            ? DB::table('promotionStatus')->whereIn('studentId', $ids)->where('schoolclassid', $class)
                ->where('termid', $termId)->where('sessionid', $sessionId)->pluck('position', 'studentId')
            : collect();

        // The latest earlier class-teacher comment, to help keep comments consistent.
        $past = DB::table('studentpersonalityprofiles')->whereIn('studentid', $ids)
            ->where(fn ($q) => $q->where('sessionid', '<', $sessionId)->orWhere(fn ($q2) => $q2->where('sessionid', $sessionId)->where('termid', '<', $termId)))
            ->whereNotNull('classteachercomment')->where('classteachercomment', '<>', '')
            ->orderByDesc('sessionid')->orderByDesc('termid')
            ->get(['studentid', 'classteachercomment', 'termid', 'sessionid'])->unique('studentid')->keyBy('studentid');
        $termNames = DB::table('schoolterm')->pluck('term', 'id');
        $sessionNames = DB::table('schoolsession')->pluck('session', 'id');

        $rows = $students->map(function ($s) use ($profiles, $scores, $positions, $past, $termNames, $sessionNames) {
            $p = $profiles[$s->id] ?? null;
            $sc = ($scores[$s->id] ?? collect())->filter(fn ($r) => $r->total !== null);
            $avg = $sc->count() ? round($sc->avg(fn ($r) => (float) $r->total), 1) : null;
            $best = $sc->sortByDesc(fn ($r) => (float) $r->total)->first();
            $weak = $sc->count() > 1 ? $sc->sortBy(fn ($r) => (float) $r->total)->first() : null;
            $pp = $past[$s->id] ?? null;
            return [
                'student_id'      => (int) $s->id,
                'name'            => trim("{$s->lastname} {$s->firstname} {$s->othername}"),
                'first_name'      => $s->firstname,
                'admission_no'    => $s->admissionNo,
                'gender'          => $s->gender,
                'photo_url'       => $this->studentPhotoUrl($s->picture),
                'average'         => $avg,
                'subjects'        => $sc->count(),
                'fails'           => $sc->filter(fn ($r) => (float) $r->total < 40)->count(),
                'position'        => $positions[$s->id] ?? null,
                'best'            => $best ? ['subject' => $best->subject, 'total' => $this->num($best->total)] : null,
                'weakest'         => $weak ? ['subject' => $weak->subject, 'total' => $this->num($weak->total)] : null,
                'class_teacher'   => $p->classteachercomment ?? null,
                'principal'       => $p->principalscomment ?? null,
                'guidance'        => $p->guidancescomment ?? null,
                'remarks'         => $p->remark_on_other_activities ?? null,
                'days_absent'     => isset($p->no_of_times_school_absent) ? (int) $p->no_of_times_school_absent : null,
                'previous'        => $pp ? ['comment' => $pp->classteachercomment, 'term' => trim(($termNames[$pp->termid] ?? '') . ' ' . ($sessionNames[$pp->sessionid] ?? ''))] : null,
            ];
        });

        $cls = DB::table('schoolclass as c')->leftJoin('schoolarm as a', 'a.id', '=', 'c.arm')->where('c.id', $class)
            ->value(DB::raw("TRIM(CONCAT(COALESCE(c.schoolclass,''), ' ', COALESCE(a.arm,'')))"));

        return $this->ok([
            'class_id'      => $class,
            'class_name'    => $cls,
            'term_id'       => $termId,
            'session_id'    => $sessionId,
            'can_teacher'   => $canT,
            'can_principal' => $canP,
            'students'      => $rows->values(),
            'templates'     => self::templates(),
        ]);
    }

    /**
     * POST results/classes/{class}/comments
     * { term_id, session_id, rows: [{ student_id, class_teacher?, principal?, guidance?, remarks?, days_absent? }] }
     * Only the keys present in a row are changed.
     */
    public function save(Request $request, int $class)
    {
        $data = $request->validate([
            'term_id'             => 'required|integer',
            'session_id'          => 'required|integer',
            'rows'                => 'required|array|min:1|max:200',
            'rows.*.student_id'   => 'required|integer',
            'rows.*.class_teacher'=> 'nullable|string|max:5000',
            'rows.*.principal'    => 'nullable|string|max:5000',
            'rows.*.guidance'     => 'nullable|string|max:5000',
            'rows.*.remarks'      => 'nullable|string|max:5000',
            'rows.*.days_absent'  => 'nullable|integer|min:0|max:400',
        ]);
        $termId = (int) $data['term_id'];
        $sessionId = (int) $data['session_id'];
        $user = $request->user();
        [$canT, $canP] = $this->rights($user, $class, $termId, $sessionId);
        if (!$canT && !$canP) return $this->fail('You cannot write comments for this class.', 403, 'forbidden');

        $map = ['class_teacher' => 'classteachercomment', 'guidance' => 'guidancescomment', 'remarks' => 'remark_on_other_activities',
                'days_absent' => 'no_of_times_school_absent', 'principal' => 'principalscomment'];
        $teacherKeys = ['class_teacher', 'guidance', 'remarks', 'days_absent'];

        $enrolled = Studentclass::enrolledIn($class, $sessionId, $termId)->pluck('studentclass.studentId')->map(fn ($v) => (int) $v)->flip();
        $hasTs = Schema::hasColumn('studentpersonalityprofiles', 'updated_at');
        $saved = 0; $skipped = [];

        DB::transaction(function () use ($data, $map, $teacherKeys, $canT, $canP, $enrolled, $class, $termId, $sessionId, $user, $hasTs, &$saved, &$skipped) {
            foreach ($data['rows'] as $row) {
                $sid = (int) $row['student_id'];
                if (!isset($enrolled[$sid])) { $skipped[] = $sid; continue; }

                $set = [];
                foreach ($map as $key => $col) {
                    if (!array_key_exists($key, $row)) continue;
                    if (in_array($key, $teacherKeys, true) && !$canT) continue;
                    if ($key === 'principal' && !$canP) continue;
                    $v = $row[$key];
                    if ($key === 'days_absent') {
                        $set[$col] = $v === null || $v === '' ? null : (int) $v;
                    } else {
                        $v = trim(html_entity_decode(strip_tags((string) $v), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                        $set[$col] = $v === '' ? null : $v;
                    }
                }
                if (!$set) continue;
                $set['staffid'] = $user->id;
                if ($hasTs) $set['updated_at'] = now();

                $where = ['studentid' => $sid, 'schoolclassid' => $class, 'sessionid' => $sessionId, 'termid' => $termId];
                $existing = DB::table('studentpersonalityprofiles')->where($where)->orderBy('id')->value('id');
                if ($existing) {
                    DB::table('studentpersonalityprofiles')->where('id', $existing)->update($set);
                } else {
                    if ($hasTs) $set['created_at'] = now();
                    DB::table('studentpersonalityprofiles')->insert($where + $set);
                }
                $saved++;
            }
        });

        return $this->ok(['saved' => $saved, 'skipped' => $skipped], $saved === 1 ? 'Comment saved.' : "{$saved} students saved.");
    }

    // ── helpers ─────────────────────────────────────────────────────────

    /** [can write class-teacher comments, can write the principal's comment] */
    protected function rights($user, int $class, int $termId, int $sessionId): array
    {
        $t = $this->can($user, 'View student-report')
            || DB::table('classteacher')->where('staffid', $user->id)->where('schoolclassid', $class)->where('sessionid', $sessionId)->exists();
        $p = $this->can($user, 'Update my-principals-comment')
            || (Schema::hasTable('principalscomments') && DB::table('principalscomments')->where('staffId', $user->id)
                ->where('schoolclassid', $class)->where('sessionid', $sessionId)->where('termid', $termId)->exists());
        return [$t, $p];
    }

    protected function period(Request $request): array
    {
        return [
            (int) ($request->input('term_id') ?: $this->currentTermId()),
            (int) ($request->input('session_id') ?: $this->currentSessionId()),
        ];
    }

    protected function meta(int $termId, int $sessionId): array
    {
        return [
            'term_id' => $termId, 'session_id' => $sessionId,
            'terms' => DB::table('schoolterm')->orderBy('id')->get(['id', 'term']),
            'sessions' => DB::table('schoolsession')->orderByDesc('id')->get(['id', 'session']),
        ];
    }

    protected function can($user, string $perm): bool
    {
        try { return $user->can($perm); } catch (\Throwable $e) { return false; }
    }

    /**
     * Ready-made comments ({name} = the student's first name). `for`: which
     * comment box they suit; `band`: the term average they fit (excellent ≥ 70,
     * good 60–69, average 50–59, weak < 50), or null for any.
     */
    public static function templates(): array
    {
        return [
            ['for' => 'class_teacher', 'band' => 'excellent', 'label' => 'Outstanding performer', 'text' => '{name} has shown exceptional performance this term, with outstanding results across the subjects. A diligent and focused student — keep it up!'],
            ['for' => 'class_teacher', 'band' => 'excellent', 'label' => 'Top of the class', 'text' => '{name} continues to excel and is among the best in the class. Excellent study habits and a keen mind — well done.'],
            ['for' => 'class_teacher', 'band' => 'good', 'label' => 'Good performance', 'text' => '{name} performed well this term and shows a good grasp of the subjects. With more consistency, even better results are within reach.'],
            ['for' => 'class_teacher', 'band' => 'good', 'label' => 'Steady progress', 'text' => '{name} is making steady progress and works well in class. Keep revising regularly to move to the top.'],
            ['for' => 'class_teacher', 'band' => 'average', 'label' => 'Satisfactory', 'text' => '{name} has shown satisfactory performance this term. There is room for improvement with more consistent effort and study.'],
            ['for' => 'class_teacher', 'band' => 'average', 'label' => 'Can do better', 'text' => '{name} has the ability to do better. More attention in class and regular revision will bring a big improvement.'],
            ['for' => 'class_teacher', 'band' => 'weak', 'label' => 'Needs improvement', 'text' => '{name} needs to put in much more effort to reach their potential. Regular revision, attention in class and extra help in weak subjects are advised.'],
            ['for' => 'class_teacher', 'band' => 'weak', 'label' => 'Needs close support', 'text' => '{name} struggled this term. We encourage close support at home and school, and extra practice in the weak subjects.'],
            ['for' => 'class_teacher', 'band' => null, 'label' => 'Excellent conduct', 'text' => '{name} has shown exemplary conduct this term — respectful, disciplined and well-mannered.'],
            ['for' => 'principal', 'band' => 'excellent', 'label' => 'Excellent result', 'text' => 'An excellent result. Keep it up, {name}!'],
            ['for' => 'principal', 'band' => 'good', 'label' => 'Good result', 'text' => 'A good result, {name}. Aim higher next term.'],
            ['for' => 'principal', 'band' => 'average', 'label' => 'Fair result', 'text' => 'A fair result. {name} can do better with more effort.'],
            ['for' => 'principal', 'band' => 'weak', 'label' => 'Work harder', 'text' => '{name} must work harder next term. Parents are advised to give close support.'],
            ['for' => 'guidance', 'band' => null, 'label' => 'Positive wellbeing', 'text' => '{name} relates well with peers and teachers and shows healthy self-esteem.'],
            ['for' => 'guidance', 'band' => null, 'label' => 'Needs encouragement', 'text' => '{name} would benefit from encouragement and support to build confidence.'],
            ['for' => 'remarks', 'band' => null, 'label' => 'Active participant', 'text' => '{name} takes an active part in school activities and shows good teamwork.'],
            ['for' => 'remarks', 'band' => null, 'label' => 'Should participate more', 'text' => '{name} is encouraged to take part more in clubs, sports and other school activities.'],
        ];
    }
}
