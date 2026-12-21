// Mater — Gráficos da home do professor (Chart.js, carregado no layout)
(function () {

    const data = window.MATER_HOME;
    if (!data || typeof Chart === 'undefined' || !window.MATER_CHART) return;

    const number = (n) => String(n).replace('.', ',');
    const labels = data.classes.map((c) => c.label);
    let charts = [];
    let activeClass = null;

    // Rosca: ao passar o cursor, o miolo mostra a fatia; ao sair, volta ao resumo
    function bindCenter(canvas) {
        const box = canvas.parentElement.querySelector('.m-donut-center');
        if (!box) return () => {};
        const strong = box.querySelector('strong');
        const small = box.querySelector('small');
        // guarda o resumo uma vez só: o gráfico é redesenhado ao trocar o tema
        if (!box.dataset.value) {
            box.dataset.value = strong.textContent;
            box.dataset.label = small.textContent;
        }
        const reset = () => { strong.textContent = box.dataset.value; small.textContent = box.dataset.label; };
        canvas.onmouseleave = reset;
        return (value, label) => {
            if (value === null) return reset();
            strong.textContent = value;
            small.textContent = label;
        };
    }

    function round(theme, id, type, names, values, colors, cutout, unit) {
        const canvas = document.getElementById(id);
        if (!canvas) return;
        const empty = values.every((v) => !v);
        const total = values.reduce((a, b) => a + b, 0);
        const setCenter = cutout ? bindCenter(canvas) : null;
        const share = (v) => (total ? Math.round((100 * v) / total) : 0);

        charts.push(new Chart(canvas, {
            type,
            data: {
                labels: empty ? ['Sem dados'] : names,
                datasets: [{
                    data: empty ? [1] : values,
                    backgroundColor: empty ? [theme.grid] : colors,
                    hoverBackgroundColor: empty ? [theme.grid] : colors,
                    borderColor: theme.surface,
                    hoverBorderColor: theme.surface,
                    borderWidth: 3,
                    hoverOffset: 6
                }]
            },
            options: {
                maintainAspectRatio: false,
                cutout,
                layout: { padding: 8 },
                onHover: (event, items) => {
                    event.native.target.style.cursor = items.length && !empty ? 'pointer' : 'default';
                    if (setCenter) setCenter(items.length && !empty ? values[items[0].index] : null, items.length ? names[items[0].index] : '');
                },
                plugins: {
                    legend: { display: false },
                    tooltip: MATER_CHART.tooltip(theme, {
                        enabled: !empty && !cutout,
                        callbacks: { label: (c) => `${c.raw} ${unit} (${share(c.raw)}%)` }
                    })
                }
            }
        }));
    }

    function scales(theme, extraY) {
        return {
            x: { stacked: !!(extraY && extraY.stacked), ticks: { color: theme.muted, font: { weight: '700' } }, grid: { display: false } },
            y: Object.assign({ beginAtZero: true, ticks: { color: theme.muted, precision: 0 }, grid: { color: theme.grid } }, extraY || {})
        };
    }

    // Barra: mantém a cor ao passar o cursor
    const bar = (label, values, color) => ({ label, data: values, backgroundColor: color, hoverBackgroundColor: color, borderRadius: 8, maxBarThickness: 44 });

    function filterAttention(turma) {
        const list = document.querySelector('[data-attention]');
        if (!list) return;
        let count = 0;
        list.querySelectorAll('li[data-turma]').forEach((li) => {
            li.hidden = !!turma && li.dataset.turma !== turma;
            if (!li.hidden) count++;
        });
        list.querySelector('[data-attention-title]').textContent = turma ? `${count} alunos da ${turma} (toque na barra de novo para ver todos)` : `Ver os ${count} alunos`;
        list.open = !!turma;
    }

    function draw() {
        charts.forEach((c) => c.destroy());
        charts = [];
        const theme = MATER_CHART.theme();

        round(theme, 'chartStatus', 'doughnut', data.status.map((s) => s.label), data.status.map((s) => s.value), data.status.map((s) => s.color), '68%', 'alunos');
        round(theme, 'chartBands', 'pie', data.bands.map((b) => b[0]), data.bands.map((b) => b[1]), data.bands.map((b) => b[2]), undefined, 'notas');
        round(theme, 'chartReads', 'doughnut', ['Leram', 'Ainda não leram'], [data.reads.read, Math.max(0, data.reads.expected - data.reads.read)], ['#2F6FED', theme.grid], '72%', 'leituras');

        const average = document.getElementById('chartClassAverage');
        if (average) charts.push(new Chart(average, {
            type: 'bar',
            data: {
                labels,
                datasets: [
                    bar('Média', data.classes.map((c) => c.average), data.classes.map((c) => (c.average !== null && c.average < data.passing ? '#F2643D' : '#2F6FED'))),
                    { type: 'line', label: 'Média exigida', data: labels.map(() => data.passing), borderColor: '#E5484D', borderDash: [6, 4], borderWidth: 2, pointRadius: 0, pointHoverRadius: 0 }
                ]
            },
            options: {
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: MATER_CHART.tooltip(theme, {
                        filter: (item) => item.dataset.type !== 'line',
                        callbacks: { label: (c) => `Média ${c.raw === null ? 'sem nota' : number(c.raw)}` }
                    })
                },
                scales: scales(theme, { max: 10 })
            }
        }));

        const absences = document.getElementById('chartAbsences');
        if (absences) charts.push(new Chart(absences, {
            type: 'bar',
            data: { labels, datasets: [bar('Faltas', data.classes.map((c) => c.absences), '#0EA5E9')] },
            options: {
                maintainAspectRatio: false,
                plugins: { legend: { display: false }, tooltip: MATER_CHART.tooltip(theme, { callbacks: { label: (c) => `${c.raw} faltas` } }) },
                scales: scales(theme)
            }
        }));

        // Atenção: tocar na barra filtra a lista de alunos daquela turma
        const attention = document.getElementById('chartAttention');
        if (attention) charts.push(new Chart(attention, {
            type: 'bar',
            data: {
                labels,
                datasets: [
                    bar('Aguardam recuperação', data.classes.map((c) => c.recovery), '#F2643D'),
                    bar('Média parcial baixa', data.classes.map((c) => c.partial), '#0EA5E9'),
                    bar('Só por faltas', data.classes.map((c) => Math.max(0, c.attention - c.recovery - c.partial)), '#7B61FF')
                ]
            },
            options: {
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: true },
                plugins: {
                    legend: { position: 'bottom', labels: { color: theme.muted, boxWidth: 12, usePointStyle: true, font: { weight: '700' } } },
                    tooltip: MATER_CHART.tooltip(theme, {
                        filter: (item) => item.raw > 0,
                        callbacks: { label: (c) => `${c.dataset.label}: ${c.raw}` }
                    })
                },
                scales: scales(theme, { stacked: true }),
                onHover: (event, items) => { event.native.target.style.cursor = items.length ? 'pointer' : 'default'; },
                onClick: (event, items) => {
                    if (!items.length) return;
                    const turma = data.classes[items[0].index].turma;
                    activeClass = activeClass === turma ? null : turma;
                    filterAttention(activeClass);
                }
            }
        }));
    }

    draw();
    MATER_CHART.onThemeChange(draw);

})();

