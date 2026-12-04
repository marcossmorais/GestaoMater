<?php

require __DIR__ . '../../../../../config/variables.php';

$isGeneral = isset($this->view->typeTeacherList) && $this->view->typeTeacherList != 'class';
$colspan = $isGeneral ? 6 : 4;
?>

<?php if (count($this->view->listTeacher) >= 1) { ?>

    <?php foreach ($this->view->listTeacher as $key => $teacher) { ?>

        <?php
        $photoDir = "$app_url/assets/img/teacherProfilePhotos/";
        $teacherId = (int) $teacher->id;
        $officialUrl = '/admin/observabilidade/professor?id=' . $teacherId;
        ?>

        <tr class="" id="teacher<?= $teacherId ?>"<?= $isGeneral ? ' data-teacher-url="' . htmlspecialchars($officialUrl, ENT_QUOTES) . '"' : '' ?>>

            <td class="text-right">
                <img class="miniature-photo" src='<?= $teacher->profile_photo == null ? $photoDir . "foto-vazia.jpg" : $photoDir . htmlspecialchars((string) $teacher->profile_photo, ENT_QUOTES) ?>' alt="" onerror='this.src="<?= $photoDir . "foto-vazia.jpg" ?>"'>
            </td>

            <td class="text-left">
                <?php if ($isGeneral) { ?>
                    <a class="m-obs-link" href="<?= htmlspecialchars($officialUrl, ENT_QUOTES) ?>"><?= htmlspecialchars((string) $teacher->name, ENT_QUOTES) ?></a>
                <?php } else { ?>
                    <?= htmlspecialchars((string) $teacher->name, ENT_QUOTES) ?>
                <?php } ?>
            </td>

            <?php if ($isGeneral) { ?>

                <td><?= htmlspecialchars((string) $teacher->email, ENT_QUOTES) ?></td>
                <td><?= htmlspecialchars((string) $teacher->account_status, ENT_QUOTES) ?></td>
                <td><?= htmlspecialchars((string) $teacher->total_discipline, ENT_QUOTES) ?></td>
                <td class="text-right">
                    <button type="button" class="btn btn-sm btn-light" data-teacher-profile="<?= $teacherId ?>"><i class="fas fa-user-edit mr-1" aria-hidden="true"></i>Editar cadastro</button>
                </td>

            <?php } else { ?>

                <td><?= htmlspecialchars((string) $teacher->email, ENT_QUOTES) ?></td>

                <td class=""><?= htmlspecialchars((string) $teacher->discipline_name, ENT_QUOTES) ?></td>

            <?php } ?>
        </tr>

    <?php } ?>

    <tr class="mt-4">
        <td class="font-weight-bold" colspan="<?= $colspan ?>" style="pointer-events:none"><?= count($this->view->listTeacher) ?> docentes listados <i class="fas fa-history ml-2"></i></td>
    </tr>

<?php } else { ?>

    <tr class="mt-4 thead-light">
        <td class="ml-3" colspan="<?= $colspan ?>" style="pointer-events:none">Nenhum professor encontrado</td>
    </tr>

<?php } ?>
