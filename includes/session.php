<?php
defined('_VALID_MOS') or die('Restricted access');
//error_reporting(E_ALL);
//ini_set('display_errors', '1');

require_once(__DIR__.'/auth.php');

// Sin sesión PHP: se recupera solo con el token (cookie HttpOnly) validado contra la BD.
// Ya no se aceptan cookies con id, nombre o rol.
if(!isset($_SESSION["uActive"])){
	$cookieToken = $_COOKIE['session_token'] ?? '';
	$restored    = false;
	if (preg_match('/^[a-f0-9]{64}$/', $cookieToken)) {
		$rows = plpQuery($db,
			'SELECT id, user, must_change_password, id_location_default, id_role
			 FROM users WHERE session_token = ? AND status = 1 LIMIT 1',
			's', [$cookieToken]
		);
		// El token solo revive la sesión desde un dispositivo autorizado de ese usuario
		$deviceRowId = 0;
		if ($rows && PLP_DEVICE_AUTH) {
			$cookieDevice = strtolower((string)($_COOKIE[PLP_DEVICE_COOKIE] ?? ''));
			$dev = plpValidDeviceId($cookieDevice)
				? plpQuery($db, 'SELECT id FROM user_devices WHERE id_user = ? AND device_id = ? AND status = ? LIMIT 1',
					'isi', [(int)$rows[0]['id'], $cookieDevice, PLP_DEVICE_AUTHORIZED])
				: [];
			$deviceRowId = (int)($dev[0]['id'] ?? 0);
			if ($deviceRowId === 0) {
				$rows = [];
			}
		}
		if ($rows) {
			session_regenerate_id(true);
			plpLoadUserSession($db, $rows[0], $cookieToken);
			$_SESSION['uDeviceRow'] = $deviceRowId;
			$restored = true;
		}
	}
	if (!$restored) {
		plpDestroySession();
		header('Location: '.BASE_URL.'/login.php');
		die();
	}
}

// En cada petición: el usuario sigue activo y su token es el vigente (sesión única).
// También refresca rol y bandera de cambio de contraseña por si el admin los cambió.
// Y el dispositivo con el que entró sigue autorizado (si el admin lo bloquea o revoca, sale).
$authRows = plpQuery($db,
	'SELECT u.session_token, u.status, u.id_role, u.must_change_password, d.status AS device_status,
		u.full_name, u.first_name, u.last_name, u.birth_date, u.photo,
		(SELECT r.role_name FROM cat_roles r WHERE r.id_role = u.id_role) AS role_name
	 FROM users u
	 LEFT JOIN user_devices d ON d.id = ? AND d.id_user = u.id
	 WHERE u.id = ? LIMIT 1',
	'ii', [(int)($_SESSION['uDeviceRow'] ?? 0), (int)$_SESSION["uId"]]
);
$authUser = $authRows[0] ?? null;

if (
	!$authUser ||
	(int)$authUser['status'] !== 1 ||
	empty($_SESSION['session_token']) ||
	!hash_equals((string)$authUser['session_token'], (string)$_SESSION['session_token']) ||
	(PLP_DEVICE_AUTH && (int)($authUser['device_status'] ?? -1) !== PLP_DEVICE_AUTHORIZED)
) {
	plpDestroySession();
	header('Location: '.BASE_URL.'/login.php');
	die();
}

$_SESSION['uIdRole']       = (int)$authUser['id_role'];
$_SESSION['mustChangePwd'] = (int)$authUser['must_change_password'];

// Contraseña pendiente de cambio: no se deja usar el sistema hasta cambiarla.
$currentScript = basename($_SERVER['SCRIPT_NAME']);
if ($_SESSION['mustChangePwd'] === 1 && $currentScript !== 'change_password.php') {
	header('Location: '.BASE_URL.'/change_password.php');
	die();
}

// Perfil incompleto (no admin): debe capturar nombre, apellidos y fecha de nacimiento antes de continuar.
$_SESSION['uFullName'] = trim((string)$authUser['full_name']) !== '' ? $authUser['full_name'] : $_SESSION['uName'];
$_SESSION['uPhoto']    = plpPhotoUrl($authUser['photo']);
$_SESSION['uRoleName'] = $authUser['role_name'] ?? 'Sin rol';
if ($_SESSION['mustChangePwd'] !== 1 && plpProfileIncomplete($authUser)
	&& !in_array($currentScript, ['complete_profile.php', 'change_password.php'], true)) {
	header('Location: '.BASE_URL.'/complete_profile.php');
	die();
}

if(empty($_SESSION['uLocation'])){
	$_SESSION['uLocation'] = $_SESSION['uLocationDefault'];
}

include_once('functions.php');
$fullSessionLocation = getCatLocationById($_SESSION['uLocation']);
$desc_loc = $fullSessionLocation[0]['location_desc'];


$wabaPhone = $fullSessionLocation[0]['phone_waba'];
$sql ="SELECT 
    sender_phone,
    MAX(datelog) AS last_date,
    SUBSTRING_INDEX(
        GROUP_CONCAT(message_text ORDER BY datelog DESC SEPARATOR '|'),
        '|',
        1
    ) AS last_message 
FROM 
    waba_callbacks 
WHERE 
    is_read = 0 
