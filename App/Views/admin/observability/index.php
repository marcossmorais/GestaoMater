<?php
require __DIR__ . '/../../../config/variables.php';
require __DIR__ . '/components/helpers.php';

$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES); };

$summary = $this->view->summary;
$rule = $this->view->rule;
$tab = $this->view->tab;
$obsMode = !empty($this->view->obsMode);
$query = $this->view->query;
$passing = $rule['passing'];

$filterAction = '/admin/observabilidade';
$filterHidden = array_filter([
    'aba' => $tab,
    'modo' => $obsMode && $tab !== 'disciplinas' ? 'obs' : null,
    'etapa' => $this->view->filters['stage'],
]);
$stageUrl = function ($stage) use ($query, $tab, $obsMode) {
    $q = $query;
    unset($q['etapa']);
    return '/admin/observabilidade?' . http_build_query($q + array_filter([
        'etapa' => $stage,
        'aba' => $tab,
        'modo' => $obsMode && $tab !== 'disciplinas' ? 'obs' : null,
    ]));
};
$obsTabUrl = function ($name) use ($query) {
    return '/admin/observabilidade?' . http_build_query($query + array_filter([
        'aba' => $name,
        'modo' => $name === 'disciplinas' ? null : 'obs',
    ]));
};
$classUrl = function ($id) use ($query) {
    return '/admin/observabilidade/turma?' . http_build_query(['id' => $id] + $query);
};
$low = function ($grade) use ($passing) {
    return $grade !== null && $grade < $passing - 0.0001 ? 'is-low' : '';
};

$charts = $summary['charts'];
$students = count($summary['students']);
$atRisk = count(array_filter($summary['students'], function ($s) { return $s['atRisk']; }));
$averages = array_filter(array_column($summary['students'], 'average'), function ($v) { return $v !== null; });
$schoolAverage = $averages ? array_sum($averages) / count($averages) : null;
$pendingGrades = array_sum(array_column($summary['disciplineClasses'], 'pendingGrades'));
$lateTeachers = count(array_filter($summary['teachers'], function ($t) { return $t['status'] === 'atrasado'; }));

$teacherPhotoDir = "$app_url/assets/img/teacherProfilePhotos/";
$teacherAvatar = function ($name, $photo) use ($teacherPhotoDir, $h) {
    if ($photo) {
        $src = $h($teacherPhotoDir . $photo);
        $fallback = $h($teacherPhotoDir . 'foto-vazia.jpg');
        return '<img class="m-teacher-avatar" src="' . $src . '" onerror="this.src=\'' . $fallback . '\'" alt="" loading="lazy">';
    }
    $words = preg_split('/\s+/', trim((string) $name));
    $initials = mb_strtoupper(mb_substr($words[0] ?? '?', 0, 1) . (count($words) > 1 ? mb_substr(end($words), 0, 1) : ''));
    return '<span class="m-teacher-avatar m-teacher-avatar-init" aria-hidden="true">' . $h($initials) . '</span>';
};

// opções de disciplina e etapa para os filtros rápidos do Painel dos professores
$teacherDisciplines = [];
foreach ($this->view->indicators as $ind) {
    foreach ($ind['disciplines'] ?? [] as $dn) $teacherDisciplines[$dn] = true;
}
foreach ($summary['teachers'] as $t) {
    foreach ($t['disciplines'] ?? [] as $dn) $teacherDisciplines[$dn] = true;
}
$teacherDisciplines = array_keys($teacherDisciplines);
sort($teacherDisciplines, SORT_LOCALE_STRING);

