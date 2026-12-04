<?php
// Coordenação: página do professor em abas (resumo com indicadores, planejamento com revisão, registros, notas e
// notificações) e chamada de atenção — etapas 3 e 4 de docs/PLANO_COORDENACAO.md
use App\Models\Admin\PlanReview;
use App\Models\Teacher\Notification;
use App\Tools\TeacherIndicators as Ind;

require __DIR__ . '/components/helpers.php';

$t = $this->view->teacher;
$tab = $this->view->tab;
$view = $this->view->view;
$total = $this->view->indicators['total'] ?? null;
$monday = $this->view->monday;
$counts = $this->view->counts;
$activities = $this->view->activities;
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES); };
$br = function ($ymd) { return date('d/m', strtotime($ymd)); };
$weekNames = ['', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado', 'Domingo'];
$url = function (array $q) use ($t, $tab) { return '/admin/observabilidade/professor?' . http_build_query(['id' => $t->id, 'aba' => $tab] + $q); };
$tabUrl = function ($to, array $q = []) use ($t) { return '/admin/observabilidade/professor?' . http_build_query(['id' => $t->id, 'aba' => $to] + $q); };
$lvl = function ($kind, $value) { $l = Ind::level($kind, $value); return $l ? 'is-' . $l : ''; };
$plural = function ($n, $one, $many) { return (int) $n . ' ' . ((int) $n === 1 ? $one : $many); };

// dia => planos e registros sem plano
$days = [];
foreach ($this->view->plans as $p) $days[$p->date]['plans'][] = $p;
foreach ($this->view->records as $r) $days[$r->date]['records'][] = $r;
ksort($days);

$labelOf = [];
foreach ($this->view->assignments as $a) {
    $labelOf['dc' . $a->dc] = $a->class_label . ' · ' . $a->discipline;
    $labelOf['class' . $a->class_id] = $a->class_label;
}
$waitingThisWeek = array_map(function ($p) { return (int) $p->id; }, array_filter($this->view->plans, function ($p) { return $p->status === 'aguardando'; }));

// sugestões de texto da chamada de atenção a partir da sequência
$late = ['atraso_planejamento' => [], 'atraso_registro' => []];
foreach ($this->view->units as $u) {
    if ($u['nextPlan'] && $u['nextPlan'] <= date('Y-m-d', strtotime('+1 day'))) $late['atraso_planejamento'][] = $u['label'] . ' (desde ' . $br($u['nextPlan']) . ')';
    if ($u['nextRecord'] && $u['nextRecord'] < date('Y-m-d')) $late['atraso_registro'][] = $u['label'] . ' (desde ' . $br($u['nextRecord']) . ')';
}
$suggest = [
    'atraso_planejamento' => 'Seu planejamento está atrasado' . ($late['atraso_planejamento'] ? ': ' . implode('; ', $late['atraso_planejamento']) : '') . '. Por favor, coloque em dia.',
    'atraso_registro' => 'Há aulas sem registro' . ($late['atraso_registro'] ? ': ' . implode('; ', $late['atraso_registro']) : '') . '. Por favor, registre.',
    'atraso_notas' => 'Há notas pendentes de lançamento' . (!empty($total['openExams']) ? ' (' . $plural($total['pendingGrades'], 'nota', 'notas') . ' em ' . $plural($total['openExams'], 'avaliação', 'avaliações') . ')' : '') . '. Por favor, lance as notas das avaliações.',
    'atencao' => '',
];
?>

<section id="teacherReview" data-teacher="<?= (int) $t->id ?>">
    <div class="row main-container">
        <div class="col-lg-11 mx-auto">

            <div class="m-page-head">
                <div>
                    <a href="/admin/observabilidade?aba=professores" class="m-obs-back"><i class="fas fa-arrow-left mr-2"></i>Observabilidade</a>
                    <h5><?= $h($t->name) ?></h5>
                    <p><?= count($this->view->assignments) ?> turma(s)/disciplina(s): <?= $h(implode(', ', array_unique(array_map(function ($a) { return $a->class_label . ' ' . $a->discipline; }, $this->view->assignments)))) ?></p>
                </div>
                <div class="m-review-head-actions">
                    <button type="button" class="btn btn-primary" data-review-attention-open aria-expanded="false"><i class="fas fa-bell mr-2"></i>Chamada de atenção</button>
                    <a class="btn btn-light" href="/admin/mural?professor=<?= (int) $t->id ?>"><i class="fas fa-envelope mr-2"></i>Mensagem no mural</a>
                </div>
            </div>

            <form class="card m-panel m-review-attention" data-review-attention hidden novalidate>
                <h6>Chamada de atenção para <?= $h($t->name) ?></h6>
                <p class="m-obs-help">Vai como notificação no sininho do professor (não aparece no mural) e fica registrada na auditoria.</p>
                <div class="m-board-types" role="group" aria-label="Motivo" data-review-types>
                    <?php foreach (Notification::ATTENTION as $i => $type) { ?>
                        <button type="button" class="m-board-type <?= $i === 0 ? 'is-active' : '' ?>" data-type="<?= $h($type) ?>" data-suggest="<?= $h($suggest[$type]) ?>" aria-pressed="<?= $i === 0 ? 'true' : 'false' ?>"><i class="fas <?= $h(Notification::TYPES[$type][1]) ?>" aria-hidden="true"></i><?= $h($type === 'atencao' ? 'Outro assunto' : Notification::TYPES[$type][0]) ?></button>
                    <?php } ?>
                </div>
                <label class="m-att-field mt-2"><span class="m-att-label">Mensagem</span>
                    <textarea class="form-control" name="text" rows="3" maxlength="500" required><?= $h($suggest['atraso_planejamento']) ?></textarea>
                </label>
                <div class="m-plan-actions">
                    <button type="button" class="btn btn-light" data-review-attention-cancel>Cancelar</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane mr-2"></i>Enviar notificação</button>
                </div>
            </form>

            <nav class="m-obs-tabs" aria-label="Visões do professor">
                <?php foreach (['resumo' => ['fa-chart-line', 'Resumo'], 'planejamento' => ['fa-clipboard-check', 'Planejamento'], 'registros' => ['fa-book-open', 'Registros'], 'notas' => ['fa-star-half-alt', 'Notas e boletins'], 'notificacoes' => ['fa-bell', 'Notificações'], 'cadastro' => ['fa-id-card', 'Cadastro']] as $key => [$icon, $label]) { ?>
                    <a href="<?= $h($tabUrl($key)) ?>" class="<?= $tab === $key ? 'is-active' : '' ?>" <?= $tab === $key ? 'aria-current="page"' : '' ?>><i class="fas <?= $icon ?>"></i><?= $label ?><?= $key === 'planejamento' && $counts['aguardando'] ? ' <span class="m-pill m-pill-info">' . (int) $counts['aguardando'] . '</span>' : '' ?></a>
                <?php } ?>
            </nav>

            <?php if ($tab === 'resumo') { ?>

                <?php if (!$total) { ?>
                    <div class="card m-panel m-empty"><p>Sem turmas no ano letivo ativo.</p></div>
                <?php } else { ?>
                    <div class="m-kpis m-obs-kpis m-ind-kpis">
                        <div class="card m-kpi m-ind <?= $lvl('share', $total['callShare']) ?>">
                            <div class="m-kpi-icon"><i class="fas fa-user-check"></i></div>
                            <div><div class="m-kpi-label">Chamadas feitas</div><div class="m-kpi-value"><?= obsPct($total['callShare']) ?></div><div class="m-kpi-extra"><?= $plural($total['callLate'], 'aula sem chamada', 'aulas sem chamada') ?></div></div>
                        </div>
                        <div class="card m-kpi m-ind <?= $lvl('share', $total['planShare']) ?>">
                            <div class="m-kpi-icon"><i class="fas fa-clipboard-list"></i></div>
                            <div><div class="m-kpi-label">Planejamento em dia</div><div class="m-kpi-value"><?= obsPct($total['planShare']) ?></div><div class="m-kpi-extra"><?= $plural($total['planLate'], 'dia sem plano', 'dias sem plano') ?></div></div>
                        </div>
                        <div class="card m-kpi m-ind <?= $lvl('late', $total['recordLate']) ?>">
                            <div class="m-kpi-icon"><i class="fas fa-book-open"></i></div>
                            <div><div class="m-kpi-label">Registro de aula</div><div class="m-kpi-value"><?= obsPct($total['recordShare']) ?></div><div class="m-kpi-extra"><?= $plural($total['recordLate'], 'aula sem registro', 'aulas sem registro') ?></div></div>
                        </div>
                        <div class="card m-kpi m-ind <?= $lvl('late', $total['openExams']) ?>">
                            <div class="m-kpi-icon"><i class="fas fa-star-half-alt"></i></div>
                            <div><div class="m-kpi-label">Notas pendentes</div><div class="m-kpi-value"><?= (int) $total['pendingGrades'] ?></div><div class="m-kpi-extra"><?= $total['openExams'] ? 'em ' . $plural($total['openExams'], 'avaliação', 'avaliações') . ' · a mais antiga há ' . $plural($total['oldestOpenDays'], 'dia', 'dias') : 'nenhuma avaliação em aberto' ?></div></div>
                        </div>
                        <div class="card m-kpi m-ind <?= $lvl('days', $total['avgEntryDays']) ?>">
                            <div class="m-kpi-icon"><i class="fas fa-stopwatch"></i></div>
                            <div><div class="m-kpi-label">Tempo para lançar notas</div><div class="m-kpi-value"><?= $total['avgEntryDays'] === null ? '—' : $h(number_format($total['avgEntryDays'], 1, ',', '')) . ' dias' ?></div><div class="m-kpi-extra">média da data da prova ao lançamento</div></div>
                        </div>
                    </div>
                    <p class="m-obs-help">Não é um índice: cada número vale por si. Chamadas contam os dias letivos com aula na grade até ontem (sem feriado e recesso), desde o início do ano ou da atribuição; planejamento e registro contam desde o início da sequência<?= $this->view->sequenceEnabled ? '' : ' (trava desligada)' ?>.</p>

                    <div class="card m-panel m-review-seq">
                        <h6>Por turma</h6>
                        <div class="m-obs-scroll"><table class="m-obs-table">
                            <thead><tr><th>Turma</th><th>Chamadas</th><th>Planejamento</th><th>Próximo dia a planejar</th><th>Registro</th><th>Notas pendentes</th></tr></thead>
                            <tbody>
                                <?php foreach ($this->view->units as $u) {
                                    $planLate = $u['nextPlan'] && $u['nextPlan'] <= date('Y-m-d', strtotime('+1 day'));
                                    $callShare = Ind::share($u['callDone'], $u['callDue']);
                                    $planShare = Ind::share($u['planDone'], $u['planDue']);
                                ?>
                                    <tr>
                                        <td data-label="Turma"><a class="m-obs-link" href="/admin/observabilidade/turma?id=<?= (int) $u['classId'] ?>"><?= $h($u['label']) ?></a></td>
                                        <td data-label="Chamadas" class="m-ind <?= $lvl('share', $callShare) ?>"><?= (int) $u['callDone'] ?> de <?= (int) $u['callDue'] ?> <small class="m-obs-note"><?= obsPct($callShare) ?></small></td>
                                        <td data-label="Planejamento" class="m-ind <?= $lvl('share', $planShare) ?>"><?= (int) $u['planDone'] ?> de <?= (int) $u['planDue'] ?> <small class="m-obs-note"><?= obsPct($planShare) ?></small></td>
                                        <td data-label="Próximo dia a planejar"><?= $u['nextPlan'] ? '<span class="m-pill ' . ($planLate ? 'm-pill-bad' : 'm-pill-info') . '">' . $br($u['nextPlan']) . ($planLate ? ' · atrasado' : '') . '</span>' : '<span class="m-pill m-pill-ok">Ano todo planejado</span>' ?></td>
                                        <td data-label="Registro"><?= $u['nextRecord'] ? ($u['nextRecord'] < date('Y-m-d') ? '<span class="m-pill m-pill-bad">Pendente desde ' . $br($u['nextRecord']) . '</span>' : '<span class="m-pill m-pill-info">Hoje</span>') : '<span class="m-pill m-pill-ok">Em dia</span>' ?></td>
                                        <td data-label="Notas pendentes"><?= (int) $u['grades']['pendingGrades'] ?></td>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table></div>
                    </div>
                <?php } ?>

            <?php } elseif ($tab === 'planejamento') { ?>

                <div class="m-kpis m-obs-kpis">
                    <a class="card m-kpi" href="<?= $h($url(['ver' => 'aguardando'])) ?>">
                        <div class="m-kpi-icon"><i class="fas fa-hourglass-half"></i></div>
                        <div><div class="m-kpi-label">Aguardando revisão</div><div class="m-kpi-value"><?= (int) $counts['aguardando'] ?></div></div>
                    </a>
                    <a class="card m-kpi" href="<?= $h($url(['ver' => 'pendencia'])) ?>">
                        <div class="m-kpi-icon"><i class="fas fa-exclamation-triangle"></i></div>
                        <div><div class="m-kpi-label">Com pendência</div><div class="m-kpi-value"><?= (int) $counts['pendencia'] ?></div></div>
                    </a>
                    <div class="card m-kpi">
                        <div class="m-kpi-icon"><i class="fas fa-check-circle"></i></div>
                        <div><div class="m-kpi-label">Aprovados</div><div class="m-kpi-value"><?= (int) $counts['aprovado'] ?></div></div>
                    </div>
                </div>

                <nav class="m-review-subnav" aria-label="Planos">
                    <a href="<?= $h($url(['ver' => 'semana', 'semana' => $monday])) ?>" class="btn <?= $view === 'semana' ? 'btn-primary' : 'btn-light' ?>"><i class="fas fa-calendar-week mr-2"></i>Semana</a>
                    <a href="<?= $h($url(['ver' => 'aguardando'])) ?>" class="btn <?= $view === 'aguardando' ? 'btn-primary' : 'btn-light' ?>"><i class="fas fa-hourglass-half mr-2"></i>Aguardando (<?= (int) $counts['aguardando'] ?>)</a>
                    <a href="<?= $h($url(['ver' => 'pendencia'])) ?>" class="btn <?= $view === 'pendencia' ? 'btn-primary' : 'btn-light' ?>"><i class="fas fa-exclamation-triangle mr-2"></i>Pendências (<?= (int) $counts['pendencia'] ?>)</a>
                </nav>

            <?php if ($view === 'semana') { ?>
                <div class="m-review-week">
                    <a class="btn btn-light" href="<?= $h($url(['semana' => date('Y-m-d', strtotime($monday . ' -7 days'))])) ?>" aria-label="Semana anterior"><i class="fas fa-chevron-left"></i></a>
                    <a class="btn btn-light" href="<?= $h($url([])) ?>">Esta semana</a>
                    <a class="btn btn-light" href="<?= $h($url(['semana' => date('Y-m-d', strtotime($monday . ' +7 days'))])) ?>" aria-label="Próxima semana"><i class="fas fa-chevron-right"></i></a>
                    <strong><?= $br($monday) ?> a <?= $br($this->view->sunday) ?></strong>
                    <?php if ($waitingThisWeek) { ?>
                        <button type="button" class="btn btn-primary ml-auto" data-review-approve-all="<?= $h(json_encode(array_values($waitingThisWeek))) ?>"><i class="fas fa-check-double mr-2"></i>Aprovar os <?= count($waitingThisWeek) ?> aguardando</button>
                    <?php } ?>
                </div>
            <?php } ?>

            <?php if (!$days) { ?>
                <div class="card m-panel m-empty"><p><?= $view === 'semana' ? 'Nenhum plano nem registro nesta semana.' : 'Nada por aqui.' ?></p></div>
            <?php } ?>

            <?php foreach ($days as $date => $day) { ?>
                <h6 class="m-review-day"><?= $h($weekNames[(int) date('N', strtotime($date))]) ?> · <?= $br($date) ?></h6>

                <?php foreach ($day['plans'] ?? [] as $p) {
                    [$statusLabel, $statusClass] = PlanReview::STATUS[$p->status];
                    $acts = array_values(array_filter(explode(',', $p->activities)));
                    $data = ['id' => (int) $p->id, 'title' => $p->title, 'bnccCode' => (string) $p->bncc_code, 'bnccSkill' => (string) $p->bncc_skill, 'objectives' => (string) $p->objectives,
                             'development' => (string) $p->development, 'resources' => (string) $p->resources, 'assessment' => (string) $p->assessment, 'homework' => (string) $p->homework];
                ?>
                    <article class="card m-panel m-review-plan is-<?= $h($p->status) ?>" data-review-plan='<?= $h(json_encode($data, JSON_UNESCAPED_UNICODE)) ?>'>
                        <div class="m-review-plan-head">
                            <span class="m-att-class-badge m-badge-sm"><?= $h($p->class_label) ?></span>
                            <strong><?= $h($p->discipline) ?></strong>
                            <span class="m-pill <?= $h($statusClass) ?>" data-review-status><?= $h($statusLabel) ?></span>
                        </div>
                        <p class="m-review-plan-title"><?= $h($p->title) ?> <small><?= (int) $p->lessons ?> aula(s)</small></p>
                        <?php if ($p->status === 'pendencia' && $p->note) { ?><p class="m-review-note"><i class="fas fa-exclamation-triangle mr-1"></i><?= $h($p->note) ?></p><?php } ?>
                        <?php if ($p->reviewer) { ?><p class="m-review-meta"><?= $h($statusLabel) ?> por <?= $h($p->reviewer) ?> em <?= $h($p->reviewed_at) ?></p><?php } ?>

                        <details class="m-cal-more-info">
                            <summary>Ver plano completo</summary>
                            <?php if ($p->bncc_code || $p->bncc_skill) { ?><p><span class="m-lesson-code-tag"><?= $h($p->bncc_code ?: 'BNCC') ?></span> <?= $h($p->bncc_skill) ?></p><?php } ?>
                            <?php foreach (['objectives' => 'Objetivos', 'development' => 'Passo a passo', 'resources' => 'Recursos', 'assessment' => 'Como avaliar', 'homework' => 'Tarefa de casa'] as $k => $label) {
                                if ($p->$k) { ?><div class="m-plan-field"><span class="m-att-label"><?= $label ?></span><p><?= nl2br($h($p->$k)) ?></p></div><?php }
                            } ?>
                            <?php if ($acts) { ?><div class="m-lesson-tags"><?php foreach ($acts as $a) { ?><span><?= $h($activities[$a] ?? $a) ?></span><?php } ?></div><?php } ?>
                        </details>

                        <div class="m-review-record">
                            <?php if ($p->lesson_id) { ?>
                                <i class="fas fa-check mr-1" aria-hidden="true"></i><b>Aula registrada.</b> <?= $h($p->lesson_notes ?: 'Sem observação.') ?>
                            <?php } elseif ($date <= date('Y-m-d')) { ?>
                                <i class="fas fa-minus mr-1" aria-hidden="true"></i>Aula ainda não registrada.
                            <?php } else { ?>
                                <i class="fas fa-calendar mr-1" aria-hidden="true"></i>Aula futura.
                            <?php } ?>
                        </div>

                        <div class="m-plan-actions" data-review-actions>
                            <?php if ($p->status !== 'aprovado') { ?><button type="button" class="btn btn-success" data-review-action="aprovar"><i class="fas fa-check mr-2"></i>Aprovar</button><?php } ?>
                            <button type="button" class="btn btn-light" data-review-action="pendencia"><i class="fas fa-exclamation-triangle mr-2"></i>Pendência</button>
                            <button type="button" class="btn btn-light" data-review-action="editar"><i class="fas fa-pen mr-2"></i>Editar</button>
                        </div>
                        <div data-review-form></div>
                    </article>
                <?php } ?>

                <?php foreach ($day['records'] ?? [] as $r) { ?>
                    <article class="card m-panel m-review-plan is-record">
                        <div class="m-review-plan-head">
                            <span class="m-att-class-badge m-badge-sm"><?= $h($r->dc ? ($labelOf['dc' . $r->dc] ?? '') : ($labelOf['class' . $r->class_id] ?? '')) ?></span>
                            <strong><?= $r->dc ? 'Aula registrada sem plano' : 'Diário do dia' ?></strong>
                            <?php if ($r->bncc) { ?><span class="m-lesson-code-tag"><?= $h($r->bncc) ?></span><?php } ?>
                        </div>
                        <p class="m-review-record mb-0"><?= nl2br($h($r->text ?: 'Sem observação.')) ?></p>
                    </article>
                <?php } ?>
            <?php } ?>

            <?php } elseif ($tab === 'registros') { ?>

                <?php $missing = array_filter($this->view->units, function ($u) { return $u['recordMissing']; }); ?>
                <?php if ($missing) { ?>
                    <div class="card m-panel m-review-missing">
                        <h6><i class="fas fa-exclamation-circle mr-2" aria-hidden="true"></i>Aulas sem registro</h6>
                        <ul>
                            <?php foreach ($missing as $u) {
                                $dates = array_slice(array_reverse($u['recordMissing']), 0, 12);
                            ?>
                                <li><b><?= $h($u['label']) ?>:</b> <?= $h(implode(', ', array_map($br, array_reverse($dates)))) ?><?= count($u['recordMissing']) > 12 ? ' <small class="m-obs-note">e mais ' . (count($u['recordMissing']) - 12) . '</small>' : '' ?></li>
                            <?php } ?>
                        </ul>
                    </div>
                <?php } ?>

                <div class="m-review-week">
                    <a class="btn btn-light" href="<?= $h($url(['semana' => date('Y-m-d', strtotime($monday . ' -7 days'))])) ?>" aria-label="Semana anterior"><i class="fas fa-chevron-left"></i></a>
                    <a class="btn btn-light" href="<?= $h($url([])) ?>">Esta semana</a>
                    <a class="btn btn-light" href="<?= $h($url(['semana' => date('Y-m-d', strtotime($monday . ' +7 days'))])) ?>" aria-label="Próxima semana"><i class="fas fa-chevron-right"></i></a>
                    <strong><?= $br($monday) ?> a <?= $br($this->view->sunday) ?></strong>
                </div>

                <?php if (!$this->view->lessons) { ?>
                    <div class="card m-panel m-empty"><p>Nenhuma aula registrada nesta semana.</p></div>
                <?php } ?>

                <?php $lastDate = null; foreach ($this->view->lessons as $l) { ?>
                    <?php if ($l->date !== $lastDate) { $lastDate = $l->date; ?>
                        <h6 class="m-review-day"><?= $h($weekNames[(int) date('N', strtotime($l->date))]) ?> · <?= $br($l->date) ?></h6>
                    <?php } ?>
                    <article class="card m-panel m-review-plan is-record">
                        <div class="m-review-plan-head">
                            <span class="m-att-class-badge m-badge-sm"><?= $h($l->class_label) ?></span>
                            <strong><?= $h($l->discipline) ?></strong>
                            <?php if ($l->bncc) { ?><span class="m-lesson-code-tag"><?= $h($l->bncc) ?></span><?php } ?>
                        </div>
                        <?php if ($l->plan_title) { ?><p class="m-review-plan-title">Plano: <?= $h($l->plan_title) ?></p><?php } ?>
                        <p class="m-review-record mb-0"><?= nl2br($h($l->text ?: 'Sem observação.')) ?></p>
                        <?php if ($l->swap) { ?><p class="m-review-meta">Troca: <?= $h($l->swap) ?></p><?php } ?>
                        <p class="m-review-meta">Registrado em <?= $h($l->created_at) ?></p>
                    </article>
                <?php } ?>

            <?php } elseif ($tab === 'notas') { ?>

                <?php
                $examsByDc = [];
                foreach ($this->view->indicators['exams'] ?? [] as $e) $examsByDc[$e['dc']][] = $e;
                $today = date('Y-m-d');
                ?>
                <p class="m-obs-help">Avaliações regulares de cada turma (sem recuperação). O tempo para lançar vai da data da prova ao primeiro lançamento da última nota. Toque na avaliação para ver as notas, o histórico de cada uma, pedir alteração ou alterar (<a href="/admin/avaliacoes?professor=<?= (int) $t->id ?>">todas as avaliações dele</a>). O boletim de cada aluno abre na página da turma.</p>

                <?php foreach ($this->view->assignments as $a) { $exams = $examsByDc[(int) $a->dc] ?? []; ?>
                    <div class="card m-panel">
                        <div class="m-panel-head">
                            <h6><?= $h($a->class_label . ' · ' . $a->discipline) ?></h6>
                            <a class="btn btn-light btn-sm" href="/admin/observabilidade/turma?id=<?= (int) $a->class_id ?>"><i class="fas fa-users mr-2"></i>Alunos e boletins</a>
                        </div>
                        <?php if (!$exams) { ?>
                            <div class="m-empty"><p>Nenhuma avaliação criada.</p></div>
                        <?php } else { ?>
                            <div class="m-obs-scroll"><table class="m-obs-table">
                                <thead><tr><th>Avaliação</th><th>Bimestre</th><th>Data</th><th>Notas lançadas</th><th>Situação</th></tr></thead>
                                <tbody>
                                    <?php foreach ($exams as $e) {
                                        $missingGrades = max(0, $e['students'] - $e['graded']);
                                        if ($e['date'] > $today) {
                                            $state = '<span class="m-pill m-pill-info">Ainda não aconteceu</span>';
                                        } elseif ($missingGrades) {
                                            $daysOpen = (int) round((strtotime($today) - strtotime($e['date'])) / 86400);
                                            $state = '<span class="m-pill ' . ($daysOpen > 7 ? 'm-pill-bad' : 'm-pill-warn') . '">Faltam ' . $missingGrades . ' · há ' . $plural($daysOpen, 'dia', 'dias') . '</span>';
                                        } else {
                                            $took = $e['lastPost'] ? max(0, (int) round((strtotime($e['lastPost']) - strtotime($e['date'])) / 86400)) : null;
                                            $pill = ['ok' => 'm-pill-ok', 'warn' => 'm-pill-warn', 'bad' => 'm-pill-bad'][Ind::level('days', $took) ?? 'ok'];
                                            $state = '<span class="m-pill ' . $pill . '">Lançadas' . ($took !== null ? ' em ' . $plural($took, 'dia', 'dias') : '') . '</span>';
                                        }
                                    ?>
                                        <tr>
                                            <td data-label="Avaliação"><a href="/admin/avaliacoes/avaliacao?id=<?= (int) $e['id'] ?>"><?= $h($e['description']) ?></a></td>
                                            <td data-label="Bimestre"><?= (int) $e['unity'] ?>º</td>
                                            <td data-label="Data"><?= $h(date('d/m/Y', strtotime($e['date']))) ?></td>
                                            <td data-label="Notas lançadas"><?= (int) $e['graded'] ?> de <?= (int) $e['students'] ?></td>
                                            <td data-label="Situação"><?= $state ?></td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table></div>
                        <?php } ?>
                    </div>
                <?php } ?>

            <?php } elseif ($tab === 'notificacoes') { ?>

                <?php if (!$this->view->notifications) { ?>
                    <div class="card m-panel m-empty"><p>Nenhuma notificação enviada a este professor.</p></div>
                <?php } else { ?>
                    <div class="card m-panel">
                        <ul class="m-review-notes">
                            <?php foreach ($this->view->notifications as $n) { ?>
                                <li>
                                    <i class="fas <?= $h(Notification::TYPES[$n->type][1] ?? 'fa-bell') ?>" aria-hidden="true"></i>
                                    <div><b><?= $h(Notification::TYPES[$n->type][0] ?? 'Notificação') ?></b> <small><?= $h($n->created_at) ?><?= $n->author ? ' · ' . $h($n->author) : '' ?> · <?= $n->read ? 'lida' : 'não lida' ?></small><br><?= $h($n->text) ?></div>
                                </li>
                            <?php } ?>
                        </ul>
                    </div>
                <?php } ?>

            <?php } else {
                $prof = $this->view->teacherProfile;
                $assign = $this->view->assignment;
                $subjects = $this->view->subjectsThatTeacherTeaches;
                $roleText = !empty($assign['role']) ? $assign['role'] : 'Não definida';
            ?>

                <div class="card m-panel mb-3">
                    <div class="m-panel-head">
                        <h6>Dados cadastrais</h6>
                        <button type="button" class="btn btn-primary" data-teacher-profile="<?= (int) $t->id ?>"><i class="fas fa-user-edit mr-2" aria-hidden="true"></i>Editar cadastro</button>
                    </div>
                    <?php if ($prof) { ?>
                        <dl class="m-data-list">
                            <div><dt>Nome</dt><dd><?= $h($prof->name) ?></dd></div>
                            <div><dt>E-mail</dt><dd><?= $prof->email ? $h($prof->email) : 'Não informado' ?></dd></div>
                            <div><dt>Telefone</dt><dd><?= $prof->telephone_number ? $h($prof->telephone_number) : 'Não informado' ?></dd></div>
                            <div>
                                <dt>Situação da conta</dt>
                                <dd>
                                    <span class="m-pill <?= (int) $prof->account_state_id === 1 ? 'm-pill-ok' : 'm-pill-bad' ?>"><?= $h($prof->account_state) ?></span>
                                </dd>
                            </div>
                            <div><dt>Atuação</dt><dd><?= $h($roleText) ?></dd></div>
                            <?php if (!empty($assign['subjects'])) { ?>
                                <div><dt>Disciplinas habilitadas</dt><dd><?= $h(implode(', ', $assign['subjects'])) ?></dd></div>
                            <?php } ?>
                        </dl>
                    <?php } else { ?>
                        <p class="m-muted-note mb-0">Não foi possível carregar os dados cadastrais.</p>
                    <?php } ?>
                </div>

                <div class="card m-panel">
                    <div class="m-panel-head"><h6>Turmas e disciplinas que leciona</h6></div>
                    <?php if (!$subjects && !$this->view->assignments) { ?>
                        <div class="m-empty"><p>Nenhuma disciplina atribuída no período letivo ativo.</p></div>
                    <?php } else { ?>
                        <div class="m-obs-scroll"><table class="m-obs-table">
                            <thead><tr><th>Turma</th><th>Disciplina</th></tr></thead>
                            <tbody>
                                <?php foreach ($this->view->assignments as $a) { ?>
                                    <tr>
                                        <td data-label="Turma"><a class="m-obs-link" href="/admin/observabilidade/turma?id=<?= (int) $a->class_id ?>"><?= $h($a->class_label) ?></a></td>
                                        <td data-label="Disciplina"><?= $h($a->discipline) ?></td>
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

<script src="<?= asset('/assets/js/adminTeacherReview.js') ?>" defer></script>
