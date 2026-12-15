{{-- resources/views/appraisals/index.blade.php --}}
@extends('layouts.master')

@section('content')
<div class="main-content">
@include('teacher-performance.partials.styles')
<div class="page-content">
<div class="container-fluid tp">

    <div class="tp-hero violet">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
            <div>
                <h1><i class="ri-survey-line me-2"></i>Teacher Appraisals</h1>
                <p>Set questions, let teachers explain their work, then score, rate and agree goals — alongside their performance data.</p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                @can('View teacher-performance')<a href="{{ route('teacher-performance.index') }}" class="tp-btn glass"><i class="ri-medal-2-line"></i> Teacher Performance</a>@endcan
                @can('Manage teacher-appraisal')<button class="tp-btn glass" type="button" data-bs-toggle="modal" data-bs-target="#apNew"><i class="ri-add-circle-line"></i> New appraisal cycle</button>@endcan
            </div>
        </div>
    </div>

    @foreach(['success' => 'success', 'error' => 'danger'] as $k => $cls)
        @if(session($k))<div class="alert alert-{{ $cls }} rounded-3">{{ session($k) }}</div>@endif
    @endforeach

    @if($cycles->isEmpty())
        <div class="tp-card tp-empty">
            <i class="ri-survey-line"></i>
            <h4 class="syne">No appraisal cycles yet</h4>
            <p>Create a cycle for a term, add questions (or load the recommended set), then open it so teachers can respond.</p>
            @can('Manage teacher-appraisal')<button class="tp-btn primary" data-bs-toggle="modal" data-bs-target="#apNew"><i class="ri-add-line"></i> Create the first cycle</button>@endcan
        </div>
    @else
        <div class="row g-3">
            @foreach($cycles as $i => $c)
                @php $pct = $c->participants_count ? round($c->submitted_count / $c->participants_count * 100) : 0; @endphp
                <div class="col-md-6 col-xl-4">
                    <a href="{{ route('appraisals.show', $c) }}" class="tp-card d-block rv h-100" style="--i:{{ $i }};text-decoration:none;color:inherit">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <h5 class="mb-1" style="font-size:16px">{{ $c->title }}</h5>
                            <span class="tp-badge s-{{ $c->status }}">{{ ucfirst($c->status) }}</span>
                        </div>
                        <div class="text-muted" style="font-size:12.5px">
                            {{ optional($terms->firstWhere('id', $c->term_id))->term ?? 'Whole session' }} · {{ optional($sessions->firstWhere('id', $c->session_id))->session ?? 'Any session' }}
                            @if($c->closes_on) · closes {{ $c->closes_on->format('j M Y') }} @endif
                        </div>
                        <div class="d-flex gap-3 my-3" style="font-size:13px">
                            <div><b class="syne" style="font-size:20px">{{ $c->questions_count }}</b><div class="text-muted">questions</div></div>
                            <div><b class="syne" style="font-size:20px">{{ $c->participants_count }}</b><div class="text-muted">teachers</div></div>
                            <div><b class="syne" style="font-size:20px">{{ $c->submitted_count }}</b><div class="text-muted">submitted</div></div>
                            <div><b class="syne" style="font-size:20px">{{ $c->reviewed_count }}</b><div class="text-muted">reviewed</div></div>
                        </div>
                        <div class="tp-bar"><span style="width:{{ $pct }}%;background:linear-gradient(90deg,#7c3aed,#db2777)"></span></div>
                        <div class="text-muted mt-1" style="font-size:12px">{{ $pct }}% responded</div>
                    </a>
                </div>
            @endforeach
        </div>
    @endif
</div>
</div>

@can('Manage teacher-appraisal')
<div class="modal fade" id="apNew" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content tp" style="border-radius:18px">
    <div class="modal-header"><h5 class="modal-title syne"><i class="ri-add-circle-line me-1"></i> New appraisal cycle</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">@include('appraisals.partials.builder', ['cycle' => null])</div>
</div></div></div>
@endcan
</div>
@endsection
