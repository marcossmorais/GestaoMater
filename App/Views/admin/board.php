<?php
use App\Models\TeacherStudent\ClassBoard;
use App\Models\TeacherStudent\GeneralBoard;

$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES); };
$types = ClassBoard::TYPES;
$audiences = GeneralBoard::AUDIENCES;
$posts = $this->view->posts;
$current = $this->view->audience;
$startCompose = !empty($this->view->teacherId);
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
                    <span class="m-att-label">Tipo de aviso</span>
                    <div class="m-board-types" data-board-types>
                        <?php foreach ($types as $key => $t) { ?>
                            <button type="button" class="m-board-type is-type-<?= $key ?> <?= $key === 'aviso' ? 'is-active' : '' ?>" data-type="<?= $key ?>" aria-pressed="<?= $key === 'aviso' ? 'true' : 'false' ?>"><i class="fas <?= $h($t['icon']) ?>" aria-hidden="true"></i><?= $h($t['label']) ?></button>
                        <?php } ?>
                    </div>
                </div>
                <label class="m-att-field m-board-date" data-board-date hidden>
                    <span class="m-att-label" data-board-date-label>Data do evento <small>(opcional)</small></span>
                    <input type="date" class="form-control" name="eventDate">
                </label>
                <textarea class="form-control mb-3" name="text" rows="3" maxlength="2000" placeholder="Escreva o aviso…"></textarea>
                <div class="m-post-form-bar">
                    <label class="m-check" data-board-pin><input type="checkbox" name="pinned"> Fixar no topo</label>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane mr-2" aria-hidden="true"></i>Publicar</button>
                </div>
            </form>

            <nav class="m-seg m-board-filter mb-3" aria-label="Filtrar avisos por público">
                <a class="btn <?= $current === '' ? 'is-active' : '' ?>" href="/admin/mural">Todos</a>
                <?php foreach ($audiences as $key => $a) { ?>
                    <a class="btn <?= $current === $key ? 'is-active' : '' ?>" href="/admin/mural?publico=<?= $key ?>"><?= $h($a['label']) ?></a>
                <?php } ?>
                <a class="btn <?= $current === 'direto' ? 'is-active' : '' ?>" href="/admin/mural?publico=direto">Mensagens diretas</a>
            </nav>

            <?php if (!$posts) { ?>
                <div class="card m-panel m-empty"><?= $current === 'direto' ? 'Nenhuma mensagem direta enviada' : 'Nenhum aviso geral publicado' . ($current ? ' para ' . $h(mb_strtolower($audiences[$current]['label'])) : '') ?>.</div>
            <?php } else { ?>
                <div class="m-board-feed">
                    <?php foreach ($posts as $p) {
                        $audience = $audiences[$p->audience] ?? $audiences['alunos'];
                        $read = (int) $p->read_total;
                        $of = (int) $p->audience_total;
                        $direct = $p->teacher_name !== null;
                        $target = $direct ? 'Mensagem direta para ' . $p->teacher_name : ($p->audience === 'professores' ? 'Todos os professores' : ($p->class_label ?: 'Toda a escola'));
                        $readers = ['professores' => 'professores', 'responsaveis' => 'famílias', 'alunos' => 'alunos'][$p->audience] ?? 'alunos';
                        $card = [
                            'attrs' => 'data-admin-post="' . (int) $p->id . '"',
                            'type' => $p->type,
                            'pinned' => (bool) $p->pinned,
                            'author' => 'Coordenação',
                            'photo' => null,
                            'to' => $target,
                            'badges' => [['icon' => (string) $audience['icon'], 'label' => $direct ? 'Mensagem direta' : $audience['label']]],
                            'when' => $p->posted_when,
                            'at' => $p->posted_at,
                            'date' => ClassBoard::eventDate($p->event_date),
                            'details' => [['Organização', 'Coordenação'], ['Para', $target]],
                            'text' => $p->text,
                            'actions' => ($direct ? '' : '<button type="button" class="m-post-act" data-admin-pin="' . ($p->pinned ? 0 : 1) . '"><i class="fas fa-thumbtack" aria-hidden="true"></i>' . ($p->pinned ? 'Desafixar' : 'Fixar') . '</button>')
                                . '<button type="button" class="m-post-act is-danger" data-admin-delete><i class="fas fa-trash-alt" aria-hidden="true"></i>Excluir</button>',
                            'stat' => $direct
                                ? '<i class="fas ' . ($read ? 'fa-check-double' : 'fa-check') . '" aria-hidden="true"></i>' . ($read ? 'Lida' : 'Ainda não lida')
                                : '<i class="far fa-eye" aria-hidden="true"></i>' . $read . ' de ' . $of . ' ' . $readers . ($of ? ' · ' . round($read * 100 / $of) . '%' : ''),
                        ];
                        require __DIR__ . '/../components/feedPost.php';
                    } ?>
                </div>
            <?php } ?>

        </div>
    </div>

</section>

<script>
    (function () {
        const root = document.getElementById('adminBoard');
        const form = root.querySelector('[data-admin-board-form]');
        const composeBtn = root.querySelector('[data-board-compose-toggle]');
        const classes = root.querySelector('[data-board-classes]');
        const summary = root.querySelector('[data-board-classes-summary]');
        const teachers = root.querySelector('[data-board-teachers]');
        const teacherSelect = teachers.querySelector('select');
        const pinField = root.querySelector('[data-board-pin]');
        let type = 'aviso';
        let audience = 'alunos';

        if (composeBtn) {
            composeBtn.addEventListener('click', () => {
                const open = form.hidden;
                form.hidden = !open;
                composeBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
                if (open) form.querySelector('[name="text"]').focus();
            });
        }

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
            if (del && !window.confirm('Excluir este aviso? Ele some para todos que recebem.')) return;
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
