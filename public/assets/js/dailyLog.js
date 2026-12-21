// Mater — Diário do dia do Fund. 1 (aba da turma, só o titular): texto único do dia + códigos BNCC opcionais.
(function () {

    const root = document.querySelector('[data-dlog]');
    if (!root) return;

    const $ = (sel) => root.querySelector(sel);
    const form = $('[data-dlog-form]');
    const classId = parseInt(root.dataset.classId, 10);
    const MAX_CODES = 10;
    const CODE = /^(EI|EF|EM)\d{2}[A-Z]{2,3}\d{2,3}$/;

    // barra de salvar fixa no rodapé, como na chamada (esconde o menu inferior no celular)
    document.body.classList.add('m-att-marking');

    const state = { codes: [], saving: false, dirty: false };
    try { state.codes = JSON.parse(root.dataset.codes || '[]'); } catch (e) { state.codes = []; }

    const errors = {
        'sem-permissao': 'Só o professor titular registra o diário desta turma.',
        'fora-da-substituicao': 'Como substituto, você só registra nas datas da sua substituição.',
        'data-invalida': 'Data inválida (não pode ser futura).',
        'diario-vazio': 'Escreva o que foi trabalhado no dia.',
        'texto-muito-longo': 'Texto longo demais.',
        'codigo-bncc-invalido': 'Código BNCC inválido. Ex.: EF03MA01.',
        'bncc-de-outra-materia': 'Há habilidade BNCC de outra matéria ou de outro ano. Use só as das suas matérias, do ano da turma.',
        'codigos-demais': `No máximo ${MAX_CODES} habilidades por dia.`,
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

    function escapeHtml(text) {
        return String(text).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function toast(message, type) {
        if (typeof tools !== 'undefined' && typeof tools.showToast === 'function') {
            tools.showToast(message, type === 'error' ? 'bg-danger' : 'bg-success');
        }
    }

    function link(date) {
        return `/portal-docente/turma?id=${classId}&ver=diario&data=${encodeURIComponent(date)}`;
    }

    // ---------- códigos escolhidos
    const codesBox = $('[data-dlog-codes]');

    function renderCodes() {
        codesBox.innerHTML = state.codes.map((code) =>
            `<button type="button" class="m-att-subject is-active" data-dlog-remove="${escapeHtml(code)}" aria-label="Tirar ${escapeHtml(code)}">${escapeHtml(code)}<i class="fas fa-times ml-2" aria-hidden="true"></i></button>`
        ).join('');
    }

    function addCode(code) {
        code = String(code || '').replace(/\s+/g, '').toUpperCase();
        if (!CODE.test(code)) return toast(errors['codigo-bncc-invalido'], 'error');
        if (state.codes.includes(code)) return;
        if (state.codes.length >= MAX_CODES) return toast(errors['codigos-demais'], 'error');
        state.codes.push(code);
        state.dirty = true;
        renderCodes();
    }

    codesBox.addEventListener('click', (event) => {
        const button = event.target.closest('[data-dlog-remove]');
        if (!button) return;
        state.codes = state.codes.filter((c) => c !== button.dataset.dlogRemove);
        state.dirty = true;
        renderCodes();
    });

    // ---------- busca BNCC (todos os componentes do ano da turma)
    const input = $('[data-bncc-search]');
    const results = $('[data-bncc-results]');
    const box = $('.m-bncc');
    let skills = [];
    let timer = null;

    async function search() {
        try {
            const response = await fetch(`/portal-docente/diario-do-dia/bncc?turma=${classId}&q=${encodeURIComponent(input.value.trim())}`,
                { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await response.json();
            skills = data.skills || [];
            results.innerHTML = skills.length
                ? skills.map((s, i) => `<li><button type="button" data-bncc-pick="${i}"><span class="m-lesson-code-tag">${escapeHtml(s.code)}</span> ${escapeHtml(s.text)}</button></li>`).join('')
                : '<li class="m-empty">Nenhuma habilidade encontrada para este ano.</li>';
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
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') results.hidden = true;
        // código digitado inteiro + Enter entra direto
        if (event.key === 'Enter') {
            event.preventDefault();
            if (CODE.test(input.value.replace(/\s+/g, '').toUpperCase())) {
                addCode(input.value);
                input.value = '';
                results.hidden = true;
            }
        }
    });

    results.addEventListener('click', (event) => {
        const pick = event.target.closest('[data-bncc-pick]');
        if (!pick) return;
        addCode(skills[parseInt(pick.dataset.bnccPick, 10)].code);
        input.value = '';
        results.hidden = true;
    });

    document.addEventListener('click', (event) => {
        if (!box.contains(event.target)) results.hidden = true;
    });

    // ---------- planos do dia (etapa 5): o lápis mostra as habilidades do registro para ajustar
    const planned = $('[data-dlog-planned]');
    if (planned) {
        planned.addEventListener('click', (event) => {
            const button = event.target.closest('[data-dlog-edit]');
            if (!button) return;
            $('[data-dlog-bncc]').hidden = false;
            button.remove();
            planned.classList.add('is-editing');
            $('[data-dlog-planned-foot]').textContent = 'Ajuste abaixo as habilidades trabalhadas de fato. Só o registro muda; o plano continua como estava.';
            input.focus();
        });
    }

    // ---------- trocar o dia
    const text = form.querySelector('[name="text"]');
    // etapa 8: frases prontas das disciplinas do dia (as dos planos; sem plano, as do titular)
    if (window.MaterPhrases) {
        let disciplines = [];
        try { disciplines = JSON.parse(text.dataset.phraseDisciplines || '[]'); } catch (e) { disciplines = []; }
        window.MaterPhrases.attach(text, { disciplines: () => disciplines, discipline: () => null });
    }
    text.addEventListener('input', () => { state.dirty = true; });

    function navigateTo(url) {
        state.dirty = false;
        window.location.href = url;
    }

    function showSequenceBanner(data) {
        const prev = root.querySelector('[data-dlog-seq-banner]');
        if (prev) prev.remove();
        if (!data || (data.error !== 'registro-fora-de-ordem' && data.error !== 'sem-planejamento')) return;

        const isOrder = data.error === 'registro-fora-de-ordem' && data.pending;
        const day = isOrder ? data.pending.split('-').reverse().slice(0, 2).join('/') : '';
        const textMsg = isOrder
            ? `Registre antes o dia ${day}: o registro vai dia a dia, na ordem.`
            : 'Planeje este dia antes de registrar o diário.';
        const target = isOrder ? link(data.pending) : `/portal-docente/diario?data=${encodeURIComponent(root.dataset.date)}`;
        const cta = isOrder ? `Ir para ${day}` : 'Ir para o planejamento';

        root.insertAdjacentHTML('afterbegin', `
            <div class="m-saved-banner m-sub-banner" data-dlog-seq-banner>
                <i class="fas fa-exclamation-triangle" aria-hidden="true"></i>
                <span><strong>Registro bloqueado.</strong> ${escapeHtml(textMsg)}</span>
                <a href="${escapeHtml(target)}" data-dlog-jump>${escapeHtml(cta)}</a>
            </div>`);
        root.querySelector('[data-dlog-jump]').addEventListener('click', (ev) => {
            ev.preventDefault();
            navigateTo(target);
        });
    }

    $('[data-dlog-date]').addEventListener('change', (event) => {
        const date = event.target.value;
        if (!date || date === root.dataset.date) return;
        if (state.dirty && !window.confirm('Há alterações não salvas neste dia. Trocar de dia mesmo assim?')) {
            event.target.value = root.dataset.date;
            return;
        }
        navigateTo(link(date));
    });

    root.addEventListener('click', (event) => {
        const item = event.target.closest('.m-todo a[href], [data-dlog-pending-cta]');
        if (!item) return;
        if (state.dirty && !window.confirm('Há alterações não salvas neste dia. Trocar de dia mesmo assim?')) {
            event.preventDefault();
            return;
        }
        state.dirty = false;
    });

    window.addEventListener('beforeunload', (event) => {
        if (state.dirty && !state.saving) { event.preventDefault(); event.returnValue = ''; }
    });

    // ---------- salvar
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (state.saving) return;

        const body = { classId, date: root.dataset.date, text: text.value.trim(), codes: state.codes };
        if (!body.text) {
            toast(errors['diario-vazio'], 'error');
            text.focus();
            return;
        }

        const button = $('[data-dlog-save]');
        state.saving = true;
        button.disabled = true;

        try {
            const response = await fetch('/portal-docente/diario-do-dia/salvar', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify(body)
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                showSequenceBanner(data);
                throw Object.assign(new Error(data.error || 'falha-ao-salvar'), { text: sequenceText(data) });
            }

            state.dirty = false;
            try { sessionStorage.setItem('mater-diario-salvo', data.corrected ? 'Diário corrigido' : 'Diário salvo'); } catch (e) { /* sem armazenamento: só recarrega */ }
            window.location.href = link(body.date);
        } catch (e) {
            toast(e.text || errors[e.message] || errors['falha-ao-salvar'], 'error');
            state.saving = false;
            button.disabled = false;
        }
    });

    // ---------- avisos vindos da chamada do dia ou do salvamento anterior
    let saved = null;
    let message = null;
    try {
        saved = JSON.parse(sessionStorage.getItem('mater-chamada-salva') || 'null');
        sessionStorage.removeItem('mater-chamada-salva');
        message = sessionStorage.getItem('mater-diario-salvo');
        sessionStorage.removeItem('mater-diario-salvo');
    } catch (e) { /* sem armazenamento da sessão */ }

    if (saved) {
        root.insertAdjacentHTML('afterbegin', `
            <div class="m-saved-banner">
                <i class="fas fa-check-circle"></i>
                <span><strong>Chamada salva.</strong> ${escapeHtml(saved.summary)}${saved.absent && saved.absent.length ? `<small>Ausentes: ${escapeHtml(saved.absent.join(', '))}</small>` : ''} Agora registre o diário do dia.</span>
            </div>`);
    }
    if (message) toast(message);

    renderCodes();

})();
