<?php
// app/Http/Controllers/MyAppraisalController.php

namespace App\Http\Controllers;

use App\Models\Appraisal\Appraisal;
use App\Models\Appraisal\AppraisalAnswer;
use App\Models\Appraisal\AppraisalCycle;
use App\Services\Analysis\TeacherPerformanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Teacher side of appraisals: see own scorecard, answer the admin's
 * questions (with evidence) to explain their work, read the review and
 * acknowledge it.  Permission: View my-appraisal
 */
class MyAppraisalController extends Controller
{
    public function __construct(protected TeacherPerformanceService $performance)
    {
        $this->middleware('permission:View my-appraisal');
    }

    public function index(Request $request)
    {
        $pagetitle = 'My Appraisal';
        $me = Auth::id();

        $cycles = AppraisalCycle::whereIn('status', ['open', 'closed'])->orderByDesc('id')->get()
            ->filter(fn ($c) => $c->includesTeacher($me) && ($c->status === 'open' || Appraisal::where('cycle_id', $c->id)->where('teacher_id', $me)->exists()))
            ->filter(fn ($c) => !empty($c->teacher_ids) || $this->isAssigned($me, $c))
            ->values();
        $mine = Appraisal::where('teacher_id', $me)->get()->keyBy('cycle_id');

        // Own scorecard for the current term, if the latest open cycle allows it (or there is no cycle yet)
        [$termId, $sessionId] = TeacherPerformanceController::currentPeriod($request);
        $showCard = $cycles->isEmpty() || $cycles->first()->show_scorecard;
        $scorecard = null;
        if ($showCard) {
            try { $scorecard = $this->performance->scorecard($me, $termId, $sessionId); } catch (\Throwable $e) { $scorecard = null; }
            if ($scorecard) {
                // Observations not marked "shared" stay private to management
                foreach ($scorecard['metrics'] as &$m) {
                    if ($m['key'] === 'lesson_quality' && !empty($m['records'])) {
                        $shared = DB::table('teacher_observations')->whereIn('id', collect($m['records'])->pluck('id'))->where('shared_with_teacher', 1)->pluck('id')->all();
                        $m['records'] = array_values(array_filter($m['records'], fn ($r) => in_array($r['id'], $shared)));
                    }
                }
                unset($m);
            }
        }

        return view('my-appraisal.index', compact('pagetitle', 'cycles', 'mine', 'scorecard'));
    }

    public function edit(AppraisalCycle $cycle)
    {
        $me = Auth::id();
        abort_unless($cycle->includesTeacher($me), 403);
        $appraisal = Appraisal::where('cycle_id', $cycle->id)->where('teacher_id', $me)->first();
        if (!$appraisal) {
            abort_unless($cycle->isOpen(), 403, 'This appraisal is not open.');
            $appraisal = Appraisal::create(['cycle_id' => $cycle->id, 'teacher_id' => $me, 'status' => 'draft']);
        }
        $cycle->load('questions');
        $answers = $appraisal->answers()->get()->keyBy('question_id');
        $pagetitle = $cycle->title;
        $editable = $appraisal->canEdit();

        return view('my-appraisal.form', compact('pagetitle', 'cycle', 'appraisal', 'answers', 'editable'));
    }

    public function save(Request $request, AppraisalCycle $cycle)
    {
        $me = Auth::id();
        $appraisal = Appraisal::where('cycle_id', $cycle->id)->where('teacher_id', $me)->firstOrFail();
        if (!$appraisal->canEdit()) {
            return back()->with('error', 'This appraisal can no longer be edited.');
        }
        $cycle->load('questions');

        $request->validate([
            'action'     => 'required|in:draft,submit',
            'answers'    => 'nullable|array',
            'answers.*'  => 'nullable|string|max:20000',
            'ratings'    => 'nullable|array',
            'ratings.*'  => 'nullable|integer|min:1|max:5',
            'files'      => 'nullable|array',
            'files.*'    => 'nullable|file|max:10240|mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx,ppt,pptx',
        ]);

        DB::transaction(function () use ($request, $appraisal, $cycle) {
            foreach ($cycle->questions as $q) {
                $a = AppraisalAnswer::firstOrNew(['appraisal_id' => $appraisal->id, 'question_id' => $q->id]);
                $a->answer = $request->input("answers.{$q->id}");
                $a->self_rating = $q->type === 'rating' ? $request->input("ratings.{$q->id}") : null;
                if ($file = $request->file("files.{$q->id}")) {
                    if ($a->file_path) Storage::disk('local')->delete($a->file_path);
                    $a->file_path = $file->store("appraisals/{$appraisal->id}", 'local');
                    $a->file_name = $file->getClientOriginalName();
                }
                $a->save();
            }
        });

        if ($request->action === 'submit') {
            $answers = $appraisal->answers()->get()->keyBy('question_id');
            $missing = $cycle->questions->filter(function ($q) use ($answers) {
                if (!$q->required) return false;
                $a = $answers->get($q->id);
                if (!$a) return true;
                return $q->type === 'rating' ? !$a->self_rating : trim((string) $a->answer) === '' && !$a->file_path;
            });
            if ($missing->isNotEmpty()) {
                return redirect()->route('my-appraisal.edit', $cycle)->with('error', 'Answer every required question before submitting (' . $missing->count() . ' left). Your answers were saved.');
            }
            $appraisal->update(['status' => 'submitted', 'submitted_at' => now()]);
            return redirect()->route('my-appraisal.index')->with('success', 'Appraisal submitted. You will be notified when it has been reviewed.');
        }

        return redirect()->route('my-appraisal.edit', $cycle)->with('success', 'Draft saved.');
    }

    public function acknowledge(Request $request, Appraisal $appraisal)
    {
        abort_unless((int) $appraisal->teacher_id === Auth::id(), 403);
        abort_unless($appraisal->status === 'reviewed', 422);
        $data = $request->validate(['teacher_comment' => 'nullable|string|max:5000']);
        $appraisal->update(['status' => 'acknowledged', 'acknowledged_at' => now(), 'teacher_comment' => $data['teacher_comment'] ?? null]);
        return redirect()->route('my-appraisal.edit', $appraisal->cycle_id)->with('success', 'Thank you — your appraisal is complete.');
    }

    protected function isAssigned(int $userId, AppraisalCycle $c): bool
    {
        return DB::table('subjectteacher')->where('staffid', $userId)
            ->when($c->session_id, fn ($q) => $q->where('sessionid', $c->session_id))
            ->when($c->term_id, fn ($q) => $q->where('termid', $c->term_id))
            ->exists();
    }
}
