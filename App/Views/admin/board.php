<?php
use App\Models\TeacherStudent\ClassBoard;
use App\Models\TeacherStudent\GeneralBoard;

$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES); };
$types = ClassBoard::TYPES;
$audiences = GeneralBoard::AUDIENCES;
$posts = $this->view->posts;
$current = $this->view->audience;
$startCompose = !empty($this->view->teacherId);

$prepared = [];
foreach ($posts as $p) {
    $type = $types[$p->type] ?? $types['aviso'];
    $audience = $audiences[$p->audience] ?? $audiences['alunos'];
    $read = (int) $p->read_total;
    $of = (int) $p->audience_total;
    $direct = $p->teacher_name !== null;
    $target = $direct ? 'Para ' . $p->teacher_name : ($p->audience === 'professores' ? 'Todos os professores' : ($p->class_label ?: 'Toda a escola'));
    $readers = ['professores' => 'professores', 'responsaveis' => 'famílias', 'alunos' => 'alunos'][$p->audience] ?? 'alunos';
    $stat = $direct
        ? ($read ? 'Lida' : 'Não lida')
        : $read . ' de ' . $of . ' ' . $readers . ($of ? ' (' . round($read * 100 / $of) . '%)' : '');

    $prepared[] = [
        'id' => (int) $p->id,
        'type' => $p->type,
        'typeLabel' => $type['label'],
        'typeIcon' => $type['icon'],
        'audienceLabel' => $direct ? 'Mensagem direta' : $audience['label'],
        'audienceIcon' => $audience['icon'],
        'pinned' => (bool) $p->pinned,
        'direct' => $direct,
        'target' => $target,
        'when' => $p->posted_when,
        'at' => $p->posted_at,
        'eventDate' => $p->event_date ? date('d/m/Y', strtotime($p->event_date)) : '',
        'text' => (string) $p->text,
        'stat' => $stat,
    ];
}
$first = $prepared[0] ?? null;
?>

