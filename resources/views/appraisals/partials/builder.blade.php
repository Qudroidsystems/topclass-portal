{{--
    Appraisal cycle editor (settings + question builder).
    Vars: $cycle (nullable), $terms, $sessions, $types, $recommended, $staff, $termId, $sessionId
--}}
@php
    $c = $cycle ?? null;
    $qs = $c ? $c->questions->map(fn ($q) => [
        'id' => $q->id, 'section' => $q->section, 'question' => $q->question, 'help' => $q->help, 'type' => $q->type,
        'options' => implode("\n", $q->options ?? []), 'required' => (bool) $q->required, 'max_score' => $q->max_score,
    ])->values() : collect();
    $selected = $c?->teacher_ids ?? [];
@endphp
<form id="apForm" data-url="{{ $c ? route('appraisals.update', $c) : route('appraisals.store') }}" data-method="{{ $c ? 'PUT' : 'POST' }}">
    <div class="row g-3">
        <div class="col-md-6"><label class="form-label">Title</label><input class="form-control" name="title" required maxlength="190" value="{{ $c->title ?? '' }}" placeholder="e.g. First Term 2026/2027 Teacher Appraisal"></div>
        <div class="col-md-3"><label class="form-label">Session</label><select class="form-select" name="session_id"><option value="">Any</option>@foreach($sessions as $s)<option value="{{ $s->id }}" @selected(($c->session_id ?? $sessionId) == $s->id)>{{ $s->session }}</option>@endforeach</select></div>
        <div class="col-md-3"><label class="form-label">Term</label><select class="form-select" name="term_id"><option value="">Whole session</option>@foreach($terms as $t)<option value="{{ $t->id }}" @selected(($c->term_id ?? $termId) == $t->id)>{{ $t->term }}</option>@endforeach</select></div>
        <div class="col-md-3"><label class="form-label">Opens</label><input type="date" class="form-control" name="opens_on" value="{{ optional($c?->opens_on)->toDateString() }}"></div>
        <div class="col-md-3"><label class="form-label">Closes</label><input type="date" class="form-control" name="closes_on" value="{{ optional($c?->closes_on)->toDateString() }}"></div>
        <div class="col-md-3"><label class="form-label">Weight: performance metrics %</label><input type="number" min="0" max="100" class="form-control" name="weight_metrics" value="{{ $c->weights['metrics'] ?? 60 }}"></div>
        <div class="col-md-3"><label class="form-label">Weight: answers %</label><input type="number" min="0" max="100" class="form-control" name="weight_answers" value="{{ $c->weights['answers'] ?? 40 }}"></div>
        <div class="col-12"><label class="form-label">Instructions to teachers</label><textarea class="form-control" rows="2" name="instructions" placeholder="What teachers should do, the deadline, and how answers will be scored.">{{ $c->instructions ?? '' }}</textarea></div>
        <div class="col-md-8"><label class="form-label">Only these teachers <span class="text-muted">(leave empty for every teacher with a subject assignment in the period)</span></label>
            <select class="form-select" name="teacher_ids[]" multiple size="4">@foreach($staff as $u)<option value="{{ $u->id }}" @selected(in_array($u->id, $selected))>{{ $u->name }}</option>@endforeach</select></div>
        <div class="col-md-4 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="show_scorecard" value="1" id="apShowCard" @checked($c->show_scorecard ?? true)>
            <label class="form-check-label" for="apShowCard">Teachers can see their own performance scorecard</label></div></div>
    </div>

    <hr>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <h6 class="syne mb-0" style="font-weight:700">Questions <span class="text-muted" id="apQCount" style="font-family:Outfit;font-weight:400"></span></h6>
        <div class="d-flex gap-2">
            <button type="button" class="tp-btn" id="apLoadRec"><i class="ri-magic-line"></i> Add recommended questions</button>
            <button type="button" class="tp-btn" id="apAddQ"><i class="ri-add-line"></i> Add question</button>
        </div>
    </div>
    <div id="apQuestions"></div>
    <div class="d-flex justify-content-end gap-2 mt-3">
        <button class="tp-btn primary" type="submit"><i class="ri-save-line"></i> {{ $c ? 'Save changes' : 'Create cycle' }}</button>
    </div>
</form>

