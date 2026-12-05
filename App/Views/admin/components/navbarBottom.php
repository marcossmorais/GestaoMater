<?php
$navActive = $adminActiveNav ?? '';
$inboxCount = isset($adminInboxTotal) ? (int) $adminInboxTotal : 0;
?>
<nav class="navbar fixed-bottom navbar-expand p-2 rounded-0" id="navbarBottom" style="border-radius: 0px" aria-label="Navegação rápida">

<div class="collapse navbar-collapse" id="navbarSupportedContent">

    <ul class="navbar-nav">

        <li class="nav-item">
            <a class="nav-link<?= $navActive === 'observabilidade' ? ' link-active' : '' ?>" href="/admin/observabilidade?aba=disciplinas"<?= $navActive === 'observabilidade' ? ' aria-current="page"' : '' ?>><i class="fas fa-chart-line" aria-hidden="true"></i> <span>Observabilidade</span></a>
        </li>

        <li class="nav-item">
            <a class="nav-link m-nav-bottom-inbox<?= $navActive === 'pendencias' ? ' link-active' : '' ?>" href="/admin/pedagogico"<?= $navActive === 'pendencias' ? ' aria-current="page"' : '' ?>>
                <div class="m-nav-bottom-ico">
                    <i class="fas fa-inbox" aria-hidden="true"></i>
                    <?php if ($inboxCount > 0) { ?>
                        <em class="m-nav-badge m-nav-badge-sm" aria-label="<?= $inboxCount ?> pendentes"><?= $inboxCount > 99 ? '99+' : $inboxCount ?></em>
                    <?php } ?>
                </div>
                <span>Pendências</span>
            </a>
        </li>

        <li class="nav-item">
            <a class="nav-link<?= $navActive === 'mural' ? ' link-active' : '' ?>" href="/admin/mural"<?= $navActive === 'mural' ? ' aria-current="page"' : '' ?>><i class="fas fa-thumbtack" aria-hidden="true"></i> <span>Mural</span></a>
        </li>

        <li class="nav-item">
            <button type="button" class="nav-link m-more-toggle" data-mobile-drawer-toggle aria-expanded="false" aria-controls="sidebar" aria-label="Mais opções"><i class="fas fa-bars" aria-hidden="true"></i> <span>Mais</span></button>
        </li>

    </ul>

</div>

</nav>

<script>
(function () {
    const toggle = document.querySelector('[data-mobile-drawer-toggle]');
    const panel = document.querySelector('body#admin .panel-side');
    const sidebar = document.getElementById('sidebar');
    if (!toggle || !panel || !sidebar) return;

    function setOpen(open) {
        document.body.classList.toggle('m-drawer-open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    toggle.addEventListener('click', (e) => {
        e.preventDefault();
        setOpen(!document.body.classList.contains('m-drawer-open'));
    });

    panel.addEventListener('click', (e) => {
        if (!sidebar.contains(e.target)) setOpen(false);
    });

    sidebar.addEventListener('click', (e) => {
        if (e.target.closest('a[href]') && window.matchMedia('(max-width: 767.98px)').matches) {
            setOpen(false);
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && document.body.classList.contains('m-drawer-open')) setOpen(false);
    });
})();
</script>
