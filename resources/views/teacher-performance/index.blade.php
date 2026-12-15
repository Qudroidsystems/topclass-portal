{{-- resources/views/teacher-performance/index.blade.php --}}
@extends('layouts.master')

@section('content')
<div class="main-content">
@include('teacher-performance.partials.styles')

<div class="page-content">
<div class="container-fluid tp">

    <div class="tp-hero">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
            <div>
                <h1><i class="ri-medal-2-line me-2"></i>Teacher Performance</h1>
                <p>Results, attendance, punctuality, lecture quality, lesson notes, e-learning and duties — scored and ranked.</p>
            </div>
            <div class="d-flex gap-2 flex-wrap align-items-center">
                <select class="form-select" id="tpSession">@foreach($sessions as $s)<option value="{{ $s->id }}" @selected($s->id == $sessionId)>{{ $s->session }}</option>@endforeach</select>
                <select class="form-select" id="tpTerm">@foreach($terms as $t)<option value="{{ $t->id }}" @selected($t->id == $termId)>{{ $t->term }}</option>@endforeach</select>
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap mt-3">
            @if($canRecord)
                <button class="tp-btn glass" type="button" onclick="TP.openObservation()"><i class="ri-presentation-line"></i> Record lesson observation</button>
                <button class="tp-btn glass" type="button" onclick="TP.openCheck()"><i class="ri-door-open-line"></i> Record lesson check</button>
            @endif
            @canany(['Manage teacher-appraisal', 'Review teacher-appraisal'])
                <a class="tp-btn glass" href="{{ route('appraisals.index') }}"><i class="ri-survey-line"></i> Appraisals</a>
            @endcanany
            <button class="tp-btn glass" type="button" data-bs-toggle="collapse" data-bs-target="#tpHow"><i class="ri-information-line"></i> How scores work</button>
        </div>
    </div>

    <div class="collapse" id="tpHow">
        <div class="tp-card">
            <h5><i class="ri-information-line"></i>How the composite score is built</h5>
            <div class="row g-3">
                @foreach($metrics as $m)
                    <div class="col-md-6 col-xl-4"><div class="d-flex gap-2"><i class="{{ $m['icon'] }}" style="color:var(--indigo);font-size:18px"></i>
                        <div><b>{{ $m['label'] }}</b> <span class="tp-badge">{{ $m['weight'] }}%</span><div class="text-muted" style="font-size:12.5px">{{ $m['about'] }}</div></div></div></div>
                @endforeach
            </div>
            <p class="text-muted mt-3 mb-0" style="font-size:12.5px">Every metric is scored 0–100. A metric with no data for a teacher (for example no observations yet) is left out and the remaining weights are re-balanced. Ratings: 85+ Outstanding · 70+ Exceeds · 55+ Meets · 40+ Needs improvement · below 40 Unsatisfactory.</p>
        </div>
    </div>

    <div id="tpKpis" class="tp-kpis"></div>

    <div class="tp-card">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
            <h5 class="mb-0"><i class="ri-trophy-line"></i>League table <small id="tpCount"></small></h5>
            <input type="search" id="tpFilter" class="form-control form-control-sm" style="max-width:240px" placeholder="Filter teachers…">
        </div>
        <div style="overflow-x:auto;max-height:70vh">
            <table class="tp-table" id="tpTable"><thead></thead><tbody><tr><td><div class="tp-skel" style="height:300px"></div></td></tr></tbody></table>
        </div>
    </div>
</div>
</div>

{{-- Scorecard --}}
<div class="modal fade" id="tpCardModal" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content tp" style="border-radius:18px">
    <div class="modal-body" id="tpCardBody" style="background:#f5f6fb"></div>
</div></div></div>