<template id="apQTpl">
    <div class="tp-q ap-q">
        <div class="d-flex gap-2 align-items-start">
            <div class="d-flex flex-column gap-1 pt-1">
                <button type="button" class="tp-btn ap-up" style="padding:2px 8px" title="Move up"><i class="ri-arrow-up-s-line"></i></button>
                <button type="button" class="tp-btn ap-down" style="padding:2px 8px" title="Move down"><i class="ri-arrow-down-s-line"></i></button>
            </div>
            <div class="flex-grow-1">
                <div class="row g-2">
                    <div class="col-md-4"><input class="form-control form-control-sm ap-section" placeholder="Section (e.g. Student Results)" maxlength="120"></div>
                    <div class="col-md-4"><select class="form-select form-select-sm ap-type">@foreach($types as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
                    <div class="col-md-2"><input type="number" min="0" max="100" class="form-control form-control-sm ap-max" title="Points the reviewer can award" placeholder="Points"></div>
                    <div class="col-md-2 d-flex align-items-center"><div class="form-check"><input class="form-check-input ap-req" type="checkbox" checked><label class="form-check-label" style="font-size:13px">Required</label></div></div>
                    <div class="col-12"><textarea class="form-control ap-question" rows="2" placeholder="Question" required></textarea></div>
                    <div class="col-12"><input class="form-control form-control-sm ap-help" placeholder="Help text (optional)"></div>
                    <div class="col-12 ap-opts-wrap" style="display:none"><textarea class="form-control form-control-sm ap-opts" rows="3" placeholder="One option per line"></textarea></div>
                </div>
            </div>
            <button type="button" class="tp-btn danger ap-del" title="Remove"><i class="ri-delete-bin-line"></i></button>
        </div>
    </div>
</template>

<script>
(function () {
    const INITIAL = @json($qs);
    const RECOMMENDED = @json($recommended);
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || @json(csrf_token());
    const list = document.getElementById('apQuestions');
    const tpl = document.getElementById('apQTpl');
    const count = () => document.getElementById('apQCount').textContent = `· ${list.children.length} · ${[...list.querySelectorAll('.ap-max')].reduce((a, i) => a + (+i.value || 0), 0)} points`;

    function add(q = {}) {
        const el = tpl.content.firstElementChild.cloneNode(true);
        el.dataset.id = q.id || '';
        el.querySelector('.ap-section').value = q.section || '';
        el.querySelector('.ap-type').value = q.type || 'text';
        el.querySelector('.ap-max').value = q.max_score ?? 5;
        el.querySelector('.ap-req').checked = q.required ?? true;
        el.querySelector('.ap-question').value = q.question || '';
        el.querySelector('.ap-help').value = q.help || '';
        el.querySelector('.ap-opts').value = q.options || '';
        const syncType = () => el.querySelector('.ap-opts-wrap').style.display = el.querySelector('.ap-type').value === 'choice' ? '' : 'none';
        el.querySelector('.ap-type').onchange = syncType; syncType();
        el.querySelector('.ap-del').onclick = () => { el.remove(); count(); };
        el.querySelector('.ap-up').onclick = () => el.previousElementSibling && list.insertBefore(el, el.previousElementSibling);
        el.querySelector('.ap-down').onclick = () => el.nextElementSibling && list.insertBefore(el.nextElementSibling, el);
        el.querySelector('.ap-max').oninput = count;
        list.appendChild(el); count();
        return el;
    }
    INITIAL.forEach(add);
    document.getElementById('apAddQ').onclick = () => add().querySelector('.ap-question').focus();
    document.getElementById('apLoadRec').onclick = () => RECOMMENDED.forEach(([section, question, type, max]) => add({ section, question, type, max_score: max }));

    document.getElementById('apForm').onsubmit = e => {
        e.preventDefault();
        const f = e.target, fd = new FormData(f);
        const body = {
            title: fd.get('title'), session_id: fd.get('session_id') || null, term_id: fd.get('term_id') || null,
            opens_on: fd.get('opens_on') || null, closes_on: fd.get('closes_on') || null, instructions: fd.get('instructions'),
            weight_metrics: fd.get('weight_metrics'), weight_answers: fd.get('weight_answers'), show_scorecard: f.show_scorecard.checked ? 1 : 0,
            teacher_ids: fd.getAll('teacher_ids[]'),
            questions: [...list.children].map(el => ({
                id: el.dataset.id || null, section: el.querySelector('.ap-section').value, type: el.querySelector('.ap-type').value,
                max_score: el.querySelector('.ap-max').value || 0, required: el.querySelector('.ap-req').checked ? 1 : 0,
                question: el.querySelector('.ap-question').value, help: el.querySelector('.ap-help').value, options: el.querySelector('.ap-opts').value,
            })).filter(q => q.question.trim()),
        };
        fetch(f.dataset.url, { method: f.dataset.method, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': CSRF }, body: JSON.stringify(body) })
            .then(r => r.json().then(j => ({ ok: r.ok, j })))
            .then(({ ok, j }) => {
                if (!ok) throw new Error(j.message || 'Could not save');
                if (j.redirect) location.href = j.redirect; else location.reload();
            })
            .catch(err => window.Swal ? Swal.fire({ icon: 'error', title: 'Not saved', text: err.message }) : alert(err.message));
    };
})();
</script>
