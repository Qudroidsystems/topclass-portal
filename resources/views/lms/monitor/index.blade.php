{{-- resources/views/lms/monitor/index.blade.php — Learning Monitor --}}
@extends('layouts.master')

@section('content')
<style>
    .lm { --line: #e8eaf3; --sub: #64748b; --indigo: #4f46e5; }
    .lm-kpis { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; margin-bottom: 16px; }
    @media (max-width: 1199px) { .lm-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    @media (max-width: 575px) { .lm-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .lm-kpi { background: #fff; border: 1px solid var(--line); border-radius: 14px; padding: 14px; position: relative; overflow: hidden; animation: lmIn .4s ease both; animation-delay: calc(var(--i, 0) * 50ms); }
    .lm-kpi::before { content: ""; position: absolute; inset: 0 auto 0 0; width: 4px; background: var(--k, var(--indigo)); }
    .lm-kpi .v { font-weight: 800; font-size: 24px; } .lm-kpi .l { color: var(--sub); font-size: 12.5px; }
    .lm-tabs { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 14px; }
    .lm-tab { border: 1px solid var(--line); background: #fff; border-radius: 30px; padding: 7px 16px; font-size: 13.5px; color: var(--sub); }
    .lm-tab.active { background: var(--indigo); color: #fff; border-color: var(--indigo); }
    .lm-tab .n { background: #fee2e2; color: #b91c1c; border-radius: 10px; padding: 0 7px; font-size: 11px; margin-left: 4px; }
    .lm-tab.active .n { background: rgba(255,255,255,.25); color: #fff; }
    .lm-pane { display: none; } .lm-pane.active { display: block; animation: lmIn .3s ease both; }
    .lm-status { font-size: 11.5px; font-weight: 600; border-radius: 20px; padding: 3px 10px; white-space: nowrap; }
    .st-active { background: #dcfce7; color: #166534; } .st-slipping { background: #fef3c7; color: #92400e; } .st-inactive { background: #fee2e2; color: #991b1b; } .st-never { background: #f1f5f9; color: #475569; }
    .lm-table { width: 100%; font-size: 13.5px; } .lm-table th { color: var(--sub); font-size: 11.5px; text-transform: uppercase; letter-spacing: .3px; padding: 9px 8px; border-bottom: 2px solid var(--line); white-space: nowrap; cursor: pointer; position: sticky; top: 0; background: #fff; z-index: 1; }
    .lm-table td { padding: 9px 8px; border-bottom: 1px solid var(--line); vertical-align: middle; } .lm-table tbody tr:hover td { background: #f8f9ff; }
    .lm-chip { border: 1px solid var(--line); background: #fff; border-radius: 20px; padding: 4px 12px; font-size: 12.5px; }
    .lm-chip.on { border-color: var(--indigo); color: var(--indigo); background: #eef2ff; font-weight: 600; }
    .lm-heat { display: grid; grid-template-columns: 38px repeat(24, 1fr); gap: 3px; font-size: 10.5px; color: var(--sub); }
    .lm-heat div.c { height: 18px; border-radius: 4px; }
    .lm-feed { display: flex; gap: 10px; padding: 9px 0; border-bottom: 1px dashed var(--line); font-size: 13.5px; } .lm-feed:last-child { border-bottom: none; }
    .lm-feed .ic { width: 32px; height: 32px; border-radius: 10px; display: grid; place-items: center; flex: none; }
    .lm-skel { background: linear-gradient(90deg, #eef0f6 25%, #f7f8fc 50%, #eef0f6 75%); background-size: 200% 100%; animation: lmShimmer 1.3s infinite; border-radius: 12px; }
    @keyframes lmIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
    @keyframes lmShimmer { to { background-position: -200% 0; } }
</style>

<div class="main-content"><div class="page-content"><div class="container-fluid lm">
    <x-cb.hero title="Learning Monitor" icon="ri-pulse-line" subtitle="See who is learning, who has gone quiet, and what needs marking — during term and over the holidays.">
        <x-slot name="actions">
            <a href="{{ route('lms.courses.index') }}" class="action-btn btn-go"><i class="ri-book-open-line"></i>Courses</a>
        </x-slot>
    </x-cb.hero>

    <div class="cb-card mb-3"><div class="cb-card-body">
        <div class="row g-2 align-items-end">
            <div class="col-md-4"><label class="form-label small">Courses</label>
                <select class="form-select" id="lmCourse">
                    <option value="">All {{ $isAdmin ? '' : 'my ' }}courses</option>
                    @if($courses->where('holiday', true)->isNotEmpty())<option value="holiday">☀ Holiday programmes only</option>@endif
                    @foreach($courses as $c)<option value="{{ $c['id'] }}" @selected($initialCourse == $c['id'])>{{ $c['holiday'] ? '☀ ' : '' }}{{ $c['title'] }}</option>@endforeach
                </select></div>
            <div class="col-md-3"><label class="form-label small">Period</label>
                <select class="form-select" id="lmPeriod">
                    <option value="7d">Last 7 days</option><option value="30d">Last 30 days</option><option value="term">This term</option>
                    <option value="holiday">Holiday programme window</option><option value="custom">Custom…</option>
                </select></div>
            <div class="col-md-2 lm-custom" style="display:none"><label class="form-label small">From</label><input type="date" class="form-control" id="lmFrom"></div>
            <div class="col-md-2 lm-custom" style="display:none"><label class="form-label small">To</label><input type="date" class="form-control" id="lmTo" max="{{ now()->toDateString() }}"></div>
            <div class="col-md-1"><button class="action-btn btn-primary-cb w-100 justify-content-center" id="lmGo"><i class="ri-refresh-line"></i></button></div>
        </div>
        <div class="small text-muted mt-2" id="lmPeriodLabel"></div>
    </div></div>

    @if($courses->isEmpty())
        <x-cb.card><div class="empty-state"><i class="ri-book-open-line"></i><h6>No courses yet</h6><p>Create a course and enrol students to start tracking learning.</p></div></x-cb.card>
    @else
    <div id="lmKpis" class="lm-kpis">@for($i = 0; $i < 10; $i++)<div class="lm-skel" style="height:78px"></div>@endfor</div>

    <div class="lm-tabs" id="lmTabs">
        <button class="lm-tab active" data-p="learners"><i class="ri-team-line"></i> Learners</button>
        <button class="lm-tab" data-p="activity"><i class="ri-line-chart-line"></i> Activity</button>
        <button class="lm-tab" data-p="grading"><i class="ri-check-double-line"></i> Grading queue <span class="n" id="lmGradeN">0</span></button>
        <button class="lm-tab" data-p="courses"><i class="ri-book-2-line"></i> Courses</button>
    </div>

    <div class="lm-pane active" data-p="learners">
        <div class="cb-card"><div class="cb-card-body">
            <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
                <div class="d-flex gap-1 flex-wrap" id="lmFilters">
                    @foreach(['all' => 'All', 'active' => 'Active', 'slipping' => 'Slipping', 'inactive' => 'Inactive', 'never' => 'Never started'] as $k => $l)
                        <button class="lm-chip {{ $k === 'all' ? 'on' : '' }}" data-f="{{ $k }}">{{ $l }} <span class="text-muted" data-count="{{ $k }}"></span></button>
                    @endforeach
                </div>
                <div class="d-flex gap-2">
                    <input type="search" class="form-control form-control-sm" id="lmSearch" placeholder="Search learner or class…" style="max-width:220px">
                    <button class="action-btn btn-open" id="lmRemindSel" disabled><i class="ri-notification-3-line"></i>Remind selected</button>
                    <button class="action-btn btn-primary-cb" id="lmRemindQuiet"><i class="ri-alarm-warning-line"></i>Nudge inactive</button>
                </div>
            </div>
            <div style="overflow:auto;max-height:65vh">
                <table class="lm-table"><thead><tr>
                    <th style="width:28px"><input type="checkbox" id="lmAll"></th>
                    <th data-s="name">Learner</th><th data-s="status">Status</th><th data-s="days_since">Last active</th><th data-s="active_days">Active days</th>
                    <th data-s="minutes">Study time</th><th data-s="lessons">Lessons</th><th data-s="quiz_avg">Quizzes</th><th data-s="missing">Assignments</th>
                    <th data-s="progress" style="min-width:120px">Progress</th><th data-s="points">Points</th>
                </tr></thead><tbody id="lmRows"><tr><td colspan="11"><div class="lm-skel" style="height:220px"></div></td></tr></tbody></table>
            </div>
        </div></div>
    </div>

    <div class="lm-pane" data-p="activity">
        <div class="row g-3">
            <div class="col-lg-8"><x-cb.card title="Daily activity" icon="ri-bar-chart-2-line"><div style="height:260px"><canvas id="lmDaily"></canvas></div></x-cb.card></div>
            <div class="col-lg-4"><x-cb.card title="When students learn" icon="ri-time-line"><div id="lmHeat"></div><div class="small text-muted mt-2">Darker = more activity. Useful for scheduling live classes and deadlines.</div></x-cb.card></div>
        </div>
        <x-cb.card title="Live activity feed" icon="ri-rss-line" class="mt-3"><div id="lmFeed"></div></x-cb.card>
    </div>

    <div class="lm-pane" data-p="grading">
        <x-cb.card title="Waiting to be marked" icon="ri-check-double-line"><div id="lmQueue"></div></x-cb.card>
    </div>

    <div class="lm-pane" data-p="courses">
        <x-cb.card title="By course" icon="ri-book-2-line" :flush="true"><div style="overflow:auto"><table class="lm-table"><thead><tr><th>Course</th><th>Learners</th><th>Active in period</th><th>Study time</th><th style="min-width:160px">Average progress</th><th></th></tr></thead><tbody id="lmCourses"></tbody></table></div></x-cb.card>
    </div>
    @endif
</div></div></div>

{{-- student drill-down --}}
<div class="modal fade" id="lmStudent" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content" style="border-radius:18px">
    <div class="modal-header"><h5 class="modal-title" id="lmStudentTitle">Learner</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body" id="lmStudentBody"></div>
</div></div></div>

{{-- reminder --}}
<div class="modal fade" id="lmRemind" tabindex="-1"><div class="modal-dialog"><div class="modal-content" style="border-radius:18px">
    <div class="modal-header"><h5 class="modal-title"><i class="ri-notification-3-line"></i> Send a reminder</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
        <div class="small text-muted mb-2" id="lmRemindWho"></div>
        <label class="form-label small">Title</label><input class="form-control mb-2" id="lmRemindTitle" maxlength="150" value="We miss you in class! 📚">
        <label class="form-label small">Message</label>
        <textarea class="form-control" id="lmRemindMsg" rows="4" maxlength="1000">Hi! You haven't opened your lessons for a while. Please log in to the portal, continue your course and complete any pending work. Every bit of study counts — see you there!</textarea>
        <div class="form-text">Sent as a portal notification to each student (and their linked app, where set up).</div>
    </div>
    <div class="modal-footer"><button class="action-btn btn-open" data-bs-dismiss="modal">Cancel</button><button class="action-btn btn-primary-cb" id="lmRemindSend"><i class="ri-send-plane-line"></i>Send</button></div>
</div></div></div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(function () {
    if (!document.getElementById('lmRows')) return;
    const URLS = { data: @json(route('lms.monitor.data')), student: @json(route('lms.monitor.student', ['student' => '__S__'])), remind: @json(route('lms.monitor.remind')) };
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || @json(csrf_token());
    const $ = (s, r = document) => r.querySelector(s);
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const STATUS = { active: 'Active', slipping: 'Slipping', inactive: 'Inactive', never: 'Never started' };
    const TYPE = {
        complete_lesson: ['ri-checkbox-circle-line', '#dcfce7', '#16a34a', 'completed'], quiz_attempt: ['ri-question-answer-line', '#e0e7ff', '#4f46e5', 'took quiz'],
        submit_assignment: ['ri-file-upload-line', '#fef3c7', '#d97706', 'submitted'], discussion: ['ri-chat-3-line', '#e0f2fe', '#0284c7', 'posted in'],
        study: ['ri-book-read-line', '#f3e8ff', '#9333ea', 'studied'], view_course: ['ri-eye-line', '#f1f5f9', '#475569', 'opened'], view_lesson: ['ri-eye-line', '#f1f5f9', '#475569', 'opened'],
    };
    const ago = d => { if (!d) return 'never'; const s = (Date.now() - new Date(d.replace(' ', 'T'))) / 1000;
        return s < 60 ? 'just now' : s < 3600 ? Math.floor(s / 60) + 'm ago' : s < 86400 ? Math.floor(s / 3600) + 'h ago' : Math.floor(s / 86400) + 'd ago'; };
    const mins = m => m >= 60 ? `${Math.floor(m / 60)}h ${m % 60}m` : `${m}m`;
    let data = null, filter = 'all', sortKey = null, sortDir = 1, charts = {}, selected = new Set(), remindIds = [];

    function params() {
        const c = $('#lmCourse').value, p = $('#lmPeriod').value, q = new URLSearchParams({ period: p });
        if (c === 'holiday') q.set('scope', 'holiday'); else if (c) q.set('course', c);
        if (p === 'custom') { q.set('from', $('#lmFrom').value); q.set('to', $('#lmTo').value); }
        return q;
    }
    function load() {
        $('#lmRows').innerHTML = '<tr><td colspan="11"><div class="lm-skel" style="height:220px"></div></td></tr>';
        fetch(URLS.data + '?' + params(), { headers: { Accept: 'application/json' } }).then(r => r.json().then(j => { if (!r.ok) throw new Error(j.message || 'Failed'); return j; }))
            .then(j => { data = j; selected.clear(); render(); })
            .catch(e => $('#lmRows').innerHTML = `<tr><td colspan="11" class="text-danger p-3">${esc(e.message)}</td></tr>`);
    }

    function render() {
        const k = data.kpis, p = data.period;
        $('#lmPeriodLabel').textContent = `${p.from} → ${p.to} · ${p.days} day${p.days > 1 ? 's' : ''}` + (data.tracking ? '' : ' · activity tracking starts once the update is migrated');
        $('#lmKpis').innerHTML = [
            [k.learners, 'Enrolled learners', '#4f46e5'], [k.active, 'Active', '#16a34a'], [k.slipping, 'Slipping', '#d97706'], [k.inactive, 'Inactive / never started', '#dc2626'],
            [mins(k.minutes), 'Total study time', '#9333ea'], [mins(k.avg_minutes), 'Study time per learner', '#0284c7'], [k.lessons, 'Lessons completed', '#16a34a'],
            [k.quiz_attempts, 'Quiz attempts' + (k.quiz_avg != null ? ` · avg ${k.quiz_avg}%` : ''), '#4f46e5'], [k.submissions, 'Assignments submitted', '#d97706'], [k.to_grade, 'Waiting to be marked', '#dc2626'],
        ].map(([v, l, c], i) => `<div class="lm-kpi" style="--i:${i};--k:${c}"><div class="v">${v}</div><div class="l">${l}</div></div>`).join('');
        $('#lmGradeN').textContent = k.to_grade;
        Object.keys(STATUS).concat('all').forEach(s => { const el = document.querySelector(`[data-count="${s}"]`); if (el) el.textContent = s === 'all' ? data.rows.length : data.rows.filter(r => r.status === s).length; });
        renderRows(); renderActivity(); renderQueue(); renderCourses();
    }

    function renderRows() {
        const q = $('#lmSearch').value.trim().toLowerCase();
        let rows = data.rows.filter(r => (filter === 'all' || r.status === filter) && (!q || (r.name + ' ' + r.class + ' ' + (r.adm || '')).toLowerCase().includes(q)));
        if (sortKey) rows = [...rows].sort((a, b) => { const x = a[sortKey] ?? -1, y = b[sortKey] ?? -1; return (x > y ? 1 : x < y ? -1 : 0) * sortDir; });
        $('#lmRows').innerHTML = rows.map(r => `<tr data-id="${r.id}" style="cursor:pointer">
            <td onclick="event.stopPropagation()"><input type="checkbox" class="lm-sel" value="${r.id}" ${selected.has(r.id) ? 'checked' : ''}></td>
            <td><div class="fw-semibold">${esc(r.name)}</div><div class="small text-muted">${esc(r.class)}${r.adm ? ' · ' + esc(r.adm) : ''}</div></td>
            <td><span class="lm-status st-${r.status}">${STATUS[r.status]}</span></td>
            <td class="small">${r.last_active ? ago(r.last_active) : '<span class="text-muted">never</span>'}</td>
            <td>${r.active_days}</td><td>${mins(r.minutes)}</td><td>${r.lessons}</td>
            <td>${r.quizzes ? `${r.quizzes} · <b style="color:${r.quiz_avg >= 50 ? '#16a34a' : '#dc2626'}">${r.quiz_avg}%</b>` : '<span class="text-muted">—</span>'}</td>
            <td>${r.submitted}${r.missing ? ` <span class="badge bg-danger">${r.missing} missing</span>` : ''}</td>
            <td><div class="progress" style="height:7px"><div class="progress-bar ${r.progress >= 100 ? 'bg-success' : ''}" style="width:${r.progress}%"></div></div><div class="small text-muted">${r.progress}%</div></td>
            <td class="fw-semibold">${r.points}</td></tr>`).join('') || '<tr><td colspan="11"><div class="empty-state"><i class="ri-user-search-line"></i><p>No learners match.</p></div></td></tr>';
        document.querySelectorAll('#lmRows tr[data-id]').forEach(tr => tr.onclick = () => openStudent(+tr.dataset.id));
        document.querySelectorAll('.lm-sel').forEach(cb => cb.onchange = () => { cb.checked ? selected.add(+cb.value) : selected.delete(+cb.value); $('#lmRemindSel').disabled = !selected.size; });
    }

    function chart(id, cfg) { if (charts[id]) charts[id].destroy(); const el = document.getElementById(id); if (el && window.Chart) charts[id] = new Chart(el, cfg); }
    function renderActivity() {
        chart('lmDaily', { data: { labels: data.series.map(s => s.label), datasets: [
            { type: 'bar', label: 'Study minutes', data: data.series.map(s => s.minutes), backgroundColor: 'rgba(147,51,234,.35)', borderRadius: 6, yAxisID: 'y' },
            { type: 'line', label: 'Active learners', data: data.series.map(s => s.learners), borderColor: '#4f46e5', tension: .35, pointRadius: 3, yAxisID: 'y1' }] },
            options: { maintainAspectRatio: false, scales: { y: { beginAtZero: true, title: { display: true, text: 'minutes' } }, y1: { beginAtZero: true, position: 'right', grid: { display: false }, ticks: { precision: 0 } } } } });
        const max = Math.max(1, ...data.heat.flat());
        const days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        $('#lmHeat').innerHTML = `<div class="lm-heat"><span></span>${Array.from({ length: 24 }, (_, h) => `<span style="text-align:center">${h % 6 === 0 ? h : ''}</span>`).join('')}
            ${data.heat.map((row, d) => `<span>${days[d]}</span>${row.map((v, h) => `<div class="c" title="${days[d]} ${h}:00 · ${v} event(s)" style="background:${v ? `rgba(79,70,229,${0.15 + 0.85 * v / max})` : '#f1f5f9'}"></div>`).join('')}`).join('')}</div>`;
        $('#lmFeed').innerHTML = data.feed.length ? data.feed.map(f => { const t = TYPE[f.type] || TYPE.view_course;
            const what = f.type === 'study' ? `studied ${esc(f.lesson || f.course)} for ${f.minutes} min` : f.type === 'quiz_attempt' ? `took <b>${esc(f.title || 'a quiz')}</b>${f.percent != null ? ` — ${f.percent}%` : ''}`
                : f.type === 'submit_assignment' ? `submitted <b>${esc(f.title || 'an assignment')}</b>` : f.type === 'complete_lesson' ? `completed <b>${esc(f.lesson || f.title || 'a lesson')}</b>` : `${t[3]} ${esc(f.course)}`;
            return `<div class="lm-feed"><div class="ic" style="background:${t[1]};color:${t[2]}"><i class="${t[0]}"></i></div><div class="flex-grow-1"><b>${esc(f.student)}</b> <span class="text-muted small">${esc(f.class)}</span><div>${what}</div>
                <div class="small text-muted">${esc(f.course)}</div></div><div class="small text-muted text-nowrap">${ago(f.at)}</div></div>`; }).join('')
            : '<div class="empty-state"><i class="ri-rss-line"></i><p>No activity in this period yet.</p></div>';
    }
    function renderQueue() {
        $('#lmQueue').innerHTML = data.queue.length ? data.queue.map(q => `<div class="lm-feed"><div class="ic" style="background:${q.kind === 'quiz' ? '#e0e7ff' : '#fef3c7'};color:${q.kind === 'quiz' ? '#4f46e5' : '#d97706'}"><i class="${q.kind === 'quiz' ? 'ri-question-answer-line' : 'ri-file-edit-line'}"></i></div>
            <div class="flex-grow-1"><b>${esc(q.title)}</b> ${q.late ? '<span class="badge bg-danger">late</span>' : ''}<div class="small">${esc(q.student)} · ${esc(q.class)} · ${esc(q.course)}</div><div class="small text-muted">submitted ${ago(q.at)}</div></div>
            <a class="action-btn btn-primary-cb align-self-center" href="${q.url}"><i class="ri-check-double-line"></i>Mark</a></div>`).join('')
            : '<div class="empty-state"><i class="ri-check-double-line"></i><p>Nothing waiting to be marked. 🎉</p></div>';
    }
    function renderCourses() {
        $('#lmCourses').innerHTML = data.perCourse.map(c => `<tr><td class="fw-semibold">${c.holiday ? '☀ ' : ''}${esc(c.title)}</td><td>${c.learners}</td><td>${c.active}${c.learners ? ` <span class="text-muted small">(${Math.round(c.active / c.learners * 100)}%)</span>` : ''}</td><td>${mins(c.minutes)}</td>
            <td><div class="progress" style="height:7px"><div class="progress-bar" style="width:${c.progress}%"></div></div><span class="small text-muted">${c.progress}%</span></td>
            <td><button class="action-btn btn-open" onclick="document.getElementById('lmCourse').value='${c.id}';document.getElementById('lmGo').click()"><i class="ri-filter-3-line"></i>Focus</button></td></tr>`).join('');
    }

    function openStudent(id) {
        const r = data.rows.find(x => x.id === id);
        $('#lmStudentTitle').innerHTML = `${esc(r.name)} <span class="lm-status st-${r.status} ms-1">${STATUS[r.status]}</span>`;
        $('#lmStudentBody').innerHTML = '<div class="lm-skel" style="height:260px"></div>';
        bootstrap.Modal.getOrCreateInstance('#lmStudent').show();
        fetch(URLS.student.replace('__S__', id) + '?' + params(), { headers: { Accept: 'application/json' } }).then(x => x.json()).then(s => {
            $('#lmStudentBody').innerHTML = `
                <div class="d-flex gap-2 flex-wrap mb-3">${[['Study', mins(r.minutes)], ['Active days', r.active_days], ['Lessons', r.lessons], ['Quiz avg', r.quiz_avg != null ? r.quiz_avg + '%' : '—'], ['Missing work', r.missing], ['Points', r.points]]
                    .map(([l, v]) => `<div class="lm-kpi" style="flex:1;min-width:90px"><div class="v" style="font-size:19px">${v}</div><div class="l">${l}</div></div>`).join('')}</div>
                <div style="height:170px" class="mb-3"><canvas id="lmStuChart"></canvas></div>
                <div class="fw-semibold small mb-1">Courses</div>
                ${s.courses.map(c => `<div class="d-flex align-items-center gap-2 mb-1"><span class="small flex-grow-1">${esc(c.title)}</span><div class="progress" style="height:6px;width:140px"><div class="progress-bar" style="width:${c.progress}%"></div></div><span class="small text-muted" style="width:36px">${c.progress}%</span></div>`).join('')}
                <div class="fw-semibold small mt-3 mb-1">Timeline</div>
                ${s.timeline.length ? s.timeline.map(t => { const ty = TYPE[t.type] || TYPE.view_course;
                    const what = t.type === 'study' ? `Studied ${esc(t.lesson || '')} · ${t.minutes} min` : t.type === 'quiz_attempt' ? `Quiz: ${esc(t.title || '')}${t.percent != null ? ' — ' + t.percent + '%' : ''}`
                        : t.type === 'submit_assignment' ? `Submitted: ${esc(t.title || '')}` : t.type === 'complete_lesson' ? `Completed: ${esc(t.lesson || t.title || '')}` : `${ty[3]} ${esc(t.lesson || t.course)}`;
                    return `<div class="lm-feed"><div class="ic" style="background:${ty[1]};color:${ty[2]}"><i class="${ty[0]}"></i></div><div class="flex-grow-1">${what}<div class="small text-muted">${esc(t.course)}${t.points ? ` · +${t.points} pts` : ''}</div></div><div class="small text-muted text-nowrap">${ago(t.at)}</div></div>`; }).join('')
                    : '<div class="text-muted small">No activity in this period.</div>'}`;
            chart('lmStuChart', { type: 'bar', data: { labels: s.by_day.map(d => d.label), datasets: [{ label: 'Study minutes', data: s.by_day.map(d => d.minutes), backgroundColor: '#818cf8', borderRadius: 5 }] },
                options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } } });
        });
    }

    function remind(ids, label) {
        remindIds = ids; if (!ids.length) { alert('Nobody to remind in this view.'); return; }
        $('#lmRemindWho').textContent = `${ids.length} student(s): ${label}`;
        bootstrap.Modal.getOrCreateInstance('#lmRemind').show();
    }
    $('#lmRemindSend').onclick = () => {
        const c = $('#lmCourse').value;
        fetch(URLS.remind, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': CSRF },
            body: JSON.stringify({ student_ids: remindIds, title: $('#lmRemindTitle').value, message: $('#lmRemindMsg').value, course_id: /^\d+$/.test(c) ? +c : null }) })
            .then(r => r.json().then(j => ({ ok: r.ok, j }))).then(({ ok, j }) => {
                bootstrap.Modal.getInstance('#lmRemind').hide();
                window.Swal ? Swal.fire({ icon: ok ? 'success' : 'error', title: ok ? 'Sent' : 'Not sent', text: j.message, timer: ok ? 2500 : undefined }) : alert(j.message);
            });
    };
    $('#lmRemindSel').onclick = () => remind([...selected], 'selected learners');
    $('#lmRemindQuiet').onclick = () => { const ids = data.rows.filter(r => ['inactive', 'never'].includes(r.status)).map(r => r.id); remind(ids, 'everyone inactive or not started'); };
    $('#lmAll').onchange = e => { document.querySelectorAll('.lm-sel').forEach(cb => { cb.checked = e.target.checked; e.target.checked ? selected.add(+cb.value) : selected.delete(+cb.value); }); $('#lmRemindSel').disabled = !selected.size; };
    document.querySelectorAll('#lmFilters .lm-chip').forEach(b => b.onclick = () => { filter = b.dataset.f; document.querySelectorAll('#lmFilters .lm-chip').forEach(x => x.classList.toggle('on', x === b)); renderRows(); });
    document.querySelectorAll('.lm-table th[data-s]').forEach(th => th.onclick = () => { sortDir = sortKey === th.dataset.s ? -sortDir : (['name', 'days_since', 'missing'].includes(th.dataset.s) ? 1 : -1); sortKey = th.dataset.s; renderRows(); });
    document.querySelectorAll('#lmTabs .lm-tab').forEach(t => t.onclick = () => { document.querySelectorAll('#lmTabs .lm-tab').forEach(x => x.classList.toggle('active', x === t)); document.querySelectorAll('.lm-pane').forEach(p => p.classList.toggle('active', p.dataset.p === t.dataset.p)); });
    $('#lmSearch').oninput = renderRows;
    $('#lmPeriod').onchange = () => { document.querySelectorAll('.lm-custom').forEach(e => e.style.display = $('#lmPeriod').value === 'custom' ? '' : 'none'); if ($('#lmPeriod').value !== 'custom') load(); };
    $('#lmCourse').onchange = load; $('#lmGo').onclick = load;
    if ($('#lmCourse').value === 'holiday' || [...$('#lmCourse').options].some(o => o.selected && o.text.startsWith('☀'))) $('#lmPeriod').value = 'holiday';
    load();
})();
</script>
@endsection
