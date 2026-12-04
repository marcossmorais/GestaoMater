<?php
// Coordenação: uma avaliação (etapa 6 de docs/PLANO_COORDENACAO.md) — roteiro, notas com o histórico de cada uma
// (ícone "i": quem lançou ou alterou, de quanto para quanto, quando), pedido de alteração ao professor e edição da nota
use App\Models\TeacherStudent\Gradebook;

$e = $this->view->exam;
$s = $this->view->summary;
$history = $this->view->history;
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES); };
$when = function ($dt) { return date('d/m/Y \à\s H:i', strtotime($dt)); };
$num = function ($v) { return $v === null ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'); };
$br = function ($v) use ($num) { return $v === null ? '—' : str_replace('.', ',', $num($v)); };
$topics = Gradebook::guideTopics($e->guide_topics);
$types = Gradebook::typeLabels($e->types);
$graded = count(array_filter($this->view->students, function ($st) { return $st->grade !== null; }));
?>

<section id="adminAssessmentExam" data-exam="<?= (int) $e->id ?>" data-value="<?= $h($num($e->value)) ?>">
    <div class="row main-container">
        <div class="col-lg-11 mx-auto">

            <div class="m-page-head">
                <div>
                    <a href="/admin/avaliacoes" class="m-obs-back"><i class="fas fa-arrow-left mr-2"></i>Avaliações</a>
                    <h5><?= $h($e->description . ' · ' . $e->discipline) ?></h5>
                    <p>
                        <?= $h($e->class_label) ?> · <a href="/admin/observabilidade/professor?id=<?= (int) $e->teacher_id ?>&aba=notas"><?= $h($e->teacher) ?></a>
                        · <?= $h(date('d/m/Y', strtotime($e->date))) ?> · <?= (int) $e->unity ?>º bimestre · vale <?= $h($br($e->value)) ?><?= $types ? ' · ' . $h($types) : '' ?>
                    </p>
                </div>
                <div class="m-review-head-actions">
                    <button type="button" class="btn btn-primary" data-asm-request-open aria-expanded="false"><i class="fas fa-comment-dots mr-2"></i>Pedir alteração ao professor</button>
                </div>
            </div>

            <div class="m-asm-summary">
                <span class="m-pill <?= $graded < count($this->view->students) && $e->date <= date('Y-m-d') ? 'm-pill-warn' : 'm-pill-ok' ?>"><?= $graded ?> de <?= count($this->view->students) ?> notas</span>
                <span class="m-pill m-pill-info"><?= $s['firstBy'] ? 'Lançada por ' . $h($s['firstBy']) . ' em ' . $h($when($s['firstAt'])) : 'Nenhuma nota lançada' ?></span>
                <?php if ($s['lastAt'] && $s['lastAt'] !== $s['firstAt']) { ?><span class="m-pill m-pill-info">Última mudança em <?= $h($when($s['lastAt'])) ?></span><?php } ?>
                <?php if ($s['coordinationEdits']) { ?><span class="m-pill m-pill-warn"><i class="fas fa-pen mr-1" aria-hidden="true"></i><?= (int) $s['coordinationEdits'] ?> <?= $s['coordinationEdits'] === 1 ? 'alteração' : 'alterações' ?> da coordenação</span><?php } ?>
            </div>

            <form class="card m-panel m-review-attention" data-asm-request hidden novalidate>
                <h6>Pedir alteração a <?= $h($e->teacher) ?></h6>
                <p class="m-obs-help">Vai como notificação no sininho do professor, com o link para as notas desta avaliação. Fica listado aqui embaixo até ele mexer nas notas.</p>
                <label class="m-att-field">
                    <span class="m-att-label">O que precisa mudar</span>
                    <textarea class="form-control" name="text" rows="3" maxlength="400" placeholder="Ex.: a nota de Fulano está acima do valor da prova; confira as notas de recuperação…"></textarea>
                </label>
                <div class="m-plan-actions">
                    <button type="button" class="btn btn-light" data-asm-request-cancel>Cancelar</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane mr-2"></i>Enviar pedido</button>
                </div>
            </form>

            <?php if ($this->view->requests) { ?>
                <div class="card m-panel">
                    <div class="m-panel-head"><h6><i class="fas fa-comment-dots mr-2" aria-hidden="true"></i>Pedidos de alteração</h6></div>
                    <ul class="m-asm-requests">
                        <?php foreach ($this->view->requests as $r) { ?>
                            <li>
                                <span class="m-pill <?= $r->answered ? 'm-pill-ok' : 'm-pill-warn' ?>"><?= $r->answered ? 'Professor mexeu nas notas' : ($r->read ? 'Lido, aguardando' : 'Não lido') ?></span>
                                <p><?= $h($r->text) ?></p>
                                <small class="text-muted"><?= $h($r->admin ?: 'Coordenação') ?> · <?= $h($when($r->created_at)) ?></small>
                            </li>
                        <?php } ?>
                    </ul>
                </div>
            <?php } ?>

            <div class="card m-panel">
                <div class="m-panel-head">
                    <h6><i class="fas fa-route mr-2" aria-hidden="true"></i>Roteiro</h6>
                    <?php if ($e->guide_sent) { ?>
                        <span class="m-pill <?= $e->guide_seen ? 'm-pill-ok' : 'm-pill-warn' ?>" data-asm-guide-pill><?= $e->guide_seen ? 'Visto' : 'Novo' ?></span>
                    <?php } ?>
                </div>
                <?php if (!$topics) { ?>
                    <div class="m-empty"><p>O professor ainda não enviou o roteiro desta avaliação.</p></div>
                <?php } else { ?>
                    <ul class="m-asm-topics"><?php foreach ($topics as $t) { ?><li><?= $h($t) ?></li><?php } ?></ul>
                    <?php if ($e->guide_material) { ?><p><b>Material:</b> <?= $h($e->guide_material) ?></p><?php } ?>
                    <?php if ($e->guide_notes) { ?><p><b>Observações:</b> <?= nl2br($h($e->guide_notes)) ?></p><?php } ?>
                    <?php if ($e->guide_sent_at) { ?><p class="text-muted small">Enviado em <?= $h($when($e->guide_sent_at)) ?></p><?php } ?>
                    <?php if ($e->guide_sent && !$e->guide_seen) { ?>
                        <div><button type="button" class="btn btn-light" data-asm-guide-seen><i class="fas fa-check mr-2"></i>Marcar como visto</button></div>
                    <?php } ?>
                <?php } ?>
            </div>

            <form class="card m-panel" data-asm-grades novalidate>
                <div class="m-panel-head">
                    <h6><i class="fas fa-marker mr-2" aria-hidden="true"></i>Notas</h6>
                    <a class="btn btn-light btn-sm" href="/admin/observabilidade/turma?id=<?= (int) $e->class_id ?>"><i class="fas fa-users mr-2"></i>Alunos e boletins</a>
                </div>
                <p class="m-obs-help">Mude a nota e salve. O professor é avisado e cada alteração fica no histórico (<i class="fas fa-info-circle" aria-hidden="true"></i>) com quem alterou, de quanto para quanto e quando. Deixe em branco para apagar a nota.</p>

                <?php if (!$this->view->students) { ?>
                    <div class="m-empty"><p>A turma não tem alunos ativos.</p></div>
                <?php } else { ?>
                    <ul class="m-asm-grades">
                        <?php foreach ($this->view->students as $st) { $id = (int) $st->enrollment_id; $list = $history[$id] ?? []; ?>
                            <li class="m-asm-grade" data-student="<?= $id ?>">
                                <div class="m-asm-grade-row">
                                    <span class="m-asm-name"><?= $h($st->name) ?>
                                        <?php if ($list && $list[0]['actorType'] === 'admin') { ?><span class="m-pill m-pill-warn" title="Última alteração feita pela coordenação"><i class="fas fa-pen" aria-hidden="true"></i></span><?php } ?>
                                    </span>
                                    <?php if ($st->eligible) { ?>
                                        <input type="number" class="form-control m-asm-input" name="grade-<?= $id ?>" inputmode="decimal" step="0.01" min="0" max="<?= $h($num($e->value)) ?>"
                                               value="<?= $h($num($st->grade)) ?>" data-original="<?= $h($num($st->grade)) ?>" aria-label="Nota de <?= $h($st->name) ?>">
                                    <?php } else { ?>
                                        <span class="m-asm-na" title="Na recuperação só lança nota quem ficou abaixo da média">Sem recuperação</span>
                                    <?php } ?>
                                    <button type="button" class="m-icon-btn" data-asm-history aria-expanded="false" aria-label="Histórico da nota de <?= $h($st->name) ?>" title="Histórico da nota" <?= $list ? '' : 'disabled' ?>><i class="fas fa-info-circle"></i></button>
                                </div>
                                <ol class="m-asm-history" hidden>
                                    <?php foreach (array_slice($list, 0, 10) as $x) { ?>
                                        <li>
                                            <strong><?= $h($x['actorLabel']) ?><?= $x['actor'] ? ' · ' . $h($x['actor']) : '' ?></strong>
                                            <?php if ($x['action'] === 'lancou') { ?>lançou <b><?= $h($br($x['to'])) ?></b>
                                            <?php } elseif ($x['action'] === 'apagou') { ?>apagou a nota <b><?= $h($br($x['from'])) ?></b>
                                            <?php } else { ?>alterou de <b><?= $h($br($x['from'])) ?></b> para <b><?= $h($br($x['to'])) ?></b><?php } ?>
                                            <small class="text-muted"><?= $h($when($x['at'])) ?></small>
                                        </li>
                                    <?php } ?>
                                    <?php if (count($list) > 10) { ?><li class="text-muted">E mais <?= count($list) - 10 ?> na auditoria.</li><?php } ?>
                                </ol>
                            </li>
                        <?php } ?>
                    </ul>

                    <div class="m-asm-save">
                        <label class="m-att-field">
                            <span class="m-att-label">Motivo (vai para o professor)</span>
                            <input type="text" class="form-control" name="reason" maxlength="300" placeholder="Opcional. Ex.: correção pedida pela família">
                        </label>
                        <div class="m-asm-save-row">
                            <span class="text-muted" data-asm-dirty>Nenhuma nota alterada</span>
                            <button type="submit" class="btn btn-primary" data-asm-save disabled><i class="fas fa-save mr-2"></i>Salvar alterações</button>
                        </div>
                    </div>
                <?php } ?>
            </form>

        </div>
    </div>
</section>

<script src="<?= asset('/assets/js/adminAssessments.js') ?>" defer></script>
