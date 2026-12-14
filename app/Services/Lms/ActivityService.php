<?php
// app/Services/Lms/ActivityService.php

namespace App\Services\Lms;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Records learner activity and turns it into the student's learning hub:
 * streaks, points, badges, weekly goal, due-soon work, recent feedback,
 * holiday programme status and a class leaderboard.
 *
 * Logging never throws — a tracking problem must not break learning.
 */
class ActivityService
{
    public const POINTS = [
        'view_course'       => 2,    // once a day per course
        'complete_lesson'   => 10,
        'submit_assignment' => 15,   // +5 when on time
        'quiz_attempt'      => 5,    // +15 pass, +10 for 90%+
        'discussion'        => 3,
    ];
    public const STUDY_SECONDS_PER_POINT = 300;   // 1 point per 5 minutes of study
    public const MAX_BEAT_SECONDS = 90;           // ignore gaps longer than this between heartbeats
    public const DEFAULT_WEEKLY_MINUTES = 120;

    protected static ?bool $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('lms_activity');
    }

    /** Record one activity; returns points awarded. */
    public function log(int $studentId, string $type, ?int $courseId = null, ?int $lessonId = null, array $meta = [], ?int $points = null): int
    {
        if (!self::ready()) return 0;
        try {
            $today = now()->toDateString();
            if (in_array($type, ['view_course', 'view_lesson'], true)) {
                // one row per student/course(/lesson)/day for views
                $exists = DB::table('lms_activity')->where('student_id', $studentId)->where('type', $type)
                    ->where('course_id', $courseId)->where('lesson_id', $lessonId)->where('activity_date', $today)->exists();
                if ($exists) {
                    DB::table('lms_activity')->where('student_id', $studentId)->where('type', $type)
                        ->where('course_id', $courseId)->where('lesson_id', $lessonId)->where('activity_date', $today)
                        ->update(['updated_at' => now()]);
                    return 0;
                }
            }
            $points ??= self::POINTS[$type] ?? 0;
            if ($type === 'view_lesson') $points = 0;
            DB::table('lms_activity')->insert([
                'student_id' => $studentId, 'course_id' => $courseId, 'lesson_id' => $lessonId, 'type' => $type,
                'points' => $points, 'meta' => $meta ? json_encode($meta) : null, 'activity_date' => $today,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            return $points;
        } catch (\Throwable $e) {
            Log::warning('LMS activity log failed', ['e' => $e->getMessage()]);
            return 0;
        }
    }

    /**
     * Time on task. The lesson player calls this every ~30s while the tab is
     * visible and the learner is active (or a video is playing).
     */
    public function heartbeat(int $studentId, int $courseId, int $lessonId, int $seconds): array
    {
        $seconds = max(0, min(self::MAX_BEAT_SECONDS, $seconds));
        if (!self::ready() || $seconds === 0) return ['ok' => true, 'seconds' => 0];
        try {
            $today = now()->toDateString();
            $row = DB::table('lms_activity')->where('student_id', $studentId)->where('type', 'study')
                ->where('course_id', $courseId)->where('lesson_id', $lessonId)->where('activity_date', $today)->first();
            if ($row) {
                $total = $row->seconds + $seconds;
                DB::table('lms_activity')->where('id', $row->id)->update([
                    'seconds' => $total, 'points' => intdiv($total, self::STUDY_SECONDS_PER_POINT), 'updated_at' => now(),
                ]);
            } else {
                $total = $seconds;
                DB::table('lms_activity')->insert([
                    'student_id' => $studentId, 'course_id' => $courseId, 'lesson_id' => $lessonId, 'type' => 'study',
                    'seconds' => $seconds, 'points' => 0, 'activity_date' => $today, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            if (Schema::hasTable('lms_lesson_progress')) {
                $p = DB::table('lms_lesson_progress')->where('lesson_id', $lessonId)->where('student_id', $studentId)->first();
                if ($p) {
                    DB::table('lms_lesson_progress')->where('id', $p->id)->update(['seconds_spent' => $p->seconds_spent + $seconds, 'updated_at' => now()]);
                } else {
                    DB::table('lms_lesson_progress')->insert(['course_id' => $courseId, 'lesson_id' => $lessonId, 'student_id' => $studentId,
                        'completed' => 0, 'seconds_spent' => $seconds, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            return ['ok' => true, 'today_seconds' => $total];
        } catch (\Throwable $e) {
            Log::warning('LMS heartbeat failed', ['e' => $e->getMessage()]);
            return ['ok' => false];
        }
    }

    // =========================================================================
    // STUDENT HUB
    // =========================================================================

    public function hub(int $studentId, Collection $courses): array
    {
        $empty = ['ready' => false];
        if (!self::ready()) return $empty;

        $acts = DB::table('lms_activity')->where('student_id', $studentId)->get(['type', 'seconds', 'points', 'activity_date', 'course_id', 'meta', 'created_at']);
        $weekStart = now()->startOfWeek(Carbon::MONDAY)->toDateString();
        $week = $acts->where('activity_date', '>=', $weekStart);

        $holiday = $this->activeHoliday($courses);
        $goal = $holiday['weekly_minutes'] ?? self::DEFAULT_WEEKLY_MINUTES;
        $minutesWeek = (int) round($week->where('type', 'study')->sum('seconds') / 60);

        $days = $acts->pluck('activity_date')->map(fn ($d) => Carbon::parse($d)->toDateString())->unique()->sort()->values();
        [$streak, $best] = $this->streaks($days->all());

        $stats = [
            'points'        => (int) $acts->sum('points'),
            'points_week'   => (int) $week->sum('points'),
            'streak'        => $streak,
            'best_streak'   => $best,
            'minutes_week'  => $minutesWeek,
            'minutes_total' => (int) round($acts->where('type', 'study')->sum('seconds') / 60),
            'lessons_week'  => $week->where('type', 'complete_lesson')->count(),
            'lessons_total' => $acts->where('type', 'complete_lesson')->count(),
            'quizzes_total' => $acts->where('type', 'quiz_attempt')->count(),
            'active_days'   => $days->count(),
            'goal_minutes'  => $goal,
            'goal_pct'      => $goal > 0 ? min(100, round($minutesWeek / $goal * 100)) : 0,
            'week_days'     => collect(range(0, 6))->map(function ($i) use ($weekStart, $week) {
                $d = Carbon::parse($weekStart)->addDays($i);
                $mins = (int) round($week->where('activity_date', $d->toDateString())->where('type', 'study')->sum('seconds') / 60);
                $any = $week->where('activity_date', $d->toDateString())->isNotEmpty();
                return ['label' => $d->format('D'), 'minutes' => $mins, 'active' => $any, 'today' => $d->isToday(), 'future' => $d->isFuture()];
            })->all(),
        ];

        return [
            'ready'       => true,
            'stats'       => $stats,
            'badges'      => $this->badges($acts, $stats, $holiday),
            'due'         => $this->dueSoon($studentId, $courses),
            'feedback'    => $this->recentFeedback($studentId),
            'holiday'     => $holiday,
            'leaderboard' => $this->leaderboard($studentId),
        ];
    }

    /** [current streak, best streak] from a sorted list of active dates. */
    protected function streaks(array $dates): array
    {
        if (!$dates) return [0, 0];
        $best = 1; $run = 1;
        for ($i = 1; $i < count($dates); $i++) {
            $run = Carbon::parse($dates[$i - 1])->addDay()->toDateString() === $dates[$i] ? $run + 1 : 1;
            $best = max($best, $run);
        }
        $last = end($dates);
        $current = in_array($last, [now()->toDateString(), now()->subDay()->toDateString()], true) ? $run : 0;
        return [$current, $best];
    }

    protected function badges(Collection $acts, array $s, ?array $holiday): array
    {
        $quizBest = $acts->where('type', 'quiz_attempt')->map(fn ($a) => json_decode($a->meta ?? '{}', true)['percent'] ?? 0)->max() ?? 0;
        $early = $acts->filter(fn ($a) => (int) Carbon::parse($a->created_at)->format('H') < 7)->isNotEmpty();
        $holidayDays = 0;
        if ($holiday) {
            $holidayDays = $acts->filter(fn ($a) => $a->activity_date >= $holiday['from'] && $a->activity_date <= $holiday['until'])->pluck('activity_date')->unique()->count();
        }
        $all = [
            ['first-steps', 'First Steps', 'ri-footprint-line', 'Completed your first lesson', $s['lessons_total'] >= 1],
            ['streak-3', 'On a Roll', 'ri-fire-line', '3-day learning streak', $s['best_streak'] >= 3],
            ['streak-7', 'Week Warrior', 'ri-fire-fill', '7-day learning streak', $s['best_streak'] >= 7],
            ['streak-14', 'Unstoppable', 'ri-flashlight-fill', '14-day learning streak', $s['best_streak'] >= 14],
            ['lessons-10', 'Bookworm', 'ri-book-read-line', 'Completed 10 lessons', $s['lessons_total'] >= 10],
            ['lessons-50', 'Scholar', 'ri-graduation-cap-line', 'Completed 50 lessons', $s['lessons_total'] >= 50],
            ['hours-5', 'Deep Diver', 'ri-time-line', '5 hours of study', $s['minutes_total'] >= 300],
            ['quiz-ace', 'Quiz Ace', 'ri-medal-line', 'Scored 90%+ in a quiz', $quizBest >= 90],
            ['early-bird', 'Early Bird', 'ri-sun-line', 'Studied before 7 a.m.', $early],
            ['goal', 'Goal Getter', 'ri-focus-3-line', 'Hit this week\'s study goal', $s['goal_pct'] >= 100],
            ['holiday-hero', 'Holiday Hero', 'ri-sun-cloudy-line', 'Studied on 10+ days of the holiday', $holidayDays >= 10],
        ];
        return array_map(fn ($b) => ['key' => $b[0], 'name' => $b[1], 'icon' => $b[2], 'about' => $b[3], 'earned' => (bool) $b[4]], $all);
    }

    protected function dueSoon(int $studentId, Collection $courses): array
    {
        $ids = $courses->pluck('id')->all();
        if (!$ids) return [];
        $out = [];
        $horizon = now()->addDays(21);

        if (Schema::hasTable('lms_assignments')) {
            $done = DB::table('lms_assignment_submissions')->where('student_id', $studentId)->pluck('assignment_id')->all();
            foreach (DB::table('lms_assignments')->whereIn('course_id', $ids)->where('is_published', 1)->whereNotNull('due_at')
                ->where('due_at', '>=', now()->subDays(7))->where('due_at', '<=', $horizon)->get() as $a) {
                if (in_array($a->id, $done)) continue;
                $out[] = ['kind' => 'assignment', 'id' => (int) $a->id, 'title' => $a->title, 'course_id' => $a->course_id, 'course' => $courses->firstWhere('id', $a->course_id)->title ?? '',
                    'due' => $a->due_at, 'overdue' => Carbon::parse($a->due_at)->isPast(), 'url' => route('lms.learn.show', $a->course_id)];
            }
        }
        if (Schema::hasTable('lms_quizzes')) {
            $attempted = DB::table('lms_quiz_attempts')->where('student_id', $studentId)->pluck('quiz_id')->unique()->all();
            $hasUntil = Schema::hasColumn('lms_quizzes', 'available_until');
            foreach (DB::table('lms_quizzes')->whereIn('course_id', $ids)->where('is_published', 1)->get() as $q) {
                if (in_array($q->id, $attempted)) continue;
                $until = $hasUntil ? $q->available_until : null;
                if ($until && Carbon::parse($until)->isPast()) continue;
                if ($hasUntil && $q->available_from && Carbon::parse($q->available_from)->isFuture()) continue;
                $out[] = ['kind' => 'quiz', 'id' => (int) $q->id, 'title' => $q->title, 'course_id' => $q->course_id, 'course' => $courses->firstWhere('id', $q->course_id)->title ?? '',
                    'due' => $until, 'overdue' => false, 'url' => route('lms.learn.quiz', [$q->course_id, $q->id])];
            }
        }
        usort($out, fn ($a, $b) => strcmp($a['due'] ?? '9999', $b['due'] ?? '9999'));
        return array_slice($out, 0, 8);
    }

    protected function recentFeedback(int $studentId): array
    {
        $out = [];
        if (Schema::hasTable('lms_assignment_submissions')) {
            foreach (DB::table('lms_assignment_submissions as s')->join('lms_assignments as a', 'a.id', '=', 's.assignment_id')
                ->where('s.student_id', $studentId)->whereIn('s.status', ['graded', 'returned'])->orderByDesc('s.graded_at')->limit(5)
                ->get(['a.id', 'a.title', 'a.course_id', 'a.max_score', 's.score', 's.feedback', 's.graded_at']) as $r) {
                $out[] = ['kind' => 'assignment', 'id' => (int) $r->id, 'course_id' => (int) $r->course_id, 'title' => $r->title, 'score' => $r->score, 'max' => $r->max_score, 'percent' => $r->max_score > 0 ? round($r->score / $r->max_score * 100) : null,
                    'feedback' => $r->feedback, 'at' => $r->graded_at, 'url' => route('lms.learn.show', $r->course_id)];
            }
        }
        if (Schema::hasTable('lms_quiz_attempts')) {
            foreach (DB::table('lms_quiz_attempts as t')->join('lms_quizzes as q', 'q.id', '=', 't.quiz_id')->where('t.student_id', $studentId)
                ->orderByDesc('t.submitted_at')->limit(5)->get(['q.title', 'q.course_id', 't.id', 't.quiz_id', 't.percent', 't.passed', 't.submitted_at']) as $r) {
                $out[] = ['kind' => 'quiz', 'id' => (int) $r->quiz_id, 'attempt_id' => (int) $r->id, 'course_id' => (int) $r->course_id, 'title' => $r->title, 'score' => null, 'max' => null, 'percent' => $r->percent, 'passed' => (bool) $r->passed,
                    'feedback' => null, 'at' => $r->submitted_at, 'url' => route('lms.learn.quiz.result', [$r->course_id, $r->quiz_id, $r->id])];
            }
        }
        usort($out, fn ($a, $b) => strcmp((string) $b['at'], (string) $a['at']));
        return array_slice($out, 0, 6);
    }

    /** The holiday programme running now (or next) among the student's courses. */
    public function activeHoliday(Collection $courses): ?array
    {
        $today = now()->toDateString();
        $best = null;
        foreach ($courses as $c) {
            $s = is_array($c->settings ?? null) ? $c->settings : (json_decode($c->settings ?? '{}', true) ?: []);
            if (empty($s['holiday_programme']) || empty($s['holiday_from']) || empty($s['holiday_until'])) continue;
            if ($s['holiday_until'] < $today) continue;
            $cand = ['from' => $s['holiday_from'], 'until' => $s['holiday_until'], 'weekly_minutes' => (int) ($s['holiday_weekly_minutes'] ?? self::DEFAULT_WEEKLY_MINUTES),
                'running' => $s['holiday_from'] <= $today, 'days_left' => (int) round(abs(now()->startOfDay()->diffInDays(Carbon::parse($s['holiday_until'])->startOfDay()))),
                'starts_in' => $s['holiday_from'] > $today ? (int) round(abs(now()->startOfDay()->diffInDays(Carbon::parse($s['holiday_from'])->startOfDay()))) : 0, 'courses' => []];
            if (!$best || $cand['from'] < $best['from']) $best = $cand;
        }
        if ($best) {
            foreach ($courses as $c) {
                $s = is_array($c->settings ?? null) ? $c->settings : (json_decode($c->settings ?? '{}', true) ?: []);
                if (!empty($s['holiday_programme']) && ($s['holiday_until'] ?? '') >= $today) $best['courses'][] = ['id' => $c->id, 'title' => $c->title, 'progress' => (int) ($c->progress_percent ?? 0)];
            }
        }
        return $best;
    }

    /** Points this week among the student's current classmates. */
    protected function leaderboard(int $studentId): array
    {
        $cls = DB::table('studentclass')->where('studentId', $studentId)
            ->orderByRaw('CAST(sessionid AS UNSIGNED) desc, CAST(termid AS UNSIGNED) desc')->first(['schoolclassid', 'sessionid', 'termid']);
        if (!$cls) return [];
        $mates = DB::table('studentclass')->where('schoolclassid', $cls->schoolclassid)->where('sessionid', $cls->sessionid)->where('termid', $cls->termid)
            ->pluck('studentId')->map(fn ($v) => (int) $v)->unique()->all();
        $weekStart = now()->startOfWeek(Carbon::MONDAY)->toDateString();
        $pts = DB::table('lms_activity')->whereIn('student_id', $mates)->where('activity_date', '>=', $weekStart)
            ->groupBy('student_id')->selectRaw('student_id, SUM(points) p')->orderByDesc('p')->pluck('p', 'student_id');
        if ($pts->isEmpty()) return [];
        $names = DB::table('studentRegistration')->whereIn('id', $pts->keys())->get(['id', 'firstname', 'lastname'])->keyBy('id');
        $rank = 0; $rows = [];
        foreach ($pts as $sid => $p) {
            $rank++;
            $n = $names[$sid] ?? null;
            $rows[] = ['rank' => $rank, 'me' => (int) $sid === $studentId, 'points' => (int) $p,
                // first name + initial only, for privacy among classmates
                'name' => $n ? ucfirst(strtolower($n->firstname)) . ' ' . strtoupper(substr($n->lastname, 0, 1)) . '.' : 'Student'];
        }
        $mine = collect($rows)->firstWhere('me', true);
        $top = array_slice($rows, 0, 5);
        if ($mine && $mine['rank'] > 5) $top[] = $mine;
        return ['rows' => $top, 'my_rank' => $mine['rank'] ?? null, 'of' => count($mates)];
    }
}
