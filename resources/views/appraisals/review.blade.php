{{-- resources/views/appraisals/review.blade.php --}}
@extends('layouts.master')

@section('content')
<div class="main-content">
@include('teacher-performance.partials.styles')
@php
    $statusLabels = \App\Models\Appraisal\Appraisal::STATUSES;
    $locked = $appraisal->status === 'acknowledged';
    $metricsDefault = $appraisal->metrics_score ?? ($scorecard['composite'] ?? null);
    $goals = $appraisal->goals ?: [['goal' => '', 'due' => '']];
    $hue = fn ($s) => $s === null ? '#94a0b8' : 'hsl(' . max(0, min(130, ($s - 30) / 60 * 130)) . ',70%,32%)';
@endphp
<div class="page-content">
<div class="container-fluid tp">

    <div class="tp-hero violet">
        <a href="{{ route('appraisals.show', $cycle) }}" style="color:#fff;opacity:.8;font-size:13px"><i class="ri-arrow-left-line"></i> {{ $cycle->title }}</a>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mt-1">
            <div class="d-flex gap-3 align-items-center">
                <div class="tp-av xl" style="background:rgba(255,255,255,.18)">{{ strtoupper(substr(preg_replace('/^(mrs?|miss|ms|dr)\.?\s+/i', '', $appraisal->teacher->name ?? '?'), 0, 1)) }}</div>
                <div><h1 class="mb-1">{{ $appraisal->teacher->name ?? 'Teacher' }}</h1>
                    <p><span class="tp-badge s-{{ $appraisal->status }}">{{ $statusLabels[$appraisal->status] ?? $appraisal->status }}</span>
                    @if($appraisal->submitted_at) · submitted {{ $appraisal->submitted_at->format('j M Y, g:ia') }} @endif</p></div>
            </div>
            @if($appraisal->final_score !== null)
                <div class="text-end"><div class="syne" style="font-size:40px;font-weight:800;line-height:1">{{ $appraisal->final_score }}</div><div>{{ $appraisal->rating }}</div></div>
            @endif
        </div>
    </div>

    @foreach(['success' => 'success', 'error' => 'danger'] as $k => $cls)
        @if(session($k))<div class="alert alert-{{ $cls }} rounded-3">{{ session($k) }}</div>@endif
    @endforeach
    @if($errors->any())<div class="alert alert-danger rounded-3">{{ $errors->first() }}</div>@endif

    @if($appraisal->status === 'acknowledged')
        <div class="tp-card" style="border-left:4px solid var(--green)"><h5><i class="ri-checkbox-circle-line" style="color:var(--green)"></i>Acknowledged by the teacher {{ optional($appraisal->acknowledged_at)->format('j M Y') }}</h5>
            @if($appraisal->teacher_comment)<div class="tp-quote">{{ $appraisal->teacher_comment }}</div>@endif</div>
    @endif

    <form method="POST" action="{{ route('appraisals.review.save', $appraisal) }}" id="rvForm">
        @csrf
        <div class="row g-3">
            <div class="col-xl-8">
                @php $section = null; @endphp
                @foreach($cycle->questions as $i => $q)
                    @php $a = $answers->get($q->id); @endphp
                    @if($q->section !== $section)
                        @php $section = $q->section; @endphp
                        <h6 class="syne mt-3 mb-2" style="font-weight:700">{{ $section ?: 'General' }}</h6>
                    @endif
                    <div class="tp-q rv" style="--i:{{ min($i, 15) }}">
                        <div class="d-flex justify-content-between gap-3">
                            <div style="font-weight:600">{{ $i + 1 }}. {{ $q->question }} @if($q->required)<span class="text-danger">*</span>@endif</div>
                            @if($q->max_score > 0)
                                <div class="d-flex align-items-center gap-1 flex-none" style="white-space:nowrap">
                                    <input type="number" step="0.5" min="0" max="{{ $q->max_score }}" name="scores[{{ $q->id }}]" value="{{ $a?->reviewer_score }}" class="form-control form-control-sm rv-score"
                                           data-max="{{ $q->max_score }}" style="width:76px" @disabled($locked)> <span class="text-muted">/ {{ $q->max_score }}</span>
                                </div>
                            @endif
                        </div>
                        @if($q->help)<div class="text-muted" style="font-size:12.5px">{{ $q->help }}</div>@endif
                        <div class="mt-2">
                            @if(!$a || (trim((string) $a->answer) === '' && !$a->self_rating && !$a->file_path))
                                <div class="text-muted fst-italic">No answer given.</div>
                            @else
                                @if($q->type === 'rating' && $a->self_rating)<div class="mb-1">Self-rating: <b>{{ $a->self_rating }}/5</b> {{ str_repeat('★', $a->self_rating) }}</div>@endif
                                @if(trim((string) $a->answer) !== '')<div class="tp-quote">{{ $a->answer }}</div>@endif
                                @if($a->file_path)<a class="tp-btn mt-2" href="{{ route('appraisals.evidence', $a) }}"><i class="ri-attachment-2"></i> {{ $a->file_name ?: 'Evidence' }}</a>@endif
                            @endif
                        </div>
                        <input class="form-control form-control-sm mt-2" name="notes[{{ $q->id }}]" value="{{ $a?->reviewer_note }}" placeholder="Note to the teacher about this answer (optional)" @disabled($locked)>
                    </div>
                @endforeach
            </div>

            <div class="col-xl-4">
                <div style="position:sticky;top:80px">
                @if($scorecard)
                    <div class="tp-card">
                        <h5><i class="ri-bar-chart-2-line"></i>Performance data <small>{{ $scorecard['term'] }} {{ $scorecard['session'] }}</small></h5>
                        <div class="d-flex align-items-baseline gap-2 mb-2"><span class="syne" style="font-size:30px;font-weight:800">{{ $scorecard['composite'] ?? '—' }}</span>
                            <span class="text-muted">composite{{ $scorecard['rank'] ? ' · ' . $scorecard['rank'] . ' of ' . $scorecard['of'] : '' }}</span></div>
                        @foreach($scorecard['metrics'] as $m)
                            <div class="mb-2"><div class="d-flex justify-content-between" style="font-size:12.5px"><span>{{ $m['label'] }}</span><b style="color:{{ $hue($m['score']) }}">{{ $m['score'] ?? '—' }}</b></div>
                                <div class="tp-bar" style="height:6px"><span style="width:{{ $m['score'] ?? 0 }}%;background:{{ $hue($m['score']) }}"></span></div>
                                <div class="text-muted" style="font-size:11.5px">{{ $m['value'] ?? 'No data' }}</div></div>
                        @endforeach
                        @can('View teacher-performance')<a class="small" href="{{ route('teacher-performance.index', ['termid' => $cycle->term_id, 'sessionid' => $cycle->session_id, 'teacher' => $appraisal->teacher_id]) }}">Full scorecard →</a>@endcan
                    </div>
                @endif

                <div class="tp-card">
                    <h5><i class="ri-calculator-line"></i>Final score</h5>
                    <label class="form-label" style="font-size:13px">Performance score (0–100) <span class="text-muted">· from the scorecard; adjust if needed</span></label>
                    <input type="number" step="0.1" min="0" max="100" class="form-control mb-2" name="metrics_score" id="rvMetrics" value="{{ $metricsDefault }}" @disabled($locked)>
                    <div class="d-flex justify-content-between" style="font-size:13px"><span>Answers ({{ $weights['answers'] }}%)</span><b id="rvAnswers">—</b></div>
                    <div class="d-flex justify-content-between" style="font-size:13px"><span>Performance ({{ $weights['metrics'] }}%)</span><b id="rvPerf">—</b></div>
                    <hr class="my-2">
                    <div class="d-flex justify-content-between align-items-baseline"><span>Final</span><span><b class="syne" style="font-size:26px" id="rvFinal">—</b> <span id="rvRating" class="tp-badge"></span></span></div>
                </div>

                <div class="tp-card">
                    <h5><i class="ri-chat-quote-line"></i>Overall comment</h5>
                    <textarea class="form-control mb-3" rows="4" name="reviewer_comment" placeholder="Summary of strengths, concerns and expectations" @disabled($locked)>{{ $appraisal->reviewer_comment }}</textarea>
                    <h5><i class="ri-flag-2-line"></i>Goals for next period</h5>
                    <div id="rvGoals">
                        @foreach($goals as $gi => $g)
                            <div class="d-flex gap-2 mb-2 rv-goal"><input class="form-control form-control-sm" name="goals[{{ $gi }}][goal]" value="{{ $g['goal'] ?? '' }}" placeholder="Goal" @disabled($locked)>
                                <input class="form-control form-control-sm" style="max-width:120px" name="goals[{{ $gi }}][due]" value="{{ $g['due'] ?? '' }}" placeholder="By when" @disabled($locked)></div>
                        @endforeach
                    </div>
                    @unless($locked)<button type="button" class="tp-btn" id="rvAddGoal" style="font-size:12.5px"><i class="ri-add-line"></i> Add goal</button>@endunless
                </div>

                @unless($locked)
                <div class="tp-card">
                    @if($appraisal->status === 'returned' && $appraisal->return_reason)
                        <div class="alert alert-warning py-2" style="font-size:13px">Returned: {{ $appraisal->return_reason }}</div>
                    @endif
                    <div class="d-grid gap-2">
                        <button class="tp-btn primary justify-content-center" name="action" value="finalise" onclick="return confirm('Finalise this appraisal? The teacher will see the result.')"><i class="ri-check-double-line"></i> Finalise & send to teacher</button>
                        <button class="tp-btn justify-content-center" name="action" value="save"><i class="ri-save-line"></i> Save review draft</button>
                        <button class="tp-btn justify-content-center" type="button" data-bs-toggle="collapse" data-bs-target="#rvReturn"><i class="ri-arrow-go-back-line"></i> Return for more detail</button>
                    </div>
                    <div class="collapse mt-2" id="rvReturn">
                        <textarea class="form-control mb-2" rows="2" name="return_reason" placeholder="What should the teacher add or explain?"></textarea>
                        <button class="tp-btn w-100 justify-content-center" name="action" value="return" style="color:var(--amber)"><i class="ri-send-plane-line"></i> Return to teacher</button>
                    </div>
                </div>
                @endunless
                </div>
            </div>
        </div>
    </form>