{{-- Observation --}}
<div class="modal fade" id="tpObsModal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content tp" style="border-radius:18px">
    <form id="tpObsForm">
    <div class="modal-header"><h5 class="modal-title syne"><i class="ri-presentation-line me-1"></i> Lesson observation</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label">Teacher</label><select class="form-select tp-teacher" name="teacher_id" required></select></div>
            <div class="col-md-6"><label class="form-label">Date observed</label><input type="date" class="form-control" name="observed_on" required max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}"></div>
            <div class="col-md-6"><label class="form-label">Class & subject</label><select class="form-select tp-load"><option value="">—</option></select></div>
            <div class="col-md-6"><label class="form-label">Topic taught</label><input class="form-control" name="topic" maxlength="255"></div>
            <div class="col-md-6"><label class="form-label">Minutes late to class <span class="text-muted">(0 if on time)</span></label><input type="number" min="0" max="300" class="form-control" name="minutes_late"></div>
        </div>
        <hr>
        <div class="d-flex justify-content-between align-items-center mb-2"><b>Ratings</b><span class="text-muted" style="font-size:12.5px">1 poor · 2 fair · 3 good · 4 very good · 5 excellent</span></div>
        @foreach($criteria as $key => $label)
            <div class="d-flex justify-content-between align-items-center py-2" style="border-bottom:1px dashed var(--line)">
                <span>{{ $label }}</span>
                <div class="tp-stars" data-key="{{ $key }}">@for($i = 1; $i <= 5; $i++)<button type="button" data-v="{{ $i }}">{{ $i }}</button>@endfor</div>
            </div>
        @endforeach
        <div class="mt-2 text-end" style="font-size:13px">Overall: <b id="tpObsOverall">—</b></div>
        <div class="row g-3 mt-1">
            <div class="col-md-6"><label class="form-label">Strengths seen</label><textarea class="form-control" rows="3" name="strengths"></textarea></div>
            <div class="col-md-6"><label class="form-label">Areas to improve</label><textarea class="form-control" rows="3" name="improvements"></textarea></div>
            <div class="col-12"><label class="form-label">Other comments</label><textarea class="form-control" rows="2" name="comments"></textarea></div>
            <div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" name="shared_with_teacher" value="1" id="tpShare" checked><label class="form-check-label" for="tpShare">Let the teacher see this observation on their My Appraisal page</label></div>
        </div>
    </div>
    <div class="modal-footer"><button type="button" class="tp-btn" data-bs-dismiss="modal">Cancel</button><button class="tp-btn primary" type="submit"><i class="ri-save-line"></i> Save observation</button></div>
    </form>
</div></div></div>

{{-- Lesson check --}}
<div class="modal fade" id="tpChkModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content tp" style="border-radius:18px">
    <form id="tpChkForm">
    <div class="modal-header"><h5 class="modal-title syne"><i class="ri-door-open-line me-1"></i> Lesson attendance check</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
        <div class="row g-3">
            <div class="col-12"><label class="form-label">Teacher</label><select class="form-select tp-teacher" name="teacher_id" required></select></div>
            <div class="col-6"><label class="form-label">Date</label><input type="date" class="form-control" name="check_date" required max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}"></div>
            <div class="col-6"><label class="form-label">Period</label><input class="form-control" name="period" placeholder="e.g. 3rd period" maxlength="60"></div>
            <div class="col-12"><label class="form-label">Class & subject</label><select class="form-select tp-load"><option value="">—</option></select></div>
            <div class="col-12"><label class="form-label">What did you find?</label>
                <div class="tp-pills">@foreach($checkStatuses as $k => $label)<label><input type="radio" name="status" value="{{ $k }}" @checked($k === 'taught')><span>{{ $label }}</span></label>@endforeach</div></div>
            <div class="col-6 tp-late" style="display:none"><label class="form-label">Minutes late</label><input type="number" min="0" max="300" class="form-control" name="minutes_late"></div>
            <div class="col-12"><label class="form-label">Note</label><input class="form-control" name="note" maxlength="500"></div>
        </div>
    </div>
    <div class="modal-footer"><button type="button" class="tp-btn" data-bs-dismiss="modal">Cancel</button><button class="tp-btn primary" type="submit"><i class="ri-save-line"></i> Save check</button></div>
    </form>
