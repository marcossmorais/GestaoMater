<?php
// Coordenação: área de avaliações (etapa 6 de docs/PLANO_COORDENACAO.md) — roteiro, dia da prova e notas de cada
// avaliação do período ativo, com quem lançou e se a coordenação alterou alguma nota
use App\Models\Admin\Observability;
use App\Models\TeacherStudent\Gradebook;

$f = $this->view->filters;
$today = $this->view->today;
$options = $this->view->options;
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES); };
$br = function ($ymd) { return date('d/m/Y', strtotime($ymd)); };
$url = function (array $change) use ($f) {
    $q = array_filter([
        'bimestre' => $f['unit'] ?: null, 'etapa' => $f['stage'] ?: null, 'turma' => $f['classId'] ?: null,
        'professor' => $f['teacherId'] ?: null, 'situacao' => $f['situation'] ?: null,
    ] + [], function ($v) { return $v !== null; });
    foreach ($change as $k => $v) { if ($v === null || $v === '' || $v === 0) unset($q[$k]); else $q[$k] = $v; }
    return '/admin/avaliacoes' . ($q ? '?' . http_build_query($q) : '');
};
$situations = ['' => 'Todas', 'pendentes' => 'Notas pendentes', 'roteiro-novo' => 'Roteiro novo', 'sem-roteiro' => 'Sem roteiro', 'editadas' => 'Alteradas pela coordenação'];

$row = function ($e) use ($h, $br, $today) {
    if (!$e->has_guide) $guide = '<span class="m-pill m-pill-muted">Sem roteiro</span>';
    elseif ($e->guide_sent && !$e->guide_seen) $guide = '<span class="m-pill m-pill-warn">Roteiro novo</span>';
    else $guide = '<span class="m-pill m-pill-ok">Roteiro ' . ($e->guide_seen ? 'visto' : 'pronto') . '</span>';

    if ($e->date > $today) $grades = '<span class="m-pill m-pill-info">Ainda não aconteceu</span>';
    elseif ($e->missing) {
        $days = (int) round((strtotime($today) - strtotime($e->date)) / 86400);
        $grades = '<span class="m-pill ' . ($days > 7 ? 'm-pill-bad' : 'm-pill-warn') . '">' . (int) $e->graded . ' de ' . (int) $e->students . ' · faltam ' . (int) $e->missing . '</span>';
    } else $grades = '<span class="m-pill m-pill-ok">' . (int) $e->graded . ' de ' . (int) $e->students . '</span>';

    $s = $e->summary;
    $who = $s['firstBy'] ? $h($s['firstBy']) . ' · ' . date('d/m', strtotime($s['firstAt'])) : '—';
    if ($s['coordinationEdits']) $who .= ' <span class="m-pill m-pill-info" title="Notas alteradas pela coordenação"><i class="fas fa-pen mr-1" aria-hidden="true"></i>' . (int) $s['coordinationEdits'] . '</span>';

    $types = Gradebook::typeLabels($e->types);
    return '<tr>'
        . '<td data-label="Data"><strong>' . $h($br($e->date)) . '</strong></td>'
        . '<td data-label="Turma"><a href="/admin/avaliacoes/avaliacao?id=' . (int) $e->id . '" class="m-asm-link">' . $h($e->class_label . ' · ' . $e->discipline) . '</a></td>'
        . '<td data-label="Avaliação"><span>' . $h($e->description) . '<br><small class="text-muted">' . (int) $e->unity . 'º bimestre' . ($types ? ' · ' . $h($types) : '') . '</small></span></td>'
        . '<td data-label="Professor">' . $h($e->teacher) . '</td>'
        . '<td data-label="Roteiro">' . $guide . '</td>'
        . '<td data-label="Notas">' . $grades . '</td>'
        . '<td data-label="Lançou"><span>' . $who . '</span></td>'
        . '<td class="m-asm-open"><a class="btn btn-light btn-sm" href="/admin/avaliacoes/avaliacao?id=' . (int) $e->id . '" aria-label="Abrir a avaliação"><i class="fas fa-chevron-right"></i></a></td>'
        . '</tr>';
};
$table = function (array $exams) use ($row) {
    return '<div class="m-obs-scroll"><table class="m-obs-table m-asm-table"><thead><tr><th>Data</th><th>Turma · disciplina</th><th>Avaliação</th><th>Professor</th><th>Roteiro</th><th>Notas</th><th>Lançou</th><th></th></tr></thead><tbody>'
        . implode('', array_map($row, $exams)) . '</tbody></table></div>';
};
?>

