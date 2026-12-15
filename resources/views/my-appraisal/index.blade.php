{{-- resources/views/my-appraisal/index.blade.php --}}
@extends('layouts.master')

@section('content')
<div class="main-content">
@include('teacher-performance.partials.styles')
@php
    $statusLabels = \App\Models\Appraisal\Appraisal::STATUSES;
    $hue = fn ($s) => $s === null ? '#94a0b8' : 'hsl(' . max(0, min(130, ($s - 30) / 60 * 130)) . ',70%,32%)';
@endphp
<div class="page-content">
<div class="container-fluid tp">

    <div class="tp-hero teal">
        <h1><i class="ri-user-star-line me-2"></i>My Appraisal</h1>
        <p>See how your work is measured, answer your appraisal questions to explain your work, and read your review.</p>
    </div>

    @foreach(['success' => 'success', 'error' => 'danger'] as $k => $cls)
        @if(session($k))<div class="alert alert-{{ $cls }} rounded-3">{{ session($k) }}</div>@endif
    @endforeach

    <div class="row g-3">
        <div class="col-xl-5">
            <div class="tp-card">
                <h5><i class="ri-survey-line"></i>My appraisals</h5>
                @forelse($cycles as $i => $c)
                    @php $a = $mine->get($c->id); $st = $a->status ?? 'not_started'; @endphp
                    <a href="{{ route('my-appraisal.edit', $c) }}" class="d-block tp-q rv" style="--i:{{ $i }};text-decoration:none;color:inherit">
                        <div class="d-flex justify-content-between gap-2 align-items-start">
                            <div><div style="font-weight:700">{{ $c->title }}</div>
                                <div class="text-muted" style="font-size:12.5px">{{ $c->closes_on ? 'Closes ' . $c->closes_on->format('l j M Y') : 'No deadline' }}</div></div>
                            <span class="tp-badge s-{{ $st }}">{{ $statusLabels[$st] ?? 'Not started' }}</span>
                        </div>
                        @if($a && $a->final_score !== null && in_array($st, ['reviewed', 'acknowledged']))
                            <div class="d-flex align-items-baseline gap-2 mt-2"><span class="syne" style="font-size:26px;font-weight:800;color:{{ $hue($a->final_score) }}">{{ $a->final_score }}</span>
                                <span class="tp-badge r-{{ explode(' ', $a->rating)[0] }}">{{ $a->rating }}</span></div>
                        @elseif($st === 'returned')
                            <div class="mt-2" style="font-size:13px;color:#92400e"><i class="ri-arrow-go-back-line"></i> Returned: {{ $a->return_reason }}</div>
                        @elseif(in_array($st, ['not_started', 'draft']) && $c->isOpen())
                            <div class="mt-2 tp-btn primary" style="display:inline-flex"><i class="ri-edit-2-line"></i> {{ $st === 'draft' ? 'Continue' : 'Start' }}</div>
                        @endif
                    </a>
                @empty
                    <div class="tp-empty" style="padding:30px"><i class="ri-calendar-todo-line"></i>No appraisal is open for you right now.</div>
                @endforelse
            </div>
        </div>

        <div class="col-xl-7">
            @if($scorecard && $scorecard['composite'] !== null)
                <div class="tp-card">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                        <h5><i class="ri-bar-chart-2-line"></i>My performance <small>{{ $scorecard['term'] }} {{ $scorecard['session'] }}</small></h5>
                        <div class="text-end"><span class="syne" style="font-size:32px;font-weight:800;color:{{ $hue($scorecard['composite']) }}">{{ $scorecard['composite'] }}</span>
                            <div><span class="tp-badge r-{{ explode(' ', $scorecard['rating'])[0] }}">{{ $scorecard['rating'] }}</span></div></div>
                    </div>
                    @foreach($scorecard['metrics'] as $i => $m)
                        <div class="tp-li rv" style="--i:{{ $i }}"><i class="{{ $m['icon'] }}" style="font-size:18px;color:{{ $hue($m['score']) }}"></i>
                            <div class="grow"><div class="d-flex justify-content-between"><span class="t">{{ $m['label'] }}</span><b style="color:{{ $hue($m['score']) }}">{{ $m['score'] ?? '—' }}</b></div>
                                <div class="tp-bar my-1"><span style="width:{{ $m['score'] ?? 0 }}%;background:{{ $hue($m['score']) }}"></span></div>
                                <div class="m">{{ $m['value'] ?? 'No data recorded' }} · <span title="{{ $m['about'] }}">{{ $m['about'] }}</span></div></div></div>
                    @endforeach
                    @if($scorecard['strengths'] || $scorecard['concerns'])
                        <div class="mt-3" style="font-size:13.5px">
                            @if($scorecard['strengths'])<div style="color:var(--green)"><i class="ri-thumb-up-line"></i> Doing well: {{ implode(', ', $scorecard['strengths']) }}</div>@endif
                            @if($scorecard['concerns'])<div style="color:var(--rose)"><i class="ri-focus-2-line"></i> Focus on: {{ implode(', ', $scorecard['concerns']) }}</div>@endif
                        </div>
                    @endif
                </div>

                @php $obs = collect($scorecard['metrics'])->firstWhere('key', 'lesson_quality'); @endphp
                @if(!empty($obs['records']))
                    <div class="tp-card"><h5><i class="ri-presentation-line"></i>Lesson observation feedback</h5>
                        @foreach($obs['records'] as $r)
                            <div class="tp-li" style="align-items:flex-start"><span class="tp-badge">{{ $r['overall'] }}/5</span>
                                <div class="grow"><div class="t">{{ $r['date'] }} · {{ collect([$r['subject'], $r['class']])->filter()->implode(' · ') }}</div>
                                    @if($r['strengths'])<div style="font-size:13px"><span style="color:var(--green)">Strengths:</span> {{ $r['strengths'] }}</div>@endif
                                    @if($r['improvements'])<div style="font-size:13px"><span style="color:var(--amber)">Improve:</span> {{ $r['improvements'] }}</div>@endif</div></div>
                        @endforeach
                    </div>
                @endif
            @else
                <div class="tp-card tp-empty"><i class="ri-bar-chart-2-line"></i>Your performance scorecard will appear once scores and records exist for the current term.</div>
            @endif
        </div>
    </div>
</div>
</div>
</div>
@endsection
