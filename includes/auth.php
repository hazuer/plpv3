<?php
defined('_VALID_MOS') or die('Restricted access');

/**
 * Utilidades de autenticación compartidas por loginController.php y session.php.
 * Toda consulta con datos del usuario va con sentencias preparadas.
 */

const PLP_ROLE_ADMIN = 1;   // Administrador
const PLP_ROLE_CEDIS = 2;   // Operador CEDIS (CDI)
const PLP_ROLE_ROUTE = 3;   // Operador de ruta (repartidor)

const PLP_SESSION_HOURS = 8;

/** Mínimo 8 caracteres, con mayúscula, minúscula, número y carácter especial. */
function plpPasswordPolicyOk($password) {
	return is_string($password)
		&& strlen($password) >= 8
		&& preg_match('/[A-Z]/', $password)
		&& preg_match('/[a-z]/', $password)
		&& preg_match('/\d/', $password)
		&& preg_match('/[^A-Za-z0-9]/', $password);
}

function plpPasswordPolicyText() {
	return 'Mínimo 8 caracteres, con al menos una mayúscula, una minúscula, un número y un carácter especial.';
}

/** Valida contra bcrypt o contra el MD5 heredado. */
function plpPasswordVerify($password, $stored) {
	if (strpos((string)$stored, '$2y$') === 0) {
		return password_verify($password, $stored);
	}
	return hash_equals((string)$stored, md5($password));
}

function plpPasswordIsLegacy($stored) {
	return strpos((string)$stored, '$2y$') !== 0;
}

/** Fecha y hora de México como literal SQL. La BD de producción está en UTC, por eso no se usa NOW(). */
function plpNowSql() {
	return "'" . (new DateTime('now', new DateTimeZone('America/Mexico_City')))->format('Y-m-d H:i:s') . "'";
}

/** SELECT preparado que devuelve filas asociativas. */
function plpQuery($db, $sql, $types = '', $params = []) {
	$stmt = $db->getConnection()->prepare($sql);
	if (!$stmt) {
		throw new \mysqli_sql_exception($db->getConnection()->error);
	}
	if ($types !== '') {
		$stmt->bind_param($types, ...$params);
	}
	$stmt->execute();
	$res  = $stmt->get_result();
	$rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
	$stmt->close();
	return $rows;
}

/** INSERT/UPDATE preparado con commit (la conexión trabaja con autocommit apagado). */
function plpExecute($db, $sql, $types = '', $params = []) {
	$conn = $db->getConnection();
	$stmt = $conn->prepare($sql);
	if (!$stmt) {
		throw new \mysqli_sql_exception($conn->error);
	}
	if ($types !== '') {
		$stmt->bind_param($types, ...$params);
	}
	$stmt->execute();
	$affected = $stmt->affected_rows;
	$stmt->close();
	$conn->commit();
	return $affected;
}

