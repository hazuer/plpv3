<?php
session_start();
define( '_VALID_MOS', 1 );

require_once('../includes/configuration.php');
require_once('../includes/DBW.php'); // utf8mb4: el recordatorio lleva emojis
require_once('../includes/auth.php');
require_once('../includes/recordatorio.php');
$db = new DB(HOST,USERNAME,PASSWD,DBNAME,PORT,SOCKET);

header('Content-Type: application/json; charset=utf-8');

$me = plpRequireApiRole($db, [PLP_ROLE_ADMIN]);

$idLocation = (int)explode(',', (string)($_SESSION['uLocation'] ?? $_SESSION['uLocationDefault'] ?? ''))[0];
session_write_close(); // el envío tarda; no bloquear otras pestañas de la misma sesión

function salida($data) {
	echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
	die();
}

try {
	$loc = recordatorioUbicacion($db, $idLocation);
	// La página envía la ubicación con la que se abrió: si la sesión cambió en otra pestaña, no se envía nada
	if (!$loc || (int)($_POST['id_location'] ?? 0) !== $idLocation) {
		salida(['success' => 'false', 'message' => 'La ubicación de tu sesión cambió. Recarga la página.']);
	}

	switch ($_POST['option'] ?? '') {

		case 'list':
			$enviados   = recordatorioEnviados($db, $loc);
			$pendientes = recordatorioPendientes($db, $loc, $enviados);

			$hoy   = recordatorioHorarioHoy($loc);
			$aviso = '';
			if (!$hoy) {
				$aviso = 'Hoy no hay horario de atención y el mensaje dice que el paquete está disponible "únicamente el día de hoy".';
			} elseif (date('H:i') >= $hoy['close']) {
				$aviso = 'Ya pasó la hora de cierre de hoy ('.$hoy['close'].') y el mensaje dice que el paquete está disponible hasta esa hora.';
			}

			salida(['success' => 'true', 'data' => [
				'location'    => $loc['location_desc'],
				'impedimento' => recordatorioImpedimento($loc),
				'aviso'       => $aviso,
				'pendientes'  => $pendientes,
				'enviados'    => $enviados, // la página solo lo usa para el resultado de lo que acaba de enviar
			]]);

		case 'send':
			$phone = (string)($_POST['phone'] ?? '');
			if (!preg_match('/^\d{10}$/', $phone)) {
				salida(['success' => 'false', 'message' => 'Número no válido.']);
			}
			salida(['success' => 'true'] + recordatorioEnviar($db, $loc, $phone, (int)$me['id']));

		default:
			salida(['success' => 'false', 'message' => 'Opción no válida.']);
	}
} catch (Exception $e) {
	error_log('recordatorioController: '.$e->getMessage());
	salida(['success' => 'false', 'message' => 'Ocurrió un error, intenta de nuevo.']);
}