// helper de renderização da tabela de turmas (usada em Turmas e na aba Por turma da Observabilidade)
$renderClassesTable = function () use ($summary, $classUrl, $low, $rule, $h) {
    if (!$summary['classes']) {
        echo '<div class="card m-panel m-empty"><p>Nenhuma turma encontrada com esses filtros.</p></div>';
        return;
    }
    ?>
    <div class="card m-panel">
        <div class="m-obs-scroll"><table class="m-obs-table">
            <thead>
                <tr>
                    <th>Turma</th><th>Alunos</th><th>Média</th><th>Frequência</th><th>Em risco</th>
                    <th title="Aulas registradas em chamada ÷ aulas previstas pela grade até hoje">Chamadas</th>
                    <th>Notas pendentes</th><th>Ocorrências</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($summary['classes'] as $c) { ?>
                    <tr>
                        <td data-label="Turma"><a href="<?= $h($classUrl($c['id'])) ?>" class="m-obs-link"><?= $h($c['label']) ?></a><?= !$this->view->filters['stage'] && isset($this->view->stages[$c['stage']]) ? ' <small class="m-obs-note">' . $h($this->view->stages[$c['stage']]['short']) . '</small>' : '' ?></td>
                        <td data-label="Alunos"><?= $h($c['students']) ?></td>
                        <td data-label="Média" class="<?= $low($c['average']) ?>"><?= obsGrade($c['average']) ?></td>
                        <td data-label="Frequência" class="<?= $c['attendance'] !== null && $c['attendance'] < $rule['minAttendance'] ? 'is-low' : '' ?>"><?= obsPct($c['attendance']) ?></td>
                        <td data-label="Em risco"><?= $c['atRisk'] ? '<span class="m-pill m-pill-bad">' . (int) $c['atRisk'] . '</span>' : '0' ?></td>
                        <td data-label="Chamadas"><?= obsPct($c['callShare']) ?></td>
                        <td data-label="Notas pendentes"><?= $c['pendingGrades'] ? '<span class="m-pill m-pill-warn">' . (int) $c['pendingGrades'] . '</span>' : '0' ?></td>
                        <td data-label="Ocorrências"><?= $h($c['occurrences']) ?><?= $c['pendingAck'] ? ' <small class="m-obs-note">' . (int) $c['pendingAck'] . ' sem ciência</small>' : '' ?></td>
                    </tr>
                <?php } ?>
            </tbody>
        </table></div>
    </div>
    <?php
};

