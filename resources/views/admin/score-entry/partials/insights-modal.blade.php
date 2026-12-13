{{-- resources/views/admin/score-entry/partials/insights-modal.blade.php --}}
{{-- Academic Insights: AI-style console + animated analytics for the selected term/session. --}}

<style>
#insightsModal {
    --ai-bg: #0b1020;
    --ai-panel: #111833;
    --ai-panel-2: #151d3d;
    --ai-line: rgba(148, 163, 255, .14);
    --ai-text: #e6e9ff;
    --ai-sub: #9aa3c7;
    --ai-indigo: #7c8cff;
    --ai-violet: #a78bfa;
    --ai-cyan: #22d3ee;
    --ai-green: #34d399;
    --ai-amber: #fbbf24;
    --ai-rose: #fb7185;
    --ai-mono: ui-monospace, SFMono-Regular, Menlo, Consolas, "Liberation Mono", monospace;
}
#insightsModal .modal-dialog { max-width: 1320px; }
#insightsModal .modal-content {
    background: radial-gradient(1200px 500px at 85% -10%, rgba(124,140,255,.18), transparent 60%),
                radial-gradient(900px 500px at -10% 110%, rgba(34,211,238,.10), transparent 60%),
                var(--ai-bg);
    color: var(--ai-text);
    border: 1px solid var(--ai-line);
    border-radius: 20px;
    overflow: hidden;
    height: 90vh;
    font-family: 'Outfit', system-ui, sans-serif;
}

/* ── Header ─────────────────────────────────────────── */
#insightsModal .ai-head {
    display: flex; align-items: center; gap: 16px; flex-wrap: wrap;
    padding: 16px 22px; border-bottom: 1px solid var(--ai-line);
    background: rgba(11,16,32,.6); backdrop-filter: blur(6px);
}
#insightsModal .ai-orb {
    width: 46px; height: 46px; border-radius: 50%; position: relative; flex: none;
    background: conic-gradient(from 0deg, var(--ai-indigo), var(--ai-cyan), var(--ai-violet), var(--ai-indigo));
    animation: ai-spin 6s linear infinite;
    box-shadow: 0 0 24px rgba(124,140,255,.55);
}
#insightsModal .ai-orb::after {
    content: ""; position: absolute; inset: 5px; border-radius: 50%;
    background: radial-gradient(circle at 35% 30%, #2a3570, var(--ai-bg) 70%);
}
#insightsModal .ai-orb i {
    position: absolute; inset: 0; display: grid; place-items: center; z-index: 1;
    font-size: 20px; color: #fff; animation: ai-spin 6s linear infinite reverse;
}
#insightsModal .ai-orb.thinking { animation-duration: 1.2s; }
#insightsModal .ai-orb.thinking i { animation-duration: 1.2s; }
#insightsModal .ai-orb .ring {
    position: absolute; inset: -6px; border-radius: 50%; border: 2px solid rgba(124,140,255,.5);
    animation: ai-pulse 2.2s ease-out infinite;
}
#insightsModal .ai-title { font-family: 'Syne', sans-serif; font-weight: 800; font-size: 20px; margin: 0; letter-spacing: .2px; }
#insightsModal .ai-meta { color: var(--ai-sub); font-size: 13px; }
#insightsModal .ai-head .ai-tools { margin-left: auto; display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
#insightsModal .ai-select {
    background: var(--ai-panel); color: var(--ai-text); border: 1px solid var(--ai-line);
    border-radius: 10px; padding: 7px 10px; font-size: 13px; min-width: 190px;
}
#insightsModal .ai-btn {
    background: var(--ai-panel); color: var(--ai-text); border: 1px solid var(--ai-line);
    border-radius: 10px; padding: 7px 12px; font-size: 13px; display: inline-flex; gap: 6px; align-items: center;
    transition: all .2s;
}
#insightsModal .ai-btn:hover { border-color: var(--ai-indigo); color: #fff; transform: translateY(-1px); }
#insightsModal .ai-close { background: transparent; border: none; color: var(--ai-sub); font-size: 24px; line-height: 1; padding: 0 4px; }
#insightsModal .ai-close:hover { color: #fff; }

/* ── Layout ─────────────────────────────────────────── */
#insightsModal .ai-body { display: grid; grid-template-columns: minmax(320px, 5fr) minmax(0, 7fr); height: calc(90vh - 79px); min-height: 0; }
#insightsModal .ai-console-wrap { display: flex; flex-direction: column; border-right: 1px solid var(--ai-line); min-height: 0; min-width: 0; }
#insightsModal .ai-panels { display: flex; flex-direction: column; min-height: 0; min-width: 0; }
@media (max-width: 991.98px) {
    #insightsModal .modal-content { height: auto; min-height: 100vh; border-radius: 0; }
    #insightsModal .ai-body { grid-template-columns: 1fr; height: auto; }
    #insightsModal .ai-console-wrap { border-right: none; border-bottom: 1px solid var(--ai-line); height: 60vh; }
    #insightsModal .ai-scroll { max-height: none; }
    #insightsModal .ai-head .ai-tools { margin-left: 0; width: 100%; }
    #insightsModal .ai-select { flex: 1; min-width: 0; }
    #insightsModal .ai-head { position: relative; padding-right: 48px; }
    #insightsModal .ai-close { position: absolute; top: 14px; right: 14px; }
    #insightsModal .ring-wrap { flex-wrap: wrap; }
}

/* ── Console ────────────────────────────────────────── */
#insightsModal .ai-console-bar {
    display: flex; align-items: center; gap: 8px; padding: 10px 16px; font-size: 12px; color: var(--ai-sub);
    border-bottom: 1px solid var(--ai-line); font-family: var(--ai-mono);
}
#insightsModal .ai-console-bar .dot { width: 10px; height: 10px; border-radius: 50%; }
#insightsModal .ai-console {
    flex: 1; overflow-y: auto; padding: 14px 16px 6px; font-family: var(--ai-mono); font-size: 13px; line-height: 1.65;
    scroll-behavior: smooth;
}
#insightsModal .ai-line { display: flex; gap: 10px; margin-bottom: 7px; animation: ai-fade-up .35s ease both; }
#insightsModal .ai-line .tag {
    flex: none; font-size: 10px; text-transform: uppercase; letter-spacing: .6px; padding: 2px 6px; border-radius: 6px;
    height: fit-content; margin-top: 2px; min-width: 58px; text-align: center; font-weight: 700;
}
#insightsModal .ai-line .txt { white-space: pre-wrap; word-break: break-word; }
#insightsModal .ai-line.sys .tag     { background: rgba(154,163,199,.15); color: var(--ai-sub); }
#insightsModal .ai-line.sys .txt     { color: var(--ai-sub); }
#insightsModal .ai-line.info .tag    { background: rgba(124,140,255,.18); color: var(--ai-indigo); }
#insightsModal .ai-line.success .tag { background: rgba(52,211,153,.16); color: var(--ai-green); }
#insightsModal .ai-line.warn .tag    { background: rgba(251,191,36,.16); color: var(--ai-amber); }
#insightsModal .ai-line.danger .tag  { background: rgba(251,113,133,.16); color: var(--ai-rose); }
#insightsModal .ai-line.insight .tag { background: rgba(34,211,238,.15); color: var(--ai-cyan); }
#insightsModal .ai-line.user .tag    { background: transparent; color: var(--ai-violet); min-width: auto; padding: 2px 0; }
#insightsModal .ai-line.user .txt    { color: #fff; }
#insightsModal .ai-line.out .tag     { visibility: hidden; }
#insightsModal .ai-line.out .txt     { color: #cbd2f5; }
#insightsModal .ai-caret { display: inline-block; width: 8px; height: 15px; background: var(--ai-cyan); vertical-align: -2px; margin-left: 2px; animation: ai-blink 1s steps(1) infinite; }
#insightsModal .ai-thinking { color: var(--ai-sub); font-family: var(--ai-mono); font-size: 12px; padding: 0 16px 8px; min-height: 22px; }
#insightsModal .ai-thinking span { display: inline-block; animation: ai-bounce 1.2s infinite; }
#insightsModal .ai-thinking span:nth-child(2) { animation-delay: .15s; }
#insightsModal .ai-thinking span:nth-child(3) { animation-delay: .3s; }
#insightsModal .ai-prompt {
    display: flex; align-items: center; gap: 8px; padding: 10px 14px; border-top: 1px solid var(--ai-line);
    background: rgba(17,24,51,.7); font-family: var(--ai-mono);
}
#insightsModal .ai-prompt span { color: var(--ai-violet); font-weight: 700; }
#insightsModal .ai-prompt input {
    flex: 1; background: transparent; border: none; outline: none; color: #fff; font-family: var(--ai-mono); font-size: 13px;
}
#insightsModal .ai-chips { display: flex; gap: 6px; flex-wrap: wrap; padding: 0 14px 10px; background: rgba(17,24,51,.7); }
#insightsModal .ai-chip {
    font-family: var(--ai-mono); font-size: 11px; color: var(--ai-sub); background: var(--ai-panel-2);
    border: 1px solid var(--ai-line); border-radius: 20px; padding: 3px 10px; cursor: pointer; transition: all .2s;
}
#insightsModal .ai-chip:hover { color: #fff; border-color: var(--ai-cyan); }

