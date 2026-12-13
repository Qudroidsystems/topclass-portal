{{-- Shared look for Teacher Performance, Appraisals and My Appraisal --}}
<style>
@import url('https://fonts.googleapis.com/css2?family=Syne:wght@600;700;800&family=Outfit:wght@300;400;500;600;700&display=swap');
.tp {
    --bg: #f5f6fb; --card: #fff; --line: #e8eaf3; --text: #1b2437; --sub: #5b6478; --muted: #94a0b8;
    --indigo: #4f5bd5; --violet: #7c3aed; --cyan: #0ea5e9; --green: #10b981; --amber: #f59e0b; --rose: #f43f5e;
    --sh: 0 1px 2px rgba(16,24,40,.05), 0 8px 24px rgba(16,24,40,.06);
    font-family: 'Outfit', system-ui, sans-serif; color: var(--text);
}
.tp h1, .tp h2, .tp h3, .tp h4, .tp h5, .tp h6, .tp .syne { font-family: 'Syne', 'Outfit', system-ui, sans-serif; }
.tp-hero { border-radius: 22px; padding: 26px 28px; color: #fff; margin-bottom: 20px; position: relative; overflow: hidden;
    background: radial-gradient(700px 260px at 95% -30%, rgba(255,255,255,.2), transparent 60%), linear-gradient(125deg, #0f172a 0%, #1e3a8a 40%, #4f46e5 80%, #0ea5e9 130%);
    box-shadow: 0 14px 40px rgba(30,58,138,.28); }
.tp-hero.violet { background: radial-gradient(700px 260px at 95% -30%, rgba(255,255,255,.2), transparent 60%), linear-gradient(125deg, #3b0764 0%, #6d28d9 45%, #db2777 120%); box-shadow: 0 14px 40px rgba(109,40,217,.28); }
.tp-hero.teal { background: radial-gradient(700px 260px at 95% -30%, rgba(255,255,255,.2), transparent 60%), linear-gradient(125deg, #042f2e 0%, #0f766e 45%, #0ea5e9 120%); box-shadow: 0 14px 40px rgba(15,118,110,.28); }
.tp-hero h1 { font-weight: 800; font-size: 26px; margin: 0 0 4px; color: #fff; }
.tp-hero p { margin: 0; opacity: .85; }
.tp-hero .form-select { border: none; border-radius: 10px; min-width: 150px; }
.tp-card { background: var(--card); border: 1px solid var(--line); border-radius: 16px; box-shadow: var(--sh); padding: 18px; margin-bottom: 18px; }
.tp-card h5 { font-size: 15px; font-weight: 700; margin: 0 0 14px; display: flex; gap: 8px; align-items: center; }
.tp-card h5 i { color: var(--indigo); } .tp-card h5 small { font-family: 'Outfit'; font-weight: 400; color: var(--muted); font-size: 12.5px; }
.tp-btn { border: 1px solid var(--line); background: #fff; color: var(--text); border-radius: 10px; padding: 8px 14px; font-size: 13.5px; font-weight: 500; display: inline-flex; gap: 6px; align-items: center; transition: all .2s; text-decoration: none; }
.tp-btn:hover { border-color: var(--indigo); color: var(--indigo); transform: translateY(-1px); }
.tp-btn.primary { background: linear-gradient(135deg, var(--indigo), var(--violet)); color: #fff; border: none; box-shadow: 0 6px 18px rgba(79,70,229,.3); }
.tp-btn.primary:hover { color: #fff; }
.tp-btn.glass { background: rgba(255,255,255,.14); color: #fff; border-color: rgba(255,255,255,.3); }
.tp-btn.glass:hover { background: rgba(255,255,255,.26); color: #fff; }
.tp-btn.danger { color: var(--rose); } .tp-btn.success { background: var(--green); color: #fff; border: none; }
.tp-kpis { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; margin-bottom: 18px; }
@media (max-width: 1199px) { .tp-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
@media (max-width: 575px) { .tp-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
.tp-kpi { background: #fff; border: 1px solid var(--line); border-radius: 14px; padding: 14px; box-shadow: var(--sh); position: relative; overflow: hidden; }
.tp-kpi::before { content: ""; position: absolute; inset: 0 auto 0 0; width: 4px; background: var(--k, var(--indigo)); }
.tp-kpi .v { font-family: 'Syne', 'Outfit', sans-serif; font-weight: 800; font-size: 24px; } .tp-kpi .l { color: var(--sub); font-size: 12.5px; }
.tp-badge { display: inline-flex; align-items: center; gap: 4px; font-size: 11.5px; font-weight: 600; padding: 3px 9px; border-radius: 20px; background: #eef0ff; color: var(--indigo); white-space: nowrap; }
.tp-badge.r-Outstanding { background: #dcfce7; color: #166534; } .tp-badge.r-Exceeds { background: #e0f2fe; color: #075985; }
.tp-badge.r-Meets { background: #eef0ff; color: #3730a3; } .tp-badge.r-Needs { background: #fff4de; color: #92400e; } .tp-badge.r-Unsatisfactory { background: #ffe4e6; color: #9f1239; }
.tp-badge.s-draft { background: #f1f5f9; color: #475569; } .tp-badge.s-submitted { background: #e0f2fe; color: #075985; } .tp-badge.s-returned { background: #fff4de; color: #92400e; }
.tp-badge.s-reviewed { background: #ede9fe; color: #5b21b6; } .tp-badge.s-acknowledged { background: #dcfce7; color: #166534; } .tp-badge.s-not_started { background: #f1f5f9; color: #94a0b8; }
.tp-badge.s-open { background: #dcfce7; color: #166534; } .tp-badge.s-closed { background: #f1f5f9; color: #475569; }
.tp-av { width: 40px; height: 40px; border-radius: 12px; display: grid; place-items: center; font-weight: 700; color: #fff; flex: none; font-size: 14px; background: linear-gradient(135deg, var(--indigo), var(--violet)); object-fit: cover; }
.tp-av.xl { width: 84px; height: 84px; border-radius: 22px; font-size: 28px; }
.tp-table { width: 100%; font-size: 13.5px; border-collapse: separate; border-spacing: 0; }
.tp-table th { color: var(--sub); font-weight: 600; font-size: 11.5px; text-transform: uppercase; letter-spacing: .3px; padding: 10px 8px; border-bottom: 2px solid var(--line); white-space: nowrap; background: #fff; position: sticky; top: 0; z-index: 1; cursor: default; }
.tp-table th.sort { cursor: pointer; } .tp-table th.sort:hover { color: var(--indigo); }
.tp-table td { padding: 10px 8px; border-bottom: 1px solid var(--line); vertical-align: middle; }
.tp-table tbody tr { transition: background .15s; } .tp-table tbody tr.click { cursor: pointer; } .tp-table tbody tr.click:hover td { background: #f7f8ff; }
.tp-cell { display: inline-grid; place-items: center; width: 40px; height: 28px; border-radius: 8px; font-weight: 700; font-size: 12px; }
.tp-bar { height: 8px; border-radius: 6px; background: #eef0f6; overflow: hidden; } .tp-bar span { display: block; height: 100%; border-radius: 6px; width: 0; transition: width 1s cubic-bezier(.2,.8,.2,1); }
.tp-li { display: flex; gap: 12px; align-items: center; padding: 10px 0; border-bottom: 1px dashed var(--line); } .tp-li:last-child { border-bottom: none; }
.tp-li .grow { flex: 1; min-width: 0; } .tp-li .t { font-weight: 600; } .tp-li .m { color: var(--muted); font-size: 12.5px; }
.tp-stars { display: inline-flex; gap: 4px; } .tp-stars button { border: none; background: #eef0f6; width: 34px; height: 30px; border-radius: 8px; font-weight: 700; color: var(--sub); transition: all .15s; }
.tp-stars button.on { color: #fff; } .tp-stars button:hover { transform: translateY(-1px); }
.tp-pills { display: flex; gap: 6px; flex-wrap: wrap; } .tp-pills label { border: 1px solid var(--line); border-radius: 20px; padding: 5px 12px; cursor: pointer; font-size: 13px; }
.tp-pills input { display: none; } .tp-pills input:checked + span { color: var(--indigo); font-weight: 600; } .tp-pills label:has(input:checked) { border-color: var(--indigo); background: #eef0ff; }
.tp-empty { text-align: center; padding: 50px 20px; color: var(--sub); }
.tp-empty i { font-size: 46px; color: var(--indigo); display: block; margin-bottom: 8px; }
.tp-q { border: 1px solid var(--line); border-radius: 14px; padding: 16px; margin-bottom: 12px; background: #fff; }
.tp-q .sec { font-size: 11px; text-transform: uppercase; letter-spacing: .5px; color: var(--muted); font-weight: 600; }
.tp-quote { background: #f8f9ff; border-left: 3px solid var(--indigo); border-radius: 10px; padding: 10px 14px; font-size: 13.5px; white-space: pre-wrap; }
.tp-skel { background: linear-gradient(90deg, #eef0f6 25%, #f7f8fc 50%, #eef0f6 75%); background-size: 200% 100%; animation: tpShimmer 1.3s infinite; border-radius: 12px; }
.rv { animation: tpIn .45s cubic-bezier(.2,.8,.2,1) both; animation-delay: calc(var(--i, 0) * 45ms); }
@keyframes tpIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
@keyframes tpShimmer { to { background-position: -200% 0; } }
@media (prefers-reduced-motion: reduce) { .tp * { animation: none !important; transition: none !important; } }
.tp-chart { position: relative; height: 270px; }
.modal .tp-card { box-shadow: none; }
</style>