</div></div></div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
window.TP = (function () {
    const URLS = {
        leaderboard: @json(route('teacher-performance.leaderboard')),
        scorecard:   @json(route('teacher-performance.scorecard', ['teacher' => '__T__'])),
        options:     @json(route('teacher-performance.options', ['teacher' => '__T__'])),
        obsStore:    @json(route('teacher-performance.observations.store')),
        obsDel:      @json(route('teacher-performance.observations.destroy', ['id' => '__ID__'])),
        chkStore:    @json(route('teacher-performance.lesson-checks.store')),
        chkDel:      @json(route('teacher-performance.lesson-checks.destroy', ['id' => '__ID__'])),
        page:        @json(route('teacher-performance.index')),
    };
    const METRICS = @json($metrics);
    const CRITERIA = @json($criteria);
    const STATUS = @json($checkStatuses);
    const CAN_RECORD = @json($canRecord);
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || @json(csrf_token());
    let INITIAL = @json($initialTeacher);

    const $ = (s, r = document) => r.querySelector(s);
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const initials = n => String(n || '?').replace(/^(mrs?|miss|ms|dr|prof)\.?\s+/i, '').split(' ').filter(Boolean).slice(0, 2).map(w => w[0]).join('').toUpperCase();
    const hue = s => Math.max(0, Math.min(130, (s - 30) / 60 * 130));
    const bg = s => s == null ? '#f4f5fa' : `hsl(${hue(s)},72%,92%)`;
    const fg = s => s == null ? '#94a0b8' : `hsl(${hue(s)},70%,28%)`;
    const ratingClass = r => r ? 'r-' + r.split(' ')[0] : '';
    const period = () => `termid=${$('#tpTerm').value}&sessionid=${$('#tpSession').value}`;
    const api = (url, opts = {}) => fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': CSRF, ...(opts.body ? { 'Content-Type': 'application/json' } : {}) }, ...opts })
        .then(r => r.json().then(j => { if (!r.ok) throw new Error(j.message || Object.values(j.errors || {})[0]?.[0] || 'Request failed'); return j; }));
    const toast = (msg, icon = 'success') => window.Swal ? Swal.fire({ toast: true, position: 'top-end', timer: 2200, showConfirmButton: false, icon, title: msg }) : alert(msg);

    let data = [], sortKey = 'rank', sortDir = 1, charts = {};
    const chart = (id, cfg) => { if (charts[id]) charts[id].destroy(); const el = document.getElementById(id); if (el) charts[id] = new Chart(el, cfg); };

    // ── League table ───────────────────────────────────────────────────
    function load() {
        $('#tpTable tbody').innerHTML = '<tr><td colspan="20"><div class="tp-skel" style="height:280px"></div></td></tr>';
        api(URLS.leaderboard + '?' + period()).then(j => {
            data = j.teachers || [];
            renderKpis(); renderTable(); fillTeacherSelects();
            if (INITIAL) { openCard(INITIAL); INITIAL = null; }
        }).catch(e => $('#tpTable tbody').innerHTML = `<tr><td class="text-danger p-4">${esc(e.message)}</td></tr>`);
    }

    function renderKpis() {
        const scored = data.filter(t => t.composite != null);
        const avg = scored.length ? (scored.reduce((a, t) => a + t.composite, 0) / scored.length).toFixed(1) : '—';
        const count = r => scored.filter(t => t.rating === r).length;
        const top = scored[0];
        $('#tpKpis').innerHTML = [
            [data.length, 'Teachers this term', 'var(--indigo)'],
            [avg, 'Average composite', 'var(--cyan)'],
            [count('Outstanding') + count('Exceeds expectations'), 'Outstanding / exceeding', 'var(--green)'],
            [count('Needs improvement') + count('Unsatisfactory'), 'Need support', 'var(--rose)'],
            [top ? esc(top.name) : '—', 'Top performer' + (top ? ` · ${top.composite}` : ''), 'var(--amber)'],
        ].map(([v, l, k], i) => `<div class="tp-kpi rv" style="--i:${i};--k:${k}"><div class="v" style="${String(v).length > 10 ? 'font-size:16px;line-height:1.9' : ''}">${v}</div><div class="l">${l}</div></div>`).join('');
    }

    function renderTable() {
        const q = $('#tpFilter').value.trim().toLowerCase();
        const rows = data.filter(t => !q || t.name.toLowerCase().includes(q)).sort((a, b) => {
            const va = sortKey === 'rank' ? (a.rank ?? 999) : sortKey === 'name' ? a.name : sortKey === 'composite' ? (a.composite ?? -1) : (a.metrics[sortKey]?.score ?? -1);
            const vb = sortKey === 'rank' ? (b.rank ?? 999) : sortKey === 'name' ? b.name : sortKey === 'composite' ? (b.composite ?? -1) : (b.metrics[sortKey]?.score ?? -1);
            return (va > vb ? 1 : va < vb ? -1 : 0) * sortDir * (['rank', 'name'].includes(sortKey) ? 1 : -1);
        });
        $('#tpCount').textContent = `${rows.length} teacher${rows.length === 1 ? '' : 's'} · click a teacher for the full scorecard`;
        $('#tpTable thead').innerHTML = `<tr><th class="sort" data-k="rank">#</th><th class="sort" data-k="name">Teacher</th><th class="sort" data-k="composite">Composite</th><th>Rating</th>
            ${METRICS.map(m => `<th class="sort text-center" data-k="${m.key}" title="${esc(m.label)} — ${esc(m.about)}"><i class="${m.icon}" style="font-size:15px"></i></th>`).join('')}
            <th>Load</th></tr>`;
        $('#tpTable tbody').innerHTML = rows.map((t, i) => `<tr class="click rv" style="--i:${Math.min(i, 20)}" data-id="${t.id}">
            <td style="font-weight:700;color:var(--sub)">${t.rank ?? '—'}</td>
            <td><div class="d-flex gap-2 align-items-center"><div class="tp-av">${esc(initials(t.name))}</div><div><div style="font-weight:600">${esc(t.name)}</div>
                <div style="font-size:11.5px;color:var(--muted)">${t.concerns?.length ? '⚠ ' + esc(t.concerns.join(', ')) : t.strengths?.length ? '★ ' + esc(t.strengths.join(', ')) : ''}</div></div></div></td>
            <td style="min-width:140px"><div class="d-flex align-items-center gap-2"><b style="width:38px">${t.composite ?? '—'}</b><div class="tp-bar" style="flex:1"><span data-w="${t.composite ?? 0}" style="background:${fg(t.composite)}"></span></div></div></td>
            <td>${t.rating ? `<span class="tp-badge ${ratingClass(t.rating)}">${esc(t.rating)}</span>` : '<span class="text-muted">No data</span>'}</td>
            ${METRICS.map(m => { const s = t.metrics[m.key]?.score; return `<td class="text-center"><span class="tp-cell" style="background:${bg(s)};color:${fg(s)}" title="${esc(m.label)}: ${esc(t.metrics[m.key]?.value || 'no data')}">${s == null ? '·' : Math.round(s)}</span></td>`; }).join('')}
            <td style="font-size:12px;color:var(--sub);white-space:nowrap">${t.workload ? `${t.workload.classes} classes · ${t.workload.students} students${t.workload.periods_per_week ? ` · ${t.workload.periods_per_week} periods/wk` : ''}` : ''}</td>
        </tr>`).join('') || '<tr><td colspan="20"><div class="tp-empty"><i class="ri-user-search-line"></i>No teachers have subject assignments for this term.</div></td></tr>';
        requestAnimationFrame(() => document.querySelectorAll('#tpTable .tp-bar span').forEach(s => s.style.width = s.dataset.w + '%'));
        document.querySelectorAll('#tpTable th.sort').forEach(th => th.onclick = () => { sortDir = sortKey === th.dataset.k ? -sortDir : 1; sortKey = th.dataset.k; renderTable(); });
        document.querySelectorAll('#tpTable tr.click').forEach(tr => tr.onclick = () => openCard(+tr.dataset.id));
    }

    // ── Scorecard ──────────────────────────────────────────────────────
    function openCard(id) {
        const modal = bootstrap.Modal.getOrCreateInstance('#tpCardModal');
        $('#tpCardBody').innerHTML = '<div class="tp-skel" style="height:140px;margin-bottom:14px"></div><div class="tp-skel" style="height:360px"></div>';
        modal.show();
        history.replaceState(null, '', URLS.page + `?${period()}&teacher=${id}`);
        api(URLS.scorecard.replace('__T__', id) + '?' + period()).then(c => renderCard(c)).catch(e => $('#tpCardBody').innerHTML = `<div class="text-danger p-4">${esc(e.message)}</div>`);
    }
    document.getElementById('tpCardModal').addEventListener('hidden.bs.modal', () => history.replaceState(null, '', URLS.page + '?' + period()));

    function renderCard(c) {
        let i = 0; const rv = () => `rv" style="--i:${i++}`;
        const M = Object.fromEntries(c.metrics.map(m => [m.key, m]));
        const res = M.results, obs = M.lesson_quality, chk = M.lesson_attendance, pun = M.punctuality, notes = M.lesson_notes, lms = M.lms;
        const ring = (pct, label, color) => { const r = 44, cc = 2 * Math.PI * r, off = cc * (1 - (pct || 0) / 100);
            return `<svg width="112" height="112" viewBox="0 0 112 112"><circle cx="56" cy="56" r="${r}" fill="none" stroke="#eef0f6" stroke-width="10"/>
                <circle cx="56" cy="56" r="${r}" fill="none" stroke="${color}" stroke-width="10" stroke-linecap="round" stroke-dasharray="${cc}" stroke-dashoffset="${cc}" data-off="${off}" transform="rotate(-90 56 56)" style="transition:stroke-dashoffset 1.3s cubic-bezier(.2,.8,.2,1)"/>
                <text x="56" y="52" text-anchor="middle" style="font:800 22px Syne,Outfit,sans-serif;fill:#1b2437">${label}</text><text x="56" y="72" text-anchor="middle" style="font:500 11px Outfit;fill:#94a0b8">of 100</text></svg>`; };

        $('#tpCardBody').innerHTML = `
        <div class="tp-card ${rv()}">
            <div class="d-flex gap-3 align-items-center flex-wrap">
                <div class="tp-av xl">${esc(initials(c.teacher.name))}</div>
                <div style="flex:1;min-width:220px">
                    <h3 class="mb-1" style="font-weight:800">${esc(c.teacher.name)}</h3>
                    <div class="d-flex gap-2 flex-wrap">
                        <span class="tp-badge">${esc(c.term)} ${esc(c.session)}</span>
                        ${c.rank ? `<span class="tp-badge" style="background:#fff4de;color:#92400e"><i class="ri-trophy-line"></i>${c.rank} of ${c.of}</span>` : ''}
                        ${c.rating ? `<span class="tp-badge ${ratingClass(c.rating)}">${esc(c.rating)}</span>` : ''}
                        ${c.workload ? `<span class="tp-badge" style="background:#f1f5f9;color:#475569">${c.workload.subjects} subjects · ${c.workload.classes} classes · ${c.workload.students} students${c.workload.periods_per_week ? ` · ${c.workload.periods_per_week} periods/wk` : ''}</span>` : ''}
                    </div>
                    <div class="mt-2" style="font-size:13px">
                        ${c.strengths.length ? `<span style="color:var(--green)"><i class="ri-thumb-up-line"></i> ${esc(c.strengths.join(', '))}</span>` : ''}
                        ${c.concerns.length ? `<span class="ms-2" style="color:var(--rose)"><i class="ri-error-warning-line"></i> ${esc(c.concerns.join(', '))}</span>` : ''}
                    </div>
                </div>
                <div class="text-center">${ring(c.composite, c.composite ?? '—', fg(c.composite ?? 0))}<div style="font-size:11.5px;color:var(--muted)">school avg ${c.school_avg}</div></div>
                <div class="d-flex flex-column gap-2">
                    ${CAN_RECORD ? `<button class="tp-btn" onclick="TP.openObservation(${c.teacher.id})"><i class="ri-presentation-line"></i> Observe</button>
                    <button class="tp-btn" onclick="TP.openCheck(${c.teacher.id})"><i class="ri-door-open-line"></i> Lesson check</button>` : ''}
                    <button class="tp-btn" data-bs-dismiss="modal"><i class="ri-close-line"></i> Close</button>
                </div>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-lg-7"><div class="tp-card ${rv()} h-100"><h5><i class="ri-list-check-3"></i>Scorecard <small>weight · score · evidence</small></h5>
                ${c.metrics.map(m => `<div class="tp-li"><i class="${m.icon}" style="font-size:18px;color:${m.score == null ? '#cbd5e1' : fg(m.score)}"></i>
                    <div class="grow"><div class="d-flex justify-content-between gap-2"><span class="t">${esc(m.label)} <span class="text-muted" style="font-weight:400;font-size:11.5px">${m.weight}%</span></span>
                    <b style="color:${fg(m.score)}">${m.score ?? '—'}</b></div>
                    <div class="tp-bar my-1"><span data-w="${m.score ?? 0}" style="background:${fg(m.score)}"></span></div>
                    <div class="m">${esc(m.value || 'No data recorded')}</div></div></div>`).join('')}
            </div></div>
            <div class="col-lg-5"><div class="tp-card ${rv()}"><h5><i class="ri-radar-line"></i>Profile</h5><div class="tp-chart" style="height:250px"><canvas id="tpRadar"></canvas></div></div>
                ${c.history.length > 1 ? `<div class="tp-card ${rv()}"><h5><i class="ri-line-chart-line"></i>Term by term</h5><div class="tp-chart" style="height:170px"><canvas id="tpHist"></canvas></div></div>` : ''}
            </div>
        </div>

        ${res?.loads?.length ? `<div class="tp-card ${rv()}"><h5><i class="ri-bar-chart-2-line"></i>Results by class <small>weakest first</small></h5>
            <table class="tp-table"><thead><tr><th>Subject · class</th><th>Students</th><th>Average</th><th>Pass rate</th><th>Failed</th><th style="width:30%"></th></tr></thead><tbody>
            ${res.loads.map(l => `<tr><td style="font-weight:600">${esc(l.label)}</td><td>${l.students}</td><td>${l.average}%</td>
                <td><span class="tp-cell" style="width:auto;padding:0 8px;background:${bg(l.pass_rate)};color:${fg(l.pass_rate)}">${l.pass_rate}%</span></td><td>${l.failed}</td>
                <td><div class="tp-bar"><span data-w="${l.average}" style="background:${fg(l.average)}"></span></div></td></tr>`).join('')}</tbody></table></div>` : ''}

        <div class="row g-3">
            ${obs?.criteria ? `<div class="col-lg-6"><div class="tp-card ${rv()} h-100"><h5><i class="ri-presentation-line"></i>Lecture quality <small>${esc(obs.value)}</small></h5>
                ${obs.criteria.map(k => `<div class="mb-2"><div class="d-flex justify-content-between" style="font-size:13px"><span>${esc(k.label)}</span><b>${k.avg}/5</b></div>
                    <div class="tp-bar"><span data-w="${k.avg / 5 * 100}" style="background:${fg((k.avg - 1) / 4 * 100)}"></span></div></div>`).join('')}
            </div></div>` : ''}
            ${pun?.days?.length ? `<div class="col-lg-6"><div class="tp-card ${rv()} h-100"><h5><i class="ri-time-line"></i>Clock-in record <small>${esc(pun.value)} · late after ${esc(pun.detail.late_after)}</small></h5>
                <div class="d-flex flex-wrap gap-1">${pun.days.map(d => `<span title="${d.date} · ${d.in || 'no time'}" style="width:16px;height:16px;border-radius:4px;background:${d.late ? '#fb7185' : '#34d399'}"></span>`).join('')}</div>
                <div class="mt-2" style="font-size:12px;color:var(--muted)"><span style="color:#10b981">■</span> on time · <span style="color:#f43f5e">■</span> late · ${esc(M.attendance.value || '')}</div>
            </div></div>` : ''}
        </div>

        ${obs?.records?.length ? `<div class="tp-card ${rv()}"><h5><i class="ri-file-list-3-line"></i>Observation reports</h5>
            ${obs.records.map(r => `<div class="tp-li" style="align-items:flex-start"><span class="tp-cell" style="background:${bg((r.overall - 1) / 4 * 100)};color:${fg((r.overall - 1) / 4 * 100)}">${r.overall}</span>
                <div class="grow"><div class="t">${esc(r.date)} · ${esc([r.subject, r.class].filter(Boolean).join(' · '))}${r.topic ? ` — ${esc(r.topic)}` : ''}</div>
                <div class="m">by ${esc(r.observer || '—')}${r.minutes_late ? ` · ${r.minutes_late} min late` : ''}</div>
                ${r.strengths ? `<div style="font-size:13px"><span style="color:var(--green)">Strengths:</span> ${esc(r.strengths)}</div>` : ''}
                ${r.improvements ? `<div style="font-size:13px"><span style="color:var(--amber)">Improve:</span> ${esc(r.improvements)}</div>` : ''}
                ${r.comments ? `<div style="font-size:13px;color:var(--sub)">${esc(r.comments)}</div>` : ''}</div>
                ${CAN_RECORD ? `<button class="tp-btn danger" onclick="TP.del('obs',${r.id},${c.teacher.id})" title="Delete"><i class="ri-delete-bin-line"></i></button>` : ''}</div>`).join('')}</div>` : ''}

        ${chk?.records?.length ? `<div class="tp-card ${rv()}"><h5><i class="ri-door-open-line"></i>Lesson checks <small>${esc(chk.value)}</small></h5>
            ${chk.records.map(r => `<div class="tp-li"><span class="tp-badge" style="${r.status === 'taught' ? 'background:#dcfce7;color:#166534' : r.status === 'absent' ? 'background:#ffe4e6;color:#9f1239' : 'background:#fff4de;color:#92400e'}">${esc(STATUS[r.status] || r.status)}</span>
                <div class="grow"><div class="t">${esc(r.date)}${r.period ? ` · ${esc(r.period)}` : ''} · ${esc([r.subject, r.class].filter(Boolean).join(' · '))}</div>
                <div class="m">${r.minutes_late ? `${r.minutes_late} min late · ` : ''}${esc(r.note || '')}</div></div>
                ${CAN_RECORD ? `<button class="tp-btn danger" onclick="TP.del('chk',${r.id},${c.teacher.id})" title="Delete"><i class="ri-delete-bin-line"></i></button>` : ''}</div>`).join('')}</div>` : ''}

        <div class="row g-3">
            ${notes?.detail ? `<div class="col-md-6"><div class="tp-card ${rv()} h-100"><h5><i class="ri-booklet-line"></i>Lesson notes</h5>
                <div class="d-flex gap-2 flex-wrap">${[['Expected', notes.detail.expected], ['Submitted', notes.detail.submitted], ['Approved', notes.detail.approved], ['Returned', notes.detail.returned], ['Drafts', notes.detail.drafts]]
                    .map(([l, v]) => `<div class="tp-kpi" style="flex:1;min-width:90px;box-shadow:none"><div class="v" style="font-size:20px">${v ?? '—'}</div><div class="l">${l}</div></div>`).join('')}</div></div></div>` : ''}
            ${lms?.detail ? `<div class="col-md-6"><div class="tp-card ${rv()} h-100"><h5><i class="ri-macbook-line"></i>E-learning</h5>
                <div class="d-flex gap-2 flex-wrap">${[['Courses', lms.detail.courses], ['Lessons', lms.detail.lessons], ['Assignments', lms.detail.assignments], ['Quizzes', lms.detail.quizzes], ['Graded', `${lms.detail.graded}/${lms.detail.submissions}`], ['Turnaround', lms.detail.turnaround_days != null ? lms.detail.turnaround_days + 'd' : '—']]
                    .map(([l, v]) => `<div class="tp-kpi" style="flex:1;min-width:90px;box-shadow:none"><div class="v" style="font-size:20px">${v ?? '—'}</div><div class="l">${l}</div></div>`).join('')}</div></div></div>` : ''}
        </div>`;

        requestAnimationFrame(() => {
            document.querySelectorAll('#tpCardBody .tp-bar span').forEach(s => s.style.width = s.dataset.w + '%');
            document.querySelectorAll('#tpCardBody circle[data-off]').forEach(s => s.style.strokeDashoffset = s.dataset.off);
        });
        const withData = c.metrics.filter(m => m.score != null);
        chart('tpRadar', { type: 'radar', data: { labels: withData.map(m => m.label), datasets: [{ label: c.teacher.name, data: withData.map(m => m.score), borderColor: '#4f5bd5', backgroundColor: 'rgba(79,91,213,.18)', pointRadius: 3 }] },
            options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { r: { min: 0, max: 100, ticks: { display: false }, pointLabels: { font: { size: 10.5 } } } } } });
        if (c.history.length > 1) chart('tpHist', { type: 'line', data: { labels: c.history.map(h => h.label), datasets: [
            { label: 'Composite', data: c.history.map(h => h.composite), borderColor: '#7c3aed', tension: .35, pointRadius: 4 },
            { label: 'Results', data: c.history.map(h => h.results), borderColor: '#0ea5e9', borderDash: [5, 4], tension: .35, pointRadius: 3 }] },
            options: { maintainAspectRatio: false, scales: { y: { min: 0, max: 100 } }, plugins: { legend: { labels: { boxWidth: 8, usePointStyle: true } } } } });
    }

    // ── Forms ──────────────────────────────────────────────────────────
    function fillTeacherSelects() {
        document.querySelectorAll('.tp-teacher').forEach(sel => {
            const cur = sel.value;
            sel.innerHTML = '<option value="">Select teacher…</option>' + [...data].sort((a, b) => a.name.localeCompare(b.name)).map(t => `<option value="${t.id}">${esc(t.name)}</option>`).join('');
            if (cur) sel.value = cur;
        });
    }
    function loadOptions(form) {
        const id = form.querySelector('.tp-teacher').value, sel = form.querySelector('.tp-load');
        sel.innerHTML = '<option value="">—</option>';
        if (!id) return;
        api(URLS.options.replace('__T__', id) + '?' + period()).then(list => {
            sel.innerHTML = '<option value="">—</option>' + list.map(o => `<option value="${o.class_id}|${o.subject_id}">${esc(o.label)}</option>`).join('');
        });
    }
    document.querySelectorAll('#tpObsForm .tp-teacher, #tpChkForm .tp-teacher').forEach(s => s.addEventListener('change', e => loadOptions(e.target.form)));

    const ratings = {};
    document.querySelectorAll('#tpObsForm .tp-stars').forEach(g => g.querySelectorAll('button').forEach(b => b.onclick = () => {
        ratings[g.dataset.key] = +b.dataset.v;
        g.querySelectorAll('button').forEach(x => { const on = +x.dataset.v <= +b.dataset.v; x.classList.toggle('on', on); x.style.background = on ? `hsl(${(+b.dataset.v - 1) * 32},70%,50%)` : ''; });
        const vals = Object.values(ratings);
        $('#tpObsOverall').textContent = vals.length ? (vals.reduce((a, v) => a + v, 0) / vals.length).toFixed(2) + ' / 5' : '—';
    }));

    function formBody(form, extra) {
        const fd = Object.fromEntries(new FormData(form).entries());
        const load = form.querySelector('.tp-load').value.split('|');
        return { ...fd, ...extra, schoolclass_id: load[0] || null, subject_id: load[1] || null, termid: $('#tpTerm').value, sessionid: $('#tpSession').value };
    }

    $('#tpObsForm').onsubmit = e => {
        e.preventDefault();
        if (Object.keys(ratings).length < 3) return toast('Rate at least three criteria', 'warning');
        const body = formBody(e.target, { ratings, shared_with_teacher: e.target.shared_with_teacher.checked ? 1 : 0 });
        api(URLS.obsStore, { method: 'POST', body: JSON.stringify(body) }).then(j => {
            toast(j.message); bootstrap.Modal.getInstance('#tpObsModal').hide(); e.target.reset();
            Object.keys(ratings).forEach(k => delete ratings[k]); document.querySelectorAll('#tpObsForm .tp-stars button').forEach(x => { x.classList.remove('on'); x.style.background = ''; });
            $('#tpObsOverall').textContent = '—'; load(); if (body.teacher_id) setTimeout(() => openCard(+body.teacher_id), 300);
        }).catch(err => toast(err.message, 'error'));
    };
    $('#tpChkForm').onsubmit = e => {
        e.preventDefault();
        const body = formBody(e.target, {});
        api(URLS.chkStore, { method: 'POST', body: JSON.stringify(body) }).then(j => {
            toast(j.message); bootstrap.Modal.getInstance('#tpChkModal').hide(); e.target.reset(); load(); setTimeout(() => openCard(+body.teacher_id), 300);
        }).catch(err => toast(err.message, 'error'));
    };
    document.querySelectorAll('#tpChkForm input[name="status"]').forEach(r => r.onchange = () => $('#tpChkForm .tp-late').style.display = $('#tpChkForm input[name="status"]:checked').value === 'late' ? '' : 'none');

    function openForm(modalId, teacherId) {
        bootstrap.Modal.getInstance('#tpCardModal')?.hide();
        const form = document.querySelector(`#${modalId} form`);
        if (teacherId) { form.querySelector('.tp-teacher').value = teacherId; loadOptions(form); }
        bootstrap.Modal.getOrCreateInstance('#' + modalId).show();
    }

    function del(kind, id, teacherId) {
        const go = () => api((kind === 'obs' ? URLS.obsDel : URLS.chkDel).replace('__ID__', id), { method: 'DELETE' }).then(() => { toast('Deleted'); load(); openCard(teacherId); }).catch(e => toast(e.message, 'error'));
        if (window.Swal) Swal.fire({ title: 'Delete this record?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Delete', confirmButtonColor: '#f43f5e' }).then(r => r.isConfirmed && go());
        else if (confirm('Delete this record?')) go();
    }

    $('#tpFilter').oninput = renderTable;
    $('#tpTerm').onchange = $('#tpSession').onchange = () => { history.replaceState(null, '', URLS.page + '?' + period()); load(); };
    load();

    return { openObservation: id => openForm('tpObsModal', id), openCheck: id => openForm('tpChkModal', id), del };
})();
</script>
</div>
@endsection
