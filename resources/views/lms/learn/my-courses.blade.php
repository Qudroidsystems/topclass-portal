{{-- resources/views/lms/learn/my-courses.blade.php --}}
@extends('layouts.master')

@section('content')
<div class="main-content"><div class="page-content"><div class="container-fluid">
    <x-cb.hero title="My Learning" icon="ri-graduation-cap-fill" subtitle="Your enrolled courses and progress.">
        @if($catalog->count())
        <x-slot name="actions"><a href="{{ route('lms.learn.catalog') }}" class="action-btn btn-go"><i class="ri-compass-3-line"></i>Browse catalog</a></x-slot>
        @endif
    </x-cb.hero>

    @if(session('success'))<div class="cb-banner info"><i class="ri-checkbox-circle-line"></i><div>{{ session('success') }}</div></div>@endif
    @if(session('error'))<div class="cb-banner warning"><i class="ri-error-warning-line"></i><div>{{ session('error') }}</div></div>@endif

    @if(($hub['ready'] ?? false))
    @php $st = $hub['stats']; $hol = $hub['holiday']; $circ = 2 * M_PI * 34; @endphp
    <style>
        .lh-grid { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; }
        @media (max-width: 1199px) { .lh-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (max-width: 575px) { .lh-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .lh-tile { background: #fff; border: 1px solid #e8eaf3; border-radius: 16px; padding: 14px; display: flex; gap: 12px; align-items: center; animation: lhIn .45s ease both; animation-delay: calc(var(--i, 0) * 60ms); }
        .lh-tile .ic { width: 44px; height: 44px; border-radius: 12px; display: grid; place-items: center; font-size: 22px; flex: none; }
        .lh-tile .v { font-weight: 800; font-size: 22px; line-height: 1.1; } .lh-tile .l { color: #64748b; font-size: 12.5px; }
        .lh-holiday { border-radius: 18px; padding: 18px 20px; color: #fff; margin-bottom: 16px; position: relative; overflow: hidden;
            background: radial-gradient(500px 200px at 90% -40%, rgba(255,255,255,.35), transparent 60%), linear-gradient(120deg, #f97316, #f59e0b 45%, #0ea5e9 130%); box-shadow: 0 12px 30px rgba(249,115,22,.25); }
        .lh-holiday .big { font-weight: 800; font-size: 34px; line-height: 1; }
        .lh-holiday .sun { position: absolute; right: 18px; top: 10px; font-size: 84px; opacity: .2; animation: lhSpin 30s linear infinite; }
        .lh-week { display: flex; gap: 6px; } .lh-day { flex: 1; text-align: center; border-radius: 10px; padding: 6px 2px; background: #f1f5f9; font-size: 11.5px; color: #64748b; }
        .lh-day.on { background: linear-gradient(135deg, #22c55e, #16a34a); color: #fff; } .lh-day.today { outline: 2px solid #4f46e5; } .lh-day.future { opacity: .5; }
        .lh-day b { display: block; font-size: 13px; }
        .lh-badge { text-align: center; padding: 10px 6px; border-radius: 14px; border: 1px solid #e8eaf3; background: #fff; transition: transform .2s; }
        .lh-badge:hover { transform: translateY(-3px); } .lh-badge i { font-size: 26px; display: block; }
        .lh-badge.locked { filter: grayscale(1); opacity: .45; } .lh-badge .n { font-size: 12px; font-weight: 600; margin-top: 4px; } .lh-badge .a { font-size: 10.5px; color: #64748b; }
        .lh-li { display: flex; gap: 10px; align-items: center; padding: 9px 0; border-bottom: 1px dashed #e8eaf3; } .lh-li:last-child { border-bottom: none; }
        @keyframes lhIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
        @keyframes lhSpin { to { transform: rotate(360deg); } }
        @media (prefers-reduced-motion: reduce) { .lh-tile, .lh-holiday .sun { animation: none; } }
    </style>

    @if($hol)
        <div class="lh-holiday">
            <i class="ri-sun-line sun"></i>
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div>
                    <div class="small text-uppercase fw-semibold" style="letter-spacing:.6px;opacity:.9">Holiday learning programme</div>
                    @if($hol['running'])
                        <div class="big mt-1">{{ $hol['days_left'] }} day{{ $hol['days_left'] == 1 ? '' : 's' }} left</div>
                        <div style="opacity:.9">Keep learning until {{ \Carbon\Carbon::parse($hol['until'])->format('l j M') }} · goal {{ $hol['weekly_minutes'] }} minutes a week</div>
                    @else
                        <div class="big mt-1">Starts in {{ $hol['starts_in'] }} day{{ $hol['starts_in'] == 1 ? '' : 's' }}</div>
                        <div style="opacity:.9">{{ \Carbon\Carbon::parse($hol['from'])->format('j M') }} – {{ \Carbon\Carbon::parse($hol['until'])->format('j M Y') }}</div>
                    @endif
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    @foreach(array_slice($hol['courses'], 0, 4) as $hc)
                        <a href="{{ route('lms.learn.show', $hc['id']) }}" class="text-white text-decoration-none" style="background:rgba(255,255,255,.18);border:1px solid rgba(255,255,255,.35);border-radius:12px;padding:8px 12px;min-width:150px">
                            <div class="small fw-semibold text-truncate" style="max-width:180px">{{ $hc['title'] }}</div>
                            <div class="progress mt-1" style="height:5px;background:rgba(255,255,255,.3)"><div class="progress-bar bg-white" style="width:{{ $hc['progress'] }}%"></div></div>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    <div class="lh-grid mb-3">
        <div class="lh-tile" style="--i:0"><div class="ic" style="background:#fff1e6;color:#ea580c"><i class="ri-fire-fill"></i></div>
            <div><div class="v">{{ $st['streak'] }} day{{ $st['streak'] == 1 ? '' : 's' }}</div><div class="l">Streak · best {{ $st['best_streak'] }}</div></div></div>
        <div class="lh-tile" style="--i:1"><div class="ic" style="background:#fef9c3;color:#ca8a04"><i class="ri-coin-line"></i></div>
            <div><div class="v">{{ number_format($st['points']) }}</div><div class="l">Points · +{{ $st['points_week'] }} this week</div></div></div>
        <div class="lh-tile" style="--i:2">
            <svg width="76" height="76" viewBox="0 0 76 76" style="flex:none"><circle cx="38" cy="38" r="34" fill="none" stroke="#eef2ff" stroke-width="7"/>
                <circle cx="38" cy="38" r="34" fill="none" stroke="#4f46e5" stroke-width="7" stroke-linecap="round" stroke-dasharray="{{ $circ }}" stroke-dashoffset="{{ $circ * (1 - $st['goal_pct'] / 100) }}" transform="rotate(-90 38 38)"/>
                <text x="38" y="43" text-anchor="middle" style="font-weight:800;font-size:15px;fill:#1e1b4b">{{ $st['goal_pct'] }}%</text></svg>
            <div><div class="v" style="font-size:18px">{{ $st['minutes_week'] }}/{{ $st['goal_minutes'] }}</div><div class="l">Minutes this week</div></div></div>
        <div class="lh-tile" style="--i:3"><div class="ic" style="background:#dcfce7;color:#16a34a"><i class="ri-checkbox-circle-line"></i></div>
            <div><div class="v">{{ $st['lessons_week'] }}</div><div class="l">Lessons this week · {{ $st['lessons_total'] }} total</div></div></div>
        <div class="lh-tile" style="--i:4"><div class="ic" style="background:#e0f2fe;color:#0284c7"><i class="ri-time-line"></i></div>
            <div><div class="v">{{ floor($st['minutes_total'] / 60) }}h {{ $st['minutes_total'] % 60 }}m</div><div class="l">Total study time · {{ $st['active_days'] }} active day{{ $st['active_days'] == 1 ? '' : 's' }}</div></div></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-8">
            <x-cb.card title="This week" icon="ri-calendar-check-line">
                <div class="lh-week mb-3">
                    @foreach($st['week_days'] as $d)
                        <div class="lh-day {{ $d['active'] ? 'on' : '' }} {{ $d['today'] ? 'today' : '' }} {{ $d['future'] ? 'future' : '' }}"><b>{{ $d['label'] }}</b>{{ $d['minutes'] ? $d['minutes'] . 'm' : ($d['active'] ? '✓' : '·') }}</div>
                    @endforeach
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="fw-semibold small mb-1"><i class="ri-alarm-line text-danger"></i> Due soon</div>
                        @forelse($hub['due'] as $d)
                            <a href="{{ $d['url'] }}" class="lh-li text-decoration-none text-body">
                                <i class="{{ $d['kind'] === 'quiz' ? 'ri-question-answer-line text-primary' : 'ri-file-edit-line text-warning' }} fs-5"></i>
                                <div class="flex-grow-1" style="min-width:0"><div class="small fw-semibold text-truncate">{{ $d['title'] }}</div><div class="small text-muted text-truncate">{{ $d['course'] }}</div></div>
                                @if($d['due'])<span class="badge {{ $d['overdue'] ? 'bg-danger' : 'bg-light text-dark' }}">{{ $d['overdue'] ? 'Overdue' : \Carbon\Carbon::parse($d['due'])->diffForHumans(['parts' => 1, 'short' => true]) }}</span>@else<span class="badge bg-light text-dark">Open</span>@endif
                            </a>
                        @empty
                            <div class="small text-muted py-2">Nothing due. 🎉</div>
                        @endforelse
                    </div>
                    <div class="col-md-6">
                        <div class="fw-semibold small mb-1"><i class="ri-chat-check-line text-success"></i> Recent results & feedback</div>
                        @forelse($hub['feedback'] as $f)
                            <a href="{{ $f['url'] }}" class="lh-li text-decoration-none text-body">
                                <span class="badge {{ ($f['percent'] ?? 0) >= 50 ? 'bg-success' : 'bg-danger' }}" style="min-width:46px">{{ $f['percent'] !== null ? $f['percent'] . '%' : '—' }}</span>
                                <div class="flex-grow-1" style="min-width:0"><div class="small fw-semibold text-truncate">{{ $f['title'] }}</div>
                                    <div class="small text-muted text-truncate">{{ $f['feedback'] ?: ($f['kind'] === 'quiz' ? 'Quiz attempt' : 'Assignment graded') }}</div></div>
                            </a>
                        @empty
                            <div class="small text-muted py-2">Your marks will appear here.</div>
                        @endforelse
                    </div>
                </div>
            </x-cb.card>
        </div>
        <div class="col-lg-4">
            @if(!empty($hub['leaderboard']['rows']))
            <x-cb.card title="Class leaderboard" icon="ri-trophy-line">
                <div class="small text-muted mb-1">Points this week{{ $hub['leaderboard']['my_rank'] ? ' · you are #' . $hub['leaderboard']['my_rank'] : '' }}</div>
                @foreach($hub['leaderboard']['rows'] as $r)
                    <div class="lh-li {{ $r['me'] ? 'fw-semibold' : '' }}" style="{{ $r['me'] ? 'background:#eef2ff;border-radius:10px;padding-left:8px;padding-right:8px' : '' }}">
                        <span style="width:26px">{{ $r['rank'] <= 3 ? ['🥇', '🥈', '🥉'][$r['rank'] - 1] : '#' . $r['rank'] }}</span>
                        <span class="flex-grow-1 small">{{ $r['me'] ? 'You' : $r['name'] }}</span><span class="small">{{ $r['points'] }} pts</span>
                    </div>
                @endforeach
            </x-cb.card>
            @endif
        </div>
    </div>

    <x-cb.card title="Badges" icon="ri-medal-line" :count="collect($hub['badges'])->where('earned', true)->count() . '/' . count($hub['badges'])">
        <div class="row g-2">
            @foreach($hub['badges'] as $b)
                <div class="col-4 col-md-3 col-xl"><div class="lh-badge {{ $b['earned'] ? '' : 'locked' }}" title="{{ $b['about'] }}">
                    <i class="{{ $b['icon'] }}" style="color:{{ $b['earned'] ? '#f59e0b' : '#94a3b8' }}"></i><div class="n">{{ $b['name'] }}</div><div class="a">{{ $b['about'] }}</div></div></div>
            @endforeach
        </div>
    </x-cb.card>
    @endif

    @php $resume = $rows->first(fn($c) => (int)$c->progress_percent > 0 && (int)$c->progress_percent < 100); @endphp
    @if($resume)
        <div class="cb-card mb-3" style="border-left:4px solid var(--bs-primary,#4f46e5)">
            <div class="cb-card-body d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <div class="small text-muted"><i class="ri-history-line"></i> Continue where you left off</div>
                    <div class="fw-semibold">{{ $resume->title }}</div>
                    <div class="progress mt-1" style="height:6px;width:220px"><div class="progress-bar" style="width: {{ (int)$resume->progress_percent }}%"></div></div>
                </div>
                <a href="{{ route('lms.learn.show', $resume->id) }}" class="action-btn btn-primary-cb"><i class="ri-play-line"></i>Resume ({{ (int)$resume->progress_percent }}%)</a>
            </div>
        </div>
    @endif

    @if($rows->isEmpty())
        <x-cb.card title="Courses" icon="ri-book-open-line">
            <div class="empty-state"><i class="ri-book-open-line"></i><h6>You're not enrolled in any course yet</h6>
                @if($catalog->count())<p><a href="{{ route('lms.learn.catalog') }}">Browse the catalog</a> to enrol.</p>@else<p>Your teachers will enrol you soon.</p>@endif
            </div>
        </x-cb.card>
    @else
        <div class="row g-3">
            @foreach($rows as $c)
                <div class="col-md-6 col-lg-4">
                    <div class="cb-card h-100">
                        <div class="cb-card-body d-flex flex-column">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <i class="ri-book-open-fill fs-4 text-primary"></i>
                                <div><div class="fw-semibold">{{ $c->title }}</div><div class="small text-muted">{{ $c->code ?: '' }}</div></div>
                            </div>
                            @if($c->description)<p class="small text-muted flex-grow-1">{{ Str::limit($c->description, 90) }}</p>@else<div class="flex-grow-1"></div>@endif
                            <div class="progress mb-1" style="height:8px"><div class="progress-bar {{ $c->enrol_status==='completed' ? 'bg-success' : '' }}" style="width: {{ (int)$c->progress_percent }}%"></div></div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="small text-muted">{{ (int)$c->progress_percent }}% @if($c->enrol_status==='completed')· <span class="text-success">Completed</span>@endif</span>
                                <a href="{{ route('lms.learn.show', $c->id) }}" class="action-btn btn-primary-cb"><i class="ri-play-line"></i>{{ (int)$c->progress_percent>0 ? 'Continue' : 'Start' }}</a>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div></div></div>
@endsection
