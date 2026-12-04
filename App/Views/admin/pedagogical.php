<?php
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES); };

$tab = $this->view->tab;
$counts = $this->view->counts;
$requests = $this->view->requests;
$certificates = $this->view->certificates;
$waitingPlans = $this->view->waitingPlans;
$gradeRequests = $this->view->gradeRequests;
$newGuides = (int) ($counts['guides'] ?? 0);
?>

<section id="adminPedagogical" class="m-att">

    <div class="row main-container">

        <div class="col-lg-11 mx-auto">

            <div class="m-page-head">
                <div>
                    <h5>Pendências</h5>
                    <p>Tudo o que aguarda resposta ou revisão da coordenação em um lugar só.</p>
                </div>
            </div>

            <?php if ($newGuides > 0) { ?>
                <div class="card m-panel m-inbox-guides mb-3">
                    <div class="m-inbox-guides-row">
                        <div>
                            <strong><i class="fas fa-route mr-2" aria-hidden="true"></i><?= $newGuides ?> roteiro<?= $newGuides === 1 ? '' : 's' ?> novo<?= $newGuides === 1 ? '' : 's' ?></strong>
                            <p class="m-muted-note mb-0">Os roteiros enviados pelos professores agora são acompanhados na área de Avaliações.</p>
                        </div>
                        <a class="btn btn-primary" href="/admin/avaliacoes?situacao=roteiro-novo"><i class="fas fa-arrow-right mr-2" aria-hidden="true"></i>Ver em Avaliações</a>
                    </div>
                </div>
            <?php } ?>

            <nav class="m-obs-tabs" aria-label="Categorias de pendências">
                <a href="/admin/pedagogico?ver=ocorrencias" class="<?= $tab === 'ocorrencias' ? 'is-active' : '' ?>"<?= $tab === 'ocorrencias' ? ' aria-current="page"' : '' ?>>
                    <i class="fas fa-flag" aria-hidden="true"></i>Pedidos de ocorrência<?= $counts['occurrences'] ? ' <span class="m-pill m-pill-warn">' . (int) $counts['occurrences'] . '</span>' : '' ?>
                </a>
                <a href="/admin/pedagogico?ver=atestados" class="<?= $tab === 'atestados' ? 'is-active' : '' ?>"<?= $tab === 'atestados' ? ' aria-current="page"' : '' ?>>
                    <i class="fas fa-notes-medical" aria-hidden="true"></i>Atestados<?= $counts['certificates'] ? ' <span class="m-pill m-pill-warn">' . (int) $counts['certificates'] . '</span>' : '' ?>
                </a>
                <a href="/admin/pedagogico?ver=planos" class="<?= $tab === 'planos' ? 'is-active' : '' ?>"<?= $tab === 'planos' ? ' aria-current="page"' : '' ?>>
                    <i class="fas fa-clipboard-check" aria-hidden="true"></i>Planos aguardando revisão<?= $counts['plans'] ? ' <span class="m-pill m-pill-info">' . (int) $counts['plans'] . '</span>' : '' ?>
                </a>
                <a href="/admin/pedagogico?ver=notas" class="<?= $tab === 'notas' ? 'is-active' : '' ?>"<?= $tab === 'notas' ? ' aria-current="page"' : '' ?>>
                    <i class="fas fa-marker" aria-hidden="true"></i>Notas pedidas<?= $counts['gradeRequests'] ? ' <span class="m-pill m-pill-warn">' . (int) $counts['gradeRequests'] . '</span>' : '' ?>
                </a>
                <a href="/admin/ocorrencias">
                    <i class="fas fa-clipboard-list" aria-hidden="true"></i>Ocorrências
                </a>
            </nav>

            <?php if ($tab === 'atestados') { ?>

                <?php if (!$certificates) { ?><div class="card m-panel m-empty">Nenhum atestado ou justificativa enviados pelos alunos.</div><?php } ?>

                <div class="m-inbox">
                    <?php foreach ($certificates as $c) {
                        $pill = ['Pendente' => ['m-pill-warn', 'Pendente'], 'Aprovado' => ['m-pill-ok', 'Aceito'], 'Recusado' => ['m-pill-bad', 'Recusado']][$c->status] ?? ['m-pill-info', $c->status];
                        $period = $c->start_date === $c->end_date ? $c->start_date : $c->start_date . ' a ' . $c->end_date;
                    ?>
                        <article class="card m-panel m-inbox-item <?= $c->status === 'Pendente' ? 'is-new' : '' ?>" data-certificate="<?= (int) $c->id ?>">
                            <div class="m-inbox-head">
                                <strong><?= $h($c->student) ?> · <?= $h($c->class_label) ?></strong>
                                <span class="m-pill <?= $h($pill[0]) ?>"><?= $h($pill[1]) ?></span>
                            </div>
                            <small><?= $h(\App\Models\Student\StudentAttendance::TYPES[$c->type] ?? $c->type) ?> · falta em <?= $h($period) ?> · enviado em <?= $h($c->sent_at) ?></small>
                            <p><?= $h($c->reason) ?></p>
                            <?php if ($c->has_file) { ?><div><a class="btn btn-light" href="/admin/pedagogico/atestado/anexo?id=<?= (int) $c->id ?>" target="_blank" rel="noopener"><i class="fas fa-paperclip mr-2"></i>Ver arquivo</a></div><?php } ?>
                            <?php if ($c->status === 'Aprovado') { ?><p class="m-muted-note mb-0"><?= (int) $c->excused ?> falta<?= (int) $c->excused === 1 ? '' : 's' ?> abonada<?= (int) $c->excused === 1 ? '' : 's' ?></p><?php } ?>
                            <?php if ($c->answer) { ?><p class="m-muted-note mb-0">Resposta: <?= $h($c->answer) ?></p><?php } ?>
                            <?php if ($c->status === 'Pendente') { ?>
                                <label class="m-att-field">
                                    <span class="m-att-label">Observação ou motivo da recusa</span>
                                    <input type="text" class="form-control" maxlength="255" data-certificate-answer>
                                </label>
                                <div class="m-actions">
                                    <button type="button" class="btn btn-primary" data-certificate-action="accept"><i class="fas fa-check mr-2"></i>Aceitar e abonar faltas</button>
                                    <button type="button" class="btn btn-light" data-certificate-action="reject">Recusar</button>
                                </div>
                            <?php } ?>
                        </article>
                    <?php } ?>
                </div>

            <?php } elseif ($tab === 'planos') { ?>

                <?php if (!$waitingPlans) { ?>
                    <div class="card m-panel m-empty">Nenhum plano de aula aguardando revisão.</div>
                <?php } else { ?>
                    <div class="m-inbox">
                        <?php foreach ($waitingPlans as $wp) { ?>
                            <article class="card m-panel m-inbox-item is-new">
                                <div class="m-inbox-head">
                                    <strong><?= $h($wp->name) ?></strong>
                                    <span class="m-pill m-pill-info"><?= (int) $wp->waiting ?> plano<?= (int) $wp->waiting === 1 ? '' : 's' ?></span>
                                </div>
                                <small>Mais antigo: aula de <?= $h($wp->oldest_br) ?></small>
                                <div class="m-actions mt-2">
                                    <a class="btn btn-primary" href="/admin/observabilidade/professor?id=<?= (int) $wp->id ?>&amp;aba=planejamento&amp;ver=aguardando"><i class="fas fa-clipboard-check mr-2" aria-hidden="true"></i>Revisar planos</a>
                                </div>
                            </article>
                        <?php } ?>
                    </div>
                <?php } ?>

            <?php } elseif ($tab === 'notas') { ?>

                <?php if (!$gradeRequests) { ?>
                    <div class="card m-panel m-empty">Nenhum pedido de alteração de nota em aberto.</div>
                <?php } else { ?>
                    <div class="m-inbox">
                        <?php foreach ($gradeRequests as $gr) { ?>
                            <article class="card m-panel m-inbox-item is-new">
                                <div class="m-inbox-head">
                                    <strong><?= $h($gr->description . ' · ' . $gr->discipline . ' (' . $gr->class_label . ')') ?></strong>
                                    <span class="m-pill m-pill-warn">Aguardando professor</span>
                                </div>
                                <small><?= $h($gr->teacher) ?> · <?= (int) $gr->unity ?>º bimestre · pedido em <?= $h($gr->created_br) ?><?= $gr->admin ? ' por ' . $h($gr->admin) : '' ?></small>
                                <p><?= nl2br($h($gr->text)) ?></p>
                                <div class="m-actions">
                                    <a class="btn btn-primary" href="/admin/avaliacoes/avaliacao?id=<?= (int) $gr->exam_id ?>"><i class="fas fa-marker mr-2" aria-hidden="true"></i>Abrir avaliação</a>
                                </div>
                            </article>
                        <?php } ?>
                    </div>
                <?php } ?>

            <?php } else { ?>

                <?php if (!$requests) { ?><div class="card m-panel m-empty">Nenhuma solicitação de ocorrência.</div><?php } ?>

                <div class="m-inbox">
                    <?php foreach ($requests as $r) {
                        $pill = ['pendente' => ['m-pill-warn', 'Pendente'], 'aceita' => ['m-pill-ok', 'Aceita'], 'recusada' => ['m-pill-bad', 'Recusada']][$r->status];
                    ?>
                        <article class="card m-panel m-inbox-item <?= $r->status === 'pendente' ? 'is-new' : '' ?>" data-request="<?= (int) $r->id ?>">
                            <div class="m-inbox-head">
                                <strong><?= $h($r->student) ?> · <?= $h($r->title) ?></strong>
                                <span class="m-pill <?= $h($pill[0]) ?>"><?= $h($pill[1]) ?></span>
                            </div>
                            <small><?= $h($r->category) ?><?= $r->category === 'Elogio' ? '' : ' · gravidade ' . $h($r->severity) ?> · fato em <?= $h($r->date) ?></small>
                            <small><?= $h($r->teacher) ?> · <?= $h($r->class_label . ' · ' . $r->discipline) ?></small>
                            <p><?= nl2br($h($r->description)) ?></p>
                            <?php if ($r->answer) { ?><p class="m-muted-note mb-0">Resposta: <?= $h($r->answer) ?></p><?php } ?>
                            <?php if ($r->status === 'pendente') { ?>
                                <label class="m-att-field">
                                    <span class="m-att-label">Medida tomada ou motivo da recusa</span>
                                    <input type="text" class="form-control" maxlength="255" data-request-answer>
                                </label>
                                <label class="m-overview-low"><input type="checkbox" data-request-visible> Visível para a família</label>
                                <label class="m-overview-low"><input type="checkbox" data-request-ack> Pedir ciência da família <small>(fica visível para ela)</small></label>
                                <div class="m-actions">
                                    <button type="button" class="btn btn-primary" data-request-action="accept"><i class="fas fa-check mr-2"></i>Aceitar e registrar ocorrência</button>
                                    <button type="button" class="btn btn-light" data-request-action="reject">Recusar</button>
                                </div>
                            <?php } ?>
                        </article>
                    <?php } ?>
                </div>

            <?php } ?>

        </div>
    </div>

