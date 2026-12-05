<?php
/**
 * Segmentos (Todos os segmentos · Fund. 1 · Fund. 2 · Médio). $stageUrl(etapa|null) monta o link mantendo os demais filtros.
 */
$currentStage = $this->view->filters['stage'];
?>
<nav class="m-seg m-obs-stages mb-3" aria-label="Segmento de ensino">
    <a class="btn <?= $currentStage === null ? 'is-active' : '' ?>" href="<?= htmlspecialchars($stageUrl(null), ENT_QUOTES) ?>" <?= $currentStage === null ? 'aria-current="page"' : '' ?>>Todos os segmentos</a>
    <?php foreach ($this->view->stages as $key => $s) { ?>
        <a class="btn <?= $currentStage === $key ? 'is-active' : '' ?>" href="<?= htmlspecialchars($stageUrl($key), ENT_QUOTES) ?>" title="<?= htmlspecialchars($s['label'], ENT_QUOTES) ?>" <?= $currentStage === $key ? 'aria-current="page"' : '' ?>><?= htmlspecialchars($s['short'], ENT_QUOTES) ?></a>
    <?php } ?>
</nav>
