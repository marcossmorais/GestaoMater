<?php

if (!isset($_SESSION)) session_start();

isset($_SESSION['Admin']) ? '' : header('Location: /admin');

require __DIR__ . '/../../config/variables.php';
?>

<html lang="pt-br">

<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
	<title> Mater - Portal do admin </title>
	<link href="<?= asset('/node_modules/bootstrap/dist/css/bootstrap.min.css') ?>" rel="stylesheet">
	<link href="<?= asset('/node_modules/@fortawesome/fontawesome-free/css/all.css') ?>" rel="stylesheet">
	<script> if (localStorage.getItem('nightModeAdmin')) { document.documentElement.classList.add('nightMode') } </script>
	<link rel="stylesheet" href="<?= asset('/assets/css/stylesheet.css') ?>">
	<link rel="stylesheet" href="<?= asset('/assets/css/mater.css') ?>">
	<link rel="stylesheet" href="<?= asset('/assets/css/edu.css') ?>">
	<link rel="stylesheet" href="<?= asset('/assets/css/admin.css') ?>">
	<link rel = "shortcut icon" type = "imagem/x-icon" href = "<?= $app_url ?>/assets/img/logo-components/logo.png"/>
</head>

<body id="admin">

	<script> try { if (localStorage.getItem('mater-menu-recolhido')) { document.body.classList.add('sidebar-responsive') } } catch (e) {} </script>

	<div class="container-fluid">

		<div class="row">

			<div class="col-sm-2 col-md-2 panel-side">
				<?php require '../App/Views/admin/components/painelLeft.php' ?>
			</div>

			<div id="pagina" class="col-12 col-md-10 ml-auto col-sm-12">

				<?php require '../App/Views/admin/components/navbar.php' ?>

				<div class="toast" id="toastContainer">
					<div class="toast-header text-white">
						<strong class="text-center mx-auto"><span class="icon-toast mr-3"><i class="fas text-white"></i></span>
						<span class="toast-data"></span></strong>
					</div>
				</div>


				<?= $this->content() ?>

				<div class="modal fade modal-profile" id="settingsModal" data-backdrop="static" data-keyboard="false" tabindex="-1" aria-hidden="true">

					<div class="modal-dialog modal-full">
						<div class="modal-content">
							<div class="row">
								<div class="col-lg-12"> <button type="button" class="close text-rig" data-dismiss="modal" aria-label="Close" data-toggle="modal" data-target="#settingsModal">
										<span aria-hidden="true"><i class="fas fa-times-circle text-info mr-3 mt-2"></i></span>
									</button></div>
							</div>

							<div containerSettingsModal class="modal-body"></div>
						</div>
					</div>
				</div>

				<?php require '../App/Views/admin/components/navbarBottom.php' ?>
	
			</div>
		</div>
	</div>



</body>

<script src="<?= asset('/node_modules/jquery/dist/jquery.min.js') ?>"></script>

<script src="<?= asset('/node_modules/bootstrap/dist/js/bootstrap.bundle.min.js') ?>"></script>




<script src="<?= asset('/node_modules/jquery-mask-plugin/dist/jquery.mask.min.js') ?>"></script>

<script src="<?= asset('/assets/js/utilities/Tools.js') ?>"></script>

<script src="<?= asset('/assets/js/utilities/Validation.js') ?>"></script>

<script src="<?= asset('/assets/js/utilities/Application.js') ?>"></script>

<script src="<?= asset('/assets/js/utilities/Management.js') ?>"></script>

<script src="<?= asset('/assets/js/utilities/style.js') ?>"></script>

<script src="<?= asset('/node_modules/chart.js/dist/chart.umd.js') ?>"></script>

<script src="<?= asset('/assets/js/utilities/chartJs/config.js') ?>"></script> 

<script src="<?= asset('/assets/js/utilities/chartJs/admin.js') ?>"></script> 

<script src="<?= asset('/assets/js/main.js') ?>"></script>

<script src="<?= asset('/assets/js/mater.js') ?>"></script>

<script src="<?= asset('/assets/js/adminSearch.js') ?>" defer></script>

<script src="<?= asset('/assets/js/utilities/Bulletin.js') ?>"></script>


</html>