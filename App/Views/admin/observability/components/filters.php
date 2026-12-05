<?php
/**
 * Filtros da observabilidade (GET). $filterAction = rota do formulário; $filterHidden = campos extras;
 * $filterShift = false esconde o turno; $filterClass = true mostra o filtro por turma.
 */
$f = $this->view->filters;
$activeChips = [];
if (!empty($f['unit'])) $activeChips[] = (int) $f['unit'] . 'º bimestre';
if (!empty($f['shift'])) {
    foreach ($this->view->shifts as $s) {
        if ((int) $s->id === (int) $f['shift']) { $activeChips[] = $s->name; break; }
    }
}
if (!empty($f['stage']) && isset($this->view->stages[$f['stage']])) {
    $activeChips[] = $this->view->stages[$f['stage']]['short'];
}
if (!empty($f['class']) && !empty($this->view->classOptions)) {
    foreach ($this->view->classOptions as $c) {
        if ((int) $c->id === (int) $f['class']) { $activeChips[] = $c->label; break; }
    }
}
$resetHidden = array_diff_key($filterHidden ?? [], ['etapa' => 1]);
$resetUrl = $filterAction . ($resetHidden ? '?' . http_build_query($resetHidden) : '');
?>

<form class="m-obs-filters" method="get" action="<?= htmlspecialchars($filterAction, ENT_QUOTES) ?>">
    <?php foreach ($filterHidden ?? [] as $name => $value) { ?>
        <input type="hidden" name="<?= htmlspecialchars($name, ENT_QUOTES) ?>" value="<?= htmlspecialchars($value, ENT_QUOTES) ?>">
    <?php } ?>

    <select name="periodo" class="form-control" aria-label="Período letivo" onchange="this.form.submit()">
        <?php foreach ($this->view->periods as $p) { ?>
            <option value="<?= (int) $p->id ?>" <?= (int) $p->id === $f['period'] ? 'selected' : '' ?>>Período <?= htmlspecialchars($p->year, ENT_QUOTES) ?></option>
        <?php } ?>
    </select>

    <select name="bimestre" class="form-control" aria-label="Bimestre" onchange="this.form.submit()">
        <option value="">Ano inteiro</option>
        <?php for ($u = 1; $u <= $this->view->rule['units']; $u++) { ?>
            <option value="<?= $u ?>" <?= $u === $f['unit'] ? 'selected' : '' ?>><?= $u ?>º bimestre</option>
        <?php } ?>
    </select>

    <?php if ($filterShift ?? true) { ?>
    <select name="turno" class="form-control" aria-label="Turno" onchange="this.form.submit()">
        <option value="">Todos os turnos</option>
        <?php foreach ($this->view->shifts as $s) { ?>
            <option value="<?= (int) $s->id ?>" <?= (int) $s->id === $f['shift'] ? 'selected' : '' ?>><?= htmlspecialchars($s->name, ENT_QUOTES) ?></option>
        <?php } ?>
    </select>
    <?php } ?>

    <?php if (($filterClass ?? false) && !empty($this->view->classOptions)) { ?>
    <select name="turma" class="form-control" aria-label="Turma" onchange="this.form.submit()">
        <option value="">Todas as turmas</option>
        <?php foreach ($this->view->classOptions as $c) { ?>
            <option value="<?= (int) $c->id ?>" <?= (int) $c->id === (int) ($f['class'] ?? 0) ? 'selected' : '' ?>><?= htmlspecialchars($c->label, ENT_QUOTES) ?></option>
        <?php } ?>
    </select>
    <?php } ?>

    <?php if ($activeChips) { ?>
        <span class="m-obs-active-filter">
            <span class="m-pill m-pill-info"><i class="fas fa-filter mr-1" aria-hidden="true"></i><?= htmlspecialchars(implode(' · ', $activeChips), ENT_QUOTES) ?></span>
            <a class="m-obs-clear" href="<?= htmlspecialchars($resetUrl, ENT_QUOTES) ?>">Limpar</a>
        </span>
    <?php } ?>

    <noscript><button type="submit" class="btn btn-primary">Filtrar</button></noscript>
</form>