<section id="adminBoard" class="m-att">

    <div class="row main-container">

        <div class="col-lg-11 mx-auto">

            <div class="m-page-head">
                <div>
                    <h5>Mural</h5>
                </div>
                <div class="m-actions">
                    <button type="button" class="btn btn-primary" data-board-compose-toggle aria-expanded="<?= $startCompose ? 'true' : 'false' ?>"><i class="fas fa-plus mr-2" aria-hidden="true"></i>Novo aviso</button>
                </div>
            </div>

            <form class="card m-panel m-post-form mb-3" data-admin-board-form<?= $startCompose ? '' : ' hidden' ?> novalidate>
                <div class="m-att-field">
                    <span class="m-att-label">Para quem</span>
                    <div class="m-board-types m-board-audiences" data-board-audiences role="group" aria-label="Público">
                        <?php foreach ($audiences as $key => $a) { ?>
                            <button type="button" class="m-board-type <?= $key === 'alunos' ? 'is-active' : '' ?>" data-audience="<?= $key ?>" aria-pressed="<?= $key === 'alunos' ? 'true' : 'false' ?>"><i class="fas <?= $h($a['icon']) ?>" aria-hidden="true"></i><?= $h($a['label']) ?></button>
                        <?php } ?>
                    </div>
                </div>
                <fieldset class="m-att-field m-class-picks" data-board-classes>
                    <legend class="m-att-label">Turmas <small>(vazio = toda a escola)</small></legend>
                    <div class="m-class-picks-list">
                        <?php foreach ($this->view->classes as $c) { ?>
                            <label><input type="checkbox" name="classes" value="<?= (int) $c->id ?>"> <?= $h($c->label) ?></label>
                        <?php } ?>
                    </div>
                    <p class="m-class-picks-summary" data-board-classes-summary>Toda a escola</p>
                </fieldset>
                <label class="m-att-field d-none" data-board-teachers>
                    <span class="m-att-label">Professor</span>
                    <select class="form-control" name="teacher">
                        <option value="">Todos os professores ativos</option>
                        <?php foreach ($this->view->teachers as $t) { ?>
                            <option value="<?= (int) $t->id ?>" <?= (int) $t->id === $this->view->teacherId ? 'selected' : '' ?>><?= $h($t->name) ?></option>
                        <?php } ?>
                    </select>
                </label>
                <div class="m-att-field">
                    <span class="m-att-label">Tipo</span>
                    <div class="m-board-types" data-board-types>
                        <?php foreach ($types as $key => $t) { ?>
                            <button type="button" class="m-board-type is-type-<?= $key ?> <?= $key === 'aviso' ? 'is-active' : '' ?>" data-type="<?= $key ?>" aria-pressed="<?= $key === 'aviso' ? 'true' : 'false' ?>"><i class="fas <?= $h($t['icon']) ?>" aria-hidden="true"></i><?= $h($t['label']) ?></button>
                        <?php } ?>
                    </div>
                </div>
                <label class="m-att-field m-board-date" data-board-date hidden>
                    <span class="m-att-label" data-board-date-label>Data da avaliação <small>(opcional)</small></span>
                    <input type="date" class="form-control" name="eventDate">
                </label>
                <label class="m-att-field">
                    <span class="m-att-label">Mensagem</span>
                    <textarea class="form-control" name="text" rows="3" maxlength="2000" required placeholder="Ex.: Reunião de pais na quarta-feira, às 19h"></textarea>
                </label>
                <div class="m-post-form-actions">
                    <label class="m-overview-low mb-0" data-board-pin><input type="checkbox" name="pinned"> Fixar no topo</label>
                    <div class="m-actions">
                        <button type="button" class="btn btn-light" data-board-compose-cancel>Cancelar</button>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane mr-2"></i>Publicar</button>
                    </div>
                </div>
            </form>

            <nav class="m-seg m-board-filter mb-3" aria-label="Filtrar por público">
                <a class="btn <?= $current === '' ? 'is-active' : '' ?>" href="/admin/mural">Todos</a>
                <?php foreach ($audiences as $key => $a) { ?>
                    <a class="btn <?= $current === $key ? 'is-active' : '' ?>" href="/admin/mural?publico=<?= $key ?>"><?= $h($a['label']) ?></a>
                <?php } ?>
                <a class="btn <?= $current === 'direto' ? 'is-active' : '' ?>" href="/admin/mural?publico=direto">Mensagens diretas</a>
            </nav>

            <?php if (!$prepared) { ?>
                <div class="card m-panel m-empty"><?= $current === 'direto' ? 'Nenhuma mensagem direta enviada.' : 'Nenhum aviso publicado.' ?></div>
            <?php } else { ?>
                <div class="m-board-split">
                    <div class="m-board-list" role="list">
                        <?php foreach ($prepared as $idx => $item) { ?>
                            <button type="button" class="m-board-row<?= $idx === 0 ? ' is-selected' : '' ?>" data-board-select="<?= $idx ?>">
                                <span class="m-board-row-ico"><i class="fas <?= $h($item['typeIcon']) ?>" aria-hidden="true"></i></span>
                                <span class="m-board-row-body">
                                    <span class="m-board-row-top">
                                        <strong><?= $h($item['target']) ?></strong>
                                        <small><?= $h($item['when']) ?></small>
                                    </span>
                                    <p class="m-board-row-preview"><?= $h($item['text']) ?></p>
                                    <span class="m-board-row-meta">
                                        <span class="m-pill m-pill-info"><?= $h($item['audienceLabel']) ?></span>
                                        <span class="m-pill m-pill-muted"><?= $h($item['typeLabel']) ?></span>
                                        <?php if ($item['pinned']) { ?><span class="m-pill m-pill-warn"><i class="fas fa-thumbtack mr-1" aria-hidden="true"></i>Fixado</span><?php } ?>
                                        <span><?= $h($item['stat']) ?></span>
                                    </span>
                                </span>
                            </button>
                        <?php } ?>
                    </div>

                    <article class="card m-panel m-board-detail" data-board-detail data-admin-post="<?= $first['id'] ?>">
                        <div class="m-panel-head">
                            <h6 data-bd-title><?= $h($first['target']) ?></h6>
                            <div class="d-flex align-items-center" style="gap:6px" data-bd-pills>
                                <span class="m-pill m-pill-info"><?= $h($first['audienceLabel']) ?></span>
                                <span class="m-pill m-pill-muted"><?= $h($first['typeLabel']) ?></span>
                                <?php if ($first['pinned']) { ?><span class="m-pill m-pill-warn"><i class="fas fa-thumbtack mr-1" aria-hidden="true"></i>Fixado</span><?php } ?>
                            </div>
                        </div>
                        <div class="m-board-detail-meta" data-bd-meta>
                            <span><i class="far fa-clock mr-1" aria-hidden="true"></i><?= $h($first['at']) ?></span>
                            <?php if ($first['eventDate']) { ?><span><i class="far fa-calendar mr-1" aria-hidden="true"></i><?= $h($first['eventDate']) ?></span><?php } ?>
                            <span><i class="far fa-eye mr-1" aria-hidden="true"></i><?= $h($first['stat']) ?></span>
                        </div>
                        <div class="m-board-detail-text" data-bd-text><?= nl2br($h($first['text'])) ?></div>
                        <div class="m-board-detail-actions" data-bd-actions>
                            <?php if (!$first['direct']) { ?>
                                <button type="button" class="btn btn-light btn-sm" data-admin-pin="<?= $first['pinned'] ? 0 : 1 ?>"><i class="fas fa-thumbtack mr-2" aria-hidden="true"></i><?= $first['pinned'] ? 'Desafixar' : 'Fixar' ?></button>
                            <?php } ?>
                            <button type="button" class="btn btn-light btn-sm text-danger ml-auto" data-admin-delete><i class="fas fa-trash-alt mr-2" aria-hidden="true"></i>Excluir</button>
                        </div>
                    </article>
                </div>
            <?php } ?>

        </div>
    </div>

