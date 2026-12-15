<?php
session_start();
define( '_VALID_MOS', 1 );

require_once('../includes/configuration.php');
require_once('../includes/DB.php');
require_once('../includes/auth.php');
$db = new DB(HOST,USERNAME,PASSWD,DBNAME,PORT,SOCKET);

header('Content-Type: application/json; charset=utf-8');

// Toda la administración de usuarios es exclusiva del rol Administrador
$me = plpRequireApiRole($db, [PLP_ROLE_ADMIN]);

const USER_STATUS_ACTIVE   = 1;
const USER_STATUS_INACTIVE = 2;

function jsonOut($data) {
	echo json_encode($data);
	die();
}

function jsonError($message) {
	jsonOut(['success' => 'false', 'message' => $message]);
}

/** Texto en minúsculas, sin acentos ni caracteres especiales (solo a-z y 0-9). */
function slugUsername($text) {
	$text = mb_strtolower(trim((string)$text), 'UTF-8');
	$text = strtr($text, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n',
		'à'=>'a','è'=>'e','ì'=>'i','ò'=>'o','ù'=>'u']);
	return preg_replace('/[^a-z0-9]/', '', $text);
}

/** Primer nombre + inicial del primer apellido; si existe, agrega número (isidoroc2, isidoroc3...). */
function suggestUsername($db, $firstName, $lastName, $excludeId = 0) {
	$names    = preg_split('/\s+/', trim((string)$firstName));
	$surnames = preg_split('/\s+/', trim((string)$lastName));
	$base = slugUsername($names[0] ?? '') . substr(slugUsername($surnames[0] ?? ''), 0, 1);
	$base = substr($base, 0, 22);
	if ($base === '') {
		return '';
	}
	$candidate = $base;
	for ($n = 2; usernameTaken($db, $candidate, $excludeId); $n++) {
		$candidate = $base . $n;
	}
	return $candidate;
}

function usernameTaken($db, $username, $excludeId = 0) {
	$rows = plpQuery($db, 'SELECT id FROM users WHERE LOWER(user) = LOWER(?) AND id <> ? LIMIT 1', 'si', [$username, (int)$excludeId]);
	return count($rows) > 0;
}

/** Cuántos administradores activos quedan sin contar al usuario indicado. */
function otherActiveAdmins($db, $idUser) {
	$rows = plpQuery($db, 'SELECT COUNT(*) total FROM users WHERE id_role = ? AND status = ? AND id <> ?',
		'iii', [PLP_ROLE_ADMIN, USER_STATUS_ACTIVE, (int)$idUser]);
	return (int)($rows[0]['total'] ?? 0);
}

/** CDI de la sesión actual (uLocation; si fuera una lista "1,2" se toma el primero). */
function sessionLocationId() {
	$loc = (string)($_SESSION['uLocation'] ?? $_SESSION['uLocationDefault'] ?? '');
	return (int)explode(',', $loc)[0];
}

