<?php

namespace App\Http\Controllers\Api\V1\Staff;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\TeacherPerformanceController;
use App\Models\Appraisal\Appraisal;
use App\Models\Appraisal\AppraisalAnswer;
use App\Models\Appraisal\AppraisalCycle;
use App\Services\Analysis\TeacherPerformanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * "My Appraisal" in the app — the same rules as the web page
 * (MyAppraisalController): the teacher's own scorecard, the appraisal
 * forms open to them, answering with evidence files, submitting, reading
 * the review and acknowledging it. Permission: View my-appraisal.
 */
class AppraisalController extends ApiController
{
    public function __construct(protected TeacherPerformanceService $performance) {}

    /** GET staff/appraisal — appraisal forms + own scorecard for the term. */
    public function index(Request $request)
    {
        if ($deny = $this->deny($request)) return $deny;
        $me = (int) $request->user()->id;

        $cycles = $this->cycles($me);
        $mine = Appraisal::where('teacher_id', $me)->get()->keyBy('cycle_id');

        [$termId, $sessionId] = TeacherPerformanceController::currentPeriod($request);
        $scorecard = null;
        if ($cycles->isEmpty() || $cycles->first()->show_scorecard) {
            try {
                $scorecard = $this->scorecard($me, $termId, $sessionId);
            } catch (\Throwable $e) {
                $scorecard = null;
            }
        }

        return $this->ok([
            'cycles'    => $cycles->map(fn ($c) => $this->cycleRow($c, $mine->get($c->id)))->values(),
            'scorecard' => $scorecard,
        ], null, 200, [
            'term_id'    => $termId,
            'session_id' => $sessionId,
            'terms'      => DB::table('schoolterm')->orderBy('id')->get(['id', 'term']),
            'sessions'   => DB::table('schoolsession')->orderByDesc('id')->get(['id', 'session']),
        ]);
    }

    /** GET staff/appraisal/{cycle} — the form, with saved answers and any review. */
    public function show(Request $request, int $cycle)
    {
        if ($deny = $this->deny($request)) return $deny;
        $me = (int) $request->user()->id;
        $c = AppraisalCycle::find($cycle);
        if (!$c || !$c->includesTeacher($me) || !in_array($c->status, ['open', 'closed'], true)) {
            return $this->fail('This appraisal is not available to you.', 404, 'not_found');
        }

        $appraisal = Appraisal::where('cycle_id', $c->id)->where('teacher_id', $me)->first();
        if (!$appraisal) {
            if (!$c->isOpen()) return $this->fail('This appraisal is not open.', 403, 'closed');
            $appraisal = Appraisal::create(['cycle_id' => $c->id, 'teacher_id' => $me, 'status' => 'draft']);
        }

        return $this->ok($this->form($c, $appraisal));
    }

    /**
     * POST staff/appraisal/{cycle} (multipart) — action=draft|submit,
     * answers[qid], ratings[qid], files[qid]. Only the questions sent are
     * changed, so a partial save never wipes other answers.
     */
    public function save(Request $request, int $cycle)
    {
        if ($deny = $this->deny($request)) return $deny;
        $me = (int) $request->user()->id;
        $c = AppraisalCycle::find($cycle);
        $appraisal = $c ? Appraisal::where('cycle_id', $c->id)->where('teacher_id', $me)->first() : null;
        if (!$appraisal) return $this->fail('Open this appraisal first.', 404, 'not_found');
        if (!$appraisal->canEdit()) return $this->fail('This appraisal can no longer be edited.', 422, 'locked');

        $request->validate([
            'action'    => 'required|in:draft,submit',
            'answers'   => 'nullable|array',
            'answers.*' => 'nullable|string|max:20000',
            'ratings'   => 'nullable|array',
            'ratings.*' => 'nullable|integer|min:1|max:5',
            'files'     => 'nullable|array',
            'files.*'   => 'nullable|file|max:10240|mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx,ppt,pptx',
        ]);

        $c->load('questions');
        $answers = (array) $request->input('answers', []);
        $ratings = (array) $request->input('ratings', []);

        DB::transaction(function () use ($request, $appraisal, $c, $answers, $ratings) {
            foreach ($c->questions as $q) {
                $sent = array_key_exists($q->id, $answers) || array_key_exists($q->id, $ratings) || $request->hasFile("files.{$q->id}");
                if (!$sent) continue;
                $a = AppraisalAnswer::firstOrNew(['appraisal_id' => $appraisal->id, 'question_id' => $q->id]);
                if (array_key_exists($q->id, $answers)) $a->answer = $answers[$q->id];
                if ($q->type === 'rating' && array_key_exists($q->id, $ratings)) $a->self_rating = $ratings[$q->id] ?: null;
                if ($file = $request->file("files.{$q->id}")) {
                    if ($a->file_path) Storage::disk('local')->delete($a->file_path);
                    $a->file_path = $file->store("appraisals/{$appraisal->id}", 'local');
                    $a->file_name = $file->getClientOriginalName();
                }
                $a->save();
            }
        });

        if ($request->action === 'submit') {
            $saved = $appraisal->answers()->get()->keyBy('question_id');
            $missing = $c->questions->filter(function ($q) use ($saved) {
                if (!$q->required) return false;
                $a = $saved->get($q->id);
                if (!$a) return true;
                return $q->type === 'rating' ? !$a->self_rating : trim((string) $a->answer) === '' && !$a->file_path;
            });
            if ($missing->isNotEmpty()) {
                return $this->fail('Answer every required question before submitting (' . $missing->count() . ' left). Your answers were saved.', 422, 'incomplete',
                    ['missing' => $missing->pluck('id')->values()->all()]);
            }
            $appraisal->update(['status' => 'submitted', 'submitted_at' => now()]);
            return $this->ok($this->form($c, $appraisal->fresh()), 'Appraisal submitted. You will be notified when it has been reviewed.');
        }

        return $this->ok($this->form($c, $appraisal->fresh()), 'Draft saved.');
    }

