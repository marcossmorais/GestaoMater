<?php
require __DIR__ . '../../../../config/variables.php';

$adminInboxCounts = \MF\Model\Container::getModel('Admin\\Inbox')->cachedCounts();
$adminInboxTotal = (int) ($adminInboxCounts['total'] ?? 0);

$path = rtrim((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
$aba = (string) ($_GET['aba'] ?? '');

$adminActiveNav = '';
if ($path === '/admin/home') {
    $adminActiveNav = 'painel';
} elseif (strpos($path, '/admin/observabilidade/turma') === 0 || strpos($path, '/admin/carometro') === 0) {
    $adminActiveNav = 'turmas';
} elseif (strpos($path, '/admin/observabilidade/professor') === 0 || strpos($path, '/admin/professor') === 0) {
    $adminActiveNav = 'professores';
} elseif (strpos($path, '/admin/observabilidade/aluno') === 0 || strpos($path, '/admin/aluno') === 0) {
    $adminActiveNav = 'alunos';
} elseif ($path === '/admin/observabilidade') {
    if (($_GET['modo'] ?? '') === 'obs' || $aba === 'disciplinas') {
        $adminActiveNav = 'observabilidade';
    } elseif ($aba === 'professores') {
        $adminActiveNav = 'professores';
    } else {
        $adminActiveNav = 'turmas';
    }
} elseif (strpos($path, '/admin/avaliacoes') === 0) {
    $adminActiveNav = 'avaliacoes';
} elseif (strpos($path, '/admin/pedagogico') === 0 || strpos($path, '/admin/ocorrencias') === 0) {
    $adminActiveNav = 'pendencias';
} elseif (strpos($path, '/admin/mural') === 0) {
    $adminActiveNav = 'mural';
} elseif (strpos($path, '/admin/cronograma') === 0) {
    $adminActiveNav = 'cronograma';
} elseif (strpos($path, '/admin/gestao') === 0 || strpos($path, '/admin/frases') === 0) {
    $adminActiveNav = 'estrutura';
} elseif (strpos($path, '/admin/administrador') === 0) {
    $adminActiveNav = 'equipe';
} elseif (strpos($path, '/admin/importacao') === 0) {
    $adminActiveNav = 'importacao';
} elseif (strpos($path, '/admin/auditoria') === 0) {
    $adminActiveNav = 'auditoria';
}

$isPrincipal = (int) ($_SESSION['Admin']['hierarchyFunction'] ?? 0) === 1;

$renderNavItem = function (string $key, string $href, string $icon, string $label, int $badge = 0) use ($adminActiveNav) {
    $active = $adminActiveNav === $key;
    $liClass = $active ? ' class="link-active"' : '';
    $aria = $active ? ' aria-current="page"' : '';
    $safeHref = htmlspecialchars($href, ENT_QUOTES);
    $safeLabel = htmlspecialchars($label, ENT_QUOTES);
    $badgeHtml = $badge > 0 ? '<span class="m-nav-badge" aria-label="' . $badge . ' pendentes">' . ($badge > 99 ? '99+' : $badge) . '</span>' : '';
    echo '<li' . $liClass . '><a href="' . $safeHref . '" title="' . $safeLabel . '"' . $aria . '><i class="fas ' . $icon . '" aria-hidden="true"></i><span class="link-name">' . $safeLabel . '</span>' . $badgeHtml . '</a></li>' . "\n";
};
?>

<div id="left-panel" class="row">

    <nav id="sidebar" aria-label="Menu principal">

        <div class="col-lg-12 logo d-flex justify-content-center">
            <img class="logo-light" src="<?= $app_url ?>/assets/img/logo-components/logo-completa-480.png" alt="Mater">
            <img class="logo-dark" src="<?= $app_url ?>/assets/img/logo-components/logo-completa-branca-480.png" alt="Mater">
            <img class="logo-mini logo-mini-light" src="<?= $app_url ?>/assets/img/logo-components/logo.png" alt="Mater">
            <img class="logo-mini logo-mini-dark" src="<?= $app_url ?>/assets/img/logo-components/logo-branco.png" alt="Mater">
        </div>

        <ul class="sidebar-lists">

            <li id="minimize"><a href="#" title="Minimizar"><i class="fas fa-chevron-circle-left" aria-hidden="true"></i><span class="link-name">Minimizar</span></a></li>

            <p class="m-side-group">Menu</p>
            <?php
            $renderNavItem('painel', '/admin/home', 'fa-home', 'Painel');
            $renderNavItem('turmas', '/admin/observabilidade?aba=turmas', 'fa-users', 'Turmas');
            $renderNavItem('alunos', '/admin/aluno/lista', 'fa-user-graduate', 'Alunos');
            $renderNavItem('professores', '/admin/observabilidade?aba=professores', 'fa-chalkboard-teacher', 'Docentes');
            $renderNavItem('avaliacoes', '/admin/avaliacoes', 'fa-marker', 'Avaliações');
            $renderNavItem('pendencias', '/admin/pedagogico', 'fa-inbox', 'Pendências', $adminInboxTotal);
            $renderNavItem('mural', '/admin/mural', 'fa-thumbtack', 'Mural');
            $renderNavItem('cronograma', '/admin/cronograma', 'fa-calendar-alt', 'Cronograma');
            $renderNavItem('observabilidade', '/admin/observabilidade?aba=disciplinas', 'fa-chart-line', 'Observabilidade');
            ?>

            <p class="m-side-group">Escola</p>
            <?php
            $renderNavItem('estrutura', '/admin/gestao', 'fa-sliders-h', 'Gestão escolar');
            ?>

            <?php if ($isPrincipal) { ?>
            <p class="m-side-group">Sistema</p>
            <?php
            $renderNavItem('equipe', '/admin/administrador/lista', 'fa-user-cog', 'Equipe');
            $renderNavItem('importacao', '/admin/importacao', 'fa-file-import', 'Importação');
            $renderNavItem('auditoria', '/admin/auditoria', 'fa-history', 'Auditoria');
            ?>
            <?php } ?>

            <div class="footer-panel">
                <li><a href="#" id="settings" title="Configurações"><i class="fas fa-cog" aria-hidden="true"></i><span class="link-name">Configurações</span></a></li>
                <li><a href="/admin/sair" title="Sair"><i class="fas fa-sign-out-alt" aria-hidden="true"></i><span class="link-name">Sair</span></a></li>
            </div>

        </ul>

    </nav>

</div>
