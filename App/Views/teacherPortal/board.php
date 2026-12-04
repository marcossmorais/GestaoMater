<?php
require __DIR__ . '/../../config/variables.php';

$disciplineClasses = $this->view->disciplineClasses;

require __DIR__ . '/components/classCards.php';
?>

<section id="board" class="m-att">

    <div class="row main-container">

        <div class="col-lg-9 col-xl-8 mx-auto">

            <div class="m-page-head">
                <div>
                    <h5>Mural</h5>
                    <p>Avisos das suas turmas, do mais novo para o mais antigo. Publique em uma turma ou em várias de uma vez; fixe até 3 no topo do mural da turma.</p>
                </div>
            </div>

            <?php if (count($disciplineClasses) === 0) { ?>
                <div class="card m-panel m-empty">
                    <img src="<?= $app_url ?>/assets/img/illustrations/discipline_link.svg" alt="">
                    <p>Você ainda não tem turmas vinculadas no período letivo ativo.</p>
                </div>
            <?php } else { ?>

                <!-- Nova publicação (como um feed: caixa no topo, avisos embaixo) -->
                <form class="card m-panel m-post-form m-feed-composer" data-bd-form novalidate>
                    <label class="sr-only" for="bdText">Novo aviso</label>
                    <textarea class="form-control m-feed-text" id="bdText" name="text" rows="2" maxlength="2000" placeholder="Escreva um aviso para a turma…" required></textarea>

                    <div class="m-feed-row">
                        <label class="m-att-field">
                            <span class="m-att-label">Turma</span>
                            <select class="form-control" data-bd-class></select>
                        </label>
                        <label class="m-att-field" data-bd-discipline-field>
                            <span class="m-att-label">Disciplina</span>
                            <select class="form-control" name="disciplineClass" data-bd-discipline></select>
                        </label>
                    </div>
                    <div class="m-feed-more" data-bd-more>
                        <div class="m-att-field">
                            <span class="m-att-label">Tipo de aviso</span>
                            <div class="m-board-types" data-board-types>
                                <?php foreach ($this->view->boardTypes as $key => $t) { ?>
                                    <button type="button" class="m-board-type is-type-<?= $key ?> <?= $key === 'aviso' ? 'is-active' : '' ?>" data-type="<?= $key ?>" aria-pressed="<?= $key === 'aviso' ? 'true' : 'false' ?>"><i class="fas <?= htmlspecialchars((string) $t['icon']) ?>" aria-hidden="true"></i><?= htmlspecialchars($t['label']) ?></button>
                                <?php } ?>
                            </div>
                        </div>
                        <!-- avaliação e evento: data opcional, mostrada no quadradinho de calendário do card -->
                        <label class="m-att-field m-board-date" data-bd-date hidden>
                            <span class="m-att-label"><span data-bd-date-label>Data da avaliação</span> <small>(opcional)</small></span>
                            <input type="date" class="form-control" name="eventDate">
                        </label>
                        <!-- o mesmo aviso em outras turmas do professor (só as dele; o servidor confere) -->
                        <div class="m-att-field" data-bd-also-field hidden>
                            <div class="m-bd-also-head">
                                <span class="m-att-label">Publicar também em</span>
                                <button type="button" class="btn btn-link btn-sm" data-bd-also-all>Marcar todas</button>
                            </div>
                            <div class="m-att-subjects m-bd-also" data-bd-also role="group" aria-label="Outras turmas suas"></div>
                        </div>
                    </div>

                    <div class="m-post-form-actions">
                        <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input" id="bdPinned" name="pinned">
                            <label class="custom-control-label" for="bdPinned">Fixar no topo <small data-bd-pinned-count></small></label>
                        </div>
                        <button type="submit" class="btn btn-primary" data-bd-submit><i class="fas fa-paper-plane mr-2"></i>Publicar</button>
                    </div>
                </form>

                <div class="m-seg m-feed-filter" data-bd-filter role="group" aria-label="Filtrar por turma"></div>

                <div data-bd-posts aria-live="polite"></div>

            <?php } ?>

        </div>
    </div>

</section>

<script>
    window.MATER_BOARD = {
        classes: <?= json_encode($classesJson, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>,
        types: <?= json_encode($this->view->boardTypes, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>
    };
</script>
<script src="<?= asset('/assets/js/board.js') ?>" defer></script>