switch ($_POST['option'] ?? '') {

	case 'list':
		$rows = plpQuery($db,
			"SELECT u.id, u.user, u.full_name, u.first_name, u.last_name, u.birth_date, u.birthday,
				u.id_role, r.role_name, u.id_location_default, l.location_desc,
				u.status, u.last_login, u.must_change_password,
				(u.session_token IS NOT NULL AND u.session_token <> '') AS has_session,
				(u.password NOT LIKE '$2y$%') AS legacy_password,
				(SELECT COUNT(*) FROM user_devices d WHERE d.id_user = u.id AND d.status = 1) AS devices_ok,
				(SELECT COUNT(*) FROM user_devices d WHERE d.id_user = u.id AND d.status = 0) AS devices_pending
			 FROM users u
			 LEFT JOIN cat_roles r    ON r.id_role = u.id_role
			 LEFT JOIN cat_location l ON l.id_location = u.id_location_default
			 ORDER BY u.status ASC, u.id_role ASC, u.full_name ASC, u.user ASC"
		);
		foreach ($rows as &$r) {
			if (($r['first_name'] ?? '') === '' && ($r['last_name'] ?? '') === '') {
				[$r['first_name'], $r['last_name']] = plpSplitFullName($r['full_name']);
			}
			$r['is_me'] = ((int)$r['id'] === (int)$me['id']) ? 1 : 0;
		}
		unset($r);
		jsonOut(['success' => 'true', 'data' => $rows]);
	break;

	case 'suggestUsername':
		jsonOut([
			'success'  => 'true',
			'username' => suggestUsername($db, $_POST['first_name'] ?? '', $_POST['last_name'] ?? '', (int)($_POST['id'] ?? 0)),
		]);
	break;

	case 'save':
		$id         = (int)($_POST['id'] ?? 0);
		$firstName  = plpCleanName($_POST['first_name'] ?? '');
		$lastName   = plpCleanName($_POST['last_name'] ?? '');
		$username   = strtolower(trim((string)($_POST['username'] ?? '')));
		$birthDate  = trim((string)($_POST['birth_date'] ?? ''));
		$idRole     = (int)($_POST['id_role'] ?? 0);
		$idLocation = (int)($_POST['id_location_default'] ?? 0);
		$password   = (string)($_POST['password'] ?? '');

		if ($firstName === '' || $lastName === '') {
			jsonError('Captura nombre(s) y apellidos.');
		}
		// El usuario solo se define al crear; después no se puede cambiar aunque cambie el nombre
		if ($id === 0) {
			if (!preg_match('/^[a-z0-9._]{3,25}$/', $username)) {
				jsonError('El usuario debe tener de 3 a 25 caracteres: letras minúsculas, números, punto o guion bajo.');
			}
			if (usernameTaken($db, $username, 0)) {
				jsonError('El usuario "'.$username.'" ya existe. Sugerido: '.suggestUsername($db, $firstName, $lastName, 0));
			}
		}
		if (!plpValidBirthDate($birthDate)) {
			jsonError('La fecha de nacimiento no es válida.');
		}
		if (!plpQuery($db, 'SELECT id_role FROM cat_roles WHERE id_role = ?', 'i', [$idRole])) {
			jsonError('Selecciona un rol válido.');
		}
		if (!plpQuery($db, 'SELECT id_location FROM cat_location WHERE id_location = ?', 'i', [$idLocation])) {
			jsonError('Selecciona una sucursal válida.');
		}

		$fullName   = $firstName.' '.$lastName;
		$birthDateV = ($birthDate === '') ? null : $birthDate;
		$birthdayV  = ($birthDate === '') ? null : substr($birthDate, 5, 5); // MM-DD para el aviso de cumpleaños

		if ($id === 0) {
			if (!plpPasswordPolicyOk($password)) {
				jsonError('Contraseña temporal: '.plpPasswordPolicyText());
			}
			plpExecute($db,
				'INSERT INTO users (user, password, must_change_password, id_location_default, status,
					full_name, first_name, last_name, birthday, birth_date, id_role, created_at, updated_at, updated_by)
				 VALUES (?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ' . plpNowSql() . ', ' . plpNowSql() . ', ?)',
				'ssiisssssii',
				[$username, password_hash($password, PASSWORD_DEFAULT), $idLocation, USER_STATUS_ACTIVE,
				 $fullName, $firstName, $lastName, $birthdayV, $birthDateV, $idRole, (int)$me['id']]
			);
			jsonOut(['success' => 'true', 'message' => 'Usuario '.$username.' creado. Deberá cambiar la contraseña en su primer acceso.']);
		}

		$current = plpQuery($db, 'SELECT id, user, id_role, status FROM users WHERE id = ?', 'i', [$id]);
		if (!$current) {
			jsonError('El usuario no existe.');
		}
		$username = $current[0]['user'];
		// No dejar el sistema sin administradores activos
		if ((int)$current[0]['id_role'] === PLP_ROLE_ADMIN && $idRole !== PLP_ROLE_ADMIN
			&& (int)$current[0]['status'] === USER_STATUS_ACTIVE && otherActiveAdmins($db, $id) === 0) {
			jsonError('Debe quedar al menos un administrador activo.');
		}

		plpExecute($db,
			// Sin fecha capturada se conservan las actuales (p. ej. el cumpleaños MM-DD sin año de usuarios anteriores)
			'UPDATE users SET full_name = ?, first_name = ?, last_name = ?,
				birthday = COALESCE(?, birthday), birth_date = COALESCE(?, birth_date),
				id_role = ?, id_location_default = ?, updated_at = ' . plpNowSql() . ', updated_by = ?
			 WHERE id = ?',
			'sssssiiii',
			[$fullName, $firstName, $lastName, $birthdayV, $birthDateV, $idRole, $idLocation, (int)$me['id'], $id]
		);
		// Cambio de rol: las sesiones abiertas lo toman en la siguiente página (session.php relee el rol)
		jsonOut(['success' => 'true', 'message' => 'Usuario '.$username.' actualizado.']);
	break;

	case 'setStatus':
		$id     = (int)($_POST['id'] ?? 0);
		$status = ((int)($_POST['status'] ?? 0) === USER_STATUS_ACTIVE) ? USER_STATUS_ACTIVE : USER_STATUS_INACTIVE;
		$target = plpQuery($db, 'SELECT id, user, id_role, status FROM users WHERE id = ?', 'i', [$id]);
		if (!$target) {
			jsonError('El usuario no existe.');
		}
		if ($status === USER_STATUS_INACTIVE) {
			if ($id === (int)$me['id']) {
				jsonError('No puedes darte de baja a ti mismo.');
			}
			if ((int)$target[0]['id_role'] === PLP_ROLE_ADMIN && otherActiveAdmins($db, $id) === 0) {
				jsonError('Debe quedar al menos un administrador activo.');
			}
			// Baja: se invalida el token, sus sesiones abiertas se cierran en la siguiente petición
			plpExecute($db,
				'UPDATE users SET status = ?, session_token = NULL, updated_at = ' . plpNowSql() . ', updated_by = ? WHERE id = ?',
				'iii', [$status, (int)$me['id'], $id]);
			jsonOut(['success' => 'true', 'message' => 'Usuario '.$target[0]['user'].' dado de baja y sesiones cerradas.']);
		}
		plpExecute($db,
			'UPDATE users SET status = ?, updated_at = ' . plpNowSql() . ', updated_by = ? WHERE id = ?',
			'iii', [$status, (int)$me['id'], $id]);
		jsonOut(['success' => 'true', 'message' => 'Usuario '.$target[0]['user'].' reactivado.']);
	break;

	case 'resetPassword':
		$id       = (int)($_POST['id'] ?? 0);
		$password = (string)($_POST['password'] ?? '');
		if (!plpPasswordPolicyOk($password)) {
			jsonError('Contraseña temporal: '.plpPasswordPolicyText());
		}
		$target = plpQuery($db, 'SELECT user FROM users WHERE id = ?', 'i', [$id]);
		if (!$target) {
			jsonError('El usuario no existe.');
		}
		// Contraseña temporal: cierra sus sesiones y le pide cambiarla al entrar
		plpExecute($db,
			'UPDATE users SET password = ?, must_change_password = 1, session_token = NULL, updated_at = ' . plpNowSql() . ', updated_by = ? WHERE id = ?',
			'sii', [password_hash($password, PASSWORD_DEFAULT), (int)$me['id'], $id]);
		$self = ($id === (int)$me['id']);
		jsonOut(['success' => 'true', 'self' => $self ? 1 : 0,
			'message' => 'Contraseña de '.$target[0]['user'].' restablecida. Deberá cambiarla al entrar.']);
	break;

	case 'closeSessions':
		$id = (int)($_POST['id'] ?? 0);
		$target = plpQuery($db, 'SELECT user FROM users WHERE id = ?', 'i', [$id]);
		if (!$target) {
			jsonError('El usuario no existe.');
		}
		plpExecute($db, 'UPDATE users SET session_token = NULL WHERE id = ?', 'i', [$id]);
		jsonOut(['success' => 'true', 'self' => ($id === (int)$me['id']) ? 1 : 0,
			'message' => 'Sesiones de '.$target[0]['user'].' cerradas.']);
	break;

	/* ------------------------- Dispositivos ------------------------- */

	case 'listDevices':
		// Pendientes primero (la solicitud más reciente arriba), luego autorizados y bloqueados
		$rows = plpQuery($db,
			"SELECT d.id, d.id_user, u.user, u.full_name, u.id_role, u.status AS user_status,
				d.device_id, d.device_name, d.browser, d.os, d.ip, d.status, d.request_count,
				d.created_at, d.last_request_at, d.authorized_at, d.last_access,
				ab.user AS authorized_by_user,
				(SELECT GROUP_CONCAT(u2.user ORDER BY u2.user SEPARATOR ', ')
				   FROM user_devices d2 INNER JOIN users u2 ON u2.id = d2.id_user
				  WHERE d2.device_id = d.device_id AND d2.id <> d.id) AS shared_with,
				(SELECT d3.device_name FROM user_devices d3
				  WHERE d3.device_id = d.device_id AND d3.id <> d.id AND d3.device_name IS NOT NULL AND d3.device_name <> ''
				  ORDER BY d3.authorized_at DESC LIMIT 1) AS shared_name,
				(SELECT COUNT(*) FROM user_devices d4 WHERE d4.id_user = d.id_user AND d4.status = 1) AS user_authorized
			 FROM user_devices d
			 INNER JOIN users u ON u.id = d.id_user
			 LEFT JOIN users ab ON ab.id = d.authorized_by
			 ORDER BY (d.status = 0) DESC,
				CASE WHEN d.status = 0 THEN d.last_request_at END DESC,
				d.status ASC, d.last_access DESC"
		);
		// Solicitudes pendientes anteriores del mismo usuario: se marca cuál es la más reciente
		$latestPending = [];
		foreach ($rows as $r) {
			if ((int)$r['status'] === PLP_DEVICE_PENDING && !isset($latestPending[$r['id_user']])) {
				$latestPending[$r['id_user']] = (int)$r['id'];
			}
		}
		foreach ($rows as &$r) {
			$r['is_latest_request'] = (isset($latestPending[$r['id_user']]) && $latestPending[$r['id_user']] === (int)$r['id']) ? 1 : 0;
			$r['max_devices'] = ((int)$r['id_role'] === PLP_ROLE_ADMIN) ? 0 : PLP_MAX_DEVICES;
		}
		unset($r);
		jsonOut(['success' => 'true', 'data' => $rows, 'pending' => count(array_filter($rows, fn($r) => (int)$r['status'] === 0))]);
	break;

	case 'authorizeDevice':
	case 'renameDevice':
		$id   = (int)($_POST['id'] ?? 0);
		$name = mb_substr(preg_replace('/\s+/u', ' ', trim((string)($_POST['device_name'] ?? ''))), 0, 100, 'UTF-8');
		if ($name === '') {
			jsonError('Escribe el nombre del dispositivo (ej. "Celular Samsung A54 de Karen").');
		}
		$dev = plpQuery($db,
			'SELECT d.id, d.id_user, d.status, u.user, u.id_role FROM user_devices d INNER JOIN users u ON u.id = d.id_user WHERE d.id = ?',
			'i', [$id]);
		if (!$dev) {
			jsonError('El dispositivo no existe.');
		}
		$dev = $dev[0];

		if ($_POST['option'] === 'renameDevice') {
			plpExecute($db, 'UPDATE user_devices SET device_name = ? WHERE id = ?', 'si', [$name, $id]);
			jsonOut(['success' => 'true', 'message' => 'Nombre actualizado.']);
		}

		// Límite de dispositivos autorizados para roles que no son administrador
		if ((int)$dev['id_role'] !== PLP_ROLE_ADMIN && (int)$dev['status'] !== PLP_DEVICE_AUTHORIZED) {
			$count = plpQuery($db, 'SELECT COUNT(*) total FROM user_devices WHERE id_user = ? AND status = ?',
				'ii', [(int)$dev['id_user'], PLP_DEVICE_AUTHORIZED]);
			if ((int)$count[0]['total'] >= PLP_MAX_DEVICES) {
				jsonError($dev['user'].' ya tiene '.PLP_MAX_DEVICES.' dispositivos autorizados. Revoca uno antes de autorizar otro.');
			}
		}
		plpExecute($db,
			'UPDATE user_devices SET status = ?, device_name = ?, authorized_at = ' . plpNowSql() . ', authorized_by = ? WHERE id = ?',
			'isii', [PLP_DEVICE_AUTHORIZED, $name, (int)$me['id'], $id]);
		jsonOut(['success' => 'true', 'message' => 'Dispositivo autorizado para '.$dev['user'].'. Ya puede iniciar sesión.']);
	break;

	case 'blockDevice':
	case 'revokeDevice':
		$id  = (int)($_POST['id'] ?? 0);
		$dev = plpQuery($db,
			'SELECT d.id, d.id_user, u.user FROM user_devices d INNER JOIN users u ON u.id = d.id_user WHERE d.id = ?', 'i', [$id]);
		if (!$dev) {
			jsonError('El dispositivo no existe.');
		}
		$self = ((int)$id === (int)($_SESSION['uDeviceRow'] ?? 0));
		if ($self) {
			jsonError('No puedes bloquear o revocar el dispositivo que estás usando.');
		}
		if ($_POST['option'] === 'blockDevice') {
			// Bloqueado: no puede volver a solicitar acceso desde este dispositivo
			plpExecute($db, 'UPDATE user_devices SET status = ?, authorized_at = ' . plpNowSql() . ', authorized_by = ? WHERE id = ?',
				'iii', [PLP_DEVICE_BLOCKED, (int)$me['id'], $id]);
			$msg = 'Dispositivo bloqueado para '.$dev[0]['user'].'.';
		} else {
			// Revocado: se borra la autorización; si vuelve a entrar desde ahí, queda pendiente otra vez
			plpExecute($db, 'DELETE FROM user_devices WHERE id = ?', 'i', [$id]);
			$msg = 'Autorización revocada para '.$dev[0]['user'].'.';
		}
		// Si tenía sesión abierta en ese dispositivo, session.php la cierra en la siguiente página
		jsonOut(['success' => 'true', 'message' => $msg]);
	break;

	/* ------------------------- Horarios de atención de los CDI ------------------------- */
	// cat_location.schedule: {"lunes":{"open":"09:00","close":"17:00"}, ...}
	// Un día que no aparece en el JSON = cerrado (así lo leen cronbot.php y webhook-whatsapp.php).

	case 'listSchedules':
		$days = ['lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado', 'domingo'];
		// Solo el CDI de la sesión actual (se cambia con el selector de ubicación de la barra superior)
		$rows = plpQuery($db, 'SELECT id_location, location_desc, schedule FROM cat_location WHERE id_location = ?',
			'i', [sessionLocationId()]);
		foreach ($rows as &$r) {
			$json = json_decode((string)$r['schedule'], true);
			$json = is_array($json) ? $json : [];
			$r['configured'] = count($json) > 0 ? 1 : 0;
			$r['days'] = [];
			foreach ($days as $d) {
				$r['days'][] = [
					'day'   => $d,
					'open'  => isset($json[$d]) ? 1 : 0,
					'from'  => $json[$d]['open']  ?? '09:00',
					'to'    => $json[$d]['close'] ?? '17:00',
				];
			}
			unset($r['schedule']);
		}
		unset($r);
		jsonOut(['success' => 'true', 'data' => $rows]);
	break;

	case 'saveSchedule':
		$labels = ['lunes' => 'Lunes', 'martes' => 'Martes', 'miercoles' => 'Miércoles', 'jueves' => 'Jueves',
			'viernes' => 'Viernes', 'sabado' => 'Sábado', 'domingo' => 'Domingo'];
		$idLocation = (int)($_POST['id_location'] ?? 0);
		$input      = json_decode((string)($_POST['days'] ?? ''), true);
		if ($idLocation !== sessionLocationId()) {
			jsonError('Solo puedes editar el horario del CDI de tu sesión actual. Recarga la página.');
		}
		$loc = plpQuery($db, 'SELECT location_desc FROM cat_location WHERE id_location = ?', 'i', [$idLocation]);
		if (!$loc) {
			jsonError('La sucursal no existe.');
		}
		if (!is_array($input)) {
			jsonError('Horario no válido.');
		}

		$schedule = [];
		foreach ($labels as $day => $label) {
			$d = $input[$day] ?? null;
			if (!$d || empty($d['open'])) {
				continue; // cerrado
			}
			$from = (string)($d['from'] ?? '');
			$to   = (string)($d['to'] ?? '');
			$timeOk = '/^([01]\d|2[0-3]):[0-5]\d$/';
			if (!preg_match($timeOk, $from) || !preg_match($timeOk, $to)) {
				jsonError($label.': captura la hora de apertura y de cierre.');
			}
			if ($from >= $to) {
				jsonError($label.': la hora de cierre debe ser después de la apertura.');
			}
			$schedule[$day] = ['open' => $from, 'close' => $to];
		}
		if (!$schedule) {
			jsonError('Marca al menos un día abierto.');
		}

		plpExecute($db, 'UPDATE cat_location SET schedule = ? WHERE id_location = ?', 'si',
			[json_encode($schedule, JSON_UNESCAPED_UNICODE), $idLocation]);
		jsonOut(['success' => 'true', 'message' => 'Horario de '.$loc[0]['location_desc'].' guardado. El bot de WhatsApp ya usa el nuevo horario.']);
	break;

	default:
		jsonError('Opción no válida.');
	break;
}
