<?php
// Mural: área geral da coordenação no topo e avisos separados por matéria — portal do aluno
$board = $this->view->board ?? [];
$general = $this->view->generalBoard ?? [];
$disciplines = [];
foreach ($board as $p) $disciplines[$p->discipline] = ($disciplines[$p->discipline] ?? 0) + ($p->read_by_me ? 0 : 1);
ksort($disciplines);

// card no formato de feed (App/Views/components/feedPost.php)
$postCard = function ($post, $general) {
    $readAttr = $general ? 'data-board-general' : 'data-board-post';
    $first = $post->type === 'prova' ? 'Avaliação de' : 'Evento de';
    $card = [
        'attrs' => $readAttr . '="' . (int) $post->id . '"' . ($general ? '' : ' data-discipline="' . htmlspecialchars($post->discipline) . '"'),
        'type' => $post->type,
        'pinned' => (bool) $post->pinned,
        'read' => (bool) $post->read_by_me,
        'author' => $general ? 'Coordenação' : $post->teacher,
        'photo' => $general ? null : '/assets/img/teacherProfilePhotos/' . ($post->teacher_photo ?: 'foto-vazia.jpg'),
        'to' => $general ? 'Avisos da escola' : $post->discipline,
        'badges' => ($post->audience ?? '') === 'responsaveis' ? [['icon' => 'fa-users', 'label' => 'Para a família']] : [],
        'when' => $post->posted_when,
        'at' => $post->posted_at,
        'date' => \App\Models\TeacherStudent\ClassBoard::eventDate($post->event_date),
        'details' => $general ? [['Organização', 'Coordenação'], ['Para', ($post->audience ?? '') === 'responsaveis' ? 'Famílias da turma' : 'Alunos da turma']]
            : [[$first, $post->discipline], ['Professor', $post->teacher]],
        'text' => $post->text,
        'actions' => $post->read_by_me
            ? '<span class="m-post-read"><i class="fas fa-check-double" aria-hidden="true"></i>Lido</span>'
            : '<button type="button" class="m-post-act is-primary" data-board-read><i class="fas fa-check" aria-hidden="true"></i>Marcar como lido</button>',
    ];
    ob_start();
    require __DIR__ . '/../../components/feedPost.php';
    return ob_get_clean();
};
?>?>

<section class="m-board m-feed" id="studentBoard">

    <h5 class="title-mural"><i class="fas fa-school mr-2"></i>Geral da escola</h5>

    <?php if (!$general) { ?>
        <div class="card m-board-empty">Nenhum aviso da coordenação por enquanto.</div>
    <?php } ?>

    <?php foreach ($general as $post) echo $postCard($post, true); ?>

    <h5 class="title-mural mt-4"><i class="fas fa-thumbtack mr-2"></i>Por matéria</h5>

    <?php if (!$board) { ?>
        <div class="card m-board-empty">Nenhum aviso dos professores por enquanto.</div>
    <?php } else { ?>
        <div class="m-filter-chips" data-board-filter role="group" aria-label="Filtrar por matéria">
            <button type="button" class="m-att-subject is-active" data-board-value="">Todas</button>
            <?php foreach ($disciplines as $name => $unread) { ?>
                <button type="button" class="m-att-subject" data-board-value="<?= htmlspecialchars($name) ?>"><?= htmlspecialchars($name) ?><?php if ($unread) { ?> <b class="m-board-count"><?= (int) $unread ?></b><?php } ?></button>
            <?php } ?>
        </div>
        <?php foreach ($board as $post) echo $postCard($post, false); ?>
    <?php } ?>
</section>

<script>
    document.getElementById('studentBoard').addEventListener('click', async function (event) {
        const chip = event.target.closest('[data-board-value]');
        if (chip) {
            this.querySelectorAll('[data-board-value]').forEach((b) => b.classList.toggle('is-active', b === chip));
            this.querySelectorAll('[data-board-post]').forEach((p) => { p.hidden = chip.dataset.boardValue !== '' && p.dataset.discipline !== chip.dataset.boardValue; });
            return;
        }

        const button = event.target.closest('[data-board-read]');
        if (!button) return;
        const post = button.closest('[data-board-post], [data-board-general]');
        const general = post.hasAttribute('data-board-general');
        button.disabled = true;
        try {
            const response = await fetch(general ? '/portal-aluno/mural/geral/lido' : '/portal-aluno/mural/lido', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
                body: 'id=' + encodeURIComponent(general ? post.dataset.boardGeneral : post.dataset.boardPost)
            });
            if (!response.ok) throw new Error();
            post.classList.add('is-read');
            if (!general) {
                const count = this.querySelector(`[data-board-value="${CSS.escape(post.dataset.discipline)}"] .m-board-count`);
                if (count) {
                    const left = parseInt(count.textContent, 10) - 1;
                    if (left > 0) count.textContent = left; else count.remove();
                }
            }
            button.outerHTML = '<span class="m-post-read"><i class="fas fa-check-double" aria-hidden="true"></i>Lido</span>';
        } catch (e) {
            button.disabled = false;
        }
    });
</script>
