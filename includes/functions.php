<?php
function getCatLocationById($id_location){
	global $db;
	$sqlCatLocation = "SELECT * FROM cat_location WHERE id_location = $id_location";
	$records        = $db->select($sqlCatLocation);
	return $records;
}

function getSelectCatLocationAll(){
	global $db;
	$sqlCatLocation = "SELECT id_location,location_desc FROM cat_location ORDER BY id_location ASC";
	$records        = $db->select($sqlCatLocation);
	return $records;
}

/**
 * Function to write messages to a log file
 * @param string $message The message to write in the log
 * @param string $nameFile The name of the log file (without extension)
 */
function writeLog($message, $nameDir='logs',$nameFile = 'log') {
    $logFile = __DIR__ . '/../' . $nameDir . '/' . $nameFile . '.txt';

    // Asegurar que la carpeta logs existe
    $logDir = dirname($logFile);
    if (!is_dir($logDir)) {
        mkdir($logDir, 0777, true);
    }

    if (is_array($message) || is_object($message)) {
        $message = json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    file_put_contents(
        $logFile,
        '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL,
        FILE_APPEND
    );
}

/**
 * Function to send a JSON response and terminate the script
 * @param array $data The data to send in the response
 */
function jsonResponse($data=[]) {
	header('Content-Type: application/json');
	echo json_encode($data);
	die();
}

/**
 * Filtros del reporte Lecturas PRE-QR (pre_qr.php) y de su descarga de guías (packageController.php, createcbpreqr).
 * Siempre limita a la ubicación destino de la sesión. Por defecto, las lecturas del día de hoy.
 */
function preQrFiltros($post, $cnx, $sessionLocation){
	$esFecha = function ($f) { return is_string($f) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f); };
	$f = [];
	$f['fIni']   = $esFecha($post['pqFIni'] ?? null) ? $post['pqFIni'] : date('Y-m-d');
	$f['fFin']   = $esFecha($post['pqFFin'] ?? null) ? $post['pqFFin'] : $f['fIni'];
	if ($f['fFin'] < $f['fIni']) { $f['fFin'] = $f['fIni']; }
	$f['parcel'] = (int)($post['pqParcel'] ?? 99);
	$f['user']   = (int)($post['pqUser'] ?? 99);
	$f['guia']   = strtoupper(preg_replace('/\s+/', '', $post['pqGuia'] ?? ''));
	// Ubicación(es) de la sesión, solo números
	$f['locations'] = implode(',', array_filter(array_map('intval', explode(',', (string)$sessionLocation))));
	if ($f['locations'] === '') { $f['locations'] = '0'; }

	$where = " AND q.id_location_dest IN (".$f['locations'].")";
	if ($f['guia'] !== '') {
		// Buscar una guía ignora las fechas
		$where .= " AND q.qr_code = '".$cnx->real_escape_string($f['guia'])."'";
	} else {
		$where .= " AND q.scan_date BETWEEN '".$f['fIni']." 00:00:00' AND '".$f['fFin']." 23:59:59'";
	}
	if (in_array($f['parcel'], [1, 2, 3], true)) { $where .= " AND q.id_cat_parcel = ".$f['parcel']; }
	if ($f['user'] !== 99)                       { $where .= " AND q.id_user = ".$f['user']; }
	$f['where'] = $where;
	return $f;
}
