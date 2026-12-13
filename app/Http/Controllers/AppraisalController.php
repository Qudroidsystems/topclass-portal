<?php
// app/Http/Controllers/AppraisalController.php

namespace App\Http\Controllers;

use App\Models\Appraisal\Appraisal;
use App\Models\Appraisal\AppraisalAnswer;
use App\Models\Appraisal\AppraisalCycle;
use App\Models\Appraisal\AppraisalQuestion;
use App\Models\Schoolsession;
use App\Models\Schoolterm;
use App\Services\Analysis\TeacherPerformanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Appraisal management (admin side).
 *
 *   Manage teacher-appraisal  create/edit cycles and questions, open/close them
 *   Review teacher-appraisal  see submissions, score answers, rate, return, finalise
 */
class AppraisalController extends Controller
{
    public function __construct(protected TeacherPerformanceService $performance)
    {
        $this->middleware('permission:Manage teacher-appraisal')->only(['store', 'update', 'setStatus', 'destroy']);
        $this->middleware('permission:Manage teacher-appraisal|Review teacher-appraisal')->only(['index', 'show']);
        $this->middleware('permission:Review teacher-appraisal')->only(['review', 'saveReview']);
    }

    public function index()
    {
        $pagetitle = 'Teacher Appraisals';
        $cycles = AppraisalCycle::withCount([
            'questions',
            'appraisals as submitted_count' => fn ($q) => $q->whereIn('status', ['submitted', 'reviewed', 'acknowledged']),
            'appraisals as reviewed_count'  => fn ($q) => $q->whereIn('status', ['reviewed', 'acknowledged']),
        ])->orderByDesc('id')->get();

        foreach ($cycles as $c) $c->participants_count = $this->participants($c)->count();

        $terms    = Schoolterm::orderBy('id')->get(['id', 'term']);
        $sessions = Schoolsession::orderByDesc('id')->get(['id', 'session']);
        $types    = AppraisalQuestion::TYPES;
        $recommended = AppraisalCycle::recommendedQuestions();
        [$termId, $sessionId] = TeacherPerformanceController::currentPeriod(request());
        $staff = $this->staff();

        return view('appraisals.index', compact('pagetitle', 'cycles', 'terms', 'sessions', 'types', 'recommended', 'termId', 'sessionId', 'staff'));
    }

    public function store(Request $request)
    {
        $data = $this->validateCycle($request);
        $cycle = DB::transaction(function () use ($data) {
            $cycle = AppraisalCycle::create($this->cycleFields($data) + ['status' => 'draft', 'created_by' => Auth::id()]);
            $this->syncQuestions($cycle, $data['questions'] ?? []);
            return $cycle;
        });
        return response()->json(['success' => true, 'message' => 'Appraisal cycle created.', 'redirect' => route('appraisals.show', $cycle)]);
    }

    public function update(Request $request, AppraisalCycle $cycle)
    {
        $data = $this->validateCycle($request);
        DB::transaction(function () use ($cycle, $data) {
            $cycle->update($this->cycleFields($data));
            $this->syncQuestions($cycle, $data['questions'] ?? []);
        });
        return response()->json(['success' => true, 'message' => 'Appraisal cycle saved.']);
    }

    public function setStatus(Request $request, AppraisalCycle $cycle)
    {
        $request->validate(['status' => 'required|in:draft,open,closed']);
        if ($request->status === 'open' && $cycle->questions()->count() === 0) {
            return back()->with('error', 'Add at least one question before opening the cycle.');
        }
        $cycle->update(['status' => $request->status]);
        return back()->with('success', 'Cycle is now ' . $request->status . '.');
    }

    public function destroy(AppraisalCycle $cycle)
    {
        if ($cycle->appraisals()->whereIn('status', ['submitted', 'reviewed', 'acknowledged'])->exists()) {
            return back()->with('error', 'This cycle has submitted appraisals — close it instead of deleting it.');
        }
        DB::transaction(function () use ($cycle) {
            $ids = $cycle->appraisals()->pluck('id');
            AppraisalAnswer::whereIn('appraisal_id', $ids)->delete();
            $cycle->appraisals()->delete();
            $cycle->questions()->delete();
            $cycle->delete();
        });
        return redirect()->route('appraisals.index')->with('success', 'Cycle deleted.');
    }

