<?php
require __DIR__ . '/components/helpers.php';

$summary = $this->view->summary;
$rule = $this->view->rule;
$class = $this->view->class;
$query = $this->view->query;
$passing = $rule['passing'];

$filterAction = '/admin/observabilidade/turma';
$filterHidden = array_filter(['id' => $class['id'], 'etapa' => $this->view->filters['stage'], 'ver' => $this->view->tab !== 'alunos' ? $this->view->tab : null]);
$filterShift = false;
$tabUrl = function ($tab) use ($query, $class) {
    return '/admin/observabilidade/turma?' . http_build_query(['id' => $class['id']] + $query + array_filter(['ver' => $tab]));
};
$stageShort = \App\Models\Admin\Observability::STAGES[$class['stage']]['short'] ?? '';

$tds = array_values($summary['disciplineClasses']);
// professores da turma (o titular do Fund. 1 primeiro)
$classTeachers = [];
foreach ($tds as $t) {
    $id = $t['teacherId'];
    if (!isset($classTeachers[$id])) $classTeachers[$id] = ['id' => $id, 'name' => $t['teacher'], 'homeroom' => false, 'disciplines' => []];
    $classTeachers[$id]['disciplines'][] = $t['discipline'];
    if (!empty($t['homeroom'])) $classTeachers[$id]['homeroom'] = true;
}
uasort($classTeachers, function ($a, $b) { return [$b['homeroom'], $a['name']] <=> [$a['homeroom'], $b['name']]; });

$low = function ($grade) use ($passing) {
    return $grade !== null && $grade < $passing - 0.0001 ? 'is-low' : '';
};
?>