</section>

<script>
    (function () {
        const root = document.getElementById('adminPedagogical');

        async function post(url, body) {
            const response = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(body) });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(result.error || 'falha');
        }

        const messages = { 'motivo-obrigatorio': 'Escreva o motivo da recusa.', 'ja-analisada': 'Esta solicitação já foi analisada.' };

        root.addEventListener('click', async (event) => {
            const action = event.target.closest('[data-request-action]');
            const certificate = event.target.closest('[data-certificate-action]');
            if (!action && !certificate) return;

            const button = action || certificate;
            button.disabled = true;
            try {
                if (certificate) {
                    const card = button.closest('[data-certificate]');
                    await post('/admin/pedagogico/atestado/responder', {
                        id: parseInt(card.dataset.certificate, 10),
                        accept: certificate.dataset.certificateAction === 'accept',
                        answer: card.querySelector('[data-certificate-answer]').value.trim()
                    });
                } else {
                    const card = button.closest('[data-request]');
                    await post('/admin/pedagogico/solicitacao/responder', {
                        id: parseInt(card.dataset.request, 10),
                        accept: action.dataset.requestAction === 'accept',
                        answer: card.querySelector('[data-request-answer]').value.trim(),
                        visible: card.querySelector('[data-request-visible]').checked,
                        requireAck: card.querySelector('[data-request-ack]').checked
                    });
                }
                window.location.reload();
            } catch (e) {
                button.disabled = false;
                window.alert(messages[e.message] || 'Não foi possível salvar. Tente de novo.');
            }
        });
    })();
</script>