AND
( 
    ( 
        sender_phone = '".$wabaPhone."' 
    ) 
    OR 
    (
        sender_phone != '".$wabaPhone."' 
        AND
        JSON_UNQUOTE(
            JSON_EXTRACT(
                raw_json,
                '$.entry[0].changes[0].value.metadata.display_phone_number'
            )
        ) = '".$wabaPhone."'
    )
)
GROUP BY 
    sender_phone 
ORDER BY 
    last_date DESC;";
$chats = $db->select($sql);
$htmlChat = '';
$totalMensajeSinLeer=0;

$idlx = $_SESSION['uLocation'];
require_once(__DIR__.'/bot.php');
$chatsPendientes = botPendientes($db, $idlx); // los que el bot nuevo dejó para una persona
foreach ($chats as $chat) {
    $atender = isset($chatsPendientes[$chat['sender_phone']])
        ? "<span class='badge badge-danger'>Atender: ".htmlspecialchars((string)$chatsPendientes[$chat['sender_phone']], ENT_QUOTES, 'UTF-8')."</span> "
        : '';
    // Obtener número sin prefijo
    $numero = substr($chat['sender_phone'], -10);

    // Obtener información del contacto
    $sqlGetContac = "SELECT 
                        c.id_location,
                        c.contact_name 
                     FROM cat_contact c 
                     WHERE 
                        c.id_location IN ($idlx) 
                        AND c.phone IN('$numero')
                        AND c.id_contact_status IN (1)
                     ORDER BY c.c_date DESC 
                     LIMIT 1";

    $rstCheck = $db->select($sqlGetContac);
    $contact_name = htmlspecialchars($rstCheck[0]['contact_name'] ?? '', ENT_QUOTES, 'UTF-8');
    $chat['sender_phone'] = htmlspecialchars($chat['sender_phone'], ENT_QUOTES, 'UTF-8');
    $locId = $rstCheck[0]['id_location'] ?? 0;

    // Solo agregar si pertenece a la ubicación seleccionada
    //if ($locId == $idlx) {
if ($locId == $idlx && !empty($contact_name)) {
		$totalMensajeSinLeer++;

        // Formatear fecha
        $formatter = new IntlDateFormatter(
            'es_ES',
            IntlDateFormatter::FULL,
            IntlDateFormatter::SHORT,
            'America/Mexico_City',
            IntlDateFormatter::GREGORIAN,
            'EEE, dd MMM, HH:mm'
        );
        $last_date = $formatter->format(strtotime($chat['last_date']));

        // Escapar mensaje para HTML
        $lastMessage = htmlspecialchars($chat['last_message']);

        // Concatenar HTML
        $htmlChat .= "<tr>
            <td>{$chat['sender_phone']}</td>
            <td>{$contact_name}</td>
            <td>{$atender}{$lastMessage}</td>
            <td>{$last_date}</td>
            <td style='text-align: center;'>
                <div class='row'>
                    <div class='col-md-4'>
                        <span class='badge badge-pill badge-info' style='cursor: pointer;' id='btn-read-w' title='Leer' data-phone='{$chat['sender_phone']}'>
                            <i class='fa fa-whatsapp fa-lg' aria-hidden='true'></i>
                        </span>
                    </div>
                </div>
            </td>
        </tr>";
    }else{
        $sqlGetContac = "SELECT 
        c.id_location,
        c.contact_name 
        FROM cat_contact c 
        WHERE 1
        AND c.id_location IN($idlx)
        AND c.phone IN('$numero')
        AND c.id_contact_status IN (1)
        ORDER BY c.c_date DESC 
        LIMIT 1";
        $rstCheckx = $db->select($sqlGetContac);
        if(count($rstCheckx)==0){
            $formatter = new IntlDateFormatter(
                'es_ES',
                IntlDateFormatter::FULL,
                IntlDateFormatter::SHORT,
                'America/Mexico_City',
                IntlDateFormatter::GREGORIAN,
                'EEE, dd MMM, HH:mm'
            );
            $last_date = $formatter->format(strtotime($chat['last_date']));

            // Escapar mensaje para HTML
            $lastMessage = htmlspecialchars($chat['last_message']);

            // Concatenar HTML
            $htmlChat .= "<tr style=\"background-color:#FFB347;\">
                <td>{$chat['sender_phone']}</td>
                <td>No registrado</td>
                <td>{$atender}{$lastMessage}</td>
                <td>{$last_date}</td>
                <td style='text-align: center;'>
                    <div class='row'>
                        <div class='col-md-4'>
                            <span class='badge badge-pill badge-danger' style='cursor: pointer;' id='btn-read-w' title='Leer' data-phone='{$chat['sender_phone']}'>
                                <i class='fa fa-whatsapp fa-lg' aria-hidden='true'></i>
                            </span>
                        </div>
                    </div>
                </td>
            </tr>";
        }
    }
}

$sqlPConfirm = "SELECT COUNT(*) AS total 
        FROM waba_package_authorization wa 
        WHERE wa.id_location = ".$_SESSION['uLocation']."
        AND wa.status = 1";
$rstPConfirm = $db->select($sqlPConfirm);
$tPConfirm = $rstPConfirm[0]['total'] ?? 0;
