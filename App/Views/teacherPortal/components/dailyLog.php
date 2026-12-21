<?php
// Fund. 1: diário do dia da turma (titular). Usa $this->view->logDate, log, recentLogs, dayPlans e daily.
// Etapa 5: os planos do dia aparecem em cartões só leitura e as habilidades deles já vão no registro; o lápis abre a edição.
$log = $this->view->log;
$logDate = $this->view->logDate;
$dayPlans = $this->view->dayPlans ?? [];
$planCodes = array_values(array_unique(array_filter(array_map(function ($p) {
    return preg_match('/^(EI|EF|EM)\d{2}[A-Z]{2,3}\d{2,3}$/', (string) $p->bncc_code) ? $p->bncc_code : null;
}, $dayPlans))));
$planCodes = array_slice($planCodes, 0, \App\Models\TeacherStudent\DailyLog::MAX_CODES);
// etapa 8: frases prontas das disciplinas do dia (as dos planos; sem plano, todas as do titular)
$phraseDisciplines = $dayPlans
    ? array_values(array_unique(array_map(function ($p) { return (int) $p->discipline_id; }, $dayPlans)))
    : ($this->view->homeroomDisciplines ?? []);
$weekdayNames = [1 => 'segunda', 2 => 'terça', 3 => 'quarta', 4 => 'quinta', 5 => 'sexta', 6 => 'sábado', 7 => 'domingo'];
$logLink = function ($date) { return '/portal-docente/turma?id=' . (int) $this->view->classId . '&ver=diario&data=' . rawurlencode($date); };
// dias pendentes (outros dias além do que já está aberto na tela)
$pendingRecordDates = array_values(array_filter($this->view->pendingRecordDates ?? [], function ($d) use ($logDate) { return $d !== $logDate; }));
$shortPending = array_map(function ($d) { return date('d/m', strtotime($d)); }, $pendingRecordDates);
?>

