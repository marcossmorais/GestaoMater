<?php
// Coordenação: frases prontas da escola, sugeridas aos professores no resumo da aula e no diário do dia
// (etapa 8 de docs/PLANO_COORDENACAO.md)
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES); };
$phrases = $this->view->phrases;
$active = count(array_filter($phrases, function ($p) { return $p->active; }));
?>

<section id="adminPhrases">
    <div class="row main-container">
        <div class="col-lg-11 mx-auto">

            <div class="m-page-head">
                <div>
                    <h5>Frases prontas</h5>
                    <p>Aparecem como sugestão enquanto o professor escreve o resumo da aula ou o diário do dia. Frase de uma disciplina só aparece no registro dela; frase geral aparece em todos.</p>
                </div>
            </div>

            <form class="card m-panel" data-phrase-form novalidate>
                <h6>Nova frase da escola</h6>
                <div class="m-lesson-row">
                    <label class="m-att-field m-phrase-text-field">
                        <span class="m-att-label">Frase</span>
                        <input type="text" class="form-control" name="text" maxlength="300" placeholder="Ex.: Correção coletiva das atividades." required>
                    </label>
                    <label class="m-att-field">
                        <span class="m-att-label">Disciplina</span>
                        <select class="form-control" name="disciplineId">
                            <option value="">Todas (geral)</option>
                            <?php foreach ($this->view->disciplines as $d) { ?>
                                <option value="<?= (int) $d->id ?>"><?= $h($d->name) ?></option>
                            <?php } ?>
                        </select>
                    </label>
                </div>
                <div class="m-plan-actions">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-plus mr-2"></i>Adicionar</button>
                </div>
            </form>

            <div class="card m-panel">
                <div class="m-panel-head">
                    <h6><i class="fas fa-comment-dots mr-2" aria-hidden="true"></i>Frases da escola</h6>
                    <span class="text-muted"><?= $active ?> ativa<?= $active === 1 ? '' : 's' ?></span>
                </div>
                <p class="m-obs-help">Os professores também guardam frases só deles (<?= (int) $this->view->personalCount ?> no total); essas não aparecem aqui.</p>
                <?php if (!$phrases) { ?>
                    <div class="m-empty"><p>Nenhuma frase cadastrada.</p></div>
                <?php } else { ?>
                    <ul class="m-phrase-admin">
                        <?php foreach ($phrases as $p) { ?>
                            <li class="<?= $p->active ? '' : 'is-off' ?>" data-phrase="<?= (int) $p->id ?>">
                                <div>
                                    <p><?= $h($p->text) ?></p>
                                    <small class="text-muted"><?= $h($p->discipline ?: 'Todas as disciplinas') ?> · usada <?= (int) $p->uses ?> <?= (int) $p->uses === 1 ? 'vez' : 'vezes' ?><?= $p->active ? '' : ' · desativada' ?></small>
                                </div>
                                <button type="button" class="btn btn-light btn-sm" data-phrase-active="<?= $p->active ? 0 : 1 ?>"><?= $p->active ? '<i class="fas fa-eye-slash mr-1"></i>Desativar' : '<i class="fas fa-eye mr-1"></i>Reativar' ?></button>
                            </li>
                        <?php } ?>
                    </ul>
                <?php } ?>
            </div>

        </div>
    </div>
</section>

<script src="<?= asset('/assets/js/adminPhrases.js') ?>" defer></script>
