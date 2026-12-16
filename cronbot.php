<?php
// Cron diario: recordatorio de recolección J&T por WhatsApp.
// El mensaje y las reglas están en includes/recordatorio.php (los comparte Admin > Recordatorios).

// Solo lo ejecuta el cron del servidor. Abierto desde el navegador no envía nada.
if (isset($_SERVER['REQUEST_METHOD'])) {
	http_response_code(403);
	die('Acceso denegado');
}

define( '_VALID_MOS', 1 );

require_once(__DIR__.'/includes/configuration.php');
require_once(__DIR__.'/includes/DBW.php');
require_once(__DIR__.'/includes/auth.php');
require_once(__DIR__.'/includes/recordatorio.php');
date_default_timezone_set('America/Mexico_City');

$db = new DB(HOST,USERNAME,PASSWD,DBNAME,PORT,SOCKET);

foreach (RECORDATORIO_AUTO_LOCS as $idLocation) {
	$total = ['enviado' => 0, 'omitido' => 0, 'error' => 0];
	try {
		$loc = recordatorioUbicacion($db, $idLocation);
		if (!$loc) {
			continue;
		}
		$impedimento = recordatorioImpedimento($loc);
		if ($impedimento !== '') {
			echo $loc['location_desc'].': '.$impedimento."\n";
			continue;
		}
		foreach (recordatorioPendientes($db, $loc) as $t) {
			try {
				$r = recordatorioEnviar($db, $loc, $t['phone'], RECORDATORIO_USER_BOT);
				$total[$r['result']]++;
			} catch (Exception $e) {
				$total['error']++;
				error_log('cronbot: '.$e->getMessage());
			}
			usleep(700000); // 0.7 segundos entre mensajes
		}
		// Se ve en el panel del hosting, en "Ver resultado"
		echo date('Y-m-d H:i:s').' '.$loc['location_desc'].': '.$total['enviado'].' enviados, '
			.$total['omitido'].' omitidos, '.$total['error']." con error\n";
	} catch (Exception $e) {
		error_log('cronbot: ubicación '.$idLocation.': '.$e->getMessage());
	}
}
