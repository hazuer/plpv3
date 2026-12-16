<?php
defined('_VALID_MOS') or die('Restricted access');

/**
 * Recordatorio de recolección J&T por WhatsApp.
 * Lo usan el cron diario (cronbot.php) y el envío manual (Admin > Recordatorios),
 * así el mensaje y las reglas son los mismos en los dos casos.
 * Requiere includes/auth.php y una conexión utf8mb4 (includes/DBW.php) por los emojis.
 */

const RECORDATORIO_AUTO_LOCS = [1, 2]; // ubicaciones del envío automático diario
const RECORDATORIO_USER_BOT  = 21;     // usuario con el que se registran los envíos automáticos

function recordatorioUbicacion($db, $idLocation) {
	$rows = plpQuery($db, 'SELECT * FROM cat_location WHERE id_location = ?', 'i', [(int)$idLocation]);
	return $rows[0] ?? null;
}

/** Motivo por el que la ubicación no puede enviar, o '' si está lista. */
function recordatorioImpedimento($loc) {
	if (empty($loc['token']) || empty($loc['phone_number_id'])) {
		return 'Esta ubicación no tiene configurado su número de WhatsApp.';
	}
	if ((int)$loc['enable_bot'] === 0) {
		return 'El bot de esta ubicación está desactivado. Actívalo en la pestaña Bot para poder enviar.';
	}
	return '';
}

/** Horario de hoy: ['open' => '09:00', 'close' => '17:00'] o null si hoy está cerrado. */
function recordatorioHorarioHoy($loc) {
	$dias = [1 => 'lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado', 'domingo'];
	$json = json_decode((string)($loc['schedule'] ?? ''), true);
	return $json[$dias[(int)date('N')]] ?? null;
}

/** Teléfonos con paquetes J&T en "Mensaje Enviado" en la ubicación. */
function recordatorioTelefonos($db, $idLocation) {
	$rows = plpQuery($db,
		"SELECT cc.phone, MAX(cc.contact_name) AS contact_name, COUNT(DISTINCT p.id_package) AS guias
		FROM package p
		INNER JOIN cat_contact cc ON cc.id_contact = p.id_contact
		WHERE p.id_location = ? AND p.id_status = 2 AND p.id_cat_parcel = 1
		GROUP BY cc.phone",
		'i', [(int)$idLocation]
	);
	return array_values(array_filter($rows, function ($r) {
		return preg_match('/^\d{10}$/', (string)$r['phone']);
	}));
}

/** Teléfonos (10 dígitos) que aparecen en la respuesta de Meta. */
function recordatorioTelefonosJson($rawJson) {
	preg_match_all('/(?=521(\d{10}))/', (string)$rawJson, $m);
	return array_unique($m[1]);
}

/** Último mensaje de plantilla de las últimas 24 horas por teléfono: [phone => datelog]. */
function recordatorioPlantillas($db) {
	$rows = plpQuery($db,
		"SELECT datelog, raw_json FROM waba_callbacks
		WHERE source = 'template' AND datelog > ? ORDER BY id_log",
		's', [date('Y-m-d H:i:s', time() - 86400)]
	);
	$map = [];
	foreach ($rows as $r) {
		foreach (recordatorioTelefonosJson($r['raw_json']) as $phone) {
			$map[$phone] = $r['datelog'];
		}
	}
	return $map;
}

/**
 * Teléfonos que le escribieron al número de la ubicación en las últimas 24 horas: [phone => true].
 * WhatsApp solo deja mandarles este mensaje a ellos; a los demás lo rechaza (Re-engagement message).
 * Se usan 5 minutos menos para que la ventana no se cierre a medio envío.
 */
function recordatorioVentana($db, $loc) {
	$rows = plpQuery($db,
		"SELECT sender_phone, raw_json FROM waba_callbacks WHERE source = 'callback_user' AND datelog > ?",
		's', [date('Y-m-d H:i:s', time() - 86400 + 300)]
	);
	$map = [];
	foreach ($rows as $r) {
		$json = json_decode((string)$r['raw_json'], true);
		$numero = $json['entry'][0]['changes'][0]['value']['metadata']['phone_number_id'] ?? '';
		if ((string)$numero === (string)$loc['phone_number_id']) {
			$map[substr($r['sender_phone'], -10)] = true;
		}
	}
	return $map;
}

/** Motivo del rechazo de Meta. 131047: el cliente no ha escrito en 24 horas y solo se le puede mandar plantilla. */
function recordatorioError($error) {
	$message = (string)($error['message'] ?? '');
	if ((int)($error['code'] ?? 0) === 131047 || stripos($message, 'Re-engagement') !== false) {
		return 'WhatsApp lo rechazó: el cliente no había escrito en las últimas 24 horas.';
	}
	return $message;
}

