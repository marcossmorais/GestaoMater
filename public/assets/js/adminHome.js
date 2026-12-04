// Mater — Gráficos, indicadores assíncronos e recolhimento de "Atividades recentes" no Painel (home) do admin.
(function () {

    const escapeHtml = (s) => String(s == null ? '' : s)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');

    // Indicadores pesados (TeacherIndicators) carregados em paralelo para manter /admin/home rápido
    const planCard = document.querySelector('[data-home-planning]');
    const attBox = document.querySelector('[data-home-attention]');
    if (planCard || attBox) {
        fetch('/admin/home/indicadores', { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then((r) => (r.ok ? r.json() : null))
            .then((res) => {
                if (!res) return;
                if (planCard && res.planning) {
                    const valEl = planCard.querySelector('[data-planning-value]');
                    const subEl = planCard.querySelector('[data-planning-sub]');
                    if (res.planning.pct === null) {
                        valEl.classList.add('m-kpi-value-sm');
                        valEl.textContent = 'Sem dados';
                        subEl.textContent = 'Painel dos professores';
                    } else {
                        valEl.classList.remove('m-kpi-value-sm');
                        valEl.textContent = res.planning.pct + '%';
                        const n = Number(res.planning.teachers || 0);
                        subEl.textContent = 'Média de ' + n + (n === 1 ? ' professor' : ' professores');
                    }
                }
                if (attBox && Array.isArray(res.attention)) {
                    if (!res.attention.length) {
                        attBox.innerHTML = '<div class="m-empty"><i class="fas fa-check-circle fa-2x mb-2 text-success" aria-hidden="true"></i><p>Nada pendente.</p></div>';
                    } else {
                        attBox.innerHTML = '<ul class="m-home-attention">' + res.attention.map((item) => {
                            const tone = ['ok', 'warn', 'bad', 'info'].includes(item.tone) ? item.tone : 'info';
                            const url = typeof item.url === 'string' && item.url.startsWith('/') ? item.url : '/admin/pedagogico';
                            return '<li><a href="' + escapeHtml(url) + '">'
                                + '<span class="m-home-att-main">'
                                + '<span class="m-pill m-pill-' + tone + '">' + escapeHtml(item.tag) + '</span>'
                                + '<span class="m-home-att-text"><strong>' + escapeHtml(item.title) + '</strong><small>' + escapeHtml(item.meta) + '</small></span>'
                                + '</span>'
                                + '<i class="fas fa-chevron-right" aria-hidden="true"></i></a></li>';
                        }).join('') + '</ul>';
                    }
                }
            })
            .catch(() => {
                if (planCard) {
                    const valEl = planCard.querySelector('[data-planning-value]');
                    const subEl = planCard.querySelector('[data-planning-sub]');
                    if (valEl) { valEl.classList.add('m-kpi-value-sm'); valEl.textContent = '–'; }
                    if (subEl) subEl.textContent = 'Painel dos professores';
                }
            });
    }

    // Atividades recentes: começa recolhido no celular (< 768px)
    const toggle = document.querySelector('[data-home-recent-toggle]');
    const body = document.getElementById('homeRecentBody');
    if (toggle && body) {
        const label = toggle.querySelector('[data-label]');
        const setOpen = (open) => {
            body.hidden = !open;
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (label) label.textContent = open ? 'Recolher' : 'Mostrar';
        };
        if (window.matchMedia('(max-width: 767.98px)').matches) setOpen(false);
        toggle.addEventListener('click', () => setOpen(body.hidden));
    }

    const data = window.MATER_HOME;
    if (!data || typeof Chart === 'undefined' || !window.MATER_CHART) return;

    const number = (n) => String(n).replace('.', ',');
    let charts = [];

    function scales(theme, extraY) {
        return {
            x: { ticks: { color: theme.muted, font: { weight: '700' } }, grid: { display: false } },
            y: Object.assign({ beginAtZero: true, ticks: { color: theme.muted, precision: 0 }, grid: { color: theme.grid } }, extraY || {})
        };
    }

    const pointer = (event, items) => { event.native.target.style.cursor = items.length ? 'pointer' : 'default'; };

    function draw() {
        charts.forEach((c) => c.destroy());
        charts = [];
        const theme = MATER_CHART.theme();

        const stageCanvas = document.getElementById('homeChartStageAttendance');
        if (stageCanvas) {
            const stages = data.stages || [];
            const labels = stages.length ? stages.map((s) => s.label) : ['Sem dados'];
            const values = stages.length ? stages.map((s) => s.attendance) : [0];
            const colors = stages.map((s) => (s.attendance !== null && s.attendance < 75 ? '#F2643D' : '#2F6FED'));

            charts.push(new Chart(stageCanvas, {
                type: 'bar',
                data: {
                    labels,
                    datasets: [{
                        label: 'Frequência (%)',
                        data: values,
                        backgroundColor: stages.length ? colors : [theme.grid],
                        hoverBackgroundColor: stages.length ? colors : [theme.grid],
                        borderRadius: 8,
                        maxBarThickness: 56
                    }]
                },
                options: {
                    maintainAspectRatio: false,
                    onHover: stages.length ? pointer : undefined,
                    onClick: (event, items) => {
                        if (items.length && stages[items[0].index]) {
                            window.location.href = '/admin/observabilidade?etapa=' + encodeURIComponent(stages[items[0].index].key);
                        }
                    },
                    plugins: {
                        legend: { display: false },
                        tooltip: MATER_CHART.tooltip(theme, {
                            enabled: stages.length > 0,
                            callbacks: {
                                title: (items) => stages[items[0].dataIndex].full,
                                label: (c) => c.raw === null ? 'Sem chamadas registradas' : `${number(c.raw)}% de frequência`
                            }
                        })
                    },
                    scales: scales(theme, { max: 100, ticks: { color: theme.muted, callback: (v) => v + '%' } })
                }
            }));
        }

        const riskCanvas = document.getElementById('homeChartClassRisk');
        if (riskCanvas) {
            const classes = data.risk || [];
            const labels = classes.length ? classes.map((c) => c.label.split(' · ')[0]) : ['Sem dados'];
            const values = classes.length ? classes.map((c) => c.atRisk) : [0];

            charts.push(new Chart(riskCanvas, {
                type: 'bar',
                data: {
                    labels,
                    datasets: [{
                        label: 'Alunos em risco',
                        data: values,
                        backgroundColor: classes.length ? '#F2643D' : theme.grid,
                        hoverBackgroundColor: classes.length ? '#F2643D' : theme.grid,
                        borderRadius: 8,
                        maxBarThickness: 44
                    }]
                },
                options: {
                    maintainAspectRatio: false,
                    onHover: classes.length ? pointer : undefined,
                    onClick: (event, items) => {
                        if (items.length && classes[items[0].index]) {
                            window.location.href = '/admin/observabilidade/turma?id=' + encodeURIComponent(classes[items[0].index].id);
                        }
                    },
                    plugins: {
                        legend: { display: false },
                        tooltip: MATER_CHART.tooltip(theme, {
                            enabled: classes.length > 0,
                            callbacks: {
                                title: (items) => classes[items[0].dataIndex].label,
                                label: (c) => `${c.raw} de ${classes[c.dataIndex].students} alunos em risco`
                            }
                        })
                    },
                    scales: scales(theme)
                }
            }));
        }
    }

    draw();
    MATER_CHART.onThemeChange(draw);

})();
