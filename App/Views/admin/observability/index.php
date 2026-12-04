<?php
require __DIR__ . '/../../../config/variables.php';
require __DIR__ . '/components/helpers.php';

$summary = $this->view->summary;
$rule = $this->view->rule;
$tab = $this->view->tab;
$query = $this->view->query;
$passing = $rule['passing'];

$filterAction = '/admin/observabilidade';
$filterHidden = array_filter(['aba' => $tab, 'etapa' => $this->view->filters['stage']]);
$stageUrl = function ($stage) use ($query, $tab) {
    $q = $query;
    unset($q['etapa']);
    return '/admin/observabilidade?' . http_build_query($q + array_filter(['etapa' => $stage, 'aba' => $tab]));
};
$charts = $summary['charts'];

// números do topo (usados na visão analítica Observabilidade)
$students = count($summary['students']);
$atRisk = count(array_filter($summary['students'], function ($s) { return $s['atRisk']; }));
$averages = array_filter(array_column($summary['students'], 'average'), function ($v) { return $v !== null; });
$schoolAverage = $averages ? array_sum($averages) / count($averages) : null;
$pendingGrades = array_sum(array_column($summary['disciplineClasses'], 'pendingGrades'));
$lateTeachers = count(array_filter($summary['teachers'], function ($t) { return $t['status'] === 'atrasado'; }));

$tabUrl = function ($name) use ($query) {
    return '/admin/observabilidade?' . http_build_query($query + ['aba' => $name]);
};
$classUrl = function ($id) use ($query) {
    return '/admin/observabilidade/turma?' . http_build_query(['id' => $id] + $query);
};
$low = function ($grade) use ($passing) {
    return $grade !== null && $grade < $passing - 0.0001 ? 'is-low' : '';
};

$teacherPhotoDir = "$app_url/assets/img/teacherProfilePhotos/";
$teacherAvatar = function ($name, $photo) use ($teacherPhotoDir) {
    if ($photo) {
        $src = htmlspecialchars($teacherPhotoDir . $photo, ENT_QUOTES);
        $fallback = htmlspecialchars($teacherPhotoDir . 'foto-vazia.jpg', ENT_QUOTES);
        return '<img class="m-teacher-avatar" src="' . $src . '" onerror="this.src=\'' . $fallback . '\'" alt="" loading="lazy">';
    }
    $words = preg_split('/\s+/', trim((string) $name));
    $initials = mb_strtoupper(mb_substr($words[0] ?? '?', 0, 1) . (count($words) > 1 ? mb_substr(end($words), 0, 1) : ''));
    return '<span class="m-teacher-avatar m-teacher-avatar-init" aria-hidden="true">' . htmlspecialchars($initials, ENT_QUOTES) . '</span>';
};
?>