/* ── Tabs / panels ──────────────────────────────────── */
#insightsModal .ai-tabs { display: flex; gap: 6px; padding: 12px 18px; border-bottom: 1px solid var(--ai-line); overflow-x: auto; flex: none; }
#insightsModal .ai-tab {
    background: transparent; border: 1px solid transparent; color: var(--ai-sub); border-radius: 30px;
    padding: 6px 14px; font-size: 13px; white-space: nowrap; transition: all .25s; display: inline-flex; gap: 6px; align-items: center;
}
#insightsModal .ai-tab:hover { color: #fff; }
#insightsModal .ai-tab.active {
    color: #fff; border-color: rgba(124,140,255,.5);
    background: linear-gradient(135deg, rgba(124,140,255,.25), rgba(167,139,250,.18));
    box-shadow: 0 0 18px rgba(124,140,255,.25);
}
#insightsModal .ai-tab .count { font-size: 10px; background: rgba(251,113,133,.25); color: var(--ai-rose); border-radius: 10px; padding: 0 6px; }
#insightsModal .ai-scroll { flex: 1; overflow-y: auto; padding: 18px; min-height: 0; }
#insightsModal .ai-pane { display: none; }
#insightsModal .ai-pane.active { display: block; }

#insightsModal .ai-card {
    background: linear-gradient(180deg, rgba(21,29,61,.95), rgba(17,24,51,.95));
    border: 1px solid var(--ai-line); border-radius: 16px; padding: 16px; margin-bottom: 14px;
}
#insightsModal .ai-card h6 {
    font-family: 'Syne', sans-serif; font-weight: 700; color: #fff; font-size: 14px; margin: 0 0 12px;
    display: flex; align-items: center; gap: 8px;
}
#insightsModal .ai-card h6 small { color: var(--ai-sub); font-family: 'Outfit', sans-serif; font-weight: 400; font-size: 12px; }
#insightsModal .ai-grid { display: grid; gap: 14px; }
#insightsModal .ai-grid.g2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
#insightsModal .ai-grid.g3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
#insightsModal .ai-grid.g5 { grid-template-columns: repeat(5, minmax(0, 1fr)); }
@media (max-width: 1199.98px) { #insightsModal .ai-grid.g5 { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
@media (max-width: 767.98px) {
    #insightsModal .ai-grid.g2, #insightsModal .ai-grid.g3, #insightsModal .ai-grid.g5 { grid-template-columns: 1fr 1fr; }
}
@media (max-width: 575.98px) { #insightsModal .ai-grid.g2, #insightsModal .ai-grid.g3 { grid-template-columns: 1fr; } }

/* reveal: children animate in with a stagger */
#insightsModal .rv { opacity: 0; }
#insightsModal .ai-pane.active .rv { animation: ai-fade-up .55s cubic-bezier(.2,.8,.2,1) both; animation-delay: calc(var(--i, 0) * 70ms); }

/* KPI */
#insightsModal .kpi { background: var(--ai-panel-2); border: 1px solid var(--ai-line); border-radius: 14px; padding: 14px; position: relative; overflow: hidden; }
#insightsModal .kpi::before { content: ""; position: absolute; inset: 0 0 auto 0; height: 3px; background: var(--k, var(--ai-indigo)); }
#insightsModal .kpi .v { font-family: 'Syne', sans-serif; font-weight: 800; font-size: 26px; color: #fff; line-height: 1.1; }
#insightsModal .kpi .l { color: var(--ai-sub); font-size: 12px; margin-top: 4px; }

/* Ring */
#insightsModal .ring-wrap { display: flex; align-items: center; gap: 18px; }
#insightsModal .ring-svg circle { transition: stroke-dashoffset 1.4s cubic-bezier(.2,.8,.2,1); }
#insightsModal .ring-label { font-family: 'Syne', sans-serif; font-weight: 800; fill: #fff; font-size: 20px; }

/* Bars */
#insightsModal .hbar { margin-bottom: 10px; }
#insightsModal .hbar .top { display: flex; justify-content: space-between; font-size: 12.5px; margin-bottom: 4px; gap: 10px; }
#insightsModal .hbar .top .n { color: var(--ai-text); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
#insightsModal .hbar .top .s { color: var(--ai-sub); flex: none; }
#insightsModal .hbar .track { height: 8px; background: rgba(255,255,255,.06); border-radius: 8px; overflow: hidden; }
#insightsModal .hbar .fill { height: 100%; width: 0; border-radius: 8px; background: var(--c, linear-gradient(90deg, var(--ai-indigo), var(--ai-cyan))); transition: width 1.2s cubic-bezier(.2,.8,.2,1); }

#insightsModal .vbars { display: flex; align-items: flex-end; gap: 8px; height: 150px; padding-top: 10px; }
#insightsModal .vbars .col { flex: 1; display: flex; flex-direction: column; align-items: center; gap: 6px; height: 100%; justify-content: flex-end; }
#insightsModal .vbars .bar { width: 100%; max-width: 38px; height: 0; border-radius: 8px 8px 3px 3px; background: linear-gradient(180deg, var(--ai-cyan), var(--ai-indigo)); transition: height 1.2s cubic-bezier(.2,.8,.2,1); position: relative; }
#insightsModal .vbars .bar b { position: absolute; top: -18px; left: 50%; transform: translateX(-50%); font-size: 11px; color: #fff; font-weight: 600; }
#insightsModal .vbars .x { font-size: 10.5px; color: var(--ai-sub); white-space: nowrap; }

/* Lists */
#insightsModal .row-item {
    display: flex; align-items: center; gap: 12px; padding: 10px 12px; border-radius: 12px;
    background: rgba(255,255,255,.025); border: 1px solid transparent; margin-bottom: 8px; transition: all .2s;
}
#insightsModal .row-item:hover { border-color: var(--ai-line); background: rgba(124,140,255,.06); transform: translateX(3px); }
#insightsModal .rank {
    width: 32px; height: 32px; border-radius: 10px; display: grid; place-items: center; font-weight: 800; flex: none;
    background: var(--ai-panel-2); color: var(--ai-sub); font-family: 'Syne', sans-serif; font-size: 13px;
}
#insightsModal .rank.r1 { background: linear-gradient(135deg, #fde68a, #f59e0b); color: #3b2300; box-shadow: 0 0 16px rgba(245,158,11,.45); }
#insightsModal .rank.r2 { background: linear-gradient(135deg, #e5e7eb, #9ca3af); color: #1f2937; }
#insightsModal .rank.r3 { background: linear-gradient(135deg, #fdba74, #c2410c); color: #fff; }
#insightsModal .who { flex: 1; min-width: 0; }
#insightsModal .who .n { color: #fff; font-weight: 600; font-size: 14px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
#insightsModal .who .m { color: var(--ai-sub); font-size: 12px; }
#insightsModal .score-pill { font-family: 'Syne', sans-serif; font-weight: 800; font-size: 15px; color: #fff; flex: none; }
#insightsModal .chip {
    display: inline-flex; gap: 4px; align-items: center; font-size: 11.5px; padding: 2px 8px; border-radius: 20px; margin: 2px 4px 2px 0;
    background: rgba(255,255,255,.06); color: var(--ai-text); border: 1px solid var(--ai-line);
}
#insightsModal .chip.bad { background: rgba(251,113,133,.12); color: #fecdd3; border-color: rgba(251,113,133,.3); }
#insightsModal .chip.good { background: rgba(52,211,153,.12); color: #a7f3d0; border-color: rgba(52,211,153,.3); }
#insightsModal .muted { color: var(--ai-sub); }
#insightsModal .up { color: var(--ai-green); }
#insightsModal .down { color: var(--ai-rose); }

#insightsModal details.fold { border: 1px solid var(--ai-line); border-radius: 12px; margin-bottom: 10px; background: rgba(255,255,255,.02); overflow: hidden; }
#insightsModal details.fold summary { list-style: none; cursor: pointer; padding: 12px 14px; display: flex; align-items: center; gap: 12px; }
#insightsModal details.fold summary::-webkit-details-marker { display: none; }
#insightsModal details.fold[open] summary { border-bottom: 1px solid var(--ai-line); background: rgba(124,140,255,.06); }
#insightsModal details.fold .inner { padding: 12px 14px; animation: ai-fade-up .35s ease both; }

#insightsModal .tier { border-radius: 16px; padding: 16px; border: 1px solid var(--ai-line); position: relative; overflow: hidden; }
#insightsModal .tier::after { content: ""; position: absolute; width: 160px; height: 160px; right: -50px; top: -60px; border-radius: 50%; background: var(--t); opacity: .18; filter: blur(8px); }
#insightsModal .tier .big { font-family: 'Syne', sans-serif; font-weight: 800; font-size: 30px; color: #fff; }

#insightsModal .reco { display: flex; gap: 10px; padding: 10px 0; border-bottom: 1px dashed var(--ai-line); font-size: 13.5px; }
#insightsModal .reco:last-child { border-bottom: none; }
#insightsModal .reco i { color: var(--ai-amber); font-size: 17px; flex: none; }

/* Loading */
#insightsModal .ai-loading { display: grid; place-items: center; height: 100%; text-align: center; color: var(--ai-sub); }
#insightsModal .ai-loading .big-orb { width: 110px; height: 110px; margin: 0 auto 18px; }
#insightsModal .ai-loading .big-orb i { font-size: 38px; }
#insightsModal .ai-loading .steps div { opacity: .35; transition: opacity .3s; font-family: var(--ai-mono); font-size: 12.5px; }
#insightsModal .ai-loading .steps div.on { opacity: 1; color: var(--ai-cyan); }

