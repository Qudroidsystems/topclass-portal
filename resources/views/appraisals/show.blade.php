{{-- resources/views/appraisals/show.blade.php --}}
@extends('layouts.master')

@section('content')
<div class="main-content">
@include('teacher-performance.partials.styles')
@php
    $statusLabels = \App\Models\Appraisal\Appraisal::STATUSES + ['not_started' => 'Not started'];
    $counts = $rows->countBy('status');
    $done = ($counts['submitted'] ?? 0) + ($counts['reviewed'] ?? 0) + ($counts['acknowledged'] ?? 0);
@endphp
<div class="page-content">
<div class="container-fluid tp">

    <div class="tp-hero violet">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
            <div>
                <a href="{{ route('appraisals.index') }}" style="color:#fff;opacity:.8;font-size:13px"><i class="ri-arrow-left-line"></i> All cycles</a>
                <h1 class="mt-1">{{ $cycle->title }}</h1>
                <p>{{ optional($terms->firstWhere('id', $cycle->term_id))->term ?? 'Whole session' }} · {{ optional($sessions->firstWhere('id', $cycle->session_id))->session ?? 'Any session' }}
                    @if($cycle->opens_on || $cycle->closes_on) · {{ optional($cycle->opens_on)->format('j M') ?? '…' }} – {{ optional($cycle->closes_on)->format('j M Y') ?? '…' }} @endif
                    · <span class="tp-badge s-{{ $cycle->status }}">{{ ucfirst($cycle->status) }}</span></p>
            </div>
            @if($canManage)
            <div class="d-flex gap-2 flex-wrap">
                @foreach(['open' => ['ri-play-circle-line', 'Open to teachers'], 'closed' => ['ri-stop-circle-line', 'Close'], 'draft' => ['ri-draft-line', 'Back to draft']] as $st => [$ic, $label])
                    @if($cycle->status !== $st)
                        <form method="POST" action="{{ route('appraisals.status', $cycle) }}">@csrf<input type="hidden" name="status" value="{{ $st }}">
                            <button class="tp-btn glass"><i class="{{ $ic }}"></i> {{ $label }}</button></form>
                    @endif
                @endforeach
                <button class="tp-btn glass" type="button" data-bs-toggle="collapse" data-bs-target="#apEdit"><i class="ri-edit-line"></i> Edit questions</button>
                <form method="POST" action="{{ route('appraisals.destroy', $cycle) }}" onsubmit="return confirm('Delete this cycle and any drafts?')">@csrf @method('DELETE')
                    <button class="tp-btn glass" title="Delete"><i class="ri-delete-bin-line"></i></button></form>
            </div>
            @endif
        </div>
    </div>

    @foreach(['success' => 'success', 'error' => 'danger'] as $k => $cls)
        @if(session($k))<div class="alert alert-{{ $cls }} rounded-3">{{ session($k) }}</div>@endif
    @endforeach

    @if($canManage)
    <div class="collapse {{ $cycle->questions->isEmpty() ? 'show' : '' }}" id="apEdit"><div class="tp-card">
        <h5><i class="ri-edit-line"></i>Cycle settings & questions</h5>
        @include('appraisals.partials.builder', ['cycle' => $cycle])
    </div></div>
    @endif

    <div class="tp-kpis">
        @foreach([[$rows->count(), 'Teachers', 'var(--indigo)'], [$counts['not_started'] ?? 0, 'Not started', '#94a0b8'], [$counts['draft'] ?? 0, 'In progress', 'var(--amber)'],
                  [$done, 'Submitted', 'var(--cyan)'], [($counts['reviewed'] ?? 0) + ($counts['acknowledged'] ?? 0), 'Reviewed', 'var(--green)']] as $i => [$v, $l, $k])
            <div class="tp-kpi rv" style="--i:{{ $i }};--k:{{ $k }}"><div class="v">{{ $v }}</div><div class="l">{{ $l }}</div></div>
        @endforeach
    </div>

    <div class="tp-card">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
            <h5 class="mb-0"><i class="ri-team-line"></i>Teachers</h5>
            <input type="search" class="form-control form-control-sm" style="max-width:240px" placeholder="Filter…" oninput="document.querySelectorAll('#apRows tr').forEach(r => r.style.display = r.textContent.toLowerCase().includes(this.value.toLowerCase()) ? '' : 'none')">
        </div>
        <div style="overflow-x:auto">
        <table class="tp-table">
            <thead><tr><th>Teacher</th><th>Status</th><th>Submitted</th><th>Performance score</th><th>Final score</th><th>Rating</th><th></th></tr></thead>
            <tbody id="apRows">
            @forelse($rows as $i => $r)
                <tr class="rv" style="--i:{{ min($i, 20) }}">
                    <td><div class="d-flex gap-2 align-items-center"><div class="tp-av">{{ strtoupper(substr(preg_replace('/^(mrs?|miss|ms|dr)\.?\s+/i', '', $r->name), 0, 1)) }}</div><b>{{ $r->name }}</b></div></td>
                    <td><span class="tp-badge s-{{ $r->status }}">{{ $statusLabels[$r->status] ?? $r->status }}</span></td>
                    <td style="font-size:12.5px;color:var(--sub)">{{ optional($r->appraisal?->submitted_at)->format('j M, g:ia') ?? '—' }}</td>
                    <td>{{ $r->composite ?? '—' }}</td>
                    <td><b>{{ $r->final ?? '—' }}</b></td>
                    <td>@if($r->rating)<span class="tp-badge r-{{ explode(' ', $r->rating)[0] }}">{{ $r->rating }}</span>@else — @endif</td>
                    <td class="text-end">
                        @if($canReview && $r->appraisal && $r->status !== 'draft')
                            <a class="tp-btn {{ $r->status === 'submitted' ? 'primary' : '' }}" href="{{ route('appraisals.review', $r->appraisal) }}">
                                <i class="ri-{{ $r->status === 'submitted' ? 'check-double-line' : 'eye-line' }}"></i> {{ $r->status === 'submitted' ? 'Review' : 'Open' }}</a>
                        @elseif(\Illuminate\Support\Facades\Route::has('teacher-performance.index') && auth()->user()->can('View teacher-performance') && $cycle->term_id)
                            <a class="tp-btn" href="{{ route('teacher-performance.index', ['termid' => $cycle->term_id, 'sessionid' => $cycle->session_id, 'teacher' => $r->id]) }}"><i class="ri-bar-chart-line"></i> Scorecard</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><div class="tp-empty"><i class="ri-user-search-line"></i>No teachers match this cycle. Check the session/term, or choose teachers in the settings.</div></td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </div>

    <div class="tp-card">
        <h5><i class="ri-question-answer-line"></i>Questions <small>{{ $cycle->questions->count() }} · {{ $cycle->questions->sum('max_score') }} points · final score = {{ $cycle->weights['metrics'] ?? 60 }}% performance + {{ $cycle->weights['answers'] ?? 40 }}% answers</small></h5>
        @forelse($cycle->questions as $i => $q)
            <div class="tp-li"><span class="tp-badge">{{ $i + 1 }}</span><div class="grow"><div class="t" style="font-weight:500">{{ $q->question }}</div>
                <div class="m">{{ $q->section ?: 'General' }} · {{ $types[$q->type] ?? $q->type }} · {{ $q->max_score }} pts{{ $q->required ? ' · required' : '' }}</div></div></div>
        @empty
            <p class="text-muted mb-0">No questions yet.</p>
        @endforelse
    </div>
</div>
</div>
</div>
@endsection