// helper de renderização do Painel dos professores + filtros rápidos + detalhes (usado em Professores e na aba Por professor da Observabilidade)
$renderTeachersView = function (bool $showPeriodFilters) use ($summary, $teacherDisciplines, $teacherAvatar, $classUrl, $h) {
    $indicators = $this->view->indicators;
    $stages = $this->view->stages;
    $totalCount = count($indicators);
    ?>
    <?php if ($indicators) {
        $lvl = function ($kind, $value) { $l = \App\Tools\TeacherIndicators::level($kind, $value); return $l ? 'is-' . $l : ''; };
    ?>
        <div class="card m-panel">
            <div class="m-panel-head">
                <h6>Painel dos professores</h6>
                <small class="m-obs-note" data-teacher-count>Mostrando <?= $totalCount ?> de <?= $totalCount ?> professor<?= $totalCount === 1 ? '' : 'es' ?> · toque no título da coluna para ordenar</small>
            </div>

            <div class="m-teacher-filters" data-teacher-filters>
                <label class="m-att-field m-teacher-filter-q">
                    <span class="m-att-label">Buscar professor</span>
                    <input type="search" class="form-control" placeholder="Nome do professor…" data-tf-name autocomplete="off">
                </label>
                <label class="m-att-field">
                    <span class="m-att-label">Disciplina</span>
                    <select class="form-control custom-select" data-tf-discipline>
                        <option value="">Todas</option>
                        <?php foreach ($teacherDisciplines as $dn) { ?>
                            <option value="<?= $h($dn) ?>"><?= $h($dn) ?></option>
                        <?php } ?>
                    </select>
                </label>
                <label class="m-att-field">
                    <span class="m-att-label">Segmento</span>
                    <select class="form-control custom-select" data-tf-stage>
                        <option value="">Todos</option>
                        <?php foreach ($stages as $sk => $st) { ?>
                            <option value="<?= $h($sk) ?>"><?= $h($st['short']) ?></option>
                        <?php } ?>
                    </select>
                </label>
            </div>

            <div class="m-obs-scroll"><table class="m-obs-table m-ind-table" data-ind-table>
                <thead>
                    <tr>
                        <th><button type="button" data-sort="text">Professor</button></th>
                        <th><button type="button" data-sort="num">Chamadas</button></th>
                        <th><button type="button" data-sort="num">Planejamento em dia</button></th>
                        <th><button type="button" data-sort="num">Dias sem plano</button></th>
                        <th><button type="button" data-sort="num">Aulas sem registro</button></th>
                        <th><button type="button" data-sort="num">Notas pendentes</button></th>
                        <th><button type="button" data-sort="num">Dias para lançar</button></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($indicators as $ind) {
                        $i = $ind['total'];
                        $dList = implode('|', $ind['disciplines'] ?? []);
                        $sList = implode('|', $ind['stages'] ?? []);
                    ?>
                        <tr data-tf-row data-tf-name="<?= $h($ind['name']) ?>" data-tf-disciplines="<?= $h($dList) ?>" data-tf-stages="<?= $h($sList) ?>">
                            <td data-label="Professor" data-value="<?= $h($ind['name']) ?>">
                                <a class="m-obs-link m-teacher-cell" href="/admin/observabilidade/professor?id=<?= (int) $ind['id'] ?>">
                                    <?= $teacherAvatar($ind['name'], $ind['photo'] ?? null) ?>
                                    <span><?= $h($ind['name']) ?></span>
                                </a>
                            </td>
                            <td data-label="Chamadas" data-value="<?= $i['callShare'] ?? -1 ?>" class="m-ind <?= $lvl('share', $i['callShare']) ?>"><?= obsPct($i['callShare']) ?></td>
                            <td data-label="Planejamento em dia" data-value="<?= $i['planShare'] ?? -1 ?>" class="m-ind <?= $lvl('share', $i['planShare']) ?>"><?= obsPct($i['planShare']) ?></td>
                            <td data-label="Dias sem plano" data-value="<?= (int) $i['planLate'] ?>" class="m-ind <?= $lvl('late', $i['planLate']) ?>"><?= (int) $i['planLate'] ?></td>
                            <td data-label="Aulas sem registro" data-value="<?= (int) $i['recordLate'] ?>" class="m-ind <?= $lvl('late', $i['recordLate']) ?>"><?= (int) $i['recordLate'] ?></td>
                            <td data-label="Notas pendentes" data-value="<?= (int) $i['pendingGrades'] ?>" class="m-ind <?= $lvl('late', $i['openExams']) ?>"><?= (int) $i['pendingGrades'] ?><?= $i['openExams'] ? ' <small class="m-obs-note">em ' . (int) $i['openExams'] . ' aval.</small>' : '' ?></td>
                            <td data-label="Dias para lançar" data-value="<?= $i['avgEntryDays'] ?? -1 ?>" class="m-ind <?= $lvl('days', $i['avgEntryDays']) ?>"><?= $i['avgEntryDays'] === null ? '—' : $h(number_format($i['avgEntryDays'], 1, ',', '')) ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table></div>
            <p class="m-empty mb-0 mt-2" data-tf-empty hidden>Nenhum professor corresponde aos filtros selecionados.</p>
            <p class="m-obs-help mb-0">Não é um índice: cada coluna vale por si. Chamadas contam os dias letivos com aula na grade até ontem (sem feriado e recesso); planejamento e registro, desde o início da sequência; dias para lançar notas = média da data da prova ao lançamento. Verde, amarelo e vermelho: 90% e 70% nas porcentagens; até 3 dias de atraso; até 7 e 14 dias para lançar notas.</p>
        </div>
    <?php } else { ?>
        <div class="card m-panel m-empty"><p>Nenhum professor com turmas atribuídas no ano letivo ativo.</p></div>
    <?php } ?>

    <div class="m-page-head mt-4 mb-2">
        <div>
            <h6 class="mb-1">Detalhes por turma e disciplina</h6>
            <p class="mb-0">Chamadas = aulas registradas ÷ aulas previstas pela grade semanal até hoje (feriados não são descontados).</p>
        </div>
        <?php if ($showPeriodFilters) {
            $filterAction = '/admin/observabilidade';
            $filterHidden = array_filter(['aba' => 'professores', 'etapa' => $this->view->filters['stage']]);
            require __DIR__ . '/components/filters.php';
        } ?>
    </div>

    <?php if (!$summary['teachers']) { ?>
        <div class="card m-panel m-empty"><p>Nenhum professor encontrado com esses filtros.</p></div>
    <?php } else { ?>
        <?php foreach ($summary['teachers'] as $t) {
            $status = ['em-dia' => ['m-pill-ok', 'Em dia'], 'atrasado' => ['m-pill-bad', 'Com atraso'], 'sem-grade' => ['m-pill-info', 'Sem grade de horários']][$t['status']];
            $tDiscs = implode('|', array_values($t['disciplines'] ?? []));
            $tStages = implode('|', array_values(array_unique(array_filter(array_map(function ($a) use ($summary) {
                foreach ($summary['classes'] as $c) {
                    if ((int) $c['id'] === (int) $a['classId']) return $c['stage'] ?? '';
                }
                return '';
            }, $t['assignments'])))));
        ?>
            <details class="card m-panel m-obs-group" data-tf-card data-tf-name="<?= $h($t['name']) ?>" data-tf-disciplines="<?= $h($tDiscs) ?>" data-tf-stages="<?= $h($tStages) ?>">
                <summary>
                    <span class="m-teacher-cell">
                        <?= $teacherAvatar($t['name'], $t['photo'] ?? null) ?>
                        <strong><?= $h($t['name']) ?></strong>
                    </span>
                    <span class="m-obs-stats">
                        <span class="m-pill <?= $h($status[0]) ?>"><?= $h($status[1]) ?></span>
                        <span><?= count($t['classes']) ?> turma<?= count($t['classes']) === 1 ? '' : 's' ?> · <?= count($t['disciplines']) ?> disciplina<?= count($t['disciplines']) === 1 ? '' : 's' ?></span>
                        <span>Chamadas <b><?= obsPct($t['callShare']) ?></b></span>
                        <span>Última <b><?= $t['lastCall'] ?: '—' ?></b></span>
                        <?php if ($t['pendingGrades']) { ?><span class="m-pill m-pill-warn"><?= $h($t['pendingGrades']) ?> notas pendentes</span><?php } ?>
                    </span>
                </summary>

                <div class="m-obs-facts">
                    <span>Diário: <b><?= $h($t['diary']) ?></b> aula<?= $t['diary'] === 1 ? '' : 's' ?> registrada<?= $t['diary'] === 1 ? '' : 's' ?> em <?= $h($t['calls']) ?> chamada<?= $t['calls'] === 1 ? '' : 's' ?></span>
                    <span>Avaliações a criar: <b><?= $h($t['missingExams']) ?></b></span>
                    <span>Aulas como substituto: <b><?= $h($t['substitute']) ?></b></span>
                    <span>Aulas suas com troca: <b><?= $h($t['exceptions']) ?></b></span>
                    <a class="btn btn-primary btn-sm" href="/admin/observabilidade/professor?id=<?= (int) $t['id'] ?>"><i class="fas fa-clipboard-check mr-2"></i>Abrir página</a>
                    <button type="button" class="btn btn-light btn-sm" data-teacher-profile="<?= (int) $t['id'] ?>"><i class="fas fa-user-edit mr-2"></i>Editar cadastro</button>
                    <a class="btn btn-light btn-sm" href="/admin/mural?professor=<?= (int) $t['id'] ?>"><i class="fas fa-envelope mr-2"></i>Mensagem direta</a>
                </div>

                <div class="m-obs-scroll"><table class="m-obs-table">
                    <thead>
                        <tr><th>Turma</th><th>Disciplina</th><th>Chamadas</th><th>Última chamada</th><th>Diário</th><th>Avaliações</th><th>Notas pendentes</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($t['assignments'] as $a) { ?>
                            <tr>
                                <td data-label="Turma"><a href="<?= $h($classUrl($a['classId'])) ?>" class="m-obs-link"><?= $h($a['classLabel']) ?></a></td>
                                <td data-label="Disciplina"><?= $h($a['discipline']) ?></td>
                                <td data-label="Chamadas"><?= $h($a['lessons']) ?> de <?= $h($a['expected']) ?> <small class="m-obs-note"><?= obsPct($a['callShare']) ?></small></td>
                                <td data-label="Última chamada"><?= $a['lastCall'] ?: '—' ?></td>
                                <td data-label="Diário"><?= $h($a['diary']) ?></td>
                                <td data-label="Avaliações"><?= $h($a['exams']) ?> de <?= $h($a['expectedExams']) ?></td>
                                <td data-label="Notas pendentes"><?= $h($a['pendingGrades']) ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table></div>
            </details>
        <?php } ?>
    <?php } ?>

    <?php require __DIR__ . '/components/profileModals.php'; ?>
    <?php
};
?>

<section id="observability">
    <div class="row main-container">
        <div class="col-lg-11 mx-auto">

            <?php if (!$obsMode && $tab === 'professores') { ?>

                <div class="m-page-head">
                    <div>
                        <h5>Professores</h5>
                        <p>Painel de acompanhamento do ano letivo ativo. Toque no professor para abrir planejamento, registros, notas e cadastro.</p>
                    </div>
                    <div class="m-actions">
                        <a href="/admin/observabilidade?aba=disciplinas" class="btn btn-light"><i class="fas fa-chart-line mr-2" aria-hidden="true"></i>Observabilidade</a>
                        <a href="/admin/professor/lista" class="btn btn-light"><i class="fas fa-list mr-2" aria-hidden="true"></i>Lista de cadastro</a>
                        <a href="/admin/professor/cadastro" class="btn btn-primary"><i class="fas fa-plus mr-2" aria-hidden="true"></i>Novo professor</a>
                    </div>
                </div>

                <?php $renderTeachersView(true); ?>

            <?php } elseif (!$obsMode && $tab === 'turmas') { ?>

                <div class="m-page-head">
                    <div>
                        <h5>Turmas</h5>
                        <p>Desempenho, frequência, alunos em risco e pendências por turma. Toque na turma para abrir a página completa.</p>
                    </div>
                    <div class="m-actions">
                        <a href="/admin/carometro" class="btn btn-light"><i class="fas fa-portrait mr-2" aria-hidden="true"></i>Carômetro</a>
                        <a href="/admin/gestao/turma" class="btn btn-primary"><i class="fas fa-sliders-h mr-2" aria-hidden="true"></i>Gerenciar turmas</a>
                    </div>
                </div>

                <div class="mb-3">
                    <?php require __DIR__ . '/components/filters.php' ?>
                </div>

                <?php require __DIR__ . '/components/stages.php' ?>

                <?php $renderClassesTable(); ?>

            <?php } else { ?>

                <div class="m-page-head">
                    <div>
                        <h5>Observabilidade 360°</h5>
                        <p>Visão analítica de risco, médias e pendências da escola. Média de aprovação <?= obsGrade($passing) ?> · frequência mínima <?= obsPct($rule['minAttendance']) ?>.</p>
                    </div>
                    <div class="m-actions">
                        <a href="/admin/aluno/lista" class="btn btn-light"><i class="fas fa-user-graduate mr-2" aria-hidden="true"></i>Alunos</a>
                        <a href="/admin/observabilidade?aba=professores" class="btn btn-light"><i class="fas fa-chalkboard-teacher mr-2" aria-hidden="true"></i>Professores</a>
                        <a href="/admin/observabilidade?aba=turmas" class="btn btn-light"><i class="fas fa-users mr-2" aria-hidden="true"></i>Turmas</a>
                    </div>
                </div>

                <div class="mb-3">
                    <?php require __DIR__ . '/components/filters.php' ?>
                </div>

                <?php require __DIR__ . '/components/stages.php' ?>

                <div class="m-kpis m-obs-kpis">
                    <div class="card m-kpi">
                        <div class="m-kpi-icon"><i class="fas fa-user-graduate"></i></div>
                        <div><div class="m-kpi-label">Alunos ativos</div><div class="m-kpi-value"><?= $students ?></div></div>
                    </div>
                    <div class="card m-kpi">
                        <div class="m-kpi-icon"><i class="fas fa-chart-bar"></i></div>
                        <div><div class="m-kpi-label">Média geral</div><div class="m-kpi-value"><?= obsGrade($schoolAverage) ?></div></div>
                    </div>
                    <div class="card m-kpi">
                        <div class="m-kpi-icon"><i class="fas fa-exclamation-triangle"></i></div>
                        <div><div class="m-kpi-label">Alunos em risco</div><div class="m-kpi-value"><?= $atRisk ?></div></div>
                    </div>
                    <div class="card m-kpi">
                        <div class="m-kpi-icon"><i class="fas fa-pen"></i></div>
                        <div><div class="m-kpi-label">Notas pendentes</div><div class="m-kpi-value"><?= $pendingGrades ?></div></div>
                    </div>
                    <div class="card m-kpi">
                        <div class="m-kpi-icon"><i class="fas fa-chalkboard-teacher"></i></div>
                        <div><div class="m-kpi-label">Docentes com atraso</div><div class="m-kpi-value"><?= $lateTeachers ?></div></div>
                    </div>
                </div>

                <?php if (!$this->view->filters['stage'] && count($summary['stages']) > 1) { ?>
                    <div class="m-obs-stage-cards">
                        <?php foreach ($summary['stages'] as $st) { ?>
                            <a class="card m-panel m-obs-stage-card" href="<?= $h($stageUrl($st['key'])) ?>">
                                <div class="m-panel-head"><h6><?= $h($st['label']) ?></h6><i class="fas fa-chevron-right" aria-hidden="true"></i></div>
                                <dl class="m-obs-stage-stats">
                                    <div><dt>Turmas</dt><dd><?= (int) $st['classes'] ?></dd></div>
                                    <div><dt>Alunos</dt><dd><?= (int) $st['students'] ?></dd></div>
                                    <div><dt>Média</dt><dd class="<?= $low($st['average']) ?>"><?= obsGrade($st['average']) ?></dd></div>
                                    <div><dt>Frequência</dt><dd class="<?= $st['attendance'] !== null && $st['attendance'] < $rule['minAttendance'] ? 'is-low' : '' ?>"><?= obsPct($st['attendance']) ?></dd></div>
                                    <div><dt>Em risco</dt><dd><?= $st['atRisk'] ? '<span class="m-pill m-pill-bad">' . (int) $st['atRisk'] . '</span>' : '0' ?></dd></div>
                                    <div><dt>Notas pendentes</dt><dd><?= (int) $st['pendingGrades'] ?></dd></div>
                                </dl>
                            </a>
                        <?php } ?>
                    </div>
                <?php } ?>

                <?php
                // 2 gráficos focados: (1) Médias e alunos em risco por turma · (2) Pendências dos professores
                $teacherPending = [];
                foreach ($this->view->indicators as $ind) {
                    $tot = $ind['total'];
                    $planLate = (int) ($tot['planLate'] ?? 0);
                    $recordLate = (int) ($tot['recordLate'] ?? 0);
                    $openExams = (int) ($tot['openExams'] ?? 0);
                    $score = $planLate + $recordLate + $openExams;
                    if ($score <= 0) continue;
                    $teacherPending[] = [
                        'id' => (int) $ind['id'],
                        'name' => $ind['name'],
                        'planLate' => $planLate,
                        'recordLate' => $recordLate,
                        'openExams' => $openExams,
                        'pendingGrades' => (int) ($tot['pendingGrades'] ?? 0),
                        'score' => $score,
                    ];
                }
                usort($teacherPending, function ($a, $b) {
                    return ($b['score'] <=> $a['score']) ?: ($b['pendingGrades'] <=> $a['pendingGrades']);
                });
                $chartData = [
                    'passing' => $charts ? (float) $charts['passing'] : (float) $passing,
                    'classes' => $charts ? $charts['classes'] : [],
                    'teachers' => array_slice($teacherPending, 0, 8),
                    'classUrl' => '/admin/observabilidade/turma?' . http_build_query($query + ['id' => '']),
                    'teacherUrl' => '/admin/observabilidade/professor?id=',
                ];
                ?>

                <?php if ($chartData['classes'] || $chartData['teachers']) { ?>
                    <div class="m-grid m-obs-charts-v2">
                        <div class="card m-panel">
                            <div class="m-panel-head">
                                <h6>Média e alunos em risco por turma</h6>
                                <small class="m-muted-note m-0">linha: média <?= obsGrade($passing) ?> · toque para abrir</small>
                            </div>
                            <div class="m-chart"><canvas id="obsChartClassRiskAvg" aria-label="Média e alunos em risco por turma"></canvas></div>
                        </div>

                        <div class="card m-panel">
                            <div class="m-panel-head">
                                <h6>Pendências dos professores</h6>
                                <small class="m-muted-note m-0">plano, registro e avaliações em aberto</small>
                            </div>
                            <div class="m-chart"><canvas id="obsChartTeacherPending" aria-label="Pendências dos professores"></canvas></div>
                        </div>
                    </div>
                    <script>window.MATER_OBS = <?= json_encode($chartData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
                    <script src="<?= asset('/assets/js/adminObservability.js') ?>" defer></script>
                <?php } ?>

                <nav class="m-obs-tabs" aria-label="Visões da observabilidade">
                    <a href="<?= $h($obsTabUrl('turmas')) ?>" class="<?= $tab === 'turmas' ? 'is-active' : '' ?>"<?= $tab === 'turmas' ? ' aria-current="page"' : '' ?>><i class="fas fa-users" aria-hidden="true"></i>Por turma</a>
                    <a href="<?= $h($obsTabUrl('disciplinas')) ?>" class="<?= $tab === 'disciplinas' ? 'is-active' : '' ?>"<?= $tab === 'disciplinas' ? ' aria-current="page"' : '' ?>><i class="fas fa-book" aria-hidden="true"></i>Por disciplina</a>
                    <a href="<?= $h($obsTabUrl('professores')) ?>" class="<?= $tab === 'professores' ? 'is-active' : '' ?>"<?= $tab === 'professores' ? ' aria-current="page"' : '' ?>><i class="fas fa-chalkboard-teacher" aria-hidden="true"></i>Por professor</a>
                </nav>

                <?php if ($tab === 'turmas') { ?>

                    <?php $renderClassesTable(); ?>

                <?php } elseif ($tab === 'professores') { ?>

                    <?php $renderTeachersView(false); ?>

                <?php } else { ?>

                    <?php if (!$summary['disciplines']) { ?>
                        <div class="card m-panel m-empty"><p>Nenhuma disciplina encontrada com esses filtros.</p></div>
                    <?php } else { ?>
                        <div class="card m-panel">
                            <div class="m-panel-head">
                                <h6>Desempenho por disciplina</h6>
                                <small class="m-obs-note">Toque na disciplina para ver as turmas · clique no cabeçalho para ordenar</small>
                            </div>
                            <div class="m-obs-scroll"><table class="m-obs-table m-disc-table" data-ind-table>
                                <thead>
                                    <tr>
                                        <th><button type="button" data-sort="text">Disciplina</button></th>
                                        <th><button type="button" data-sort="num">Turmas</button></th>
                                        <th><button type="button" data-sort="num">Média</button></th>
                                        <th><button type="button" data-sort="num">Abaixo da média</button></th>
                                        <th><button type="button" data-sort="num">Aval. a criar</button></th>
                                        <th><button type="button" data-sort="num">Notas pendentes</button></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($summary['disciplines'] as $d) { $did = (int) $d['id']; ?>
                                        <tr data-row-id="disc-<?= $did ?>">
                                            <td data-label="Disciplina" data-value="<?= $h($d['name']) ?>">
                                                <button type="button" class="m-disc-toggle" data-disc-toggle="disc-<?= $did ?>" aria-expanded="false">
                                                    <i class="fas fa-chevron-right" aria-hidden="true"></i>
                                                    <span><?= $h($d['name']) ?></span>
                                                </button>
                                            </td>
                                            <td data-label="Turmas" data-value="<?= count($d['classes']) ?>"><?= count($d['classes']) ?></td>
                                            <td data-label="Média" data-value="<?= $d['average'] ?? -1 ?>" class="<?= $low($d['average']) ?>"><?= obsGrade($d['average']) ?></td>
                                            <td data-label="Abaixo da média" data-value="<?= $d['belowShare'] ?? -1 ?>"><?= obsPct($d['belowShare']) ?></td>
                                            <td data-label="Aval. a criar" data-value="<?= (int) $d['missingExams'] ?>"><?= $d['missingExams'] ? '<span class="m-pill m-pill-info">' . (int) $d['missingExams'] . '</span>' : '0' ?></td>
                                            <td data-label="Notas pendentes" data-value="<?= (int) $d['pendingGrades'] ?>"><?= $d['pendingGrades'] ? '<span class="m-pill m-pill-warn">' . (int) $d['pendingGrades'] . '</span>' : '0' ?></td>
                                        </tr>
                                        <tr class="m-disc-detail" data-detail-for="disc-<?= $did ?>" hidden>
                                            <td colspan="6">
                                                <table class="m-obs-table m-disc-subtable">
                                                    <thead>
                                                        <tr><th>Turma</th><th>Professor</th><th>Média</th><th>Abaixo da média</th><th>Avaliações</th><th>Notas pendentes</th></tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($d['classes'] as $t) { ?>
                                                            <tr>
                                                                <td data-label="Turma"><a href="<?= $h($classUrl($t['classId'])) ?>" class="m-obs-link"><?= $h($t['classLabel']) ?></a></td>
                                                                <td data-label="Professor"><a href="/admin/observabilidade/professor?id=<?= (int) $t['teacherId'] ?>" class="m-obs-link"><?= $h($t['teacher']) ?></a></td>
                                                                <td data-label="Média" class="<?= $low($t['average']) ?>"><?= obsGrade($t['average']) ?></td>
                                                                <td data-label="Abaixo da média"><?= obsPct($t['belowShare']) ?></td>
                                                                <td data-label="Avaliações"><?= $h($t['exams']) ?> de <?= $h($t['expectedExams']) ?></td>
                                                                <td data-label="Notas pendentes"><?= $h($t['pendingGrades']) ?></td>
                                                            </tr>
                                                        <?php } ?>
                                                    </tbody>
                                                </table>
                                            </td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table></div>
                        </div>
                    <?php } ?>

                <?php } ?>

            <?php } ?>

        </div>
    </div>
</section>

<script src="<?= asset('/assets/js/adminIndicators.js') ?>" defer></script>
