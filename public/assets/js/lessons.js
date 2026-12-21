// Mater — Diário de aula (portal do docente)
// Escolhe a turma, registra habilidade BNCC, atividades, observação e exceções. Sem recarregar a página.
(function () {

    const config = window.MATER_LESSONS || { classes: [], classDisciplines: [], activities: {} };
    const root = document.getElementById('lessons');
    if (!root) return;

    const $ = (sel) => root.querySelector(sel);
    const $$ = (sel) => Array.from(root.querySelectorAll(sel));

    const steps = { pick: $('[data-ls-step="pick"]'), form: $('[data-ls-step="form"]'), plan: $('[data-ls-step="plan"]'), day: $('[data-ls-step="day"]'), done: $('[data-ls-step="done"]') };
    const form = steps.form;
    const saveButton = $('[data-ls-save]');

    const state = { cls: null, subjects: new Set(), activities: new Set(), planId: null, saving: false };

    const errors = {
        'sem-permissao': 'Você não tem permissão para registrar aula nesta turma/disciplina.',
        'data-invalida': 'Data inválida (não pode ser futura).',
        'codigo-bncc-invalido': 'Código BNCC inválido. Ex.: EF05MA01 ou EM13LGG101.',
        'bncc-de-outra-materia': 'A habilidade BNCC é de outra matéria ou de outro ano. Escolha uma desta matéria, do ano da turma.',
        'texto-muito-longo': 'Texto longo demais.',
        'atividade-invalida': 'Atividade inválida.',
        'aula-vazia': 'Preencha a habilidade, uma atividade ou a observação.',
        'substituto-invalido': 'Escolha um professor substituto válido.',
        'materia-invalida': 'A matéria trocada precisa ser outra disciplina da mesma turma.',
        'motivo-obrigatorio': 'Informe o motivo da troca.',
        'nao-autenticado': 'Sua sessão expirou. Entre novamente.',
        'falha-ao-salvar': 'Não foi possível salvar. Tente de novo.'
    };

    // sequência (docs/PLANO_COORDENACAO.md): o servidor diz qual dia falta
    const sequenceText = (r) => {
        const day = r && r.pending ? r.pending.split('-').reverse().slice(0, 2).join('/') : '';
        if (r && r.error === 'sem-planejamento') return 'Planeje este dia antes de registrar a aula.';
        if (r && r.error === 'registro-fora-de-ordem') return `Registre antes a aula de ${day}: o registro vai dia a dia, na ordem.`;
        return null;
    };

    function show(step) {
        Object.keys(steps).forEach((k) => { steps[k].hidden = k !== step; });
        document.body.classList.toggle('m-att-marking', step === 'form' || step === 'plan' || step === 'day');
        window.scrollTo(0, 0);
    }

    function escapeHtml(text) {
        return String(text).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function toast(message, type) {
        if (typeof tools !== 'undefined' && typeof tools.showToast === 'function') {
            tools.showToast(message, type === 'error' ? 'bg-danger' : 'bg-success');
        }
    }

    function chip(button, active) {
        button.classList.toggle('is-active', active);
        button.setAttribute('aria-pressed', active);
        button.querySelector('i').className = `fas ${active ? 'fa-check-square' : 'fa-square'}`;
    }

    // ---------- Passo 1: escolher turma
    root.addEventListener('click', (event) => {
        const card = event.target.closest('[data-ls-class]');
        if (card) openClass(parseInt(card.dataset.lsClass, 10));
    });

    function openClass(id, subjects) {
        const cls = config.classes.find((c) => c.id === id);
        if (!cls) return;

        state.cls = cls;
        state.subjects = new Set((subjects && subjects.length ? subjects : [cls.id]).filter((s) => config.classes.some((c) => c.id === s && c.classId === cls.classId)));
        if (!state.subjects.has(cls.id)) state.subjects.add(cls.id);
        state.activities = new Set();
        state.planId = null;

        form.reset();
        bncc.reset();
        showPlan(null);
        $$('[data-activity]').forEach((b) => chip(b, false));
        $('[data-ls-exception]').open = false;

        const polyvalent = cls.stage === 'iniciais';
        $('[data-ls-title]').textContent = `${cls.label} · ${polyvalent ? 'Anos Iniciais' : cls.discipline}`;
        $('[data-ls-subtitle]').textContent = `${cls.course} · ${cls.shift}`;

        // matéria trocada: outras disciplinas da mesma turma
        $('[data-ls-taught]').innerHTML = '<option value="">Não houve troca</option>' + config.classDisciplines
            .filter((d) => Number(d.class_id) === cls.classId && Number(d.id) !== cls.id)
            .map((d) => `<option value="${Number(d.id)}">${escapeHtml(d.name)}</option>`).join('');

        renderSubjects();
        show('form');
    }

    // Anos Iniciais: em quais disciplinas a aula vale
    function renderSubjects() {
        const box = $('[data-ls-subjects]');
        const subjects = config.classes.filter((c) => c.classId === state.cls.classId);
        box.hidden = state.cls.stage !== 'iniciais' || subjects.length < 2;
        if (box.hidden) return;

        $('[data-ls-subjects-list]').innerHTML = subjects.map((c) => {
            const active = state.subjects.has(c.id);
            return `<button type="button" class="m-att-subject${active ? ' is-active' : ''}" data-subject="${c.id}" aria-pressed="${active}">
                <i class="fas ${active ? 'fa-check-square' : 'fa-square'}"></i>${escapeHtml(c.discipline)}</button>`;
        }).join('');
    }

    $('[data-ls-subjects]').addEventListener('click', (event) => {
        const button = event.target.closest('[data-subject]');
        if (!button) return;
        const id = parseInt(button.dataset.subject, 10);
        if (state.subjects.has(id) && state.subjects.size === 1) return;
        state.subjects.has(id) ? state.subjects.delete(id) : state.subjects.add(id);
        renderSubjects();
    });

    $('[data-ls-activities]').addEventListener('click', (event) => {
        const button = event.target.closest('[data-activity]');
        if (!button) return;
        const key = button.dataset.activity;
        state.activities.has(key) ? state.activities.delete(key) : state.activities.add(key);
        chip(button, state.activities.has(key));
    });

    // ---------- Busca de habilidade BNCC (filtrada pela série e disciplina da turma); um único bloco que vira card ao selecionar
    function bnccWidget(box, fields) {
        const input = box.querySelector('[data-bncc-search]');
        const results = box.querySelector('[data-bncc-results]');
        const picked = box.querySelector('[data-bncc-picked]');
        let timer = null;
        let skills = [];

        function renderPicked(code, text) {
            const hasValue = !!(code || text);
            if (picked) {
                picked.hidden = !hasValue;
                picked.innerHTML = hasValue
                    ? `<div class="m-bncc-picked-body">${code ? `<span class="m-lesson-code-tag">${escapeHtml(code)}</span>` : ''}${escapeHtml(text || '')}</div>
                       <button type="button" class="m-icon-btn m-bncc-clear" data-bncc-clear aria-label="Remover ou trocar habilidade" title="Remover ou trocar habilidade"><i class="fas fa-times"></i></button>`
                    : '';
                input.hidden = hasValue;
            }
            if (fields.tag) {
                fields.tag.hidden = !code;
                fields.tag.textContent = code || '';
            }
        }

        function set(code, text) {
            const cleanCode = code || '';
            const cleanText = text !== undefined ? text : fields.skill.value;
            fields.code.value = cleanCode;
            if (text !== undefined) fields.skill.value = cleanText;
            renderPicked(cleanCode, cleanText);
        }

        async function search() {
            const disciplineClass = fields.disciplineClass();
            if (!disciplineClass) return;
            const query = input.value.trim();
            try {
                const response = await fetch(`/portal-docente/bncc?turma=${disciplineClass}&q=${encodeURIComponent(query)}`,
                    { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                const data = await response.json();
                skills = data.skills || [];
                const items = skills.length
                    ? skills.map((s, i) => `<li><button type="button" data-bncc-pick="${i}"><span class="m-lesson-code-tag">${escapeHtml(s.code)}</span> ${escapeHtml(s.text)}</button></li>`)
                    : ['<li class="m-empty">Nenhuma habilidade encontrada para esta turma.</li>'];
                if (query.length >= 3) {
                    items.push(`<li><button type="button" class="m-bncc-custom" data-bncc-custom><i class="fas fa-pen mr-2" aria-hidden="true"></i>Usar com suas palavras: “${escapeHtml(query)}”</button></li>`);
                }
                results.innerHTML = items.join('');
                results.hidden = false;
            } catch (e) {
                results.hidden = true;
            }
        }

        input.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(search, 250);
        });
        input.addEventListener('focus', () => { if (!results.innerHTML) search(); else results.hidden = false; });
        input.addEventListener('keydown', (event) => { if (event.key === 'Escape') results.hidden = true; });

        results.addEventListener('click', (event) => {
            const custom = event.target.closest('[data-bncc-custom]');
            if (custom) {
                const text = input.value.trim();
                if (text) set('', text);
                input.value = '';
                results.hidden = true;
                return;
            }
            const pick = event.target.closest('[data-bncc-pick]');
            if (!pick) return;
            const skill = skills[parseInt(pick.dataset.bnccPick, 10)];
            set(skill.code, skill.text);
            input.value = '';
            results.hidden = true;
        });

        if (picked) {
            picked.addEventListener('click', (event) => {
                if (!event.target.closest('[data-bncc-clear]')) return;
                set('', '');
                input.value = '';
                results.innerHTML = '';
                results.hidden = true;
                input.focus({ preventScroll: true });
            });
        }

        document.addEventListener('click', (event) => {
            if (!box.contains(event.target)) results.hidden = true;
        });

        return {
            set,
            reset(code, text) {
                set(code || '', text || '');
                input.value = '';
                skills = [];
                results.innerHTML = '';
                results.hidden = true;
            }
        };
    }

    const bncc = bnccWidget(form.querySelector('.m-bncc'), {
        disciplineClass: () => (state.cls ? state.cls.id : 0),
        code: form.querySelector('[name="bnccCode"]'),
        skill: form.querySelector('[name="bnccSkill"]')
    });

    // ---------- Plano do dia (etapa 5): cartão só leitura; o lápis abre os campos. O plano não muda com o registro.
    const planCard = $('[data-ls-plan-card]');
    const details = $('[data-ls-details]');
    const notesLabel = $('[data-ls-notes-label]');
    const notes = form.querySelector('[name="notes"]');
    // etapa 8: frases prontas da disciplina da aula no resumo
    if (window.MaterPhrases) {
        window.MaterPhrases.attach(notes, {
            disciplines: () => (state.cls ? [state.cls.disciplineId] : []),
            discipline: () => (state.cls ? state.cls.disciplineId : null)
        });
    }
    const hint = $('[data-ls-hint]');

    function showPlan(plan) {
        planCard.hidden = !plan;
        details.hidden = !!plan;
        notesLabel.textContent = plan ? 'Resumo da aula' : 'Observação da aula';
        notes.placeholder = plan ? 'Como foi a aula: o que a turma fez, dúvidas, o que ficou para a próxima…' : 'Como foi a aula, o que ficou pendente…';
        hint.textContent = plan ? 'O plano já vai no registro. Escreva o resumo e salve' : 'Preencha a habilidade, uma atividade ou a observação';
        if (!plan) { planCard.innerHTML = ''; return; }

        const acts = (plan.activities || []).map((key) => `<span>${escapeHtml(config.activities[key] || key)}</span>`).join('');
        planCard.innerHTML = `
            <div class="m-ls-plan-head">
                <span class="m-att-label"><i class="fas fa-clipboard-check mr-1" aria-hidden="true"></i>Planejado para esta aula</span>
                <button type="button" class="m-icon-btn" data-ls-plan-edit aria-label="Editar o que foi dado na aula" title="Editar o que foi dado"><i class="fas fa-pen"></i></button>
            </div>
            <p class="m-ls-plan-title">${escapeHtml(plan.title)}</p>
            ${plan.bnccCode || plan.bnccSkill ? `<p class="m-ls-plan-bncc"><span class="m-lesson-code-tag">${escapeHtml(plan.bnccCode || 'BNCC')}</span> ${escapeHtml(plan.bnccSkill || '')}</p>` : ''}
            ${plan.objectives ? `<p class="m-ls-plan-line"><b>Objetivos:</b> ${escapeHtml(plan.objectives)}</p>` : ''}
            ${acts ? `<div class="m-lesson-tags">${acts}</div>` : ''}
            <p class="m-ls-plan-foot" data-ls-plan-foot>Tudo isso entra no registro. Mudou algo na aula? Toque no lápis. O plano continua como estava.</p>`;
    }

    planCard.addEventListener('click', (event) => {
        const button = event.target.closest('[data-ls-plan-edit]');
        if (!button) return;
        details.hidden = false;
        button.remove();
        planCard.classList.add('is-editing');
        planCard.querySelector('[data-ls-plan-foot]').textContent = 'Ajuste abaixo o que foi dado de fato. Só o registro muda; o plano continua como estava.';
        const focusTarget = details.querySelector('[data-bncc-search]:not([hidden]), [data-bncc-clear]');
        if (focusTarget) focusTarget.focus();
    });

    // preenche o registro com o plano (habilidade e atividades); o resumo fica para o professor
    function applyPlan(plan) {
        state.planId = plan.id;
        bncc.reset(plan.bnccCode, plan.bnccSkill || '');
        state.activities = new Set();
        $$('[data-activity]').forEach((b) => chip(b, false));
        (plan.activities || []).forEach((key) => {
            state.activities.add(key);
            const button = $(`[data-activity="${key}"]`);
            if (button) chip(button, true);
        });
        showPlan(plan);
    }

    // vindo da chamada: busca o plano do dia desta turma/disciplina
    async function loadPlan(date) {
        try {
            const response = await fetch(`/portal-docente/diario/calendario?inicio=${date}&fim=${date}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await response.json();
            const plan = (data.plans || []).find((p) => p.date === date && p.dc === state.cls.id && !p.given);
            if (plan && !notes.value) applyPlan(plan);
        } catch (e) { /* sem plano: segue com o formulário aberto */ }
    }

    $('[data-ls-back]').addEventListener('click', () => show('pick'));
    $('[data-ls-again]').addEventListener('click', () => show('pick'));

    // ---------- Salvar
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (state.saving || !state.cls) return;

        const data = new FormData(form);
        const payload = {
            disciplineClass: state.cls.id,
            disciplineClasses: Array.from(state.subjects),
            date: data.get('date'),
            bnccCode: (data.get('bnccCode') || '').trim().toUpperCase(),
            bnccSkill: (data.get('bnccSkill') || '').trim(),
            notes: (data.get('notes') || '').trim(),
            activities: Array.from(state.activities),
            substitute: parseInt(data.get('substitute') || '0', 10) || null,
            taughtDisciplineClass: parseInt(data.get('taughtDisciplineClass') || '0', 10) || null,
            reason: (data.get('reason') || '').trim(),
            plan: state.planId
        };

        if (!payload.bnccCode && !payload.bnccSkill && !payload.notes && payload.activities.length === 0) {
            toast(state.planId ? 'Escreva o resumo da aula.' : errors['aula-vazia'], 'error');
            notes.focus();
            return;
        }
        if ((payload.substitute || payload.taughtDisciplineClass) && !payload.reason) {
            $('[data-ls-exception]').open = true;
            form.querySelector('[name="reason"]').focus();
            toast(errors['motivo-obrigatorio'], 'error');
            return;
        }

        state.saving = true;
        saveButton.disabled = true;
        saveButton.classList.add('is-loading');

        try {
            const response = await fetch('/portal-docente/diario/salvar', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify(payload)
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw Object.assign(new Error(result.error || 'falha-ao-salvar'), { text: sequenceText(result) });

            if (window.MATER_DIARY.onLessonSaved) window.MATER_DIARY.onLessonSaved(result.isoDate);

            $('[data-ls-done-summary]').textContent = `${state.cls.label} · ${result.disciplines.join(', ')} — ${result.formattedDate}.`;
            show('done');
            toast('Aula registrada');
        } catch (e) {
            toast(e.text || errors[e.message] || errors['falha-ao-salvar'], 'error');
        } finally {
            state.saving = false;
            saveButton.disabled = false;
            saveButton.classList.remove('is-loading');
        }
    });

    // Usado pelo calendário (lessonCalendar.js)
    window.MATER_DIARY = {
        show,
        escapeHtml,
        toast,
        chip,
        bnccWidget,
        openLesson(id, date, plan) {
            openClass(id);
            if (!state.cls) return;
            form.querySelector('[name="date"]').value = date;
            if (plan) applyPlan(plan);
        }
    };

    // Atalho vindo da chamada: /portal-docente/diario?turma=ID&disciplinas=1,2
    const params = new URLSearchParams(window.location.search);
    const preselect = parseInt(params.get('turma') || '', 10);
    if (preselect) {
        openClass(preselect, (params.get('disciplinas') || '').split(',').map((n) => parseInt(n, 10)).filter(Boolean));
        if (/^\d{4}-\d{2}-\d{2}$/.test(params.get('data') || '')) form.querySelector('[name="date"]').value = params.get('data');
        if (state.cls) loadPlan(form.querySelector('[name="date"]').value);

        // vindo direto da chamada: confirma a chamada aqui mesmo e segue para o registro da aula
        let saved = null;
        try { saved = JSON.parse(sessionStorage.getItem('mater-chamada-salva') || 'null'); sessionStorage.removeItem('mater-chamada-salva'); } catch (e) { saved = null; }
        if (saved && state.cls) {
            form.querySelector('.m-att-head').insertAdjacentHTML('afterend', `
                <div class="m-saved-banner">
                    <i class="fas fa-check-circle"></i>
                    <span><strong>Chamada salva.</strong> ${escapeHtml(saved.summary)}${saved.absent && saved.absent.length ? `<small>Ausentes: ${escapeHtml(saved.absent.join(', '))}</small>` : ''}</span>
                    <a href="/portal-docente/chamada">Outra chamada</a>
                </div>`);
        }
    }

})();
