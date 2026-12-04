<?php
// Coordenação: página do professor (planejamento com revisão, registros, sequência e chamada de atenção) — etapa 3
use App\Models\Admin\PlanReview;
use App\Models\Teacher\Notification;

$t = $this->view->teacher;
$view = $this->view->view;
$monday = $this->view->monday;
$counts = $this->view->counts;
$activities = $this->view->activities;
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES); };
$br = function ($ymd) { return date('d/m', strtotime($ymd)); };
$weekNames = ['', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado', 'Domingo'];
$url = function (array $q) use ($t) { return '/admin/observabilidade/professor?' . http_build_query(['id' => $t->id] + $q); };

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
    'atraso_notas' => 'Há notas pendentes de lançamento. Por favor, lance as notas das avaliações.',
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

            <?php if ($this->view->units) { ?>
                <div class="card m-panel m-review-seq">
                    <h6>Sequência do planejamento <?= $this->view->sequenceEnabled ? '' : '<span class="m-pill m-pill-info">trava desligada</span>' ?></h6>
                    <div class="m-obs-scroll"><table class="m-obs-table">
                        <thead><tr><th>Turma</th><th>Próximo dia a planejar</th><th>Registro</th></tr></thead>
                        <tbody>
                            <?php foreach ($this->view->units as $u) {
                                $planLate = $u['nextPlan'] && $u['nextPlan'] <= date('Y-m-d', strtotime('+1 day'));
                            ?>
                                <tr>
                                    <td data-label="Turma"><?= $h($u['label']) ?></td>
                                    <td data-label="Próximo dia a planejar"><?= $u['nextPlan'] ? '<span class="m-pill ' . ($planLate ? 'm-pill-bad' : 'm-pill-info') . '">' . $br($u['nextPlan']) . ($planLate ? ' · atrasado' : '') . '</span>' : '<span class="m-pill m-pill-ok">Ano todo planejado</span>' ?></td>
                                    <td data-label="Registro"><?= $u['nextRecord'] ? ($u['nextRecord'] < date('Y-m-d') ? '<span class="m-pill m-pill-bad">Pendente desde ' . $br($u['nextRecord']) . '</span>' : '<span class="m-pill m-pill-info">Hoje</span>') : '<span class="m-pill m-pill-ok">Em dia</span>' ?></td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table></div>
                </div>
            <?php } ?>

            <nav class="m-obs-tabs" aria-label="Planejamento">
                <a href="<?= $h($url(['ver' => 'semana', 'semana' => $monday])) ?>" class="<?= $view === 'semana' ? 'is-active' : '' ?>"><i class="fas fa-calendar-week"></i>Semana</a>
                <a href="<?= $h($url(['ver' => 'aguardando'])) ?>" class="<?= $view === 'aguardando' ? 'is-active' : '' ?>"><i class="fas fa-hourglass-half"></i>Aguardando (<?= (int) $counts['aguardando'] ?>)</a>
                <a href="<?= $h($url(['ver' => 'pendencia'])) ?>" class="<?= $view === 'pendencia' ? 'is-active' : '' ?>"><i class="fas fa-exclamation-triangle"></i>Pendências (<?= (int) $counts['pendencia'] ?>)</a>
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

            <?php if ($this->view->notifications) { ?>
                <h5 class="m-section-title mt-4">Notificações enviadas</h5>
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

        </div>
    </div>
</section>

<script src="<?= asset('/assets/js/adminTeacherReview.js') ?>" defer></script>
