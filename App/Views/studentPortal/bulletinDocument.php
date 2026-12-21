<?php
require __DIR__ . '/../../config/variables.php';

$enrollment = $this->view->enrollment;
$rule = $this->view->rule;
$rows = $this->view->rows;
$fmt = function ($n) { return $n === null ? '–' : str_replace('.', ',', (string) round((float) $n, 1)); };
$statusText = ['aprovado' => 'Média atingida', 'possivel' => 'Em andamento', 'impossivel' => 'Abaixo da média',
               'recuperacao' => 'Em recuperação', 'recFinal' => 'Recuperação final', 'abaixo' => 'Abaixo da média'];
// Fund. 1: frequência geral em dias (titular); com chamadas de especialistas, mostra também a coluna Faltas
$daily = $this->view->dailyAttendance ?? null;
$showAbsenceCol = $daily === null || (bool) array_filter($rows, function ($d) { return (int) $d['lessons'] > 0 || (int) $d['absences'] > 0; });

$docTitle = 'Boletim — ' . $enrollment->name;
$docHeading = 'Boletim escolar · ' . $enrollment->school_year;
$docPrintLabel = 'Imprimir / salvar PDF';
require __DIR__ . '/documentHead.php';
?>

        <div class="meta">
            <div><span>Aluno(a)</span><strong><?= htmlspecialchars($enrollment->name) ?></strong></div>
            <div><span>Turma</span><?= htmlspecialchars($enrollment->acronym_series) ?> <?= htmlspecialchars($enrollment->ballot) ?> · <?= htmlspecialchars($enrollment->course_name) ?></div>
            <div><span>Turno</span><?= htmlspecialchars($enrollment->shift) ?></div>
            <div><span>Matrícula</span><?= (int) $enrollment->enrollment_id ?></div>
            <?php if ($daily !== null) { ?>
                <div><span>Frequência</span><?= $daily['attendance'] === null ? '–' : $fmt($daily['attendance']) . '%' ?> · <?= (int) $daily['absences'] ?> dia(s) de falta em <?= (int) $daily['days'] ?> letivo(s)<?= $daily['excused'] ? ', ' . (int) $daily['excused'] . ' abonado(s)' : '' ?></div>
            <?php } ?>
        </div>

        <div>
            <table class="sheet-table sheet-bulletin">
                <thead>
                    <tr>
                        <th rowspan="2">Disciplina</th>
                        <?php for ($u = 1; $u <= $rule['units']; $u++) { ?><th colspan="2"><?= $u ?>º bim.</th><?php } ?>
                        <th rowspan="2">Média do ano</th>
                        <th rowspan="2">Rec. final</th>
                        <th rowspan="2">Média final</th>
                        <?php if ($showAbsenceCol) { ?><th rowspan="2">Faltas (abonadas)</th><?php } ?>
                        <th rowspan="2">Situação</th>
                    </tr>
                    <tr>
                        <?php for ($u = 1; $u <= $rule['units']; $u++) { ?><th>Nota</th><th>Rec.</th><?php } ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $d) { ?>
                        <tr>
                            <td><?= htmlspecialchars($d['discipline']) ?></td>
                            <?php foreach ($d['units'] as $unit) { ?>
                                <td class="<?= $unit['average'] !== null && $unit['closed'] && $unit['average'] < $rule['passing'] ? 'low' : '' ?>"><?= $unit['average'] === null ? '–' : $fmt($unit['average']) . (!$unit['closed'] ? ' <small>*</small>' : '') ?></td>
                                <td><?= $unit['recoveryTaken'] ? $fmt($unit['recovery']) : '–' ?></td>
                            <?php } ?>
                            <td><?= $d['simulation']['missing'] ? '–' : $fmt($d['simulation']['average']) ?></td>
                            <td><?= $d['final']['taken'] ? $fmt($d['final']['recovery']) : '–' ?></td>
                            <td class="<?= $d['final']['passed'] === false ? 'low' : '' ?>"><?= $d['final']['passed'] === null ? '–' : $fmt($d['final']['grade']) ?></td>
                            <?php if ($showAbsenceCol) { ?><td><?= $daily !== null && (int) $d['lessons'] === 0 && (int) $d['absences'] === 0 ? '–' : ((int) $d['absences'] . ' (' . (int) $d['excused'] . ')') ?></td><?php } ?>
                            <td><?= $statusText[$d['situation']] ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
        <p class="rule"><?= htmlspecialchars((string) $rule['units']) ?> bimestres; nota do bimestre = média das avaliações do bimestre (0 a <?= $fmt($rule['maxPerUnit']) ?>); média <?= $fmt($rule['passing']) ?> por bimestre. Rec. = recuperação do bimestre (vale a maior entre ela e a nota). * = parcial. Média do ano = soma dos <?= htmlspecialchars((string) $rule['units']) ?> bimestres ÷ <?= htmlspecialchars((string) $rule['units']) ?> (precisa de <?= $fmt($rule['passing']) ?>); aparece quando os <?= htmlspecialchars((string) $rule['units']) ?> bimestres fecham; abaixo de <?= $fmt($rule['passing']) ?>, há recuperação final e a média final é a maior entre as duas. Faltas são informativas e não entram na nota.</p>

        <footer>
            <div>
                Documento emitido eletronicamente em <?= date('d/m/Y') ?>.<br>
                Código de validação: <span class="code"><?= htmlspecialchars($this->view->authCode) ?></span><br>
                Confira em <?= htmlspecialchars($this->view->validationUrl) ?>
            </div>
            <div class="qr" aria-label="QR code de validação"><?= $this->view->qrSvg ?></div>
        </footer>
<?php require __DIR__ . '/documentFoot.php'; ?>
