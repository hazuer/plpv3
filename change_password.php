<?php
session_start();
define( '_VALID_MOS', 1 );

require_once('includes/configuration.php');
require_once('includes/DB.php');
$db = new DB(HOST,USERNAME,PASSWD,DBNAME,PORT,SOCKET);
require_once('includes/session.php');

$forced = (int)($_SESSION['mustChangePwd'] ?? 0) === 1;
$home   = plpHomeByRole($_SESSION['uIdRole'] ?? 0);
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
	<?php include_once('head.php');?>
	<style>
		body.pwd-page { background:#f3f4f6; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:1rem; }
		.pwd-card { background:#fff; width:100%; max-width:420px; border-radius:12px; box-shadow:0 10px 30px rgba(15,23,42,.12); padding:2rem; }
		.pwd-card h2 { font-size:1.4rem; font-weight:700; margin-bottom:.25rem; color:#0f172a; }
		.pwd-card p.lead-txt { color:#475569; font-size:.95rem; margin-bottom:1.25rem; }
		.pwd-card label { font-weight:600; font-size:.9rem; color:#334155; margin-bottom:.25rem; }
		.pwd-rules { list-style:none; padding:0; margin:.5rem 0 1.25rem; font-size:.85rem; }
		.pwd-rules li { color:#94a3b8; padding:.1rem 0; }
		.pwd-rules li.ok { color:#16a34a; }
		.pwd-rules li::before { content:'○ '; }
		.pwd-rules li.ok::before { content:'✔ '; }
		.pwd-actions { display:flex; gap:.5rem; justify-content:space-between; align-items:center; }
	</style>
</head>
<body class="pwd-page">
	<div class="pwd-card">
		<h2>Cambiar contraseña</h2>
		<?php if ($forced) { ?>
			<p class="lead-txt">Hola <strong><?php echo htmlspecialchars($_SESSION['uName']); ?></strong>, por seguridad necesitas definir una nueva contraseña antes de continuar.</p>
		<?php } else { ?>
			<p class="lead-txt">Define una nueva contraseña para tu cuenta.</p>
		<?php } ?>

		<form id="form-pwd" onsubmit="return false;" autocomplete="off">
			<div class="form-group">
				<label for="current_password">Contraseña actual</label>
				<input type="password" class="form-control" id="current_password" autocomplete="current-password" required>
			</div>
			<div class="form-group">
				<label for="new_password">Nueva contraseña</label>
				<input type="password" class="form-control" id="new_password" autocomplete="new-password" required>
			</div>
			<div class="form-group">
				<label for="confirm_password">Confirmar nueva contraseña</label>
				<input type="password" class="form-control" id="confirm_password" autocomplete="new-password" required>
			</div>

			<ul class="pwd-rules" id="pwd-rules">
				<li data-rule="len">Mínimo 8 caracteres</li>
				<li data-rule="upper">Una mayúscula</li>
				<li data-rule="lower">Una minúscula</li>
				<li data-rule="num">Un número</li>
				<li data-rule="special">Un carácter especial (ej. ! @ # $ % *)</li>
				<li data-rule="match">Las contraseñas coinciden</li>
			</ul>

			<div class="pwd-actions">
				<?php if ($forced) { ?>
					<a href="<?php echo BASE_URL; ?>/controllers/loginController.php?option=logoff" class="btn btn-link px-0">Salir</a>
				<?php } else { ?>
					<a href="<?php echo BASE_URL.'/'.$home; ?>" class="btn btn-link px-0">Cancelar</a>
				<?php } ?>
				<button type="submit" class="btn btn-primary" id="btn-save-pwd" disabled>Guardar contraseña</button>
			</div>
		</form>
	</div>

	<script>
	$(function () {
		const $new = $('#new_password'), $confirm = $('#confirm_password'), $current = $('#current_password');
		const $btn = $('#btn-save-pwd');

		function check() {
			const v = $new.val();
			const rules = {
				len:     v.length >= 8,
				upper:   /[A-Z]/.test(v),
				lower:   /[a-z]/.test(v),
				num:     /\d/.test(v),
				special: /[^A-Za-z0-9]/.test(v),
				match:   v.length > 0 && v === $confirm.val()
			};
			let all = true;
			$.each(rules, function (k, ok) {
				$('#pwd-rules li[data-rule="' + k + '"]').toggleClass('ok', ok);
				all = all && ok;
			});
			$btn.prop('disabled', !(all && $current.val().length > 0));
		}
		$new.add($confirm).add($current).on('input', check);

		$('#form-pwd').on('submit', function () {
			const fd = new FormData();
			fd.append('option', 'changePassword');
			fd.append('current_password', $current.val());
			fd.append('new_password', $new.val());
			fd.append('confirm_password', $confirm.val());
			$btn.prop('disabled', true);

			$.ajax({
				url: `${base_url}/controllers/loginController.php`,
				type: 'POST', data: fd, cache: false, contentType: false, processData: false
			}).done(function (r) {
				if (r.success === 'true') {
					swal('Contraseña actualizada', '', 'success');
					$('.swal-button-container').hide();
					setTimeout(function () { window.location.href = `${base_url}/${r.redirect}`; }, 1200);
					return;
				}
				if (r.expired) {
					window.location.href = `${base_url}/login.php`;
					return;
				}
				swal('Atención', r.message || 'No fue posible cambiar la contraseña.', 'warning');
				check();
			}).fail(function () {
				swal('Error', 'No fue posible cambiar la contraseña.', 'error');
				check();
			});
		});
	});
	</script>
</body>
</html>