function plpIsHttps() {
	return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
		|| (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

/** Cookie que permite recuperar la sesión: solo el token, nunca id ni rol. */
function plpSetTokenCookie($token) {
	setcookie('session_token', $token, [
		'expires'  => time() + PLP_SESSION_HOURS * 3600,
		'path'     => '/',
		'secure'   => plpIsHttps(),
		'httponly' => true,
		'samesite' => 'Lax',
	]);
}

/** Borra la cookie del token y las cookies heredadas que guardaban id, nombre y rol. */
function plpClearAuthCookies() {
	$names = ['session_token', 'uId', 'uName', 'uLocationDefault', 'uLocation', 'uActive',
		'uMarker', 'uIdCatParcel', 'uIdRole', 'uVoice', 'mustChangePwd'];
	foreach ($names as $name) {
		setcookie($name, '', time() - 3600, '/');
	}
}

/** Carga en $_SESSION los datos del usuario (fila de users). */
function plpLoadUserSession($db, $user, $token) {
	$idLocation = (int)$user['id_location_default'];

	$_SESSION['uId']              = (int)$user['id'];
	$_SESSION['uName']            = $user['user'];
	$_SESSION['uActive']          = true;
	$_SESSION['uMarker']          = 'black';
	$_SESSION['uIdCatParcel']     = 1;
	$_SESSION['session_token']    = $token;
	$_SESSION['uLocationDefault'] = $idLocation;
	$_SESSION['uLocation']        = $idLocation;
	$_SESSION['uIdRole']          = (int)$user['id_role'];
	$_SESSION['mustChangePwd']    = (int)($user['must_change_password'] ?? 0);

	$folio = plpQuery($db, 'SELECT voice FROM folio WHERE id_location = ? LIMIT 1', 'i', [$idLocation]);
	$_SESSION['uVoice'] = $folio[0]['voice'] ?? '';
}

function plpHomeByRole($idRole) {
	return ((int)$idRole === PLP_ROLE_ROUTE) ? 'packages.php' : 'dashboard.php';
}

/** Cierra la sesión PHP y borra cookies. */
function plpDestroySession() {
	session_unset();
	session_destroy();
	plpClearAuthCookies();
}

/**
 * Para controladores AJAX: valida sesión vigente (token, estatus) y rol leído de la BD.
 * Si no cumple responde JSON y termina. Devuelve la fila del usuario en sesión.
 */
function plpRequireApiRole($db, array $roles) {
	$idUser = (int)($_SESSION['uId'] ?? 0);
	$token  = (string)($_SESSION['session_token'] ?? '');
	$rows   = ($idUser > 0 && $token !== '')
		? plpQuery($db,
			'SELECT u.id, u.user, u.id_role, u.status, u.session_token, d.status AS device_status
			 FROM users u LEFT JOIN user_devices d ON d.id = ? AND d.id_user = u.id
			 WHERE u.id = ? LIMIT 1',
			'ii', [(int)($_SESSION['uDeviceRow'] ?? 0), $idUser])
		: [];
	$me = $rows[0] ?? null;

	if (!$me || (int)$me['status'] !== 1 || !hash_equals((string)$me['session_token'], $token)
		|| (PLP_DEVICE_AUTH && (int)($me['device_status'] ?? -1) !== PLP_DEVICE_AUTHORIZED)) {
		http_response_code(401);
		echo json_encode(['success' => 'false', 'expired' => 1, 'message' => 'La sesión expiró, vuelve a iniciar sesión.']);
		die();
	}
	if (!in_array((int)$me['id_role'], $roles, true)) {
		http_response_code(403);
		echo json_encode(['success' => 'false', 'message' => 'No tienes permiso para esta acción.']);
		die();
	}
	return $me;
}

/* =====================================================================
   Autorización de dispositivos
   user_devices.status: 0 = pendiente, 1 = autorizado, 2 = bloqueado
   El identificador vive en dos lugares para que sobreviva en cualquier navegador:
   - cookie HttpOnly "plp_did" puesta por el servidor (Safari no la borra a los 7 días
     como hace con localStorage y con cookies creadas por JavaScript)
   - localStorage "device_id" (respaldo si se borran las cookies)
===================================================================== */
const PLP_DEVICE_AUTH        = true;  // false = desactiva la validación (solo para emergencias)
const PLP_DEVICE_PENDING     = 0;
const PLP_DEVICE_AUTHORIZED  = 1;
const PLP_DEVICE_BLOCKED     = 2;
const PLP_MAX_DEVICES        = 3;     // dispositivos autorizados por usuario de rol 2 y 3 (admin sin límite)
const PLP_DEVICE_COOKIE      = 'plp_did';

function plpValidDeviceId($id) {
	return is_string($id) && preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i', $id);
}

function plpNewDeviceId() {
	$b = random_bytes(16);
	$b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
	$b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
	return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

/** Toma el id de la cookie del servidor, si no del navegador (localStorage), si no genera uno; y renueva la cookie. */
function plpResolveDeviceId($postedId = '') {
	$cookieId = $_COOKIE[PLP_DEVICE_COOKIE] ?? '';
	if (plpValidDeviceId($cookieId)) {
		$id = $cookieId;
	} elseif (plpValidDeviceId($postedId)) {
		$id = $postedId;
	} else {
		$id = plpNewDeviceId();
	}
	$id = strtolower($id);
	setcookie(PLP_DEVICE_COOKIE, $id, [
		'expires'  => time() + 400 * 86400,
		'path'     => '/',
		'secure'   => plpIsHttps(),
		'httponly' => true,
		'samesite' => 'Lax',
	]);
	return $id;
}

function plpDetectBrowser($ua) {
	$map = [
		'SamsungBrowser' => 'Samsung Internet', 'EdgA' => 'Edge', 'EdgiOS' => 'Edge', 'Edg' => 'Edge',
		'OPR' => 'Opera', 'CriOS' => 'Chrome', 'FxiOS' => 'Firefox', 'Firefox' => 'Firefox',
		'Chrome' => 'Chrome', 'Safari' => 'Safari',
	];
	foreach ($map as $needle => $name) {
		if (strpos($ua, $needle) !== false) return $name;
	}
	return 'Desconocido';
}

function plpDetectOS($ua) {
	if (preg_match('/iPhone/', $ua))                 return 'iPhone';
	if (preg_match('/iPad/', $ua))                   return 'iPad';
	if (preg_match('/Android/', $ua))                return 'Android';
	if (preg_match('/Windows NT 10\.0/', $ua))       return 'Windows 10/11';
	if (preg_match('/Windows/', $ua))                return 'Windows';
	if (preg_match('/CrOS/', $ua))                   return 'ChromeOS';
	if (preg_match('/Macintosh|Mac OS X/', $ua))     return 'MacOS';
	if (preg_match('/Linux/', $ua))                  return 'Linux';
	return 'Desconocido';
}

function plpClientIp() {
	return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

/**
 * Valida el dispositivo en el login. Devuelve ['status' => 'ok'|'pending'|'blocked', 'row_id' => int].
 * Un dispositivo nuevo queda pendiente; si vuelve a intentar se actualiza la solicitud (la más reciente
 * es la que ve el admin). Único caso automático: si ningún administrador tiene aún un dispositivo
 * autorizado (primer despliegue), el primer admin que entra autoriza el suyo para no quedar todos fuera.
 */
function plpCheckDevice($db, array $user, $deviceId) {
	$ua      = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
	$browser = plpDetectBrowser($ua);
	$os      = plpDetectOS($ua);
	$ip      = plpClientIp();
	$idUser  = (int)$user['id'];

	$rows = plpQuery($db, 'SELECT id, status FROM user_devices WHERE id_user = ? AND device_id = ? LIMIT 1', 'is', [$idUser, $deviceId]);
	$row  = $rows[0] ?? null;

	if (!$row) {
		$status = PLP_DEVICE_PENDING;
		$authBy = null;
		if ((int)$user['id_role'] === PLP_ROLE_ADMIN) {
			$adminDevices = plpQuery($db,
				'SELECT COUNT(*) total FROM user_devices d INNER JOIN users u ON u.id = d.id_user
				 WHERE u.id_role = ? AND u.status = 1 AND d.status = ?', 'ii', [PLP_ROLE_ADMIN, PLP_DEVICE_AUTHORIZED]);
			if ((int)($adminDevices[0]['total'] ?? 0) === 0) {
				$status = PLP_DEVICE_AUTHORIZED;
				$authBy = $idUser;
			}
		}
		plpExecute($db,
			'INSERT INTO user_devices (id_user, device_id, device_name, browser, os, user_agent, ip, status, request_count,
				created_at, last_request_at, authorized_at, authorized_by, last_access)
			 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ' . plpNowSql() . ', ' . plpNowSql() . ', IF(? IS NULL, NULL, ' . plpNowSql() . '), ?, IF(? IS NULL, NULL, ' . plpNowSql() . '))',
			'issssssiiii',
			[$idUser, $deviceId, ($status === PLP_DEVICE_AUTHORIZED ? "$browser en $os" : null), $browser, $os, $ua, $ip,
			 $status, $authBy, $authBy, $authBy]
		);
		$newId = (int)$db->getConnection()->insert_id;
		return ['status' => $status === PLP_DEVICE_AUTHORIZED ? 'ok' : 'pending', 'row_id' => $newId];
	}

	$rowId = (int)$row['id'];
	if ((int)$row['status'] === PLP_DEVICE_BLOCKED) {
		return ['status' => 'blocked', 'row_id' => $rowId];
	}
	if ((int)$row['status'] === PLP_DEVICE_PENDING) {
		plpExecute($db,
			'UPDATE user_devices SET request_count = request_count + 1, last_request_at = ' . plpNowSql() . ',
				browser = ?, os = ?, user_agent = ?, ip = ? WHERE id = ?',
			'ssssi', [$browser, $os, $ua, $ip, $rowId]);
		return ['status' => 'pending', 'row_id' => $rowId];
	}
	plpExecute($db,
		'UPDATE user_devices SET last_access = ' . plpNowSql() . ', browser = ?, os = ?, user_agent = ?, ip = ? WHERE id = ?',
		'ssssi', [$browser, $os, $ua, $ip, $rowId]);
	return ['status' => 'ok', 'row_id' => $rowId];
}

/* =====================================================================
   Perfil de usuario
   Obligatorio para usuarios que no son administrador: nombre(s), apellidos
   y fecha de nacimiento completa. La foto es opcional.
===================================================================== */
const PLP_PHOTO_DIR = 'images/users';

function plpProfileIncomplete(array $u) {
	if ((int)($u['id_role'] ?? 0) === PLP_ROLE_ADMIN) {
		return false;
	}
	return trim((string)($u['first_name'] ?? '')) === ''
		|| trim((string)($u['last_name'] ?? '')) === ''
		|| empty($u['birth_date']);
}

/** Foto del usuario o la imagen genérica. */
function plpPhotoUrl($photo) {
	$photo = (string)$photo;
	if ($photo !== '' && is_file(__DIR__.'/../'.$photo)) {
		return $photo;
	}
	return 'images/layout_img/user.jpg';
}

function plpCleanName($text) {
	$text = preg_replace('/\s+/u', ' ', trim((string)$text));
	return mb_substr($text, 0, 60, 'UTF-8');
}

/** Fecha Y-m-d válida, en el pasado y de alguien entre 14 y 100 años. Vacía = válida (opcional). */
function plpValidBirthDate($date) {
	if ($date === '') {
		return true;
	}
	$d = DateTime::createFromFormat('!Y-m-d', $date);
	if (!$d || $d->format('Y-m-d') !== $date) {
		return false;
	}
	$years = (int)$d->diff(new DateTime('today'))->y;
	return $d < new DateTime('today') && $years >= 14 && $years <= 100;
}

/** Separa full_name de usuarios anteriores: 2 palabras = 1+1, 3 = 1+2, 4 o más = 2+resto. */
function plpSplitFullName($fullName) {
	$parts = preg_split('/\s+/u', trim((string)$fullName), -1, PREG_SPLIT_NO_EMPTY);
	$count = count($parts);
	if ($count === 0) return ['', ''];
	if ($count === 1) return [$parts[0], ''];
	$namesCount = ($count >= 4) ? 2 : 1;
	return [implode(' ', array_slice($parts, 0, $namesCount)), implode(' ', array_slice($parts, $namesCount))];
}