    public function show(AppraisalCycle $cycle)
    {
        $pagetitle = 'Appraisal — ' . $cycle->title;
        $cycle->load('questions');
        $appraisals = $cycle->appraisals()->get()->keyBy('teacher_id');

        $scores = collect();
        if ($cycle->term_id && $cycle->session_id) {
            $scores = collect($this->performance->leaderboard($cycle->term_id, $cycle->session_id, $cycle->weights['metrics_weights'] ?? null))->keyBy('id');
        }

        $rows = $this->participants($cycle)->map(function ($t) use ($appraisals, $scores) {
            $a = $appraisals->get($t->id);
            return (object) [
                'id' => $t->id, 'name' => $t->name,
                'appraisal' => $a,
                'status' => $a->status ?? 'not_started',
                'composite' => $scores[$t->id]['composite'] ?? null,
                'final' => $a->final_score ?? null,
                'rating' => $a->rating ?? null,
            ];
        })->sortBy([['status', 'asc'], ['name', 'asc']])->values();

        $terms = Schoolterm::orderBy('id')->get(['id', 'term']);
        $sessions = Schoolsession::orderByDesc('id')->get(['id', 'session']);
        $types = AppraisalQuestion::TYPES;
        $recommended = AppraisalCycle::recommendedQuestions();
        $canManage = Auth::user()->can('Manage teacher-appraisal');
        $canReview = Auth::user()->can('Review teacher-appraisal');
        $staff = $this->staff();
        $termId = $cycle->term_id; $sessionId = $cycle->session_id;

        return view('appraisals.show', compact('pagetitle', 'cycle', 'rows', 'terms', 'sessions', 'types', 'recommended', 'canManage', 'canReview', 'staff', 'termId', 'sessionId'));
    }

    public function review(Appraisal $appraisal)
    {
        $appraisal->load(['cycle.questions', 'answers', 'teacher']);
        $cycle = $appraisal->cycle;
        $pagetitle = 'Review — ' . ($appraisal->teacher->name ?? 'Teacher');

        $scorecard = null;
        if ($cycle->term_id && $cycle->session_id) {
            $scorecard = $this->performance->scorecard($appraisal->teacher_id, $cycle->term_id, $cycle->session_id, $cycle->weights['metrics_weights'] ?? null);
        }
        $answers = $appraisal->answers->keyBy('question_id');
        $weights = $this->partWeights($cycle);

        return view('appraisals.review', compact('pagetitle', 'appraisal', 'cycle', 'scorecard', 'answers', 'weights'));
    }