    /** POST staff/appraisal/reviews/{appraisal}/acknowledge { teacher_comment? } */
    public function acknowledge(Request $request, int $appraisal)
    {
        if ($deny = $this->deny($request)) return $deny;
        $a = Appraisal::find($appraisal);
        if (!$a || (int) $a->teacher_id !== (int) $request->user()->id) return $this->fail('Appraisal not found.', 404, 'not_found');
        if ($a->status !== 'reviewed') return $this->fail('Only a reviewed appraisal can be acknowledged.', 422, 'not_reviewed');
        $data = $request->validate(['teacher_comment' => 'nullable|string|max:5000']);
        $a->update(['status' => 'acknowledged', 'acknowledged_at' => now(), 'teacher_comment' => $data['teacher_comment'] ?? null]);
        return $this->ok($this->form($a->cycle, $a->fresh()), 'Thank you — your appraisal is complete.');
    }

    /** GET staff/appraisal/evidence/{answer} — download your own evidence file. */
    public function evidence(Request $request, int $answer)
    {
        if ($deny = $this->deny($request)) return $deny;
        $a = AppraisalAnswer::find($answer);
        $owner = $a ? Appraisal::where('id', $a->appraisal_id)->value('teacher_id') : null;
        if (!$a || (int) $owner !== (int) $request->user()->id) return $this->fail('File not found.', 404, 'not_found');
        if (!$a->file_path || !Storage::disk('local')->exists($a->file_path)) return $this->fail('File not found.', 404, 'not_found');
        return Storage::disk('local')->download($a->file_path, $a->file_name ?: basename($a->file_path));
    }

    // ── helpers ─────────────────────────────────────────────────────────

    protected function deny(Request $request)
    {
        $u = $request->user();
        $ok = false;
        try { $ok = $u->can('View my-appraisal'); } catch (\Throwable $e) { $ok = false; }
        if (!Schema::hasTable('appraisal_cycles')) return $this->fail('Appraisals are not set up on this portal.', 404, 'not_available');
        return $ok ? null : $this->fail('You do not have access to appraisals.', 403, 'forbidden');
    }

    /** The same list as the web page. */
    protected function cycles(int $me)
    {
        return AppraisalCycle::whereIn('status', ['open', 'closed'])->orderByDesc('id')->get()
            ->filter(fn ($c) => $c->includesTeacher($me) && ($c->status === 'open' || Appraisal::where('cycle_id', $c->id)->where('teacher_id', $me)->exists()))
            ->filter(fn ($c) => !empty($c->teacher_ids) || DB::table('subjectteacher')->where('staffid', $me)
                ->when($c->session_id, fn ($q) => $q->where('sessionid', $c->session_id))
                ->when($c->term_id, fn ($q) => $q->where('termid', $c->term_id))
                ->exists())
            ->values();
    }

    protected function cycleRow(AppraisalCycle $c, ?Appraisal $a): array
    {
        return [
            'id'         => (int) $c->id,
            'title'      => $c->title,
            'term'       => $c->term_id ? DB::table('schoolterm')->where('id', $c->term_id)->value('term') : null,
            'session'    => $c->session_id ? DB::table('schoolsession')->where('id', $c->session_id)->value('session') : null,
            'open'       => $c->isOpen(),
            'opens_on'   => optional($c->opens_on)->toDateString(),
            'closes_on'  => optional($c->closes_on)->toDateString(),
            'status'     => $a->status ?? 'not_started',
            'status_label' => $a ? (Appraisal::STATUSES[$a->status] ?? $a->status) : 'Not started',
            'final_score'  => $a && in_array($a->status, ['reviewed', 'acknowledged'], true) ? $this->num($a->final_score, 1) : null,
            'rating'       => $a && in_array($a->status, ['reviewed', 'acknowledged'], true) ? $a->rating : null,
            'questions'    => DB::table('appraisal_questions')->where('cycle_id', $c->id)->count(),
            'answered'     => $a ? DB::table('appraisal_answers')->where('appraisal_id', $a->id)
                ->where(fn ($q) => $q->whereNotNull('self_rating')->orWhereNotNull('file_path')->orWhere('answer', '<>', ''))->count() : 0,
        ];
    }

