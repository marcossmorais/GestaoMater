<?php
require __DIR__ . '../../../../config/variables.php';
?>


<nav id="navbar-top" class="navbar fixed-top col-12 col-lg-10 col-sm-12 col-md-10 ml-auto shadow-sm navbar-expand">

	<a class="navbar-brand bars-xs" href="#"><i class="fas fa-bars"></i></a>

	<button class="navbar-toggler" type="button" data-toggle="collapse" data-target="#navbarText" aria-controls="navbarText" aria-expanded="false" aria-label="Toggle navigation">
		<i class="fas fa-bars"></i>
	</button>

	<div class="collapse navbar-collapse" id="navbarText">

		<div class="m-topbar-left mr-auto">
			<a class="navbar-brand mr-0" id="bars" href="#" data-toggle="tooltip" data-placement="right" title="Recolher menu"><i class="fas fa-bars"></i></a>
			<form class="m-search m-gsearch" action="/admin/aluno/lista" method="GET" role="search" data-gsearch-form>
				<i class="fas fa-search" aria-hidden="true"></i>
				<input type="search" name="busca" placeholder="Buscar aluno, professor ou turma…" aria-label="Buscar aluno, professor ou turma" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="adminGlobalSearchList" data-gsearch-input>
				<div id="adminGlobalSearchList" class="m-gsearch-menu" role="listbox" aria-label="Resultados da busca" hidden></div>
			</form>
		</div>

		<a class="logo" href="/admin/home"><img class="mx-auto" id="logo-mater" src="<?= $app_url ?>/assets/img/logo-components/logo-completa.png" alt="Mater"></a>

		<ul class="navbar-nav ml-auto d-flex align-items-center">

			<li class="nav-item"><?php $topbarPortal = 'Admin'; $topbarSearchOutside = true; require __DIR__ . '/../../components/topbarTools.php'; ?></li>

		<?php $photo = ($_SESSION['Admin']['profilePhoto'] ? $_SESSION['Admin']['profilePhoto'] : 'foto-vazia.jpg') ?>

			<li class="nav-item d-none d-md-block">
				<img class="foto-perfil m-auto" src="<?= $app_url ?>/assets/img/adminProfilePhotos/<?= htmlspecialchars((string) $photo, ENT_QUOTES) ?>" alt="">
			</li>

			<li class="nav-item ml-3 d-none d-md-block">
				<b><?= htmlspecialchars((string) $_SESSION['Admin']['name'], ENT_QUOTES) ?></b>
			</li>

			<li class="nav-item ml-4 mr-2 d-none d-md-block">
				<a href="/admin/sair" data-toggle="tooltip" data-placement="bottom" title="Sair da conta"><i class="fas fa-sign-out-alt"></i></a>
			</li>

		</ul>
	</div>
</nav>