<section id="observability">
    <div class="row main-container">
        <div class="col-lg-11 mx-auto">

            <div class="m-page-head">
                <div>
                    <a href="/admin/observabilidade?<?= htmlspecialchars(http_build_query($query)) ?>" class="m-obs-back"><i class="fas fa-arrow-left mr-2"></i>Turmas</a>
                    <h5><?= htmlspecialchars($class['label']) ?><?= $stageShort ? ' <span class="m-pill m-pill-info">' . htmlspecialchars($stageShort) . '</span>' : '' ?></h5>
                </div>
                <div class="m-actions">
                    <button type="button" class="btn btn-primary" data-class-profile="<?= (int) $class['id'] ?>"><i class="fas fa-sliders-h mr-2" aria-hidden="true"></i>Gerenciar turma</button>
                    <a class="btn btn-light" href="/admin/avaliacoes?turma=<?= (int) $class['id'] ?>"><i class="fas fa-marker mr-2" aria-hidden="true"></i>Avaliações da turma</a>
                    <a class="btn btn-light" href="<?= htmlspecialchars($tabUrl('carometro'), ENT_QUOTES) ?>"><i class="fas fa-portrait mr-2" aria-hidden="true"></i>Carômetro</a>
                </div>
            </div>

            <div class="mb-3">
                <?php require __DIR__ . '/components/filters.php' ?>
            </div>

            <div class="m-kpis m-obs-kpis">
                <div class="card m-kpi">
                    <div class="m-kpi-icon"><i class="fas fa-user-graduate"></i></div>
                    <div><div class="m-kpi-label">Alunos ativos</div><div class="m-kpi-value"><?= htmlspecialchars((string) $class['students']) ?></div></div>
                </div>
                <div class="card m-kpi">
                    <div class="m-kpi-icon"><i class="fas fa-chart-bar"></i></div>
                    <div><div class="m-kpi-label">Média da turma</div><div class="m-kpi-value <?= $low($class['average']) ?>"><?= obsGrade($class['average']) ?></div></div>
                </div>
                <div class="card m-kpi">
                    <div class="m-kpi-icon"><i class="fas fa-calendar-check"></i></div>
                    <div><div class="m-kpi-label">Frequência</div><div class="m-kpi-value"><?= obsPct($class['attendance']) ?></div></div>
                </div>
                <div class="card m-kpi">
                    <div class="m-kpi-icon"><i class="fas fa-exclamation-triangle"></i></div>
                    <div><div class="m-kpi-label">Em risco</div><div class="m-kpi-value"><?= htmlspecialchars((string) $class['atRisk']) ?></div></div>
                </div>
                <div class="card m-kpi">
                    <div class="m-kpi-icon"><i class="fas fa-clipboard-list"></i></div>
                    <div><div class="m-kpi-label">Ocorrências</div><div class="m-kpi-value"><?= htmlspecialchars((string) $class['occurrences']) ?><?= $class['pendingAck'] ? '<span class="m-kpi-extra m-obs-warn">' . $class['pendingAck'] . ' sem ciência</span>' : '' ?></div></div>
                </div>
            </div>

            <nav class="m-obs-tabs" aria-label="Visões da turma">
                <a href="<?= htmlspecialchars($tabUrl(null)) ?>" class="<?= $this->view->tab === 'alunos' ? 'is-active' : '' ?>" <?= $this->view->tab === 'alunos' ? 'aria-current="page"' : '' ?>><i class="fas fa-table"></i>Desempenho</a>
                <a href="<?= htmlspecialchars($tabUrl('frequencia')) ?>" class="<?= $this->view->tab === 'frequencia' ? 'is-active' : '' ?>" <?= $this->view->tab === 'frequencia' ? 'aria-current="page"' : '' ?>><i class="fas fa-calendar-check"></i>Frequência</a>
                <a href="<?= htmlspecialchars($tabUrl('carometro')) ?>" class="<?= $this->view->tab === 'carometro' ? 'is-active' : '' ?>" <?= $this->view->tab === 'carometro' ? 'aria-current="page"' : '' ?>><i class="fas fa-portrait"></i>Carômetro</a>
            </nav>

            <?php if ($this->view->tab === 'carometro') { $roster = $this->view->roster; $rosterUnity = $this->view->openUnits; ?>

                <?php require __DIR__ . '/components/roster.php' ?>

            <?php } elseif ($this->view->tab === 'frequencia') {
                $mx = $this->view->matrix;
                $monthNames = ['', 'Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
                $fmtMonth = function ($ym) use ($monthNames) {
                    [$y, $m] = explode('-', $ym);
                    return ($monthNames[(int) $m] ?? $m) . '/' . $y;
                };
            ?>

                <div class="card m-panel">
                    <div class="m-table-head">
                        <h6>Frequência · <?= htmlspecialchars($fmtMonth($mx['month']), ENT_QUOTES) ?></h6>
                        <form class="m-table-tools" method="get" action="/admin/observabilidade/turma">
                            <input type="hidden" name="id" value="<?= (int) $class['id'] ?>">
                            <input type="hidden" name="ver" value="frequencia">
                            <?php if ($mx['months']) { ?>
                                <select class="form-control custom-select" name="mes" aria-label="Mês" onchange="this.form.submit()">
                                    <?php foreach ($mx['months'] as $ym) { ?>
                                        <option value="<?= htmlspecialchars($ym, ENT_QUOTES) ?>" <?= $ym === $mx['month'] ? 'selected' : '' ?>><?= htmlspecialchars($fmtMonth($ym), ENT_QUOTES) ?></option>
                                    <?php } ?>
                                </select>
                            <?php } ?>
                            <?php if (!$mx['daily'] && $mx['disciplines']) { ?>
                                <select class="form-control custom-select" name="dc" aria-label="Disciplina" onchange="this.form.submit()">
                                    <option value="0">Todas as disciplinas</option>
                                    <?php foreach ($mx['disciplines'] as $d) { ?>
                                        <option value="<?= (int) $d->id ?>" <?= (int) $d->id === (int) $mx['selectedDc'] ? 'selected' : '' ?>><?= htmlspecialchars($d->name, ENT_QUOTES) ?></option>
                                    <?php } ?>
                                </select>
                            <?php } ?>
                        </form>
                    </div>

                    <?php if (!$mx['students'] || !$mx['dates']) { ?>
                        <div class="m-empty"><p>Nenhuma chamada registrada neste mês.</p></div>
                    <?php } else { ?>
                        <div class="m-obs-scroll">
                            <table class="m-att-matrix">
                                <thead>
                                    <tr>
                                        <th>Aluno</th>
                                        <?php foreach ($mx['dates'] as $d) { ?>
                                            <th title="<?= date('d/m/Y', strtotime($d)) ?>"><?= date('d/m', strtotime($d)) ?></th>
                                        <?php } ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($mx['students'] as $st) { $eid = (int) $st->id; ?>
                                        <tr>
                                            <td><a class="m-obs-link" href="/admin/observabilidade/aluno?id=<?= $eid ?>"><?= htmlspecialchars($st->name, ENT_QUOTES) ?></a></td>
                                            <?php foreach ($mx['dates'] as $d) {
                                                $state = $mx['cells'][$eid][$d] ?? 'none';
                                                if ($state === 'present') {
                                                    echo '<td><span class="m-att-dot is-present" title="Presente"><i class="fas fa-check" aria-hidden="true"></i></span></td>';
                                                } elseif ($state === 'absent') {
                                                    echo '<td><span class="m-att-dot is-absent" title="Falta"><i class="fas fa-times" aria-hidden="true"></i></span></td>';
                                                } elseif ($state === 'partial') {
                                                    [$missed, $total] = $mx['partial'][$eid][$d];
                                                    echo '<td><span class="m-att-dot is-partial" title="Faltou ' . (int) $missed . ' de ' . (int) $total . ' aulas">' . (int) $missed . '/' . (int) $total . '</span></td>';
                                                } elseif ($state === 'excused') {
                                                    echo '<td><span class="m-att-dot is-excused" title="Abonada">A</span></td>';
                                                } else {
                                                    echo '<td><span class="m-att-dot is-none">—</span></td>';
                                                }
                                            } ?>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="m-att-legend">
                            <span><i class="m-att-dot is-present"><i class="fas fa-check"></i></i> Presente</span>
                            <span><i class="m-att-dot is-absent"><i class="fas fa-times"></i></i> Falta</span>
                            <span><i class="m-att-dot is-excused">A</i> Abonada</span>
                            <?php if (!$mx['daily'] && !$mx['selectedDc']) { ?><span><i class="m-att-dot is-partial">1/5</i> Faltou parte das aulas do dia</span><?php } ?>
                        </div>
                    <?php } ?>
                </div>

            <?php } else { ?>

            <div class="card m-panel">
                <div class="m-panel-head"><h6>Professores</h6></div>
                <ul class="m-class-teachers">
                    <?php foreach ($classTeachers as $ct) { ?>
                        <li>
                            <a class="m-obs-link" href="/admin/observabilidade/professor?id=<?= (int) $ct['id'] ?>"><?= htmlspecialchars($ct['name']) ?></a>
                            <?php if ($ct['homeroom']) { ?><span class="m-pill m-pill-info">Titular</span><?php } ?>
                            <small class="m-obs-note"><?= htmlspecialchars(implode(', ', $ct['disciplines'])) ?></small>
                            <a class="btn btn-light btn-sm ml-auto" href="/admin/mural?professor=<?= (int) $ct['id'] ?>" aria-label="Mensagem direta para <?= htmlspecialchars($ct['name']) ?>"><i class="fas fa-envelope"></i></a>
                        </li>
                    <?php } ?>
                </ul>
            </div>

            <div class="card m-panel">
                <div class="m-panel-head"><h6>Disciplinas</h6></div>
                <div class="m-obs-scroll"><table class="m-obs-table">
                    <thead>
                        <tr><th>Disciplina</th><th>Professor</th><th>Média</th><th>Abaixo da média</th><th>Chamadas</th><th>Última chamada</th><th>Avaliações</th><th>Notas pendentes</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tds as $t) { ?>
                            <tr>
                                <td data-label="Disciplina"><?= htmlspecialchars($t['discipline']) ?></td>
                                <td data-label="Professor"><button type="button" class="m-obs-link" data-teacher-profile="<?= htmlspecialchars((string) $t['teacherId']) ?>"><?= htmlspecialchars($t['teacher']) ?></button> <a class="m-obs-link m-obs-mail" href="/admin/mural?professor=<?= (int) $t['teacherId'] ?>" title="Mensagem direta para <?= htmlspecialchars($t['teacher']) ?>" aria-label="Mensagem direta para <?= htmlspecialchars($t['teacher']) ?>"><i class="fas fa-envelope"></i></a></td>
                                <td data-label="Média" class="<?= $low($t['average']) ?>"><?= obsGrade($t['average']) ?></td>
                                <td data-label="Abaixo da média"><?= obsPct($t['belowShare']) ?></td>
                                <td data-label="Chamadas"><?= htmlspecialchars((string) $t['lessons']) ?> de <?= htmlspecialchars((string) $t['expected']) ?> <small class="m-obs-note"><?= obsPct($t['callShare']) ?></small></td>
                                <td data-label="Última chamada"><?= $t['lastCall'] ?: '—' ?></td>
                                <td data-label="Avaliações"><?= htmlspecialchars((string) $t['exams']) ?> de <?= htmlspecialchars((string) $t['expectedExams']) ?></td>
                                <td data-label="Notas pendentes"><?= htmlspecialchars((string) $t['pendingGrades']) ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table></div>
            </div>

            <div class="card m-panel">
                <div class="m-panel-head"><h6>Alunos</h6></div>

                <?php if (!$this->view->students) { ?>
                    <div class="m-empty"><p>Nenhum aluno ativo nesta turma.</p></div>
                <?php } else { ?>
                    <div class="m-obs-scroll"><table class="m-obs-table">
                        <thead>
                            <tr>
                                <th>Aluno</th><th>Boletim</th><th>Situação</th><th>Média</th><th>Disciplinas abaixo</th><th>Frequência</th><th>Faltas</th><th>Ocorrências</th>
                                <?php foreach ($tds as $t) { ?><th class="m-obs-discipline" title="<?= htmlspecialchars($t['discipline']) ?>"><?= htmlspecialchars(mb_substr($t['discipline'], 0, 4)) ?></th><?php } ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($this->view->students as $s) { ?>
                                <tr>
                                    <td data-label="Aluno"><a class="m-obs-link" href="/admin/observabilidade/aluno?id=<?= (int) $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></a></td>
                                    <td data-label="Boletim"><a class="btn btn-light btn-sm" href="/admin/observabilidade/aluno/boletim?id=<?= (int) $s['id'] ?>" target="_blank" rel="noopener" aria-label="Boletim de <?= htmlspecialchars($s['name']) ?> (abre para imprimir ou salvar em PDF)"><i class="fas fa-file-pdf"></i></a></td>
                                    <td data-label="Situação">
                                        <?php if ($s['atRisk']) { ?>
                                            <span class="m-pill m-pill-bad"><?= $s['below'] ? 'Nota' : '' ?><?= $s['below'] && $s['lowAttendance'] ? ' e ' : '' ?><?= $s['lowAttendance'] ? 'Frequência' : '' ?></span>
                                        <?php } elseif ($s['average'] === null) { ?>
                                            <span class="m-pill m-pill-info">Sem notas</span>
                                        <?php } else { ?>
                                            <span class="m-pill m-pill-ok">Regular</span>
                                        <?php } ?>
                                    </td>
                                    <td data-label="Média" class="<?= $low($s['average']) ?>"><?= obsGrade($s['average']) ?></td>
                                    <td data-label="Disciplinas abaixo"><?= htmlspecialchars((string) $s['below']) ?></td>
                                    <td data-label="Frequência" class="<?= $s['lowAttendance'] ? 'is-low' : '' ?>"><?= obsPct($s['attendance']) ?></td>
                                    <td data-label="Faltas"><?= htmlspecialchars((string) $s['absenceTotal']) ?></td>
                                    <td data-label="Ocorrências"><?= htmlspecialchars((string) $s['occurrences']) ?><?= $s['pendingAck'] ? ' <small class="m-obs-note">' . $s['pendingAck'] . ' sem ciência</small>' : '' ?></td>
                                    <?php foreach ($tds as $t) { $g = $s['grades'][$t['id']] ?? null; ?>
                                        <td data-label="<?= htmlspecialchars($t['discipline']) ?>" class="m-obs-discipline <?= $low($g) ?>"><?= obsGrade($g) ?></td>
                                    <?php } ?>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table></div>
                <?php } ?>
            </div>

            <?php } ?>

            <?php require __DIR__ . '/components/profileModals.php' ?>

        </div>
    </div>
</section>
