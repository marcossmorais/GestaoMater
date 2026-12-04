<?php 
require __DIR__ . '../../../../config/variables.php';
?>

<div id="left-panel" class="row">

    <nav id="sidebar">

    <div class="col-lg-12 logo d-flex justify-content-center">
        <img class="logo-light" src="<?= $app_url ?>/assets/img/logo-components/logo-completa-480.png" alt="Mater">
        <img class="logo-dark" src="<?= $app_url ?>/assets/img/logo-components/logo-completa-branca-480.png" alt="Mater">
        <img class="logo-mini" src="<?= $app_url ?>/assets/img/app/icon-192.png" alt="Mater">
    </div>

        <ul class="sidebar-lists">

            <li id="minimize"><a  href="#"><i class="fas fa-chevron-circle-left text-white"></i><span class="link-name">Minimilizar</span></a></li>

            <li name="home"><a href="/admin/home"><i class="fas fa-home"></i><span class="link-name">Home</span></a></li>

            <li name="gestao"><a href="/admin/gestao"><i class="fas fa-sliders-h"></i><span class="link-name">Gestão geral</span></a></li>

            <li name="mural"><a href="/admin/mural"><i class="fas fa-thumbtack"></i><span class="link-name">Mural geral</span></a></li>
            <li name="ocorrencias"><a href="/admin/ocorrencias"><i class="fas fa-flag"></i><span class="link-name">Ocorrências</span></a></li>
            <li name="cronograma"><a href="/admin/cronograma"><i class="fas fa-calendar-alt"></i><span class="link-name">Cronograma</span></a></li>

            <li name="pedagogico"><a href="/admin/pedagogico"><i class="fas fa-inbox"></i><span class="link-name">Recebidos</span></a></li>

            <li name="avaliacoes"><a href="/admin/avaliacoes"><i class="fas fa-marker"></i><span class="link-name">Avaliações</span></a></li>
            <li name="frases"><a href="/admin/frases"><i class="fas fa-comment-dots"></i><span class="link-name">Frases prontas</span></a></li>

            <li name="observabilidade"><a href="/admin/observabilidade"><i class="fas fa-chart-line"></i><span class="link-name">Observabilidade</span></a></li>
            <li name="carometro"><a href="/admin/carometro"><i class="fas fa-portrait"></i><span class="link-name">Carômetro</span></a></li>

            <?php if ((int) $_SESSION['Admin']['hierarchyFunction'] === 1) { ?>
            <!-- importação e virada de ano: só o Administrador (o roteador também bloqueia) -->
            <li name="importacao"><a href="/admin/importacao"><i class="fas fa-file-import"></i><span class="link-name">Importação</span></a></li>

            <li name="auditoria"><a href="/admin/auditoria"><i class="fas fa-history"></i><span class="link-name">Auditoria</span></a></li>
            <?php } ?>

            <hr class='bg-white col-lg-9 mx-auto'>

            <p>Navegação</p>

            <li data-toggle="collapse" href="#student" role="button" aria-expanded="false" aria-controls="student" class="active link-collapse" name="aluno">
                <a><i class="fas fa-users"></i><span class="link-name">Aluno</span><i fa-angle-right class="fas fa-angle-right pr-3"></i></a>
            </li>

            <div class="collapse" id="student">
                <li><a href='/admin/aluno/cadastro'>Cadastrar</a></li>
                <li><a href='/admin/aluno/lista'>Buscar</a></li>
            </div>

            <li data-toggle="collapse" href="#teacher" name="professor" role="button" aria-expanded="false" aria-controls="teacher" class="active link-collapse">
                <a><i class="fas fa-chalkboard-teacher"></i><span class="link-name">Docente</span><i fa-angle-right class="fas fa-angle-right pr-3"></i></a>
            </li>

            <div class="collapse" id="teacher">
                <li><a href='/admin/professor/cadastro'>Cadastrar</a></li>
                <li><a href='/admin/professor/lista'>Buscar</a></li>
            </div>         

            <?php if(($_SESSION['Admin']['hierarchyFunction'] == 1)){ ?>
            
            <li data-toggle="collapse" href="#administrador" role="button" aria-expanded="false" aria-controls="admin" class="active link-collapse" name="administrador">
                <a><i class="fas fa-user-cog"></i><span class="link-name">Administrador</span><i fa-angle-right class="fas fa-angle-right pr-3"></i></a>
            </li>

            <div class="collapse" id="administrador">
                <li><a href='/admin/administrador/cadastro'>Cadastrar</a></li>
                <li><a href='/admin/administrador/lista'>Buscar</a></li>
            </div>

            <?php } ?>

            <div class="footer-panel">
                <li><a class="" href="#" id="settings"><i class="fas fa-cog"></i><span class="link-name">Configurações</span></a></li>
            </div>

        </ul>


    </nav>

</div>