<?php
/**
 * Card do mural no formato de feed (portal do aluno e mural da coordenação; o portal docente monta o mesmo HTML em board.js).
 * Recebe $card:
 *   attrs    atributos data-* já escapados por quem chama
 *   type     aviso | prova | tarefa | material | evento | urgente
 *   pinned, read (bool; read = null quando não se aplica)
 *   author, photo (URL ou null = avatar da escola), to (destino, ex.: "1ª A · Física")
 *   badges   [['icon' => 'fa-users', 'label' => 'Para a família']] extras ao lado do tipo
 *   when, at (hora no feed e data completa no title)
 *   date     ClassBoard::eventDate() ou null · details [['Disciplina', 'Física'], …] do bloco de avaliação/evento
 *   text, actions (HTML pronto, escapado), stat (HTML pronto, escapado)
 */
$types = \App\Models\TeacherStudent\ClassBoard::TYPES;
$cardType = isset($types[$card['type']]) ? $card['type'] : 'aviso';
$typeInfo = $types[$cardType];
$withBlock = in_array($cardType, \App\Models\TeacherStudent\ClassBoard::WITH_DATE, true);
$cardDetails = $card['details'] ?? [];
if ($withBlock && !empty($card['date'])) array_splice($cardDetails, 1, 0, [['Data', $card['date']['long']]]);
?>
<article class="card m-post is-type-<?= htmlspecialchars($cardType) ?><?= !empty($card['pinned']) ? ' is-pinned' : '' ?><?= !empty($card['read']) ? ' is-read' : '' ?>" <?= $card['attrs'] ?? '' ?>>
    <header class="m-post-head">
        <?php if (!empty($card['photo'])) { ?>
            <img class="m-post-avatar" src="<?= htmlspecialchars($card['photo']) ?>" alt="" loading="lazy" onerror="this.onerror=null;this.src='/assets/img/teacherProfilePhotos/foto-vazia.jpg'">
        <?php } else { ?>
            <span class="m-post-avatar is-school" aria-hidden="true"><i class="fas fa-school"></i></span>
        <?php } ?>
        <div class="m-post-who">
            <p class="m-post-line">
                <strong><?= htmlspecialchars((string) $card['author']) ?></strong>
                <?php if (!empty($card['to'])) { ?><i class="fas fa-caret-right m-post-arrow" aria-label="para"></i><span class="m-post-to"><?= htmlspecialchars((string) $card['to']) ?></span><?php } ?>
            </p>
            <p class="m-post-meta">
                <time title="<?= htmlspecialchars((string) ($card['at'] ?? '')) ?>"><?= htmlspecialchars((string) ($card['when'] ?? $card['at'] ?? '')) ?></time>
                <span class="m-board-tag"><i class="fas <?= htmlspecialchars((string) $typeInfo['icon']) ?>" aria-hidden="true"></i><?= htmlspecialchars($typeInfo['label']) ?></span>
                <?php foreach ($card['badges'] ?? [] as $badge) { ?>
                    <span class="m-post-badge"><i class="fas <?= htmlspecialchars($badge['icon']) ?>" aria-hidden="true"></i><?= htmlspecialchars($badge['label']) ?></span>
                <?php } ?>
            </p>
        </div>
        <?php if (!empty($card['pinned'])) { ?><span class="m-post-pin" title="Fixado no topo"><i class="fas fa-thumbtack" aria-hidden="true"></i><span>Fixado</span></span><?php } ?>
    </header>

    <div class="m-post-body">
        <?php if ($withBlock) { ?>
            <div class="m-post-event">
                <?php if (!empty($card['date'])) { ?>
                    <div class="m-post-cal" aria-hidden="true"><span><?= htmlspecialchars($card['date']['weekday']) ?></span><b><?= (int) $card['date']['day'] ?></b><small><?= htmlspecialchars($card['date']['month']) ?></small></div>
                <?php } else { ?>
                    <div class="m-post-cal is-empty" aria-hidden="true"><i class="fas <?= htmlspecialchars((string) $typeInfo['icon']) ?>"></i></div>
                <?php } ?>
                <dl>
                    <?php foreach ($cardDetails as [$label, $value]) { ?>
                        <dt><?= htmlspecialchars((string) $label) ?></dt><dd><?= htmlspecialchars((string) $value) ?></dd>
                    <?php } ?>
                </dl>
            </div>
        <?php } ?>
        <p class="m-post-text"><?= nl2br(htmlspecialchars((string) $card['text'])) ?></p>
    </div>

    <?php if (!empty($card['actions']) || !empty($card['stat'])) { ?>
        <footer class="m-post-foot">
            <div class="m-post-actions"><?= $card['actions'] ?? '' ?></div>
            <?php if (!empty($card['stat'])) { ?><span class="m-post-stat"><?= $card['stat'] ?></span><?php } ?>
        </footer>
    <?php } ?>
</article>
