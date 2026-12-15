<?php
session_start();
# ini_set('display_errors',1);
# error_reporting(E_ALL);

define( '_VALID_MOS', 1 );

require_once('../includes/configuration.php');
require_once('../includes/DB.php');
require_once('../includes/auth.php');

$db = new DB(HOST,USERNAME,PASSWD,DBNAME,PORT,SOCKET);

switch ($_REQUEST['option'] ?? '') {
	case 'login':
		if(empty($_POST['username']) || empty($_POST['password'])){
			header('Location: '.BASE_URL);
			die();
		}else{
			header('Content-Type: application/json; charset=utf-8');

			$result = ['success'=>'false'];
			try {
			    $u = trim((string)$_POST['username']);
			    $p = (string)$_POST['password'];

				$rows = plpQuery($db,
					'SELECT id, user, password, must_change_password, id_location_default, id_role, session_token
					 FROM users WHERE user = ? AND status = 1 LIMIT 1',
					's', [$u]
				);
				$user = $rows[0] ?? null;

				if($user && plpPasswordVerify($p, $user['password'])) {
					// Autorización por dispositivo (todos los roles)
					$idUser   = (int)$user['id'];
					$deviceId = plpResolveDeviceId(trim((string)($_POST['device_id'] ?? '')));
					$deviceRowId = 0;
					if (PLP_DEVICE_AUTH) {
						$device = plpCheckDevice($db, $user, $deviceId);
						if ($device['status'] !== 'ok') {
							echo json_encode([
								'success'   => 'false',
								'device'    => $device['status'],   // pending | blocked
								'device_id' => $deviceId,
							]);
							die();
						}
						$deviceRowId = (int)$device['row_id'];
					}

					// Contraseña MD5 heredada: se migra a bcrypt con la contraseña recién validada
					$newHash = plpPasswordIsLegacy($user['password']) ? password_hash($p, PASSWORD_DEFAULT) : null;

					// Si no cumple la política, se pide cambiarla antes de entrar
					$mustChange = ((int)$user['must_change_password'] === 1 || !plpPasswordPolicyOk($p)) ? 1 : 0;
					$user['must_change_password'] = $mustChange;

					// Sesión única: cada login invalida el token anterior.
					// Los administradores comparten el token vigente para tener varias sesiones abiertas.
					$isAdmin = (int)$user['id_role'] === PLP_ROLE_ADMIN;
					$token   = ($isAdmin && !empty($user['session_token']))
						? $user['session_token']
						: bin2hex(random_bytes(32));

					if ($newHash !== null) {
						plpExecute($db,
							'UPDATE users SET password = ?, must_change_password = ?, session_token = ?, last_login = ' . plpNowSql() . ' WHERE id = ?',
							'sisi', [$newHash, $mustChange, $token, $idUser]
						);
					} else {
						plpExecute($db,
							'UPDATE users SET must_change_password = ?, session_token = ?, last_login = ' . plpNowSql() . ' WHERE id = ?',
							'isi', [$mustChange, $token, $idUser]
						);
					}

					session_regenerate_id(true);
					plpClearAuthCookies();
					plpLoadUserSession($db, $user, $token);
					$_SESSION['uDeviceRow'] = $deviceRowId;
					plpSetTokenCookie($token);

					$result = [
						'success'            => 'true',
						'device_id'          => $deviceId,
						'idRole'             => (int)$user['id_role'],
						'mustChangePassword' => $mustChange,
					];
				}

				echo json_encode($result);
				die();
			} catch (Exception $e) {
				echo json_encode(['success' => 'false', 'error' => 'Exception caught']);
			}
		}
	break;

	case 'changePassword':
		header('Content-Type: application/json; charset=utf-8');
		$idUser = (int)($_SESSION['uId'] ?? 0);
		if ($idUser <= 0 || empty($_SESSION['session_token'])) {
			echo json_encode(['success' => 'false', 'message' => 'La sesión expiró, vuelve a iniciar sesión.', 'expired' => 1]);
			die();
		}

		$current = (string)($_POST['current_password'] ?? '');
		$new     = (string)($_POST['new_password'] ?? '');
		$confirm = (string)($_POST['confirm_password'] ?? '');

		$rows = plpQuery($db,
			'SELECT password, id_role FROM users WHERE id = ? AND status = 1 AND session_token = ? LIMIT 1',
			'is', [$idUser, $_SESSION['session_token']]
		);
		if (!$rows) {
			echo json_encode(['success' => 'false', 'message' => 'La sesión expiró, vuelve a iniciar sesión.', 'expired' => 1]);
			die();
		}
		if (!plpPasswordVerify($current, $rows[0]['password'])) {
			echo json_encode(['success' => 'false', 'message' => 'La contraseña actual no es correcta.']);
			die();
		}
		if ($new !== $confirm) {
			echo json_encode(['success' => 'false', 'message' => 'La confirmación no coincide con la nueva contraseña.']);
			die();
		}
		if (!plpPasswordPolicyOk($new)) {
			echo json_encode(['success' => 'false', 'message' => plpPasswordPolicyText()]);
			die();
		}
		if (plpPasswordVerify($new, $rows[0]['password'])) {
			echo json_encode(['success' => 'false', 'message' => 'La nueva contraseña debe ser distinta a la actual.']);
			die();
		}

		plpExecute($db,
			'UPDATE users SET password = ?, must_change_password = 0 WHERE id = ?',
			'si', [password_hash($new, PASSWORD_DEFAULT), $idUser]
		);
		$_SESSION['mustChangePwd'] = 0;

		echo json_encode([
			'success'  => 'true',
			'redirect' => plpHomeByRole($rows[0]['id_role']),
		]);
		die();
	break;

	case 'logoff':
		// Usuarios con sesión única: se invalida el token en BD para que la cookie no reviva la sesión.
		// Los administradores comparten token entre equipos, así que no se toca para no cerrar los demás.
		$idUser = (int)($_SESSION['uId'] ?? 0);
		if ($idUser > 0 && (int)($_SESSION['uIdRole'] ?? 0) !== PLP_ROLE_ADMIN && !empty($_SESSION['session_token'])) {
			plpExecute($db,
				'UPDATE users SET session_token = NULL WHERE id = ? AND session_token = ?',
				'is', [$idUser, $_SESSION['session_token']]
			);
		}
		plpDestroySession();

		header('Location: '.BASE_URL.'/login.php');
		die();
	break;

	default:
		header('Location: '.BASE_URL);
		die();
	break;
}

?>