<div class="m-dlog" data-dlog data-class-id="<?= (int) $this->view->classId ?>" data-date="<?= htmlspecialchars($logDate) ?>"
     data-codes="<?= htmlspecialchars(json_encode($log ? $log->codes : $planCodes)) ?>">

    <?php if ($pendingRecordDates) {
        $firstPending = $pendingRecordDates[0];
        $shown = array_slice($shortPending, 0, 5);
        $extra = count($shortPending) - count($shown);
        $datesText = implode(', ', $shown) . ($extra > 0 ? " e mais {$extra}" : '');
    ?>
        <div class="m-saved-banner m-sub-banner" data-dlog-pending>
            <i class="fas fa-clock" aria-hidden="true"></i>
            <span>
                <strong>Você tem <?= count($pendingRecordDates) === 1 ? '1 dia em pendência' : count($pendingRecordDates) . ' dias em pendência' ?> para registrar:</strong>
                <?= htmlspecialchars($datesText) ?>.
            </span>
            <a class="btn btn-primary btn-sm" href="<?= htmlspecialchars($logLink($firstPending)) ?>" data-dlog-pending-cta>Registre agora</a>
        </div>
    <?php } ?>

    <form class="card m-panel m-lesson-form" data-dlog-form novalidate>

        <div class="m-lesson-row">
            <label class="m-att-field">
                <span class="m-att-label">Dia</span>
                <input type="date" class="form-control" name="date" value="<?= htmlspecialchars($logDate) ?>" max="<?= date('Y-m-d') ?>" <?= $this->view->daily['from'] !== null ? 'min="' . htmlspecialchars($this->view->daily['from']) . '"' : '' ?> data-dlog-date required>
            </label>
            <p class="m-dlog-status" data-dlog-status>
                <?php if ($log) { ?>
                    <i class="fas fa-check-circle"></i> Registrado por <?= htmlspecialchars($log->teacher) ?> em <?= htmlspecialchars($log->updated_at) ?>. Salvar de novo corrige.
                <?php } else { ?>
                    <i class="far fa-circle"></i> Ainda sem diário neste dia.
                <?php } ?>
            </p>
        </div>

        <?php if ($dayPlans) { ?>
            <div class="m-ls-plan m-dlog-planned" data-dlog-planned>
                <div class="m-ls-plan-head">
                    <span class="m-att-label"><i class="fas fa-clipboard-check mr-1" aria-hidden="true"></i>Planejado para o dia</span>
                    <button type="button" class="m-icon-btn" data-dlog-edit aria-label="Editar as habilidades do registro" title="Editar as habilidades do registro"><i class="fas fa-pen"></i></button>
                </div>
                <div class="m-dlog-plans">
                    <?php foreach ($dayPlans as $p) { ?>
                        <div class="m-dlog-plan">
                            <strong><?= htmlspecialchars($p->discipline) ?></strong>
                            <p><b><?= htmlspecialchars($p->title) ?></b></p>
                            <?php if ($p->bncc_code || $p->bncc_skill) { ?><p><span class="m-lesson-code-tag"><?= htmlspecialchars($p->bncc_code ?: 'BNCC') ?></span> <?= htmlspecialchars((string) $p->bncc_skill) ?></p><?php } ?>
                        </div>
                    <?php } ?>
                </div>
                <p class="m-ls-plan-foot" data-dlog-planned-foot><?= $log ? 'As habilidades salvas estão no registro.' : 'As habilidades do plano já vão no registro.' ?> Mudou algo? Toque no lápis. O plano continua como estava.</p>
            </div>
        <?php } ?>

        <label class="m-att-field">
            <span class="m-att-label"><?= $dayPlans ? 'Resumo do dia' : 'O que foi trabalhado no dia' ?></span>
            <textarea class="form-control" name="text" rows="7" maxlength="<?= \App\Models\TeacherStudent\DailyLog::MAX_TEXT ?>" required
                data-phrase-disciplines="<?= htmlspecialchars(json_encode($phraseDisciplines)) ?>"
                placeholder="Ex.: Português — leitura do conto e reconto oral; Matemática — problemas de adição com reagrupamento; Ciências — ciclo da água com experimento."><?= htmlspecialchars($log ? $log->text : '') ?></textarea>
        </label>

        <div class="m-att-field m-bncc" data-dlog-bncc <?= $dayPlans ? 'hidden' : '' ?>>
            <label class="m-att-label" for="dailyBnccSearch">Habilidades BNCC <small>(opcional, até <?= \App\Models\TeacherStudent\DailyLog::MAX_CODES ?>; busque por palavra ou código)</small></label>
            <input type="search" id="dailyBnccSearch" class="form-control" data-bncc-search placeholder="Ex.: leitura, adição, EF03MA…" autocomplete="off" aria-controls="dailyBnccResults">
            <ul class="m-bncc-results" id="dailyBnccResults" data-bncc-results hidden></ul>
            <div class="m-att-subjects-list m-dlog-codes" data-dlog-codes aria-live="polite"></div>
        </div>

        <div class="m-att-bar">
            <div class="m-att-bar-count"><span class="m-att-count" data-dlog-hint>Escreva o que foi trabalhado no dia</span></div>
            <button type="submit" class="btn btn-primary m-att-save" data-dlog-save>
                <i class="fas fa-check mr-2"></i><span>Salvar diário</span>
            </button>
        </div>
    </form>

    <div class="card m-panel mt-3">
        <div class="m-panel-head"><h6>Últimos 14 dias</h6></div>
        <?php if (!$this->view->recentLogs) { ?>
            <div class="m-empty">Nenhuma chamada ou diário nos últimos 14 dias.</div>
        <?php } else { ?>
            <ul class="m-todo">
                <?php foreach ($this->view->recentLogs as $day) { $done = $day->text !== null; ?>
                    <li><a href="<?= htmlspecialchars($logLink($day->date)) ?>" <?= $day->date === $logDate ? 'aria-current="date"' : '' ?>>
                        <i class="fas <?= $done ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
                        <span>
                            <strong><?= htmlspecialchars($day->short_date) ?> · <?= htmlspecialchars((string) $weekdayNames[(int) $day->weekday]) ?></strong>
                            <small><?= $done ? htmlspecialchars(mb_strimwidth($day->text, 0, 90, '…')) : 'Chamada feita, sem diário' ?></small>
                        </span>
                    </a></li>
                <?php } ?>
            </ul>
        <?php } ?>
    </div>
</div>
