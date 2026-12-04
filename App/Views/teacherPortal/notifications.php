<?php
// Notificações da coordenação para o professor (sininho): revisão do planejamento e chamada de atenção
use App\Models\Teacher\Notification;

$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES); };
?>

<section id="notifications" class="m-att">
    <div class="row main-container">
        <div class="col-lg-11 mx-auto">

            <div class="m-page-head">
                <div>
                    <h5>Notificações</h5>
                    <p>Recados da coordenação sobre o seu planejamento e os seus registros.</p>
                </div>
            </div>

            <?php if (!$this->view->notifications) { ?>
                <div class="card m-panel m-empty"><p>Nenhuma notificação por enquanto.</p></div>
            <?php } else { ?>
                <ul class="m-notes-list">
                    <?php foreach ($this->view->notifications as $n) {
                        [$label, $icon] = Notification::TYPES[$n->type] ?? ['Notificação', 'fa-bell'];
                    ?>
                        <li class="card m-panel m-note is-<?= $h($n->type) ?> <?= $n->read ? '' : 'is-unread' ?>">
                            <i class="fas <?= $h($icon) ?>" aria-hidden="true"></i>
                            <div>
                                <p class="m-note-head"><b><?= $h($label) ?></b><?= $n->read ? '' : ' <span class="m-pill m-pill-info">nova</span>' ?></p>
                                <p class="m-note-text"><?= $h($n->text) ?></p>
                                <p class="m-note-meta"><?= $h($n->created_at) ?><?= $n->author ? ' · ' . $h($n->author) : '' ?></p>
                                <?php if ($n->link) { ?><a class="btn btn-light btn-sm" href="<?= $h($n->link) ?>"><i class="fas fa-arrow-right mr-2"></i>Ver</a><?php } ?>
                            </div>
                        </li>
                    <?php } ?>
                </ul>
            <?php } ?>

        </div>
    </div>
</section>
