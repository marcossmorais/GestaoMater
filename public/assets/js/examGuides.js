// Mater — Roteiro de Avaliações: turma, bimestre e avaliação; ao salvar, a coordenação recebe e o aluno vê no mural
(function () {

    // roteiro é uma aba da área de avaliações: o menu marca "Avaliações"
    document.querySelectorAll('.sidebar-lists li[name="notas"], a[name="notas"]').forEach((item) => item.classList.add('link-active'));

    const form = document.querySelector('[data-guide-form]');
    if (!form) return;

    const $ = (sel) => form.querySelector(sel);
    const field = (name) => form.querySelector(`[name="${name}"]`);

    const errors = {
        'sem-permissao': 'Você não tem permissão nesta turma/disciplina.',
        'unidade-fechada': 'Este bimestre está fechado.',
        'data-invalida': 'Escolha a data da avaliação.',
        'assuntos-obrigatorios': 'Escreva pelo menos um assunto.',
        'texto-muito-longo': 'Texto longo demais.',
        'recuperacao-ja-existe': 'A recuperação deste bimestre já existe.',
        'recuperacao-final-ja-existe': 'A recuperação final já existe.',
        'final-no-ultimo-bimestre': 'A recuperação final fica no último bimestre.',
        'recuperacao-antes-das-avaliacoes': 'A recuperação vem depois das avaliações do bimestre.',
        'limite-avaliacoes': 'Este bimestre já tem todas as avaliações.',
        'falha': 'Não foi possível salvar. Tente de novo.'
    };

    const state = { dc: 0, unity: 0, exams: [], units: {}, perBimester: 3, lastUnit: 4, slot: null, types: new Set(), examTypes: {}, busy: false };

    function escapeHtml(text) {
        return String(text || '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function formatDate(iso) {
        return /^\d{4}-\d{2}-\d{2}$/.test(iso || '') ? iso.split('-').reverse().join('/') : 'Data a definir';
    }

    function renderPreview() {
        const box = $('[data-guide-preview]');
        if (!box) return;
        const select = $('[data-guide-class]');
        const meta = $('[data-guide-preview-meta]');
        const classText = select && select.selectedOptions[0] ? select.selectedOptions[0].textContent : '';
        if (meta) meta.textContent = `${state.unity}º bimestre`;

        const list = slots();
        box.innerHTML = list.map((s) => {
            const editing = s.key === state.slot;
            const exam = s.exam;
            const date = editing ? field('date').value : (exam ? exam.date : '');
            const rawTopics = editing ? field('topics').value : (exam && exam.guideTopics ? exam.guideTopics : '');
            const topics = rawTopics.split(/\r?\n/).map((t) => t.trim()).filter(Boolean);
            const material = (editing ? field('material').value : (exam && exam.guideMaterial ? exam.guideMaterial : '')).trim();
            const notes = (editing ? field('notes').value : (exam && exam.guide ? exam.guide : '')).trim();
            const typeKeys = editing ? Array.from(state.types) : (exam ? exam.types : []);
            const typeLabels = typeKeys.map((k) => state.examTypes[k] || k);
            const title = s.recovery ? s.label : `${s.label} avaliação`;
            const empty = !topics.length && !material && !notes && !typeLabels.length;

            return `
                <article class="m-guide-pv-item${editing ? ' is-editing' : ''}${s.disabled ? ' is-disabled' : ''}" data-preview-slot="${escapeHtml(s.key)}">
                    <header class="m-guide-pv-head">
                        <strong>${escapeHtml(title)}</strong>
                        <span class="m-guide-pv-date">${escapeHtml(formatDate(date))}</span>
                        ${editing ? '<span class="m-pill m-pill-info">Editando</span>' : (hasGuide(exam) ? '<span class="m-pill m-pill-ok">Salvo</span>' : '')}
                    </header>
                    ${typeLabels.length ? `<div class="m-guide-pv-tags">${typeLabels.map((l) => `<span>${escapeHtml(l)}</span>`).join('')}</div>` : ''}
                    ${topics.length ? `<ul class="m-guide-pv-topics">${topics.map((t) => `<li>${escapeHtml(t)}</li>`).join('')}</ul>` : `<p class="m-guide-pv-empty">${empty ? (s.disabled ? 'Liberada após as anteriores.' : 'Sem roteiro preenchido ainda.') : 'Nenhum assunto listado.'}</p>`}
                    ${material ? `<p class="m-guide-pv-line"><b>Onde estudar:</b> ${escapeHtml(material)}</p>` : ''}
                    ${notes ? `<p class="m-guide-pv-line"><b>Obs.:</b> ${escapeHtml(notes)}</p>` : ''}
                </article>`;
        }).join('');
        if (classText) box.setAttribute('data-class-title', classText);
    }

    function toast(message, type) {
        if (typeof tools !== 'undefined' && typeof tools.showToast === 'function') tools.showToast(message, type === 'error' ? 'bg-danger' : 'bg-success');
    }

    function hasGuide(exam) { return Boolean(exam && exam.guideStatus); }

    // uma posição por avaliação do bimestre: as criadas, a próxima a criar, a recuperação e, no último, a recuperação final
    function slots() {
        const exams = state.exams.filter((e) => e.unity === state.unity);
        const regular = exams.filter((e) => !e.recovery);
        const list = [];
        for (let i = 0; i < Math.max(state.perBimester, regular.length); i++) {
            list.push({ key: `r${i}`, label: `${i + 1}ª`, exam: regular[i] || null, recovery: false, disabled: i > regular.length });
        }
        const recovery = exams.find((e) => e.recovery && !e.final) || null;
        list.push({ key: 'rec', label: 'Recuperação', exam: recovery, recovery: true, disabled: !recovery && regular.length < state.perBimester });
        if (state.unity === state.lastUnit) {
            const final = exams.find((e) => e.final) || null;
            list.push({ key: 'final', label: 'Rec. final', exam: final, recovery: true, final: true, disabled: !final && regular.length < state.perBimester });
        }
        return list;
    }

    function renderSlots() {
        const list = slots();
        if (!state.slot || !list.some((s) => s.key === state.slot && !s.disabled)) {
            const next = list.find((s) => !s.disabled && !hasGuide(s.exam)) || list.find((s) => !s.disabled);
            state.slot = next ? next.key : null;
        }
        $('[data-guide-slots]').innerHTML = list.map((s) => `
            <button type="button" data-slot="${s.key}" class="${s.key === state.slot ? 'is-active' : ''}" ${s.disabled ? 'disabled title="Crie as avaliações anteriores primeiro"' : ''}>
                ${hasGuide(s.exam) ? '<i class="fas fa-check-circle mr-1" aria-label="Com roteiro"></i>' : ''}${s.label}
            </button>`).join('');
        fill(list.find((s) => s.key === state.slot) || null);
    }

    // botões de instrumento conforme a etapa da turma (Fund. 1 tem a lista própria)
    function renderTypeChips(examTypes) {
        const box = $('[data-guide-types]');
        box.textContent = '';
        Object.keys(examTypes).forEach((key) => {
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'm-att-subject';
            chip.dataset.type = key;
            chip.setAttribute('aria-pressed', 'false');
            const icon = document.createElement('i');
            icon.className = 'fas fa-square';
            chip.append(icon, examTypes[key]);
            box.append(chip);
        });
    }

    function setTypes(types) {
        state.types = new Set(types);
        form.querySelectorAll('[data-type]').forEach((chip) => {
            const active = state.types.has(chip.dataset.type);
            chip.classList.toggle('is-active', active);
            chip.setAttribute('aria-pressed', active);
            chip.querySelector('i').className = `fas ${active ? 'fa-check-square' : 'fa-square'}`;
        });
        renderPreview();
    }

    function fill(slot) {
        const exam = slot ? slot.exam : null;
        const today = new Date().toLocaleDateString('en-CA');
        field('date').value = exam ? exam.date : today;
        field('date').disabled = Boolean(exam);
        field('topics').value = exam && exam.guideTopics ? exam.guideTopics : '';
        field('material').value = exam && exam.guideMaterial ? exam.guideMaterial : '';
        field('notes').value = exam && exam.guide ? exam.guide : '';
        setTypes(exam ? exam.types : []);

        const status = $('[data-guide-status]');
        const info = exam ? exam.guideStatus : null;
        status.hidden = !info;
        if (info) status.innerHTML = `<i class="fas ${info.seen ? 'fa-check-double' : 'fa-paper-plane'} mr-2"></i>Enviado em ${info.sentAt}${info.seen ? ' · visto pela coordenação' : ' · aguardando a coordenação ver'}`;

        $('[data-guide-hint]').textContent = exam ? (info ? 'Ao salvar de novo, a coordenação recebe a nova versão' : 'Avaliação já criada, ainda sem envio') : 'A avaliação será criada ao salvar';
        $('[data-guide-save]').disabled = !slot;
        renderPreview();
    }

    async function load() {
        $('[data-guide-save]').disabled = true;
        try {
            const response = await fetch(`/portal-docente/notas/avaliacoes?disciplineClass=${state.dc}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'falha');
            state.exams = data.exams;
            state.units = data.units;
            state.perBimester = data.perBimester;
            state.lastUnit = data.lastUnit || 4;
            if (data.examTypes) {
                state.examTypes = data.examTypes;
                renderTypeChips(data.examTypes);
            }
            renderSlots();
        } catch (e) {
            toast(errors[e.message] || errors.falha, 'error');
        }
    }

    $('[data-guide-class]').addEventListener('change', (event) => {
        state.dc = parseInt(event.target.value, 10);
        state.slot = null;
        load();
    });

    $('[data-guide-unity]').addEventListener('click', (event) => {
        const button = event.target.closest('[data-value]');
        if (!button) return;
        state.unity = parseInt(button.dataset.value, 10);
        state.slot = null;
        form.querySelectorAll('[data-guide-unity] button').forEach((b) => b.classList.toggle('is-active', b === button));
        renderSlots();
    });

    $('[data-guide-slots]').addEventListener('click', (event) => {
        const button = event.target.closest('[data-slot]');
        if (!button || button.disabled) return;
        state.slot = button.dataset.slot;
        renderSlots();
    });

    $('[data-guide-types]').addEventListener('click', (event) => {
        const chip = event.target.closest('[data-type]');
        if (!chip) return;
        const types = new Set(state.types);
        types.has(chip.dataset.type) ? types.delete(chip.dataset.type) : types.add(chip.dataset.type);
        setTypes(Array.from(types));
    });

    ['date', 'topics', 'material', 'notes'].forEach((name) => {
        field(name).addEventListener('input', renderPreview);
        field(name).addEventListener('change', renderPreview);
    });

    const previewBox = $('[data-guide-preview]');
    if (previewBox) {
        previewBox.addEventListener('click', (event) => {
            const item = event.target.closest('[data-preview-slot]');
            if (!item || item.classList.contains('is-disabled')) return;
            if (item.dataset.previewSlot === state.slot) return;
            state.slot = item.dataset.previewSlot;
            renderSlots();
        });
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (state.busy) return;

        const slot = slots().find((s) => s.key === state.slot);
        if (!slot) return;

        if (!field('topics').value.trim()) {
            field('topics').focus();
            toast(errors['assuntos-obrigatorios'], 'error');
            return;
        }

        const payload = {
            topics: field('topics').value,
            material: field('material').value,
            notes: field('notes').value,
            types: Array.from(state.types)
        };
        if (slot.exam) {
            payload.exam = slot.exam.id;
        } else {
            payload.disciplineClass = state.dc;
            payload.unity = state.unity;
            payload.recovery = slot.recovery;
            payload.final = Boolean(slot.final);
            payload.date = field('date').value;
        }

        state.busy = true;
        const save = $('[data-guide-save]');
        save.disabled = true;
        try {
            const response = await fetch('/portal-docente/roteiros/salvar', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify(payload)
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(result.error || 'falha');
            toast('Roteiro enviado à coordenação');
            await load();
        } catch (e) {
            toast(errors[e.message] || errors.falha, 'error');
            save.disabled = false;
        } finally {
            state.busy = false;
        }
    });

    // Início: turma pedida na URL (?turma=ID) ou a primeira; bimestre aberto mais recente
    const preselect = new URLSearchParams(window.location.search).get('turma');
    const select = $('[data-guide-class]');
    if (preselect && Array.from(select.options).some((o) => o.value === preselect)) select.value = preselect;
    state.dc = parseInt(select.value, 10);
    state.unity = parseInt($('[data-guide-unity] .is-active').dataset.value, 10);

    load();

})();