<section id="observability">
    <div class="row main-container">
        <div class="col-lg-11 mx-auto">

            <?php if ($tab === 'professores') { ?>

                <div class="m-page-head">
                    <div>
                        <h5>Professores</h5>
                        <p>Painel de acompanhamento do ano letivo ativo. Toque no professor para abrir planejamento, registros, notas e cadastro.</p>
                    </div>
                    <div class="m-actions">
                        <a href="/admin/professor/lista" class="btn btn-light"><i class="fas fa-list mr-2" aria-hidden="true"></i>Lista de cadastro</a>
                        <a href="/admin/professor/cadastro" class="btn btn-primary"><i class="fas fa-plus mr-2" aria-hidden="true"></i>Novo professor</a>
                    </div>
                </div>

                <?php if ($this->view->indicators) {
                    $lvl = function ($kind, $value) { $l = \App\Tools\TeacherIndicators::level($kind, $value); return $l ? 'is-' . $l : ''; };
                ?>
                    <div class="card m-panel">
                        <div class="m-panel-head"><h6>Painel dos professores</h6><small class="m-obs-note">Ano letivo ativo · toque no título da coluna para ordenar</small></div>
                        <div class="m-obs-scroll"><table class="m-obs-table m-ind-table" data-ind-table>
                            <thead>
                                <tr>
                                    <th><button type="button" data-sort="text">Professor</button></th>
                                    <th><button type="button" data-sort="num">Chamadas</button></th>
                                    <th><button type="button" data-sort="num">Planejamento em dia</button></th>
                                    <th><button type="button" data-sort="num">Dias sem plano</button></th>
                                    <th><button type="button" data-sort="num">Aulas sem registro</button></th>
                                    <th><button type="button" data-sort="num">Notas pendentes</button></th>
                                    <th><button type="button" data-sort="num">Dias para lançar notas</button></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($this->view->indicators as $ind) { $i = $ind['total']; ?>
                                    <tr>
                                        <td data-label="Professor" data-value="<?= htmlspecialchars($ind['name'], ENT_QUOTES) ?>">
                                            <a class="m-obs-link m-teacher-cell" href="/admin/observabilidade/professor?id=<?= (int) $ind['id'] ?>">
                                                <?= $teacherAvatar($ind['name'], $ind['photo'] ?? null) ?>
                                                <span><?= htmlspecialchars($ind['name'], ENT_QUOTES) ?></span>
                                            </a>
                                        </td>
                                        <td data-label="Chamadas" data-value="<?= $i['callShare'] ?? -1 ?>" class="m-ind <?= $lvl('share', $i['callShare']) ?>"><?= obsPct($i['callShare']) ?></td>
                                        <td data-label="Planejamento em dia" data-value="<?= $i['planShare'] ?? -1 ?>" class="m-ind <?= $lvl('share', $i['planShare']) ?>"><?= obsPct($i['planShare']) ?></td>
                                        <td data-label="Dias sem plano" data-value="<?= (int) $i['planLate'] ?>" class="m-ind <?= $lvl('late', $i['planLate']) ?>"><?= (int) $i['planLate'] ?></td>
                                        <td data-label="Aulas sem registro" data-value="<?= (int) $i['recordLate'] ?>" class="m-ind <?= $lvl('late', $i['recordLate']) ?>"><?= (int) $i['recordLate'] ?></td>
                                        <td data-label="Notas pendentes" data-value="<?= (int) $i['pendingGrades'] ?>" class="m-ind <?= $lvl('late', $i['openExams']) ?>"><?= (int) $i['pendingGrades'] ?><?= $i['openExams'] ? ' <small class="m-obs-note">em ' . (int) $i['openExams'] . ' aval.</small>' : '' ?></td>
                                        <td data-label="Dias para lançar notas" data-value="<?= $i['avgEntryDays'] ?? -1 ?>" class="m-ind <?= $lvl('days', $i['avgEntryDays']) ?>"><?= $i['avgEntryDays'] === null ? '—' : htmlspecialchars(number_format($i['avgEntryDays'], 1, ',', ''), ENT_QUOTES) ?></td>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table></div>
                        <p class="m-obs-help mb-0">Não é um índice: cada coluna vale por si. Chamadas contam os dias letivos com aula na grade até ontem (sem feriado e recesso); planejamento e registro, desde o início da sequência; dias para lançar notas = média da data da prova ao lançamento. Verde, amarelo e vermelho: 90% e 70% nas porcentagens; até 3 dias de atraso; até 7 e 14 dias para lançar notas.</p>
                    </div>
                    <script src="<?= asset('/assets/js/adminIndicators.js') ?>" defer></script>
                <?php } else { ?>
                    <div class="card m-panel m-empty"><p>Nenhum professor com turmas atribuídas no ano letivo ativo.</p></div>
                <?php } ?>

                <div class="m-page-head mt-4 mb-2">
                    <div>
                        <h6 class="mb-1">Detalhes por turma e disciplina</h6>
                        <p class="mb-0">Chamadas = aulas registradas ÷ aulas previstas pela grade semanal até hoje (feriados não são descontados).</p>
                    </div>
                    <?php require __DIR__ . '/components/filters.php' ?>
                </div>

                <?php if (!$summary['teachers']) { ?>
                    <div class="card m-panel m-empty"><p>Nenhum professor encontrado com esses filtros.</p></div>
                <?php } else { ?>
                    <?php foreach ($summary['teachers'] as $t) {
                        $status = ['em-dia' => ['m-pill-ok', 'Em dia'], 'atrasado' => ['m-pill-bad', 'Com atraso'], 'sem-grade' => ['m-pill-info', 'Sem grade de horários']][$t['status']];
                    ?>
                        <details class="card m-panel m-obs-group">
                            <summary>
                                <span class="m-teacher-cell">
                                    <?= $teacherAvatar($t['name'], $t['photo'] ?? null) ?>
                                    <strong><?= htmlspecialchars($t['name'], ENT_QUOTES) ?></strong>
                                </span>
                                <span class="m-obs-stats">
                                    <span class="m-pill <?= htmlspecialchars((string) $status[0], ENT_QUOTES) ?>"><?= htmlspecialchars((string) $status[1], ENT_QUOTES) ?></span>
                                    <span><?= count($t['classes']) ?> turma<?= count($t['classes']) === 1 ? '' : 's' ?> · <?= count($t['disciplines']) ?> disciplina<?= count($t['disciplines']) === 1 ? '' : 's' ?></span>
                                    <span>Chamadas <b><?= obsPct($t['callShare']) ?></b></span>
                                    <span>Última <b><?= $t['lastCall'] ?: '—' ?></b></span>
                                    <?php if ($t['pendingGrades']) { ?><span class="m-pill m-pill-warn"><?= htmlspecialchars((string) $t['pendingGrades'], ENT_QUOTES) ?> notas pendentes</span><?php } ?>
                                </span>
                            </summary>

                            <div class="m-obs-facts">
                                <span>Diário: <b><?= htmlspecialchars((string) $t['diary'], ENT_QUOTES) ?></b> aula<?= $t['diary'] === 1 ? '' : 's' ?> registrada<?= $t['diary'] === 1 ? '' : 's' ?> em <?= htmlspecialchars((string) $t['calls'], ENT_QUOTES) ?> chamada<?= $t['calls'] === 1 ? '' : 's' ?></span>
                                <span>Avaliações a criar: <b><?= htmlspecialchars((string) $t['missingExams'], ENT_QUOTES) ?></b></span>
                                <span>Aulas como substituto: <b><?= htmlspecialchars((string) $t['substitute'], ENT_QUOTES) ?></b></span>
                                <span>Aulas suas com troca: <b><?= htmlspecialchars((string) $t['exceptions'], ENT_QUOTES) ?></b></span>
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
                                            <td data-label="Turma"><a href="<?= htmlspecialchars($classUrl($a['classId']), ENT_QUOTES) ?>" class="m-obs-link"><?= htmlspecialchars($a['classLabel'], ENT_QUOTES) ?></a></td>
                                            <td data-label="Disciplina"><?= htmlspecialchars($a['discipline'], ENT_QUOTES) ?></td>
                                            <td data-label="Chamadas"><?= htmlspecialchars((string) $a['lessons'], ENT_QUOTES) ?> de <?= htmlspecialchars((string) $a['expected'], ENT_QUOTES) ?> <small class="m-obs-note"><?= obsPct($a['callShare']) ?></small></td>
                                            <td data-label="Última chamada"><?= $a['lastCall'] ?: '—' ?></td>
                                            <td data-label="Diário"><?= htmlspecialchars((string) $a['diary'], ENT_QUOTES) ?></td>
                                            <td data-label="Avaliações"><?= htmlspecialchars((string) $a['exams'], ENT_QUOTES) ?> de <?= htmlspecialchars((string) $a['expectedExams'], ENT_QUOTES) ?></td>
                                            <td data-label="Notas pendentes"><?= htmlspecialchars((string) $a['pendingGrades'], ENT_QUOTES) ?></td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table></div>
                        </details>
                    <?php } ?>
                <?php } ?>

                <?php require __DIR__ . '/components/profileModals.php' ?>

            <?php } elseif ($tab === 'turmas') { ?>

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

                <?php if (!$summary['classes']) { ?>
                    <div class="card m-panel m-empty"><p>Nenhuma turma encontrada com esses filtros.</p></div>
                <?php } else { ?>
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
                                        <td data-label="Turma"><a href="<?= htmlspecialchars($classUrl($c['id']), ENT_QUOTES) ?>" class="m-obs-link"><?= htmlspecialchars($c['label'], ENT_QUOTES) ?></a><?= !$this->view->filters['stage'] && isset($this->view->stages[$c['stage']]) ? ' <small class="m-obs-note">' . htmlspecialchars($this->view->stages[$c['stage']]['short'], ENT_QUOTES) . '</small>' : '' ?></td>
                                        <td data-label="Alunos"><?= htmlspecialchars((string) $c['students'], ENT_QUOTES) ?></td>
                                        <td data-label="Média" class="<?= $low($c['average']) ?>"><?= obsGrade($c['average']) ?></td>
                                        <td data-label="Frequência" class="<?= $c['attendance'] !== null && $c['attendance'] < $rule['minAttendance'] ? 'is-low' : '' ?>"><?= obsPct($c['attendance']) ?></td>
                                        <td data-label="Em risco"><?= $c['atRisk'] ? '<span class="m-pill m-pill-bad">' . (int) $c['atRisk'] . '</span>' : '0' ?></td>
                                        <td data-label="Chamadas"><?= obsPct($c['callShare']) ?></td>
                                        <td data-label="Notas pendentes"><?= $c['pendingGrades'] ? '<span class="m-pill m-pill-warn">' . (int) $c['pendingGrades'] . '</span>' : '0' ?></td>
                                        <td data-label="Ocorrências"><?= htmlspecialchars((string) $c['occurrences'], ENT_QUOTES) ?><?= $c['pendingAck'] ? ' <small class="m-obs-note">' . (int) $c['pendingAck'] . ' sem ciência</small>' : '' ?></td>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table></div>
                    </div>
                <?php } ?>

            <?php } else { ?>

                <div class="m-page-head">
                    <div>
                        <h5>Observabilidade 360°</h5>
                        <p>Visão analítica da escola por etapa, turma e disciplina. Média de aprovação <?= obsGrade($passing) ?> · frequência mínima <?= obsPct($rule['minAttendance']) ?>.</p>
                    </div>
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
                            <a class="card m-panel m-obs-stage-card" href="<?= htmlspecialchars($stageUrl($st['key']), ENT_QUOTES) ?>">
                                <div class="m-panel-head"><h6><?= htmlspecialchars($st['label'], ENT_QUOTES) ?></h6><i class="fas fa-chevron-right" aria-hidden="true"></i></div>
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

                <?php if ($charts && $summary['students']) {
                    $status = $charts['status'];
                    $statusLegend = [
                        ['Na média e frequentes', $status['ok'], '#22B07D'],
                        ['Abaixo da média em alguma disciplina', $status['grade'], '#F2643D'],
                        ['Só a frequência baixa', $status['attendance'], '#0EA5E9'],
                        ['Sem nota ainda', $status['none'], '#B8C5DC'],
                    ];
                    $bandColors = ['#F2643D', '#0EA5E9', '#2F6FED', '#22B07D'];
                    $chartData = [
                        'passing' => $charts['passing'],
                        'status' => array_map(function ($s) { return ['label' => $s[0], 'value' => (int) $s[1], 'color' => $s[2]]; }, $statusLegend),
                        'bands' => array_map(function ($label, $count, $color) { return [$label, (int) $count, $color]; }, array_keys($charts['bands']), $charts['bands'], $bandColors),
                        'classes' => $charts['classes'],
                        'disciplines' => $charts['disciplines'],
                        'classUrl' => '/admin/observabilidade/turma?' . http_build_query($query + ['id' => '']),
                    ];
                ?>
                    <div class="m-charts m-obs-charts">
                        <div class="card m-panel m-chart-card">
                            <div class="m-panel-head"><h6>Situação dos alunos</h6></div>
                            <div class="m-donut"><canvas id="obsChartStatus" aria-label="Situação dos alunos"></canvas><div class="m-donut-center"><strong><?= $students ?></strong><small>alunos</small></div></div>
                            <ul class="m-legend">
                                <?php foreach ($statusLegend as [$label, $count, $color]) { ?>
                                    <li><i style="background: <?= $color ?>"></i><span><?= $label ?></span><b><?= (int) $count ?></b></li>
                                <?php } ?>
                            </ul>
                        </div>

                        <div class="card m-panel m-chart-card">
                            <div class="m-panel-head"><h6>Faixas da média geral</h6></div>
                            <div class="m-donut"><canvas id="obsChartBands" aria-label="Alunos por faixa de média"></canvas></div>
                            <ul class="m-legend">
                                <?php $i = 0; foreach ($charts['bands'] as $label => $count) { ?>
                                    <li><i style="background: <?= htmlspecialchars((string) $bandColors[$i++], ENT_QUOTES) ?>"></i><span><?= $label ?></span><b><?= (int) $count ?></b></li>
                                <?php } ?>
                            </ul>
                        </div>

                        <div class="card m-panel m-chart-card m-chart-wide">
                            <div class="m-panel-head"><h6>Média por turma</h6><small class="m-muted-note m-0">toque na barra para abrir · linha: média <?= obsGrade($passing) ?></small></div>
                            <div class="m-chart-box"><canvas id="obsChartClassAverage" aria-label="Média de cada turma"></canvas></div>
                        </div>

                        <div class="card m-panel m-chart-card m-chart-wide">
                            <div class="m-panel-head"><h6>Alunos em risco por turma</h6><span class="m-pill m-pill-bad"><?= $atRisk ?></span></div>
                            <div class="m-chart-box"><canvas id="obsChartAtRisk" aria-label="Alunos em risco por turma"></canvas></div>
                        </div>

                        <div class="card m-panel m-chart-card m-chart-wide">
                            <div class="m-panel-head"><h6>Média por disciplina</h6><small class="m-muted-note m-0">todas as turmas juntas</small></div>
                            <div class="m-chart-box"><canvas id="obsChartDisciplines" aria-label="Média de cada disciplina"></canvas></div>
                        </div>
                    </div>
                    <script>window.MATER_OBS = <?= json_encode($chartData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
                    <script src="<?= asset('/assets/js/adminObservability.js') ?>" defer></script>
                <?php } ?>

                <h6 class="m-section-title mt-3 mb-2">Por disciplina</h6>

                <?php if (!$summary['disciplines']) { ?>
                    <div class="card m-panel m-empty"><p>Nenhuma disciplina encontrada com esses filtros.</p></div>
                <?php } else { ?>
                    <?php foreach ($summary['disciplines'] as $d) { ?>
                        <details class="card m-panel m-obs-group">
                            <summary>
                                <strong><?= htmlspecialchars($d['name'], ENT_QUOTES) ?></strong>
                                <span class="m-obs-stats">
                                    <span>Média <b class="<?= $low($d['average']) ?>"><?= obsGrade($d['average']) ?></b></span>
                                    <span>Abaixo da média <b><?= obsPct($d['belowShare']) ?></b></span>
                                    <span><?= count($d['classes']) ?> turma<?= count($d['classes']) === 1 ? '' : 's' ?></span>
                                    <?php if ($d['pendingGrades']) { ?><span class="m-pill m-pill-warn"><?= htmlspecialchars((string) $d['pendingGrades'], ENT_QUOTES) ?> notas pendentes</span><?php } ?>
                                    <?php if ($d['missingExams']) { ?><span class="m-pill m-pill-info"><?= htmlspecialchars((string) $d['missingExams'], ENT_QUOTES) ?> avaliações a criar</span><?php } ?>
                                </span>
                            </summary>
                            <div class="m-obs-scroll"><table class="m-obs-table">
                                <thead>
                                    <tr><th>Turma</th><th>Professor</th><th>Média</th><th>Abaixo da média</th><th>Avaliações</th><th>Notas pendentes</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($d['classes'] as $t) { ?>
                                        <tr>
                                            <td data-label="Turma"><a href="<?= htmlspecialchars($classUrl($t['classId']), ENT_QUOTES) ?>" class="m-obs-link"><?= htmlspecialchars($t['classLabel'], ENT_QUOTES) ?></a></td>
                                            <td data-label="Professor"><a href="/admin/observabilidade/professor?id=<?= (int) $t['teacherId'] ?>" class="m-obs-link"><?= htmlspecialchars($t['teacher'], ENT_QUOTES) ?></a></td>
                                            <td data-label="Média" class="<?= $low($t['average']) ?>"><?= obsGrade($t['average']) ?></td>
                                            <td data-label="Abaixo da média"><?= obsPct($t['belowShare']) ?></td>
                                            <td data-label="Avaliações"><?= htmlspecialchars((string) $t['exams'], ENT_QUOTES) ?> de <?= htmlspecialchars((string) $t['expectedExams'], ENT_QUOTES) ?></td>
                                            <td data-label="Notas pendentes"><?= htmlspecialchars((string) $t['pendingGrades'], ENT_QUOTES) ?></td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table></div>
                        </details>
                    <?php } ?>
                <?php } ?>

            <?php } ?>

        </div>
    </div>
</section>