    public function saveReview(Request $request, Appraisal $appraisal)
    {
        $appraisal->load('cycle.questions', 'answers');
        $data = $request->validate([
            'action'           => 'required|in:save,finalise,return',
            'scores'           => 'nullable|array',
            'scores.*'         => 'nullable|numeric|min:0',
            'notes'            => 'nullable|array',
            'notes.*'          => 'nullable|string|max:2000',
            'reviewer_comment' => 'nullable|string|max:5000',
            'return_reason'    => 'nullable|required_if:action,return|string|max:2000',
            'goals'            => 'nullable|array',
            'goals.*.goal'     => 'nullable|string|max:500',
            'goals.*.due'      => 'nullable|string|max:60',
            'metrics_score'    => 'nullable|numeric|min:0|max:100',
        ]);

        if (!in_array($appraisal->status, ['submitted', 'reviewed', 'returned'], true) && $data['action'] !== 'save') {
            return back()->with('error', 'Only submitted appraisals can be finalised or returned.');
        }

        DB::transaction(function () use ($appraisal, $data) {
            $max = 0; $got = 0;
            foreach ($appraisal->cycle->questions as $q) {
                $ans = AppraisalAnswer::firstOrNew(['appraisal_id' => $appraisal->id, 'question_id' => $q->id]);
                if (array_key_exists($q->id, $data['scores'] ?? [])) {
                    $v = $data['scores'][$q->id];
                    $ans->reviewer_score = $v === null || $v === '' ? null : min((float) $v, (float) $q->max_score);
                }
                if (array_key_exists($q->id, $data['notes'] ?? [])) $ans->reviewer_note = $data['notes'][$q->id];
                if ($ans->exists || $ans->reviewer_score !== null || $ans->reviewer_note) $ans->save();
                if ($q->max_score > 0) { $max += $q->max_score; $got += (float) ($ans->reviewer_score ?? 0); }
            }

            $answersScore = $max > 0 ? round($got / $max * 100, 2) : null;
            $metricsScore = $data['metrics_score'] ?? $appraisal->metrics_score;
            $w = $this->partWeights($appraisal->cycle);
            $parts = array_filter(['metrics' => $metricsScore, 'answers' => $answersScore], fn ($v) => $v !== null);
            $wsum = array_sum(array_intersect_key($w, $parts));
            $final = $wsum > 0 ? round(array_sum(array_map(fn ($k) => $parts[$k] * $w[$k], array_keys($parts))) / $wsum, 2) : null;

            $goals = collect($data['goals'] ?? [])->filter(fn ($g) => trim($g['goal'] ?? '') !== '')->values()->all();

            $update = [
                'answers_score' => $answersScore, 'metrics_score' => $metricsScore, 'final_score' => $final,
                'rating' => Appraisal::ratingFor($final), 'reviewer_comment' => $data['reviewer_comment'] ?? null,
                'goals' => $goals, 'reviewer_id' => Auth::id(),
            ];
            if ($data['action'] === 'finalise') {
                $update += ['status' => 'reviewed', 'reviewed_at' => now(), 'return_reason' => null];
                $cycle = $appraisal->cycle;
                if ($cycle->term_id && $cycle->session_id) {
                    $sc = $this->performance->scorecard($appraisal->teacher_id, $cycle->term_id, $cycle->session_id, $cycle->weights['metrics_weights'] ?? null);
                    $update['metrics'] = ['composite' => $sc['composite'], 'metrics' => collect($sc['metrics'])->map(fn ($m) => ['label' => $m['label'], 'score' => $m['score'], 'value' => $m['value'] ?? null])->values()->all()];
                }
            } elseif ($data['action'] === 'return') {
                $update += ['status' => 'returned', 'return_reason' => $data['return_reason']];
            }
            $appraisal->update($update);
        });

        $msg = ['save' => 'Review saved.', 'finalise' => 'Appraisal finalised — the teacher can now see the result.', 'return' => 'Returned to the teacher for more detail.'][$data['action']];
        return redirect()->route('appraisals.review', $appraisal)->with('success', $msg);
    }

    /** Evidence files: reviewers, managers and the appraisal's own teacher. */
    public function evidence(AppraisalAnswer $answer)
    {
        $appraisal = Appraisal::findOrFail($answer->appraisal_id);
        $u = Auth::user();
        abort_unless($u->id === (int) $appraisal->teacher_id || $u->can('Review teacher-appraisal') || $u->can('Manage teacher-appraisal'), 403);
        abort_unless($answer->file_path && Storage::disk('local')->exists($answer->file_path), 404);
        return Storage::disk('local')->download($answer->file_path, $answer->file_name ?: basename($answer->file_path));
    }

    // =========================================================================
    // HELPERS
    // =========================================================================

    public function participants(AppraisalCycle $cycle)
    {
        if (!empty($cycle->teacher_ids)) {
            return DB::table('users')->whereIn('id', $cycle->teacher_ids)->orderBy('name')->get(['id', 'name']);
        }
        return DB::table('subjectteacher')->join('users', 'users.id', '=', 'subjectteacher.staffid')
            ->when($cycle->session_id, fn ($q) => $q->where('subjectteacher.sessionid', $cycle->session_id))
            ->when($cycle->term_id, fn ($q) => $q->where('subjectteacher.termid', $cycle->term_id))
            ->select('users.id', 'users.name')->distinct()->orderBy('users.name')->get();
    }