<section id="adminAssessments">
    <div class="row main-container">
        <div class="col-lg-11 mx-auto">

            <div class="m-page-head">
                <div>
                    <h5>Avaliações</h5>
                    <p>Roteiro, dia da prova e notas de cada avaliação. Abra uma avaliação para ver quem lançou, pedir alteração ao professor ou alterar a nota.</p>
                </div>
            </div>

            <form class="card m-att-toolbar m-asm-filters" method="get" action="/admin/avaliacoes">
                <div class="m-att-field">
                    <span class="m-att-label">Bimestre</span>
                    <div class="m-seg">
                        <a href="<?= $h($url(['bimestre' => null])) ?>" role="button" class="btn <?= $f['unit'] === 0 ? 'is-active' : '' ?>">Todos</a>
                        <?php for ($u = 1; $u <= 4; $u++) { ?>
                            <a href="<?= $h($url(['bimestre' => $u])) ?>" role="button" class="btn <?= $f['unit'] === $u ? 'is-active' : '' ?>"><?= $u ?>º</a>
                        <?php } ?>
                    </div>
                </div>
                <div class="m-att-field">
                    <span class="m-att-label">Etapa</span>
                    <div class="m-seg">
                        <a href="<?= $h($url(['etapa' => null, 'turma' => null])) ?>" role="button" class="btn <?= $f['stage'] === '' ? 'is-active' : '' ?>">Todas</a>
                        <?php foreach (Observability::STAGES as $key => $stage) { ?>
                            <a href="<?= $h($url(['etapa' => $key, 'turma' => null])) ?>" role="button" class="btn <?= $f['stage'] === $key ? 'is-active' : '' ?>"><?= $h($stage['short']) ?></a>
                        <?php } ?>
                    </div>
                </div>
                <?php foreach (['bimestre' => $f['unit'], 'etapa' => $f['stage']] as $name => $value) { if ($value) { ?>
                    <input type="hidden" name="<?= $name ?>" value="<?= $h($value) ?>">
                <?php } } ?>
                <label class="m-att-field">
                    <span class="m-att-label">Turma</span>
                    <select class="form-control" name="turma" data-asm-autosubmit>
                        <option value="">Todas</option>
                        <?php foreach ($options['classes'] as $c) { if ($f['stage'] && $c->stage !== $f['stage']) continue; ?>
                            <option value="<?= (int) $c->id ?>" <?= (int) $c->id === $f['classId'] ? 'selected' : '' ?>><?= $h($c->label) ?></option>
                        <?php } ?>
                    </select>
                </label>
                <label class="m-att-field">
                    <span class="m-att-label">Professor</span>
                    <select class="form-control" name="professor" data-asm-autosubmit>
                        <option value="">Todos</option>
                        <?php foreach ($options['teachers'] as $t) { ?>
                            <option value="<?= (int) $t->id ?>" <?= (int) $t->id === $f['teacherId'] ? 'selected' : '' ?>><?= $h($t->name) ?></option>
                        <?php } ?>
                    </select>
                </label>
                <label class="m-att-field">
                    <span class="m-att-label">Situação</span>
                    <select class="form-control" name="situacao" data-asm-autosubmit>
                        <?php foreach ($situations as $key => $label) { ?>
                            <option value="<?= $h($key) ?>" <?= $f['situation'] === $key ? 'selected' : '' ?>><?= $h($label) ?></option>
                        <?php } ?>
                    </select>
                </label>
                <noscript><button type="submit" class="btn btn-primary">Filtrar</button></noscript>
            </form>

            <div class="card m-panel">
                <div class="m-panel-head">
                    <h6><i class="fas fa-calendar-day mr-2" aria-hidden="true"></i>Próximas provas</h6>
                    <span class="text-muted"><?= count($this->view->upcoming) ?></span>
                </div>
                <?php if ($this->view->upcoming) { echo $table($this->view->upcoming); } else { ?>
                    <div class="m-empty"><p>Nenhuma prova marcada a partir de hoje<?= $f['situation'] || $f['unit'] || $f['classId'] || $f['teacherId'] || $f['stage'] ? ' com esses filtros' : '' ?>.</p></div>
                <?php } ?>
            </div>

            <div class="card m-panel">
                <div class="m-panel-head">
                    <h6><i class="fas fa-marker mr-2" aria-hidden="true"></i>Já aplicadas</h6>
                    <span class="text-muted"><?= count($this->view->past) ?></span>
                </div>
                <?php if ($this->view->past) { echo $table($this->view->past); } else { ?>
                    <div class="m-empty"><p>Nenhuma avaliação aplicada<?= $f['situation'] || $f['unit'] || $f['classId'] || $f['teacherId'] || $f['stage'] ? ' com esses filtros' : '' ?>.</p></div>
                <?php } ?>
            </div>

        </div>
    </div>
</section>

<script src="<?= asset('/assets/js/adminAssessments.js') ?>" defer></script>