/* Hero button */
.btn-hero-ai {
    background: linear-gradient(135deg, #6366f1, #8b5cf6 55%, #06b6d4); border-color: transparent; color: #fff;
    box-shadow: 0 6px 22px rgba(99,102,241,.45); position: relative; overflow: hidden;
}
.btn-hero-ai::after {
    content: ""; position: absolute; top: 0; left: -60%; width: 40%; height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,.45), transparent); transform: skewX(-20deg);
    animation: ai-shine 3.5s ease-in-out infinite;
}
.btn-hero-ai:hover { color: #fff; box-shadow: 0 8px 28px rgba(99,102,241,.6); }

@keyframes ai-spin { to { transform: rotate(360deg); } }
@keyframes ai-pulse { 0% { transform: scale(.9); opacity: .9; } 100% { transform: scale(1.35); opacity: 0; } }
@keyframes ai-blink { 50% { opacity: 0; } }
@keyframes ai-bounce { 0%, 80%, 100% { transform: translateY(0); opacity: .4; } 40% { transform: translateY(-4px); opacity: 1; } }
@keyframes ai-fade-up { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: none; } }
@keyframes ai-shine { 0%, 60% { left: -60%; } 100% { left: 130%; } }
@media (prefers-reduced-motion: reduce) {
    #insightsModal *, .btn-hero-ai::after { animation: none !important; transition: none !important; }
    #insightsModal .rv { opacity: 1; }
}
</style>

