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
    unset($q['etapa'], $q['turma']);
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
$planStats = \App\Models\Admin\Dashboard::planningOnTime($this->view->indicators);
$planLateTeachers = 0;
$recordLateTeachers = 0;
foreach ($this->view->indicators as $ind) {
    if (($ind['total']['planLate'] ?? 0) > 0) $planLateTeachers++;
    if (($ind['total']['recordLate'] ?? 0) > 0) $recordLateTeachers++;
}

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

$teacherDisciplines = [];
foreach ($this->view->indicators as $ind) {
    foreach ($ind['disciplines'] ?? [] as $dn) $teacherDisciplines[$dn] = true;
}
$teacherDisciplines = array_keys($teacherDisciplines);
sort($teacherDisciplines, SORT_LOCALE_STRING);

$renderClassesTable = function () use ($summary, $classUrl, $low, $rule, $h) {
    if (!$summary['classes']) {
        echo '<div class="card m-panel m-empty"><p>Nenhuma turma encontrada.</p></div>';
        return;
    }
    ?>
    <div class="card m-panel">
        <div class="m-obs-scroll"><table class="m-obs-table">
            <thead>
                <tr>
                    <th>Turma</th><th>Alunos</th><th>Média</th><th>Frequência</th><th>Em risco</th>
                    <th>Chamadas</th><th>Notas pendentes</th><th>Ocorrências</th>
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

$renderTeachersTable = function () use ($teacherDisciplines, $teacherAvatar, $h) {
    $indicators = $this->view->indicators;
    $stages = $this->view->stages;
    $totalCount = count($indicators);
    if (!$indicators) {
        echo '<div class="card m-panel m-empty"><p>Nenhum docente com turmas no período ativo.</p></div>';
        return;
    }
    $lvl = function ($kind, $value) { $l = \App\Tools\TeacherIndicators::level($kind, $value); return $l ? 'is-' . $l : ''; };
    ?>
    <div class="card m-panel">
        <div class="m-table-head">
            <div>
                <h6>Painel dos docentes</h6>
                <small class="m-obs-note" data-teacher-count><?= $totalCount ?> docente<?= $totalCount === 1 ? '' : 's' ?></small>
            </div>
            <div class="m-table-tools" data-teacher-filters>
                <input type="search" class="form-control" placeholder="Buscar docente…" aria-label="Buscar docente" data-tf-name autocomplete="off">
                <select class="form-control custom-select" aria-label="Disciplina" data-tf-discipline>
                    <option value="">Todas as disciplinas</option>
                    <?php foreach ($teacherDisciplines as $dn) { ?>
                        <option value="<?= $h($dn) ?>"><?= $h($dn) ?></option>
                    <?php } ?>
                </select>
                <select class="form-control custom-select" aria-label="Segmento" data-tf-stage>
                    <option value="">Todos os segmentos</option>
                    <?php foreach ($stages as $sk => $st) { ?>
                        <option value="<?= $h($sk) ?>"><?= $h($st['short']) ?></option>
                    <?php } ?>
                </select>
            </div>
        </div>

        <div class="m-obs-scroll"><table class="m-obs-table m-ind-table" data-ind-table>
            <thead>
                <tr>
                    <th><button type="button" data-sort="text">Docente</button></th>
                    <th><button type="button" data-sort="num">Chamadas</button></th>
                    <th><button type="button" data-sort="num">Planejamento</button></th>
                    <th><button type="button" data-sort="num">Sem plano</button></th>
                    <th><button type="button" data-sort="num">Sem registro</button></th>
                    <th><button type="button" data-sort="num">Notas pend.</button></th>
                    <th><button type="button" data-sort="num">Dias p/ lançar</button></th>
                    <th class="is-actions">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($indicators as $ind) {
                    $i = $ind['total'];
                    $dList = implode('|', $ind['disciplines'] ?? []);
                    $sList = implode('|', $ind['stages'] ?? []);
                    $sub = $ind['email'] ?: implode(', ', array_slice($ind['disciplines'] ?? [], 0, 2));
                ?>
                    <tr data-tf-row data-tf-name="<?= $h($ind['name']) ?>" data-tf-disciplines="<?= $h($dList) ?>" data-tf-stages="<?= $h($sList) ?>">
                        <td data-label="Professor" data-value="<?= $h($ind['name']) ?>">
                            <a class="m-person-cell" href="/admin/observabilidade/professor?id=<?= (int) $ind['id'] ?>">
                                <?= $teacherAvatar($ind['name'], $ind['photo'] ?? null) ?>
                                <span class="m-person-body">
                                    <span class="m-person-name"><?= $h($ind['name']) ?></span>
                                    <?php if ($sub) { ?><span class="m-person-meta"><?= $h($sub) ?></span><?php } ?>
                                </span>
                            </a>
                        </td>
                        <td data-label="Chamadas" data-value="<?= $i['callShare'] ?? -1 ?>" class="m-ind <?= $lvl('share', $i['callShare']) ?>"><?= obsPct($i['callShare']) ?></td>
                        <td data-label="Planejamento" data-value="<?= $i['planShare'] ?? -1 ?>" class="m-ind <?= $lvl('share', $i['planShare']) ?>"><?= obsPct($i['planShare']) ?></td>
                        <td data-label="Sem plano" data-value="<?= (int) $i['planLate'] ?>" class="m-ind <?= $lvl('late', $i['planLate']) ?>"><?= (int) $i['planLate'] ?></td>
                        <td data-label="Sem registro" data-value="<?= (int) $i['recordLate'] ?>" class="m-ind <?= $lvl('late', $i['recordLate']) ?>"><?= (int) $i['recordLate'] ?></td>
                        <td data-label="Notas pend." data-value="<?= (int) $i['pendingGrades'] ?>" class="m-ind <?= $lvl('late', $i['openExams']) ?>"><?= (int) $i['pendingGrades'] ?><?= $i['openExams'] ? ' <small class="m-obs-note">(' . (int) $i['openExams'] . ')</small>' : '' ?></td>
                        <td data-label="Dias p/ lançar" data-value="<?= $i['avgEntryDays'] ?? -1 ?>" class="m-ind <?= $lvl('days', $i['avgEntryDays']) ?>"><?= $i['avgEntryDays'] === null ? '—' : $h(number_format($i['avgEntryDays'], 1, ',', '')) ?></td>
                        <td data-label="Ações" class="is-actions">
                            <span class="m-row-actions">
                                <a class="btn btn-light btn-icon" href="/admin/observabilidade/professor?id=<?= (int) $ind['id'] ?>" title="Abrir página" aria-label="Abrir página de <?= $h($ind['name']) ?>"><i class="fas fa-eye" aria-hidden="true"></i></a>
                                <button type="button" class="btn btn-light btn-icon" data-teacher-profile="<?= (int) $ind['id'] ?>" title="Editar cadastro" aria-label="Editar cadastro de <?= $h($ind['name']) ?>"><i class="fas fa-pen" aria-hidden="true"></i></button>
                                <a class="btn btn-light btn-icon" href="/admin/mural?professor=<?= (int) $ind['id'] ?>" title="Mensagem direta" aria-label="Mensagem direta para <?= $h($ind['name']) ?>"><i class="fas fa-envelope" aria-hidden="true"></i></a>
                            </span>
                        </td>
                    </tr>
                <?php } ?>
            </tbody>
        </table></div>
        <p class="m-empty mb-0 mt-2" data-tf-empty hidden>Nenhum docente encontrado.</p>
    </div>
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
                        <h5>Docentes</h5>
                    </div>
                    <div class="m-actions">
                        <a href="/admin/observabilidade?aba=disciplinas" class="btn btn-light"><i class="fas fa-chart-line mr-2" aria-hidden="true"></i>Observabilidade</a>
                        <a href="/admin/professor/lista" class="btn btn-light"><i class="fas fa-list mr-2" aria-hidden="true"></i>Lista completa</a>
                        <a href="/admin/professor/cadastro" class="btn btn-primary"><i class="fas fa-plus mr-2" aria-hidden="true"></i>Novo docente</a>
                    </div>
                </div>

                <?php $renderTeachersTable(); ?>

            <?php } elseif (!$obsMode && $tab === 'turmas') { ?>

                <div class="m-page-head">
                    <div>
                        <h5>Turmas</h5>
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
                        <h5>Observabilidade</h5>
                    </div>
                </div>

                <div class="mb-3">
                    <?php $filterClass = true; require __DIR__ . '/components/filters.php' ?>
                </div>

                <?php require __DIR__ . '/components/stages.php' ?>

                <div class="m-kpis m-obs-kpis">
                    <div class="card m-kpi">
                        <div class="m-kpi-icon is-blue"><i class="fas fa-user-graduate"></i></div>
                        <div><div class="m-kpi-label">Alunos ativos</div><div class="m-kpi-value"><?= $students ?></div></div>
                    </div>
                    <div class="card m-kpi">
                        <div class="m-kpi-icon is-teal"><i class="fas fa-chart-bar"></i></div>
                        <div><div class="m-kpi-label">Média geral</div><div class="m-kpi-value"><?= obsGrade($schoolAverage) ?></div></div>
                    </div>
                    <div class="card m-kpi">
                        <div class="m-kpi-icon is-coral"><i class="fas fa-exclamation-triangle"></i></div>
                        <div><div class="m-kpi-label">Alunos em risco</div><div class="m-kpi-value"><?= $atRisk ?></div></div>
                    </div>
                    <a class="card m-kpi m-kpi-link" href="<?= $h($obsTabUrl('professores')) ?>" data-obs-jump="professores">
                        <div class="m-kpi-icon is-purple"><i class="fas fa-clipboard-list"></i></div>
                        <div>
                            <div class="m-kpi-label">Planejamento</div>
                            <div class="m-kpi-value"><?= $planStats['pct'] !== null ? $planStats['pct'] . '%' : '—' ?></div>
                            <div class="m-kpi-sub"><?= $planLateTeachers ?> sem plano · <?= $recordLateTeachers ?> sem registro</div>
                        </div>
                    </a>
                    <div class="card m-kpi">
                        <div class="m-kpi-icon is-amber"><i class="fas fa-pen"></i></div>
                        <div><div class="m-kpi-label">Notas pendentes</div><div class="m-kpi-value"><?= $pendingGrades ?></div></div>
                    </div>
                    <div class="card m-kpi">
                        <div class="m-kpi-icon is-green"><i class="fas fa-chalkboard-teacher"></i></div>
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
                                <h6>Média e risco por turma</h6>
                                <small class="m-muted-note m-0">Mínimo <?= obsGrade($passing) ?></small>
                            </div>
                            <div class="m-chart"><canvas id="obsChartClassRiskAvg" aria-label="Média e risco por turma"></canvas></div>
                        </div>

                        <div class="card m-panel">
                            <div class="m-panel-head">
                                <h6>Pendências dos docentes</h6>
                            </div>
                            <div class="m-chart"><canvas id="obsChartTeacherPending" aria-label="Pendências dos docentes"></canvas></div>
                        </div>
                    </div>
                    <script>window.MATER_OBS = <?= json_encode($chartData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
                    <script src="<?= asset('/assets/js/adminObservability.js') ?>" defer></script>
                <?php } ?>

                <nav class="m-obs-tabs" data-obs-tabs aria-label="Visões">
                    <a href="<?= $h($obsTabUrl('turmas')) ?>" data-obs-tab="turmas" class="<?= $tab === 'turmas' ? 'is-active' : '' ?>"<?= $tab === 'turmas' ? ' aria-current="page"' : '' ?>><i class="fas fa-users" aria-hidden="true"></i>Por turma</a>
                    <a href="<?= $h($obsTabUrl('disciplinas')) ?>" data-obs-tab="disciplinas" class="<?= $tab === 'disciplinas' ? 'is-active' : '' ?>"<?= $tab === 'disciplinas' ? ' aria-current="page"' : '' ?>><i class="fas fa-book" aria-hidden="true"></i>Por disciplina</a>
                    <a href="<?= $h($obsTabUrl('professores')) ?>" data-obs-tab="professores" class="<?= $tab === 'professores' ? 'is-active' : '' ?>"<?= $tab === 'professores' ? ' aria-current="page"' : '' ?>><i class="fas fa-chalkboard-teacher" aria-hidden="true"></i>Por docente</a>
                </nav>

                <div data-obs-panel="turmas"<?= $tab === 'turmas' ? '' : ' hidden' ?>>
                    <?php $renderClassesTable(); ?>
                </div>

                <div data-obs-panel="disciplinas"<?= $tab === 'disciplinas' ? '' : ' hidden' ?>>
                    <?php if (!$summary['disciplines']) { ?>
                        <div class="card m-panel m-empty"><p>Nenhuma disciplina encontrada.</p></div>
                    <?php } else { ?>
                        <div class="card m-panel">
                            <div class="m-panel-head">
                                <h6>Disciplinas</h6>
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
                                                        <tr><th>Turma</th><th>Docente</th><th>Média</th><th>Abaixo da média</th><th>Avaliações</th><th>Notas pendentes</th></tr>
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
                </div>

                <div data-obs-panel="professores"<?= $tab === 'professores' ? '' : ' hidden' ?>>
                    <?php $renderTeachersTable(); ?>
                </div>

                <script>
                (function () {
                    const nav = document.querySelector('[data-obs-tabs]');
                    if (!nav) return;
                    const links = Array.from(nav.querySelectorAll('[data-obs-tab]'));
                    const panels = Array.from(document.querySelectorAll('[data-obs-panel]'));
                    const abaInput = document.querySelector('.m-obs-filters input[name="aba"]');

                    function activate(name, pushUrl, scrollToTabs) {
                        links.forEach((a) => {
                            const on = a.dataset.obsTab === name;
                            a.classList.toggle('is-active', on);
                            if (on) a.setAttribute('aria-current', 'page');
                            else a.removeAttribute('aria-current');
                            if (on && pushUrl && window.history && window.history.replaceState) {
                                window.history.replaceState(null, '', a.getAttribute('href'));
                            }
                        });
                        panels.forEach((p) => { p.hidden = p.dataset.obsPanel !== name; });
                        if (abaInput) abaInput.value = name;
                        if (scrollToTabs) nav.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }

                    nav.addEventListener('click', (e) => {
                        const a = e.target.closest('[data-obs-tab]');
                        if (!a || e.metaKey || e.ctrlKey || e.shiftKey) return;
                        e.preventDefault();
                        activate(a.dataset.obsTab, true, false);
                    });

                    document.querySelectorAll('[data-obs-jump]').forEach((el) => {
                        el.addEventListener('click', (e) => {
                            if (e.metaKey || e.ctrlKey || e.shiftKey) return;
                            e.preventDefault();
                            activate(el.dataset.obsJump, true, true);
                        });
                    });
                })();
                </script>

            <?php } ?>

        </div>
    </div>
</section>

<script src="<?= asset('/assets/js/adminIndicators.js') ?>" defer></script>
