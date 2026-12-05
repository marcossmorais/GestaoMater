<?php
// Ferramentas da barra superior. Espera $topbarPortal = 'Admin' | 'Teacher' | 'Student'
// (mesmo sufixo da chave nightMode<Portal> que o sistema já usa no localStorage)
?>
<div class="m-topbar-tools">
	<?php if ($topbarPortal === 'Admin') { ?>
		<button type="button" class="m-icon-btn m-gsearch-trigger" data-gsearch-open aria-label="Abrir busca" aria-expanded="false">
			<i class="fas fa-search" aria-hidden="true"></i>
		</button>
		<?php if (empty($topbarSearchOutside)) { ?>
			<form class="m-search m-gsearch" action="/admin/aluno/lista" method="GET" role="search" data-gsearch-form>
				<i class="fas fa-search" aria-hidden="true"></i>
				<input type="search" name="busca" placeholder="Buscar aluno, professor ou turma…" aria-label="Buscar aluno, professor ou turma" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="adminGlobalSearchList" data-gsearch-input>
				<div id="adminGlobalSearchList" class="m-gsearch-menu" role="listbox" aria-label="Resultados da busca" hidden></div>
			</form>
		<?php } ?>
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
