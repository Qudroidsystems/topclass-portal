{{-- resources/views/student-academic-profile/index.blade.php --}}
@extends('layouts.master')

@section('content')
<div class="main-content">
<style>
@import url('https://fonts.googleapis.com/css2?family=Syne:wght@600;700;800&family=Outfit:wght@300;400;500;600;700&display=swap');

.sap {
    --bg: #f5f6fb; --card: #fff; --line: #e8eaf3; --text: #1b2437; --sub: #5b6478; --muted: #94a0b8;
    --indigo: #4f5bd5; --violet: #7c3aed; --cyan: #0ea5e9; --green: #10b981; --amber: #f59e0b; --rose: #f43f5e;
    --r: 16px; --sh: 0 1px 2px rgba(16,24,40,.05), 0 8px 24px rgba(16,24,40,.06);
    font-family: 'Outfit', system-ui, sans-serif; color: var(--text);
}
.sap h1, .sap h2, .sap h3, .sap h4, .sap h5, .sap .syne { font-family: 'Syne', 'Outfit', system-ui, sans-serif; }

/* Hero */
.sap-hero {
    position: relative; border-radius: 22px; padding: 28px 28px 26px; color: #fff; overflow: visible; margin-bottom: 22px;
    background: radial-gradient(800px 300px at 90% -20%, rgba(255,255,255,.18), transparent 60%),
                linear-gradient(125deg, #312e81 0%, #4f46e5 45%, #7c3aed 75%, #0ea5e9 130%);
    box-shadow: 0 14px 40px rgba(79,70,229,.28);
}
.sap-hero h1 { font-weight: 800; font-size: 28px; margin: 0 0 4px; color: #fff; }
.sap-hero p { margin: 0; opacity: .85; }
.sap-search { position: relative; margin-top: 18px; max-width: 720px; }
.sap-search input {
    width: 100%; border: none; border-radius: 14px; padding: 15px 18px 15px 50px; font-size: 15.5px; color: var(--text);
    box-shadow: 0 10px 30px rgba(0,0,0,.18); outline: none;
}
.sap-search > i { position: absolute; left: 18px; top: 50%; transform: translateY(-50%); color: var(--indigo); font-size: 20px; }
.sap-search .kbd { position: absolute; right: 14px; top: 50%; transform: translateY(-50%); font-size: 11px; color: var(--muted); border: 1px solid var(--line); border-radius: 6px; padding: 1px 6px; }
.sap-results {
    position: absolute; left: 0; right: 0; top: calc(100% + 8px); background: #fff; border-radius: 14px; z-index: 50;
    box-shadow: 0 20px 50px rgba(16,24,40,.2); overflow: hidden; display: none; max-height: 420px; overflow-y: auto;
}
.sap-results.show { display: block; animation: sapIn .18s ease both; }
.sap-result { display: flex; gap: 12px; align-items: center; padding: 10px 14px; cursor: pointer; color: var(--text); border-bottom: 1px solid var(--line); }
.sap-result:last-child { border-bottom: none; }
.sap-result:hover, .sap-result.active { background: #f3f4ff; }
.sap-result .meta { color: var(--muted); font-size: 12.5px; }
.sap-recent { margin-top: 12px; display: flex; gap: 8px; flex-wrap: wrap; align-items: center; font-size: 12.5px; }
.sap-recent button { background: rgba(255,255,255,.16); color: #fff; border: 1px solid rgba(255,255,255,.28); border-radius: 20px; padding: 3px 12px; }
.sap-recent button:hover { background: rgba(255,255,255,.28); }

/* Avatar */
.sap-av { width: 42px; height: 42px; border-radius: 12px; object-fit: cover; flex: none; display: grid; place-items: center; font-weight: 700; color: #fff; background: linear-gradient(135deg, var(--indigo), var(--violet)); font-size: 14px; }
.sap-av.xl { width: 96px; height: 96px; border-radius: 24px; font-size: 32px; box-shadow: 0 10px 26px rgba(79,70,229,.3); }

/* Cards */
.sap-card { background: var(--card); border: 1px solid var(--line); border-radius: var(--r); box-shadow: var(--sh); padding: 18px; margin-bottom: 18px; }
.sap-card h5 { font-size: 15px; font-weight: 700; margin: 0 0 14px; display: flex; gap: 8px; align-items: center; }
.sap-card h5 small { font-family: 'Outfit'; font-weight: 400; color: var(--muted); font-size: 12.5px; }
.sap-card h5 i { color: var(--indigo); }

.sap-profile { display: flex; gap: 22px; align-items: center; flex-wrap: wrap; }
.sap-profile .name { font-size: 24px; font-weight: 800; margin: 0; }
.sap-badge { display: inline-flex; align-items: center; gap: 5px; font-size: 12px; font-weight: 600; padding: 3px 10px; border-radius: 20px; background: #eef0ff; color: var(--indigo); margin: 4px 4px 0 0; }
.sap-badge.green { background: #e7f8f1; color: #047857; } .sap-badge.rose { background: #ffe8ec; color: #be123c; } .sap-badge.amber { background: #fff4de; color: #b45309; }
.sap-actions { margin-left: auto; display: flex; gap: 8px; flex-wrap: wrap; }
.sap-btn { border: 1px solid var(--line); background: #fff; color: var(--text); border-radius: 10px; padding: 8px 14px; font-size: 13.5px; font-weight: 500; display: inline-flex; gap: 6px; align-items: center; transition: all .2s; }
.sap-btn:hover { border-color: var(--indigo); color: var(--indigo); transform: translateY(-1px); }
.sap-btn.primary { background: linear-gradient(135deg, var(--indigo), var(--violet)); color: #fff; border: none; box-shadow: 0 6px 18px rgba(79,70,229,.3); }
.sap-btn.primary:hover { color: #fff; }

.sap-kpis { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 12px; margin-top: 18px; }
@media (max-width: 1199px) { .sap-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
@media (max-width: 575px) { .sap-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
.sap-kpi { border-radius: 14px; padding: 14px; background: #f8f9ff; border: 1px solid var(--line); position: relative; overflow: hidden; }
.sap-kpi::after { content: ""; position: absolute; right: -18px; top: -18px; width: 64px; height: 64px; border-radius: 50%; background: var(--k, var(--indigo)); opacity: .1; }
.sap-kpi .v { font-family: 'Syne', 'Outfit', system-ui, sans-serif; font-weight: 800; font-size: 24px; line-height: 1.1; }
.sap-kpi .l { color: var(--sub); font-size: 12.5px; margin-top: 3px; }
.sap-kpi .s { color: var(--muted); font-size: 11.5px; }

/* Tabs */
.sap-tabs { display: flex; gap: 6px; overflow-x: auto; padding: 4px; background: #fff; border: 1px solid var(--line); border-radius: 14px; margin-bottom: 18px; box-shadow: var(--sh); position: sticky; top: 70px; z-index: 20; }
.sap-tab { border: none; background: transparent; padding: 9px 16px; border-radius: 10px; font-weight: 500; color: var(--sub); white-space: nowrap; display: inline-flex; gap: 7px; align-items: center; font-size: 14px; transition: all .2s; }
.sap-tab:hover { color: var(--indigo); background: #f3f4ff; }
.sap-tab.active { background: linear-gradient(135deg, var(--indigo), var(--violet)); color: #fff; box-shadow: 0 6px 16px rgba(79,70,229,.3); }
.sap-pane { display: none; } .sap-pane.active { display: block; animation: sapIn .35s ease both; }
.sap-grid { display: grid; gap: 18px; } .g2 { grid-template-columns: repeat(2, minmax(0, 1fr)); } .g3 { grid-template-columns: repeat(3, minmax(0, 1fr)); } .g21 { grid-template-columns: 2fr 1fr; }
@media (max-width: 991px) { .g2, .g3, .g21 { grid-template-columns: 1fr; } }
.sap-grid > .sap-card { margin-bottom: 0; }
.sap-chart { position: relative; height: 290px; }

/* Lists */
.sap-li { display: flex; gap: 12px; align-items: center; padding: 10px 0; border-bottom: 1px dashed var(--line); }
.sap-li:last-child { border-bottom: none; }
.sap-li .grow { flex: 1; min-width: 0; }
.sap-li .t { font-weight: 600; } .sap-li .m { color: var(--muted); font-size: 12.5px; }
.sap-pill { font-family: 'Syne', 'Outfit', system-ui, sans-serif; font-weight: 700; padding: 3px 10px; border-radius: 10px; font-size: 13px; }

/* Matrix */
.sap-matrix { width: 100%; border-collapse: separate; border-spacing: 4px; }
.sap-matrix th { font-size: 11.5px; color: var(--sub); font-weight: 600; text-align: center; padding: 4px; white-space: nowrap; }
.sap-matrix th:first-child { text-align: left; }
.sap-matrix td { text-align: center; border-radius: 9px; padding: 9px 6px; font-weight: 600; font-size: 13px; min-width: 64px; }
.sap-matrix td.sub { text-align: left; background: transparent; font-weight: 600; min-width: 170px; }
.sap-matrix td.na { background: #f4f5fa; color: var(--muted); font-weight: 400; }
.sap-matrix td small { display: block; font-size: 10.5px; opacity: .75; font-weight: 500; }

/* Report table */
.sap-table { width: 100%; font-size: 13.5px; }
.sap-table th { color: var(--sub); font-weight: 600; font-size: 12px; text-transform: uppercase; letter-spacing: .3px; padding: 10px 8px; border-bottom: 2px solid var(--line); white-space: nowrap; }
.sap-table td { padding: 10px 8px; border-bottom: 1px solid var(--line); vertical-align: middle; }
.sap-table tr:hover td { background: #fafbff; }
.sap-grade { display: inline-block; min-width: 36px; text-align: center; padding: 3px 8px; border-radius: 8px; font-weight: 700; font-size: 12.5px; }
.sap-mini { height: 6px; background: #eef0f6; border-radius: 6px; position: relative; min-width: 90px; }
.sap-mini .f { position: absolute; left: 0; top: 0; bottom: 0; border-radius: 6px; }
.sap-mini .c { position: absolute; top: -3px; width: 2px; height: 12px; background: #1b2437; opacity: .55; }

/* Timeline */
.sap-tl { position: relative; padding-left: 28px; }
.sap-tl::before { content: ""; position: absolute; left: 9px; top: 6px; bottom: 6px; width: 2px; background: linear-gradient(var(--indigo), var(--cyan)); border-radius: 2px; }
.sap-tl-item { position: relative; margin-bottom: 16px; }
.sap-tl-item::before { content: ""; position: absolute; left: -24px; top: 18px; width: 12px; height: 12px; border-radius: 50%; background: #fff; border: 3px solid var(--indigo); }
.sap-tl-item .sap-card { margin-bottom: 0; }

/* Suggestions */
.sap-sug { display: flex; gap: 14px; padding: 14px; border-radius: 14px; border: 1px solid var(--line); margin-bottom: 10px; background: #fff; transition: transform .2s, box-shadow .2s; }
.sap-sug:hover { transform: translateY(-2px); box-shadow: var(--sh); }
.sap-sug .ic { width: 40px; height: 40px; border-radius: 12px; display: grid; place-items: center; font-size: 19px; flex: none; }
.sap-sug.high .ic { background: #ffe8ec; color: var(--rose); } .sap-sug.high { border-left: 4px solid var(--rose); }
.sap-sug.medium .ic { background: #fff4de; color: var(--amber); } .sap-sug.medium { border-left: 4px solid var(--amber); }
.sap-sug.good .ic { background: #e7f8f1; color: var(--green); } .sap-sug.good { border-left: 4px solid var(--green); }
.sap-sug.info .ic { background: #eef0ff; color: var(--indigo); }
.sap-sug .cat { font-size: 11px; text-transform: uppercase; letter-spacing: .5px; color: var(--muted); font-weight: 600; }

/* Traits */
.sap-trait { display: grid; grid-template-columns: 140px 1fr 34px; gap: 10px; align-items: center; margin-bottom: 9px; font-size: 13px; }
.sap-dots { display: flex; gap: 4px; } .sap-dots span { flex: 1; height: 8px; border-radius: 4px; background: #eef0f6; }
.sap-quote { background: #f8f9ff; border-left: 3px solid var(--indigo); border-radius: 10px; padding: 10px 14px; margin-bottom: 10px; font-size: 13.5px; }
.sap-quote b { display: block; font-size: 11.5px; color: var(--muted); text-transform: uppercase; letter-spacing: .4px; margin-bottom: 2px; }

/* Compare */
.sap-peer { display: flex; gap: 10px; align-items: center; padding: 10px 12px; border: 1px solid var(--line); border-radius: 12px; cursor: pointer; transition: all .2s; background: #fff; }
.sap-peer:hover { border-color: var(--indigo); box-shadow: 0 6px 18px rgba(79,70,229,.12); transform: translateY(-2px); }
.sap-peer i { font-size: 18px; color: var(--indigo); }
.sap-vs { display: grid; grid-template-columns: 1fr auto 1fr; gap: 14px; align-items: center; }
.sap-vs .side { text-align: center; } .sap-vs .vs { font-family: 'Syne', 'Outfit', system-ui, sans-serif; font-weight: 800; font-size: 22px; color: var(--muted); }
.sap-dual { display: grid; grid-template-columns: 1fr 160px 1fr; gap: 10px; align-items: center; margin-bottom: 8px; font-size: 13px; }
.sap-dual .bar { height: 10px; background: #eef0f6; border-radius: 6px; position: relative; overflow: hidden; }
.sap-dual .bar span { position: absolute; top: 0; bottom: 0; border-radius: 6px; transition: width 1s cubic-bezier(.2,.8,.2,1); width: 0; }
.sap-dual .left span { right: 0; background: linear-gradient(270deg, var(--indigo), #a5b4fc); }
.sap-dual .right span { left: 0; background: linear-gradient(90deg, var(--cyan), #7dd3fc); }
.sap-dual .lbl { text-align: center; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sap-dual .lv { text-align: right; } .sap-win { color: var(--green); font-weight: 700; }

/* Empty / loading */
.sap-empty { text-align: center; padding: 60px 20px; color: var(--sub); }
.sap-empty .big { width: 110px; height: 110px; margin: 0 auto 16px; border-radius: 32px; display: grid; place-items: center; font-size: 48px; color: #fff; background: linear-gradient(135deg, var(--indigo), var(--violet)); box-shadow: 0 16px 40px rgba(79,70,229,.3); animation: sapFloat 3s ease-in-out infinite; }
.sap-skel { background: linear-gradient(90deg, #eef0f6 25%, #f7f8fc 50%, #eef0f6 75%); background-size: 200% 100%; animation: sapShimmer 1.3s infinite; border-radius: 12px; }

.rv { animation: sapIn .45s cubic-bezier(.2,.8,.2,1) both; animation-delay: calc(var(--i, 0) * 55ms); }
@keyframes sapIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
@keyframes sapFloat { 50% { transform: translateY(-8px); } }
@keyframes sapShimmer { to { background-position: -200% 0; } }
@media (prefers-reduced-motion: reduce) { .sap *, .sap *::before { animation: none !important; transition: none !important; } }

/* Print */
@media print {
    .app-menu, .navbar-header, #page-topbar, .footer, .no-print, .sap-hero, .sap-tabs, .page-title-box { display: none !important; }
    .main-content { margin: 0 !important; } .page-content { padding: 0 !important; }
    .sap-pane { display: block !important; page-break-inside: auto; }
    .sap-pane[data-pane="compare"] { display: none !important; }
    .sap-card { box-shadow: none; break-inside: avoid; }
    .sap-pane::before { content: attr(data-title); display: block; font-family: 'Syne', 'Outfit', system-ui, sans-serif; font-weight: 800; font-size: 18px; margin: 14px 0 8px; border-bottom: 2px solid #333; }
}
</style>

<div class="page-content">
<div class="container-fluid sap" id="sap">

    <div class="sap-hero no-print">
        <div class="d-flex justify-content-between flex-wrap gap-2">
            <div>
                <h1><i class="ri-user-star-line me-2"></i>Student Academic Profile</h1>
                <p>Every score, grade and position a student has earned — with comparisons and a personalised improvement plan.</p>
            </div>
        </div>
        <div class="sap-search">
            <i class="ri-search-2-line"></i>
            <input id="sapSearch" type="text" autocomplete="off" placeholder="Search by name or admission number…" aria-label="Search students">
            <span class="kbd">/</span>
            <div class="sap-results" id="sapResults" role="listbox"></div>
        </div>
        <div class="sap-recent" id="sapRecent"></div>
    </div>

    <div id="sapMain">
        <div class="sap-card sap-empty">
            <div class="big"><i class="ri-user-search-line"></i></div>
            <h4 class="syne" style="font-weight:800">Find a student to begin</h4>
            <p class="mb-0">Search above by name or admission number. You'll see their full academic history, how they compare with classmates, and what to do next.</p>
        </div>
    </div>
</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(function () {
    const URLS = {
        search:  @json(route('student-academic-profile.search')),
        show:    @json(route('student-academic-profile.show', ['student' => '__A__'])),
        compare: @json(route('student-academic-profile.compare', ['student' => '__A__', 'other' => '__B__'])),
        page:    @json(route('student-academic-profile.index')),
    };
    const CAN = {
        compare: @json(auth()->user()->can('Compare student-academic-profile')),
        export:  @json(auth()->user()->can('Export student-academic-profile')),
    };
    const INITIAL = { student: @json($initialStudentId), compare: @json($initialCompareId) };

    const $ = (s, r = document) => r.querySelector(s);
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const initials = n => String(n || '?').split(' ').filter(Boolean).slice(0, 2).map(w => w[0]).join('').toUpperCase();
    const av = (p, cls = '') => p.photo
        ? `<img class="sap-av ${cls}" src="${esc(p.photo)}" alt="" onerror="this.outerHTML='<div class=&quot;sap-av ${cls}&quot;>${esc(initials(p.name))}</div>'">`
        : `<div class="sap-av ${cls}">${esc(initials(p.name))}</div>`;
    const hue = s => Math.max(0, Math.min(130, (s - 30) / 60 * 130));
    const scoreBg = s => s == null ? '#f4f5fa' : `hsl(${hue(s)}, 72%, ${s >= 40 ? 92 : 93}%)`;
    const scoreFg = s => s == null ? '#94a0b8' : `hsl(${hue(s)}, 70%, 28%)`;
    const gradeChip = (g, s) => `<span class="sap-grade" style="background:${scoreBg(s)};color:${scoreFg(s)}">${esc(g || '-')}</span>`;
    const fmt = v => v == null ? '—' : v;
    const api = url => fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => r.json().then(j => { if (!r.ok) throw new Error(j.message || 'Request failed'); return j; }));

    let profile = null, charts = {}, rvI = 0;
    const rv = () => `rv" style="--i:${rvI++}`;
    const chart = (id, cfg) => { if (charts[id]) charts[id].destroy(); const el = document.getElementById(id); if (el) charts[id] = new Chart(el, cfg); };
    if (window.Chart) {
        Chart.defaults.font.family = 'Outfit, system-ui, sans-serif';
        Chart.defaults.color = '#5b6478';
        Chart.defaults.plugins.legend.labels.usePointStyle = true;
    }

    // ── Recently viewed ────────────────────────────────────────────────
    const RECENT_KEY = 'sap_recent_v1';
    const getRecent = () => { try { return JSON.parse(localStorage.getItem(RECENT_KEY) || '[]'); } catch (e) { return []; } };
    function pushRecent(s) {
        try {
            const list = [{ id: s.id, name: s.name, class: s.class }, ...getRecent().filter(x => x.id !== s.id)].slice(0, 6);
            localStorage.setItem(RECENT_KEY, JSON.stringify(list));
        } catch (e) {}
        renderRecent();
    }
    function renderRecent() {
        const r = getRecent();
        $('#sapRecent').innerHTML = r.length ? '<span style="opacity:.8">Recent:</span>' + r.map(x => `<button type="button" data-id="${x.id}">${esc(x.name)}</button>`).join('') : '';
        $('#sapRecent').querySelectorAll('button').forEach(b => b.onclick = () => load(+b.dataset.id));
    }

    // ── Search ─────────────────────────────────────────────────────────
    function attachSearch(input, box, onPick) {
        let t, items = [], idx = -1;
        const close = () => { box.classList.remove('show'); idx = -1; };
        const paint = () => box.querySelectorAll('.sap-result').forEach((el, i) => el.classList.toggle('active', i === idx));
        input.addEventListener('input', () => {
            clearTimeout(t);
            const q = input.value.trim();
            if (q.length < 2) { close(); return; }
            t = setTimeout(() => api(URLS.search + '?q=' + encodeURIComponent(q)).then(list => {
                items = list; idx = -1;
                box.innerHTML = list.length ? list.map((s, i) => `<div class="sap-result" data-i="${i}">${av(s)}<div><div style="font-weight:600">${esc(s.name)}</div>
                    <div class="meta">${esc(s.adm || '')}${s.class ? ' · ' + esc(s.class) : ''}${s.status && s.status !== 'Active' ? ' · ' + esc(s.status) : ''}</div></div></div>`).join('')
                    : '<div class="sap-result" style="cursor:default;color:#94a0b8">No student found</div>';
                box.classList.add('show');
                box.querySelectorAll('.sap-result[data-i]').forEach(el => el.onclick = () => { close(); input.value = ''; onPick(items[+el.dataset.i]); });
            }).catch(() => {}), 220);
        });
        input.addEventListener('keydown', e => {
            if (!box.classList.contains('show')) return;
            if (e.key === 'ArrowDown') { idx = Math.min(items.length - 1, idx + 1); paint(); e.preventDefault(); }
            if (e.key === 'ArrowUp') { idx = Math.max(0, idx - 1); paint(); e.preventDefault(); }
            if (e.key === 'Enter' && items[Math.max(0, idx)]) { const s = items[Math.max(0, idx)]; close(); input.value = ''; onPick(s); e.preventDefault(); }
            if (e.key === 'Escape') close();
        });
        document.addEventListener('click', e => { if (!box.contains(e.target) && e.target !== input) close(); });
    }
    attachSearch($('#sapSearch'), $('#sapResults'), s => load(s.id));
    document.addEventListener('keydown', e => { if (e.key === '/' && document.activeElement.tagName !== 'INPUT') { e.preventDefault(); $('#sapSearch').focus(); } });

    // ── Load ───────────────────────────────────────────────────────────
    function load(id, thenCompare) {
        $('#sapMain').innerHTML = `<div class="sap-card"><div class="d-flex gap-3 align-items-center"><div class="sap-skel" style="width:96px;height:96px;border-radius:24px"></div>
            <div style="flex:1"><div class="sap-skel" style="height:24px;width:40%;margin-bottom:10px"></div><div class="sap-skel" style="height:14px;width:25%"></div></div></div>
            <div class="sap-kpis">${'<div class="sap-skel" style="height:78px"></div>'.repeat(6)}</div></div>
            <div class="sap-skel" style="height:320px"></div>`;
        api(URLS.show.replace('__A__', id)).then(p => {
            profile = p;
            pushRecent(p.student);
            history.replaceState(null, '', URLS.page + '?student=' + id);
            render(p);
            if (thenCompare) runCompare(thenCompare);
        }).catch(err => {
            $('#sapMain').innerHTML = `<div class="sap-card sap-empty"><div class="big" style="background:linear-gradient(135deg,#f43f5e,#f59e0b)"><i class="ri-error-warning-line"></i></div>
                <h4 class="syne">Couldn't load this profile</h4><p>${esc(err.message)}</p></div>`;
        });
    }

    // ── Render ─────────────────────────────────────────────────────────
    function render(p) {
        rvI = 0;
        Object.values(charts).forEach(c => c.destroy()); charts = {};
        const s = p.student, L = p.latest || {};
        const att = p.attendance?.latest;
        const ins = p.insights || {};
        const trendIcon = ins.trend_label === 'Improving' ? 'ri-arrow-up-line' : ins.trend_label === 'Declining' ? 'ri-arrow-down-line' : 'ri-arrow-right-line';
        const trendColor = ins.trend_label === 'Improving' ? 'var(--green)' : ins.trend_label === 'Declining' ? 'var(--rose)' : 'var(--amber)';

        const tabs = [
            ['overview', 'ri-dashboard-line', 'Overview'],
            ['subjects', 'ri-grid-line', 'Subjects'],
            ['report', 'ri-file-list-3-line', 'Term Report'],
            ['history', 'ri-history-line', 'History'],
            ['conduct', 'ri-calendar-check-line', 'Attendance & Conduct'],
            ['plan', 'ri-lightbulb-flash-line', 'Insights & Plan'],
        ];
        if (CAN.compare) tabs.push(['compare', 'ri-scales-3-line', 'Compare']);

        $('#sapMain').innerHTML = `
            <div class="sap-card ${rv()}">
                <div class="sap-profile">
                    ${av(s, 'xl')}
                    <div>
                        <h2 class="name">${esc(s.name)}</h2>
                        <div>
                            <span class="sap-badge"><i class="ri-hashtag"></i>${esc(s.adm || '—')}</span>
                            <span class="sap-badge"><i class="ri-building-4-line"></i>${esc(s.class || '—')}</span>
                            ${s.gender ? `<span class="sap-badge"><i class="ri-user-line"></i>${esc(s.gender)}</span>` : ''}
                            ${s.status ? `<span class="sap-badge ${s.is_leaver ? 'rose' : 'green'}"><i class="ri-checkbox-circle-line"></i>${esc(s.status)}</span>` : ''}
                            ${p.has_data ? `<span class="sap-badge amber"><i class="ri-time-line"></i>${p.periods.length} term${p.periods.length > 1 ? 's' : ''} on record</span>` : ''}
                        </div>
                    </div>
                    <div class="sap-actions no-print">
                        ${CAN.compare && p.has_data ? `<button class="sap-btn primary" type="button" data-go="compare"><i class="ri-scales-3-line"></i> Compare</button>` : ''}
                        ${CAN.export && p.has_data ? `<button class="sap-btn" type="button" id="sapPrint"><i class="ri-printer-line"></i> Print / PDF</button>` : ''}
                        <button class="sap-btn" type="button" id="sapCopy" title="Copy a link to this profile"><i class="ri-link"></i></button>
                    </div>
                </div>
                ${p.has_data ? `<div class="sap-kpis">
                    <div class="sap-kpi" style="--k:var(--indigo)"><div class="v">${L.average}%</div><div class="l">Average · ${esc(L.label)}</div><div class="s">class avg ${fmt(L.class_avg)}%</div></div>
                    <div class="sap-kpi" style="--k:var(--violet)"><div class="v">${L.position_label || '—'}</div><div class="l">Position${L.class_size ? ` of ${L.class_size}` : ''}</div><div class="s">${L.position && L.class_size > 1 ? `ahead of ${Math.round((L.class_size - L.position) / (L.class_size - 1) * 100)}% of the class` : ''}</div></div>
                    <div class="sap-kpi" style="--k:var(--green)"><div class="v">${L.passed}/${L.subjects}</div><div class="l">Subjects passed</div><div class="s">${L.a_count} distinction${L.a_count === 1 ? '' : 's'}</div></div>
                    <div class="sap-kpi" style="--k:var(--cyan)"><div class="v" style="font-size:17px;line-height:1.4">${esc(L.best?.subject || '—')}</div><div class="l">Best subject</div><div class="s">${L.best ? L.best.score + '%' : ''}</div></div>
                    <div class="sap-kpi" style="--k:var(--amber)"><div class="v">${att && att.rate != null ? att.rate + '%' : '—'}</div><div class="l">Attendance</div><div class="s">${att && att.days ? `${att.absent} absent · ${att.late || 0} late` : 'not recorded'}</div></div>
                    <div class="sap-kpi" style="--k:${trendColor}"><div class="v" style="color:${trendColor}"><i class="${trendIcon}"></i> ${ins.trend > 0 ? '+' : ''}${ins.trend ?? 0}</div><div class="l">${esc(ins.trend_label || 'Trend')}</div><div class="s">points per term</div></div>
                </div>` : ''}
            </div>

            ${p.has_data ? `
            <div class="sap-tabs no-print" role="tablist">
                ${tabs.map((t, i) => `<button type="button" class="sap-tab ${i === 0 ? 'active' : ''}" data-pane="${t[0]}"><i class="${t[1]}"></i>${t[2]}</button>`).join('')}
            </div>
            ${tabs.map((t, i) => `<div class="sap-pane ${i === 0 ? 'active' : ''}" data-pane="${t[0]}" data-title="${t[2]}"></div>`).join('')}
            ` : `<div class="sap-card sap-empty"><div class="big"><i class="ri-inbox-line"></i></div><h4 class="syne">No scores yet</h4>
                <p class="mb-0">${esc(p.suggestions?.[0]?.text || '')}</p></div>`}`;

        $('#sapCopy').onclick = () => { navigator.clipboard?.writeText(location.href); toast('Link copied'); };
        if ($('#sapPrint')) $('#sapPrint').onclick = () => { renderAllPanes(); setTimeout(() => window.print(), 600); };
        document.querySelectorAll('[data-go]').forEach(b => b.onclick = () => showPane(b.dataset.go));
        document.querySelectorAll('.sap-tab').forEach(b => b.onclick = () => showPane(b.dataset.pane));
        if (p.has_data) showPane('overview');
    }

    const rendered = {};
    function showPane(name) {
        document.querySelectorAll('.sap-tab').forEach(b => b.classList.toggle('active', b.dataset.pane === name));
        document.querySelectorAll('.sap-pane').forEach(el => el.classList.toggle('active', el.dataset.pane === name));
        renderPane(name);
        const tabs = $('.sap-tabs'); if (tabs && tabs.getBoundingClientRect().top < 0) tabs.scrollIntoView({ behavior: 'smooth' });
    }
    function renderPane(name) {
        const el = document.querySelector(`.sap-pane[data-pane="${name}"]`);
        if (!el || el.dataset.ready === profile.student.id + '') return;
        rvI = 0;
        el.innerHTML = PANES[name](profile);
        el.dataset.ready = profile.student.id + '';
        AFTER[name] && AFTER[name](profile);
    }
    function renderAllPanes() { Object.keys(PANES).forEach(n => { if (n !== 'compare' || CAN.compare) renderPane(n); }); }

    // ── Panes ──────────────────────────────────────────────────────────
    const PANES = {
        overview: p => {
            const ins = p.insights;
            const card = (icon, title, body) => `<div class="sap-card ${rv()}"><h5><i class="${icon}"></i>${title}</h5>${body}</div>`;
            return `
            <div class="sap-grid g21">
                <div class="sap-card ${rv()}"><h5><i class="ri-line-chart-line"></i>Average over time <small>vs class average</small></h5><div class="sap-chart"><canvas id="cTrend"></canvas></div></div>
                <div class="sap-card ${rv()}"><h5><i class="ri-radar-line"></i>Subject shape <small>${esc(p.latest.label)}</small></h5><div class="sap-chart"><canvas id="cRadar"></canvas></div></div>
            </div>
            <div class="sap-card ${rv()}" style="margin-top:18px"><h5><i class="ri-bar-chart-grouped-line"></i>${esc(p.latest.label)} results <small>student vs class average</small></h5><div class="sap-chart" style="height:320px"><canvas id="cBars"></canvas></div></div>
            <div class="sap-grid g3">
                ${card('ri-star-smile-line', 'Strengths', ins.strengths.map(x => `<div class="sap-li"><div class="grow"><div class="t">${esc(x.subject)}</div></div>${gradeChip(x.grade, x.score)}<span class="sap-pill">${x.score}</span></div>`).join(''))}
                ${card('ri-focus-2-line', 'Needs attention', ins.weakest.map(x => `<div class="sap-li"><div class="grow"><div class="t">${esc(x.subject)}</div></div>${gradeChip(x.grade, x.score)}<span class="sap-pill">${x.score}</span></div>`).join(''))}
                ${card('ri-pulse-line', 'Learning pattern', `
                    <div class="sap-li"><div class="grow"><div class="t">Class work (CA) avg</div></div><span class="sap-pill">${ins.ca_avg}%</span></div>
                    <div class="sap-li"><div class="grow"><div class="t">Exam avg</div><div class="m">${ins.ca_exam_gap >= 10 ? 'exams trail class work' : ins.ca_exam_gap <= -10 ? 'class work trails exams' : 'balanced'}</div></div><span class="sap-pill">${ins.exam_avg}%</span></div>
                    <div class="sap-li"><div class="grow"><div class="t">Consistency</div><div class="m">spread ±${ins.consistency_sd}</div></div><span class="m">${esc(ins.consistency)}</span></div>
                    <div class="sap-li"><div class="grow"><div class="t">Above class average</div></div><span class="sap-pill">${ins.above_class_avg}/${ins.subjects_latest}</span></div>
                    ${ins.most_improved ? `<div class="sap-li"><div class="grow"><div class="t">Most improved</div><div class="m">${esc(ins.most_improved.subject)}</div></div><span class="sap-pill" style="color:var(--green)">+${ins.most_improved.change}</span></div>` : ''}
                    ${ins.most_declined ? `<div class="sap-li"><div class="grow"><div class="t">Biggest drop</div><div class="m">${esc(ins.most_declined.subject)}</div></div><span class="sap-pill" style="color:var(--rose)">${ins.most_declined.change}</span></div>` : ''}`)}
            </div>`;
        },

        subjects: p => {
            const per = p.periods;
            return `<div class="sap-card ${rv()}"><h5><i class="ri-grid-line"></i>Subject history <small>colour = score · ${per.length} term(s)</small></h5>
                <div style="overflow-x:auto"><table class="sap-matrix"><thead><tr><th>Subject</th>${per.map(x => `<th>${esc(x.label)}<br><span style="font-weight:400;color:#94a0b8">${esc(x.class)}</span></th>`).join('')}<th>Avg</th><th>Change</th></tr></thead><tbody>
                ${p.matrix.map(m => `<tr class="${rv()}"><td class="sub">${esc(m.subject)}</td>
                    ${per.map(x => { const c = m.cells[x.key]; return c ? `<td style="background:${scoreBg(c.score)};color:${scoreFg(c.score)}">${c.score}<small>${esc(c.grade)}</small></td>` : '<td class="na">—</td>'; }).join('')}
                    <td style="background:#f8f9ff">${m.average}</td>
                    <td style="background:#f8f9ff;color:${m.change > 0 ? 'var(--green)' : m.change < 0 ? 'var(--rose)' : 'inherit'}">${m.change == null ? '—' : (m.change > 0 ? '▲ +' : m.change < 0 ? '▼ ' : '') + m.change}</td></tr>`).join('')}
                <tr><td class="sub" style="color:var(--indigo)">Term average</td>${per.map(x => `<td style="background:#eef0ff;color:var(--indigo)">${x.average}<small>${x.position_label ? x.position_label + ' / ' + x.class_size : ''}</small></td>`).join('')}<td></td><td></td></tr>
                </tbody></table></div></div>
                <div class="sap-card ${rv()}"><h5><i class="ri-line-chart-line"></i>Subject trends <small>click a legend item to hide it</small></h5><div class="sap-chart" style="height:340px"><canvas id="cSubTrend"></canvas></div></div>`;
        },

        report: p => {
            const opts = p.periods.slice().reverse().map(x => `<option value="${x.key}">${esc(x.label)} — ${esc(x.class)}</option>`).join('');
            return `<div class="sap-card ${rv()}"><div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                    <h5 class="mb-0"><i class="ri-file-list-3-line"></i>Term report</h5>
                    <select class="form-select form-select-sm no-print" id="sapTerm" style="max-width:320px">${opts}</select></div>
                <div id="sapReportBody"></div></div>`;
        },

        history: p => `<div class="sap-tl">${p.periods.slice().reverse().map(x => {
            const c = (p.conduct || []).find(k => k.label === x.label);
            const a = (p.attendance?.terms || []).find(k => k.key === x.key);
            return `<div class="sap-tl-item ${rv()}"><div class="sap-card">
                <div class="d-flex justify-content-between flex-wrap gap-2 align-items-start">
                    <div><h5 class="mb-1"><i class="ri-calendar-2-line"></i>${esc(x.label)}</h5><div class="text-muted" style="font-size:13px">${esc(x.class)} · ${x.subjects} subjects</div></div>
                    <div class="d-flex gap-2 flex-wrap">
                        <span class="sap-badge">${x.average}% avg</span>
                        ${x.position_label ? `<span class="sap-badge amber"><i class="ri-trophy-line"></i>${x.position_label} of ${x.class_size}</span>` : ''}
                        <span class="sap-badge ${x.failed ? 'rose' : 'green'}">${x.passed} passed${x.failed ? ` · ${x.failed} failed` : ''}</span>
                        ${a && a.rate != null ? `<span class="sap-badge"><i class="ri-calendar-check-line"></i>${a.rate}%</span>` : ''}
                    </div></div>
                <div class="row mt-2" style="font-size:13px">
                    <div class="col-md-4"><span class="text-muted">Best:</span> <b>${esc(x.best?.subject || '—')}</b> ${x.best ? x.best.score + '%' : ''}</div>
                    <div class="col-md-4"><span class="text-muted">Weakest:</span> <b>${esc(x.weakest?.subject || '—')}</b> ${x.weakest ? x.weakest.score + '%' : ''}</div>
                    <div class="col-md-4"><span class="text-muted">Class avg:</span> <b>${fmt(x.class_avg)}%</b> · top ${fmt(x.class_top)}%</div>
                </div>
                ${c && (c.teacher || c.principal) ? `<div class="mt-3">${c.teacher ? `<div class="sap-quote"><b>Class teacher</b>${esc(c.teacher)}</div>` : ''}${c.principal ? `<div class="sap-quote"><b>Principal</b>${esc(c.principal)}</div>` : ''}</div>` : ''}
            </div></div>`;
        }).join('')}</div>
        ${p.mock?.length ? `<div class="sap-card ${rv()}"><h5><i class="ri-file-paper-2-line"></i>Mock examinations</h5>${p.mock.map(m => `<div class="sap-li"><div class="grow"><div class="t">${esc(m.label)}</div>
            <div class="m">${m.subjects.slice(0, 6).map(s => `${esc(s.subject)} ${s.score}`).join(' · ')}${m.subjects.length > 6 ? ' …' : ''}</div></div><span class="sap-pill" style="background:${scoreBg(m.average)};color:${scoreFg(m.average)}">${m.average}%</span></div>`).join('')}</div>` : ''}`,

        conduct: p => {
            const at = p.attendance?.terms || [];
            const hasAtt = at.some(x => x.rate != null);
            const c = p.conduct?.[0];
            return `<div class="sap-grid g2">
                <div class="sap-card ${rv()}"><h5><i class="ri-calendar-check-line"></i>Attendance by term <small>with term average</small></h5>
                    ${hasAtt ? `<div class="sap-chart"><canvas id="cAtt"></canvas></div>` : '<p class="text-muted mb-0">Attendance has not been recorded for this student yet.</p>'}
                    ${p.attendance?.latest?.days ? `<div class="d-flex gap-2 flex-wrap mt-3">
                        <span class="sap-badge green">${p.attendance.latest.present} present</span><span class="sap-badge rose">${p.attendance.latest.absent} absent</span>
                        <span class="sap-badge amber">${p.attendance.latest.late || 0} late</span><span class="sap-badge">${p.attendance.latest.excused || 0} excused</span></div>` : ''}
                </div>
                <div class="sap-card ${rv()}"><h5><i class="ri-user-heart-line"></i>Conduct & skills <small>${c ? esc(c.label) : ''}</small></h5>
                    ${c && c.traits.length ? c.traits.map(t => `<div class="sap-trait"><span>${esc(t.trait)}</span>
                        <div class="sap-dots">${[1, 2, 3, 4, 5].map(i => `<span style="background:${t.score && i <= t.score ? `hsl(${(t.score - 1) * 32}, 70%, 52%)` : '#eef0f6'}"></span>`).join('')}</div>
                        <b style="text-align:right">${esc(t.value)}</b></div>`).join('') : '<p class="text-muted mb-0">No conduct ratings recorded yet.</p>'}
                </div>
            </div>
            ${(p.conduct || []).some(k => k.teacher || k.principal || k.guidance) ? `<div class="sap-card ${rv()}"><h5><i class="ri-chat-quote-line"></i>Comments history</h5>
                ${p.conduct.map(k => (k.teacher || k.principal || k.guidance) ? `<div class="mb-3"><div style="font-weight:600;margin-bottom:6px">${esc(k.label)}</div>
                    ${k.teacher ? `<div class="sap-quote"><b>Class teacher</b>${esc(k.teacher)}</div>` : ''}${k.principal ? `<div class="sap-quote"><b>Principal</b>${esc(k.principal)}</div>` : ''}${k.guidance ? `<div class="sap-quote"><b>Guidance counsellor</b>${esc(k.guidance)}</div>` : ''}</div>` : '').join('')}
            </div>` : ''}`;
        },

        plan: p => {
            const groups = { high: 'Act now', medium: 'Work on next', good: 'Keep doing', info: 'Notes' };
            return `<div class="sap-grid g21"><div>
                ${Object.entries(groups).map(([k, title]) => {
                    const list = p.suggestions.filter(s => s.priority === k);
                    return list.length ? `<h6 class="syne ${rv()}" style="font-weight:700;margin:4px 0 10px">${title} <span class="text-muted" style="font-family:Outfit;font-weight:400">· ${list.length}</span></h6>
                        ${list.map(s => `<div class="sap-sug ${k} ${rv()}"><div class="ic"><i class="${esc(s.icon)}"></i></div><div><div class="cat">${esc(s.category)}</div>
                        <div style="font-weight:600;margin:2px 0 4px">${esc(s.title)}</div><div style="color:var(--sub);font-size:13.5px">${esc(s.text)}</div></div></div>`).join('')}` : '';
                }).join('')}
                </div>
                <div>
                    <div class="sap-card ${rv()}"><h5><i class="ri-flag-2-line"></i>Targets for next term</h5>
                        ${(() => {
                            // next grade band for this class (junior A = 70+, senior A1 = 75+)
                            const bands = p.latest.is_senior ? [[40, 'E8'], [45, 'D7'], [50, 'C6'], [55, 'C5'], [60, 'C4'], [65, 'B3'], [70, 'B2'], [75, 'A1']] : [[40, 'D'], [50, 'C'], [60, 'B'], [70, 'A']];
                            const top = bands[bands.length - 1][0];
                            const targetOf = t => { const nx = bands.filter(b => b[0] > t); const pick = nx.find(b => b[0] - t >= 3) || nx[nx.length - 1]; return pick; };
                            return p.report.filter(r => r.total < top).sort((a, b) => a.total - b.total).slice(0, 6).map(r => ({ r, tg: targetOf(r.total) }));
                        })().map(({ r, tg }) => {
                            const target = tg[0];
                            return `<div class="sap-li"><div class="grow"><div class="t">${esc(r.subject)}</div><div class="m">now ${r.total}% → ${target}% for ${tg[1]}</div>
                                <div class="sap-mini mt-1"><div class="f" style="width:${r.total}%;background:${scoreFg(r.total)}"></div><div class="c" style="left:${target}%"></div></div></div>
                                <span class="sap-pill" style="color:var(--indigo)">+${(target - r.total).toFixed(1)}</span></div>`;
                        }).join('') || '<p class="text-muted mb-0">Every subject is already at a top grade. 🎉</p>'}
                    </div>
                    ${p.peers?.length ? `<div class="sap-card ${rv()}"><h5><i class="ri-team-line"></i>Learn with</h5>
                        ${p.peers.filter(x => /Study buddy/.test(x.reason)).map(x => `<div class="sap-li"><div class="grow"><div class="t">${esc(x.name)}</div><div class="m">${esc(x.reason)}</div></div></div>`).join('') || '<p class="text-muted mb-0">—</p>'}
                    </div>` : ''}
                </div></div>`;
        },

        compare: p => `
            <div class="sap-card ${rv()}"><h5><i class="ri-magic-line"></i>Suggested comparisons <small>picked by the system from ${esc(p.latest.class)}</small></h5>
                <div class="sap-grid g3" style="gap:10px">${(p.peers || []).map(x => `<div class="sap-peer" data-id="${x.id}"><i class="${esc(x.icon)}"></i>
                    <div style="flex:1;min-width:0"><div style="font-weight:600">${esc(x.name)}</div><div style="font-size:12px;color:var(--muted)">${esc(x.reason)}</div></div><span class="sap-pill">${x.avg}%</span></div>`).join('') || '<p class="text-muted">No classmates with scores yet.</p>'}</div>
                <div class="mt-3" style="position:relative;max-width:520px">
                    <input id="sapCmpSearch" class="form-control" placeholder="…or search any student to compare with" autocomplete="off">
                    <div class="sap-results" id="sapCmpResults"></div>
                </div>
            </div>
            <div id="sapCmpOut"></div>`,
    };

    const AFTER = {
        overview: p => {
            const per = p.periods;
            chart('cTrend', { type: 'line', data: { labels: per.map(x => x.label), datasets: [
                { label: p.student.name.split(' ')[1] || 'Student', data: per.map(x => x.average), borderColor: '#4f5bd5', backgroundColor: 'rgba(79,91,213,.12)', fill: true, tension: .35, pointRadius: 5, pointHoverRadius: 7 },
                { label: 'Class average', data: per.map(x => x.class_avg), borderColor: '#f59e0b', borderDash: [6, 5], tension: .35, pointRadius: 3 },
                { label: 'Class top', data: per.map(x => x.class_top), borderColor: '#10b981', borderDash: [2, 4], tension: .35, pointRadius: 0 },
            ] }, options: { maintainAspectRatio: false, scales: { y: { min: 0, max: 100, ticks: { callback: v => v + '%' } } },
                plugins: { tooltip: { callbacks: { afterBody: items => { const x = per[items[0].dataIndex]; return x.position_label ? `Position ${x.position_label} of ${x.class_size}` : ''; } } } } } });

            const rep = p.report;
            chart('cRadar', { type: 'radar', data: { labels: rep.map(r => r.subject.length > 14 ? r.subject.slice(0, 13) + '…' : r.subject), datasets: [
                { label: 'Score', data: rep.map(r => r.total), borderColor: '#7c3aed', backgroundColor: 'rgba(124,58,237,.18)', pointRadius: 3 },
                ...(rep.some(r => r.class_avg != null) ? [{ label: 'Class avg', data: rep.map(r => r.class_avg), borderColor: '#f59e0b', backgroundColor: 'rgba(245,158,11,.06)', borderDash: [5, 4], pointRadius: 0 }] : []),
            ] }, options: { maintainAspectRatio: false, scales: { r: { min: 0, max: 100, ticks: { display: false }, pointLabels: { font: { size: 10.5 } } } } } });

            chart('cBars', { type: 'bar', data: { labels: rep.map(r => r.subject), datasets: [
                { label: 'Score', data: rep.map(r => r.total), backgroundColor: rep.map(r => scoreFg(r.total)), borderRadius: 8, maxBarThickness: 34 },
                ...(rep.some(r => r.class_avg != null) ? [{ label: 'Class average', data: rep.map(r => r.class_avg), backgroundColor: 'rgba(148,160,184,.35)', borderRadius: 8, maxBarThickness: 34 }] : []),
            ] }, options: { maintainAspectRatio: false, scales: { y: { min: 0, max: 100 }, x: { ticks: { autoSkip: false, maxRotation: 50, font: { size: 11 } } } } } });
        },
        subjects: p => {
            const palette = ['#4f5bd5', '#7c3aed', '#0ea5e9', '#10b981', '#f59e0b', '#f43f5e', '#14b8a6', '#8b5cf6', '#ec4899', '#64748b', '#84cc16', '#06b6d4', '#a855f7', '#ef4444', '#22c55e'];
            chart('cSubTrend', { type: 'line', data: { labels: p.periods.map(x => x.label), datasets: p.matrix.map((m, i) => ({
                label: m.subject, data: p.periods.map(x => m.cells[x.key]?.score ?? null), borderColor: palette[i % palette.length],
                backgroundColor: palette[i % palette.length], tension: .3, spanGaps: true, pointRadius: 3 })) },
                options: { maintainAspectRatio: false, scales: { y: { min: 0, max: 100 } }, plugins: { legend: { position: 'right', labels: { boxWidth: 8, font: { size: 11 } } } } } });
        },
        report: p => {
            const sel = $('#sapTerm');
            const draw = () => {
                const key = sel.value, rows = p.reports[key] || [], per = p.periods.find(x => x.key === key);
                $('#sapReportBody').innerHTML = `
                    <div class="d-flex gap-2 flex-wrap mb-3">
                        <span class="sap-badge">${esc(per.class)}</span><span class="sap-badge">${per.average}% average</span><span class="sap-badge">Total ${per.total}</span>
                        ${per.position_label ? `<span class="sap-badge amber"><i class="ri-trophy-line"></i>${per.position_label} of ${per.class_size}</span>` : ''}
                        <span class="sap-badge ${per.failed ? 'rose' : 'green'}">${per.passed}/${per.subjects} passed</span></div>
                    <div style="overflow-x:auto"><table class="sap-table"><thead><tr>
                        <th>Subject</th><th>CA1</th><th>CA2</th><th>CA3</th><th>Exam</th><th>Total</th><th>Grade</th><th>Position</th><th style="min-width:130px">vs class</th><th>Hi / Lo</th><th>Teacher</th>
                    </tr></thead><tbody>${rows.map(r => `<tr class="${rv()}">
                        <td style="font-weight:600">${esc(r.subject)}${r.absent?.length ? ` <span class="sap-badge rose" title="Absent for ${esc(r.absent.join(', '))}">ABS</span>` : ''}</td>
                        <td>${r.ca1}</td><td>${r.ca2}</td><td>${r.ca3}</td><td>${r.exam}</td>
                        <td><b>${r.total}</b></td><td>${gradeChip(r.grade, r.total)} <span class="text-muted" style="font-size:12px">${esc(r.remark || '')}</span></td>
                        <td>${r.position ? `${r.position}<span class="text-muted" style="font-size:11.5px"> / ${r.of}</span>` : '—'}</td>
                        <td>${r.class_avg != null ? `<div class="sap-mini"><div class="f" style="width:${r.total}%;background:${scoreFg(r.total)}"></div><div class="c" style="left:${r.class_avg}%" title="class average ${r.class_avg}"></div></div>
                            <div style="font-size:11px;color:${r.total >= r.class_avg ? 'var(--green)' : 'var(--rose)'}">${r.total >= r.class_avg ? '+' : ''}${(r.total - r.class_avg).toFixed(1)} vs avg ${r.class_avg}</div>` : '—'}</td>
                        <td style="font-size:12.5px">${fmt(r.highest)} / ${fmt(r.lowest)}</td>
                        <td style="font-size:12.5px;color:var(--sub)">${esc(r.teacher || '—')}</td></tr>`).join('')}</tbody></table></div>`;
            };
            sel.onchange = draw; draw();
        },
        conduct: p => {
            const at = (p.attendance?.terms || []);
            if (!at.some(x => x.rate != null)) return;
            chart('cAtt', { type: 'bar', data: { labels: at.map(x => x.label), datasets: [
                { type: 'bar', label: 'Attendance %', data: at.map(x => x.rate), backgroundColor: at.map(x => x.rate == null ? '#eef0f6' : x.rate >= 90 ? '#10b981' : x.rate >= 75 ? '#f59e0b' : '#f43f5e'), borderRadius: 8, maxBarThickness: 40 },
                { type: 'line', label: 'Term average', data: at.map(x => x.average), borderColor: '#4f5bd5', tension: .3, pointRadius: 4 },
            ] }, options: { maintainAspectRatio: false, scales: { y: { min: 0, max: 100 } } } });
        },
        compare: p => {
            document.querySelectorAll('.sap-peer').forEach(el => el.onclick = () => runCompare(+el.dataset.id));
            attachSearch($('#sapCmpSearch'), $('#sapCmpResults'), s => runCompare(s.id));
        },
    };

    // ── Compare ────────────────────────────────────────────────────────
    function runCompare(otherId) {
        if (!profile) return;
        if (otherId === profile.student.id) { toast('Pick a different student'); return; }
        showPane('compare');
        const out = $('#sapCmpOut');
        out.innerHTML = `<div class="sap-skel" style="height:260px"></div>`;
        api(URLS.compare.replace('__A__', profile.student.id).replace('__B__', otherId)).then(({ a, b }) => {
            history.replaceState(null, '', URLS.page + `?student=${a.student.id}&compare=${b.student.id}`);
            out.innerHTML = compareHtml(a, b);
            requestAnimationFrame(() => out.querySelectorAll('.sap-dual .bar span').forEach(s => s.style.width = s.dataset.w + '%'));
            compareCharts(a, b);
            out.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }).catch(err => out.innerHTML = `<div class="sap-card text-danger">${esc(err.message)}</div>`);
    }

    function compareHtml(a, b) {
        rvI = 0;
        const A = a.latest, B = b.latest;
        if (!A || !B) return `<div class="sap-card">${esc((A ? b : a).student.name)} has no scores to compare yet.</div>`;
        const ra = Object.fromEntries((a.report || []).map(r => [r.subject, r.total]));
        const rb = Object.fromEntries((b.report || []).map(r => [r.subject, r.total]));
        const subjects = [...new Set([...Object.keys(ra), ...Object.keys(rb)])].sort((x, y) => ((rb[y] ?? 0) + (ra[y] ?? 0)) - ((rb[x] ?? 0) + (ra[x] ?? 0)));
        const common = subjects.filter(s => ra[s] != null && rb[s] != null);
        const winsA = common.filter(s => ra[s] > rb[s]).length, winsB = common.filter(s => rb[s] > ra[s]).length;
        const first = n => n.split(' ')[1] || n;
        const nA = first(a.student.name), nB = first(b.student.name);
        const diff = +(A.average - B.average).toFixed(1);
        const bigGap = common.map(s => ({ s, d: ra[s] - rb[s] })).sort((x, y) => Math.abs(y.d) - Math.abs(x.d))[0];
        const sameTerm = A.key === B.key;

        const verdict = [
            `${diff === 0 ? `${nA} and ${nB} are level` : `${diff > 0 ? nA : nB} is ahead by ${Math.abs(diff)} points`} on average (${A.average}% vs ${B.average}%)${sameTerm ? '' : ` — note: ${nA}'s latest term is ${A.label}, ${nB}'s is ${B.label}`}.`,
            common.length ? `Head to head across ${common.length} shared subjects: ${nA} wins ${winsA}, ${nB} wins ${winsB}${common.length - winsA - winsB ? `, ${common.length - winsA - winsB} tied` : ''}.` : '',
            bigGap ? `Biggest gap: ${bigGap.s} (${bigGap.d > 0 ? nA : nB} by ${Math.abs(bigGap.d).toFixed(1)}).` : '',
            (b.insights?.strengths || []).filter(x => (ra[x.subject] ?? 100) < x.score - 10).slice(0, 1).map(x => `${nA} could learn from ${nB} in ${x.subject}.`)[0] || '',
            (a.insights?.strengths || []).filter(x => (rb[x.subject] ?? 100) < x.score - 10).slice(0, 1).map(x => `${nA} can help ${nB} in ${x.subject}.`)[0] || '',
        ].filter(Boolean);

        const row = (label, va, vb, better = 'high', suffix = '') => {
            const win = va == null || vb == null || va === vb ? 0 : ((better === 'high' ? va > vb : va < vb) ? 1 : 2);
            return `<div class="sap-li"><div style="flex:1;text-align:right" class="${win === 1 ? 'sap-win' : ''}">${va ?? '—'}${va != null ? suffix : ''}</div>
                <div style="width:190px;text-align:center;color:var(--sub);font-size:13px">${label}</div><div style="flex:1" class="${win === 2 ? 'sap-win' : ''}">${vb ?? '—'}${vb != null ? suffix : ''}</div></div>`;
        };

        return `
        <div class="sap-card ${rv()}">
            <div class="sap-vs">
                <div class="side">${av(a.student, 'xl')}<h5 class="syne mt-2 mb-0" style="justify-content:center">${esc(a.student.name)}</h5><div class="text-muted" style="font-size:13px">${esc(A.class)} · ${esc(A.label)}</div></div>
                <div class="vs">VS</div>
                <div class="side">${av(b.student, 'xl')}<h5 class="syne mt-2 mb-0" style="justify-content:center">${esc(b.student.name)}</h5><div class="text-muted" style="font-size:13px">${esc(B.class)} · ${esc(B.label)}</div>
                    <a class="small no-print" href="${URLS.page}?student=${b.student.id}">open profile →</a></div>
            </div>
            <div class="sap-quote mt-3" style="border-left-color:var(--violet)"><b>Analysis</b>${verdict.map(esc).join(' ')}</div>
        </div>
        <div class="sap-grid g2">
            <div class="sap-card ${rv()}"><h5><i class="ri-scales-line"></i>Head to head</h5>
                ${row('Average', A.average, B.average, 'high', '%')}
                ${row('Position in class', A.position, B.position, 'low')}
                ${row('Subjects passed', A.passed, B.passed)}
                ${row('Distinctions', A.a_count, B.a_count)}
                ${row('Attendance', a.attendance?.latest?.rate ?? null, b.attendance?.latest?.rate ?? null, 'high', '%')}
                ${row('CA average', a.insights?.ca_avg, b.insights?.ca_avg, 'high', '%')}
                ${row('Exam average', a.insights?.exam_avg, b.insights?.exam_avg, 'high', '%')}
                ${row('Trend (pts/term)', a.insights?.trend, b.insights?.trend)}
                ${row('Best ever average', a.insights?.best_ever?.average, b.insights?.best_ever?.average, 'high', '%')}
            </div>
            <div class="sap-card ${rv()}"><h5><i class="ri-radar-line"></i>Shared subjects</h5><div class="sap-chart"><canvas id="cCmpRadar"></canvas></div></div>
        </div>
        <div class="sap-card ${rv()}"><h5><i class="ri-bar-chart-horizontal-line"></i>Subject by subject <small><span style="color:var(--indigo)">■</span> ${esc(nA)} · <span style="color:var(--cyan)">■</span> ${esc(nB)}</small></h5>
            ${subjects.map(s => `<div class="sap-dual">
                <div class="d-flex gap-2 align-items-center"><span class="lv ${ra[s] > (rb[s] ?? -1) ? 'sap-win' : ''}" style="width:40px">${ra[s] ?? '—'}</span><div class="bar left" style="flex:1"><span data-w="${ra[s] ?? 0}"></span></div></div>
                <div class="lbl" title="${esc(s)}">${esc(s)}</div>
                <div class="d-flex gap-2 align-items-center"><div class="bar right" style="flex:1"><span data-w="${rb[s] ?? 0}"></span></div><span class="${rb[s] > (ra[s] ?? -1) ? 'sap-win' : ''}" style="width:40px">${rb[s] ?? '—'}</span></div>
            </div>`).join('')}
        </div>
        <div class="sap-card ${rv()}"><h5><i class="ri-line-chart-line"></i>Average over time</h5><div class="sap-chart"><canvas id="cCmpTrend"></canvas></div></div>`;
    }

    function compareCharts(a, b) {
        const ra = Object.fromEntries((a.report || []).map(r => [r.subject, r.total]));
        const rb = Object.fromEntries((b.report || []).map(r => [r.subject, r.total]));
        const common = Object.keys(ra).filter(s => rb[s] != null);
        if (common.length >= 3) {
            chart('cCmpRadar', { type: 'radar', data: { labels: common.map(s => s.length > 14 ? s.slice(0, 13) + '…' : s), datasets: [
                { label: a.student.name, data: common.map(s => ra[s]), borderColor: '#4f5bd5', backgroundColor: 'rgba(79,91,213,.15)' },
                { label: b.student.name, data: common.map(s => rb[s]), borderColor: '#0ea5e9', backgroundColor: 'rgba(14,165,233,.15)' },
            ] }, options: { maintainAspectRatio: false, scales: { r: { min: 0, max: 100, ticks: { display: false } } } } });
        } else if ($('#cCmpRadar')) {
            $('#cCmpRadar').parentElement.innerHTML = '<p class="text-muted">Fewer than 3 shared subjects — see the bars below.</p>';
        }
        const labels = [...new Set([...a.periods, ...b.periods].sort((x, y) => x.session_id - y.session_id || x.term_id - y.term_id).map(x => x.label))];
        const series = p => labels.map(l => p.periods.find(x => x.label === l)?.average ?? null);
        chart('cCmpTrend', { type: 'line', data: { labels, datasets: [
            { label: a.student.name, data: series(a), borderColor: '#4f5bd5', backgroundColor: '#4f5bd5', tension: .35, spanGaps: true, pointRadius: 5 },
            { label: b.student.name, data: series(b), borderColor: '#0ea5e9', backgroundColor: '#0ea5e9', tension: .35, spanGaps: true, pointRadius: 5 },
        ] }, options: { maintainAspectRatio: false, scales: { y: { min: 0, max: 100 } } } });
    }

    function toast(msg) {
        if (window.Swal) Swal.fire({ toast: true, position: 'top-end', timer: 1800, showConfirmButton: false, icon: 'success', title: msg });
    }

    renderRecent();
    if (INITIAL.student) load(INITIAL.student, CAN.compare ? INITIAL.compare : null);
})();
</script>
</div>
@endsection
