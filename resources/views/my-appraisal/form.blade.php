{{-- resources/views/my-appraisal/form.blade.php --}}
@extends('layouts.master')

@section('content')
<div class="main-content">
@include('teacher-performance.partials.styles')
@php
    $statusLabels = \App\Models\Appraisal\Appraisal::STATUSES;
    $reviewed = in_array($appraisal->status, ['reviewed', 'acknowledged']);
    $total = $cycle->questions->count();
    $answered = $cycle->questions->filter(fn ($q) => ($a = $answers->get($q->id)) && (trim((string) $a->answer) !== '' || $a->self_rating || $a->file_path))->count();
@endphp
<div class="page-content">
<div class="container-fluid tp" style="max-width:1100px">

    <div class="tp-hero teal">
        <a href="{{ route('my-appraisal.index') }}" style="color:#fff;opacity:.8;font-size:13px"><i class="ri-arrow-left-line"></i> My Appraisal</a>
        <div class="d-flex justify-content-between align-items-end flex-wrap gap-3 mt-1">
            <div><h1 class="mb-1">{{ $cycle->title }}</h1>
                <p><span class="tp-badge s-{{ $appraisal->status }}">{{ $statusLabels[$appraisal->status] ?? $appraisal->status }}</span>
                    @if($cycle->closes_on) · closes {{ $cycle->closes_on->format('l j M Y') }} @endif</p></div>
            @if(!$reviewed)
                <div style="min-width:220px"><div class="d-flex justify-content-between" style="font-size:13px"><span>{{ $answered }} of {{ $total }} answered</span><span>{{ $total ? round($answered / $total * 100) : 0 }}%</span></div>
                    <div class="tp-bar" style="background:rgba(255,255,255,.25)"><span style="width:{{ $total ? $answered / $total * 100 : 0 }}%;background:#fff"></span></div></div>
            @endif
        </div>
    </div>

    @foreach(['success' => 'success', 'error' => 'danger'] as $k => $cls)
        @if(session($k))<div class="alert alert-{{ $cls }} rounded-3">{{ session($k) }}</div>@endif
    @endforeach
    @if($errors->any())<div class="alert alert-danger rounded-3">{{ $errors->first() }}</div>@endif

    @if($appraisal->status === 'returned' && $appraisal->return_reason)
        <div class="tp-card" style="border-left:4px solid var(--amber)"><h5><i class="ri-arrow-go-back-line" style="color:var(--amber)"></i>Your reviewer asked for more detail</h5><div class="tp-quote">{{ $appraisal->return_reason }}</div></div>
    @endif

    @if($reviewed)
        <div class="tp-card" style="border-left:4px solid var(--violet)">
            <div class="d-flex justify-content-between flex-wrap gap-3">
                <div><h5><i class="ri-award-line"></i>Your result</h5>
                    <div class="text-muted" style="font-size:13px">Reviewed {{ optional($appraisal->reviewed_at)->format('j M Y') }}</div></div>
                <div class="text-end"><span class="syne" style="font-size:40px;font-weight:800">{{ $appraisal->final_score ?? '—' }}</span>
                    @if($appraisal->rating)<div><span class="tp-badge r-{{ explode(' ', $appraisal->rating)[0] }}">{{ $appraisal->rating }}</span></div>@endif</div>
            </div>
            <div class="d-flex gap-3 my-2" style="font-size:13px"><span>Performance: <b>{{ $appraisal->metrics_score ?? '—' }}</b></span><span>Answers: <b>{{ $appraisal->answers_score ?? '—' }}</b></span></div>
            @if($appraisal->reviewer_comment)<div class="tp-quote mb-3">{{ $appraisal->reviewer_comment }}</div>@endif
            @if($appraisal->goals)
                <h6 class="syne" style="font-weight:700">Goals agreed for next period</h6>
                @foreach($appraisal->goals as $g)<div class="tp-li"><i class="ri-flag-2-line" style="color:var(--indigo)"></i><div class="grow">{{ $g['goal'] }}</div><span class="text-muted">{{ $g['due'] ?? '' }}</span></div>@endforeach
            @endif
            @if($appraisal->status === 'reviewed')
                <form method="POST" action="{{ route('my-appraisal.acknowledge', $appraisal) }}" class="mt-3">@csrf
                    <label class="form-label">Your response <span class="text-muted">(optional)</span></label>
                    <textarea class="form-control mb-2" rows="2" name="teacher_comment" placeholder="Any comment on your review"></textarea>
                    <button class="tp-btn primary"><i class="ri-checkbox-circle-line"></i> Acknowledge my appraisal</button>
                </form>
            @else
                <div class="mt-2" style="color:var(--green);font-size:13px"><i class="ri-checkbox-circle-line"></i> You acknowledged this on {{ optional($appraisal->acknowledged_at)->format('j M Y') }}.</div>
            @endif
        </div>
    @endif

    @if($cycle->instructions && !$reviewed)<div class="tp-card"><h5><i class="ri-information-line"></i>Instructions</h5><div style="white-space:pre-wrap">{{ $cycle->instructions }}</div></div>@endif

    <form method="POST" action="{{ route('my-appraisal.save', $cycle) }}" enctype="multipart/form-data">
        @csrf
        @php $section = null; @endphp
        @foreach($cycle->questions as $i => $q)
            @php $a = $answers->get($q->id); $val = old("answers.{$q->id}", $a?->answer); @endphp
            @if($q->section !== $section)
                @php $section = $q->section; @endphp
                <h6 class="syne mt-3 mb-2" style="font-weight:700">{{ $section ?: 'General' }}</h6>
            @endif
            <div class="tp-q rv" style="--i:{{ min($i, 15) }}">
                <div class="d-flex justify-content-between gap-2">
                    <label class="form-label mb-1" style="font-weight:600">{{ $i + 1 }}. {{ $q->question }} @if($q->required)<span class="text-danger">*</span>@endif</label>
                    @if($reviewed && $q->max_score > 0)<span class="tp-badge">{{ $a?->reviewer_score ?? 0 }} / {{ $q->max_score }}</span>@endif
                </div>
                @if($q->help)<div class="text-muted mb-2" style="font-size:12.5px">{{ $q->help }}</div>@endif

                @if(!$editable)
                    @if($q->type === 'rating' && $a?->self_rating)<div>Self-rating: <b>{{ $a->self_rating }}/5</b></div>@endif
                    @if(trim((string) $a?->answer) !== '')<div class="tp-quote">{{ $a->answer }}</div>@elseif(!$a?->self_rating && !$a?->file_path)<div class="text-muted fst-italic">No answer.</div>@endif
                    @if($a?->file_path)<a class="tp-btn mt-2" href="{{ route('appraisals.evidence', $a) }}"><i class="ri-attachment-2"></i> {{ $a->file_name }}</a>@endif
                    @if($reviewed && $a?->reviewer_note)<div class="mt-2" style="font-size:13px;color:var(--violet)"><i class="ri-chat-1-line"></i> Reviewer: {{ $a->reviewer_note }}</div>@endif
                @else
                    @switch($q->type)
                        @case('rating')
                            <div class="tp-pills mb-2">@for($r = 1; $r <= 5; $r++)<label><input type="radio" name="ratings[{{ $q->id }}]" value="{{ $r }}" @checked((int) old("ratings.{$q->id}", $a?->self_rating) === $r)><span>{{ $r }} {{ ['', 'Poor', 'Fair', 'Good', 'Very good', 'Excellent'][$r] }}</span></label>@endfor</div>
                            <textarea class="form-control" rows="2" name="answers[{{ $q->id }}]" placeholder="Explain your rating (optional)">{{ $val }}</textarea>
                            @break
                        @case('yesno')
                            <div class="tp-pills mb-2">@foreach(['Yes', 'No', 'Partly'] as $opt)<label><input type="radio" name="yn[{{ $q->id }}]" value="{{ $opt }}" @checked(str_starts_with((string) $val, $opt)) onclick="this.closest('.tp-q').querySelector('textarea').value = this.value + ' — '"><span>{{ $opt }}</span></label>@endforeach</div>
                            <textarea class="form-control" rows="2" name="answers[{{ $q->id }}]" placeholder="Explain">{{ $val }}</textarea>
                            @break
                        @case('number')
                            <input type="number" step="any" class="form-control" style="max-width:200px" name="answers[{{ $q->id }}]" value="{{ $val }}">
                            @break
                        @case('choice')
                            <div class="tp-pills">@foreach($q->options ?? [] as $opt)<label><input type="radio" name="answers[{{ $q->id }}]" value="{{ $opt }}" @checked($val === $opt)><span>{{ $opt }}</span></label>@endforeach</div>
                            @break
                        @default
                            <textarea class="form-control" rows="4" name="answers[{{ $q->id }}]" placeholder="Your answer">{{ $val }}</textarea>
                    @endswitch
                    @if($q->type === 'evidence')
                        <div class="mt-2 d-flex align-items-center gap-2 flex-wrap">
                            <input type="file" class="form-control form-control-sm" style="max-width:340px" name="files[{{ $q->id }}]" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx,.ppt,.pptx">
                            @if($a?->file_path)<a class="small" href="{{ route('appraisals.evidence', $a) }}"><i class="ri-attachment-2"></i> {{ $a->file_name }}</a>@endif
                            <span class="text-muted" style="font-size:12px">PDF, image, Word, Excel or PowerPoint · max 10 MB</span>
                        </div>
                    @endif
                @endif
            </div>
        @endforeach

        @if($editable)
            <div class="tp-card d-flex justify-content-between align-items-center flex-wrap gap-2" style="position:sticky;bottom:12px;z-index:5">
                <span class="text-muted" style="font-size:13px"><i class="ri-information-line"></i> Save a draft any time. Once submitted, answers can only be changed if your reviewer returns the appraisal.</span>
                <div class="d-flex gap-2">
                    <button class="tp-btn" name="action" value="draft"><i class="ri-save-line"></i> Save draft</button>
                    <button class="tp-btn primary" name="action" value="submit" onclick="return confirm('Submit your appraisal for review?')"><i class="ri-send-plane-line"></i> Submit</button>
                </div>
            </div>
        @endif
    </form>
</div>
</div>
</div>
@endsection
