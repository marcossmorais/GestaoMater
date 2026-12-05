// Mater — Calendário do diário: o que foi dado em cada dia, por mês ou semana, e o planejamento das próximas aulas
(function () {

    const diary = window.MATER_DIARY;
    const config = window.MATER_LESSONS || {};
    const root = document.getElementById('lessons');
    const box = root && root.querySelector('[data-cal]');
    if (!diary || !box) return;

    const $ = (sel) => root.querySelector(sel);
    const { escapeHtml, toast, chip } = diary;

    const months = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
    const weekdays = ['Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado', 'Domingo'];
    const eventTypes = { feriado: 'Feriado', recesso: 'Recesso', prova: 'Avaliação', reuniao: 'Reunião', evento: 'Evento', outro: 'Evento' };

    const errors = {
        'sem-permissao': 'Você não tem permissão nesta turma/disciplina.',
        'data-invalida': 'Escolha uma data válida.',
        'titulo-obrigatorio': 'Dê um título para o plano.',
        'quantidade-invalida': 'A quantidade de aulas vai de 1 a 10.',
        'codigo-bncc-invalido': 'Código BNCC inválido. Ex.: EF05MA01 ou EM13LGG101.',
        'texto-muito-longo': 'Texto longo demais.',
        'atividade-invalida': 'Atividade inválida.',
        'plano-no-meio': 'Este plano está no meio da sequência: exclua antes os planos dos dias seguintes.',
        'registro-no-meio': 'Os dias seguintes já foram registrados: este dia não pode ficar sem registro no meio da sequência.',
        'plano-ja-registrado': 'A aula deste plano já foi registrada; edite o plano em vez de excluir.',
        'motivo-obrigatorio': 'Informe o motivo (até 255 caracteres).',
        'dia-ja-planejado': 'Este dia já tem plano ou aula registrada.',
        'dia-ja-marcado': 'Este dia já está marcado como sem aula.',
        'data-fora-do-periodo': 'A data está fora do ano letivo.',
        'materias-obrigatorias': 'Marque pelo menos uma matéria do dia.',
        'materias-repetidas': 'Uma matéria apareceu duas vezes. Recarregue a página.',
        'bncc-de-outra-materia': 'A habilidade BNCC é de outra matéria ou de outro ano. Escolha uma desta matéria, do ano da turma.',
        'nao-autenticado': 'Sua sessão expirou. Entre novamente.',
        'falha-ao-salvar': 'Não foi possível salvar. Tente de novo.'
    };

    // erro do servidor com o dia que falta (planejamento-fora-de-ordem)
    function errorText(e) {
        if (e.message === 'planejamento-fora-de-ordem' && e.pending) return `Planeje antes o dia ${short(e.pending)}: o planejamento vai dia a dia, na ordem.`;
        const text = errors[e.message] || errors['falha-ao-salvar'];
        const subject = e.subject && classOf(e.subject);
        return subject ? `${subject.discipline}: ${text}` : text;
    }

    async function post(url, body) {
        const response = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(body)
        });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) throw Object.assign(new Error(result.error || 'falha-ao-salvar'), { pending: result.pending, subject: result.subject });
        return result;
    }

    const linked = (() => {
        const value = new URLSearchParams(window.location.search).get('data') || '';
        return /^\d{4}-\d{2}-\d{2}$/.test(value) ? value : null;
    })();

    const storedView = (() => { try { return localStorage.getItem('mater-diario-visao'); } catch (e) { return null; } })();

    const state = {
        view: storedView === 'week' ? 'week' : 'month',
        anchor: parse(linked || config.today),
        selected: linked || config.today,
        filter: 0,
        data: { lessons: [], plans: [], exams: [], events: [], slots: [], noClass: [], sequence: { enabled: false, units: [] }, days: {} },
        request: 0
    };

    // ---------- Datas (sempre ao meio-dia, para o horário de verão não trocar o dia)
    function parse(iso) { return new Date(`${iso}T12:00:00`); }
    function iso(date) {
        return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
    }
    function addDays(date, days) {
        const copy = new Date(date);
        copy.setDate(copy.getDate() + days);
        return copy;
    }
    function monday(date) { return addDays(date, -((date.getDay() + 6) % 7)); }
    function weekday(date) { return ((date.getDay() + 6) % 7) + 1; }
    function short(isoDate) { return isoDate.split('-').reverse().slice(0, 2).join('/'); }

    function range() {
        if (state.view === 'week') {
            const start = monday(state.anchor);
            return { start, end: addDays(start, 6) };
        }
        const first = new Date(state.anchor.getFullYear(), state.anchor.getMonth(), 1, 12);
        const last = new Date(state.anchor.getFullYear(), state.anchor.getMonth() + 1, 0, 12);
        return { start: monday(first), end: addDays(monday(last), 6) };
    }

    // ---------- Dados
    function classOf(id) { return config.classes.find((c) => c.id === id); }
    function classLabel(id) {
        const c = classOf(id);
        return c ? `${c.label} · ${c.discipline}` : '';
    }

    const visible = (item) => !state.filter || item.dc === state.filter;

    // ---------- Sequência: o professor planeja e registra dia a dia, na ordem
    const locked = () => state.data.sequence && state.data.sequence.enabled;
    const unitOf = (dc) => (state.data.sequence.units || []).find((u) => u.dcs.includes(dc));
    // Fund. 1: o titular planeja o dia da turma (todas as matérias dele num plano só)
    const homeroomOf = (dc) => (state.data.sequence.units || []).find((u) => u.homeroom && u.dcs.includes(dc));
    function noClassOf(dc, date) {
        const unit = unitOf(dc);
        return state.data.noClass.find((n) => n.date === date && (n.dc === dc || (n.dc === null && unit && unit.homeroom && n.classId === unit.classId)));
    }
    // dia que precisa ser planejado antes de `date`, ou null
    function planBlocker(dc, date) {
        const unit = locked() && unitOf(dc);
        return unit && unit.nextPlan && date >= unit.start && date > unit.nextPlan ? unit.nextPlan : null;
    }
    function recordBlocker(dc, date) {
        const unit = locked() && unitOf(dc);
        return unit && unit.nextRecord && date >= unit.start && date > unit.nextRecord ? unit.nextRecord : null;
    }
    // aula sem plano não se registra (com a trava ligada ou não); antes do início da sequência o registro é livre
    function needsPlan(dc, date) {
        const unit = unitOf(dc);
        return Boolean(unit && date >= unit.start);
    }
    function unitLabel(unit) {
        const c = classOf(unit.dcs[0]) || {};
        return unit.homeroom ? `${c.label || ''} · dia da turma` : `${c.label || ''} · ${c.discipline || ''}`;
    }

    function dayItems(date) {
        const d = state.data;
        const lessons = d.lessons.filter((l) => l.date === date && visible(l));
        const plans = d.plans.filter((p) => p.date === date && visible(p));
        const exams = d.exams.filter((e) => e.date === date && visible(e));
        const events = d.events.filter((e) => e.start <= date && e.finish >= date);
        const slots = d.slots.filter((s) => s.weekday === weekday(parse(date)) && visible(s));
        return { lessons, plans, exams, events, slots };
    }

    async function load() {
        const { start, end } = range();
        const request = ++state.request;
        try {
            const response = await fetch(`/portal-docente/diario/calendario?inicio=${iso(start)}&fim=${iso(end)}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await response.json();
            if (request !== state.request) return;
            if (!response.ok) throw new Error(data.error);
            state.data = data;
        } catch (e) {
            if (request !== state.request) return;
            $('[data-cal-grid]').innerHTML = '<div class="m-empty">Não foi possível carregar o calendário. Recarregue a página.</div>';
            return;
        }
        render();
    }

    // ---------- Desenho
    const kinds = {
        lesson: ['fa-check', 'Aula dada'],
        plan: ['fa-pen', 'Planejada'],
        late: ['fa-exclamation', 'Sem registro'],
        open: ['fa-plus', 'Sem plano'],
        exam: ['fa-file-alt', 'Avaliação'],
        event: ['fa-flag', 'Evento da escola']
    };

    function pill(kind, text, title, extra) {
        return `<span class="m-cal-pill is-${kind}${extra ? ` ${extra}` : ''}" title="${escapeHtml(title || text)}"><i class="fas ${kinds[kind][0]}" aria-hidden="true"></i><span>${escapeHtml(text)}</span></span>`;
    }

    function openSlots(date, items) {
        if (date < config.today) return 0;
        return items.slots.filter((s) => !items.lessons.some((l) => l.dc === s.dc) && !items.plans.some((p) => p.dc === s.dc) && !noClassOf(s.dc, date)).length;
    }

    function dayPills(date) {
        const items = dayItems(date);
        const pills = [];
        const label = (dc) => (classOf(dc) || {}).label || '';
        items.events.forEach((e) => pills.push(pill('event', e.title, `${eventTypes[e.type] || 'Evento'}: ${e.title}`, `is-ev-${String(e.type).replace(/\W/g, '')}`)));
        items.exams.forEach((e) => pills.push(pill('exam', `${label(e.dc)}: ${e.description}`, `${classLabel(e.dc)}: ${e.description}`)));
        items.lessons.forEach((l) => {
            const plan = items.plans.find((p) => p.dc === l.dc && p.given);
            pills.push(pill('lesson', `${label(l.dc)}: ${plan ? plan.title : (classOf(l.dc) || {}).discipline || ''}`, `Aula dada: ${classLabel(l.dc)}${plan ? ` · ${plan.title}` : ''}`));
        });
        items.plans.filter((p) => !p.given).forEach((p) => pills.push(pill(date < config.today ? 'late' : 'plan', `${label(p.dc)}: ${p.title}`, `${date < config.today ? 'Planejada, sem registro' : 'Planejada'}: ${classLabel(p.dc)} · ${p.title}`)));
        const open = openSlots(date, items);
        if (open) pills.push(pill('open', `${open} aula${open > 1 ? 's' : ''} sem plano`));
        return { pills, items };
    }

    // legenda no padrão do Cronograma: cor do dia (bolinha) e, ao lado, o total de cada tipo de registro no período
    const dayKinds = {
        feriado: 'Feriado', recesso: 'Recesso', inicio: 'Início e fim do ano letivo', avaliacao: 'Avaliação',
        evento: 'Evento', fimdesemana: 'Sábado e domingo', letivo: 'Dia letivo', fora: 'Fora do ano letivo'
    };
    function renderLegend(counts) {
        $('[data-cal-legend]').innerHTML = `
            <div class="m-cal-legend-row">${Object.keys(dayKinds).map((k) => `<span><i class="is-day-${k}"></i>${dayKinds[k]}</span>`).join('')}</div>
            <div class="m-cal-legend-row is-records">${Object.keys(kinds).filter((k) => k !== 'event').map((kind) => `
                <span><i class="is-${kind}"></i>${kind === 'exam' ? 'Suas avaliações' : kinds[kind][1]}<b>${counts[kind] || 0}</b></span>`).join('')}</div>`;
    }

    function dayKind(date) {
        const kind = (state.data.days || {})[date];
        return kind && dayKinds[kind] !== undefined || kind === 'fim' ? ` is-day-${kind}` : '';
    }

    function countPills(date, counts) {
        dayPills(date).pills.forEach((p) => {
            const kind = p.match(/is-(\w+)/)[1];
            const match = kind === 'open' ? parseInt(p.match(/<span>(\d+)/)[1], 10) : 1;
            counts[kind] = (counts[kind] || 0) + match;
        });
    }

    function dayNumber(date, cell) {
        const today = date === config.today;
        return `<span class="m-cal-num${today ? ' is-today' : ''}" ${today ? 'aria-current="date"' : ''}>${cell.getDate()}</span>`;
    }

    function renderMonth() {
        const { start, end } = range();
        const month = state.anchor.getMonth();
        const cells = [];
        const counts = {};
        for (let day = start; day <= end; day = addDays(day, 1)) {
            const date = iso(day);
            const { pills } = dayPills(date);
            if (day.getMonth() === month) countPills(date, counts);
            cells.push(`
                <button type="button" class="m-cal-day${day.getMonth() !== month ? ' is-out' : dayKind(date)}${date === state.selected ? ' is-selected' : ''}" data-cal-date="${date}" aria-label="${weekdays[weekday(day) - 1]}, ${short(date)}${pills.length ? `: ${pills.length} registro${pills.length > 1 ? 's' : ''}` : ''}">
                    ${dayNumber(date, day)}
                    <span class="m-cal-pills">${pills.join('')}</span>
                    <span class="m-cal-dots" aria-hidden="true">${pills.slice(0, 6).map((p) => `<i class="${p.match(/is-\w+/)[0]}"></i>`).join('')}</span>
                </button>`);
        }
        renderLegend(counts);
        return `
            <div class="m-cal-weekdays" aria-hidden="true">${weekdays.map((w) => `<span>${w.slice(0, 3)}</span>`).join('')}</div>
            <div class="m-cal-month">${cells.join('')}</div>`;
    }

    function renderWeek() {
        const { start } = range();
        const columns = [];
        const counts = {};
        for (let i = 0; i < 7; i++) {
            const day = addDays(start, i);
            const date = iso(day);
            const items = dayItems(date);
            countPills(date, counts);
            const rows = items.slots.map((s) => {
                const lesson = items.lessons.some((l) => l.dc === s.dc);
                const plan = items.plans.find((p) => p.dc === s.dc && !p.given);
                const state_ = lesson ? 'lesson' : plan ? (date < config.today ? 'late' : 'plan') : 'open';
                const given = items.plans.find((p) => p.dc === s.dc && p.given);
                const theme = plan || given;
                return `<span class="m-cal-slot is-${state_}"><b>${s.start}</b> ${escapeHtml(classLabel(s.dc))}${theme ? `<small>${escapeHtml(theme.title)}</small>` : ''}</span>`;
            });
            // aula dada ou planejada fora do horário fixo (reposição, troca) também aparece
            items.lessons.filter((l) => !items.slots.some((s) => s.dc === l.dc)).forEach((l) => rows.push(`<span class="m-cal-slot is-lesson">${escapeHtml(classLabel(l.dc))}</span>`));
            items.plans.filter((p) => !p.given && !items.slots.some((s) => s.dc === p.dc)).forEach((p) => rows.push(`<span class="m-cal-slot is-${date < config.today ? 'late' : 'plan'}">${escapeHtml(classLabel(p.dc))}<small>${escapeHtml(p.title)}</small></span>`));
            const { pills } = dayPills(date);
            const extras = pills.filter((p) => p.includes('is-event') || p.includes('is-exam')).join('');
            columns.push(`
                <button type="button" class="m-cal-col${dayKind(date)}${date === state.selected ? ' is-selected' : ''}" data-cal-date="${date}">
                    <span class="m-cal-col-head">${weekdays[i].slice(0, 3)} ${dayNumber(date, day)}</span>
                    <span class="m-cal-pills">${extras}${rows.join('') || (extras ? '' : '<small class="m-cal-free">Sem aulas</small>')}</span>
                </button>`);
        }
        renderLegend(counts);
        return `<div class="m-cal-week">${columns.join('')}</div>`;
    }

    function renderTitle() {
        const { start } = range();
        if (state.view === 'month') {
            $('[data-cal-title]').textContent = `${months[state.anchor.getMonth()]} de ${state.anchor.getFullYear()}`;
        } else {
            $('[data-cal-title]').textContent = `Semana de ${short(iso(start))} a ${short(iso(addDays(start, 6)))}`;
        }
    }

    function detail(label, text) {
        return text ? `<div class="m-plan-field"><span class="m-att-label">${label}</span><p>${escapeHtml(text).replace(/\n/g, '<br>')}</p></div>` : '';
    }

    function lessonDetails(l) {
        const exception = l.substitute || l.taught
            ? `<div class="m-lesson-item-exc"><i class="fas fa-exchange-alt mr-1"></i>${escapeHtml([l.substitute ? `Substituto: ${l.substitute}` : '', l.taught ? `Matéria dada: ${l.taught}` : ''].filter(Boolean).join(' · '))}${l.reason ? ` — ${escapeHtml(l.reason)}` : ''}</div>`
            : '';
        return `
            ${l.bnccCode || l.bnccSkill ? `<p><span class="m-lesson-code-tag">${escapeHtml(l.bnccCode || 'BNCC')}</span> ${escapeHtml(l.bnccSkill || '')}</p>` : ''}
            ${l.activities.length ? `<div class="m-lesson-tags">${l.activities.map((a) => `<span>${escapeHtml(a)}</span>`).join('')}</div>` : ''}
            ${l.notes ? `<p class="m-lesson-notes">${escapeHtml(l.notes)}</p>` : ''}
            ${exception}`;
    }

    function planDetails(p, homeroom) {
        const activities = p.activities.map((a) => config.activities[a] || a);
        return `
            ${p.bnccCode || p.bnccSkill ? `<p><span class="m-lesson-code-tag">${escapeHtml(p.bnccCode || 'BNCC')}</span> ${escapeHtml(p.bnccSkill || '')}</p>` : ''}
            ${detail('Objetivos', p.objectives)}
            ${detail('Passo a passo', p.development)}
            ${activities.length ? `<div class="m-lesson-tags">${activities.map((a) => `<span>${escapeHtml(a)}</span>`).join('')}</div>` : ''}
            ${detail('Recursos', p.resources)}
            ${detail('Como avaliar', p.assessment)}
            ${detail('Tarefa de casa', p.homework)}
            ${homeroom ? '' : `<div class="m-plan-actions">
                <button type="button" class="btn btn-light" data-cal-action="plan-edit" data-id="${p.id}"><i class="fas fa-pen mr-2"></i>Editar</button>
                <button type="button" class="btn btn-light" data-cal-action="plan-copy" data-id="${p.id}"><i class="fas fa-copy mr-2"></i>Copiar para outra turma ou data</button>
                <button type="button" class="btn btn-light" data-cal-action="plan-delete" data-id="${p.id}"><i class="fas fa-trash mr-2"></i>Excluir</button>
            </div>`}`;
    }

    // Uma linha por aula do dia: juntas a aula do horário, o plano e o registro
    function dayEntries(date, items) {
        const plans = items.plans.slice();
        const lessons = items.lessons.slice();
        const take = (list, dc) => {
            const i = list.findIndex((x) => x.dc === dc);
            return i < 0 ? null : list.splice(i, 1)[0];
        };
        const entries = items.slots.map((s) => ({ dc: s.dc, slot: s, plan: take(plans, s.dc), lesson: take(lessons, s.dc) }));
        // reposição ou troca: aula ou plano fora do horário fixo
        lessons.forEach((l) => entries.push({ dc: l.dc, slot: null, plan: take(plans, l.dc), lesson: l }));
        plans.forEach((p) => entries.push({ dc: p.dc, slot: null, plan: p, lesson: null }));
        // matérias do titular do Fund. 1 aparecem no cartão do dia da turma
        return entries.filter((e) => !homeroomOf(e.dc));
    }

    // Fund. 1: um cartão por turma do titular, com o plano do dia (todas as matérias) e o atalho do diário do dia
    function homeroomUnits(date, items) {
        const wd = weekday(parse(date));
        return (state.data.sequence.units || []).filter((u) => u.homeroom && (!state.filter || u.dcs.includes(state.filter))
            && (wd <= 5 || items.plans.some((p) => u.dcs.includes(p.dc))));
    }

    function homeroomCard(unit, date, items) {
        const c = classOf(unit.dcs[0]) || {};
        const plans = items.plans.filter((p) => unit.dcs.includes(p.dc));
        const noClass = !plans.length ? noClassOf(unit.dcs[0], date) : null;
        const status = noClass ? 'noclass' : plans.length ? 'plan' : date < config.today ? 'missing' : 'open';
        const label = { noclass: 'Sem aula', plan: 'Dia planejado', missing: 'Sem plano', open: 'Sem plano' }[status];
        const waitPlan = !plans.length && !noClass ? planBlocker(unit.dcs[0], date) : null;

        const actions = [];
        if (plans.length) {
            if (date <= config.today) actions.push(`<a class="btn btn-primary" href="/portal-docente/turma?id=${unit.classId}&ver=diario&data=${date}"><i class="fas fa-book-open mr-2"></i>Diário do dia</a>`);
            actions.push(`<button type="button" class="btn btn-light" data-cal-action="day-plan" data-class="${unit.classId}"><i class="fas fa-pen mr-2"></i>Editar o plano do dia</button>`);
        } else if (noClass) {
            actions.push(`<button type="button" class="btn btn-light" data-cal-action="noclass-undo" data-id="${noClass.id}"><i class="fas fa-undo mr-2"></i>Desfazer "sem aula"</button>`);
        } else if (!waitPlan) {
            actions.push(`<button type="button" class="btn btn-primary" data-cal-action="day-plan" data-class="${unit.classId}"><i class="fas fa-pen mr-2"></i>Planejar o dia</button>`);
            actions.push(`<button type="button" class="btn btn-light" data-cal-action="noclass" data-dc="${unit.dcs[0]}"><i class="fas fa-ban mr-2"></i>Sem aula neste dia</button>`);
        }

        const list = plans.map((p) => `
            <li>
                <b>${escapeHtml((classOf(p.dc) || {}).discipline || '')}</b> ${escapeHtml(p.title)} ${reviewTag(p)}
                ${p.review === 'pendencia' && p.reviewNote ? `<p class="m-cal-review-note"><i class="fas fa-exclamation-triangle mr-1" aria-hidden="true"></i>Coordenação: ${escapeHtml(p.reviewNote)} <small>(edite o plano do dia para corrigir)</small></p>` : ''}
                <details class="m-cal-more-info"><summary>Ver plano</summary>${planDetails(p, true)}</details>
            </li>`).join('');

        return `
            <li class="m-cal-entry is-${status === 'plan' ? 'plan' : status}">
                <div class="m-cal-entry-time"><span>Dia da turma</span></div>
                <div class="m-cal-entry-body">
                    <div class="m-cal-entry-head">
                        <span class="m-att-class-badge m-badge-sm">${escapeHtml(c.label || '')}</span>
                        <strong>Fund. 1 · plano do dia</strong>
                        <span class="m-cal-status"><i class="fas ${statuses[status === 'plan' ? 'plan' : status][1]}" aria-hidden="true"></i>${label}</span>
                    </div>
                    ${list ? `<ul class="m-cal-day-plans">${list}</ul>` : ''}
                    ${noClass ? `<p class="m-cal-entry-theme">${escapeHtml(noClass.reason)}</p>` : ''}
                    ${waitPlan ? `<p class="m-cal-wait"><i class="fas fa-lock mr-1" aria-hidden="true"></i>Planeje antes o dia ${short(waitPlan)}.
                        <button type="button" class="btn btn-light btn-sm" data-cal-goto="${waitPlan}">Ir para ${short(waitPlan)}</button></p>` : ''}
                    ${actions.length ? `<div class="m-plan-actions">${actions.join('')}</div>` : ''}
                </div>
            </li>`;
    }

    const statuses = {
        noclass: ['Sem aula', 'fa-ban'],
        lesson: ['Aula dada', 'fa-check'],
        plan: ['Planejada', 'fa-pen'],
        late: ['Planejada, falta registrar', 'fa-exclamation'],
        missing: ['Sem registro', 'fa-minus'],
        open: ['Sem plano', 'fa-plus']
    };

    function reviewTag(plan) {
        if (plan.review === 'aprovado') return '<span class="m-cal-review is-aprovado"><i class="fas fa-check-circle" aria-hidden="true"></i>Aprovado</span>';
        if (plan.review === 'pendencia') return '<span class="m-cal-review is-pendencia"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i>Pendência</span>';
        return '';
    }

    function entryCard(entry, date) {
        const c = classOf(entry.dc) || {};
        const { plan, lesson, slot } = entry;
        const past = date < config.today;
        const canRegister = date <= config.today;
        const noClass = !plan && !lesson ? noClassOf(entry.dc, date) : null;
        const status = noClass ? 'noclass' : lesson || (plan && plan.given) ? 'lesson' : plan ? (past ? 'late' : 'plan') : past ? 'missing' : 'open';
        const waitPlan = !plan && !lesson && !noClass ? planBlocker(entry.dc, date) : null;
        const waitRecord = canRegister && !lesson && plan && !plan.given ? recordBlocker(entry.dc, date) : null;

        const actions = [];
        if (!lesson && canRegister && !(plan && plan.given) && !noClass && (plan || !needsPlan(entry.dc, date)) && !waitRecord) {
            actions.push(`<button type="button" class="btn btn-primary" data-cal-action="${plan ? 'lesson-from-plan' : 'lesson-new'}" data-id="${plan ? plan.id : ''}" data-dc="${entry.dc}"><i class="fas fa-check mr-2"></i>Registrar aula</button>`);
        }
        if (waitRecord) actions.push(`<button type="button" class="btn btn-light" data-cal-goto="${waitRecord}"><i class="fas fa-exclamation mr-2"></i>Registre antes ${short(waitRecord)}</button>`);
        if (noClass) actions.push(`<button type="button" class="btn btn-light" data-cal-action="noclass-undo" data-id="${noClass.id}"><i class="fas fa-undo mr-2"></i>Desfazer "sem aula"</button>`);

        const wait = waitPlan ? `
            <p class="m-cal-wait"><i class="fas fa-lock mr-1" aria-hidden="true"></i>Planeje antes o dia ${short(waitPlan)}.
                <button type="button" class="btn btn-light btn-sm" data-cal-goto="${waitPlan}">Ir para ${short(waitPlan)}</button></p>` : '';

        const quick = status === 'open' && !waitPlan ? `
            <form class="m-cal-quick" data-cal-quick data-dc="${entry.dc}" data-lessons="${slot ? slot.count || 1 : 1}">
                <input type="text" class="form-control" maxlength="160" required placeholder="Qual o tema desta aula?" aria-label="Tema da aula de ${escapeHtml(classLabel(entry.dc))}">
                <button type="submit" class="btn btn-primary">Salvar</button>
                <button type="button" class="btn btn-light" data-cal-action="plan-new" data-dc="${entry.dc}">Mais detalhes</button>
            </form>` : '';

        if (status === 'missing' && !waitPlan) actions.push(`<button type="button" class="btn btn-light" data-cal-action="plan-new" data-dc="${entry.dc}">Planejar</button>`);
        if ((status === 'open' || status === 'missing') && !waitPlan) actions.push(`<button type="button" class="btn btn-light" data-cal-action="noclass" data-dc="${entry.dc}"><i class="fas fa-ban mr-2"></i>Sem aula neste dia</button>`);

        return `
            <li class="m-cal-entry is-${status}">
                <div class="m-cal-entry-time">${slot ? `<strong>${slot.start}</strong><span>${slot.finish}</span>` : '<span>Fora do horário</span>'}</div>
                <div class="m-cal-entry-body">
                    <div class="m-cal-entry-head">
                        <span class="m-att-class-badge m-badge-sm">${escapeHtml(c.label || '')}</span>
                        <strong>${escapeHtml(c.discipline || '')}</strong>
                        ${slot && slot.count > 1 ? `<small>${slot.count} aulas seguidas</small>` : ''}
                        <span class="m-cal-status"><i class="fas ${statuses[status][1]}" aria-hidden="true"></i>${statuses[status][0]}</span>
                    </div>
                    ${plan ? `<p class="m-cal-entry-theme">${escapeHtml(plan.title)} ${reviewTag(plan)}</p>` : ''}
                    ${plan && plan.review === 'pendencia' && plan.reviewNote ? `<p class="m-cal-review-note"><i class="fas fa-exclamation-triangle mr-1" aria-hidden="true"></i>Coordenação: ${escapeHtml(plan.reviewNote)} <small>(edite o plano para corrigir)</small></p>` : ''}
                    ${noClass ? `<p class="m-cal-entry-theme">${escapeHtml(noClass.reason)}</p>` : ''}
                    ${wait}${quick}
                    ${actions.length ? `<div class="m-plan-actions">${actions.join('')}</div>` : ''}
                    ${lesson ? `<details class="m-cal-more-info"><summary>Ver o que foi feito</summary>${lessonDetails(lesson)}</details>` : ''}
                    ${plan ? `<details class="m-cal-more-info"><summary>Ver plano completo</summary>${planDetails(plan)}</details>` : ''}
                </div>
            </li>`;
    }

    function renderDay() {
        const date = state.selected;
        const day = parse(date);
        const items = dayItems(date);
        const dayName = date === config.today ? 'Hoje' : weekdays[weekday(day) - 1];
        const entries = dayEntries(date, items);
        const homerooms = homeroomUnits(date, items);
        const cards = homerooms.map((u) => homeroomCard(u, date, items)).join('') + entries.map((entry) => entryCard(entry, date)).join('');
        const total = entries.length + homerooms.length;

        const events = items.events.map((e) => `<li>${pill('event', eventTypes[e.type] || 'Evento')} ${escapeHtml(e.title)}</li>`).join('');
        const exams = items.exams.map((e) => `<li>${pill('exam', 'Avaliação')} ${escapeHtml(classLabel(e.dc))}: ${escapeHtml(e.description)}</li>`).join('');

        $('[data-cal-day]').innerHTML = `
            <div class="m-panel-head">
                <h6>${dayName} · ${short(date)} <small>${entries.length ? `${entries.length} aula${entries.length > 1 ? 's' : ''}` : ''}</small></h6>
                <button type="button" class="btn btn-light" data-cal-action="plan-new"><i class="fas fa-plus mr-2"></i>Planejar outra aula</button>
            </div>
            ${events || exams ? `<ul class="m-cal-notes">${events}${exams}</ul>` : ''}
            ${total ? `<ul class="m-cal-entries">${cards}</ul>` : ''}
            ${!total && !events && !exams ? '<div class="m-empty">Nenhuma aula neste dia.</div>' : ''}`;
    }

    function renderFilter() {
        const filter = $('[data-cal-filter]');
        filter.hidden = config.classes.length < 2;
        filter.innerHTML = [{ id: 0, name: 'Todas' }].concat(config.classes.map((c) => ({ id: c.id, name: `${c.label} · ${c.discipline}` })))
            .map((c) => `<button type="button" class="m-att-subject${c.id === state.filter ? ' is-active' : ''}" data-cal-filter-value="${c.id}">${escapeHtml(c.name)}</button>`).join('');
    }

    function renderSequence() {
        let bar = $('[data-cal-seq]');
        if (!bar) {
            bar = document.createElement('div');
            bar.className = 'm-cal-seq';
            bar.setAttribute('data-cal-seq', '');
            $('[data-cal-legend]').after(bar);
        }
        const units = locked() ? state.data.sequence.units.filter((u) => !state.filter || u.dcs.includes(state.filter)) : [];
        const dayName = (d) => `${weekdays[weekday(parse(d)) - 1].slice(0, 3).toLowerCase()} ${short(d)}`;
        const pending = units.filter((u) => u.nextPlan || u.nextRecord);
        const late = pending.filter((u) => u.nextRecord).length;
        const rows = pending.map((u) => `
            <li>
                <b>${escapeHtml(unitLabel(u))}</b>
                <span class="m-cal-seq-acts">
                    ${u.nextRecord ? `<button type="button" class="m-cal-seq-chip is-late" data-cal-goto="${u.nextRecord}" title="Primeiro dia sem registro"><i class="fas fa-exclamation" aria-hidden="true"></i>Registrar ${dayName(u.nextRecord)}</button>` : ''}
                    ${u.nextPlan ? `<button type="button" class="m-cal-seq-chip is-plan" data-cal-goto="${u.nextPlan}" title="Próximo dia para planejar"><i class="fas fa-pen" aria-hidden="true"></i>Planejar ${dayName(u.nextPlan)}</button>` : ''}
                </span>
            </li>`);
        bar.hidden = !units.length;
        bar.innerHTML = units.length ? `
            <div class="m-cal-seq-head">
                <h6><i class="fas fa-list-ol" aria-hidden="true"></i>Sequência do planejamento</h6>
                ${late ? `<span class="m-pill m-pill-bad">${late} sem registro</span>` : ''}
                <small>Cada dia letivo é planejado e registrado depois do anterior.</small>
            </div>
            ${rows.length ? `<ul>${rows.join('')}</ul>` : '<p class="m-cal-seq-ok"><i class="fas fa-check mr-1" aria-hidden="true"></i>Planejamento e registros em dia.</p>'}` : '';
    }

    function goTo(date) {
        state.selected = date;
        state.anchor = parse(date);
        load();
        $('[data-cal-day]').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function render() {
        renderTitle();
        renderSequence();
        renderFilter();
        box.querySelectorAll('[data-view]').forEach((b) => b.classList.toggle('is-active', b.dataset.view === state.view));
        $('[data-cal-grid]').innerHTML = state.view === 'month' ? renderMonth() : renderWeek();
        renderDay();
    }

    // ---------- Navegação
    function move(step) {
        if (state.view === 'week') {
            state.anchor = addDays(state.anchor, step * 7);
            state.selected = iso(monday(state.anchor));
        } else {
            state.anchor = new Date(state.anchor.getFullYear(), state.anchor.getMonth() + step, 1, 12);
            state.selected = iso(state.anchor);
        }
        load();
    }

    box.addEventListener('click', (event) => {
        const view = event.target.closest('[data-view]');
        if (view) {
            state.view = view.dataset.view;
            state.anchor = parse(state.selected);
            try { localStorage.setItem('mater-diario-visao', state.view); } catch (e) { /* preferência opcional */ }
            return load();
        }

        const jump = event.target.closest('[data-cal-goto]');
        if (jump) return goTo(jump.dataset.calGoto);

        const nav = event.target.closest('[data-cal-move]');
        if (nav) return move(parseInt(nav.dataset.calMove, 10));

        if (event.target.closest('[data-cal-today]')) {
            state.anchor = parse(config.today);
            state.selected = config.today;
            return load();
        }

        const filter = event.target.closest('[data-cal-filter-value]');
        if (filter) {
            state.filter = parseInt(filter.dataset.calFilterValue, 10);
            return render();
        }

        const day = event.target.closest('[data-cal-date]');
        if (day) {
            state.selected = day.dataset.calDate;
            box.querySelectorAll('[data-cal-date]').forEach((b) => b.classList.toggle('is-selected', b.dataset.calDate === state.selected));
            renderDay();
            if (window.innerWidth < 768) $('[data-cal-day]').scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });

    // ---------- Ações do dia
    const planOf = (id) => state.data.plans.find((p) => p.id === id);

    $('[data-cal-day]').addEventListener('click', async (event) => {
        const jump = event.target.closest('[data-cal-goto]');
        if (jump) return goTo(jump.dataset.calGoto);
        const button = event.target.closest('[data-cal-action]');
        if (!button) return;
        const id = parseInt(button.dataset.id || '0', 10);
        const dc = parseInt(button.dataset.dc || '0', 10);

        switch (button.dataset.calAction) {
            case 'lesson-new': return diary.openLesson(dc, state.selected);
            case 'lesson-from-plan': { const plan = planOf(id); return diary.openLesson(plan.dc, plan.date, plan); }
            case 'day-plan': return openDay(parseInt(button.dataset.class, 10), state.selected);
            case 'plan-new': { const unit = homeroomOf(dc || state.filter); return unit ? openDay(unit.classId, state.selected) : openPlan({ dc: dc || state.filter, date: state.selected }); }
            case 'plan-edit': { const plan = planOf(id); const unit = homeroomOf(plan.dc); return unit ? openDay(unit.classId, plan.date) : openPlan(plan); }
            case 'plan-copy': { const plan = planOf(id); return openPlan(Object.assign({}, plan, { id: null, given: false }), true); }
            case 'plan-delete': return removePlan(id);
            case 'noclass': return markNoClass(dc, state.selected);
            case 'noclass-undo': return undoNoClass(id);
        }
    });

    // Tema direto na lista do dia: o jeito mais rápido de planejar
    $('[data-cal-day]').addEventListener('submit', async (event) => {
        const form = event.target.closest('[data-cal-quick]');
        if (!form) return;
        event.preventDefault();

        const input = form.querySelector('input');
        const title = input.value.trim();
        if (!title) return input.focus();

        const button = form.querySelector('[type="submit"]');
        button.disabled = true;
        try {
            const response = await fetch('/portal-docente/planejamento/salvar', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ disciplineClass: parseInt(form.dataset.dc, 10), date: state.selected, title, lessons: parseInt(form.dataset.lessons, 10) || 1, activities: [] })
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw Object.assign(new Error(result.error || 'falha-ao-salvar'), { pending: result.pending });
            toast('Tema salvo');
            load();
        } catch (e) {
            button.disabled = false;
            toast(errorText(e), 'error');
        }
    });

    async function markNoClass(dc, date) {
        const reason = (window.prompt(`Por que não há aula em ${short(date)}? (passeio, evento, etc.)`) || '').trim();
        if (!reason) return;
        try {
            await post('/portal-docente/planejamento/sem-aula', { disciplineClass: dc, date, reason });
            toast('Dia marcado sem aula');
            load();
        } catch (e) {
            toast(errorText(e), 'error');
        }
    }

    async function undoNoClass(id) {
        try {
            await post('/portal-docente/planejamento/sem-aula/excluir', { id });
            toast('Marcação desfeita');
            load();
        } catch (e) {
            toast(errorText(e), 'error');
        }
    }

    async function removePlan(id) {
        if (!window.confirm('Excluir este plano de aula?')) return;
        try {
            const response = await fetch('/portal-docente/planejamento/excluir', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ id })
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(result.error || 'falha-ao-salvar');
            toast('Plano excluído');
            load();
        } catch (e) {
            toast(errorText(e), 'error');
        }
    }

    // ---------- Formulário do plano
    const planForm = $('[data-ls-step="plan"]');
    const field = (name) => planForm.querySelector(`[name="${name}"]`);
    const planState = { id: null, activities: new Set(), saving: false, copying: false };

    const planBncc = diary.bnccWidget(planForm.querySelector('.m-bncc'), {
        disciplineClass: () => parseInt(field('disciplineClass').value, 10),
        code: field('bnccCode'),
        skill: field('bnccSkill'),
        tag: planForm.querySelector('[data-plan-bncc-tag]')
    });

    function openPlan(plan, copying) {
        planState.id = plan.id || null;
        planState.copying = !!copying;
        planState.activities = new Set(plan.activities || []);
        planForm.reset();
        field('disciplineClass').value = plan.dc || (config.classes[0] ? config.classes[0].id : '');
        field('date').value = plan.date;
        if (copying) nextDayFor(field('disciplineClass').value);
        field('title').value = plan.title || '';
        field('lessons').value = plan.lessons || 1;
        ['objectives', 'development', 'resources', 'assessment', 'homework'].forEach((name) => { field(name).value = plan[name] || ''; });
        planBncc.reset(plan.bnccCode, plan.bnccSkill || '');
        planForm.querySelectorAll('[data-plan-activity]').forEach((b) => chip(b, planState.activities.has(b.dataset.planActivity)));
        planForm.querySelector('[data-plan-more]').open = ['bnccCode', 'bnccSkill', 'objectives', 'development', 'resources', 'assessment', 'homework'].some((name) => plan[name]);
        $('[data-plan-title]').textContent = copying ? 'Copiar plano de aula' : plan.id ? 'Editar plano de aula' : 'Planejar aula';
        diary.show('plan');
        (copying ? field('date') : field('title')).focus();
    }

    $('[data-plan-activities]').addEventListener('click', (event) => {
        const button = event.target.closest('[data-plan-activity]');
        if (!button) return;
        const key = button.dataset.planActivity;
        planState.activities.has(key) ? planState.activities.delete(key) : planState.activities.add(key);
        chip(button, planState.activities.has(key));
    });

    function nextDayFor(dc) {
        const unit = locked() && unitOf(parseInt(dc, 10));
        if (unit && unit.nextPlan) field('date').value = unit.nextPlan;
    }

    field('disciplineClass').addEventListener('change', () => { if (planState.copying) nextDayFor(field('disciplineClass').value); });

    $('[data-plan-back]').addEventListener('click', () => diary.show('pick'));

    planForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (planState.saving) return;

        const payload = {
            id: planState.id,
            disciplineClass: parseInt(field('disciplineClass').value, 10),
            date: field('date').value,
            title: field('title').value.trim(),
            lessons: parseInt(field('lessons').value, 10) || 1,
            bnccCode: field('bnccCode').value.trim().toUpperCase(),
            activities: Array.from(planState.activities)
        };
        ['bnccSkill', 'objectives', 'development', 'resources', 'assessment', 'homework'].forEach((name) => { payload[name] = field(name).value.trim(); });

        if (!payload.title) {
            field('title').focus();
            toast(errors['titulo-obrigatorio'], 'error');
            return;
        }

        planState.saving = true;
        const save = $('[data-plan-save]');
        save.disabled = true;
        try {
            const response = await fetch('/portal-docente/planejamento/salvar', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify(payload)
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw Object.assign(new Error(result.error || 'falha-ao-salvar'), { pending: result.pending });
            state.selected = result.date;
            state.anchor = parse(result.date);
            diary.show('pick');
            toast('Plano salvo');
            load();
        } catch (e) {
            toast(errorText(e), 'error');
        } finally {
            planState.saving = false;
            save.disabled = false;
        }
    });

    // ---------- Plano do dia do titular (Fund. 1): matérias do dia marcadas, um tema para cada
    const dayForm = $('[data-ls-step="day"]');
    const dayState = { classId: 0, date: null, dcs: [], checked: new Set(), activities: {}, saving: false };
    const PLAN_TEXT = [['objectives', 'Objetivos', 2000, 'Ao final da aula, o aluno será capaz de…'], ['development', 'Passo a passo', 4000, ''], ['resources', 'Recursos e materiais', 1000, ''], ['assessment', 'Como avaliar', 1000, ''], ['homework', 'Tarefa de casa', 1000, '']];

    function dayBlock(dc, plan) {
        const c = classOf(dc) || {};
        const acts = Object.keys(config.activities).map((key) => `<button type="button" class="m-att-subject" data-day-activity="${key}" aria-pressed="false"><i class="fas fa-square"></i>${escapeHtml(config.activities[key])}</button>`).join('');
        const more = PLAN_TEXT.map(([name, label, max, hint]) => `<label class="m-att-field"><span class="m-att-label">${label}</span><textarea class="form-control" name="${name}" rows="2" maxlength="${max}" placeholder="${escapeHtml(hint)}">${escapeHtml((plan && plan[name]) || '')}</textarea></label>`).join('');
        return `
            <fieldset class="card m-panel m-lesson-form m-day-subject" data-day-block="${dc}">
                <legend class="m-day-legend">${escapeHtml(c.discipline || '')}${plan && plan.review === 'aprovado' ? ' <span class="m-cal-review is-aprovado"><i class="fas fa-check-circle" aria-hidden="true"></i>Aprovado</span>' : ''}</legend>
                ${plan && plan.review === 'pendencia' && plan.reviewNote ? `<p class="m-cal-review-note"><i class="fas fa-exclamation-triangle mr-1" aria-hidden="true"></i>Coordenação: ${escapeHtml(plan.reviewNote)}</p>` : ''}
                <div class="m-lesson-row">
                    <label class="m-att-field m-day-title"><span class="m-att-label">Tema</span>
                        <input type="text" class="form-control" name="title" maxlength="160" value="${escapeHtml((plan && plan.title) || '')}" placeholder="Tema de ${escapeHtml(c.discipline || 'matéria')}"></label>
                    <label class="m-att-field m-day-lessons"><span class="m-att-label">Nº de aulas</span>
                        <input type="number" class="form-control" name="lessons" min="1" max="10" value="${(plan && plan.lessons) || 1}" inputmode="numeric"></label>
                </div>
                <div class="m-att-field m-bncc">
                    <label class="m-att-label">Habilidade BNCC <small>(busque por palavra ou código)</small></label>
                    <input type="search" class="form-control" data-bncc-search placeholder="Ex.: leitura, adição, EF03MA…" autocomplete="off" aria-label="Buscar habilidade BNCC de ${escapeHtml(c.discipline || '')}">
                    <ul class="m-bncc-results" data-bncc-results hidden></ul>
                    <input type="hidden" name="bnccCode">
                </div>
                <label class="m-att-field"><span class="m-att-label">Habilidade trabalhada <span class="m-lesson-code-tag" data-day-bncc-tag hidden></span></span>
                    <textarea class="form-control" name="bnccSkill" rows="2" maxlength="1000"></textarea></label>
                <div class="m-att-field"><span class="m-att-label">O que você vai fazer <small>(marque se quiser)</small></span>
                    <div class="m-att-subjects-list" data-day-activities>${acts}</div></div>
                <details class="m-lesson-exception"><summary><i class="fas fa-list-ul mr-2"></i>Detalhar: objetivos, passo a passo, tarefa</summary>${more}</details>
            </fieldset>`;
    }

    function renderDaySubjects() {
        $('[data-day-subjects]').innerHTML = dayState.dcs.map((dc) => {
            const active = dayState.checked.has(dc);
            return `<button type="button" class="m-att-subject${active ? ' is-active' : ''}" data-day-subject="${dc}" aria-pressed="${active}"><i class="fas ${active ? 'fa-check-square' : 'fa-square'}"></i>${escapeHtml((classOf(dc) || {}).discipline || '')}</button>`;
        }).join('');
        dayForm.querySelectorAll('[data-day-block]').forEach((block) => { block.hidden = !dayState.checked.has(parseInt(block.dataset.dayBlock, 10)); });
        $('[data-day-hint]').textContent = dayState.checked.size ? `${dayState.checked.size} matéria${dayState.checked.size > 1 ? 's' : ''} · todas precisam de tema` : 'Marque as matérias do dia';
    }

    function openDay(classId, date) {
        const unit = (state.data.sequence.units || []).find((u) => u.homeroom && u.classId === classId);
        if (!unit) return;
        const items = dayItems(date);
        const plans = state.data.plans.filter((p) => p.date === date && unit.dcs.includes(p.dc));
        const byDc = {};
        plans.forEach((p) => { if (!byDc[p.dc]) byDc[p.dc] = p; });

        dayState.classId = classId;
        dayState.date = date;
        dayState.dcs = unit.dcs.slice();
        // marcadas: as que já têm plano; senão as do horário do dia; senão todas
        const inSlots = unit.dcs.filter((dc) => items.slots.some((s) => s.dc === dc));
        dayState.checked = new Set(plans.length ? Object.keys(byDc).map(Number) : inSlots.length ? inSlots : unit.dcs);

        const blocks = $('[data-day-blocks]');
        blocks.innerHTML = unit.dcs.map((dc) => dayBlock(dc, byDc[dc])).join('');
        dayState.activities = {};
        unit.dcs.forEach((dc) => {
            const block = blocks.querySelector(`[data-day-block="${dc}"]`);
            const plan = byDc[dc];
            dayState.activities[dc] = new Set(plan ? plan.activities : []);
            block.querySelectorAll('[data-day-activity]').forEach((b) => chip(b, dayState.activities[dc].has(b.dataset.dayActivity)));
            const widget = diary.bnccWidget(block.querySelector('.m-bncc'), {
                disciplineClass: () => dc,
                code: block.querySelector('[name="bnccCode"]'),
                skill: block.querySelector('[name="bnccSkill"]'),
                tag: block.querySelector('[data-day-bncc-tag]')
            });
            widget.reset(plan ? plan.bnccCode : '', plan ? plan.bnccSkill || '' : '');
            if (plan && PLAN_TEXT.some(([name]) => plan[name])) block.querySelector('details').open = true;
        });

        $('[data-day-title]').textContent = `${(classOf(unit.dcs[0]) || {}).label || ''} · plano do dia ${short(date)}`;
        renderDaySubjects();
        diary.show('day');
    }

    dayForm.addEventListener('click', (event) => {
        const subject = event.target.closest('[data-day-subject]');
        if (subject) {
            const dc = parseInt(subject.dataset.daySubject, 10);
            dayState.checked.has(dc) ? dayState.checked.delete(dc) : dayState.checked.add(dc);
            renderDaySubjects();
            const block = dayForm.querySelector(`[data-day-block="${dc}"]`);
            if (dayState.checked.has(dc)) block.querySelector('[name="title"]').focus();
            return;
        }
        const activity = event.target.closest('[data-day-activity]');
        if (activity) {
            const dc = parseInt(activity.closest('[data-day-block]').dataset.dayBlock, 10);
            const key = activity.dataset.dayActivity;
            dayState.activities[dc].has(key) ? dayState.activities[dc].delete(key) : dayState.activities[dc].add(key);
            chip(activity, dayState.activities[dc].has(key));
        }
    });

    $('[data-day-back]').addEventListener('click', () => diary.show('pick'));

    dayForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (dayState.saving) return;
        if (!dayState.checked.size) return toast(errors['materias-obrigatorias'], 'error');

        const subjects = [];
        for (const dc of dayState.dcs.filter((d) => dayState.checked.has(d))) {
            const block = dayForm.querySelector(`[data-day-block="${dc}"]`);
            const value = (name) => block.querySelector(`[name="${name}"]`).value.trim();
            if (!value('title')) {
                block.querySelector('[name="title"]').focus();
                return toast(`Escreva o tema de ${(classOf(dc) || {}).discipline || 'cada matéria marcada'}.`, 'error');
            }
            const subject = { disciplineClass: dc, title: value('title'), lessons: parseInt(value('lessons'), 10) || 1, bnccCode: value('bnccCode').toUpperCase(), bnccSkill: value('bnccSkill'), activities: Array.from(dayState.activities[dc]) };
            PLAN_TEXT.forEach(([name]) => { subject[name] = value(name); });
            subjects.push(subject);
        }

        dayState.saving = true;
        const save = $('[data-day-save]');
        save.disabled = true;
        try {
            const result = await post('/portal-docente/planejamento/dia', { classId: dayState.classId, date: dayState.date, subjects });
            state.selected = result.date;
            state.anchor = parse(result.date);
            diary.show('pick');
            toast('Plano do dia salvo');
            load();
        } catch (e) {
            toast(errorText(e), 'error');
        } finally {
            dayState.saving = false;
            save.disabled = false;
        }
    });

    diary.onLessonSaved = (date) => {
        state.selected = date;
        state.anchor = parse(date);
        load();
    };

    load();

})();
