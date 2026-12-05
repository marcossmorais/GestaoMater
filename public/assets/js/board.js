// Mater — Mural do professor: um feed com os avisos das turmas e a caixa de nova publicação no topo
(function () {

    const config = window.MATER_BOARD || { classes: [] };
    const root = document.getElementById('board');
    if (!root) return;

    const $ = (sel) => root.querySelector(sel);
    const form = $('[data-bd-form]');
    const postsBox = $('[data-bd-posts]');
    if (!form || !postsBox) return;

    const MAX_PINNED = 3;
    const dateField = $('[data-bd-date]');
    const dateInput = dateField.querySelector('input');
    const dateLabel = dateField.querySelector('[data-bd-date-label]');
    const PHOTOS = '/assets/img/teacherProfilePhotos/';
    const state = { filter: 0, posts: [], general: [], type: 'aviso', busy: false, loading: 0 };

    const errors = {
        'sem-permissao': 'Você não tem permissão para isso nesta turma.',
        'texto-invalido': 'Escreva o aviso (até 2000 caracteres).',
        'limite-fixados': 'A turma já tem 3 avisos fixados. Desafixe um antes.',
        'turmas-demais': 'Escolha no máximo 30 turmas.',
        'nao-autenticado': 'Sua sessão expirou. Entre novamente.',
        'data-invalida': 'Data inválida. Escolha no calendário.'
    };

    function escapeHtml(text) {
        return String(text).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function toast(message, type) {
        if (typeof tools !== 'undefined' && typeof tools.showToast === 'function') {
            tools.showToast(message, type === 'error' ? 'bg-danger' : 'bg-success');
        }
    }

    function busy(button, on) {
        if (typeof tools !== 'undefined' && typeof tools.busy === 'function') tools.busy(button, on);
        else button.disabled = on;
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

    // ---------- turmas: uma entrada por turma (Fund. 1 tem várias disciplinas na mesma turma)
    const classes = [];
    config.classes.forEach((c) => {
        if (!classes.some((k) => k.classId === c.classId)) classes.push({ classId: c.classId, label: c.label, course: c.course, shift: c.shift, students: c.students });
    });
    classes.sort((a, b) => a.label.localeCompare(b.label, 'pt-BR', { numeric: true }));
    const classById = (id) => classes.find((c) => c.classId === id);
    // só publica onde tem disciplina sua
    const postable = classes.filter((k) => config.classes.some((c) => c.classId === k.classId && c.own));

    const classSelect = $('[data-bd-class]');
    const disciplineSelect = $('[data-bd-discipline]');
    const alsoBox = $('[data-bd-also]');
    const labelOf = (c) => `${c.label} · ${c.discipline}`;

    if (!postable.length) form.hidden = true;
    classSelect.innerHTML = postable.map((k) => `<option value="${k.classId}">${escapeHtml(`${k.label} · ${k.course} · ${k.shift}`)}</option>`).join('');

    function composerClass() { return parseInt(classSelect.value, 10) || 0; }

    function renderDisciplines() {
        const list = config.classes.filter((c) => c.classId === composerClass());
        const own = list.filter((c) => c.own);
        const options = own.length ? own : list;
        disciplineSelect.innerHTML = options.map((c) => `<option value="${c.id}">${escapeHtml(c.discipline)}</option>`).join('');
        $('[data-bd-discipline-field]').hidden = options.length < 2;
    }

    // ---------- outras turmas do professor (só as que ele edita)
    function chip(button, active) {
        button.classList.toggle('is-active', active);
        button.setAttribute('aria-pressed', String(active));
        button.querySelector('i').className = `fas ${active ? 'fa-check-square' : 'fa-square'}`;
    }

    function renderAlso() {
        const others = config.classes.filter((c) => c.own && c.classId !== composerClass());
        $('[data-bd-also-field]').hidden = !others.length;
        $('[data-bd-also-all]').hidden = others.length < 2;
        alsoBox.innerHTML = others.map((c) => `<button type="button" class="m-att-subject" data-dc="${c.id}" aria-pressed="false"><i class="fas fa-square"></i>${escapeHtml(labelOf(c))}</button>`).join('');
    }

    const alsoSelected = () => Array.from(alsoBox.querySelectorAll('[data-dc][aria-pressed="true"]')).map((b) => parseInt(b.dataset.dc, 10));

    function submitLabel() {
        const n = alsoSelected().length;
        return `<i class="fas fa-paper-plane mr-2"></i>${n ? `Publicar em ${n + 1} turmas` : 'Publicar'}`;
    }

    function updateSubmit() {
        const button = $('[data-bd-submit]');
        if (!button.classList.contains('is-saved')) button.innerHTML = submitLabel();
    }

    function updatePinned() {
        const pinned = state.posts.filter((p) => p.pinned && (p.classId || state.filter) === composerClass()).length;
        $('[data-bd-pinned-count]').textContent = `(${pinned}/${MAX_PINNED})`;
    }

    function selectType(type) {
        state.type = type;
        root.querySelectorAll('[data-board-types] [data-type]').forEach((b) => {
            b.classList.toggle('is-active', b.dataset.type === type);
            b.setAttribute('aria-pressed', b.dataset.type === type);
        });
        // avaliação e evento podem ter data (quadradinho de calendário no card)
        const withDate = type === 'prova' || type === 'evento';
        dateField.hidden = !withDate;
        dateLabel.textContent = type === 'evento' ? 'Data do evento' : 'Data da avaliação';
        if (!withDate) dateInput.value = '';
    }

    function setComposerClass(classId) {
        if (!postable.some((k) => k.classId === classId)) return;
        classSelect.value = String(classId);
        renderDisciplines();
        renderAlso();
        updateSubmit();
        updatePinned();
    }

    function resetForm() {
        const keep = composerClass();
        form.reset();
        selectType('aviso');
        if (keep) classSelect.value = String(keep);
        alsoBox.querySelectorAll('[data-dc]').forEach((b) => chip(b, false));
        form.classList.remove('is-open');
        updateSubmit();
    }

    classSelect.addEventListener('change', () => setComposerClass(composerClass()));

    // a caixa abre (tipo, outras turmas) ao escrever
    const text = form.querySelector('[name="text"]');
    text.addEventListener('focus', () => form.classList.add('is-open'));
    text.addEventListener('input', () => {
        form.classList.add('is-open');
        text.style.height = 'auto';
        text.style.height = `${Math.min(text.scrollHeight, 320)}px`;
    });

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

    // ---------- filtro do feed: todas as turmas ou uma
    const filterBox = $('[data-bd-filter]');
    filterBox.innerHTML = [`<button type="button" class="is-active" data-filter="0">Todas</button>`]
        .concat(classes.map((k) => `<button type="button" data-filter="${k.classId}">${escapeHtml(k.label)}</button>`)).join('');
    filterBox.hidden = classes.length < 2;

    filterBox.addEventListener('click', (event) => {
        const button = event.target.closest('[data-filter]');
        if (!button) return;
        state.filter = parseInt(button.dataset.filter, 10);
        filterBox.querySelectorAll('[data-filter]').forEach((b) => b.classList.toggle('is-active', b === button));
        // escolher uma turma no feed já deixa a caixa de publicação nela (se ainda não começou a escrever)
        if (state.filter && !text.value.trim()) setComposerClass(state.filter);
        load();
    });

    // ---------- feed
    function skeleton() {
        return Array.from({ length: 3 }, () => '<div class="card m-board-post m-feed-skel" aria-hidden="true"><span></span><span></span><span></span></div>').join('');
    }

    async function load() {
        const ticket = ++state.loading;
        postsBox.innerHTML = skeleton();
        postsBox.setAttribute('aria-busy', 'true');
        try {
            const data = await api(`/portal-docente/mural/avisos${state.filter ? `?turma=${state.filter}` : ''}`);
            if (ticket !== state.loading) return;
            state.posts = data.posts.map((p) => Object.assign(p, { classId: p.classId || state.filter }));
            state.general = data.general || [];
            render();
        } catch (e) {
            if (ticket !== state.loading) return;
            postsBox.innerHTML = `<div class="card m-panel m-empty">${escapeHtml(errors[e.message] || 'Não foi possível carregar os avisos.')}</div>`;
        } finally {
            if (ticket === state.loading) postsBox.removeAttribute('aria-busy');
        }
    }

    // card no formato de feed: o mesmo HTML de App/Views/components/feedPost.php
    function card(p) {
        const types = config.types || {};
        const type = types[p.type] ? p.type : 'aviso';
        const info = types[type] || { label: 'Aviso', icon: 'fa-bullhorn' };
        const withBlock = type === 'prova' || type === 'evento';
        const details = (p.details || []).slice();
        if (withBlock && p.eventDate) details.splice(1, 0, ['Data', p.eventDate.long]);
        const avatar = p.photo
            ? `<img class="m-post-avatar" src="${escapeHtml(p.photo)}" alt="" loading="lazy" onerror="this.onerror=null;this.src='${PHOTOS}foto-vazia.jpg'">`
            : '<span class="m-post-avatar is-school" aria-hidden="true"><i class="fas fa-school"></i></span>';
        const cal = p.eventDate
            ? `<div class="m-post-cal" aria-hidden="true"><span>${escapeHtml(p.eventDate.weekday)}</span><b>${p.eventDate.day}</b><small>${escapeHtml(p.eventDate.month)}</small></div>`
            : `<div class="m-post-cal is-empty" aria-hidden="true"><i class="fas ${info.icon}"></i></div>`;
        return `
            <article class="card m-post is-type-${type}${p.pinned ? ' is-pinned' : ''}" ${p.attrs || ''}>
                <header class="m-post-head">
                    ${avatar}
                    <div class="m-post-who">
                        <p class="m-post-line"><strong>${escapeHtml(p.author)}</strong>${p.to ? `<i class="fas fa-caret-right m-post-arrow" aria-label="para"></i><span class="m-post-to">${escapeHtml(p.to)}</span>` : ''}</p>
                        <p class="m-post-meta">
                            <time title="${escapeHtml(p.postedAt || '')}">${escapeHtml(p.postedWhen || p.postedAt || '')}</time>
                            <span class="m-board-tag"><i class="fas ${info.icon}" aria-hidden="true"></i>${escapeHtml(info.label)}</span>
                            ${(p.badges || []).map((b) => `<span class="m-post-badge"><i class="fas ${b.icon}" aria-hidden="true"></i>${escapeHtml(b.label)}</span>`).join('')}
                        </p>
                    </div>
                    ${p.pinned ? '<span class="m-post-pin" title="Fixado no topo"><i class="fas fa-thumbtack" aria-hidden="true"></i><span>Fixado</span></span>' : ''}
                </header>
                <div class="m-post-body">
                    ${withBlock ? `<div class="m-post-event">${cal}<dl>${details.map(([k, v]) => `<dt>${escapeHtml(k)}</dt><dd>${escapeHtml(v)}</dd>`).join('')}</dl></div>` : ''}
                    <p class="m-post-text">${escapeHtml(p.text).replace(/\n/g, '<br>')}</p>
                </div>
                ${p.actions || p.stat ? `<footer class="m-post-foot"><div class="m-post-actions">${p.actions || ''}</div>${p.stat ? `<span class="m-post-stat">${p.stat}</span>` : ''}</footer>` : ''}
            </article>`;
    }

    function postHtml(p) {
        const cls = classById(p.classId);
        const where = p.classLabel || (cls ? cls.label : '');
        return card(Object.assign({}, p, {
            attrs: `data-post="${p.id}"`,
            author: p.teacher,
            photo: PHOTOS + (p.teacherPhoto || 'foto-vazia.jpg'),
            to: [where, p.discipline].filter(Boolean).join(' · '),
            details: [[p.type === 'evento' ? 'Evento de' : 'Avaliação de', p.discipline], ['Turma', where || '—']],
            stat: `<i class="far fa-eye" aria-hidden="true"></i>${p.readTotal} leitura${p.readTotal === 1 ? '' : 's'}`,
            actions: p.canManage ? `
                <button type="button" class="m-post-act" data-pin="${p.pinned ? 0 : 1}"><i class="fas fa-thumbtack" aria-hidden="true"></i>${p.pinned ? 'Desafixar' : 'Fixar'}</button>
                <button type="button" class="m-post-act is-danger" data-delete><i class="fas fa-trash-alt" aria-hidden="true"></i>Excluir</button>` : ''
        }));
    }

    function render() {
        updatePinned();

        // área geral (só com uma turma escolhida): da coordenação, só leitura para o professor
        const general = state.general.length ? `
            <h6 class="m-section-title"><i class="fas fa-school mr-2"></i>Geral da escola</h6>
            ${state.general.map((p) => card(Object.assign({}, p, {
                author: 'Coordenação',
                photo: null,
                to: 'Avisos da escola',
                badges: p.audience === 'responsaveis' ? [{ icon: 'fa-users', label: 'Para a família' }] : [],
                details: [['Organização', 'Coordenação'], ['Para', p.audience === 'responsaveis' ? 'Famílias da turma' : 'Alunos da turma']]
            }))).join('')}
            <h6 class="m-section-title"><i class="fas fa-thumbtack mr-2"></i>Da turma</h6>` : '';

        if (!state.posts.length) {
            postsBox.innerHTML = `${general}<div class="card m-panel m-empty">${state.filter ? 'Nenhum aviso publicado nesta turma.' : 'Nenhum aviso nas suas turmas ainda. Escreva o primeiro aí em cima.'}</div>`;
            return;
        }

        postsBox.innerHTML = general + state.posts.map(postHtml).join('');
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
        busy(pin || del, true);
        try {
            if (pin) await api('/portal-docente/mural/fixar', { id, pinned: pin.dataset.pin === '1' });
            if (del) await api('/portal-docente/mural/excluir', { id });
            toast(del ? 'Aviso excluído' : (pin.dataset.pin === '1' ? 'Aviso fixado' : 'Aviso desafixado'));
            await load();
        } catch (e) {
            busy(pin || del, false);
            toast(errors[e.message] || 'Não foi possível concluir.', 'error');
        } finally {
            state.busy = false;
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (state.busy) return;

        const data = new FormData(form);
        const message = (data.get('text') || '').trim();
        if (!message) {
            text.focus();
            toast(errors['texto-invalido'], 'error');
            return;
        }

        const submit = $('[data-bd-submit]');
        state.busy = true;
        busy(submit, true);
        try {
            const alsoTo = alsoSelected();
            await api('/portal-docente/mural/publicar', {
                disciplineClass: parseInt(data.get('disciplineClass'), 10),
                alsoTo,
                text: message,
                type: state.type,
                eventDate: dateInput.value || '',
                pinned: data.get('pinned') === 'on'
            });
            busy(submit, false);
            resetForm();
            text.style.height = '';
            toast(alsoTo.length ? `Aviso publicado em ${alsoTo.length + 1} turmas` : 'Aviso publicado');
            if (typeof tools !== 'undefined' && tools.flashSaved) tools.flashSaved(submit, 'Publicado');
            await load();
        } catch (e) {
            busy(submit, false);
            const where = e.disciplineClass && config.classes.find((c) => c.id === e.disciplineClass);
            const fail = errors[e.message] || 'Não foi possível publicar.';
            toast(e.message === 'limite-fixados' && where ? `${labelOf(where)}: ${fail} Nada foi publicado.` : fail, 'error');
        } finally {
            state.busy = false;
        }
    });

    // Início: turma pedida na URL (?turma=ID) já filtrada; senão, o feed de todas
    const preselect = parseInt(new URLSearchParams(window.location.search).get('turma') || '', 10);
    if (postable.length) setComposerClass(postable[0].classId);
    if (preselect && classById(preselect)) {
        filterBox.querySelector(`[data-filter="${preselect}"]`).click();
    } else {
        load();
    }

})();
