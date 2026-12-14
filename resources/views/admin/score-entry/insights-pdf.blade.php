@php
    $m   = $d['meta'] ?? [];
    $ov  = $d['overview'] ?? [];
    $cp  = $d['completeness'] ?? [];
    $empty = !empty($d['empty']);

    $schoolName = $school->school_name ?? config('app.name');
    $phones = $school->school_phones ?? null;
    if (is_string($phones)) { $dec = json_decode($phones, true); $phones = is_array($dec) ? $dec : [$phones]; }
    $phones = array_filter((array) $phones);

    $pct   = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 1), '0'), '.') . '%';
    $num   = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
    $tone  = fn ($v) => $v === null ? '' : ((float) $v >= 70 ? 'good' : ((float) $v >= 50 ? 'fair' : 'poor'));
    $ord   = function ($n) { $n = (int) $n; $s = ['th','st','nd','rd']; $v = $n % 100; return $n . ($s[($v - 20) % 10] ?? $s[$v] ?? $s[0]); };

    $commentary = collect($d['narrative'] ?? [])->filter(fn ($l) => in_array($l['t'] ?? '', ['info', 'success', 'warn', 'danger', 'insight']))->values();
    $sec = 0;
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Academic Performance Report — {{ $m['scope'] ?? '' }} — {{ $m['term'] ?? '' }} {{ $m['session'] ?? '' }}</title>
<style>
    @page { margin: 16mm 13mm 18mm 13mm; }
    * { box-sizing: border-box; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.6pt; color: #1d2433; line-height: 1.38; }

    /* running footer */
    #footer { position: fixed; bottom: -11mm; left: 0; width: 100%; }
    #footer table { width: 100%; border-collapse: collapse; border-top: 0.6pt solid #b9c0cc; }
    #footer td { font-size: 6.8pt; color: #5b6475; padding-top: 2.5pt; white-space: nowrap; }
    #footer a { color: #5b6475; text-decoration: none; }

    /* letterhead */
    .letterhead { width: 100%; border-collapse: collapse; border-bottom: 2.4pt solid #1b2a4a; }
    .letterhead td { vertical-align: middle; padding: 0 0 6pt 0; }
    .letterhead .logo { width: 70pt; }
    .letterhead .logo img { width: 64pt; height: 64pt; }
    .school-name { font-size: 17pt; font-weight: bold; color: #1b2a4a; text-transform: uppercase; letter-spacing: 0.6pt; }
    .school-motto { font-size: 8.4pt; font-style: italic; color: #8a6d1d; margin: 1pt 0 3pt; }
    .school-contact { font-size: 7.6pt; color: #4a5263; line-height: 1.5; }
    .gold-rule { height: 1.4pt; background: #c9a227; margin-top: 1.6pt; }

    .doc-title { text-align: center; margin: 11pt 0 3pt; font-size: 13pt; font-weight: bold; letter-spacing: 1.2pt; color: #1b2a4a; }
    .doc-sub { text-align: center; font-size: 8.4pt; color: #5b6475; margin-bottom: 9pt; }

    table.details { width: 100%; border-collapse: collapse; margin-bottom: 4pt; }
    table.details td { border: 0.6pt solid #c9d0db; padding: 4pt 6pt; font-size: 8.2pt; }
    table.details td.k { background: #eef1f6; color: #3c4557; font-weight: bold; width: 17%; }

    h2 { font-size: 10.6pt; color: #fff; background: #1b2a4a; padding: 4pt 7pt; margin: 14pt 0 6pt; letter-spacing: 0.4pt; }
    h2 .n { color: #e5c766; margin-right: 4pt; }
    h3 { font-size: 9pt; color: #1b2a4a; margin: 9pt 0 4pt; border-bottom: 0.8pt solid #c9a227; padding-bottom: 2pt; }
    p { margin: 0 0 5pt; }
    .muted { color: #6b7385; }
    .small { font-size: 7.6pt; }

    table.grid { width: 100%; border-collapse: collapse; margin-bottom: 6pt; }
    table.grid th { background: #e6eaf2; color: #1b2a4a; font-size: 7.6pt; text-transform: uppercase; letter-spacing: 0.2pt; padding: 3.5pt 4pt; border: 0.6pt solid #c9d0db; text-align: left; }
    table.grid td { padding: 3pt 4pt; border: 0.6pt solid #d6dbe4; vertical-align: top; }
    table.grid tr:nth-child(even) td { background: #f7f8fb; }
    table.grid tr { page-break-inside: avoid; }
    table.grid thead { display: table-header-group; }
    .c { text-align: center; } .r { text-align: right; } .b { font-weight: bold; }

    .good { color: #12703c; font-weight: bold; } .fair { color: #8a5a00; font-weight: bold; } .poor { color: #b42318; font-weight: bold; }

    /* key figures */
    table.kpis { width: 100%; border-collapse: separate; border-spacing: 4pt; margin: 0 -4pt 2pt; }
    table.kpis td { border: 0.6pt solid #c9d0db; border-top: 2.2pt solid #1b2a4a; padding: 5pt 6pt; width: 25%; }
    table.kpis .v { font-size: 13pt; font-weight: bold; color: #1b2a4a; }
    table.kpis .l { font-size: 7.2pt; color: #5b6475; text-transform: uppercase; letter-spacing: 0.2pt; }

    .bar { height: 6pt; background: #e8ebf1; width: 100%; }
    .bar div { height: 6pt; background: #1b2a4a; }
    .bar.gold div { background: #c9a227; } .bar.red div { background: #c0392b; }

    ul.commentary { margin: 0 0 4pt 12pt; padding: 0; }
    ul.commentary li { margin-bottom: 2.6pt; }
    .tag { font-size: 6.8pt; font-weight: bold; padding: 0.6pt 3pt; border-radius: 2pt; color: #fff; }
    .t-success { background: #12703c; } .t-warn { background: #b26b00; } .t-danger { background: #b42318; } .t-info { background: #44506a; } .t-insight { background: #6a4bb5; }

    .note { border-left: 2.4pt solid #c9a227; background: #fbf7ea; padding: 5pt 7pt; margin: 5pt 0; font-size: 8pt; }
    .box { border: 0.6pt solid #c9d0db; padding: 6pt 8pt; margin-bottom: 6pt; }
    ol.recs { margin: 0 0 0 14pt; padding: 0; } ol.recs li { margin-bottom: 3.4pt; }

    table.sign { width: 100%; border-collapse: collapse; margin-top: 26pt; page-break-inside: avoid; }
    table.sign td { width: 33%; padding: 0 10pt; vertical-align: bottom; font-size: 8pt; }
    .sign-line { border-top: 0.8pt solid #1d2433; padding-top: 3pt; text-align: center; color: #3c4557; }
    .stamp img { height: 54pt; }
    .avoid { page-break-inside: avoid; }
</style>
</head>
<body>

<div id="footer"><table><tr>
    <td>{{ $schoolName }} · Academic Performance Report · {{ $m['term'] ?? '' }} {{ $m['session'] ?? '' }}</td>
    <td style="text-align:center">Powered by Qudroid Systems · <a href="https://qudroids.com/">https://qudroids.com/</a></td>
    <td style="text-align:right;width:62pt"></td>
</tr></table></div>

{{-- ── LETTERHEAD ───────────────────────────────────────────── --}}
<table class="letterhead">
    <tr>
        @if($logo)
            <td class="logo"><img src="{{ $logo }}" alt="Logo"></td>
        @endif
        <td>
            <div class="school-name">{{ $schoolName }}</div>
            @if(!empty($school->school_motto))<div class="school-motto">“{{ $school->school_motto }}”</div>@endif
            <div class="school-contact">
                @if(!empty($school->school_address)){{ $school->school_address }}<br>@endif
                @if($phones)Tel: {{ implode(', ', $phones) }}@endif
                @if(!empty($school->school_email)) &nbsp;·&nbsp; Email: {{ $school->school_email }}@endif
                @if(!empty($school->school_website)) &nbsp;·&nbsp; {{ $school->school_website }}@endif
            </div>
        </td>
    </tr>
</table>
<div class="gold-rule"></div>

<div class="doc-title">ACADEMIC PERFORMANCE ANALYSIS REPORT</div>
<div class="doc-sub">Term score analysis prepared for the Principal and School Management</div>

<table class="details">
    <tr>
        <td class="k">Scope</td><td>{{ $m['scope'] ?? 'Whole school' }}</td>
        <td class="k">Term / Session</td><td>{{ $m['term'] ?? '' }}, {{ $m['session'] ?? '' }}</td>
    </tr>
    <tr>
        <td class="k">Prepared by</td><td>{{ $preparedBy }}</td>
        <td class="k">Date generated</td><td>{{ $generatedAt }}</td>
    </tr>
    @unless($empty)
    <tr>
        <td class="k">Coverage</td>
        <td colspan="3">{{ number_format($ov['students'] ?? 0) }} students · {{ $ov['classes'] ?? 0 }} classes · {{ $ov['subjects'] ?? 0 }} subjects · {{ $ov['teachers'] ?? 0 }} subject teachers · {{ number_format($ov['scores'] ?? 0) }} scores analysed
            @if(isset($cp['rate'])) · score entry {{ $pct($cp['rate']) }} complete @endif</td>
    </tr>
    @endunless
</table>

@if($empty)
    <div class="note"><b>No scores have been entered yet</b> for {{ $m['scope'] ?? 'this scope' }} in {{ $m['term'] ?? '' }} {{ $m['session'] ?? '' }}. The performance analysis will be available once score sheets are filled. The score-entry status below shows what is outstanding.</div>
@else

{{-- ── 1. EXECUTIVE SUMMARY ─────────────────────────────────── --}}
<h2><span class="n">{{ ++$sec }}.</span> Executive Summary</h2>
<table class="kpis">
    <tr>
        <td><div class="v">{{ $pct($ov['average'] ?? null) }}</div><div class="l">Average score</div></td>
        <td><div class="v">{{ $pct($ov['pass_rate'] ?? null) }}</div><div class="l">Pass rate (papers)</div></td>
        <td><div class="v">{{ $pct($ov['credit_rate'] ?? null) }}</div><div class="l">Credit rate</div></td>
        <td><div class="v">{{ $pct($ov['distinction_rate'] ?? null) }}</div><div class="l">Distinctions (A)</div></td>
    </tr>
    <tr>
        <td><div class="v">{{ $ov['clean_pass'] ?? 0 }} <span class="small muted">/ {{ $ov['students'] ?? 0 }}</span></div><div class="l">Passed every subject ({{ $pct($ov['clean_pass_rate'] ?? null) }})</div></td>
        <td><div class="v">{{ number_format($ov['failed_papers'] ?? 0) }}</div><div class="l">Failed papers</div></td>
        <td><div class="v">{{ $pct($ov['highest'] ?? null) }}</div><div class="l">Highest subject score</div></td>
        <td><div class="v">{{ $pct($ov['lowest'] ?? null) }}</div><div class="l">Lowest subject score</div></td>
    </tr>
</table>

@if($commentary->isNotEmpty())
    <h3>Analyst’s commentary</h3>
    <ul class="commentary" style="page-break-before:auto">
        @foreach($commentary as $l)
            @php $lab = ['success' => 'Highlight', 'warn' => 'Notice', 'danger' => 'Alert', 'info' => 'Analysis', 'insight' => 'Insight'][$l['t']] ?? ''; @endphp
            <li><span class="tag t-{{ $l['t'] }}">{{ strtoupper($lab) }}</span> {{ trim(preg_replace('/[\x{1F000}-\x{1FFFF}\x{2600}-\x{26A0}\x{26A2}-\x{27BF}\x{FE0F}\x{200D}]/u', '', $l['text'])) }}</li>
        @endforeach
    </ul>
@endif

<table style="width:100%;border-collapse:collapse"><tr>
    <td style="width:50%;vertical-align:top;padding-right:6pt">
        <div class="avoid"><h3>Grade distribution</h3>
        <table class="grid">
            <thead><tr><th class="c" style="width:14%">Grade</th><th class="r" style="width:16%">Papers</th><th class="r" style="width:16%">Share</th><th></th></tr></thead>
            @foreach($d['grade_dist'] ?? [] as $g)
                <tr><td class="c b">{{ $g['grade'] }}</td><td class="r">{{ $g['count'] }}</td><td class="r">{{ $pct($g['pct']) }}</td>
                    <td style="vertical-align:middle"><div class="bar {{ $g['grade'] === 'F' ? 'red' : ($g['grade'] === 'A' ? 'gold' : '') }}"><div style="width:{{ min(100, (float) $g['pct']) }}%"></div></div></td></tr>
            @endforeach
        </table></div>
    </td>
    <td style="width:50%;vertical-align:top;padding-left:6pt">
        <div class="avoid"><h3>Score spread</h3>
        @php $hmax = max(1, collect($d['histogram'] ?? [])->max('count')); @endphp
        <table class="grid">
            <thead><tr><th style="width:22%">Range</th><th class="r" style="width:16%">Papers</th><th></th></tr></thead>
            @foreach($d['histogram'] ?? [] as $h)
                <tr><td>{{ $h['label'] }}</td><td class="r">{{ $h['count'] }}</td><td style="vertical-align:middle"><div class="bar"><div style="width:{{ round($h['count'] / $hmax * 100) }}%"></div></div></td></tr>
            @endforeach
        </table></div>
    </td>
</tr></table>

{{-- ── 2. TOP PERFORMERS ─────────────────────────────────────── --}}
<h2><span class="n">{{ ++$sec }}.</span> Top Performers</h2>
<h3>Best students ({{ ($m['scope'] ?? '') === 'Whole school' ? 'whole school' : $m['scope'] }})</h3>
<table class="grid">
    <thead><tr><th class="c" style="width:6%">Pos.</th><th>Student</th><th style="width:13%">Adm. No.</th><th style="width:11%">Class</th><th class="r" style="width:8%">Average</th><th class="c" style="width:7%">A’s</th><th style="width:22%">Best subject</th><th class="r" style="width:8%">Lowest</th></tr></thead>
    @foreach($d['top_students'] ?? [] as $i => $s)
        <tr><td class="c b">{{ $ord($i + 1) }}</td><td class="b">{{ $s['name'] }}</td><td>{{ $s['adm'] }}</td><td>{{ $s['class'] }}</td>
            <td class="r {{ $tone($s['avg']) }}">{{ $num($s['avg']) }}</td><td class="c">{{ $s['a_count'] }}/{{ $s['subjects'] }}</td>
            <td>{{ $s['best']['subject'] ?? '—' }} ({{ $num($s['best']['score'] ?? null) }})</td><td class="r">{{ $num($s['lowest']) }}</td></tr>
    @endforeach
</table>

@if(!empty($d['class_leaders']))
    <div class="avoid"><h3>Class leaders</h3>
    <table class="grid">
        <thead><tr><th style="width:16%">Class</th><th>1st in class</th><th class="r" style="width:10%">Average</th><th>2nd in class</th><th class="r" style="width:10%">Average</th></tr></thead>
        @foreach($d['class_leaders'] as $c)
            <tr><td class="b">{{ $c['class'] }}</td>
                <td>{{ $c['leader']['name'] ?? '—' }}</td><td class="r {{ $tone($c['leader']['avg'] ?? null) }}">{{ $num($c['leader']['avg'] ?? null) }}</td>
                <td>{{ $c['runner_up']['name'] ?? '—' }}</td><td class="r">{{ $num($c['runner_up']['avg'] ?? null) }}</td></tr>
        @endforeach
    </table></div>
@endif

@if(!empty($d['subject_stars']))
    <div class="avoid"><h3>Highest score in each subject</h3>
    <table class="grid">
        <thead><tr><th>Subject</th><th>Student</th><th style="width:16%">Class</th><th class="r" style="width:10%">Score</th></tr></thead>
        @foreach($d['subject_stars'] as $s)
            <tr><td>{{ $s['subject'] }}</td><td class="b">{{ $s['name'] }}</td><td>{{ $s['class'] }}</td><td class="r good">{{ $num($s['score']) }}</td></tr>
        @endforeach
    </table></div>
@endif

{{-- ── 3. STUDENTS NEEDING SUPPORT ──────────────────────────── --}}
<h2><span class="n">{{ ++$sec }}.</span> Failures and Students Needing Support</h2>
@if(!empty($d['causes']))
    <div class="avoid"><h3>Why papers were failed</h3>
    <table class="grid">
        <thead><tr><th>Pattern</th><th>What it means</th><th class="r" style="width:10%">Papers</th><th class="r" style="width:10%">Share</th></tr></thead>
        @foreach($d['causes'] as $c)
            <tr><td class="b">{{ $c['label'] }}</td><td>{{ $c['hint'] }}</td><td class="r">{{ $c['count'] }}</td><td class="r">{{ $pct($c['pct']) }}</td></tr>
        @endforeach
    </table></div>
@endif

@if(!empty($d['at_risk']))
    <h3>Students at risk ({{ count($d['at_risk']) }})</h3>
    <table class="grid">
        <thead><tr><th class="c" style="width:4%">#</th><th style="width:17%">Student</th><th style="width:10%">Class</th><th class="r" style="width:7%">Avg.</th><th class="c" style="width:6%">Fails</th><th>Failed subjects (score · teacher)</th><th style="width:24%">Diagnosis</th></tr></thead>
        @foreach($d['at_risk'] as $i => $s)
            <tr><td class="c">{{ $i + 1 }}</td><td class="b">{{ $s['name'] }}<div class="small muted">{{ $s['adm'] }}</div></td><td>{{ $s['class'] }}</td>
                <td class="r poor">{{ $num($s['avg']) }}</td><td class="c">{{ $s['fails'] }}/{{ $s['subjects'] }}</td>
                <td class="small">@foreach($s['failed_subjects'] ?? [] as $f){{ $f['subject'] }} ({{ $num($f['score']) }}@if(!empty($f['teacher'])) · {{ $f['teacher'] }}@endif)@if(!$loop->last); @endif @endforeach</td>
                <td class="small">{{ $s['diagnosis'] ?? '' }}</td></tr>
        @endforeach
    </table>
@else
    <p class="muted">No student is currently at risk.</p>
@endif

{{-- ── 4. SUBJECTS ───────────────────────────────────────────── --}}
<h2><span class="n">{{ ++$sec }}.</span> Subject Analysis</h2>
<table class="grid">
    <thead><tr><th>Subject</th><th class="r" style="width:9%">Entries</th><th class="r" style="width:10%">Average</th><th class="r" style="width:10%">Pass rate</th><th class="r" style="width:8%">Fails</th><th class="r" style="width:9%">Fail rate</th><th class="r" style="width:9%">A rate</th><th style="width:16%">Pass rate</th></tr></thead>
    @foreach(collect($d['subjects'] ?? [])->sortByDesc('average') as $s)
        <tr><td class="b">{{ $s['subject'] }}</td><td class="r">{{ $s['entries'] }}</td><td class="r {{ $tone($s['average']) }}">{{ $num($s['average']) }}</td>
            <td class="r">{{ $pct($s['pass_rate']) }}</td><td class="r">{{ $s['fails'] }}</td><td class="r">{{ $pct($s['fail_rate']) }}</td><td class="r">{{ $pct($s['a_rate']) }}</td>
            <td style="vertical-align:middle"><div class="bar {{ (float) $s['pass_rate'] < 50 ? 'red' : '' }}"><div style="width:{{ min(100, (float) $s['pass_rate']) }}%"></div></div></td></tr>
    @endforeach
</table>

@if(!empty($d['most_failed']))
    <h3>Most failed subjects — where the failures are</h3>
    @foreach(array_slice($d['most_failed'], 0, 5) as $s)
        <div class="avoid box">
            <b>{{ $loop->iteration }}. {{ $s['subject'] }}</b> — {{ $s['fails'] }} of {{ $s['entries'] }} papers failed ({{ $pct($s['fail_rate']) }}), average {{ $num($s['average']) }}.
            @if(!empty($s['by_class']))
                <table class="grid" style="margin-top:4pt;margin-bottom:0">
                    <thead><tr><th style="width:14%">Class</th><th style="width:18%">Subject teacher</th><th class="c" style="width:7%">Failed</th><th>Students (score)</th></tr></thead>
                    @foreach($s['by_class'] as $bc)
                        <tr><td>{{ $bc['class'] }}</td><td>{{ $bc['teacher'] ?? '—' }}</td><td class="c">{{ $bc['count'] }}</td>
                            <td class="small">@foreach($bc['students'] ?? [] as $st){{ $st['name'] }} ({{ $num($st['score']) }})@if(!$loop->last), @endif @endforeach</td></tr>
                    @endforeach
                </table>
            @endif
        </div>
    @endforeach
@endif

{{-- ── 5. TEACHERS & CLASSES ─────────────────────────────────── --}}
<h2><span class="n">{{ ++$sec }}.</span> Teachers and Classes</h2>
@if(!empty($d['teachers']['all']))
    <h3>Subject teachers’ results</h3>
    <table class="grid">
        <thead><tr><th class="c" style="width:5%">#</th><th style="width:20%">Teacher</th><th class="r" style="width:8%">Entries</th><th class="r" style="width:9%">Average</th><th class="r" style="width:9%">Pass rate</th><th class="r" style="width:7%">Fails</th><th>Subjects and classes (average · pass rate)</th></tr></thead>
        @foreach(collect($d['teachers']['all'])->sortByDesc('average')->values() as $i => $t)
            <tr><td class="c">{{ $i + 1 }}</td><td class="b">{{ $t['teacher'] }}</td><td class="r">{{ $t['entries'] }}</td><td class="r {{ $tone($t['average']) }}">{{ $num($t['average']) }}</td>
                <td class="r">{{ $pct($t['pass_rate']) }}</td><td class="r">{{ $t['fails'] }}</td>
                <td class="small">@foreach($t['loads'] ?? [] as $l){{ $l['label'] }} ({{ $num($l['average']) }} · {{ $pct($l['pass_rate']) }})@if(!$loop->last); @endif @endforeach</td></tr>
        @endforeach
    </table>
@endif

@if(!empty($d['classes']))
    <div class="avoid"><h3>Class performance</h3>
    <table class="grid">
        <thead><tr><th>Class</th><th class="r" style="width:12%">Students</th><th class="r" style="width:12%">Average</th><th class="r" style="width:12%">Pass rate</th><th class="r" style="width:16%">Passed all subjects</th><th class="r" style="width:12%">At risk</th></tr></thead>
        @foreach(collect($d['classes'])->sortByDesc('average') as $c)
            <tr><td class="b">{{ $c['class'] }}</td><td class="r">{{ $c['students'] }}</td><td class="r {{ $tone($c['average']) }}">{{ $num($c['average']) }}</td><td class="r">{{ $pct($c['pass_rate']) }}</td><td class="r">{{ $c['clean'] }}</td><td class="r {{ $c['at_risk'] ? 'poor' : '' }}">{{ $c['at_risk'] }}</td></tr>
        @endforeach
    </table></div>
@endif

@if(!empty($d['gender']))
    <div class="avoid"><h3>Performance by gender</h3>
    <table class="grid">
        <thead><tr><th style="width:14%">Gender</th><th class="r" style="width:11%">Students</th><th class="r" style="width:11%">Average</th><th class="r" style="width:18%">Passed all subjects</th><th>Best student</th></tr></thead>
        @foreach($d['gender'] as $g)
            <tr><td class="b">{{ $g['gender'] }}</td><td class="r">{{ $g['students'] }}</td><td class="r">{{ $num($g['average']) }}</td><td class="r">{{ $pct($g['clean_rate']) }}</td>
                <td>@if(!empty($g['top'])){{ $g['top']['name'] }} ({{ $g['top']['class'] }}, {{ $num($g['top']['avg']) }})@else — @endif</td></tr>
        @endforeach
    </table></div>
@endif

{{-- ── 6. TREND ──────────────────────────────────────────────── --}}
@if(!empty($d['trend']['available']))
    @php $tr = $d['trend']; @endphp
    <h2><span class="n">{{ ++$sec }}.</span> Progress Since {{ $tr['label'] }}</h2>
    <p>{{ $tr['compared'] }} students were compared with {{ $tr['label'] }}: <b class="good">{{ $tr['improved'] }} improved</b>, <b class="poor">{{ $tr['declined'] }} declined</b>; the average change is <b>{{ ($tr['avg_delta'] > 0 ? '+' : '') . $num($tr['avg_delta']) }} points</b>.</p>
    <table style="width:100%;border-collapse:collapse"><tr>
        <td style="width:50%;vertical-align:top;padding-right:6pt">
            <div class="avoid"><h3>Most improved</h3>
            <table class="grid"><thead><tr><th>Student</th><th style="width:22%">Class</th><th class="r" style="width:13%">Before</th><th class="r" style="width:13%">Now</th><th class="r" style="width:13%">Change</th></tr></thead>
                @forelse($tr['improvers'] ?? [] as $s)<tr><td>{{ $s['name'] }}</td><td>{{ $s['class'] }}</td><td class="r">{{ $num($s['from']) }}</td><td class="r">{{ $num($s['to']) }}</td><td class="r good">+{{ $num($s['delta']) }}</td></tr>
                @empty<tr><td colspan="5" class="muted">None</td></tr>@endforelse
            </table></div>
        </td>
        <td style="width:50%;vertical-align:top;padding-left:6pt">
            <div class="avoid"><h3>Largest declines</h3>
            <table class="grid"><thead><tr><th>Student</th><th style="width:22%">Class</th><th class="r" style="width:13%">Before</th><th class="r" style="width:13%">Now</th><th class="r" style="width:13%">Change</th></tr></thead>
                @forelse($tr['decliners'] ?? [] as $s)<tr><td>{{ $s['name'] }}</td><td>{{ $s['class'] }}</td><td class="r">{{ $num($s['from']) }}</td><td class="r">{{ $num($s['to']) }}</td><td class="r poor">{{ $num($s['delta']) }}</td></tr>
                @empty<tr><td colspan="5" class="muted">None</td></tr>@endforelse
            </table></div>
        </td>
    </tr></table>
@endif

{{-- ── 7. SCHOLARSHIPS ───────────────────────────────────────── --}}
@if(!empty($d['scholarships']))
    @foreach($d['scholarships'] as $sch)
        <div class="avoid">@if($loop->first)<h2><span class="n">{{ ++$sec }}.</span> Scholarship and Award Recommendations</h2>@endif<h3>{{ $sch['label'] }} <span class="muted small" style="font-weight:normal">— {{ $sch['criteria'] }}</span></h3>
        @if(!empty($sch['students']))
            <table class="grid">
                <thead><tr><th class="c" style="width:5%">#</th><th>Student</th><th style="width:16%">Class</th><th class="r" style="width:11%">Average</th><th class="r" style="width:13%">Lowest score</th><th class="c" style="width:10%">A’s</th></tr></thead>
                @foreach($sch['students'] as $i => $s)
                    <tr><td class="c">{{ $i + 1 }}</td><td class="b">{{ $s['name'] }}</td><td>{{ $s['class'] }}</td><td class="r good">{{ $num($s['avg']) }}</td><td class="r">{{ $num($s['lowest']) }}</td><td class="c">{{ $s['a_count'] }}/{{ $s['subjects'] }}</td></tr>
                @endforeach
            </table>
        @else
            <p class="muted">No student meets these criteria this term.</p>
        @endif</div>
    @endforeach
    <p class="small muted">Recommendations are based on this term’s scores only. Final awards should also consider conduct, attendance and the school’s scholarship policy.</p>
@endif
@endif {{-- /not empty --}}

{{-- ── SCORE ENTRY STATUS ────────────────────────────────────── --}}
@if(!empty($cp))
<div class="avoid">    <h2><span class="n">{{ ++$sec }}.</span> Score Entry Status</h2>
    <table class="kpis">
        <tr>
            <td><div class="v">{{ $pct($cp['rate'] ?? 0) }}</div><div class="l">Scores entered ({{ number_format($cp['entered'] ?? 0) }} of {{ number_format($cp['expected'] ?? 0) }})</div></td>
            <td><div class="v">{{ $cp['sheets_complete'] ?? 0 }} <span class="small muted">/ {{ $cp['sheets_total'] ?? 0 }}</span></div><div class="l">Score sheets complete</div></td>
            <td><div class="v">{{ $cp['sheets_partial'] ?? 0 }}</div><div class="l">Sheets partly filled</div></td>
            <td><div class="v">{{ $cp['sheets_not_started'] ?? 0 }}</div><div class="l">Sheets not started</div></td>
        </tr>
    </table></div>

    @php $tOut = collect($cp['teachers'] ?? [])->filter(fn ($t) => ($t['missing'] ?? 0) > 0)->values(); @endphp
    @if($tOut->isNotEmpty())
        <div class="avoid"><h3>Subject teachers with outstanding scores</h3>
        <table class="grid">
            <thead><tr><th class="c" style="width:5%">#</th><th style="width:20%">Teacher</th><th class="r" style="width:9%">Missing</th><th>Score sheets (subject · class — status)</th></tr></thead>
            @foreach($tOut as $i => $t)
                <tr><td class="c">{{ $i + 1 }}</td><td class="b">{{ $t['teacher'] }}</td><td class="r poor">{{ $t['missing'] }}</td>
                    <td class="small">@foreach(collect($t['sheets'] ?? [])->where('status', '!=', 'complete') as $sh){{ $sh['subject'] }} · {{ $sh['class'] }} — {{ $sh['status'] === 'not_started' ? 'not started' : $sh['entered'] . '/' . $sh['expected'] . ' entered' }}@if(!$loop->last); @endif @endforeach</td></tr>
            @endforeach
        </table></div>
    @endif

    @if(!empty($cp['classes_no_scores']))
        <div class="avoid"><h3>Classes with no scores at all</h3>
        <table class="grid">
            <thead><tr><th>Class</th><th class="r" style="width:14%">Students</th><th class="r" style="width:14%">Subjects</th><th class="r" style="width:20%">Sheets not started</th></tr></thead>
            @foreach($cp['classes_no_scores'] as $c)
                <tr><td class="b">{{ $c['class'] }}</td><td class="r">{{ $c['students'] }}</td><td class="r">{{ $c['subjects'] }}</td><td class="r">{{ $c['not_started'] }}</td></tr>
            @endforeach
        </table></div>
    @endif

    @if(!empty($cp['students_no_scores']))
        <div class="{{ count($cp['students_no_scores']) <= 25 ? 'avoid' : '' }}">
        <h3>Students with no scores ({{ count($cp['students_no_scores']) }})</h3>
        <table class="grid">
            <thead><tr><th class="c" style="width:5%">#</th><th>Student</th><th style="width:18%">Adm. No.</th><th style="width:16%">Class</th><th class="r" style="width:18%">Subjects registered</th></tr></thead>
            @foreach($cp['students_no_scores'] as $i => $s)
                <tr><td class="c">{{ $i + 1 }}</td><td>{{ $s['name'] }}</td><td>{{ $s['adm'] }}</td><td>{{ $s['class'] }}</td><td class="r">{{ $s['registered'] ?? '—' }}</td></tr>
            @endforeach
        </table></div>
    @endif

    @if(!empty($cp['students_no_subjects']))
        <div class="{{ count($cp['students_no_subjects']) <= 25 ? 'avoid' : '' }}">
        <h3>Students not registered for any subject ({{ count($cp['students_no_subjects']) }})</h3>
        <table class="grid">
            <thead><tr><th class="c" style="width:5%">#</th><th>Student</th><th style="width:22%">Adm. No.</th><th style="width:20%">Class</th></tr></thead>
            @foreach($cp['students_no_subjects'] as $i => $s)
                <tr><td class="c">{{ $i + 1 }}</td><td>{{ $s['name'] }}</td><td>{{ $s['adm'] }}</td><td>{{ $s['class'] }}</td></tr>
            @endforeach
        </table></div>
    @endif
@endif

{{-- ── RECOMMENDATIONS ──────────────────────────────────────── --}}
@if(!empty($d['recommendations']))
    <div class="avoid"><h2><span class="n">{{ ++$sec }}.</span> Recommended Actions</h2>
    <div class="box">
        <ol class="recs">
            @foreach($d['recommendations'] as $r)<li>{{ $r }}</li>@endforeach
        </ol>
    </div></div>
@endif

<p class="small muted" style="margin-top:8pt">This report was generated by the school portal’s academic analyst from the scores entered as at {{ $generatedAt }}. Figures change as score sheets are completed or corrected.</p>

<table class="sign">
    <tr>
        <td><div class="sign-line">Prepared by<br><b>{{ $preparedBy }}</b></div></td>
        <td class="c stamp">@if($stamp)<img src="{{ $stamp }}" alt="Stamp">@endif</td>
        <td><div class="sign-line">Principal’s signature &amp; date</div></td>
    </tr>
</table>

</body>
</html>