<div class="modal fade" id="insightsModal" tabindex="-1" aria-labelledby="insightsTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-lg-down">
        <div class="modal-content">
            <div class="ai-head">
                <div class="ai-orb" id="aiOrb"><span class="ring"></span><i class="ri-sparkling-2-fill"></i></div>
                <div>
                    <h5 class="ai-title" id="insightsTitle">Academic Insights</h5>
                    <div class="ai-meta" id="aiMeta">AI analyst · reading score sheets…</div>
                </div>
                <div class="ai-tools">
                    <select class="ai-select" id="aiScope" aria-label="Scope">
                        <option value="">Whole school</option>
                    </select>
                    <button type="button" class="ai-btn" id="aiReplay" title="Replay the commentary"><i class="ri-restart-line"></i> Replay</button>
                    <button type="button" class="ai-btn" id="aiSkip" title="Show everything now"><i class="ri-skip-forward-line"></i> Skip</button>
                    <button type="button" class="ai-btn" id="aiPrint" title="Print this report"><i class="ri-printer-line"></i></button>
                    <button type="button" class="ai-close" data-bs-dismiss="modal" aria-label="Close">&times;</button>
                </div>
            </div>

            <div class="ai-body" id="aiBody">
                <div class="ai-loading" style="grid-column: 1 / -1;">
                    <div>
                        <div class="ai-orb thinking big-orb"><span class="ring"></span><i class="ri-sparkling-2-fill"></i></div>
                        <div style="font-family:'Syne',sans-serif;font-weight:700;color:#fff;font-size:18px;margin-bottom:10px;">Analysing scores…</div>
                        <div class="steps" id="aiSteps">
                            <div>› reading score sheets</div>
                            <div>› ranking students</div>
                            <div>› tracing failures to their causes</div>
                            <div>› comparing teachers, classes and terms</div>
                            <div>› checking scholarship criteria</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const URL_INSIGHTS = @json(route('admin.score-entry.insights'));
    const TERM_ID      = @json($selectedTermId);
    const SESSION_ID   = @json($selectedSessionId);

    let modal, data = null, scopeId = '', typing = null, skip = false, history = [], histPos = -1;
    const $ = (s, r = document) => r.querySelector(s);
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const fmt = n => Number(n ?? 0).toLocaleString();
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const TAGS = { sys: 'system', info: 'analysis', success: 'highlight', warn: 'notice', danger: 'alert', insight: 'insight', user: '›', out: '' };

    // ── Open ────────────────────────────────────────────────────────────
    window.openInsights = function () {
        if (!TERM_ID || !SESSION_ID) {
            const msg = 'Select a session and term, click Load, then open Academic Insights.';
            if (window.Swal) Swal.fire({ icon: 'info', title: 'Choose a term first', text: msg });
            else alert(msg);
            return;
        }
        modal = modal || new bootstrap.Modal(document.getElementById('insightsModal'));
        modal.show();
        load(scopeId);
    };

    document.getElementById('insightsModal').addEventListener('hidden.bs.modal', () => stopTyping());

    function load(classId) {
        stopTyping();
        data = null;
        $('#aiOrb').classList.add('thinking');
        $('#aiBody').innerHTML = loadingHtml();
        $('#aiMeta').textContent = 'AI analyst · reading score sheets…';
        let step = 0;
        const steps = () => document.querySelectorAll('#aiSteps div');
        const stepTimer = setInterval(() => { const s = steps(); if (s[step]) s[step].classList.add('on'); step++; }, 380);

        const qs = new URLSearchParams({ termid: TERM_ID, sessionid: SESSION_ID });
        if (classId) qs.set('schoolclassid', classId);

        fetch(URL_INSIGHTS + '?' + qs, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(r => r.json().then(j => ({ ok: r.ok, j })))
            .then(({ ok, j }) => {
                if (!ok) throw new Error(j.message || 'Request failed');
                // let the loading steps finish for a beat so it feels considered
                setTimeout(() => { clearInterval(stepTimer); render(j); }, reduced ? 0 : Math.max(0, 1900 - step * 380));
            })
            .catch(err => {
                clearInterval(stepTimer);
                $('#aiOrb').classList.remove('thinking');
                $('#aiBody').innerHTML = `<div class="ai-loading" style="grid-column:1/-1"><div><i class="ri-error-warning-line" style="font-size:42px;color:var(--ai-rose)"></i>
                    <div style="color:#fff;font-size:16px;margin:8px 0 4px">Couldn't build the report</div><div>${esc(err.message)}</div></div></div>`;
            });
    }

    function loadingHtml() {
        return $('#aiBody').innerHTML.includes('aiSteps') && !data ? $('#aiBody').innerHTML.replace(/ on"/g, '"').replace(/class="on"/g, '') :
            `<div class="ai-loading" style="grid-column:1/-1"><div>
                <div class="ai-orb thinking big-orb"><span class="ring"></span><i class="ri-sparkling-2-fill"></i></div>
                <div style="font-family:'Syne',sans-serif;font-weight:700;color:#fff;font-size:18px;margin-bottom:10px;">Analysing scores…</div>
                <div class="steps" id="aiSteps"><div>› reading score sheets</div><div>› ranking students</div><div>› tracing failures to their causes</div><div>› comparing teachers, classes and terms</div><div>› checking scholarship criteria</div></div>
            </div></div>`;
    }

    // ── Render ──────────────────────────────────────────────────────────
    function render(d) {
        data = d;
        const m = d.meta;
        $('#aiOrb').classList.remove('thinking');
        $('#aiMeta').innerHTML = `${esc(m.scope)} · ${esc(m.term)} ${esc(m.session)} · <span style="opacity:.7">${esc(m.generated_at)}</span>`;

        const sel = $('#aiScope');
        sel.innerHTML = '<option value="">Whole school</option>' +
            (m.classes || []).map(c => `<option value="${c.id}" ${String(c.id) === String(m.class_id ?? '') ? 'selected' : ''}>${esc(c.name)}</option>`).join('');

        if (d.empty) {
            const n = missingCount(d);
            $('#aiBody').innerHTML = consoleHtml() + `<div class="ai-panels">
                <div class="ai-tabs"><button type="button" class="ai-tab active" data-pane="data"><i class="ri-file-search-line"></i>Missing Scores${n ? ` <span class="count">${n}</span>` : ''}</button></div>
                <div class="ai-scroll" id="aiScroll"><div class="ai-pane active" data-pane="data">${paneData(d)}</div></div></div>`;
            bindConsole();
            animatePane($('#insightsModal .ai-pane.active'));
            playNarrative(d.narrative);
            return;
        }

        const riskCount = d.at_risk.length;
        const tabs = [
            ['overview', 'ri-dashboard-3-line', 'Overview'],
            ['stars', 'ri-trophy-line', 'Top Performers'],
            ['struggle', 'ri-alarm-warning-line', 'Failures & Why', riskCount],
            ['subjects', 'ri-book-open-line', 'Subjects'],
            ['people', 'ri-team-line', 'Teachers & Classes'],
            ['scholar', 'ri-graduation-cap-line', 'Scholarships'],
            ['trends', 'ri-line-chart-line', 'Trends'],
            ['data', 'ri-file-search-line', 'Missing Scores', missingCount(d)],
        ];

        $('#aiBody').innerHTML = consoleHtml() + `
            <div class="ai-panels">
                <div class="ai-tabs" role="tablist">
                    ${tabs.map((t, i) => `<button type="button" class="ai-tab ${i === 0 ? 'active' : ''}" data-pane="${t[0]}"><i class="${t[1]}"></i>${t[2]}${t[3] ? ` <span class="count">${t[3]}</span>` : ''}</button>`).join('')}
                </div>
                <div class="ai-scroll" id="aiScroll">
                    <div class="ai-pane active" data-pane="overview">${paneOverview(d)}</div>
                    <div class="ai-pane" data-pane="stars">${paneStars(d)}</div>
                    <div class="ai-pane" data-pane="struggle">${paneStruggle(d)}</div>
                    <div class="ai-pane" data-pane="subjects">${paneSubjects(d)}</div>
                    <div class="ai-pane" data-pane="people">${panePeople(d)}</div>
                    <div class="ai-pane" data-pane="scholar">${paneScholar(d)}</div>
                    <div class="ai-pane" data-pane="trends">${paneTrends(d)}</div>
                    <div class="ai-pane" data-pane="data">${paneData(d)}</div>
                </div>
            </div>`;

        document.querySelectorAll('#insightsModal .ai-tab').forEach(btn => btn.addEventListener('click', () => showPane(btn.dataset.pane)));
        bindConsole();
        animatePane($('#insightsModal .ai-pane.active'));
        playNarrative(d.narrative);
    }

    function missingCount(d) {
        const c = d.completeness || {};
        return (c.sheets_not_started || 0) + (c.sheets_partial || 0) || 0;
    }

    function showPane(name) {
        document.querySelectorAll('#insightsModal .ai-tab').forEach(b => b.classList.toggle('active', b.dataset.pane === name));
        document.querySelectorAll('#insightsModal .ai-pane').forEach(p => {
            const on = p.dataset.pane === name;
            p.classList.toggle('active', on);
            if (on) {
                // restart the stagger animation
                p.querySelectorAll('.rv').forEach(el => { el.style.animation = 'none'; void el.offsetWidth; el.style.animation = ''; });
                animatePane(p);
            }
        });
        $('#aiScroll').scrollTop = 0;
    }

    // Grow bars, fill rings and count numbers up inside a pane
    function animatePane(pane) {
        if (!pane) return;
        pane.querySelectorAll('.fill[data-w]').forEach(el => { el.style.transition = 'none'; el.style.width = '0'; void el.offsetWidth; el.style.transition = ''; requestAnimationFrame(() => el.style.width = el.dataset.w + '%'); });
        pane.querySelectorAll('.bar[data-h]').forEach(el => { el.style.transition = 'none'; el.style.height = '0'; void el.offsetWidth; el.style.transition = ''; requestAnimationFrame(() => el.style.height = el.dataset.h + '%'); });
        pane.querySelectorAll('circle[data-off]').forEach(el => { el.style.transition = 'none'; el.style.strokeDashoffset = el.dataset.full; void el.getBoundingClientRect(); el.style.transition = ''; requestAnimationFrame(() => el.style.strokeDashoffset = el.dataset.off); });
        pane.querySelectorAll('[data-count]').forEach(el => countUp(el, parseFloat(el.dataset.count), el.dataset.suffix || '', el.dataset.dec ? 1 : 0));
    }

    function countUp(el, to, suffix, dec) {
        if (reduced) { el.textContent = to.toFixed(dec) + suffix; return; }
        const t0 = performance.now(), dur = 1100;
        const tick = now => {
            const p = Math.min(1, (now - t0) / dur), e = 1 - Math.pow(1 - p, 3);
            el.textContent = (to * e).toLocaleString(undefined, { minimumFractionDigits: dec, maximumFractionDigits: dec }) + suffix;
            if (p < 1) requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
    }

    // ── Building blocks ────────────────────────────────────────────────
    let rvIndex = 0;
    const rv = () => `rv" style="--i:${rvIndex++}`;
    const kpi = (v, l, color, suffix = '', dec = false) =>
        `<div class="kpi ${rv()};--k:${color}"><div class="v" data-count="${v}" data-suffix="${suffix}" ${dec ? 'data-dec="1"' : ''}>0${suffix}</div><div class="l">${l}</div></div>`;
    const hbar = (name, side, pct, color) =>
        `<div class="hbar"><div class="top"><span class="n">${name}</span><span class="s">${side}</span></div>
         <div class="track"><div class="fill" data-w="${Math.max(0, Math.min(100, pct))}" ${color ? `style="--c:${color}"` : ''}></div></div></div>`;
    const scoreColor = s => s >= 70 ? 'linear-gradient(90deg,#10b981,#34d399)' : s >= 50 ? 'linear-gradient(90deg,#6366f1,#22d3ee)' : s >= 40 ? 'linear-gradient(90deg,#f59e0b,#fbbf24)' : 'linear-gradient(90deg,#e11d48,#fb7185)';
    const ring = (pct, label, color, size = 120) => {
        const r = size / 2 - 10, c = 2 * Math.PI * r, off = c * (1 - pct / 100);
        return `<svg class="ring-svg" width="${size}" height="${size}" viewBox="0 0 ${size} ${size}">
            <circle cx="${size / 2}" cy="${size / 2}" r="${r}" fill="none" stroke="rgba(255,255,255,.07)" stroke-width="10"/>
            <circle cx="${size / 2}" cy="${size / 2}" r="${r}" fill="none" stroke="${color}" stroke-width="10" stroke-linecap="round"
                stroke-dasharray="${c}" style="stroke-dashoffset:${c}" data-full="${c}" data-off="${off}" transform="rotate(-90 ${size / 2} ${size / 2})"/>
            <text x="50%" y="50%" text-anchor="middle" dominant-baseline="central" class="ring-label">${label}</text></svg>`;
    };
    const donut = (parts, size = 150) => {
        const total = parts.reduce((a, p) => a + p.value, 0) || 1, r = size / 2 - 14, c = 2 * Math.PI * r;
        let acc = 0;
        const segs = parts.map(p => {
            const len = c * p.value / total, gap = parts.filter(x => x.value > 0).length > 1 ? 3 : 0;
            const s = `<circle cx="${size / 2}" cy="${size / 2}" r="${r}" fill="none" stroke="${p.color}" stroke-width="16"
                stroke-dasharray="${Math.max(0, len - gap)} ${c}" style="stroke-dashoffset:${c}" data-full="${c}" data-off="${-acc}"
                transform="rotate(-90 ${size / 2} ${size / 2})"/>`;
            acc += len; return s;
        }).join('');
        return `<svg class="ring-svg" width="${size}" height="${size}" viewBox="0 0 ${size} ${size}">
            <circle cx="${size / 2}" cy="${size / 2}" r="${r}" fill="none" stroke="rgba(255,255,255,.06)" stroke-width="16"/>${segs}</svg>`;
    };
    const studentRow = (s, i, extra = '') => `
        <div class="row-item ${rv()}">
            <div class="rank ${i < 3 ? 'r' + (i + 1) : ''}">${i + 1}</div>
            <div class="who"><div class="n">${esc(s.name)}</div><div class="m">${esc(s.class)}${extra}</div></div>
            <div class="score-pill">${s.avg}%</div>
        </div>`;

    // ── Panes ──────────────────────────────────────────────────────────
    function paneOverview(d) {
        rvIndex = 0;
        const o = d.overview, maxH = Math.max(1, ...d.histogram.map(b => b.count));
        const gradeColors = { A: '#34d399', B: '#22d3ee', C: '#7c8cff', D: '#a78bfa', E: '#fbbf24', F: '#fb7185' };
        return `
        <div class="ai-grid g5" style="margin-bottom:14px">
            ${kpi(o.students, 'Students analysed', '#7c8cff')}
            ${kpi(o.average, 'Average score', '#22d3ee', '%', true)}
            ${kpi(o.credit_rate, 'Credit rate (≥50)', '#a78bfa', '%', true)}
            ${kpi(o.distinction_rate, 'Distinctions (A)', '#34d399', '%', true)}
            ${kpi(o.failed_papers, 'Failed papers', '#fb7185')}
        </div>
        <div class="ai-grid g2">
            <div class="ai-card ${rv()}">
                <h6><i class="ri-pie-chart-2-line"></i> Pass health</h6>
                <div class="ring-wrap">
                    ${ring(o.pass_rate, o.pass_rate + '%', o.pass_rate >= 70 ? '#34d399' : o.pass_rate >= 50 ? '#fbbf24' : '#fb7185')}
                    <div>
                        <div style="color:#fff;font-weight:600">Pass rate</div>
                        <div class="muted" style="font-size:13px">${fmt(o.scores)} papers scored ≥ 40</div>
                        <div style="margin-top:10px;color:#fff;font-weight:600">${o.clean_pass} students (${o.clean_pass_rate}%)</div>
                        <div class="muted" style="font-size:13px">passed every subject</div>
                        <div class="muted" style="margin-top:10px;font-size:12px">Highest ${o.highest} · Lowest ${o.lowest}</div>
                    </div>
                </div>
            </div>
            <div class="ai-card ${rv()}">
                <h6><i class="ri-bar-chart-horizontal-line"></i> Grade distribution <small>all papers</small></h6>
                ${d.grade_dist.filter(g => g.count > 0 || 'ABCDF'.includes(g.grade)).map(g => hbar(`Grade ${g.grade}`, `${fmt(g.count)} · ${g.pct}%`, g.pct, gradeColors[g.grade])).join('')}
            </div>
        </div>
        <div class="ai-card ${rv()}">
            <h6><i class="ri-bar-chart-box-line"></i> How student averages are spread</h6>
            <div class="vbars">${d.histogram.map(b => `<div class="col"><div class="bar" data-h="${b.count / maxH * 100}"><b>${b.count || ''}</b></div><div class="x">${b.label}</div></div>`).join('')}</div>
        </div>
        ${d.recommendations.length ? `<div class="ai-card ${rv()}"><h6><i class="ri-lightbulb-flash-line"></i> Recommended actions</h6>
            ${d.recommendations.map(r => `<div class="reco"><i class="ri-arrow-right-circle-fill"></i><div>${esc(r)}</div></div>`).join('')}</div>` : ''}`;
    }

    function paneStars(d) {
        rvIndex = 0;
        return `
        <div class="ai-grid g2">
            <div class="ai-card ${rv()}">
                <h6><i class="ri-trophy-line"></i> Best students <small>min. ${d.min_subjects} subjects</small></h6>
                ${d.top_students.map((s, i) => studentRow(s, i, ` · ${s.subjects} subjects · ${s.a_count} A's · best: ${esc(s.best.subject)}`)).join('')}
            </div>
            <div>
                <div class="ai-card ${rv()}">
                    <h6><i class="ri-medal-line"></i> Class leaders</h6>
                    ${d.class_leaders.map(c => `<div class="row-item ${rv()}"><div class="rank r1"><i class="ri-vip-crown-2-fill"></i></div>
                        <div class="who"><div class="n">${esc(c.leader.name)}</div><div class="m">${esc(c.class)}${c.runner_up ? ` · runner-up ${esc(c.runner_up.name)} (${c.runner_up.avg}%)` : ''}</div></div>
                        <div class="score-pill">${c.leader.avg}%</div></div>`).join('')}
                </div>
            </div>
        </div>
        <div class="ai-card ${rv()}">
            <h6><i class="ri-star-smile-line"></i> Subject champions <small>highest score in each subject</small></h6>
            <div class="ai-grid g2">${d.subject_stars.map(s => `<div class="row-item ${rv()}" style="margin:0"><div class="rank"><i class="ri-star-fill" style="color:#fbbf24"></i></div>
                <div class="who"><div class="n">${esc(s.subject)}</div><div class="m">${esc(s.name)} · ${esc(s.class)}</div></div><div class="score-pill">${s.score}</div></div>`).join('')}</div>
        </div>`;
    }

    function paneStruggle(d) {
        rvIndex = 0;
        const colors = { exam: '#fbbf24', ca: '#a78bfa', both: '#fb7185', absent: '#22d3ee' };
        const parts = d.causes.map(c => ({ value: c.count, color: colors[c.key] }));
        return `
        <div class="ai-grid g2">
            <div class="ai-card ${rv()}">
                <h6><i class="ri-search-eye-line"></i> Why students failed <small>${fmt(d.overview.failed_papers)} failed papers</small></h6>
                <div class="ring-wrap">${donut(parts)}
                    <div style="flex:1">${d.causes.map(c => `<div style="margin-bottom:9px"><div style="display:flex;gap:8px;align-items:center;color:#fff;font-size:13px">
                        <span style="width:10px;height:10px;border-radius:3px;background:${colors[c.key]}"></span>${esc(c.label)} <b style="margin-left:auto">${c.pct}%</b></div>
                        <div class="muted" style="font-size:11.5px;margin-left:18px">${esc(c.hint)} · ${c.count}</div></div>`).join('')}</div>
                </div>
            </div>
            <div class="ai-card ${rv()}">
                <h6><i class="ri-close-circle-line"></i> Most failed subjects</h6>
                ${d.most_failed.length ? d.most_failed.map(s => hbar(esc(s.subject), `${s.fails} failed · ${s.fail_rate}%`, s.fail_rate, 'linear-gradient(90deg,#e11d48,#fb7185)')).join('') : '<div class="muted">No failed papers. 🎉</div>'}
            </div>
        </div>

        ${d.most_failed.length ? `<div class="ai-card ${rv()}"><h6><i class="ri-user-unfollow-line"></i> Who failed what <small>by class and subject teacher</small></h6>
            ${d.most_failed.map(s => `<details class="fold"><summary>
                <span class="rank" style="background:rgba(251,113,133,.15);color:#fb7185">${s.fails}</span>
                <span style="flex:1"><b style="color:#fff">${esc(s.subject)}</b><br><span class="muted" style="font-size:12px">avg ${s.average}% · pass rate ${s.pass_rate}%</span></span>
                <i class="ri-arrow-down-s-line"></i></summary>
                <div class="inner">${s.by_class.map(c => `<div style="margin-bottom:12px">
                    <div style="color:#fff;font-size:13px;margin-bottom:5px"><b>${esc(c.class)}</b> <span class="muted">· ${esc(c.teacher)} · ${c.count} failed</span></div>
                    ${c.students.map(x => `<span class="chip bad">${esc(x.name)} <b>${x.score}</b></span>`).join('')}</div>`).join('')}</div>
            </details>`).join('')}</div>` : ''}

        <div class="ai-card ${rv()}">
            <h6><i class="ri-alarm-warning-line"></i> Students who need urgent support <small>failed 3+ subjects</small></h6>
            ${d.at_risk.length ? d.at_risk.map(s => `<details class="fold"><summary>
                <span class="rank" style="background:rgba(251,113,133,.15);color:#fb7185">${s.fails}</span>
                <span class="who"><span class="n" style="display:block">${esc(s.name)}</span><span class="m">${esc(s.class)} · avg ${s.avg}% · ${s.fails} of ${s.subjects} failed</span></span>
                <i class="ri-arrow-down-s-line"></i></summary>
                <div class="inner">
                    <div style="margin-bottom:8px"><i class="ri-stethoscope-line" style="color:#22d3ee"></i> <span style="color:#fff">${esc(s.diagnosis)}</span></div>
                    <div style="margin-bottom:6px">${s.failed_subjects.map(f => `<span class="chip bad">${esc(f.subject)} <b>${f.score}</b> <span class="muted">· ${esc(f.teacher)}</span></span>`).join('')}</div>
                    <div class="muted" style="font-size:12.5px">Strength to build on: <span class="chip good">${esc(s.best.subject)} <b>${s.best.score}</b></span>
                    ${s.absences ? ` · <span style="color:#fbbf24">${s.absences} missed assessment(s)</span>` : ''}</div>
                </div></details>`).join('') : '<div class="muted">No student failed 3 or more subjects. 👏</div>'}
        </div>`;
    }

    function paneSubjects(d) {
        rvIndex = 0;
        return `<div class="ai-card ${rv()}"><h6><i class="ri-book-open-line"></i> Subject performance <small>sorted by average · bar = average, side = pass rate</small></h6>
            ${d.subjects.map(s => `<div class="${rv()}">${hbar(`${esc(s.subject)} <span class="muted" style="font-size:11.5px">· ${s.entries} students · ${s.a_rate}% A</span>`,
                `${s.average}% avg · <span class="${s.pass_rate >= 70 ? 'up' : s.pass_rate < 50 ? 'down' : ''}">${s.pass_rate}% pass</span>`, s.average, scoreColor(s.average))}</div>`).join('')}
        </div>`;
    }

    function panePeople(d) {
        rvIndex = 0;
        const t = d.teachers;
        const tRow = (x, good) => `<div class="row-item ${rv()}"><div class="rank" style="color:${good ? '#34d399' : '#fbbf24'}"><i class="${good ? 'ri-thumb-up-line' : 'ri-hand-heart-line'}"></i></div>
            <div class="who"><div class="n">${esc(x.teacher)}</div><div class="m">${x.entries} scores · avg ${x.average}%${!good && x.loads[0] ? ` · weakest: ${esc(x.loads[0].label)} (${x.loads[0].pass_rate}%)` : ''}</div></div>
            <div class="score-pill ${good ? 'up' : 'down'}">${x.pass_rate}%</div></div>`;
        return `
        <div class="ai-grid g2">
            <div class="ai-card ${rv()}"><h6><i class="ri-award-line"></i> Teachers with the best results <small>pass rate</small></h6>${t.top.map(x => tRow(x, true)).join('')}</div>
            <div class="ai-card ${rv()}"><h6><i class="ri-hand-heart-line"></i> Teachers who may need support</h6>${t.support.map(x => tRow(x, false)).join('')}</div>
        </div>
        <div class="ai-card ${rv()}"><h6><i class="ri-building-4-line"></i> Class ranking <small>by average score</small></h6>
            ${d.classes.map((c, i) => `<div class="${rv()}">${hbar(`<b>${i + 1}.</b> ${esc(c.class)} <span class="muted" style="font-size:11.5px">· ${c.students} students · ${c.clean} clean pass${c.at_risk ? ` · <span class="down">${c.at_risk} at risk</span>` : ''}</span>`,
                `${c.average}% avg · ${c.pass_rate}% pass`, c.average, scoreColor(c.average))}</div>`).join('')}
        </div>
        <div class="ai-card ${rv()}"><h6><i class="ri-team-line"></i> Every teacher's classes</h6>
            ${t.all.map(x => `<details class="fold"><summary><span class="who"><span class="n" style="display:block">${esc(x.teacher)}</span>
                <span class="m">${x.entries} scores · avg ${x.average}% · pass ${x.pass_rate}% · ${x.fails} failed</span></span><i class="ri-arrow-down-s-line"></i></summary>
                <div class="inner">${x.loads.map(l => hbar(esc(l.label), `${l.average}% avg · ${l.pass_rate}% pass`, l.average, scoreColor(l.average))).join('')}</div></details>`).join('')}
        </div>`;
    }

    function paneScholar(d) {
        rvIndex = 0;
        const tint = { full: '#fbbf24', partial: '#22d3ee', merit: '#a78bfa' };
        const icon = { full: 'ri-vip-crown-2-fill', partial: 'ri-medal-fill', merit: 'ri-award-fill' };
        return `
        <div class="ai-grid g3" style="margin-bottom:14px">${d.scholarships.map(t => `
            <div class="tier ${rv()}" style="--t:${tint[t.key]};background:var(--ai-panel-2)">
                <div style="color:${tint[t.key]};font-size:22px"><i class="${icon[t.key]}"></i></div>
                <div class="big" data-count="${t.students.length}">0</div>
                <div style="color:#fff;font-weight:600">${esc(t.label)}</div>
                <div class="muted" style="font-size:12px">${esc(t.criteria)}</div></div>`).join('')}
        </div>
        ${d.scholarships.map(t => `<div class="ai-card ${rv()}"><h6><i class="${icon[t.key]}" style="color:${tint[t.key]}"></i> ${esc(t.label)} candidates <small>${esc(t.criteria)}</small></h6>
            ${t.students.length ? t.students.map((s, i) => studentRow(s, i, ` · lowest ${s.lowest}% · ${s.a_count} A's in ${s.subjects}`)).join('') : '<div class="muted">No student meets these criteria yet.</div>'}
        </div>`).join('')}
        <div class="muted" style="font-size:12px">These are recommendations from this term's scores only. Final awards should also consider conduct, attendance and the school's policy.</div>`;
    }

    function paneTrends(d) {
        rvIndex = 0;
        const tr = d.trend;
        const move = (x, up) => `<div class="row-item ${rv()}"><div class="rank ${up ? 'up' : 'down'}"><i class="${up ? 'ri-arrow-right-up-line' : 'ri-arrow-right-down-line'}"></i></div>
            <div class="who"><div class="n">${esc(x.name)}</div><div class="m">${esc(x.class)} · ${x.from}% → ${x.to}%</div></div>
            <div class="score-pill ${up ? 'up' : 'down'}">${up ? '+' : ''}${x.delta}</div></div>`;
        const g = d.gender;
        return `
        ${tr.available ? `
        <div class="ai-grid g3" style="margin-bottom:14px">
            ${kpi(tr.improved, 'Students improved', '#34d399')}
            ${kpi(tr.declined, 'Students declined', '#fb7185')}
            <div class="kpi ${rv()};--k:#22d3ee"><div class="v ${tr.avg_delta >= 0 ? 'up' : 'down'}">${tr.avg_delta >= 0 ? '+' : ''}${tr.avg_delta}</div><div class="l">Average change vs ${esc(tr.label)}</div></div>
        </div>
        <div class="ai-grid g2">
            <div class="ai-card ${rv()}"><h6><i class="ri-rocket-2-line"></i> Most improved</h6>${tr.improvers.map(x => move(x, true)).join('') || '<div class="muted">—</div>'}</div>
            <div class="ai-card ${rv()}"><h6><i class="ri-arrow-down-circle-line"></i> Biggest drops</h6>${tr.decliners.map(x => move(x, false)).join('') || '<div class="muted">—</div>'}</div>
        </div>` : `<div class="ai-card ${rv()}"><h6><i class="ri-line-chart-line"></i> Term-on-term change</h6><div class="muted">There are no scores from a previous term to compare with yet.</div></div>`}
        ${g.length ? `<div class="ai-card ${rv()}"><h6><i class="ri-genderless-line"></i> Boys vs girls</h6>
            <div class="ai-grid g2">${g.map(x => `<div class="kpi" style="--k:${x.gender === 'Female' ? '#f472b6' : '#60a5fa'}">
                <div style="display:flex;justify-content:space-between;align-items:center"><div style="color:#fff;font-weight:600">${x.gender} · ${x.students}</div>
                <div class="v" style="font-size:22px">${x.average}%</div></div>
                <div class="l">${x.clean_rate}% passed every subject</div>
                <div class="l" style="margin-top:6px">Top: <span style="color:#fff">${esc(x.top.name)}</span> (${esc(x.top.class)}, ${x.top.avg}%)</div></div>`).join('')}</div></div>` : ''}`;
    }

    function paneData(d) {
        rvIndex = 0;
        const c = d.completeness;
        const statusChip = x => x.status === 'not_started'
            ? `<span class="chip bad"><i class="ri-close-circle-line"></i> ${esc(x.subject)} · <b>${esc(x.class)}</b> · not started (0/${x.expected})</span>`
            : `<span class="chip" style="border-color:rgba(251,191,36,.4);color:#fde68a"><i class="ri-time-line"></i> ${esc(x.subject)} · <b>${esc(x.class)}</b> · ${x.entered}/${x.expected}</span>`;
        const byClass = list => {
            const g = {}; list.forEach(s => (g[s.class] = g[s.class] || []).push(s));
            return Object.entries(g).sort((a, b) => a[0].localeCompare(b[0], undefined, { numeric: true }));
        };
        const noScoreStudents = [...c.students_no_scores.map(s => ({ ...s, why: `${s.registered} subject(s) registered, none scored` })),
                                 ...c.students_no_subjects.map(s => ({ ...s, why: 'not registered for any subject' }))];
        return `
        <div class="ai-grid g5" style="margin-bottom:14px">
            ${kpi(c.rate, 'Scores entered', '#22d3ee', '%', true)}
            ${kpi(c.sheets_not_started, 'Sheets not started', '#fb7185')}
            ${kpi(c.sheets_partial, 'Sheets partly entered', '#fbbf24')}
            ${kpi(c.classes_no_scores.length, 'Classes/arms with no scores', '#a78bfa')}
            ${kpi(noScoreStudents.length, 'Students with no scores', '#7c8cff')}
        </div>

        <div class="ai-card ${rv()}"><h6><i class="ri-database-2-line"></i> Score entry progress</h6>
            <div class="ring-wrap">${ring(c.rate, c.rate + '%', c.rate >= 95 ? '#34d399' : c.rate >= 75 ? '#fbbf24' : '#fb7185')}
                <div><div style="color:#fff;font-weight:600">${fmt(c.entered)} of ${fmt(c.expected)} expected scores entered</div>
                <div class="muted" style="font-size:13px">${c.sheets_complete} of ${c.sheets_total} score sheets complete · ${fmt(c.pending)} scores still empty · ${fmt(c.students_enrolled)} students enrolled</div>
                <div class="muted" style="font-size:12px;margin-top:6px">Rankings and rates in the other tabs can change until these are in.</div></div></div>
        </div>

        <div class="ai-card ${rv()}"><h6><i class="ri-user-follow-line"></i> Subject teachers yet to enter scores <small>${c.teachers_count} teacher(s) · subject and class arm</small></h6>
            ${c.teachers.length ? c.teachers.map(t => `<details class="fold" ${c.teachers.length <= 4 ? 'open' : ''}><summary>
                <span class="rank" style="background:rgba(251,113,133,.15);color:#fb7185">${t.not_started + t.partial}</span>
                <span class="who"><span class="n" style="display:block">${esc(t.teacher)}</span>
                <span class="m">${t.not_started ? `<span class="down">${t.not_started} not started</span>` : ''}${t.not_started && t.partial ? ' · ' : ''}${t.partial ? `<span style="color:#fbbf24">${t.partial} partly entered</span>` : ''} · ${fmt(t.missing)} scores missing</span></span>
                <i class="ri-arrow-down-s-line"></i></summary>
                <div class="inner">${t.sheets.map(statusChip).join('')}</div></details>`).join('')
            : '<div class="muted">Every assigned teacher has finished entering scores. ✅</div>'}
        </div>

        <div class="ai-card ${rv()}"><h6><i class="ri-building-4-line"></i> Classes and arms <small>least complete first</small></h6>
            ${c.classes_no_scores.length ? `<div style="margin-bottom:12px"><div style="color:#fb7185;font-size:13px;margin-bottom:6px"><i class="ri-error-warning-line"></i> No scores at all:</div>
                ${c.classes_no_scores.map(x => `<span class="chip bad"><b>${esc(x.class)}</b> · ${x.students} students · ${x.no_subjects ? 'no subjects assigned' : x.subjects + ' subjects'}</span>`).join('')}</div>` : ''}
            ${c.classes.map(x => `<div class="${rv()}">${hbar(`<b>${esc(x.class)}</b> <span class="muted" style="font-size:11.5px">· ${x.students} students · ${x.complete}/${x.subjects} sheets done${x.not_started ? ` · <span class="down">${x.not_started} not started</span>` : ''}${x.no_subjects ? ' · <span class="down">no subjects assigned</span>' : ''}</span>`,
                `${fmt(x.entered)}/${fmt(x.expected)} · ${x.rate}%`, x.rate, x.rate >= 95 ? 'linear-gradient(90deg,#10b981,#34d399)' : x.rate >= 50 ? 'linear-gradient(90deg,#f59e0b,#fbbf24)' : 'linear-gradient(90deg,#e11d48,#fb7185)')}</div>`).join('')}
        </div>

        <div class="ai-card ${rv()}"><h6><i class="ri-user-unfollow-line"></i> Students with no scores <small>${noScoreStudents.length} student(s), by class</small></h6>
            ${noScoreStudents.length ? byClass(noScoreStudents).map(([cls, list]) => `<div style="margin-bottom:12px">
                <div style="color:#fff;font-size:13px;margin-bottom:5px"><b>${esc(cls)}</b> <span class="muted">· ${list.length}</span></div>
                ${list.map(s => `<span class="chip ${s.why.startsWith('not registered') ? 'bad' : ''}" title="${esc(s.why)}">${esc(s.name)}${s.adm ? ` <span class="muted">${esc(s.adm)}</span>` : ''}${s.why.startsWith('not registered') ? ' · <b>no subjects</b>' : ''}</span>`).join('')}</div>`).join('')
            : '<div class="muted">Every enrolled student has at least one score.</div>'}
            ${c.students_no_subjects.length ? `<div class="muted" style="font-size:12px;margin-top:4px">Red = enrolled but not registered for any subject, so no score sheet includes them.</div>` : ''}
        </div>

        <div class="ai-card ${rv()}"><h6><i class="ri-file-warning-line"></i> Students missing some subjects <small>${fmt(c.students_missing_count)} student(s)${c.students_missing_count > c.students_missing.length ? ` · showing ${c.students_missing.length}` : ''}</small></h6>
            ${c.students_missing.length ? byClass(c.students_missing).map(([cls, list]) => `<details class="fold"><summary>
                <span class="rank" style="color:#fbbf24">${list.length}</span><span style="flex:1;color:#fff"><b>${esc(cls)}</b> <span class="muted" style="font-size:12px">· ${list.reduce((a, s) => a + s.missing.length, 0)} missing scores</span></span>
                <i class="ri-arrow-down-s-line"></i></summary>
                <div class="inner">${list.map(s => `<div style="margin-bottom:8px"><span style="color:#fff">${esc(s.name)}</span> <span class="muted" style="font-size:12px">· ${s.entered}/${s.of} scored</span><br>
                    ${s.missing.map(m => `<span class="chip">${esc(m.subject)} <span class="muted">· ${esc(m.teacher)}</span></span>`).join('')}</div>`).join('')}</div></details>`).join('')
            : '<div class="muted">No partly scored students.</div>'}
        </div>

        ${c.sheets_no_students.length ? `<div class="ai-card ${rv()}"><h6><i class="ri-question-line"></i> Assigned subjects with no students <small>check subject registration</small></h6>
            ${c.sheets_no_students.map(x => `<span class="chip">${esc(x.subject)} · <b>${esc(x.class)}</b> · ${esc(x.teacher)}</span>`).join('')}</div>` : ''}`;
    }

    // ── Console ────────────────────────────────────────────────────────
    function consoleHtml() {
        return `<div class="ai-console-wrap">
            <div class="ai-console-bar"><span class="dot" style="background:#fb7185"></span><span class="dot" style="background:#fbbf24"></span><span class="dot" style="background:#34d399"></span>
                <span style="margin-left:6px">insights-analyst — ${esc(data?.meta?.scope || '')}</span></div>
            <div class="ai-console" id="aiConsole" aria-live="polite"></div>
            <div class="ai-thinking" id="aiThinking"></div>
            <div class="ai-prompt"><span>›</span><input id="aiInput" type="text" autocomplete="off" spellcheck="false" placeholder='Ask: student ade · failed mathematics · top 5 · help'></div>
            <div class="ai-chips">${['help', 'missing', 'top 5', 'risk', 'scholarship', 'subjects'].map(c => `<span class="ai-chip" data-cmd="${c}">${c}</span>`).join('')}</div>
        </div>`;
    }

    function bindConsole() {
        const input = $('#aiInput');
        input.addEventListener('keydown', e => {
            if (e.key === 'Enter' && input.value.trim()) {
                const cmd = input.value.trim(); history.unshift(cmd); histPos = -1; input.value = '';
                runCommand(cmd);
            } else if (e.key === 'ArrowUp') { histPos = Math.min(history.length - 1, histPos + 1); input.value = history[histPos] || ''; e.preventDefault(); }
            else if (e.key === 'ArrowDown') { histPos = Math.max(-1, histPos - 1); input.value = histPos >= 0 ? history[histPos] : ''; e.preventDefault(); }
        });
        document.querySelectorAll('#insightsModal .ai-chip').forEach(ch => ch.addEventListener('click', () => runCommand(ch.dataset.cmd)));
    }

    function addLine(type, text, instant) {
        const con = $('#aiConsole'); if (!con) return Promise.resolve();
        const line = document.createElement('div');
        line.className = 'ai-line ' + type;
        line.innerHTML = `<span class="tag">${TAGS[type] ?? type}</span><span class="txt"></span>`;
        con.appendChild(line);
        const txt = line.querySelector('.txt');
        if (instant || skip || reduced) { txt.textContent = text; con.scrollTop = con.scrollHeight; return Promise.resolve(); }
        return new Promise(res => {
            let i = 0;
            const caret = document.createElement('span'); caret.className = 'ai-caret'; txt.after(caret);
            const speed = type === 'sys' ? 6 : 13;
            const step = () => {
                if (skip) { txt.textContent = text; caret.remove(); con.scrollTop = con.scrollHeight; return res(); }
                i += text.length > 160 ? 2 : 1;
                txt.textContent = text.slice(0, i);
                con.scrollTop = con.scrollHeight;
                if (i < text.length) typing = setTimeout(step, speed);
                else { caret.remove(); res(); }
            };
            step();
        });
    }

    function think(on) {
        const t = $('#aiThinking'); if (!t) return;
        t.innerHTML = on ? 'thinking<span>.</span><span>.</span><span>.</span>' : '';
    }

    async function playNarrative(lines) {
        skip = false;
        const myRun = Symbol(); playNarrative.run = myRun;
        for (const l of lines) {
            if (playNarrative.run !== myRun) return;
            if (!skip && !reduced) { think(true); await wait(l.t === 'sys' ? 200 : 480); think(false); }
            if (playNarrative.run !== myRun) return;
            await addLine(l.t, l.text);
        }
        think(false);
    }
    const wait = ms => new Promise(r => setTimeout(r, ms));
    function stopTyping() { clearTimeout(typing); playNarrative.run = null; think(false); }

    // ── Commands ───────────────────────────────────────────────────────
    function out(lines) { lines.forEach(l => addLine(Array.isArray(l) ? l[0] : 'out', Array.isArray(l) ? l[1] : l, true)); }
    const norm = s => String(s || '').toLowerCase().replace(/\s+/g, ' ').trim();
    const ALIASES = { maths: 'mathematics', math: 'mathematics', eng: 'english', bsc: 'basic science', bst: 'basic science and technology',
        ict: 'computer', cs: 'computer', crs: 'christian', crk: 'christian', irs: 'islamic', phe: 'physical', civic: 'civic education',
        agric: 'agricultural', econs: 'economics', bio: 'biology', chem: 'chemistry', phy: 'physics', geo: 'geography', lit: 'literature' };
    function findSubject(q) {
        if (!q) return null;
        const subs = (data.subjects || []).map(s => s.subject);
        const tries = [q, ALIASES[q], q.replace(/s$/, '')].filter(Boolean);
        for (const t of tries) {
            const hit = subs.find(s => norm(s) === t) || subs.find(s => norm(s).startsWith(t)) || subs.find(s => norm(s).includes(t));
            if (hit) return hit;
        }
        // initials, e.g. "bst" for Basic Science and Technology
        return subs.find(s => norm(s).split(' ').map(w => w[0]).join('') === q) || null;
    }

    function runCommand(raw) {
        addLine('user', raw, true);
        if (!data) { out([['warn', 'No data loaded yet.']]); return; }
        const [cmd, ...rest] = raw.trim().split(/\s+/);
        if (data.empty && !['missing', 'help', '?', 'clear'].includes(cmd.toLowerCase())) { out([['warn', 'No scores yet — try: missing']]); return; }
        const arg = norm(rest.join(' '));
        const c = cmd.toLowerCase();

        switch (c) {
            case 'help': case '?':
                out(['Commands:',
                    '  student <name or adm no>   a student\'s scores and standing',
                    '  failed <subject>           who failed a subject, with teachers',
                    '  subject <name>             subject summary and champion',
                    '  class <name>               class summary and leader',
                    '  top [n]                    best students',
                    '  risk                       students who failed 3+ subjects',
                    '  scholarship                scholarship and award candidates',
                    '  subjects | teachers        quick rankings',
                    '  missing [teachers|classes|students|<name>]   who has not entered scores',
                    '  clear                      clear the console']);
                break;

            case 'clear': $('#aiConsole').innerHTML = ''; break;

            case 'missing': case 'pending': {
                const c = data.completeness;
                if (!c) { out([['warn', 'No completeness data.']]); break; }
                const q = arg;
                if (!q || q === 'teachers' || q === 'teacher') {
                    out([[c.teachers.length ? 'warn' : 'success', `${c.rate}% of scores entered · ${c.teachers_count} teacher(s) with unfinished sheets`]]);
                    c.teachers.forEach(t => out([`  ${t.teacher}`, ...t.sheets.map(x => `     ${x.status === 'not_started' ? '✗' : '◐'} ${x.subject} — ${x.class} (${x.entered}/${x.expected})`)]));
                    if (!q) out([['sys', 'Also: missing classes · missing students · missing <teacher or class name>']]);
                } else if (q === 'classes' || q === 'class' || q === 'arms') {
                    out([['info', 'Classes/arms by completeness:'], ...c.classes.map(x => `  ${x.no_scores ? '✗' : x.rate >= 100 ? '✓' : '◐'} ${x.class.padEnd(16).slice(0, 16)} ${String(x.rate).padStart(5)}%  ${x.entered}/${x.expected}${x.not_started ? `  · ${x.not_started} sheet(s) not started` : ''}`)]);
                } else if (q === 'students' || q === 'student') {
                    out([['warn', `${c.students_no_scores.length + c.students_no_subjects.length} student(s) with no scores:`],
                        ...c.students_no_subjects.map(s => `  ✗ ${s.name} (${s.class}) — not registered for any subject`),
                        ...c.students_no_scores.map(s => `  ✗ ${s.name} (${s.class}) — ${s.registered} subject(s), none scored`),
                        ['sys', `${c.students_missing_count} more student(s) are missing some subjects — see the Missing Scores tab.`]]);
                } else {
                    const t = c.teachers.filter(t => norm(t.teacher).includes(q));
                    const cl = c.classes.filter(x => norm(x.class).includes(q));
                    if (t.length) t.forEach(t => out([['warn', `${t.teacher}: ${t.not_started} not started, ${t.partial} partial`], ...t.sheets.map(x => `  ${x.status === 'not_started' ? '✗' : '◐'} ${x.subject} — ${x.class} (${x.entered}/${x.expected})`)]));
                    if (cl.length) cl.forEach(x => {
                        const sheets = c.teachers.flatMap(t => t.sheets).filter(s => s.class === x.class);
                        out([['info', `${x.class}: ${x.rate}% entered (${x.entered}/${x.expected})`], ...sheets.map(s => `  ${s.status === 'not_started' ? '✗' : '◐'} ${s.subject} — ${s.teacher} (${s.entered}/${s.expected})`)]);
                    });
                    if (!t.length && !cl.length) out([['success', `Nothing missing for "${q}" (or no match).`]]);
                }
                break;
            }

            case 'top': {
                const n = Math.min(20, parseInt(arg) || 5);
                out([['success', `Top ${n} students:`], ...data.top_students.slice(0, n).map((s, i) => `  ${String(i + 1).padStart(2)}. ${s.name} (${s.class}) — ${s.avg}%`)]);
                if (n > data.top_students.length) out([['sys', `(only the top ${data.top_students.length} are ranked here)`]]);
                break;
            }

            case 'student': case 'who': {
                if (!arg) { out([['warn', 'Usage: student <name>']]); break; }
                const hits = data.students.filter(s => norm(s.name).includes(arg) || norm(s.adm) === arg);
                if (!hits.length) { out([['warn', `No student matching "${arg}".`]]); break; }
                if (hits.length > 6) { out([['info', `${hits.length} matches — be more specific:`], ...hits.slice(0, 8).map(s => `  ${s.name} (${s.class})`)]); break; }
                hits.forEach(s => {
                    const rank = [...data.students].sort((a, b) => b.avg - a.avg).findIndex(x => x === s) + 1;
                    out([[s.fails >= 3 ? 'danger' : s.fails ? 'warn' : 'success', `${s.name} · ${s.class} · ${s.adm || ''}`],
                        `  average ${s.avg}% · position ${rank} of ${data.students.length} in scope · ${s.fails} failed`,
                        ...Object.entries(s.scores).map(([sub, sc]) => `  ${sc < 40 ? '✗' : sc >= 70 ? '★' : '·'} ${sub.padEnd(28).slice(0, 28)} ${sc}`)]);
                });
                break;
            }

            case 'failed': case 'fail': {
                const sub = findSubject(arg);
                if (!sub) { out([['warn', `Which subject? e.g. failed ${data.subjects[0]?.subject || 'mathematics'}`]]); break; }
                const list = data.students.filter(s => s.scores[sub] !== undefined && s.scores[sub] < 40).sort((a, b) => a.scores[sub] - b.scores[sub]);
                const mf = data.most_failed.find(m => m.subject === sub);
                out([[list.length ? 'danger' : 'success', `${sub}: ${list.length} failed`]]);
                if (mf) mf.by_class.forEach(c => out([`  ${c.class} — teacher: ${c.teacher} (${c.count})`]));
                out(list.slice(0, 40).map(s => `  ✗ ${s.name} (${s.class}) — ${s.scores[sub]}`));
                if (list.length > 40) out([['sys', `  …and ${list.length - 40} more`]]);
                break;
            }

            case 'subject': {
                const sub = findSubject(arg);
                const s = data.subjects.find(x => x.subject === sub);
                if (!s) { out([['warn', 'Subject not found. Try: subjects']]); break; }
                const star = data.subject_stars.find(x => x.subject === sub);
                const rank = data.subjects.indexOf(s) + 1;
                out([['info', `${s.subject} — ranked ${rank} of ${data.subjects.length} subjects`],
                    `  average ${s.average}% · pass ${s.pass_rate}% · ${s.fails} failed · ${s.a_rate}% A · ${s.entries} students`,
                    star ? `  champion: ${star.name} (${star.class}) — ${star.score}` : '']);
                break;
            }

            case 'class': {
                const cl = data.classes.find(x => norm(x.class) === arg) || data.classes.find(x => norm(x.class).includes(arg));
                if (!cl) { out([['warn', 'Class not found. Classes: ' + data.classes.map(x => x.class).join(', ')]]); break; }
                const lead = data.class_leaders.find(x => x.class === cl.class);
                out([['info', `${cl.class} — ${cl.students} students`],
                    `  average ${cl.average}% · pass ${cl.pass_rate}% · ${cl.clean} passed everything · ${cl.at_risk} at risk`,
                    lead ? `  leader: ${lead.leader.name} (${lead.leader.avg}%)` : '']);
                break;
            }

            case 'risk': case 'atrisk':
                out(data.at_risk.length
                    ? [['danger', `${data.at_risk.length} students failed 3+ subjects:`], ...data.at_risk.map(s => `  ✗ ${s.name} (${s.class}) — ${s.fails} failed, avg ${s.avg}%`)]
                    : [['success', 'No student failed 3 or more subjects.']]);
                break;

            case 'scholarship': case 'scholarships': case 'awards':
                data.scholarships.forEach(t => out([[t.students.length ? 'success' : 'sys', `${t.label}: ${t.students.length} (${t.criteria})`],
                    ...t.students.slice(0, 10).map(s => `  ${s.name} (${s.class}) — ${s.avg}%`)]));
                break;

            case 'subjects':
                out([['info', 'Subjects by average:'], ...data.subjects.map((s, i) => `  ${String(i + 1).padStart(2)}. ${s.subject.padEnd(26).slice(0, 26)} ${String(s.average).padStart(5)}%  pass ${s.pass_rate}%`)]);
                break;

            case 'teachers':
                out([['info', 'Teachers by pass rate:'], ...[...data.teachers.all].sort((a, b) => b.pass_rate - a.pass_rate).map((t, i) => `  ${String(i + 1).padStart(2)}. ${t.teacher.padEnd(26).slice(0, 26)} pass ${t.pass_rate}%  avg ${t.average}%`)]);
                break;

            default:
                // free text: try a student, then a subject
                const q = norm(raw);
                if (data.students.some(s => norm(s.name).includes(q))) return runCommand('student ' + raw);
                if (findSubject(q)) return runCommand('subject ' + raw);
                out([['warn', `I don't know "${raw}". Type help for commands.`]]);
        }
    }

    // ── Header buttons ─────────────────────────────────────────────────
    $('#aiScope').addEventListener('change', e => { scopeId = e.target.value; load(scopeId); });
    $('#aiReplay').addEventListener('click', () => { if (!data) return; stopTyping(); $('#aiConsole').innerHTML = ''; playNarrative(data.narrative); });
    $('#aiSkip').addEventListener('click', () => {
        skip = true;
        document.querySelectorAll('#insightsModal .rv').forEach(el => el.style.animationDelay = '0ms');
    });
    $('#aiPrint').addEventListener('click', () => printReport());

    function printReport() {
        if (!data || data.empty) return;
        const w = window.open('', '_blank');
        const panes = [...document.querySelectorAll('#insightsModal .ai-pane')].map(p => {
            const title = document.querySelector(`#insightsModal .ai-tab[data-pane="${p.dataset.pane}"]`).innerText;
            return `<h2>${esc(title)}</h2>` + p.innerHTML;
        }).join('');
        const narr = data.narrative.map(l => `<li>${esc(l.text)}</li>`).join('');
        w.document.write(`<html><head><title>Academic Insights — ${esc(data.meta.scope)} ${esc(data.meta.term)} ${esc(data.meta.session)}</title>
            <style>body{font-family:Arial,sans-serif;color:#111;padding:20px;font-size:12px} h1{font-size:20px} h2{font-size:15px;border-bottom:2px solid #333;padding-bottom:4px;margin-top:24px}
            h6{font-size:13px;margin:10px 0 6px} .rv{opacity:1!important} .track{height:6px;background:#eee;border-radius:4px} .fill{height:6px;background:#555;border-radius:4px}
            .row-item,.hbar{margin:4px 0} .top{display:flex;justify-content:space-between} .chip{display:inline-block;border:1px solid #ccc;border-radius:10px;padding:0 6px;margin:2px}
            details .inner{display:block} svg,.vbars,.ai-tabs{display:none} .muted{color:#666} .rank{display:inline-block;min-width:22px;font-weight:bold}
            .row-item{display:flex;gap:8px} .who{flex:1}</style></head>
            <body><h1>Academic Insights — ${esc(data.meta.scope)}, ${esc(data.meta.term)} ${esc(data.meta.session)}</h1>
            <div class="muted">Generated ${esc(data.meta.generated_at)}</div><h2>Analyst commentary</h2><ul>${narr}</ul>${panes}</body></html>`);
        w.document.querySelectorAll('details').forEach(d => d.open = true);
        w.document.querySelectorAll('.fill').forEach(f => f.style.width = (f.dataset.w || 0) + '%');
        w.document.querySelectorAll('[data-count]').forEach(el => el.textContent = el.dataset.count + (el.dataset.suffix || ''));
        w.document.close();
        setTimeout(() => w.print(), 400);
    }
})();
</script>
