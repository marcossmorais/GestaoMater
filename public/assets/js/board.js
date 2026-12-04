// Mater — Mural da turma (portal do docente)
(function () {

    const config = window.MATER_BOARD || { classes: [] };
    const root = document.getElementById('board');
    if (!root) return;

    const $ = (sel) => root.querySelector(sel);
    const steps = { pick: $('[data-bd-step="pick"]'), list: $('[data-bd-step="list"]') };
    const form = $('[data-bd-form]');
    const postsBox = $('[data-bd-posts]');
    const MAX_PINNED = 3;

    const state = { classId: null, posts: [], general: [], type: 'aviso', busy: false };

    const errors = {
        'sem-permissao': 'Você não tem permissão para isso nesta turma.',
        'texto-invalido': 'Escreva o aviso (até 2000 caracteres).',
        'limite-fixados': 'A turma já tem 3 avisos fixados. Desafixe um antes.',
        'turmas-demais': 'Escolha no máximo 30 turmas.',
        'nao-autenticado': 'Sua sessão expirou. Entre novamente.'
    };

    function escapeHtml(text) {
        return String(text).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function toast(message, type) {
        if (typeof tools !== 'undefined' && typeof tools.showToast === 'function') {
            tools.showToast(message, type === 'error' ? 'bg-danger' : 'bg-success');
        }
    }

    function show(step) {
        Object.keys(steps).forEach((k) => { steps[k].hidden = k !== step; });
        window.scrollTo(0, 0);
    }

    async function api(url, body) {
        const response = await fetch(url, body ? {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(body)
        } : { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw Object.assign(new Error(data.error || 'erro'), { disciplineClass: data.disciplineClass });
        return data;
    }

    root.addEventListener('click', (event) => {
        const card = event.target.closest('[data-bd-class]');
        if (card) openClass(parseInt(card.dataset.bdClass, 10));
    });

    $('[data-bd-back]').addEventListener('click', () => show('pick'));

    async function openClass(classId) {
        const disciplines = config.classes.filter((c) => c.classId === classId);
        if (!disciplines.length) return;

        state.classId = classId;
        const first = disciplines[0];
        $('[data-bd-title]').textContent = `${first.label} · Mural`;
        $('[data-bd-subtitle]').textContent = `${first.course} · ${first.shift} · ${first.students} alunos`;

        const select = $('[data-bd-discipline]');
        select.innerHTML = disciplines.map((c) => `<option value="${c.id}"${c.own ? ' selected' : ''}>${escapeHtml(c.discipline)}</option>`).join('');
        $('[data-bd-discipline-field]').hidden = disciplines.length < 2;
        renderAlso();

        resetForm();
        postsBox.innerHTML = '<div class="m-empty">Carregando…</div>';
        show('list');
        await load();
    }

    async function load() {
        try {
            const data = await api(`/portal-docente/mural/avisos?turma=${state.classId}`);
            state.posts = data.posts;
            state.general = data.general || [];
            render();
        } catch (e) {
            postsBox.innerHTML = `<div class="m-empty">${escapeHtml(errors[e.message] || 'Não foi possível carregar os avisos.')}</div>`;
        }
    }

    function selectType(type) {
        state.type = type;
        root.querySelectorAll('[data-board-types] [data-type]').forEach((b) => {
            b.classList.toggle('is-active', b.dataset.type === type);
            b.setAttribute('aria-pressed', b.dataset.type === type);
        });
    }

    function resetForm() {
        form.reset();
        selectType('aviso');
        alsoBox.querySelectorAll('[data-dc]').forEach((b) => chip(b, false));
        updateSubmit();
    }

    // ---------- outras turmas do professor (só as que ele edita)
    const alsoBox = $('[data-bd-also]');
    const labelOf = (c) => `${c.label} · ${c.discipline}`;

    function chip(button, active) {
        button.classList.toggle('is-active', active);
        button.setAttribute('aria-pressed', String(active));
        button.querySelector('i').className = `fas ${active ? 'fa-check-square' : 'fa-square'}`;
    }

    function renderAlso() {
        const others = config.classes.filter((c) => c.own && c.classId !== state.classId);
        $('[data-bd-also-field]').hidden = !others.length;
        $('[data-bd-also-all]').hidden = others.length < 2;
        alsoBox.innerHTML = others.map((c) => `<button type="button" class="m-att-subject" data-dc="${c.id}" aria-pressed="false"><i class="fas fa-square"></i>${escapeHtml(labelOf(c))}</button>`).join('');
    }

    const alsoSelected = () => Array.from(alsoBox.querySelectorAll('[data-dc][aria-pressed="true"]')).map((b) => parseInt(b.dataset.dc, 10));

    function updateSubmit() {
        const n = alsoSelected().length;
        $('[data-bd-submit]').innerHTML = `<i class="fas fa-paper-plane mr-2"></i>${n ? `Publicar em ${n + 1} turmas` : 'Publicar'}`;
    }

    alsoBox.addEventListener('click', (event) => {
        const button = event.target.closest('[data-dc]');
        if (!button) return;
        chip(button, button.getAttribute('aria-pressed') !== 'true');
        updateSubmit();
    });

    $('[data-bd-also-all]').addEventListener('click', () => {
        const buttons = Array.from(alsoBox.querySelectorAll('[data-dc]'));
        const all = buttons.every((b) => b.getAttribute('aria-pressed') === 'true');
        buttons.forEach((b) => chip(b, !all));
        updateSubmit();
    });

    $('[data-board-types]').addEventListener('click', (event) => {
        const button = event.target.closest('[data-type]');
        if (button) selectType(button.dataset.type);
    });

    function typeTags(p) {
        const type = (config.types || {})[p.type] || { label: 'Aviso', icon: 'fa-bullhorn' };
        return `<span class="m-board-tag"><i class="fas ${type.icon}" aria-hidden="true"></i>${escapeHtml(type.label)}</span>${p.pinned ? '<span class="m-board-pin"><i class="fas fa-thumbtack mr-1"></i>Fixado</span>' : ''}`;
    }

    function render() {
        const pinned = state.posts.filter((p) => p.pinned).length;
        $('[data-bd-pinned-count]').textContent = `(${pinned}/${MAX_PINNED})`;

        // área geral: da coordenação, só leitura para o professor
        const general = state.general.length ? `
            <h6 class="m-section-title"><i class="fas fa-school mr-2"></i>Geral da escola</h6>
            ${state.general.map((p) => `
                <article class="card m-board-post is-type-${escapeHtml(p.type)}${p.pinned ? ' is-pinned' : ''}">
                    <header>
                        ${typeTags(p)}
                        ${p.audience === 'responsaveis' ? '<span class="m-board-family"><i class="fas fa-users" aria-hidden="true"></i>Para a família</span>' : ''}
                        <strong>Coordenação</strong>
                        <small>${escapeHtml(p.postedAt)}</small>
                    </header>
                    <p>${escapeHtml(p.text).replace(/\n/g, '<br>')}</p>
                </article>`).join('')}
            <h6 class="m-section-title"><i class="fas fa-thumbtack mr-2"></i>Por matéria</h6>` : '';

        if (!state.posts.length) {
            postsBox.innerHTML = `${general}<div class="card m-panel m-empty">Nenhum aviso publicado nesta turma.</div>`;
            return;
        }

        postsBox.innerHTML = general + state.posts.map((p) => `
            <article class="card m-board-post is-type-${escapeHtml(p.type)}${p.pinned ? ' is-pinned' : ''}" data-post="${p.id}">
                <header>
                    ${typeTags(p)}
                    <strong>${escapeHtml(p.discipline)}</strong>
                    <small>${escapeHtml(p.teacher)} · ${escapeHtml(p.postedAt)} · ${p.readTotal} leitura${p.readTotal === 1 ? '' : 's'}</small>
                </header>
                <p>${escapeHtml(p.text).replace(/\n/g, '<br>')}</p>
                ${p.canManage ? `
                <footer class="m-post-actions">
                    <button type="button" class="btn btn-sm btn-light" data-pin="${p.pinned ? 0 : 1}"><i class="fas fa-thumbtack mr-1"></i>${p.pinned ? 'Desafixar' : 'Fixar'}</button>
                    <button type="button" class="btn btn-sm btn-light text-danger" data-delete><i class="fas fa-trash-alt mr-1"></i>Excluir</button>
                </footer>` : ''}
            </article>`).join('');
    }

    postsBox.addEventListener('click', async (event) => {
        const post = event.target.closest('[data-post]');
        if (!post || state.busy) return;
        const id = parseInt(post.dataset.post, 10);
        const pin = event.target.closest('[data-pin]');
        const del = event.target.closest('[data-delete]');
        if (!pin && !del) return;
        if (del && !window.confirm('Excluir este aviso? Os alunos deixam de vê-lo.')) return;

        state.busy = true;
        try {
            if (pin) await api('/portal-docente/mural/fixar', { id, pinned: pin.dataset.pin === '1' });
            if (del) await api('/portal-docente/mural/excluir', { id });
            await load();
        } catch (e) {
            toast(errors[e.message] || 'Não foi possível concluir.', 'error');
        } finally {
            state.busy = false;
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (state.busy) return;

        const data = new FormData(form);
        const text = (data.get('text') || '').trim();
        if (!text) {
            toast(errors['texto-invalido'], 'error');
            return;
        }

        state.busy = true;
        $('[data-bd-submit]').disabled = true;
        try {
            const alsoTo = alsoSelected();
            await api('/portal-docente/mural/publicar', {
                disciplineClass: parseInt(data.get('disciplineClass'), 10),
                alsoTo,
                text,
                type: state.type,
                pinned: data.get('pinned') === 'on'
            });
            resetForm();
            toast(alsoTo.length ? `Aviso publicado em ${alsoTo.length + 1} turmas` : 'Aviso publicado');
            await load();
        } catch (e) {
            const where = e.disciplineClass && config.classes.find((c) => c.id === e.disciplineClass);
            const message = errors[e.message] || 'Não foi possível publicar.';
            toast(e.message === 'limite-fixados' && where ? `${labelOf(where)}: ${message} Nada foi publicado.` : message, 'error');
        } finally {
            state.busy = false;
            $('[data-bd-submit]').disabled = false;
        }
    });

})();
