<?php
// Ferramentas da barra superior. Espera $topbarPortal = 'Admin' | 'Teacher' | 'Student'
// (mesmo sufixo da chave nightMode<Portal> que o sistema já usa no localStorage)
?>
<div class="m-topbar-tools">
	<?php if ($topbarPortal === 'Admin') { ?>
		<form class="m-search" action="/admin/aluno/lista" method="GET" role="search">
			<i class="fas fa-search" aria-hidden="true"></i>
			<input type="search" name="busca" placeholder="Buscar aluno pelo nome…" aria-label="Buscar aluno" autocomplete="off">
		</form>
	<?php } ?>
	<?php if ($topbarPortal === 'Teacher' && !empty($_SESSION['Teacher']['id'])) {
		$unreadNotifications = \MF\Model\Container::getModel('Teacher\\Notification')->unreadCount($_SESSION['Teacher']['id']); ?>
		<a class="m-icon-btn m-bell" href="/portal-docente/notificacoes" title="Notificações" aria-label="Notificações<?= $unreadNotifications ? ': ' . (int) $unreadNotifications . ' não lida(s)' : '' ?>">
			<i class="fas fa-bell"></i><?php if ($unreadNotifications) { ?><span class="m-bell-count"><?= $unreadNotifications > 9 ? '9+' : (int) $unreadNotifications ?></span><?php } ?>
		</a>
	<?php } ?>
	<button type="button" class="m-icon-btn m-theme-toggle" data-portal="<?= $topbarPortal ?>" title="Alternar modo claro/escuro" aria-label="Alternar modo claro/escuro">
		<i class="fas fa-moon"></i><i class="fas fa-sun"></i>
	</button>
</div>
