<?php
$navActive = $adminActiveNav ?? '';
$inboxCount = isset($adminInboxTotal) ? (int) $adminInboxTotal : 0;
?>
<nav class="navbar fixed-bottom navbar-expand p-2 rounded-0" id="navbarBottom" style="border-radius: 0px" aria-label="Navegação rápida">

<div class="collapse navbar-collapse" id="navbarSupportedContent">

    <ul class="navbar-nav">

        <li class="nav-item">
            <a class="nav-link<?= $navActive === 'painel' ? ' link-active' : '' ?>" href="/admin/home"<?= $navActive === 'painel' ? ' aria-current="page"' : '' ?>><i class="fas fa-home" aria-hidden="true"></i> <span>Painel</span></a>
        </li>

        <li class="nav-item">
            <a class="nav-link<?= $navActive === 'turmas' ? ' link-active' : '' ?>" href="/admin/observabilidade?aba=turmas"<?= $navActive === 'turmas' ? ' aria-current="page"' : '' ?>><i class="fas fa-users" aria-hidden="true"></i> <span>Turmas</span></a>
        </li>

        <li class="nav-item">
            <a class="nav-link m-nav-bottom-inbox<?= $navActive === 'pendencias' ? ' link-active' : '' ?>" href="/admin/pedagogico"<?= $navActive === 'pendencias' ? ' aria-current="page"' : '' ?>>
                <span class="m-nav-bottom-ico">
                    <i class="fas fa-inbox" aria-hidden="true"></i>
                    <?php if ($inboxCount > 0) { ?>
                        <span class="m-nav-badge m-nav-badge-sm" aria-label="<?= $inboxCount ?> pendentes"><?= $inboxCount > 99 ? '99+' : $inboxCount ?></span>
                    <?php } ?>
                </span>
                <span>Pendências</span>
            </a>
        </li>

        <li class="nav-item">
            <button type="button" class="nav-link m-more-toggle bars-xs" aria-label="Mais opções"><i class="fas fa-bars" aria-hidden="true"></i> <span>Mais</span></button>
        </li>

    </ul>

</div>

</nav>
