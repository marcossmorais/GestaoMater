<?php
// Boletim do aluno: nota de cada bimestre (0 a 10, recuperação aplicada), média do ano e faltas — regra do MATER
$rule = $this->view->rule;
$rows = $this->view->rows;
$fmt = function ($n) { return $n === null ? '–' : str_replace('.', ',', (string) round((float) $n, 1)); };
$counts = function ($unit) { return $unit['closed'] && !$unit['needsRecovery']; };
// Fund. 1: frequência geral em dias (titular); se especialistas lançaram chamadas, mostra também a coluna Faltas
$daily = $this->view->dailyAttendance ?? null;
$showAbsenceCol = $daily === null || (bool) array_filter($rows, function ($d) { return (int) $d['lessons'] > 0 || (int) $d['absences'] > 0; });
$pctText = function ($n) { return $n === null ? '–' : str_replace('.', ',', (string) round((float) $n, 1)) . '%'; };
$status = [
    'aprovado' => ['Aprovado', 'm-pill-ok'],
    'possivel' => ['Em andamento', 'm-pill-info'],
    'impossivel' => ['Atenção', 'm-pill-bad'],
    'recuperacao' => ['Recuperação', 'm-pill-warn'],
    'recFinal' => ['Rec. final', 'm-pill-warn'],
    'abaixo' => ['Abaixo da média', 'm-pill-bad'],
];
$pending = '<small class="m-bul-pending">pendente</small>';
?>

