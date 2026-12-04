<?php

require __DIR__ . '../../../../../config/variables.php';

$isGeneral = isset($this->view->typeTeacherList) && $this->view->typeTeacherList != 'class';
$colspan = 4;
$photoDir = "$app_url/assets/img/teacherProfilePhotos/";
?>

<?php if (count($this->view->listTeacher) >= 1) { ?>

    <?php foreach ($this->view->listTeacher as $key => $teacher) { ?>

        <?php
        $teacherId = (int) $teacher->id;
        $officialUrl = '/admin/observabilidade/professor?id=' . $teacherId;
        $photoUrl = $teacher->profile_photo == null
            ? $photoDir . 'foto-vazia.jpg'
            : $photoDir . htmlspecialchars((string) $teacher->profile_photo, ENT_QUOTES);
        $statusStr = (string) ($teacher->account_status ?? '');
        $statusClass = mb_stripos($statusStr, 'ativ') !== false ? 'm-pill-ok' : 'm-pill-bad';
        ?>

        <tr id="teacher<?= $teacherId ?>"<?= $isGeneral ? ' data-teacher-url="' . htmlspecialchars($officialUrl, ENT_QUOTES) . '"' : '' ?>>

            <?php if ($isGeneral) { ?>

                <td>
                    <a class="m-person-cell" href="<?= htmlspecialchars($officialUrl, ENT_QUOTES) ?>">
                        <img class="m-person-avatar" src="<?= $photoUrl ?>" alt="" onerror='this.src="<?= $photoDir ?>foto-vazia.jpg"' loading="lazy">
                        <span class="m-person-body">
                            <span class="m-person-name"><?= htmlspecialchars((string) $teacher->name, ENT_QUOTES) ?></span>
                            <?php if (!empty($teacher->email)) { ?><span class="m-person-meta"><?= htmlspecialchars((string) $teacher->email, ENT_QUOTES) ?></span><?php } ?>
                        </span>
                    </a>
                </td>

                <td><span class="m-pill <?= $statusClass ?>"><?= htmlspecialchars($statusStr, ENT_QUOTES) ?></span></td>
                <td><?= htmlspecialchars((string) $teacher->total_discipline, ENT_QUOTES) ?></td>
                <td class="text-right">
                    <span class="m-row-actions">
                        <a class="btn btn-light btn-icon" href="<?= htmlspecialchars($officialUrl, ENT_QUOTES) ?>" title="Abrir página" aria-label="Abrir página de <?= htmlspecialchars((string) $teacher->name, ENT_QUOTES) ?>"><i class="fas fa-eye" aria-hidden="true"></i></a>
                        <button type="button" class="btn btn-light btn-icon" data-teacher-profile="<?= $teacherId ?>" title="Editar cadastro" aria-label="Editar cadastro de <?= htmlspecialchars((string) $teacher->name, ENT_QUOTES) ?>"><i class="fas fa-pen" aria-hidden="true"></i></button>
                        <a class="btn btn-light btn-icon" href="/admin/mural?professor=<?= $teacherId ?>" title="Mensagem direta" aria-label="Mensagem direta para <?= htmlspecialchars((string) $teacher->name, ENT_QUOTES) ?>"><i class="fas fa-envelope" aria-hidden="true"></i></a>
                    </span>
                </td>

            <?php } else { ?>

                <td class="text-right">
                    <img class="miniature-photo" src="<?= $photoUrl ?>" alt="" onerror='this.src="<?= $photoDir ?>foto-vazia.jpg"'>
                </td>

                <td class="text-left"><?= htmlspecialchars((string) $teacher->name, ENT_QUOTES) ?></td>

                <td><?= htmlspecialchars((string) $teacher->email, ENT_QUOTES) ?></td>

                <td><?= htmlspecialchars((string) $teacher->discipline_name, ENT_QUOTES) ?></td>

            <?php } ?>
        </tr>

    <?php } ?>

    <tr class="mt-4">
        <td class="font-weight-bold text-muted" colspan="<?= $colspan ?>" style="pointer-events:none"><?= count($this->view->listTeacher) ?> docentes listados</td>
    </tr>

<?php } else { ?>

    <tr class="mt-4 thead-light">
        <td class="ml-3 text-muted" colspan="<?= $colspan ?>" style="pointer-events:none">Nenhum professor encontrado</td>
    </tr>

<?php } ?>
