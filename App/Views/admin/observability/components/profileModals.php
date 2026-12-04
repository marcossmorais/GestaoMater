<?php
/**
 * Modais de perfil do aluno e do docente (os mesmos das listas), abertos por [data-student-profile] e [data-teacher-profile],
 * mais os modais auxiliares de nota e falta usados dentro do perfil do aluno.
 */
foreach (['profileStudentModal' => 'containerStudentProfileModal', 'profileTeacherModal' => 'containerTeacherProfileModal'] as $modal => $container) { ?>
    <div class="modal fade modal-profile" id="<?= $modal ?>" data-backdrop="static" data-keyboard="false" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-full">
            <div class="modal-content">
                <div class="row">
                    <div class="col-lg-12">
                        <button type="button" class="close text-rig" data-dismiss="modal" aria-label="Fechar">
                            <span aria-hidden="true"><i class="fas fa-times-circle text-info mr-3 mt-2"></i></span>
                        </button>
                    </div>
                </div>
                <div <?= $container ?> class="modal-body"></div>
            </div>
        </div>
    </div>
<?php } ?>

<div class="modal fade simple-modal" id="modalNote" tabindex="-1" aria-hidden="true" style="z-index:100000">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content" style="border-radius: 10px">
            <div class="row">
                <div class="col-lg-12">
                    <button type="button" class="close text-rig" data-dismiss="modal" aria-label="Fechar">
                        <span aria-hidden="true"><i class="fas fa-times-circle text-info mr-3 mt-2"></i></span>
                    </button>
                </div>
            </div>
            <div class="modal-body">
                <div containerModalNote class="row"></div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade simple-modal" id="modalLack" tabindex="-1" aria-hidden="true" style="z-index:100000">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="row">
                <div class="col-lg-12">
                    <button type="button" class="close text-rig" data-dismiss="modal" aria-label="Fechar">
                        <span aria-hidden="true"><i class="fas fa-times-circle text-info mr-3 mt-2"></i></span>
                    </button>
                </div>
            </div>
            <div class="modal-body">
                <div containerModalLack class="row"></div>
            </div>
        </div>
    </div>
</div>