// Mater — Painel horizontal de pendências e análise de atestados pelo docente
(function () {

    const hub = document.querySelector('[data-pending-hub]');
    if (!hub) return;

    const filterBtns = Array.from(hub.querySelectorAll('[data-pending-filter]'));
    const resetBtn = hub.querySelector('[data-pending-reset]');
    const grid = hub.querySelector('[data-pending-grid]');
    const emptyMsg = hub.querySelector('[data-pending-empty]');
    const foot = hub.querySelector('[data-pending-foot]');
    const moreBtn = hub.querySelector('[data-pending-more]');
    const totalPill = hub.querySelector('[data-pending-total]');

    const INITIAL_LIMIT = 6;
    let activeFilter = 'all';
    let expanded = false;

    function allItems() {
        return grid ? Array.from(grid.querySelectorAll('[data-pending-item]')) : [];
    }

    function applyFilter() {
        if (!grid) return;
        const items = allItems();
        let shown = 0;
        let matching = 0;

        items.forEach((el) => {
            const cat = el.dataset.pendingItem;
            const match = activeFilter === 'all' || cat === activeFilter;
            if (!match) {
                el.hidden = true;
                return;
            }
            matching++;
            const isCert = el.classList.contains('is-cert');
            if (activeFilter === 'all' && !expanded && !isCert && shown >= INITIAL_LIMIT) {
                el.hidden = true;
                return;
            }
            el.hidden = false;
            if (!isCert) shown++;
        });

        filterBtns.forEach((btn) => {
            const on = btn.dataset.pendingFilter === activeFilter;
            btn.classList.toggle('is-active', on);
            btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        if (resetBtn) resetBtn.hidden = activeFilter === 'all';
        if (emptyMsg) emptyMsg.hidden = matching > 0;

        const hiddenCount = activeFilter === 'all' ? items.filter((el) => el.hidden).length : 0;
        if (foot && moreBtn) {
            if (activeFilter === 'all' && (hiddenCount > 0 || expanded && items.length > INITIAL_LIMIT)) {
                foot.hidden = false;
                moreBtn.textContent = hiddenCount > 0 ? `Mostrar mais ${hiddenCount} pendência${hiddenCount > 1 ? 's' : ''}` : 'Mostrar menos';
            } else {
                foot.hidden = true;
            }
        }
    }

    filterBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            const key = btn.dataset.pendingFilter;
            activeFilter = activeFilter === key ? 'all' : key;
            expanded = false;
            applyFilter();
        });
    });

    if (resetBtn) {
        resetBtn.addEventListener('click', () => {
            activeFilter = 'all';
            expanded = false;
            applyFilter();
        });
    }

    if (moreBtn) {
        moreBtn.addEventListener('click', () => {
            expanded = !expanded;
            applyFilter();
        });
    }

    function decrementCounters(cat) {
        const countEl = hub.querySelector(`[data-pending-count="${cat}"]`);
        if (countEl) {
            const next = Math.max(0, (parseInt(countEl.textContent, 10) || 0) - 1);
            countEl.textContent = String(next);
            const tile = countEl.closest('.m-pending-tile');
            if (tile && next === 0) tile.classList.remove('has-items');
        }
        if (totalPill) {
            const sum = Array.from(hub.querySelectorAll('[data-pending-count]')).reduce((acc, el) => acc + (parseInt(el.textContent, 10) || 0), 0);
            if (sum <= 0) {
                totalPill.className = 'm-pill m-pill-ok';
                totalPill.textContent = 'Tudo em dia';
            } else {
                totalPill.className = 'm-pill m-pill-warn';
                totalPill.textContent = `${sum} pendente${sum > 1 ? 's' : ''}`;
            }
        }
    }

    hub.addEventListener('click', async (event) => {
        const btn = event.target.closest('[data-cert-action]');
        if (!btn) return;
        const card = btn.closest('[data-certificate-card]');
        if (!card) return;

        const accept = btn.dataset.certAction === 'accept';
        const input = card.querySelector('[data-cert-answer]');
        const msg = card.querySelector('[data-cert-msg]');
        const controls = card.querySelector('[data-cert-controls]');
        const answer = input ? input.value.trim() : '';

        if (!accept && !answer) {
            if (msg) {
                msg.hidden = false;
                msg.className = 'm-pending-cert-msg is-err';
                msg.textContent = 'Informe o motivo da recusa antes de recusar.';
            }
            if (input) input.focus();
            return;
        }

        const buttons = Array.from(card.querySelectorAll('[data-cert-action]'));
        buttons.forEach((b) => { b.disabled = true; });
        if (msg) msg.hidden = true;

        try {
            const response = await fetch('/portal-docente/atestado/responder', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ id: parseInt(card.dataset.certificateCard, 10), accept, answer })
            });
            const payload = await response.json().catch(() => ({}));
            if (!response.ok) {
                const text = payload.error === 'motivo-obrigatorio'
                    ? 'Informe o motivo da recusa.'
                    : (payload.error === 'ja-analisada' ? 'Este atestado já foi analisado.' : 'Não foi possível salvar. Tente de novo.');
                throw new Error(text);
            }

            card.classList.add('is-resolved');
            if (controls) controls.remove();
            if (msg) {
                msg.hidden = false;
                if (accept) {
                    const excused = parseInt(payload.excused || 0, 10);
                    msg.className = 'm-pending-cert-msg is-ok';
                    msg.innerHTML = `<i class="fas fa-check-circle mr-1"></i>Atestado aceito${excused > 0 ? ` · ${excused} falta${excused > 1 ? 's' : ''} abonada${excused > 1 ? 's' : ''}` : ' · período coberto'}.`;
                } else {
                    msg.className = 'm-pending-cert-msg is-err';
                    msg.innerHTML = '<i class="fas fa-times-circle mr-1"></i>Atestado recusado.';
                }
            }
            decrementCounters('certificates');
        } catch (err) {
            buttons.forEach((b) => { b.disabled = false; });
            if (msg) {
                msg.hidden = false;
                msg.className = 'm-pending-cert-msg is-err';
                msg.textContent = err.message || 'Não foi possível salvar. Tente de novo.';
            }
        }
    });

    applyFilter();

})();
