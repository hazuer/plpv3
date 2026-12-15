/**
 * Formulario de perfil: datos personales y foto (opcional).
 * PlpProfile.init($contenedor) carga el perfil; PlpProfile.save($contenedor) guarda los datos.
 */
window.PlpProfile = (function () {
	const ctrl = () => `${base_url}/controllers/profileController.php`;

	function post(fd) {
		return $.ajax({ url: ctrl(), type: 'POST', data: fd, cache: false, contentType: false, processData: false })
			.then(null, function (xhr) {
				const r = xhr.responseJSON || {};
				if (r.expired) { window.location.href = `${base_url}/login.php`; }
				return $.Deferred().resolve({ success: 'false', message: r.message || 'Ocurrió un error, intenta de nuevo.' });
			});
	}

	function fill($root, p) {
		$root.find('.profile-username').val(p.user);
		$root.find('.profile-first-name').val(p.first_name || '');
		$root.find('.profile-last-name').val(p.last_name || '');
		$root.find('.profile-birth-date').val(p.birth_date || '');
		setPhoto($root, p);
		$root.find('.profile-role').text(p.role_name || 'Sin rol');
		$root.find('.profile-meta').text(p.location_desc ? `Sucursal: ${p.location_desc}` : '');
	}

	function setPhoto($root, p) {
		const url = `${base_url}/${p.photo_url}?v=${Date.now()}`;
		$root.find('.profile-photo-img').attr('src', url);
		$root.find('.profile-photo-remove').toggle(p.has_photo == 1);
		$root.find('.profile-photo-pick-text').text(p.has_photo == 1 ? 'Cambiar foto' : 'Agregar foto');
		// Refleja la foto nueva en el menú lateral
		$('.sidebar-user-photo').attr('src', url);
	}

	function init($root) {
		const fd = new FormData();
		fd.append('option', 'get');
		const req = post(fd).then(function (r) {
			if (r.success === 'true') fill($root, r.data);
			return r;
		});

		if (!$root.data('profile-bound')) {
			$root.data('profile-bound', true);

			$root.on('change', '.profile-photo-input', function () {
				const file = this.files && this.files[0];
				this.value = '';
				if (!file) return;
				const up = new FormData();
				up.append('option', 'uploadPhoto');
				up.append('photo', file);
				const $pick = $root.find('.profile-photo-pick').addClass('disabled');
				$root.find('.profile-photo-pick-text').text('Subiendo...');
				post(up).then(function (r) {
					$pick.removeClass('disabled');
					if (r.success !== 'true') {
						swal('Atención', r.message, 'warning');
						$root.find('.profile-photo-pick-text').text('Agregar foto');
						return;
					}
					setPhoto($root, r.data);
				});
			});

			$root.on('click', '.profile-photo-remove', function () {
				swal({ title: '¿Quitar tu foto de perfil?', icon: 'warning', buttons: ['Cancelar', 'Quitar'], dangerMode: true })
					.then(function (ok) {
						if (!ok) return;
						const rm = new FormData();
						rm.append('option', 'removePhoto');
						post(rm).then(function (r) {
							if (r.success !== 'true') { swal('Atención', r.message, 'warning'); return; }
							setPhoto($root, r.data);
						});
					});
			});
		}
		return req;
	}

	function save($root) {
		const fd = new FormData();
		fd.append('option', 'save');
		fd.append('first_name', $root.find('.profile-first-name').val());
		fd.append('last_name', $root.find('.profile-last-name').val());
		fd.append('birth_date', $root.find('.profile-birth-date').val());
		return post(fd).then(function (r) {
			if (r.success === 'true') {
				fill($root, r.data);
				$('.sidebar-user-name').text(`${r.data.first_name} ${r.data.last_name}`);
			}
			return r;
		});
	}

	return { init: init, save: save };
})();