    protected function form(AppraisalCycle $c, Appraisal $a): array
    {
        $c->loadMissing('questions');
        $answers = $a->answers()->get()->keyBy('question_id');
        $reviewed = in_array($a->status, ['reviewed', 'acknowledged'], true);

        return [
            'cycle' => $this->cycleRow($c, $a) + ['instructions' => $c->instructions],
            'appraisal' => [
                'id'             => (int) $a->id,
                'status'         => $a->status,
                'status_label'   => Appraisal::STATUSES[$a->status] ?? $a->status,
                'editable'       => $a->canEdit(),
                'submitted_at'   => optional($a->submitted_at)->toIso8601String(),
                'return_reason'  => $a->status === 'returned' ? $a->return_reason : null,
                'review'         => $reviewed ? [
                    'reviewed_at'      => optional($a->reviewed_at)->toIso8601String(),
                    'reviewer'         => $a->reviewer_id ? DB::table('users')->where('id', $a->reviewer_id)->value('name') : null,
                    'final_score'      => $this->num($a->final_score, 1),
                    'rating'           => $a->rating ?: Appraisal::ratingFor($a->final_score),
                    'metrics_score'    => $this->num($a->metrics_score, 1),
                    'answers_score'    => $this->num($a->answers_score, 1),
                    'comment'          => $a->reviewer_comment,
                    'goals'            => array_values(array_filter((array) ($a->goals ?? []), fn ($g) => !empty($g['goal']))),
                    'teacher_comment'  => $a->teacher_comment,
                    'acknowledged_at'  => optional($a->acknowledged_at)->toIso8601String(),
                ] : null,
            ],
            'questions' => $c->questions->map(function ($q) use ($answers, $reviewed) {
                $ans = $answers->get($q->id);
                return [
                    'id'        => (int) $q->id,
                    'section'   => $q->section ?: 'General',
                    'question'  => $q->question,
                    'help'      => $q->help,
                    'type'      => $q->type,
                    'options'   => array_values((array) ($q->options ?? [])),
                    'required'  => (bool) $q->required,
                    'max_score' => (int) $q->max_score,
                    'answer'    => $ans?->answer,
                    'rating'    => $ans?->self_rating ? (int) $ans->self_rating : null,
                    'file'      => $ans && $ans->file_path ? ['answer_id' => (int) $ans->id, 'name' => $ans->file_name ?: basename($ans->file_path)] : null,
                    'reviewer_score' => $reviewed && $q->max_score > 0 ? $this->num($ans?->reviewer_score ?? 0, 1) : null,
                    'reviewer_note'  => $reviewed ? $ans?->reviewer_note : null,
                ];
            })->values(),
        ];
    }

    /** Own scorecard, trimmed for a phone; private observations hidden. */
    protected function scorecard(int $me, int $termId, int $sessionId): ?array
    {
        $card = $this->performance->scorecard($me, $termId, $sessionId);
        if (!$card) return null;

        $observations = [];
        $metrics = [];
        foreach ($card['metrics'] as $m) {
            if ($m['key'] === 'lesson_quality' && !empty($m['records'])) {
                $shared = DB::table('teacher_observations')->whereIn('id', collect($m['records'])->pluck('id'))->where('shared_with_teacher', 1)->pluck('id')->all();
                foreach ($m['records'] as $r) {
                    if (!in_array($r['id'], $shared)) continue;
                    $observations[] = [
                        'date' => $r['date'], 'observer' => $r['observer'] ?? null, 'overall' => $r['overall'],
                        'class' => $r['class'], 'subject' => $r['subject'], 'topic' => $r['topic'],
                        'strengths' => $r['strengths'], 'improvements' => $r['improvements'], 'comments' => $r['comments'],
                    ];
                }
            }
            $metrics[] = [
                'key'    => $m['key'],
                'label'  => $m['label'],
                'about'  => $m['about'] ?? null,
                'weight' => (int) ($m['weight'] ?? 0),
                'score'  => $m['score'],
                'value'  => $m['value'] ?? null,
            ];
        }

        return [
            'term'       => $card['term'] ?? null,
            'session'    => $card['session'] ?? null,
            'composite'  => $card['composite'] ?? null,
            'rating'     => $card['rating'] ?? null,
            'rank'       => $card['rank'] ?? null,
            'of'         => $card['of'] ?? null,
            'school_avg' => $card['school_avg'] ?? null,
            'metrics'    => $metrics,
            'strengths'  => $card['strengths'] ?? [],
            'concerns'   => $card['concerns'] ?? [],
            'history'    => array_values($card['history'] ?? []),
            'observations' => $observations,
        ];
    }
}
