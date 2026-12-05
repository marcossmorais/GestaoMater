<?php
require __DIR__ . '../../../config/variables.php';

// Perfil do administrador (e configurações da escola, para o Administrador) no mesmo padrão do perfil do aluno/docente.
// Os campos mantêm os nomes do formulário antigo: salvar continua em /admin/configuracoes/perfil/atualizar e /admin/configuracoes/atualizar.
$me = $this->view->data[0];
$photoDir = "$app_url/assets/img/adminProfilePhotos/";
$photo = $me->profile_photo ? $photoDir . $me->profile_photo : $photoDir . 'foto-vazia.jpg';
$full = $this->view->modalType == 'data-and-config';
$canConfig = $full && $_SESSION['Admin']['hierarchyFunction'] == 1;
$h = function ($v) { return htmlspecialchars((string) $v); };
// <option> atual primeiro e as demais sem repetir
$options = function ($currentValue, $currentText, $list) use ($h) {
    $html = '<option value="' . $h($currentValue) . '">' . $h($currentText) . '</option>';
    foreach ($list as $o) if ($o->option_value != $currentValue) $html .= '<option value="' . $h($o->option_value) . '">' . $h($o->option_text) . '</option>';
    return $html;
};
?>

<div class="m-profile m-profile-admin" id="adminProfile">

    <aside class="m-profile-side">
        <img class="m-profile-photo" src="<?= $h($photo) ?>" alt="" onerror="this.src='<?= $photoDir ?>foto-vazia.jpg'" <?= $full ? '' : 'data-toggle="modal" data-target="#profilePhotoModal" style="cursor: pointer" title="Trocar foto"' ?>>
        <h5><?= $h($me->name) ?></h5>
        <span class="m-sticker"><i class="fas fa-shield-alt"></i><?= $h($me->hierarchy_function) ?></span>
        <nav class="m-profile-nav" aria-label="Seções do perfil">
            <button type="button" class="is-active" data-profile-tab="dados"><i class="fas fa-user"></i>Dados gerais</button>
            <?php if ($canConfig) { ?><button type="button" data-profile-tab="config"><i class="fas fa-cogs"></i>Configurações</button><?php } ?>
            <?php if ($full) { ?><button type="button" data-profile-tab="interface"><i class="fas fa-magic"></i>Interface</button><?php } ?>
        </nav>

        <div class="modal fade" id="profilePhotoModal" tabindex="-1" aria-labelledby="profilePhotoModal" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header border-0">
                        <h5 class="modal-title" id="profilePhotoModal">Foto do perfil</h5>
                        <div class="row">
                            <div class="col-lg-12"> <button type="button" class="close text-rig close-modal" data-toggle="modal" data-target="#profilePhotoModal">
                                    <span><i class="fas fa-times-circle text-dark mr-3 mt-2"></i></span>
                                </button></div>
                        </div>
                    </div>

                    <div class="modal-body mb-3">

                        <div class="container-img col-lg-12 d-flex justify-content-center">

                            <img data-toggle="tooltip" data-placement="left" title="Para editar a foto de perfil do administrador, clique na área da imagem" class="mx-auto" src='<?= $this->view->data[0]->profile_photo == null ? $photoDir . "foto-vazia.jpg" : $photoDir . $this->view->data[0]->profile_photo ?>' onerror='this.src="<?= $photoDir . "foto-vazia.jpg" ?>" ' style="border-radius: 50%; cursor: pointer">

                        </div>

                        <form id="formUpdateProfilePhoto" method="POST" enctype="multipart/form-data">

                            <input type="file" id="profilePhoto" name="profilePhoto" accept="image/*">

                            <input type="hidden" id="id" value="<?= htmlspecialchars((string) $this->view->data[0]->id) ?>" name="id">

                            <input type="hidden" id="oldPhoto" name="oldPhoto" value="<?= htmlspecialchars((string) $this->view->data[0]->profile_photo) ?>">

                            <div class="row">

                                <div class="col-lg-12 mt-3 d-flex justify-content-end">

                                    <button id="updateImgAdmin" type='submit' disabled class="btn btn-success">Atualizar foto</button>

                                </div>

                            </div>

                        </form>

                    </div>


                </div>
    </aside>

    <div class="m-profile-main">

        <form id="adminDate<?= $h($me->id) ?>" data-profile-panel="dados" novalidate>

            <input type="hidden" value="<?= $h($me->id) ?>" name="adminId">
            <input type="hidden" value="<?= $h($me->telephone_id) ?>" name="telephoneId">
            <input type="hidden" value="<?= $h($me->address_id) ?>" name="addressId">

            <section class="m-profile-card">
                <header>
                    <h6><i class="fas fa-id-card"></i>Dados pessoais</h6>
                    <div class="m-profile-tools">
                        <button type="button" class="btn btn-light edit-data-icon" idElement="#adminDate<?= $h($me->id) ?>" formGroup="containerSettingsModal"><i class="fas fa-pen mr-2" aria-hidden="true"></i>Editar</button>
                        <button type="button" class="btn btn-primary update-data-icon" idElement="#adminDate<?= $h($me->id) ?>" routeUpdate="/admin/configuracoes/perfil/atualizar" toastData="Dados atualizados" routeData="#adminDate<?= $h($me->id) ?>" container="containerSettingsModal" routeList="/admin/configuracoes"><i class="fas fa-check mr-2" aria-hidden="true"></i>Salvar</button>
                    </div>
                </header>
                <div class="m-form-grid">
                    <label class="m-att-field m-span-2"><span class="m-att-label">Nome</span><input type="text" id="name" name="name" disabled class="form-control" value="<?= $h($me->name) ?>"></label>
                    <label class="m-att-field"><span class="m-att-label">CPF</span><input type="text" id="cpf" name="cpf" disabled class="form-control" value="<?= $h($me->cpf) ?>" inputmode="numeric"></label>
                    <label class="m-att-field"><span class="m-att-label">Sexo</span><select id="sex" name="sex" disabled class="form-control custom-select"><?= $options($me->sex_id, $me->sex, $this->view->availableSex) ?></select></label>
                    <label class="m-att-field"><span class="m-att-label">Nascimento</span><input type="date" id="birthDate" name="birthDate" disabled class="form-control" value="<?= $h($me->birth_date) ?>" max="2006-01-31" min="1940-01-31"></label>
                    <label class="m-att-field"><span class="m-att-label">Nacionalidade</span><input type="text" id="nationality" name="nationality" disabled class="form-control" value="<?= $h($me->nationality) ?>"></label>
                    <label class="m-att-field"><span class="m-att-label">Naturalidade</span><input type="text" id="naturalness" name="naturalness" disabled class="form-control" value="<?= $h($me->naturalness) ?>"></label>
                    <label class="m-att-field"><span class="m-att-label">Pessoa com deficiência</span><select id="pcd" name="pcd" disabled class="form-control custom-select"><?= $options($me->pcd_id, $me->pcd, $this->view->pcd) ?></select></label>
                    <label class="m-att-field"><span class="m-att-label">Tipo sanguíneo</span><select id="bloodType" name="bloodType" disabled class="form-control custom-select"><?= $options($me->blood_type_id, $me->blood_type, $this->view->bloodType) ?></select></label>
                </div>
            </section>

            <section class="m-profile-card">
                <header><h6><i class="fas fa-key"></i>Acesso ao sistema</h6></header>
                <div class="m-form-grid">
                    <label class="m-att-field"><span class="m-att-label">Código de acesso ao portal</span>
                        <span class="m-code-input">
                            <input id="accessCode" name="accessCode" type="password" disabled class="form-control" value="<?= $h($me->access_code) ?>" maxlength="30" autocomplete="off">
                            <button type="button" class="m-icon-btn" data-reveal aria-label="Mostrar código"><i class="fas fa-eye"></i></button>
                        </span>
                    </label>
                    <label class="m-att-field"><span class="m-att-label">Hierarquia no sistema</span><select id="hierarchyFunction" name="hierarchyFunction" disabled class="form-control custom-select"><?= $options($me->hierarchy_function_id, $me->hierarchy_function, $this->view->adminCurrentHierarchy == 1 ? $this->view->listHierarchyFunction : []) ?></select></label>
                    <label class="m-att-field"><span class="m-att-label">Situação da conta</span><select id="accountState" name="accountState" disabled class="form-control custom-select"><?= $options($me->account_state_id, $me->account_state, $this->view->accountStates) ?></select></label>
                </div>
            </section>

            <section class="m-profile-card">
                <header><h6><i class="fas fa-address-book"></i>Endereço e contato</h6></header>
                <div class="m-form-grid">
                    <label class="m-att-field m-span-2"><span class="m-att-label">E-mail</span><input id="email" name="email" type="email" disabled class="form-control" value="<?= $h($me->email) ?>"></label>
                    <label class="m-att-field"><span class="m-att-label">Telefone</span><input id="telephoneNumber" name="telephoneNumber" type="text" disabled class="form-control" value="<?= $h($me->telephone_number) ?>" inputmode="tel"></label>
                    <label class="m-att-field"><span class="m-att-label">CEP</span><input type="text" id="zipCode" name="zipCode" disabled class="form-control" value="<?= $h($me->zip_code) ?>" inputmode="numeric"></label>
                    <label class="m-att-field m-span-2"><span class="m-att-label">Endereço</span><input type="text" id="address" name="address" disabled class="form-control" value="<?= $h($me->address) ?>"></label>
                    <label class="m-att-field"><span class="m-att-label">Bairro</span><input type="text" id="district" name="district" disabled class="form-control" value="<?= $h($me->district) ?>"></label>
                    <label class="m-att-field"><span class="m-att-label">Município</span><input type="text" id="county" name="county" disabled class="form-control" value="<?= $h($me->county) ?>"></label>
                    <label class="m-att-field"><span class="m-att-label">UF</span><input type="text" id="uf" name="uf" disabled class="form-control" value="<?= $h($me->uf) ?>" maxlength="2"></label>
                </div>
            </section>
        </form>

        <?php if ($canConfig) { ?>
            <form id="formSettings" data-profile-panel="config" hidden novalidate>
                <section class="m-profile-card">
                    <header>
                        <h6><i class="fas fa-cogs"></i>Configurações da escola</h6>
                        <div class="m-profile-tools">
                            <button type="button" class="btn btn-light edit-data-icon" idElement="#formSettings" formGroup="containerSettingsModal"><i class="fas fa-pen mr-2" aria-hidden="true"></i>Editar</button>
                            <button type="button" class="btn btn-primary update-data-icon" idElement="#formSettings" routeUpdate="/admin/configuracoes/atualizar" toastData="Configurações atualizadas" routeData="#formSettings" container="containerSettingsModal" routeList="/admin/configuracoes"><i class="fas fa-check mr-2" aria-hidden="true"></i>Salvar</button>
                        </div>
                    </header>
                    <div class="m-form-grid m-form-grid-2">
                        <label class="m-att-field"><span class="m-att-label">Rematrículas</span><select class="custom-select form-control" disabled name="controlRematrug"><?= $options($this->view->currentStatusRematrium[0]->option_value, $this->view->currentStatusRematrium[0]->option_text, $this->view->registrationControlOptions) ?></select></label>
                        <label class="m-att-field"><span class="m-att-label">Unidades liberadas para edição</span><select class="custom-select form-control" disabled name="controlUnity"><?= $options($this->view->unitControlCurrent[0]->option_value, $this->view->unitControlCurrent[0]->option_text, $this->view->unitControlList) ?></select></label>
                        <label class="m-att-field"><span class="m-att-label">Planejamento em sequência</span>
                            <select class="custom-select form-control" disabled name="planningLock" id="planningLock">
                                <option value="1" <?= $this->view->planningLock->enabled ? 'selected' : '' ?>>Travado: planeja e registra dia a dia, na ordem</option>
                                <option value="0" <?= $this->view->planningLock->enabled ? '' : 'selected' ?>>Livre: qualquer ordem (registrar ainda exige o plano do dia)</option>
                            </select>
                        </label>
                        <label class="m-att-field"><span class="m-att-label">Sequência conta a partir de <small>vazio = início do ano letivo; antes desta data o registro é livre</small></span>
                            <input type="date" class="form-control" disabled name="planningSince" id="planningSince" value="<?= $h($this->view->planningLock->since) ?>">
                        </label>
                    </div>
                </section>
            </form>
        <?php } ?>

        <?php if ($full) { ?>
            <section class="m-profile-card" data-profile-panel="interface" hidden>
                <header><h6><i class="fas fa-magic"></i>Interface do portal</h6></header>
                <div class="custom-control custom-switch m-switch">
                    <input type="checkbox" class="custom-control-input" id="nightMode" portal="Admin">
                    <label class="custom-control-label" for="nightMode">Modo noturno</label>
                </div>
            </section>
        <?php } ?>

    </div>
</div>

<script>
    (function () {
        const root = document.getElementById('adminProfile');
        if (!root) return;
        root.querySelectorAll('[data-profile-tab]').forEach((tab) => tab.addEventListener('click', () => {
            root.querySelectorAll('[data-profile-tab]').forEach((t) => t.classList.toggle('is-active', t === tab));
            root.querySelectorAll('[data-profile-panel]').forEach((p) => { p.hidden = p.dataset.profilePanel !== tab.dataset.profileTab; });
        }));
        const reveal = root.querySelector('[data-reveal]');
        if (reveal) reveal.addEventListener('click', () => {
            const input = reveal.previousElementSibling;
            input.type = input.type === 'password' ? 'text' : 'password';
            reveal.querySelector('i').className = `fas ${input.type === 'password' ? 'fa-eye' : 'fa-eye-slash'}`;
        });
        if (localStorage.getItem('nightModeAdmin')) { const night = document.getElementById('nightMode'); if (night) night.checked = true; }
        if (window.jQuery && jQuery.fn.mask) {
            jQuery('#cpf').mask('000.000.000-00');
            jQuery('#zipCode').mask('00000-000');
            jQuery('#telephoneNumber').mask('(00) 00000-0000');
        }
    })();
</script>