<div class="m-bulletin">

    <div class="m-page-head">
        <div>
            <h5>Boletim</h5>
            <p>Nota de cada bimestre de 0 a 10 (média das avaliações do bimestre; abaixo de <?= $fmt($rule['passing']) ?>, vale a maior nota entre o bimestre e a recuperação). Toque na matéria para ver as notas de cada AV, a recuperação e o simulador. Média do ano = soma dos <?= (int) $rule['units'] ?> bimestres ÷ <?= (int) $rule['units'] ?>; abaixo de <?= $fmt($rule['passing']) ?>, tem recuperação final e vale a maior nota.</p>
        </div>
        <a class="btn btn-primary" href="/portal-aluno/boletim/documento" target="_blank" rel="noopener"><i class="fas fa-file-download mr-2"></i>Baixar boletim</a>
    </div>

    <?php if (!$rows) { ?>
        <div class="m-empty">Nenhuma disciplina vinculada à sua turma.</div>
    <?php } else { ?>
        <?php if ($daily !== null) { ?>
            <p class="m-muted-note"><strong>Frequência: <?= $pctText($daily['attendance']) ?></strong> · <?= (int) $daily['absences'] ?> dia<?= (int) $daily['absences'] === 1 ? '' : 's' ?> de falta em <?= (int) $daily['days'] ?> dia<?= (int) $daily['days'] === 1 ? '' : 's' ?> letivo<?= (int) $daily['days'] === 1 ? '' : 's' ?><?= $daily['excused'] ? ' (' . (int) $daily['excused'] . ' abonado' . ((int) $daily['excused'] === 1 ? '' : 's') . ')' : '' ?>.</p>
        <?php } ?>
        <div class="m-bul-tools"><button type="button" class="btn btn-light" data-bul-all aria-expanded="false"><i class="fas fa-expand-alt mr-2" aria-hidden="true"></i><span>Expandir todas</span></button></div>
        <div class="m-overview-wrap">
            <table class="m-overview m-bulletin-table">
                <thead>
                    <tr>
                        <th rowspan="2">Matéria</th>
                        <?php for ($u = 1; $u <= $rule['units']; $u++) { ?><th colspan="2" class="m-bul-group"><?= $u ?>º bimestre</th><?php } ?>
                        <th rowspan="2">Média do ano</th>
                        <th rowspan="2">Rec. final</th>
                        <th rowspan="2">Média final</th>
                        <?php if ($showAbsenceCol) { ?><th rowspan="2">Faltas</th><?php } ?>
                        <th rowspan="2">Situação</th>
                    </tr>
                    <tr class="m-bul-sub">
                        <?php for ($u = 1; $u <= $rule['units']; $u++) { ?><th>Nota</th><th>Rec.</th><?php } ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $d) {
                        $sim = $d['simulation'];
                        $closedAll = count(array_filter($d['units'], $counts)) === (int) $rule['units'];
                        $final = $d['final'];
                        [$label, $pill] = $status[$d['situation']];
                    ?>
                        <tr class="<?= \App\Tools\Subject::css($d['discipline']) ?>">
                            <td data-label="Matéria"><button type="button" class="m-bul-toggle" data-bul-toggle aria-expanded="false"><i class="fas fa-chevron-right" aria-hidden="true"></i><i class="fas <?= \App\Tools\Subject::icon($d['discipline']) ?> m-subj-ico" aria-hidden="true"></i><?= htmlspecialchars($d['discipline']) ?></button></td>
                            <?php foreach ($d['units'] as $u => $unit) {
                                // nota = média das avaliações; a recuperação aparece ao lado e vale a maior
                                $low = $unit['average'] !== null && $unit['closed'] && $unit['average'] < $rule['passing'];
                            ?>
                                <td data-label="<?= $u ?>º bim." class="<?= $low ? 'is-low' : '' ?>"><?= $fmt($unit['average']) ?><?= $unit['average'] !== null && !$unit['closed'] ? '<sup>*</sup>' : '' ?></td>
                                <td data-label="Rec. <?= $u ?>º" class="m-bul-rec <?= $unit['recovered'] ? 'is-rec' : ($unit['recoveryTaken'] ? 'is-low' : '') ?>"><?= $unit['recoveryTaken'] ? $fmt($unit['recovery']) : ($unit['needsRecovery'] ? $pending : '–') ?></td>
                            <?php } ?>
                            <td data-label="Média do ano" class="<?= $closedAll && $final['eligible'] ? 'is-low' : '' ?>"><strong><?= $closedAll ? $fmt($sim['average']) : '–' ?></strong></td>
                            <td data-label="Rec. final" class="m-bul-rec <?= $final['recovered'] ? 'is-rec' : ($final['taken'] ? 'is-low' : '') ?>"><?= $final['taken'] ? $fmt($final['recovery']) : ($final['needs'] ? $pending : '–') ?></td>
                            <td data-label="Média final" class="<?= $final['passed'] === false ? 'is-low' : '' ?>"><strong><?= $final['passed'] === null ? '–' : $fmt($final['grade']) ?></strong></td>
                            <?php if ($showAbsenceCol) { ?><td data-label="Faltas"><?= $daily !== null && (int) $d['lessons'] === 0 && (int) $d['absences'] === 0 ? '–' : ((int) $d['absences'] . ($d['excused'] ? ' <small>(' . (int) $d['excused'] . ' abon.)</small>' : '')) ?></td><?php } ?>
                            <td data-label="Situação"><span class="m-pill <?= $pill ?>"><?= $label ?></span></td>
                        </tr>
                        <tr class="m-bul-detail <?= \App\Tools\Subject::css($d['discipline']) ?>" hidden>
                            <td colspan="<?= 2 * (int) $rule['units'] + ($showAbsenceCol ? 6 : 5) ?>">
                                <div data-perf='<?= htmlspecialchars(json_encode(['units' => array_map(function ($unit) use ($counts) { return $counts($unit) ? $unit['grade'] : null; }, $d['units'])]), ENT_QUOTES) ?>'>
                                    <table class="m-bul-exams">
                                        <thead>
                                            <tr>
                                                <th>Bim.</th>
                                                <?php for ($i = 1; $i <= (int) $d['perBimester']; $i++) { ?><th>AV<?= $i ?></th><?php } ?>
                                                <th>Rec.</th>
                                                <th>Nota</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($d['units'] as $u => $unit) {
                                                $list = $this->view->exams[(int) $d['id']][$u] ?? [];
                                                $regular = array_values(array_filter($list, function ($e) { return !$e->recovery; }));
                                                $recovery = array_values(array_filter($list, function ($e) { return $e->recovery && empty($e->final); }))[0] ?? null;
                                                $cell = function ($e) use ($fmt, $rule) {
                                                    $types = $e ? \App\Models\TeacherStudent\Gradebook::typeLabels($e->types ?? '') : '';
                                                    $low = $e && $e->grade !== null && $e->grade < $rule['passing'];
                                                    return '<td class="' . ($low ? 'is-low' : '') . '" title="' . htmlspecialchars($e ? trim($types . ' · ' . $e->date, ' ·') : 'Ainda não aplicada') . '">' . ($e ? $fmt($e->grade) : '–') . '</td>';
                                                };
                                            ?>
                                                <tr>
                                                    <th>B<?= (int) $u ?></th>
                                                    <?php for ($i = 0; $i < (int) $d['perBimester']; $i++) echo $cell($regular[$i] ?? null); ?>
                                                    <?= $cell($recovery) ?>
                                                    <td class="m-bul-final <?= $unit['grade'] !== null && $unit['grade'] < $rule['passing'] ? 'is-low' : '' ?>"><?= $fmt($unit['grade']) ?></td>
                                                </tr>
                                            <?php }
                                            $finalExam = null;
                                            foreach ($this->view->exams[(int) $d['id']] ?? [] as $list) foreach ($list as $e) if (!empty($e->final)) $finalExam = $e;
                                            if ($finalExam || $final['eligible']) { ?>
                                                <tr class="m-bul-final-row">
                                                    <th>Final</th>
                                                    <td colspan="<?= (int) $d['perBimester'] + 1 ?>" class="text-left"><?= $finalExam ? 'Recuperação final · ' . htmlspecialchars((string) $finalExam->date) : 'Recuperação final · data a definir' ?></td>
                                                    <td class="m-bul-final <?= $final['taken'] && $final['recovery'] < $rule['passing'] ? 'is-low' : '' ?>"><?= $final['taken'] ? $fmt($final['recovery']) : '–' ?></td>
                                                </tr>
                                            <?php } ?>
                                        </tbody>
                                    </table>
                                    <?php $studentExams = $this->view->studentExams; require __DIR__ . '/gradeSimulators.php'; ?>
                                </div>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
        <p class="m-muted-note mt-2 mb-0">Nota = média das avaliações do bimestre · Rec. = recuperação (vale a maior) · <sup>*</sup> parcial (faltam avaliações) · em vermelho: abaixo de <?= $fmt($rule['passing']) ?></p>
    <?php } ?>

</div>
