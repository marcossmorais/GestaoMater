<?php

if (count($this->view->listClass) >= 1) {

    foreach ($this->view->listClass as $i => $class) { ?>

        <?php
        $shift = substr((string) $class->shift, 0, 1);
        $classId = (int) $class->class_id;
        $label = $class->course . '-' . $class->series_acronym . $shift . '-' . $class->ballot;
        $officialUrl = '/admin/observabilidade/turma?id=' . $classId;
        ?>

        <tr id="classe<?= $classId ?>" data-class-url="<?= htmlspecialchars($officialUrl, ENT_QUOTES) ?>">
            <td><a class="m-obs-link" href="<?= htmlspecialchars($officialUrl, ENT_QUOTES) ?>"><?= htmlspecialchars($label, ENT_QUOTES) ?></a></td>
            <td><?= htmlspecialchars((string) $class->classroom_number, ENT_QUOTES) ?></td>
            <td><?= htmlspecialchars((string) $class->student_total, ENT_QUOTES) ?></td>
            <td><?= htmlspecialchars((string) $class->school_term, ENT_QUOTES) ?></td>
            <td class="text-right">
                <button type="button" class="btn btn-sm btn-light" data-class-profile="<?= $classId ?>"><i class="fas fa-sliders-h mr-1" aria-hidden="true"></i>Gerenciar</button>
            </td>
        </tr>

    <?php } ?>

    <tr class="mt-4">
        <td colspan="5" class="font-weight-bold" style="pointer-events:none"><?= count($this->view->listClass) ?> turmas listadas <i class="fas fa-history ml-2"></i></td>
    </tr>

<?php } else { ?>

    <tr class="mt-4">
        <td colspan="5" style="pointer-events:none">Nenhuma turma encontrada <i class="fas fa-history ml-2"></i></td>
    </tr>

<?php } ?>