/** Recordatorios de las últimas 24 horas en la ubicación (automáticos y manuales), el más reciente primero. */
function recordatorioEnviados($db, $loc) {
	$rows = plpQuery($db,
		"SELECT w.datelog, w.message_id, w.raw_json, w.sent_by,
			COALESCE(NULLIF(TRIM(u.full_name), ''), u.user) AS user
		FROM waba_callbacks w
		LEFT JOIN users u ON u.id = w.sent_by
		WHERE w.source = 'bot' AND w.datelog > ? AND w.message_text LIKE ?
		ORDER BY w.id_log DESC",
		'ss', [date('Y-m-d H:i:s', time() - 86400), '%'.recordatorioTitulo($loc).'%']
	);
	if (!$rows) {
		return [];
	}

	// Estatus que reporta Meta después del envío (webhook-whatsapp.php)
	$ids   = array_column($rows, 'message_id');
	$marks = implode(',', array_fill(0, count($ids), '?'));
	$orden = ['sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 4];
	$meta  = [];
	foreach (plpQuery($db, "SELECT message_id, status_name, raw_json FROM waba_status WHERE message_id IN ($marks)",
		str_repeat('s', count($ids)), $ids) as $s) {
		$actual = $meta[$s['message_id']]['status'] ?? '';
		if (($orden[$s['status_name']] ?? 0) <= ($orden[$actual] ?? 0)) {
			continue;
		}
		$json  = json_decode((string)$s['raw_json'], true);
		$error = $json['entry'][0]['changes'][0]['value']['statuses'][0]['errors'][0] ?? [];
		$meta[$s['message_id']] = [
			'status' => $s['status_name'],
			'error'  => recordatorioError($error),
		];
	}

	$out = [];
	foreach ($rows as $r) {
		$out[] = [
			'phone'   => recordatorioTelefonosJson($r['raw_json'])[0] ?? '',
			'datelog' => $r['datelog'],
			'user'    => (int)$r['sent_by'] === RECORDATORIO_USER_BOT ? 'Automático' : (string)$r['user'],
			'status'  => $meta[$r['message_id']]['status'] ?? 'accepted',
			'error'   => $meta[$r['message_id']]['error'] ?? '',
		];
	}
	return $out;
}

/**
 * Teléfonos a los que toca enviar: el cliente escribió en las últimas 24 horas, se le mandó plantilla
 * en ese mismo lapso y no tiene un recordatorio posterior a esa plantilla. Un recordatorio que Meta
 * reportó como fallido no cuenta.
 */
function recordatorioPendientes($db, $loc, $enviados = null) {
	$plantillas = recordatorioPlantillas($db);
	$ventana    = recordatorioVentana($db, $loc);
	$ultimo = [];
	foreach ($enviados ?? recordatorioEnviados($db, $loc) as $e) {
		if ($e['status'] !== 'failed' && !isset($ultimo[$e['phone']])) {
			$ultimo[$e['phone']] = $e['datelog'];
		}
	}
	return array_values(array_filter(recordatorioTelefonos($db, $loc['id_location']), function ($t) use ($plantillas, $ventana, $ultimo) {
		$plantilla = $plantillas[$t['phone']] ?? null;
		return $plantilla !== null && isset($ventana[$t['phone']])
			&& (!isset($ultimo[$t['phone']]) || $ultimo[$t['phone']] < $plantilla);
	}));
}

function recordatorioTitulo($loc) {
	return 'Recordatorio J&T Express - '.$loc['location_desc'];
}

function recordatorioTexto($db, $loc, $phone) {
	$guias = plpQuery($db,
		"SELECT p.tracking, cp.parcel
		FROM package p
		INNER JOIN cat_contact cc ON cc.id_contact = p.id_contact
		INNER JOIN cat_parcel cp ON cp.id_cat_parcel = p.id_cat_parcel
		WHERE cc.phone = ? AND p.id_cat_parcel = 1 AND p.id_status NOT IN (3,4,8) AND p.id_location = ?",
		'si', [$phone, (int)$loc['id_location']]
	);
	$txtGuias = "📄 Datos de tu pedido\nTotal: ".count($guias)."\n";
	foreach ($guias as $g) {
		$txtGuias .= "- ".$g['parcel']."-".$g['tracking']."\n";
	}

	$horaCierre = recordatorioHorarioHoy($loc)['close'] ?? '';
	$tomorrow   = date('d/m/Y', strtotime('+1 days'));

	$texto  = "📦 *".recordatorioTitulo($loc)."*\n\n";
	$texto .= "Hola 👋\n\n";
	$texto .= "Te recordamos que tu paquete estará disponible *únicamente el día de hoy*".($horaCierre !== "" ? " hasta las *".$horaCierre." hrs*" : "").".\n\n";
	$texto .= "⚠️ Si no puedes recogerlo dentro del horario establecido, tu paquete será *devuelto al remitente* el día de mañana *".$tomorrow."*.\n\n";
	$texto .= "Si no te es posible pasar hoy, puedes *autorizar a Paquetería Los Pinos para recibir tu paquete en tu nombre*. De esta forma evitaremos su devolución al remitente y, una vez recibido, te notificaremos la nueva fecha y horario en que estará disponible para su recolección.\n\n";
	$texto .= "¿Deseas autorizar a Paquetería Los Pinos para recibir tu paquete?\n\n";
	$texto .= $txtGuias."\n\n";
	return $texto;
}

/** Llamada a la API de Meta. Devuelve la respuesta en texto. */
function recordatorioMeta($loc, $payload) {
	$ch = curl_init('https://graph.facebook.com/v23.0/'.$loc['phone_number_id'].'/messages');
	curl_setopt_array($ch, [
		CURLOPT_HTTPHEADER     => ['Authorization: Bearer '.$loc['token'], 'Content-Type: application/json'],
		CURLOPT_POST           => true,
		CURLOPT_POSTFIELDS     => json_encode($payload),
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_TIMEOUT        => 30,
	]);
	$response = curl_exec($ch);
	curl_close($ch);
	return (string)$response;
}

/**
 * Envía el recordatorio a un teléfono. Vuelve a revisar que le toque justo antes de enviar, con un
 * candado por teléfono, para que el cron y el envío manual no le manden el mismo mensaje dos veces.
 * Devuelve ['result' => 'enviado' | 'omitido' | 'error', 'message' => '...'].
 */
function recordatorioEnviar($db, $loc, $phone, $idUser, $enviar = 'recordatorioMeta') {
	$impedimento = recordatorioImpedimento($loc);
	if ($impedimento !== '') {
		return ['result' => 'error', 'message' => $impedimento];
	}

	$lock = 'plp_recordatorio_'.(int)$loc['id_location'].'_'.$phone;
	if ((int)plpQuery($db, 'SELECT GET_LOCK(?, 5) AS ok', 's', [$lock])[0]['ok'] !== 1) {
		return ['result' => 'omitido', 'message' => 'Otro envío está procesando este número.'];
	}
	try {
		$db->getConnection()->commit(); // cierra la lectura anterior para ver los datos actuales
		$telefonos = array_column(recordatorioPendientes($db, $loc), 'phone');
		if (!in_array($phone, array_map('strval', $telefonos), true)) {
			return ['result' => 'omitido', 'message' => 'Ya no le toca: cambió el estatus o ya recibió el recordatorio.'];
		}

		$texto    = recordatorioTexto($db, $loc, $phone);
		$boton    = ['id' => 'autorizar_paquete', 'title' => '✅ Sí, autorizo'];
		$response = $enviar($loc, [
			'messaging_product' => 'whatsapp',
			'to'                => '521'.$phone,
			'type'              => 'interactive',
			'interactive'       => [
				'type'   => 'button',
				'body'   => ['text' => $texto],
				'action' => ['buttons' => [['type' => 'reply', 'reply' => $boton]]],
			],
		]);
		$json      = json_decode($response, true);
		$messageId = $json['messages'][0]['id'] ?? '';
		if ($messageId === '') {
			return ['result' => 'error', 'message' => $json['error']['message'] ?? 'WhatsApp no respondió. Revisa el chat antes de reintentar.'];
		}

		$now = date('Y-m-d H:i:s');
		try {
			plpExecute($db,
				"INSERT INTO waba_callbacks
					(datelog, sender_phone, message_id, message_text, raw_json, is_read, read_at, read_by, source, sent_by)
				VALUES (?, ?, ?, ?, ?, 1, ?, ?, 'bot', ?)",
				'ssssssii', [$now, $loc['phone_waba'], $messageId, $texto.' | '.$boton['title'], $response, $now, (int)$idUser, (int)$idUser]
			);
		} catch (Exception $e) {
			error_log('recordatorio: enviado sin guardar '.$messageId.': '.$e->getMessage());
			return ['result' => 'enviado', 'message' => 'Se envió, pero no se guardó en el chat.'];
		}
		return ['result' => 'enviado', 'message' => ''];
	} finally {
		plpQuery($db, 'SELECT RELEASE_LOCK(?) AS ok', 's', [$lock]);
	}
}
