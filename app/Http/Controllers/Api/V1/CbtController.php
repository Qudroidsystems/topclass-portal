<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Answer;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Result;
use App\Services\OfflineCbt\CbtMarker;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * CBT exams in the app, for the student's own account — the same exams,
 * window, single attempt and marking (CbtMarker) as the portal's CBT page.
 *
 * Differences that make it safe on a phone:
 *  - the correct answers are never sent to the device;
 *  - the server keeps the time (exam duration minus admin pauses, and never
 *    past the exam's end time), so changing the phone clock does nothing;
 *  - if the app closes mid-exam, the student can continue the same attempt
 *    while time remains.
 * Like the portal, the score is not shown to the student after submitting.
 */
class CbtController extends ApiController
{
    /** Seconds allowed after time is up for answers already on their way. */
    protected const GRACE = 90;

    public function index(Request $request, int $student)
    {
        if ($deny = $this->denySelf($request, $student, 'View cbt-exam')) return $deny;

        $period = $this->currentPeriod();
        $termId = (int) ($request->get('term_id') ?: $period['term_id']);
        $sessionId = (int) ($request->get('session_id') ?: $period['session_id']);

        $classId = DB::table('studentclass')->where('studentId', $student)
            ->where('sessionid', $sessionId)
            ->orderByRaw('CAST(termid AS UNSIGNED) = ? desc', [$termId])->orderByDesc('id')
            ->value('schoolclassid');

        $exams = collect();
        if ($classId) {
            $subjectIds = DB::table('student_subject_register_record as r')
                ->join('subjectclass as sc', 'sc.id', '=', 'r.subjectclassid')
                ->join('subjectteacher as st', 'st.id', '=', 'sc.subjectteacherid')
                ->where('r.studentId', $student)
                ->pluck('st.subjectid')->unique()->values()->all();

            if ($subjectIds) {
                $exams = Exam::where('schoolclass_id', $classId)->where('termid', $termId)->where('session', $sessionId)
                    ->whereIn('subject_id', $subjectIds)
                    ->with('subject:id,subject')->withCount('questions')
                    ->orderBy('start_time')->get();
            }
        }

        $uid = $request->user()->id;
        $attempts = ExamAttempt::where('student_id', $uid)->whereIn('exam_id', $exams->pluck('id'))->get()->keyBy('exam_id');
        $now = now();

        $rows = $exams->map(function ($e) use ($attempts, $now) {
            $a = $attempts[$e->id] ?? null;
            $start = $e->start_time ? Carbon::parse($e->start_time) : null;
            $end = $e->end_time ? Carbon::parse($e->end_time) : null;
            $open = $start && $end && $now->between($start, $end);

            if ($a && $a->status === 'completed') $status = 'completed';
            elseif ($a && $this->remaining($a, $e) > 0 && $open) $status = 'in_progress';
            elseif ($a) $status = 'completed'; // started and time ran out
            elseif ($open) $status = 'open';
            elseif ($start && $now->lt($start)) $status = 'upcoming';
            else $status = 'closed';

            return [
                'id'         => $e->id,
                'title'      => $e->title,
                'subject'    => $e->subject->subject ?? null,
                'description'=> $e->description ? trim(strip_tags($e->description)) : null,
                'duration'   => (int) $e->duration,
                'questions'  => (int) $e->questions_count,
                'start_time' => $start?->toIso8601String(),
                'end_time'   => $end?->toIso8601String(),
                'status'     => $status,
                'submitted_at' => $a && $a->end_time ? Carbon::parse($a->end_time)->toIso8601String() : null,
            ];
        });

        $order = ['in_progress' => 0, 'open' => 1, 'upcoming' => 2, 'completed' => 3, 'closed' => 4];
        return $this->ok([
            'term_id'    => $termId,
            'session_id' => $sessionId,
            'exams'      => $rows->sortBy(fn ($r) => [$order[$r['status']], $r['start_time']])->values(),
            'server_time'=> $now->toIso8601String(),
        ]);
    }

    /** Starts (or continues) the exam: questions without answers, and time left. */
    public function start(Request $request, int $student, int $exam)
    {
        if ($deny = $this->denySelf($request, $student, 'Take cbt-exam')) return $deny;
        $e = $this->examFor($student, $exam);
        if (!$e) return $this->fail('Exam not found.', 404, 'not_found');

        $now = now();
        if (!$e->start_time || !$e->end_time || !$now->between(Carbon::parse($e->start_time), Carbon::parse($e->end_time))) {
            return $this->fail('This exam is not open right now.', 422, 'closed');
        }

        $uid = $request->user()->id;
        $attempt = ExamAttempt::where('student_id', $uid)->where('exam_id', $e->id)->first();
        if ($attempt && ($attempt->status === 'completed' || $this->remaining($attempt, $e) <= 0)) {
            return $this->fail('You have already taken this exam.', 422, 'already_taken');
        }
        $resumed = (bool) $attempt;
        if (!$attempt) {
            $attempt = ExamAttempt::create(['student_id' => $uid, 'exam_id' => $e->id, 'start_time' => $now, 'status' => 'in_progress']);
        }

        $e->load(['questions.options' => fn ($q) => $q->select('id', 'question_id', 'option_text')]);

        return $this->ok([
            'attempt_id' => $attempt->id,
            'resumed'    => $resumed,
            'exam'       => [
                'id' => $e->id, 'title' => $e->title, 'subject' => $e->subject->subject ?? null,
                'duration' => (int) $e->duration, 'instructions' => $e->description ? trim(strip_tags($e->description)) : null,
                'total_marks' => (float) $e->questions->sum(fn ($q) => (float) ($q->marks ?? 1)),
            ],
            'remaining_seconds' => $this->remaining($attempt, $e),
            'paused'     => $attempt->isPaused(),
            'questions'  => $e->questions->values()->map(fn ($q, $i) => [
                'id'        => $q->id,
                'number'    => $i + 1,
                'type'      => $q->type === 'short_answer' ? 'short_answer' : 'choice',
                'text'      => $q->question_text,
                'image_url' => $q->image ? asset('storage/' . ltrim($q->image, '/')) : null,
                'marks'     => (float) ($q->marks ?? 1),
                'options'   => $q->type === 'short_answer' ? [] : $q->options->map(fn ($o) => ['id' => $o->id, 'text' => $o->option_text])->values(),
            ]),
        ]);
    }

    /** Polled during the exam: paused by the invigilator? time left? */
    public function status(Request $request, int $student, int $exam)
    {
        if ($deny = $this->denySelf($request, $student, 'Take cbt-exam')) return $deny;
        $e = Exam::find($exam);
        $a = $e ? ExamAttempt::where('student_id', $request->user()->id)->where('exam_id', $e->id)->first() : null;
        if (!$a) return $this->fail('No attempt found.', 404, 'not_found');

        return $this->ok([
            'status'            => $a->status,
            'paused'            => $a->isPaused(),
            'remaining_seconds' => $this->remaining($a, $e),
            'server_time'       => now()->toIso8601String(),
        ]);
    }

    public function submit(Request $request, int $student, int $exam)
    {
        if ($deny = $this->denySelf($request, $student, 'Submit cbt-exam')) return $deny;
        $data = $request->validate([
            'attempt_id'              => 'required|integer',
            'answers'                 => 'array',
            'answers.*.question_id'   => 'required|integer',
            'answers.*.option_id'     => 'nullable|integer',
            'answers.*.answer'        => 'nullable|string|max:1000',
        ]);

        $uid = $request->user()->id;
        $attempt = ExamAttempt::where('id', $data['attempt_id'])->where('student_id', $uid)->where('exam_id', $exam)->first();
        if (!$attempt) return $this->fail('Invalid attempt.', 403, 'forbidden');
        if ($attempt->status === 'completed') return $this->ok(['already' => true], 'Your exam was already submitted.');

        $e = Exam::with(['questions.options' => fn ($q) => $q->select('id', 'question_id', 'option_text', 'is_correct')])->find($exam);
        if (!$e) return $this->fail('Exam not found.', 404, 'not_found');

        // Allow a short grace after the window / timer for answers already sent.
        $endsAt = Carbon::parse($e->end_time)->addSeconds(self::GRACE);
        $timeUp = $this->remaining($attempt, $e) <= 0
            && Carbon::parse($attempt->start_time)->addSeconds((int) $e->duration * 60 + (int) $attempt->pause_duration + self::GRACE)->lt(now());
        if (now()->gt($endsAt) || $timeUp) {
            return $this->fail('Exam submission time has expired.', 422, 'expired');
        }

        // Every question is sent to the marker (unanswered as ''), the same as the portal page.
        $given = collect($data['answers'] ?? [])->keyBy(fn ($a) => (int) $a['question_id']);
        $answers = $e->questions->map(function ($q) use ($given) {
            $a = $given[$q->id] ?? null;
            $text = '';
            if ($a) {
                if (!empty($a['option_id'])) {
                    $text = (string) optional($q->options->firstWhere('id', (int) $a['option_id']))->option_text;
                } else {
                    $text = (string) ($a['answer'] ?? '');
                }
            }
            return ['question_id' => $q->id, 'answer' => trim($text)];
        })->values()->all();

        $marked = DB::transaction(function () use ($attempt, $e, $answers, $uid) {
            $attempt->refresh();
            if ($attempt->status === 'completed') return null;
            $attempt->update(['end_time' => now(), 'status' => 'completed']);

            $marked = CbtMarker::mark($e, $answers);
            foreach ($marked['rows'] as $row) {
                Answer::create(['user_id' => $uid, 'exam_id' => $e->id, 'question_id' => $row['question_id'],
                    'option_id' => $row['option_id'], 'short_answer' => $row['short_answer']]);
            }
            $result = ['score' => $marked['score'], 'total_marks' => $marked['total_marks']];
            foreach (['percentage' => $marked['total_marks'] > 0 ? $marked['score'] / $marked['total_marks'] * 100 : 0,
                      'attempted' => $marked['attempted'], 'total_questions' => $marked['total_questions']] as $col => $v) {
                if (Schema::hasColumn('results', $col)) $result[$col] = $v;
            }
            Result::unguarded(fn () => Result::updateOrCreate(['user_id' => $uid, 'exam_id' => $e->id], $result));
            if (Schema::hasColumn('exam_attempts', 'score')) $attempt->forceFill(['score' => $marked['score']])->save();
            return $marked;
        });

        if (!$marked) return $this->ok(['already' => true], 'Your exam was already submitted.');

        Log::info('CBT submitted from app', ['user' => $uid, 'exam' => $e->id, 'attempted' => $marked['attempted']]);

        return $this->ok([
            'attempted'       => $marked['attempted'],
            'total_questions' => $marked['total_questions'],
        ], 'Your exam has been submitted.');
    }

    // ── helpers ─────────────────────────────────────────────────────────

    protected function denySelf(Request $request, int $student, string $permission)
    {
        $u = $request->user();
        if ((int) ($u->student_id ?? 0) !== $student) {
            return $this->fail('CBT exams are taken from the student\'s own account.', 403, 'student_only');
        }
        try {
            if (!$u->can($permission)) return $this->fail('CBT is not enabled for your account.', 403, 'forbidden');
        } catch (\Throwable $e) {}
        return null;
    }

    /** An exam the student may sit: their class and a registered subject. */
    protected function examFor(int $student, int $examId): ?Exam
    {
        $e = Exam::with('subject:id,subject')->find($examId);
        if (!$e) return null;
        $inClass = DB::table('studentclass')->where('studentId', $student)->where('schoolclassid', $e->schoolclass_id)
            ->where('sessionid', $e->session)->exists();
        $registered = DB::table('student_subject_register_record as r')
            ->join('subjectclass as sc', 'sc.id', '=', 'r.subjectclassid')
            ->join('subjectteacher as st', 'st.id', '=', 'sc.subjectteacherid')
            ->where('r.studentId', $student)->where('st.subjectid', $e->subject_id)->exists();
        return $inClass && $registered ? $e : null;
    }

    /** Seconds left: duration minus time used (pauses excluded), never past the exam's end time. */
    protected function remaining(ExamAttempt $a, Exam $e): int
    {
        if (!$a->start_time) return 0;
        $paused = (int) $a->pause_duration;
        if ($a->isPaused() && $a->paused_at) $paused += (int) round(abs(now()->diffInSeconds($a->paused_at)));
        $used = (int) round(abs(now()->diffInSeconds($a->start_time))) - $paused;
        $left = (int) $e->duration * 60 - max(0, $used);
        if ($e->end_time) $left = min($left, (int) round(now()->diffInSeconds(Carbon::parse($e->end_time), false)));
        return max(0, $left);
    }
}
