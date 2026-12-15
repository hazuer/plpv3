<?php
session_start();
define( '_VALID_MOS', 1 );

require_once('../includes/configuration.php');
require_once('../includes/DB.php');
require_once('../includes/auth.php');
$db = new DB(HOST,USERNAME,PASSWD,DBNAME,PORT,SOCKET);

header('Content-Type: application/json; charset=utf-8');

// Cada usuario solo administra su propio perfil (cualquier rol)
$me = plpRequireApiRole($db, [PLP_ROLE_ADMIN, PLP_ROLE_CEDIS, PLP_ROLE_ROUTE]);
$idUser = (int)$me['id'];

const PHOTO_MAX_BYTES = 10 * 1024 * 1024;   // 10 MB (fotos de celular)
const PHOTO_SIZE      = 400;                // se guarda cuadrada de 400x400

function out($data) {
	echo json_encode($data);
	die();
}

function fail($message) {
	out(['success' => 'false', 'message' => $message]);
}

function loadProfile($db, $idUser) {
	$rows = plpQuery($db,
		'SELECT u.id, u.user, u.full_name, u.first_name, u.last_name, u.birth_date, u.photo, u.id_role,
			r.role_name, l.location_desc
		 FROM users u
		 LEFT JOIN cat_roles r    ON r.id_role = u.id_role
		 LEFT JOIN cat_location l ON l.id_location = u.id_location_default
		 WHERE u.id = ?', 'i', [$idUser]);
	$p = $rows[0];
	if (trim((string)$p['first_name']) === '' && trim((string)$p['last_name']) === '') {
		[$p['first_name'], $p['last_name']] = plpSplitFullName($p['full_name']);
	}
	$p['photo_url']  = plpPhotoUrl($p['photo']);
	$p['has_photo']  = ($p['photo_url'] !== 'images/layout_img/user.jpg') ? 1 : 0;
	$p['incomplete'] = plpProfileIncomplete($p) ? 1 : 0;
	unset($p['photo']);
	return $p;
}

/** Borra la foto anterior solo si es una subida por usuarios (nunca las de layout_img). */
function deleteUserPhoto($photo) {
	$photo = (string)$photo;
	if (strpos($photo, PLP_PHOTO_DIR.'/') === 0 && preg_match('/^[a-z0-9_\/.]+$/i', $photo)) {
		$path = __DIR__.'/../'.$photo;
		if (is_file($path)) {
			@unlink($path);
		}
	}
}

/** Recibe la imagen, corrige la orientación del celular, recorta al centro y guarda JPG 400x400. */
function saveUploadedPhoto(array $file, $idUser) {
	if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
		fail(($file['error'] ?? 0) === UPLOAD_ERR_INI_SIZE ? 'La imagen es demasiado grande.' : 'No se recibió la imagen, intenta de nuevo.');
	}
	if ($file['size'] > PHOTO_MAX_BYTES) {
		fail('La imagen pesa más de 10 MB.');
	}
	$info = @getimagesize($file['tmp_name']);
	$type = $info[2] ?? 0;
	switch ($type) {
		case IMAGETYPE_JPEG: $src = @imagecreatefromjpeg($file['tmp_name']); break;
		case IMAGETYPE_PNG:  $src = @imagecreatefrompng($file['tmp_name']);  break;
		case IMAGETYPE_WEBP: $src = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file['tmp_name']) : false; break;
		default: $src = false;
	}
	if (!$src) {
		fail('Formato no válido. Usa una foto JPG, PNG o WEBP.');
	}

	// Fotos de celular: aplicar la rotación que indica EXIF
	if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
		$exif = @exif_read_data($file['tmp_name']);
		$orientation = (int)($exif['Orientation'] ?? 1);
		$angles = [3 => 180, 6 => -90, 8 => 90];
		if (isset($angles[$orientation])) {
			$rotated = imagerotate($src, $angles[$orientation], 0);
			if ($rotated) {
				$src = $rotated;
			}
		}
	}

	$w = imagesx($src);
	$h = imagesy($src);
	$side = min($w, $h);
	$dst = imagecreatetruecolor(PHOTO_SIZE, PHOTO_SIZE);
	imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255)); // fondo blanco para PNG con transparencia
	imagecopyresampled($dst, $src, 0, 0, (int)(($w - $side) / 2), (int)(($h - $side) / 2), PHOTO_SIZE, PHOTO_SIZE, $side, $side);

	$dir = __DIR__.'/../'.PLP_PHOTO_DIR;
	if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
		fail('No se pudo guardar la foto (carpeta de fotos no disponible).');
	}
	$name = 'u'.$idUser.'_'.bin2hex(random_bytes(6)).'.jpg';
	$ok = imagejpeg($dst, $dir.'/'.$name, 85);
	if (!$ok) {
		fail('No se pudo guardar la foto.');
	}
	return PLP_PHOTO_DIR.'/'.$name;
}

switch ($_POST['option'] ?? '') {

	case 'get':
		out(['success' => 'true', 'data' => loadProfile($db, $idUser)]);
	break;

	case 'save':
		$firstName = plpCleanName($_POST['first_name'] ?? '');
		$lastName  = plpCleanName($_POST['last_name'] ?? '');
		$birthDate = trim((string)($_POST['birth_date'] ?? ''));

		if ($firstName === '' || $lastName === '') {
			fail('Captura tu nombre(s) y apellidos.');
		}
		if ($birthDate === '') {
			fail('Captura tu fecha de nacimiento.');
		}
		if (!plpValidBirthDate($birthDate)) {
			fail('La fecha de nacimiento no es válida.');
		}

		plpExecute($db,
			'UPDATE users SET full_name = ?, first_name = ?, last_name = ?, birth_date = ?, birthday = ?,
				updated_at = ' . plpNowSql() . ', updated_by = ? WHERE id = ?',
			'sssssii',
			[$firstName.' '.$lastName, $firstName, $lastName, $birthDate, substr($birthDate, 5, 5), $idUser, $idUser]);

		$profile = loadProfile($db, $idUser);
		out(['success' => 'true', 'message' => 'Perfil actualizado.', 'data' => $profile,
			'redirect' => plpHomeByRole($profile['id_role'])]);
	break;

	case 'uploadPhoto':
		$newPhoto = saveUploadedPhoto($_FILES['photo'] ?? [], $idUser);
		$old = plpQuery($db, 'SELECT photo FROM users WHERE id = ?', 'i', [$idUser]);
		plpExecute($db, 'UPDATE users SET photo = ?, updated_at = ' . plpNowSql() . ', updated_by = ? WHERE id = ?', 'sii', [$newPhoto, $idUser, $idUser]);
		deleteUserPhoto($old[0]['photo'] ?? '');
		out(['success' => 'true', 'message' => 'Foto actualizada.', 'data' => loadProfile($db, $idUser)]);
	break;

	case 'removePhoto':
		$old = plpQuery($db, 'SELECT photo FROM users WHERE id = ?', 'i', [$idUser]);
		plpExecute($db, 'UPDATE users SET photo = NULL, updated_at = ' . plpNowSql() . ', updated_by = ? WHERE id = ?', 'ii', [$idUser, $idUser]);
		deleteUserPhoto($old[0]['photo'] ?? '');
		out(['success' => 'true', 'message' => 'Foto eliminada.', 'data' => loadProfile($db, $idUser)]);
	break;

	default:
		fail('Opción no válida.');
	break;
}
