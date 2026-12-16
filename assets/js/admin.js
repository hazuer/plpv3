$(document).ready(function () {
	const ctrl = `${base_url}/controllers/userController.php`;
	let users = [];
	let usernameTouched = false;

	const esc = (v) => $('<div>').text(v == null ? '' : String(v)).html();

	function post(data) {
		const fd = new FormData();
		$.each(data, (k, v) => fd.append(k, v));
		return $.ajax({ url: ctrl, type: 'POST', data: fd, cache: false, contentType: false, processData: false })
			.then(null, function (xhr) {
				const r = xhr.responseJSON || {};
				if (r.expired) { window.location.href = `${base_url}/login.php`; }
				return $.Deferred().resolve(r.success ? r : { success: 'false', message: r.message || 'Ocurrió un error, intenta de nuevo.' });
			});
	}

	// Contraseña temporal que cumple la política (sin caracteres confusos como 0/O, 1/l)
	function generatePassword() {
		const sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnpqrstuvwxyz', '23456789', '#$%*!?@+'];
		const all = sets.join('');
		const rnd = (n) => crypto.getRandomValues(new Uint32Array(1))[0] % n;
		let chars = sets.map((s) => s[rnd(s.length)]);
		while (chars.length < 10) chars.push(all[rnd(all.length)]);
		for (let i = chars.length - 1; i > 0; i--) { const j = rnd(i + 1); [chars[i], chars[j]] = [chars[j], chars[i]]; }
		return chars.join('');
	}

	function formatDate(value, withTime) {
		if (!value) return '';
		// Solo fecha (YYYY-MM-DD): new Date() la toma como UTC y en México saldría un día antes
		const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
		const d = m ? new Date(+m[1], +m[2] - 1, +m[3]) : new Date(value.replace(' ', 'T'));
		if (isNaN(d)) return esc(value);
		const opts = withTime
			? { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }
			: { day: '2-digit', month: 'short', year: 'numeric' };
		return d.toLocaleString('es-MX', opts);
	}

	const table = $('#tbl-users').DataTable({
		language: {
			search: 'Buscar:', lengthMenu: 'Mostrar _MENU_', info: '_TOTAL_ usuarios', infoEmpty: 'Sin usuarios',
			infoFiltered: '(de _MAX_)', zeroRecords: 'No se encontraron usuarios', emptyTable: 'Sin usuarios',
			paginate: { first: 'Primero', previous: 'Anterior', next: 'Siguiente', last: 'Último' }
		},
		pageLength: 25,
		order: [],
		scrollX: true,
		columns: [
			{ data: 'user', render: (v, t, r) => `<b>${esc(v)}</b>${r.is_me == 1 ? ' <span class="badge badge-light">Tú</span>' : ''}` },
			{ data: 'full_name', render: (v) => esc(v) || '<span class="text-muted">Sin nombre</span>' },
			{ data: 'role_name', render: (v) => esc(v) || '<span class="badge badge-danger">Sin rol</span>' },
			{ data: 'location_desc', render: (v) => esc(v) },
			{ data: 'birth_date', render: (v, t, r) => {
				if (t !== 'display') return v || '';
				if (v) return formatDate(v, false);
				return r.birthday ? `<span class="text-muted">${esc(r.birthday)} (sin año)</span>` : '<span class="badge badge-warning">Falta</span>';
			} },
			{ data: 'status', render: (v, t, r) => {
				if (t !== 'display') return v;
				let html = (v == 1) ? '<span class="badge badge-success">Activo</span>' : '<span class="badge badge-secondary">Baja</span>';
				if (v == 1 && r.has_session == 1) html += ' <span class="badge badge-info" title="Tiene una sesión abierta">En sesión</span>';
				if (v == 1 && r.must_change_password == 1) html += ' <span class="badge badge-warning" title="Debe cambiar su contraseña al entrar">Cambio de contraseña</span>';
				if (v == 1) html += ` <span class="badge badge-light" title="Dispositivos autorizados"><i class="fa fa-mobile"></i> ${r.devices_ok}</span>`;
				if (v == 1 && r.devices_pending > 0) html += ` <span class="badge badge-danger" title="Dispositivos pendientes de autorizar">${r.devices_pending} pendiente(s)</span>`;
				return html;
			} },
			{ data: 'last_login', render: (v, t) => (t === 'display' ? (formatDate(v, true) || '<span class="text-muted">Nunca</span>') : (v || '')) },
			{ data: null, orderable: false, searchable: false, render: (v, t, r) => {
				const id = r.id;
				let html = `<div class="user-actions">
					<button class="btn btn-sm btn-outline-primary btn-edit-user" data-id="${id}" title="Editar"><i class="fa fa-edit"></i></button>
					<button class="btn btn-sm btn-outline-warning btn-reset-user" data-id="${id}" title="Restablecer contraseña"><i class="fa fa-key"></i></button>`;
				if (r.status == 1 && r.has_session == 1) {
					html += `<button class="btn btn-sm btn-outline-info btn-close-sessions" data-id="${id}" title="Cerrar sesiones"><i class="fa fa-sign-out"></i></button>`;
				}
				if (r.status == 1 && r.is_me != 1) {
					html += `<button class="btn btn-sm btn-outline-danger btn-status-user" data-id="${id}" data-status="2" title="Dar de baja"><i class="fa fa-user-times"></i></button>`;
				} else if (r.status != 1) {
					html += `<button class="btn btn-sm btn-outline-success btn-status-user" data-id="${id}" data-status="1" title="Reactivar"><i class="fa fa-user-plus"></i></button>`;
				}
				return html + '</div>';
			} }
		],
		createdRow: (row, r) => { if (r.status != 1) $(row).addClass('user-inactive'); }
	});

	function render() {
		const showInactive = $('#chk-show-inactive').is(':checked');
		const loc = $('#flt-user-location').val();
		const inLoc = users.filter((u) => !loc || String(u.id_location_default) === loc);
		const rows = inLoc.filter((u) => showInactive || u.status == 1);
		table.clear().rows.add(rows).draw();
		const active = inLoc.filter((u) => u.status == 1).length;
		const where = loc ? $('#flt-user-location option:selected').text() : 'Todas las sucursales';
		$('#users-count').text(`| ${where} | Usuarios activos: ${active} | Bajas: ${inLoc.length - active}`);
	}

	function load() {
		return post({ option: 'list' }).then(function (r) {
			if (r.success !== 'true') { swal('Atención', r.message, 'warning'); return; }
			users = r.data;
			render();
		});
	}

	const findUser = (id) => users.find((u) => String(u.id) === String(id));

	$('#chk-show-inactive, #flt-user-location').on('change', render);

	// ---------- Alta / edición ----------
	function suggestUsername() {
		const first = $('#u-first-name').val().trim(), last = $('#u-last-name').val().trim();
		if (!first || !last) return;
		post({ option: 'suggestUsername', first_name: first, last_name: last, id: $('#u-id').val() }).then(function (r) {
			if (r.success === 'true' && r.username) $('#u-username').val(r.username);
		});
	}

	function openUserModal(u) {
		const isNew = !u;
		usernameTouched = !isNew;
		$('#modal-user-title').text(isNew ? 'Nuevo usuario' : `Editar usuario: ${u.user}`);
		$('#u-id').val(isNew ? 0 : u.id);
		$('#u-first-name').val(isNew ? '' : (u.first_name || ''));
		$('#u-last-name').val(isNew ? '' : (u.last_name || ''));
		// El usuario no se puede cambiar después de crearlo
		$('#u-username').val(isNew ? '' : u.user).prop('readonly', !isNew);
		$('#btn-suggest-username').toggle(isNew);
		$('#u-username-help').text(isNew
			? 'Primer nombre + inicial del primer apellido. Puedes editarlo antes de guardar; después ya no se puede cambiar.'
			: 'El usuario no se puede cambiar después de crearlo.');
		$('#u-birth-date').val(isNew ? '' : (u.birth_date || ''));
		$('#u-role').val(isNew ? '2' : (u.id_role || '2'));
		if (!isNew) $('#u-location').val(u.id_location_default);
		$('#u-password').val(isNew ? generatePassword() : '');
		$('#u-password-group').toggle(isNew);
		$('#modal-user').modal('show');
	}

	$(document).on('click', '#btn-add-user-main, #btn-add-user', function (e) { e.preventDefault(); openUserModal(null); });
	$(document).on('click', '.btn-edit-user', function () { openUserModal(findUser($(this).data('id'))); });

	$('#u-username').on('input', function () { usernameTouched = true; });
	$('#u-first-name, #u-last-name').on('blur', function () {
		if (!usernameTouched) suggestUsername();
	});
	$('#btn-suggest-username').on('click', function () { usernameTouched = false; suggestUsername(); });
	$('#btn-gen-password').on('click', function () { $('#u-password').val(generatePassword()); });

	$('#btn-save-user').on('click', function () {
		const isNew = $('#u-id').val() === '0';
		const data = {
			option: 'save',
			id: $('#u-id').val(),
			first_name: $('#u-first-name').val(),
			last_name: $('#u-last-name').val(),
			username: $('#u-username').val(),
			birth_date: $('#u-birth-date').val(),
			id_role: $('#u-role').val(),
			id_location_default: $('#u-location').val()
		};
		if (isNew) data.password = $('#u-password').val();
		const $btn = $(this).prop('disabled', true);

		post(data).then(function (r) {
			$btn.prop('disabled', false);
			if (r.success !== 'true') { swal('Atención', r.message, 'warning'); return; }
			$('#modal-user').modal('hide');
			const text = isNew ? `${r.message}\n\nUsuario: ${data.username}\nContraseña temporal: ${data.password}` : r.message;
			swal(isNew ? 'Usuario creado' : 'Guardado', text, 'success');
			load();
		});
	});

	// ---------- Restablecer contraseña ----------
	$(document).on('click', '.btn-reset-user', function () {
		const u = findUser($(this).data('id'));
		$('#r-id').val(u.id);
		$('#r-username').text(u.user);
		$('#r-password').val(generatePassword());
		$('#modal-reset').modal('show');
	});
	$('#btn-gen-reset').on('click', function () { $('#r-password').val(generatePassword()); });

	$('#btn-save-reset').on('click', function () {
		const pwd = $('#r-password').val();
		const user = $('#r-username').text();
		const $btn = $(this).prop('disabled', true);
		post({ option: 'resetPassword', id: $('#r-id').val(), password: pwd }).then(function (r) {
			$btn.prop('disabled', false);
			if (r.success !== 'true') { swal('Atención', r.message, 'warning'); return; }
			$('#modal-reset').modal('hide');
			if (r.self == 1) { window.location.href = `${base_url}/login.php`; return; }
			swal('Contraseña restablecida', `${r.message}\n\nUsuario: ${user}\nContraseña temporal: ${pwd}`, 'success');
			load();
		});
	});

	// ---------- Baja / reactivar ----------
	$(document).on('click', '.btn-status-user', function () {
		const u = findUser($(this).data('id'));
		const status = String($(this).data('status'));
		const baja = status === '2';
		swal({
			title: baja ? `¿Dar de baja a ${u.user}?` : `¿Reactivar a ${u.user}?`,
			text: baja ? 'No podrá iniciar sesión y se cerrarán sus sesiones abiertas.' : 'Podrá volver a iniciar sesión.',
			icon: 'warning',
			buttons: ['Cancelar', baja ? 'Dar de baja' : 'Reactivar'],
			dangerMode: baja
		}).then(function (ok) {
			if (!ok) return;
			post({ option: 'setStatus', id: u.id, status: status }).then(function (r) {
				if (r.success !== 'true') { swal('Atención', r.message, 'warning'); return; }
				swal(r.message, '', 'success');
				load();
			});
		});
	});

	// ---------- Cerrar sesiones ----------
	$(document).on('click', '.btn-close-sessions', function () {
		const u = findUser($(this).data('id'));
		swal({
			title: `¿Cerrar las sesiones de ${u.user}?`,
			text: 'Tendrá que volver a iniciar sesión.',
			icon: 'warning',
			buttons: ['Cancelar', 'Cerrar sesiones']
		}).then(function (ok) {
			if (!ok) return;
			post({ option: 'closeSessions', id: u.id }).then(function (r) {
				if (r.success !== 'true') { swal('Atención', r.message, 'warning'); return; }
				if (r.self == 1) { window.location.href = `${base_url}/login.php`; return; }
				swal(r.message, '', 'success');
				load();
			});
		});
	});

	// =================== Dispositivos ===================
	let devices = [];
	const deviceStatus = {
		0: '<span class="badge badge-warning">Pendiente</span>',
		1: '<span class="badge badge-success">Autorizado</span>',
		2: '<span class="badge badge-dark">Bloqueado</span>'
	};

	const devTable = $('#tbl-devices').DataTable({
		language: {
			search: 'Buscar:', lengthMenu: 'Mostrar _MENU_', info: '_TOTAL_ dispositivos', infoEmpty: 'Sin dispositivos',
			infoFiltered: '(de _MAX_)', zeroRecords: 'No se encontraron dispositivos', emptyTable: 'Sin dispositivos',
			paginate: { first: 'Primero', previous: 'Anterior', next: 'Siguiente', last: 'Último' }
		},
		pageLength: 25,
		order: [],
		scrollX: true,
		columns: [
			{ data: 'status', render: (v, t, r) => {
				if (t !== 'display') return v;
				let html = deviceStatus[v] || v;
				if (v == 0 && r.is_latest_request == 1) html += ' <span class="badge badge-info">Más reciente</span>';
				return html;
			} },
			{ data: 'user', render: (v, t, r) => {
				if (t !== 'display') return `${v} ${r.full_name || ''}`;
				let html = `<b>${esc(v)}</b><br><small class="text-muted">${esc(r.full_name)}</small>`;
				if (r.user_status != 1) html += ' <span class="badge badge-secondary">Baja</span>';
				return html;
			} },
			{ data: 'device_name', render: (v, t, r) => {
				const detail = `${esc(r.browser)} en ${esc(r.os)}`;
				if (t !== 'display') return `${v || ''} ${r.browser} ${r.os}`;
				return (v ? `<b>${esc(v)}</b><br>` : '<span class="text-muted">Sin nombre</span><br>') + `<small class="text-muted">${detail}</small>`;
			} },
			{ data: 'shared_with', render: (v) => v ? `<i class="fa fa-users text-muted"></i> ${esc(v)}` : '' },
			{ data: 'last_request_at', render: (v, t, r) => {
				if (t !== 'display') return v || '';
				let html = formatDate(v || r.created_at, true);
				if (r.request_count > 1) html += `<br><small class="text-muted">${r.request_count} intentos</small>`;
				if (r.status != 0 && r.authorized_by_user) html += `<br><small class="text-muted">${r.status == 1 ? 'Autorizó' : 'Bloqueó'}: ${esc(r.authorized_by_user)}</small>`;
				return html;
			} },
			{ data: 'last_access', render: (v, t) => (t === 'display' ? (formatDate(v, true) || '<span class="text-muted">Nunca</span>') : (v || '')) },
			{ data: null, orderable: false, searchable: false, render: (v, t, r) => {
				let html = '<div class="user-actions">';
				if (r.status == 0) {
					html += `<button class="btn btn-sm btn-success btn-authorize-device" data-id="${r.id}" title="Autorizar"><i class="fa fa-check"></i> Autorizar</button>`;
				}
				if (r.status == 1) {
					html += `<button class="btn btn-sm btn-outline-primary btn-rename-device" data-id="${r.id}" title="Cambiar nombre"><i class="fa fa-pencil"></i></button>`;
				}
				if (r.status == 2) {
					html += `<button class="btn btn-sm btn-outline-success btn-authorize-device" data-id="${r.id}" title="Desbloquear y autorizar"><i class="fa fa-unlock"></i></button>`;
				} else {
					html += `<button class="btn btn-sm btn-outline-dark btn-block-device" data-id="${r.id}" title="Bloquear"><i class="fa fa-ban"></i></button>`;
				}
				html += `<button class="btn btn-sm btn-outline-danger btn-revoke-device" data-id="${r.id}" title="${r.status == 0 ? 'Rechazar solicitud' : 'Revocar autorización'}"><i class="fa fa-trash"></i></button>`;
				return html + '</div>';
			} }
		]
	});

	function renderDevices() {
		const filter = $('#sel-device-filter').val();
		devTable.clear().rows.add(devices.filter((d) => filter === 'all' || String(d.status) === filter)).draw();
	}

	let devicesLoadedOnce = false;
	function loadDevices() {
		return post({ option: 'listDevices' }).then(function (r) {
			if (r.success !== 'true') { swal('Atención', r.message, 'warning'); return; }
			devices = r.data;
			$('#devices-pending-badge').text(r.pending).toggle(r.pending > 0);
			// La primera vez: si no hay pendientes se muestran todos
			if (!devicesLoadedOnce) {
				devicesLoadedOnce = true;
				if (r.pending == 0) $('#sel-device-filter').val('all');
			}
			renderDevices();
		});
	}

	const findDevice = (id) => devices.find((d) => String(d.id) === String(id));

	$('#sel-device-filter').on('change', renderDevices);
	$('a[data-toggle="tab"]').on('shown.bs.tab', function () {
		$.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
	});

	function openDeviceModal(d, mode) {
		const isAuth = mode === 'authorize';
		$('#modal-device-title').text(isAuth ? 'Autorizar dispositivo' : 'Cambiar nombre del dispositivo');
		$('#btn-save-device').text(isAuth ? 'Autorizar' : 'Guardar');
		$('#d-id').val(d.id);
		$('#d-mode').val(mode);
		$('#d-user').html(`<b>${esc(d.user)}</b> ${esc(d.full_name)}`);
		$('#d-browser').text(`${d.browser} en ${d.os}`);
		$('#d-request').html(formatDate(d.last_request_at || d.created_at, true) + (d.request_count > 1 ? ` (${d.request_count} intentos)` : ''));
		$('#d-ip').text(d.ip || 'Sin dato');
		$('#d-shared').text(d.shared_with || 'Nadie');
		$('#d-old-request').toggle(isAuth && d.status == 0 && d.is_latest_request != 1);
		const limitReached = isAuth && d.max_devices > 0 && d.user_authorized >= d.max_devices;
		$('#d-limit').toggle(limitReached).text(`${d.user} ya tiene ${d.user_authorized} dispositivos autorizados (máximo ${d.max_devices}). Revoca uno antes de autorizar otro.`);
		// Equipo compartido: se propone el nombre que ya tiene con otro usuario
		$('#d-name').val(d.device_name || d.shared_name || '');
		$('#modal-device').modal('show');
		setTimeout(() => $('#d-name').trigger('focus'), 400);
	}

	$(document).on('click', '.btn-authorize-device', function () { openDeviceModal(findDevice($(this).data('id')), 'authorize'); });
	$(document).on('click', '.btn-rename-device', function () { openDeviceModal(findDevice($(this).data('id')), 'rename'); });

	$('#btn-save-device').on('click', function () {
		const mode = $('#d-mode').val();
		const $btn = $(this).prop('disabled', true);
		post({ option: mode === 'authorize' ? 'authorizeDevice' : 'renameDevice', id: $('#d-id').val(), device_name: $('#d-name').val() })
			.then(function (r) {
				$btn.prop('disabled', false);
				if (r.success !== 'true') { swal('Atención', r.message, 'warning'); return; }
				$('#modal-device').modal('hide');
				swal(r.message, '', 'success');
				loadDevices();
				load();
			});
	});
	$('#d-name').on('keypress', function (e) { if (e.which === 13) $('#btn-save-device').trigger('click'); });

	$(document).on('click', '.btn-block-device, .btn-revoke-device', function () {
		const d = findDevice($(this).data('id'));
		const block = $(this).hasClass('btn-block-device');
		const label = d.device_name || `${d.browser} en ${d.os}`;
		swal({
			title: block ? `¿Bloquear "${label}"?` : (d.status == 0 ? `¿Rechazar la solicitud de ${d.user}?` : `¿Revocar "${label}"?`),
			text: block
				? `${d.user} no podrá entrar ni volver a solicitar acceso desde este dispositivo.`
				: `Se elimina la autorización de ${d.user} en este dispositivo. Si vuelve a entrar desde ahí, quedará pendiente otra vez.`,
			icon: 'warning',
			buttons: ['Cancelar', block ? 'Bloquear' : (d.status == 0 ? 'Rechazar' : 'Revocar')],
			dangerMode: true
		}).then(function (ok) {
			if (!ok) return;
			post({ option: block ? 'blockDevice' : 'revokeDevice', id: d.id }).then(function (r) {
				if (r.success !== 'true') { swal('Atención', r.message, 'warning'); return; }
				swal(r.message, '', 'success');
				loadDevices();
				load();
			});
		});
	});

	// =================== Horarios de los CDI ===================
	const dayLabels = { lunes: 'Lunes', martes: 'Martes', miercoles: 'Miércoles', jueves: 'Jueves', viernes: 'Viernes', sabado: 'Sábado', domingo: 'Domingo' };

	function scheduleCard(loc) {
		const rows = loc.days.map((d) => `
			<tr data-day="${d.day}" class="${d.open == 1 ? '' : 'table-secondary'}">
				<td style="width:34%;">
					<div class="custom-control custom-switch">
						<input type="checkbox" class="custom-control-input sch-open" id="sch-${loc.id_location}-${d.day}" ${d.open == 1 ? 'checked' : ''}>
						<label class="custom-control-label" for="sch-${loc.id_location}-${d.day}">${dayLabels[d.day]}</label>
					</div>
				</td>
				<td><input type="time" class="form-control form-control-sm sch-from" value="${esc(d.from)}" ${d.open == 1 ? '' : 'disabled'}></td>
				<td><input type="time" class="form-control form-control-sm sch-to" value="${esc(d.to)}" ${d.open == 1 ? '' : 'disabled'}></td>
			</tr>`).join('');
		return `
			<div class="col-lg-6 col-xl-4 mb-4">
				<div class="card h-100 schedule-card" data-location="${loc.id_location}">
					<div class="card-header d-flex justify-content-between align-items-center">
						<b>${esc(loc.location_desc)}</b>
						${loc.configured == 1 ? '' : '<span class="badge badge-warning">Sin horario</span>'}
					</div>
					<div class="card-body p-2">
						<table class="table table-sm mb-2">
							<thead><tr><th>Día</th><th>Abre</th><th>Cierra</th></tr></thead>
							<tbody>${rows}</tbody>
						</table>
						<div class="d-flex justify-content-between">
							<button type="button" class="btn btn-sm btn-link px-0 btn-copy-monday" title="Copiar el horario del lunes a los demás días abiertos">Copiar lunes a todos</button>
							<button type="button" class="btn btn-sm btn-primary btn-save-schedule"><i class="fa fa-save"></i> Guardar</button>
						</div>
					</div>
				</div>
			</div>`;
	}

	function loadSchedules() {
		return post({ option: 'listSchedules' }).then(function (r) {
			if (r.success !== 'true') { swal('Atención', r.message, 'warning'); return; }
			$('#schedules-container').html(r.data.map(scheduleCard).join(''));
		});
	}

	$(document).on('change', '.sch-open', function () {
		const $tr = $(this).closest('tr');
		const open = $(this).is(':checked');
		$tr.toggleClass('table-secondary', !open).find('.sch-from, .sch-to').prop('disabled', !open);
	});

	$(document).on('click', '.btn-copy-monday', function () {
		const $card = $(this).closest('.schedule-card');
		const $mon = $card.find('tr[data-day="lunes"]');
		const from = $mon.find('.sch-from').val(), to = $mon.find('.sch-to').val();
		$card.find('tbody tr').each(function () {
			if ($(this).find('.sch-open').is(':checked')) {
				$(this).find('.sch-from').val(from);
				$(this).find('.sch-to').val(to);
			}
		});
	});

	$(document).on('click', '.btn-save-schedule', function () {
		const $card = $(this).closest('.schedule-card');
		const days = {};
		$card.find('tbody tr').each(function () {
			days[$(this).data('day')] = {
				open: $(this).find('.sch-open').is(':checked') ? 1 : 0,
				from: $(this).find('.sch-from').val(),
				to: $(this).find('.sch-to').val()
			};
		});
		const $btn = $(this).prop('disabled', true);
		post({ option: 'saveSchedule', id_location: $card.data('location'), days: JSON.stringify(days) }).then(function (r) {
			$btn.prop('disabled', false);
			if (r.success !== 'true') { swal('Atención', r.message, 'warning'); return; }
			swal('Horario guardado', r.message, 'success');
			loadSchedules();
		});
	});

	// ---------- Recordatorios J&T (envío manual de la ubicación de la sesión) ----------
	const $rem = $('#tab-reminders');
	const REM_STATUS = {
		pending:   ['secondary', 'Por enviar'],
		sending:   ['info', 'Enviando…'],
		accepted:  ['primary', 'Mensaje enviado'],
		sent:      ['primary', 'Mensaje enviado'],
		delivered: ['success', 'Mensaje recibido'],
		read:      ['success', 'Mensaje leído'],
		failed:    ['danger', 'Mensaje no recibido'],
		omitido:   ['secondary', 'Omitido'],
		error:     ['danger', 'Error']
	};
	let remPending = [];
	let remDone = [];      // procesados desde que se abrió la página, para mostrar su resultado
	let remSending = false;
	let remStop = false;

	function remPost(data) {
		const fd = new FormData();
		$.each({ ...data, id_location: $rem.data('location') }, (k, v) => fd.append(k, v));
		return $.ajax({ url: `${base_url}/controllers/recordatorioController.php`, type: 'POST', data: fd, cache: false, contentType: false, processData: false })
			.then(null, function (xhr) {
				const r = xhr.responseJSON || {};
				if (r.expired) { window.location.href = `${base_url}/login.php`; }
				return $.Deferred().resolve({ success: 'false', message: r.message || 'No hubo respuesta del servidor.' });
			});
	}

	function remBadge(status, detail) {
		const [color, label] = REM_STATUS[status] || REM_STATUS.accepted;
		return `<span class="badge badge-${color}" style="font-size:12px;">${label}</span>${detail ? `<br><small>${esc(detail)}</small>` : ''}`;
	}

	function remRow(p, status, detail) {
		return $('<tr>').append($('<td>').text(p.phone), $('<td>').text(p.contact_name || ''), $('<td>').text(p.guias), $('<td>').html(remBadge(status, detail)));
	}

	function loadReminders() {
		if (remSending) return;
		$('#btn-send-reminders').prop('disabled', true);
		return remPost({ option: 'list' }).then(function (r) {
			const $body = $('#tbl-reminders tbody').empty();
			if (r.success !== 'true') { remPending = []; $('#reminders-summary').text(r.message); return; }
			const d = r.data;
			remPending = d.pendientes;

			// Lo enviado desde esta página se queda en la tabla con el estatus que reporta WhatsApp
			remDone.forEach((p) => {
				const e = p.status === 'omitido' || p.status === 'error' ? null : d.enviados.find((x) => x.phone === p.phone);
				if (e) { p.status = e.status; p.detail = e.error; }
			});
			remPending.forEach((p) => {
				const before = remDone.find((x) => x.phone === p.phone); // falló y sigue pendiente
				p.$row = remRow(p, 'pending', before ? `Intento anterior: ${before.detail || 'no se envió'}` : '').appendTo($body);
			});
			const done = remDone.filter((p) => !remPending.some((x) => x.phone === p.phone));
			done.forEach((p) => remRow(p, p.status, p.detail).appendTo($body));
			if (!$body.children().length) $body.append('<tr><td colspan="4" class="text-center text-muted">No hay recordatorios por enviar.</td></tr>');

			const n = (s) => done.filter((p) => s.includes(p.status)).length;
			$('#reminders-summary').html(`<b>Por enviar: ${remPending.length}</b>`
				+ (done.length ? ` · Enviados: ${n(['accepted', 'sent', 'delivered', 'read'])} (recibidos ${n(['delivered', 'read'])})` : ''));
			$('#reminders-notice').text(d.impedimento || d.aviso).toggle(!!(d.impedimento || d.aviso));
			$('#btn-send-reminders').prop('disabled', !!d.impedimento || !remPending.length).data('aviso', d.aviso).data('name', d.location);
		});
	}

	async function sendReminders() {
		const list = remPending.slice();
		const total = { enviado: 0, omitido: 0, error: 0 };
		let abort = '';
		remSending = true;
		remStop = false;
		$('#btn-send-reminders, #btn-reload-reminders').prop('disabled', true);
		$('#btn-stop-reminders').prop('disabled', false).show();
		$('#reminders-progress').show().children().css('width', 0);

		for (let i = 0; i < list.length && !remStop; i++) {
			const p = list[i];
			const $result = p.$row.children().eq(3).html(remBadge('sending'));
			$('#reminders-summary').text(`Enviando ${i + 1} de ${list.length}… No cierres esta página.`);
			const r = await remPost({ option: 'send', phone: p.phone });
			const result = r.success === 'true' ? r.result : 'error';
			total[result]++;
			p.status = result === 'enviado' ? 'accepted' : result;
			p.detail = r.message;
			remDone = remDone.filter((x) => x.phone !== p.phone).concat(p);
			$result.html(remBadge(p.status, p.detail));
			$('#reminders-progress').children().css('width', `${Math.round((i + 1) * 100 / list.length)}%`);
			if (r.success !== 'true') { abort = r.message; break; } // sesión, ubicación o servidor: no seguir
		}

		remSending = false;
		$('#btn-stop-reminders, #reminders-progress').hide();
		$('#btn-reload-reminders').prop('disabled', false);
		const left = list.length - total.enviado - total.omitido - total.error;
		const text = `Enviados: ${total.enviado}\nOmitidos: ${total.omitido}\nCon error: ${total.error}` + (left ? `\nSin procesar: ${left}` : '') + (abort ? `\n\n${abort}` : '');
		$('#reminders-summary').text(text.replace(/\n+/g, ' · '));
		swal(abort ? 'El envío se interrumpió' : (remStop ? 'Envío detenido' : 'Envío terminado'), text, abort || total.error ? 'warning' : 'success')
			.then(() => {
				if (abort) return;
				loadReminders();
				if (total.enviado) setTimeout(loadReminders, 6000); // WhatsApp tarda unos segundos en confirmar la entrega
			});
	}

	$('#tab-reminders-link').on('shown.bs.tab', loadReminders);
	$('#btn-reload-reminders').on('click', loadReminders);
	$('#btn-stop-reminders').on('click', function () { remStop = true; $(this).prop('disabled', true); });
	$('#btn-send-reminders').on('click', function () {
		const aviso = $(this).data('aviso');
		const n = remPending.length;
		swal({
			title: `¿Enviar ${n} ${n === 1 ? 'recordatorio' : 'recordatorios'} de ${$(this).data('name')}?`,
			text: (aviso ? `${aviso}\n\n` : '') + 'Se mandará un mensaje de WhatsApp a cada cliente "Por enviar".',
			icon: 'warning',
			buttons: ['Cancelar', 'Enviar']
		}).then(function (ok) { if (ok && !remSending) sendReminders(); });
	});
	$(window).on('beforeunload', function () { if (remSending) return 'Hay un envío en curso.'; });

	load();
	loadDevices();
	loadSchedules();
});
