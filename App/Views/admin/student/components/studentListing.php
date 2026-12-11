<?php

require __DIR__ . '../../../../../config/variables.php';

$isGeneral = isset($this->view->typeStudentList) && $this->view->typeStudentList != 'class';
$colspan = 4;
$photoDir = "$app_url/assets/img/studentProfilePhotos/";
?>

<?php if (count($this->view->listStudent) >= 1) { ?>

    <?php foreach ($this->view->listStudent as $key => $student) { ?>

        <?php
        $enrollmentId = (int) ($student->enrollment_id ?? 0);
        $officialUrl = $enrollmentId > 0 ? '/admin/observabilidade/aluno?id=' . $enrollmentId : '';
        $photoUrl = $student->profile_photo == null
            ? $photoDir . 'foto-vazia.jpg'
            : $photoDir . htmlspecialchars((string) $student->profile_photo, ENT_QUOTES);
        $sit = (string) ($student->situation ?? '');
        $sitClass = mb_stripos($sit, 'cursando') !== false || mb_stripos($sit, 'aprovad') !== false
            ? 'm-pill-ok'
            : (mb_stripos($sit, 'reprovad') !== false || mb_stripos($sit, 'desist') !== false ? 'm-pill-bad' : 'm-pill-info');
        ?>

        <tr id="aluno<?= $enrollmentId ?>"<?= $isGeneral && $officialUrl ? ' data-student-url="' . htmlspecialchars($officialUrl, ENT_QUOTES) . '"' : '' ?>>

            <?php if ($isGeneral) { ?>

                <td>
                    <?php if ($officialUrl) { ?>
                        <a class="m-person-cell" href="<?= htmlspecialchars($officialUrl, ENT_QUOTES) ?>">
                            <img class="m-person-avatar" src="<?= $photoUrl ?>" alt="" onerror='this.src="<?= $photoDir ?>foto-vazia.jpg"' loading="lazy">
                            <span class="m-person-body">
                                <span class="m-person-name"><?= htmlspecialchars((string) $student->name, ENT_QUOTES) ?></span>
                                <?php if (!empty($student->email)) { ?><span class="m-person-meta"><?= htmlspecialchars((string) $student->email, ENT_QUOTES) ?></span><?php } ?>
                            </span>
                        </a>
                    <?php } else { ?>
                        <span class="m-person-cell">
                            <img class="m-person-avatar" src="<?= $photoUrl ?>" alt="" onerror='this.src="<?= $photoDir ?>foto-vazia.jpg"' loading="lazy">
                            <span class="m-person-body">
                                <span class="m-person-name"><?= htmlspecialchars((string) $student->name, ENT_QUOTES) ?></span>
                                <?php if (!empty($student->email)) { ?><span class="m-person-meta"><?= htmlspecialchars((string) $student->email, ENT_QUOTES) ?></span><?php } ?>
                            </span>
                        </span>
                    <?php } ?>
                </td>

                <td><?= htmlspecialchars((string) ($student->acronym_series . ' ' . $student->ballot . ' · ' . $student->course . ' · ' . $student->shift), ENT_QUOTES) ?></td>

                <td><span class="m-pill <?= $sitClass ?>"><?= htmlspecialchars($sit, ENT_QUOTES) ?></span></td>

                <td class="text-right">
                    <?php if ($enrollmentId > 0) { ?>
                        <span class="m-row-actions">
                            <a class="btn btn-light btn-icon" href="<?= htmlspecialchars($officialUrl, ENT_QUOTES) ?>" title="Abrir ficha" aria-label="Abrir ficha de <?= htmlspecialchars((string) $student->name, ENT_QUOTES) ?>"><i class="fas fa-eye" aria-hidden="true"></i></a>
                            <button type="button" class="btn btn-light btn-icon" data-student-profile="<?= $enrollmentId ?>" title="Editar cadastro" aria-label="Editar cadastro de <?= htmlspecialchars((string) $student->name, ENT_QUOTES) ?>"><i class="fas fa-pen" aria-hidden="true"></i></button>
                        </span>
                    <?php } else { ?>
                        <span class="text-muted small">Sem matrícula ativa</span>
                    <?php } ?>
                </td>

            <?php } else { ?>

                <td class="text-right">
                    <img class="miniature-photo" src="<?= $photoUrl ?>" alt="" onerror='this.src="<?= $photoDir ?>foto-vazia.jpg"'>
                </td>

                <td class="text-left"><?= htmlspecialchars((string) $student->name, ENT_QUOTES) ?></td>

                <td><?= htmlspecialchars((string) $student->email, ENT_QUOTES) ?></td>

                <td><?= htmlspecialchars($sit, ENT_QUOTES) ?></td>

            <?php } ?>

        </tr>

    <?php } ?>

    <tr class="mt-4">
        <td class="font-weight-bold text-muted" colspan="<?= $colspan ?>" style="pointer-events:none"><?= count($this->view->listStudent) ?> alunos listados</td>
    </tr>

<?php } else { ?>

    <tr class="mt-4 thead-light">
        <td class="ml-3 text-muted" colspan="<?= $colspan ?>" style="pointer-events:none">Nenhum aluno encontrado</td>
    </tr>

<?php } ?>
