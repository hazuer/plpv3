<?php defined('_VALID_MOS') or die('Restricted access'); ?>
<!-- Formulario de perfil (lo usan complete_profile.php y el modal del menú lateral). Lo inicializa assets/js/profile.js -->
<div class="profile-form">
	<div class="profile-photo-box text-center mb-3">
		<img class="profile-photo-img" src="images/layout_img/user.jpg" alt="Foto de perfil">
		<div class="mt-2"><span class="badge badge-primary profile-role" style="font-size:13px; padding:5px 10px;"></span></div>
		<div class="mt-2">
			<label class="btn btn-sm btn-outline-primary mb-0 profile-photo-pick">
				<i class="fa fa-camera"></i> <span class="profile-photo-pick-text">Agregar foto</span>
				<input type="file" class="profile-photo-input" accept="image/jpeg,image/png,image/webp" hidden>
			</label>
			<button type="button" class="btn btn-sm btn-outline-danger profile-photo-remove" style="display:none;"><i class="fa fa-trash"></i> Quitar</button>
		</div>
		<small class="form-text text-muted">Opcional. Desde el celular puedes tomarla con la cámara.</small>
	</div>
	<div class="form-group">
		<label><b>Usuario</b></label>
		<input type="text" class="form-control profile-username" readonly>
	</div>
	<div class="form-row">
		<div class="form-group col-sm-6">
			<label><b>Nombre(s) *</b></label>
			<input type="text" class="form-control profile-first-name" maxlength="60" autocomplete="given-name">
		</div>
		<div class="form-group col-sm-6">
			<label><b>Apellidos *</b></label>
			<input type="text" class="form-control profile-last-name" maxlength="60" autocomplete="family-name">
		</div>
	</div>
	<div class="form-group">
		<label><b>Fecha de nacimiento *</b></label>
		<input type="date" class="form-control profile-birth-date" max="<?php echo date('Y-m-d'); ?>" autocomplete="bday">
	</div>
	<p class="mb-0 small text-muted profile-meta"></p>
</div>
