<?php
// Área de avaliações do docente (etapa 6): notas e roteiro (com o dia da prova) em abas de uma área só.
// Uso: $assessmentTab = 'notas' | 'roteiros' antes do require.
?>
<nav class="m-seg m-class-tabs m-asm-tabs" aria-label="Avaliações">
    <a href="/portal-docente/notas" class="btn <?= $assessmentTab === 'notas' ? 'is-active' : '' ?>" <?= $assessmentTab === 'notas' ? 'aria-current="page"' : '' ?>><i class="fas fa-marker mr-2" aria-hidden="true"></i>Notas</a>
    <a href="/portal-docente/roteiros" class="btn <?= $assessmentTab === 'roteiros' ? 'is-active' : '' ?>" <?= $assessmentTab === 'roteiros' ? 'aria-current="page"' : '' ?>><i class="fas fa-route mr-2" aria-hidden="true"></i>Roteiro e dia da prova</a>
</nav>