    protected function staff()
    {
        return DB::table('users')->whereIn('id', DB::table('subjectteacher')->select('staffid'))->orderBy('name')->get(['id', 'name']);
    }

    protected function partWeights(AppraisalCycle $cycle): array
    {
        $w = $cycle->weights ?? [];
        return ['metrics' => (float) ($w['metrics'] ?? AppraisalCycle::DEFAULT_WEIGHTS['metrics']), 'answers' => (float) ($w['answers'] ?? AppraisalCycle::DEFAULT_WEIGHTS['answers'])];
    }

    protected function validateCycle(Request $request): array
    {
        return $request->validate([
            'title'          => 'required|string|max:190',
            'session_id'     => 'nullable|integer|exists:schoolsession,id',
            'term_id'        => 'nullable|integer|exists:schoolterm,id',
            'opens_on'       => 'nullable|date',
            'closes_on'      => 'nullable|date|after_or_equal:opens_on',
            'instructions'   => 'nullable|string|max:5000',
            'weight_metrics' => 'nullable|numeric|min:0|max:100',
            'weight_answers' => 'nullable|numeric|min:0|max:100',
            'show_scorecard' => 'nullable|boolean',
            'teacher_ids'    => 'nullable|array',
            'teacher_ids.*'  => 'integer|exists:users,id',
            'questions'                => 'nullable|array',
            'questions.*.id'           => 'nullable|integer',
            'questions.*.section'      => 'nullable|string|max:120',
            'questions.*.question'     => 'required|string|max:2000',
            'questions.*.help'         => 'nullable|string|max:1000',
            'questions.*.type'         => 'required|in:' . implode(',', array_keys(AppraisalQuestion::TYPES)),
            'questions.*.options'      => 'nullable|string|max:1000',
            'questions.*.required'     => 'nullable|boolean',
            'questions.*.max_score'    => 'nullable|integer|min:0|max:100',
        ]);
    }

    protected function cycleFields(array $d): array
    {
        return [
            'title' => $d['title'], 'session_id' => $d['session_id'] ?? null, 'term_id' => $d['term_id'] ?? null,
            'opens_on' => $d['opens_on'] ?? null, 'closes_on' => $d['closes_on'] ?? null, 'instructions' => $d['instructions'] ?? null,
            'weights' => ['metrics' => (float) ($d['weight_metrics'] ?? 60), 'answers' => (float) ($d['weight_answers'] ?? 40)],
            'show_scorecard' => (bool) ($d['show_scorecard'] ?? true),
            'teacher_ids' => !empty($d['teacher_ids']) ? array_values(array_map('intval', $d['teacher_ids'])) : null,
        ];
    }

    /** Update/insert questions in order; delete removed ones unless they already have answers. */
    protected function syncQuestions(AppraisalCycle $cycle, array $questions): void
    {
        $keep = [];
        foreach (array_values($questions) as $i => $q) {
            $fields = [
                'section' => $q['section'] ?? null, 'question' => $q['question'], 'help' => $q['help'] ?? null, 'type' => $q['type'],
                'options' => ($q['type'] === 'choice' && !empty($q['options'])) ? array_values(array_filter(array_map('trim', explode("\n", $q['options'])))) : null,
                'required' => (bool) ($q['required'] ?? true), 'max_score' => (int) ($q['max_score'] ?? 5), 'position' => $i,
            ];
            $model = !empty($q['id']) ? $cycle->questions()->whereKey($q['id'])->first() : null;
            $model ? $model->update($fields) : $model = $cycle->questions()->create($fields);
            $keep[] = $model->id;
        }
        $answered = AppraisalAnswer::whereIn('question_id', $cycle->questions()->pluck('id'))->pluck('question_id')->unique();
        $cycle->questions()->whereNotIn('id', $keep)->whereNotIn('id', $answered)->delete();
    }
}