</section>

<script>
    (function () {
        const root = document.getElementById('adminBoard');
        const posts = <?= json_encode($prepared, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
        const form = root.querySelector('[data-admin-board-form]');
        const composeBtn = root.querySelector('[data-board-compose-toggle]');
        const cancelBtn = root.querySelector('[data-board-compose-cancel]');
        const classes = root.querySelector('[data-board-classes]');
        const summary = root.querySelector('[data-board-classes-summary]');
        const teachers = root.querySelector('[data-board-teachers]');
        const teacherSelect = teachers.querySelector('select');
        const pinField = root.querySelector('[data-board-pin]');
        let type = 'aviso';
        let audience = 'alunos';

        const escapeHtml = (s) => String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');

        function setCompose(open) {
            form.hidden = !open;
            if (composeBtn) composeBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) {
                const ta = form.querySelector('[name="text"]');
                if (ta) ta.focus();
            }
        }
        if (composeBtn) composeBtn.addEventListener('click', () => setCompose(form.hidden));
        if (cancelBtn) cancelBtn.addEventListener('click', () => setCompose(false));

        // mestre-detalhe: troca o aviso exibido na coluna direita
        const detail = root.querySelector('[data-board-detail]');
        function showPost(index) {
            const p = posts[index];
            if (!p || !detail) return;
            detail.dataset.adminPost = String(p.id);
            detail.querySelector('[data-bd-title]').textContent = p.target;
            detail.querySelector('[data-bd-pills]').innerHTML =
                `<span class="m-pill m-pill-info">${escapeHtml(p.audienceLabel)}</span>`
                + `<span class="m-pill m-pill-muted">${escapeHtml(p.typeLabel)}</span>`
                + (p.pinned ? `<span class="m-pill m-pill-warn"><i class="fas fa-thumbtack mr-1" aria-hidden="true"></i>Fixado</span>` : '');
            detail.querySelector('[data-bd-meta]').innerHTML =
                `<span><i class="far fa-clock mr-1" aria-hidden="true"></i>${escapeHtml(p.at)}</span>`
                + (p.eventDate ? `<span><i class="far fa-calendar mr-1" aria-hidden="true"></i>${escapeHtml(p.eventDate)}</span>` : '')
                + `<span><i class="far fa-eye mr-1" aria-hidden="true"></i>${escapeHtml(p.stat)}</span>`;
            detail.querySelector('[data-bd-text]').innerHTML = escapeHtml(p.text).replace(/\n/g, '<br>');
            detail.querySelector('[data-bd-actions]').innerHTML =
                (p.direct ? '' : `<button type="button" class="btn btn-light btn-sm" data-admin-pin="${p.pinned ? 0 : 1}"><i class="fas fa-thumbtack mr-2" aria-hidden="true"></i>${p.pinned ? 'Desafixar' : 'Fixar'}</button>`)
                + `<button type="button" class="btn btn-light btn-sm text-danger ml-auto" data-admin-delete><i class="fas fa-trash-alt mr-2" aria-hidden="true"></i>Excluir</button>`;
            root.querySelectorAll('[data-board-select]').forEach((b) => {
                b.classList.toggle('is-selected', parseInt(b.dataset.boardSelect, 10) === index);
            });
        }

        root.addEventListener('click', (event) => {
            const row = event.target.closest('[data-board-select]');
            if (row) {
                showPost(parseInt(row.dataset.boardSelect, 10));
            }
        });

        function syncTeacher() {
            const direct = audience === 'professores' && teacherSelect.value !== '';
            pinField.classList.toggle('d-none', direct);
            if (direct) pinField.querySelector('input').checked = false;
        }
        teacherSelect.addEventListener('change', syncTeacher);

        const dateField = root.querySelector('[data-board-date]');
        function syncDate() {
            const on = type === 'prova' || type === 'evento';
            dateField.hidden = !on;
            dateField.querySelector('[data-board-date-label]').firstChild.textContent = type === 'evento' ? 'Data do evento ' : 'Data da avaliação ';
            if (!on) dateField.querySelector('input').value = '';
        }

        const errors = {
            'limite-fixados': 'Já há 3 avisos fixados para esse público. Desafixe um antes.',
            'texto-invalido': 'Escreva o aviso (até 2.000 caracteres).',
            'turma-invalida': 'Uma das turmas escolhidas não existe mais. Recarregue a página.',
            'professor-invalido': 'Esse professor não está mais ativo. Recarregue a página.',
            'direta-sem-fixar': 'Mensagem direta não pode ser fixada.',
            'data-invalida': 'Data inválida. Escolha no calendário.'
        };

        async function post(url, body) {
            const response = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(body) });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(result.error || 'falha');
        }

        function fail(e, fallback) {
            if (typeof tools !== 'undefined' && tools.showToast) tools.showToast(errors[e.message] || fallback, 'bg-danger');
            else window.alert(errors[e.message] || fallback);
        }

        function busy(button, on) {
            if (typeof tools !== 'undefined' && tools.busy) tools.busy(button, on);
            else if (button) button.disabled = on;
        }

        function done(message) {
            if (typeof tools !== 'undefined' && tools.toastAfterReload) tools.toastAfterReload(message);
            window.location.reload();
        }

        function pick(group, attr, button) {
            root.querySelectorAll('[' + group + '] [' + attr + ']').forEach((b) => {
                b.classList.toggle('is-active', b === button);
                b.setAttribute('aria-pressed', b === button);
            });
        }

        root.querySelector('[data-board-types]').addEventListener('click', (event) => {
            const button = event.target.closest('[data-type]');
            if (!button) return;
            type = button.dataset.type;
            pick('data-board-types', 'data-type', button);
            syncDate();
        });

        root.querySelector('[data-board-audiences]').addEventListener('click', (event) => {
            const button = event.target.closest('[data-audience]');
            if (!button) return;
            audience = button.dataset.audience;
            pick('data-board-audiences', 'data-audience', button);
            classes.classList.toggle('d-none', audience === 'professores');
            teachers.classList.toggle('d-none', audience !== 'professores');
            syncTeacher();
        });

        if (teacherSelect.value) root.querySelector('[data-audience="professores"]').click();

        classes.addEventListener('change', () => {
            const checked = classes.querySelectorAll('input:checked').length;
            summary.textContent = checked ? checked + (checked === 1 ? ' turma escolhida' : ' turmas escolhidas') : 'Toda a escola';
        });

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const data = new FormData(form);
            const text = (data.get('text') || '').trim();
            if (!text) return form.querySelector('[name="text"]').focus();
            const picked = audience === 'professores' ? [] : data.getAll('classes').map((v) => parseInt(v, 10));
            const submit = form.querySelector('[type="submit"]');
            if (submit.disabled) return;
            busy(submit, true);
            try {
                const teacher = audience === 'professores' ? parseInt(teacherSelect.value, 10) || null : null;
                await post('/admin/mural/publicar', { text, type, audience, classes: picked, teacher, eventDate: data.get('eventDate') || '', pinned: !teacher && data.get('pinned') === 'on' });
                done(teacher ? 'Mensagem enviada ao professor' : 'Aviso publicado');
            } catch (e) {
                busy(submit, false);
                fail(e, 'Não foi possível publicar. Tente de novo.');
            }
        });

        root.addEventListener('click', async (event) => {
            const pin = event.target.closest('[data-admin-pin]');
            const del = event.target.closest('[data-admin-delete]');
            if (!pin && !del) return;
            if (del && !window.confirm('Excluir este aviso?')) return;
            const id = parseInt((pin || del).closest('[data-admin-post]').dataset.adminPost, 10);
            busy(pin || del, true);
            try {
                if (pin) await post('/admin/mural/fixar', { id, pinned: pin.dataset.adminPin === '1' });
                if (del) await post('/admin/mural/excluir', { id });
                done(del ? 'Aviso excluído' : (pin.dataset.adminPin === '1' ? 'Aviso fixado' : 'Aviso desafixado'));
            } catch (e) {
                busy(pin || del, false);
                fail(e, 'Não foi possível concluir. Tente de novo.');
            }
        });
    })();
</script>
