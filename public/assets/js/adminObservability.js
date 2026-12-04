// Mater — Gráficos focados da Observabilidade 360°:
// 1) Média e alunos em risco por turma · 2) Pendências dos professores (plano, registro e avaliações em aberto).
(function () {

    const data = window.MATER_OBS;
    if (!data || typeof Chart === 'undefined' || !window.MATER_CHART) return;

    const number = (n) => String(n).replace('.', ',');
    let charts = [];

    const pointer = (event, items) => { event.native.target.style.cursor = items.length ? 'pointer' : 'default'; };
    const tone = (v) => (v !== null && v < data.passing ? '#F2643D' : '#2F6FED');

    function draw() {
        charts.forEach((c) => c.destroy());
        charts = [];
        const theme = MATER_CHART.theme();

        // 1. Média e alunos em risco por turma
        const classCanvas = document.getElementById('obsChartClassRiskAvg');
        if (classCanvas) {
            const classes = data.classes || [];
            const labels = classes.length ? classes.map((c) => c.label.split(' · ')[0]) : ['Sem dados'];
            const values = classes.length ? classes.map((c) => c.average) : [0];

            charts.push(new Chart(classCanvas, {
                type: 'bar',
                data: {
                    labels,
                    datasets: [
                        {
                            label: 'Média',
                            data: values,
                            backgroundColor: classes.length ? classes.map((c) => tone(c.average)) : [theme.grid],
                            hoverBackgroundColor: classes.length ? classes.map((c) => tone(c.average)) : [theme.grid],
                            borderRadius: 8,
                            maxBarThickness: 40
                        },
                        {
                            type: 'line',
                            label: 'Média exigida',
                            data: Array(labels.length).fill(data.passing),
                            borderColor: '#E5484D',
                            borderDash: [6, 4],
                            borderWidth: 2,
                            pointRadius: 0,
                            pointHoverRadius: 0
                        }
                    ]
                },
                options: {
                    maintainAspectRatio: false,
                    onHover: classes.length ? pointer : undefined,
                    onClick: (event, items) => {
                        if (items.length && classes[items[0].index]) {
                            window.location.href = data.classUrl + encodeURIComponent(classes[items[0].index].id);
                        }
                    },
                    plugins: {
                        legend: { display: false },
                        tooltip: MATER_CHART.tooltip(theme, {
                            enabled: classes.length > 0,
                            filter: (item) => item.dataset.type !== 'line',
                            callbacks: {
                                title: (items) => classes[items[0].dataIndex].label,
                                label: (c) => {
                                    const cls = classes[c.dataIndex];
                                    const avg = c.raw === null ? 'sem nota' : number(c.raw);
                                    return `Média ${avg} · ${cls.atRisk} de ${cls.students} em risco`;
                                }
                            }
                        })
                    },
                    scales: {
                        x: { ticks: { color: theme.muted, font: { weight: '700' } }, grid: { display: false } },
                        y: { beginAtZero: true, max: 10, ticks: { color: theme.muted, precision: 0 }, grid: { color: theme.grid } }
                    }
                }
            }));
        }

        // 2. Pendências dos professores (empilhado horizontal: dias sem plano, aulas sem registro, avaliações em aberto)
        const teacherCanvas = document.getElementById('obsChartTeacherPending');
        if (teacherCanvas) {
            const teachers = data.teachers || [];
            const labels = teachers.length
                ? teachers.map((t) => {
                    const parts = t.name.split(/\s+/);
                    return parts.length > 1 ? parts[0] + ' ' + parts[parts.length - 1] : t.name;
                })
                : ['Sem pendências'];

            charts.push(new Chart(teacherCanvas, {
                type: 'bar',
                data: {
                    labels,
                    datasets: teachers.length ? [
                        { label: 'Dias sem plano', data: teachers.map((t) => t.planLate), backgroundColor: '#F2643D', borderRadius: 4, maxBarThickness: 22 },
                        { label: 'Aulas sem registro', data: teachers.map((t) => t.recordLate), backgroundColor: '#F59E0B', borderRadius: 4, maxBarThickness: 22 },
                        { label: 'Avaliações em aberto', data: teachers.map((t) => t.openExams), backgroundColor: '#2F6FED', borderRadius: 4, maxBarThickness: 22 },
                    ] : [
                        { label: 'Pendências', data: [0], backgroundColor: theme.grid, borderRadius: 4, maxBarThickness: 22 }
                    ]
                },
                options: {
                    indexAxis: 'y',
                    maintainAspectRatio: false,
                    onHover: teachers.length ? pointer : undefined,
                    onClick: (event, items) => {
                        if (items.length && teachers[items[0].index]) {
                            window.location.href = data.teacherUrl + encodeURIComponent(teachers[items[0].index].id);
                        }
                    },
                    plugins: {
                        legend: {
                            display: teachers.length > 0,
                            position: 'bottom',
                            labels: { color: theme.muted, usePointStyle: true, pointStyle: 'circle', boxWidth: 8, padding: 12 }
                        },
                        tooltip: MATER_CHART.tooltip(theme, {
                            enabled: teachers.length > 0,
                            callbacks: {
                                title: (items) => teachers[items[0].dataIndex].name,
                                footer: (items) => {
                                    const t = teachers[items[0].dataIndex];
                                    return t.pendingGrades ? `(${t.pendingGrades} nota${t.pendingGrades === 1 ? '' : 's'} pendente${t.pendingGrades === 1 ? '' : 's'})` : '';
                                }
                            }
                        })
                    },
                    scales: {
                        x: { stacked: true, beginAtZero: true, ticks: { color: theme.muted, precision: 0 }, grid: { color: theme.grid } },
                        y: { stacked: true, ticks: { color: theme.muted, font: { weight: '700' } }, grid: { display: false } }
                    }
                }
            }));
        }
    }

    draw();
    MATER_CHART.onThemeChange(draw);

})();
