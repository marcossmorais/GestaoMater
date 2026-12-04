<?php

require __DIR__ . '../../../../../config/variables.php';

$isGeneral = isset($this->view->typeStudentList) && $this->view->typeStudentList != 'class';
$colspan = $isGeneral ? 6 : 4;
?>

<?php if (count($this->view->listStudent) >= 1) { ?>

    <?php foreach ($this->view->listStudent as $key => $student) { ?>

        <?php
        $photoDir = "$app_url/assets/img/studentProfilePhotos/";
        $enrollmentId = (int) ($student->enrollment_id ?? 0);
        $officialUrl = $enrollmentId > 0 ? '/admin/observabilidade/aluno?id=' . $enrollmentId : '';
        ?>

        <tr class="" id="aluno<?= $enrollmentId ?>"<?= $isGeneral && $officialUrl ? ' data-student-url="' . htmlspecialchars($officialUrl, ENT_QUOTES) . '"' : '' ?>>

            <td class="text-right">
                <img class="miniature-photo" src='<?= $student->profile_photo == null ? $photoDir . "foto-vazia.jpg" : $photoDir . htmlspecialchars((string) $student->profile_photo, ENT_QUOTES) ?>' alt="" onerror='this.src="<?= $photoDir . "foto-vazia.jpg" ?>"'>
            </td>

            <td class="text-left">
                <?php if ($isGeneral && $officialUrl) { ?>
                    <a class="m-obs-link" href="<?= htmlspecialchars($officialUrl, ENT_QUOTES) ?>"><?= htmlspecialchars((string) $student->name, ENT_QUOTES) ?></a>
                <?php } else { ?>
                    <?= htmlspecialchars((string) $student->name, ENT_QUOTES) ?>
                <?php } ?>
            </td>

            <?php if ($isGeneral) { ?>

                <td><?= htmlspecialchars((string) $student->email, ENT_QUOTES) ?></td>

                <td><?= htmlspecialchars((string) ($student->acronym_series . ' ' . $student->ballot . ' - ' . $student->course . ' - ' . $student->shift), ENT_QUOTES) ?></td>

                <td><?= htmlspecialchars((string) $student->situation, ENT_QUOTES) ?></td>

                <td class="text-right">
                    <?php if ($enrollmentId > 0) { ?>
                        <button type="button" class="btn btn-sm btn-light" data-student-profile="<?= $enrollmentId ?>"><i class="fas fa-user-edit mr-1" aria-hidden="true"></i>Editar cadastro</button>
                    <?php } else { ?>
                        <span class="text-muted small">Sem matrícula ativa</span>
                    <?php } ?>
                </td>

            <?php } else { ?>

                <td><?= htmlspecialchars((string) $student->email, ENT_QUOTES) ?></td>

                <td><?= htmlspecialchars((string) $student->situation, ENT_QUOTES) ?></td>

            <?php } ?>

        </tr>

    <?php } ?>

    <tr class="mt-4">
        <td class="font-weight-bold" colspan="<?= $colspan ?>" style="pointer-events:none"><?= count($this->view->listStudent) ?> alunos listados <i class="fas fa-history ml-2"></i></td>
    </tr>

<?php } else { ?>

    <tr class="mt-4 thead-light">
        <td class="ml-3" colspan="<?= $colspan ?>" style="pointer-events:none">Nenhum aluno encontrado</td>
    </tr>

<?php } ?>
