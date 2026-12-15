<?php
session_start();
define( '_VALID_MOS', 1 );

require_once('includes/configuration.php');
require_once('includes/DB.php');
$db = new DB(HOST,USERNAME,PASSWD,DBNAME,PORT,SOCKET);
require_once('includes/session.php');

$home = plpHomeByRole($_SESSION['uIdRole'] ?? 0);
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
	<?php include_once('head.php');?>
	<script src="<?php echo BASE_URL;?>/assets/js/profile.js?version=<?php echo time(); ?>"></script>
	<style>
		body.profile-page { background:#f3f4f6; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:1rem; }
		.profile-card { background:#fff; width:100%; max-width:480px; border-radius:12px; box-shadow:0 10px 30px rgba(15,23,42,.12); padding:2rem; }
		.profile-card h2 { font-size:1.4rem; font-weight:700; margin-bottom:.25rem; color:#0f172a; }
		.profile-card p.lead-txt { color:#475569; font-size:.95rem; margin-bottom:1.25rem; }
		.profile-photo-img { width:110px; height:110px; border-radius:50%; object-fit:cover; border:3px solid #e2e8f0; }
		.profile-actions { display:flex; justify-content:space-between; align-items:center; margin-top:1rem; }
	</style>
</head>
<body class="profile-page">
	<div class="profile-card">
		<h2>Completa tu perfil</h2>
		<p class="lead-txt">Antes de continuar necesitamos tu nombre completo y tu fecha de nacimiento. La foto es opcional.</p>

		<div id="profile-root">
			<?php include('modal/profile_form.php'); ?>
		</div>

		<div class="profile-actions">
			<a href="<?php echo BASE_URL; ?>/controllers/loginController.php?option=logoff" class="btn btn-link px-0">Salir</a>
			<button type="button" class="btn btn-primary" id="btn-save-profile">Guardar y continuar</button>
		</div>
	</div>

	<script>
	$(function () {
		const $root = $('#profile-root');
		PlpProfile.init($root);

		$('#btn-save-profile').on('click', function () {
			const $btn = $(this).prop('disabled', true);
			PlpProfile.save($root).then(function (r) {
				$btn.prop('disabled', false);
				if (r.success !== 'true') { swal('Atención', r.message, 'warning'); return; }
				swal('¡Listo!', 'Tu perfil quedó completo.', 'success');
				$('.swal-button-container').hide();
				setTimeout(function () { window.location.href = `${base_url}/<?php echo $home; ?>`; }, 1200);
			});
		});
	});
	</script>
</body>
</html>