</div>
</div>

<script>
(function () {
    const W = @json($weights);
    const rating = s => s == null ? '' : s >= 85 ? 'Outstanding' : s >= 70 ? 'Exceeds expectations' : s >= 55 ? 'Meets expectations' : s >= 40 ? 'Needs improvement' : 'Unsatisfactory';
    function calc() {
        let max = 0, got = 0;
        document.querySelectorAll('.rv-score').forEach(i => { max += +i.dataset.max; got += Math.min(+i.value || 0, +i.dataset.max); });
        const ans = max ? got / max * 100 : null;
        const perf = document.getElementById('rvMetrics').value === '' ? null : +document.getElementById('rvMetrics').value;
        const parts = [[ans, W.answers], [perf, W.metrics]].filter(p => p[0] != null);
        const wsum = parts.reduce((a, p) => a + p[1], 0);
        const fin = wsum ? parts.reduce((a, p) => a + p[0] * p[1], 0) / wsum : null;
        document.getElementById('rvAnswers').textContent = ans == null ? '—' : ans.toFixed(1);
        document.getElementById('rvPerf').textContent = perf == null ? '—' : perf.toFixed(1);
        document.getElementById('rvFinal').textContent = fin == null ? '—' : fin.toFixed(1);
        const r = rating(fin); const b = document.getElementById('rvRating');
        b.textContent = r; b.className = 'tp-badge ' + (r ? 'r-' + r.split(' ')[0] : '');
    }
    document.querySelectorAll('.rv-score, #rvMetrics').forEach(i => i.addEventListener('input', calc));
    calc();
    const add = document.getElementById('rvAddGoal');
    if (add) add.onclick = () => {
        const n = document.querySelectorAll('.rv-goal').length;
        const d = document.createElement('div'); d.className = 'd-flex gap-2 mb-2 rv-goal';
        d.innerHTML = `<input class="form-control form-control-sm" name="goals[${n}][goal]" placeholder="Goal"><input class="form-control form-control-sm" style="max-width:120px" name="goals[${n}][due]" placeholder="By when">`;
        document.getElementById('rvGoals').appendChild(d);
    };
})();
</script>
</div>
@endsection
