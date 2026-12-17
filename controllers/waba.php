<?php
session_start();
#error_reporting(E_ALL);
#ini_set('display_errors', '1');
// Cambia el límite de ejecución a 600 segundos (10 minutos)
ini_set('max_execution_time', 800);
set_time_limit(800);
ini_set('memory_limit', '512M');

define( '_VALID_MOS', 1 );

require_once('../includes/configuration.php');
require_once('../includes/DBW.php');
$db = new DB(HOST,USERNAME,PASSWD,DBNAME,PORT,SOCKET);

header('Content-Type: application/json; charset=utf-8');

// Todas las acciones requieren sesión vigente (token, usuario activo y dispositivo autorizado)
require_once('../includes/auth.php');
require_once('../includes/bot.php');
plpRequireApiRole($db, [PLP_ROLE_ADMIN, PLP_ROLE_CEDIS, PLP_ROLE_ROUTE]);

function uploadMediaMeta($phoneNumberId, $tokenWaba, $fullFilePath){
    $url = "https://graph.facebook.com/v23.0/".$phoneNumberId."/media";
    $mimeType = mime_content_type($fullFilePath);
	$cFile = new CURLFile(
		$fullFilePath,
		$mimeType,
		basename($fullFilePath)
	);

    $postFields = [
        'messaging_product' => 'whatsapp',
        'file' => $cFile
    ];
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            "Authorization: Bearer $tokenWaba"
        ],
        CURLOPT_POSTFIELDS => $postFields
    ]);
    $response = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);
    if ($error) {
        return [
            'success' => false,
            'message' => $error
        ];
    }
    return json_decode($response, true);
}

function sendImageMeta(
    $phoneNumberId,
    $tokenWaba,
    $toPhone,
    $mediaId
){
    $url = "https://graph.facebook.com/v23.0/".$phoneNumberId."/messages";
    $payload = [
        "messaging_product" => "whatsapp",
        "to" => $toPhone,
        "type" => "image",
        "image" => [
            "id" => $mediaId
        ]
    ];
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer $tokenWaba",
        "Content-Type: application/json"
    ]);
    curl_setopt(
        $ch,
        CURLOPT_POSTFIELDS,
        json_encode($payload)
    );
    $response = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);
    if ($error) {
        return [
            'success' => false,
            'message' => $error
        ];
    }
    return json_decode($response, true);
}

switch ($_POST['option'] ?? '') {
	case 'sendTemplate':
		$result   = [];
		$success  = 'false';
		$dataJson = [];
		$message  = 'Error al enviar el mensaje';

		$id_location   = $_POST['id_location'];
		$id_estatus    = $_POST['mBEstatus'];
		$mbIdCatParcel = $_POST['mbIdCatParcel'];
		$nameTemplate = $_POST['nameTemplate'];
		$camposPlantilla = json_decode($_POST['campos_plantilla'] ?? "{}", true);
		$locationLnk = $_POST['location_lnk'];
		$txtTemplate   = $_POST['txtTemplate'];
		$tokenWaba     = $_POST['tokenWaba'];
		$wabaPhone     = $_POST['phoneWaba'];
		$phoneNumberId = $_POST['phoneNumberId'];

		$idParceIn = ($mbIdCatParcel==99) ? '1,2,3': $mbIdCatParcel;
		$number    = $_POST['number']; // Solo un número
		$n_user_id = $_SESSION["uId"];

		$sql ="SELECT 
			cc.phone,
			cc.id_contact_type,
			GROUP_CONCAT(p.id_package) AS ids,
			GROUP_CONCAT('(',p.folio,')-',p.tracking,'' SEPARATOR '\n') AS folioGuias 
			FROM package p 
			INNER JOIN cat_contact cc ON cc.id_contact=p.id_contact 
			WHERE 
			p.id_location IN (".$id_location.") 
			AND p.id_status IN (".$id_estatus.") 
			AND cc.phone IN(".$number.") 
			AND p.id_cat_parcel IN(".$idParceIn.") 
			AND p.is_verified IN(1) 
			GROUP BY cc.phone
		";
		$rst = $db->select($sql);

		if(count($rst)>0){
			$ids             = $rst[0] ? $rst[0]['ids'] : 0;
			$id_contact_type = $rst[0] ? $rst[0]['id_contact_type'] : 0;
			$folioGuias      = $rst[0] ? $rst[0]['folioGuias'] : 0;

			$sqlGetName="SELECT c.contact_name 
			FROM cat_contact c 
				WHERE 
				c.id_location IN ($id_location) 
				AND c.phone IN('$number') 
				AND c.id_contact_status IN(1)
				ORDER BY c.c_date DESC LIMIT 2";
			$contacts       = $db->select($sqlGetName);
			$customNameUser = $number;
			if(count($contacts)==1){
				$customNameUser = $contacts[0]['contact_name'];
			}

			$idsArray       = explode(',', $ids);
			$totalRegistros = count($idsArray);
			$tguias         = "Total:".$totalRegistros." (Folio)-Guía: ".$folioGuias;

			// ==========================================
			// VALIDAR SI LA PLANTILLA USA address_db
			// ==========================================
			$addressDB = "";
			$useAddressDB = in_array("address_db", $camposPlantilla);
			if($useAddressDB){
				$sqlAddress = "SELECT address 
				FROM package 
				WHERE id_package IN ($ids) 
				AND address IS NOT NULL 
				AND TRIM(address) <> '' 
				ORDER BY CHAR_LENGTH(address) DESC 
				LIMIT 1";
				$rstAddress = $db->select($sqlAddress);
				if(count($rstAddress) > 0){
					$addressDB = trim($rstAddress[0]['address']);
				}
				// si la plantilla requiere address_db y no existe
				// NO enviar mensaje
				if(empty($addressDB)){
					echo json_encode([
						'success' => 'false',
						'message' => 'No se encontró domicilio válido, mensaje no enviado'
					]);
					exit;
				}
			}
			//----------------------------------

			$fullTemplate = str_replace("usuario_db", $customNameUser, $txtTemplate);
			$fullTemplate = str_replace("location_db", $locationLnk, $fullTemplate);
			$fullTemplate = str_replace("folios_db", $tguias, $fullTemplate);
			$fullTemplate = str_replace("address_db", $addressDB, $fullTemplate);

			// valores de BD
			$bdValues = [
				"usuario_db"  => $customNameUser,
				// "location_db" => $locationLnk,
				"folios_db"   => $tguias,
				"address_db" => $addressDB
			];

			$componentParams = [];
			// recorrer exactamente los placeholders tal como vienen
			foreach ($camposPlantilla as $num => $valorCampo) {
				// si es un placeholder marcado como valor de BD
				if (substr($valorCampo, -3) === "_db") {

					// si existe en el arreglo, se reemplaza
					$realValue = $bdValues[$valorCampo] ?? "";
					$componentParams[] = [
						"type" => "text",
						"text" => $realValue
					];
				} else {
					// si no es de BD, se usa el valor ingresado por el usuario
					$componentParams[] = [
						"type" => "text",
						"text" => $valorCampo
					];
				}
			}

			$data = [
				"messaging_product" => "whatsapp",
				"to" => "521".$number,
				"type" => "template",
				"template" => [
					"name" => $nameTemplate,
					"language" => ["code" => "es"],
					"components" => [
						[
							"type" => "body",
							"parameters" => $componentParams
						]
					]
				]
			];
	
			$url = "https://graph.facebook.com/v23.0/".$phoneNumberId."/messages";
			#var_dump($url);
			$ch = curl_init($url);
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($ch, CURLOPT_POST, true);
			curl_setopt($ch, CURLOPT_HTTPHEADER, [
				"Authorization: Bearer $tokenWaba",
				"Content-Type: application/json"
			]);
			curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));

			// Ejecutar petición
			$response = curl_exec($ch);
			$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_close($ch);

			// JSON de respuesta
			$fullLog    = json_encode(json_decode($response, true), JSON_UNESCAPED_UNICODE);
			$decoded    = json_decode($response, true);
			$message_id = $decoded['messages'][0]['id'] ?? 0; // devuelve null si no existe

			$newStatusPackage = 1;
			if ($httpCode >= 200 && $httpCode < 300) {
				//var_dump('Okas');
				$success  = 'true';
				$message  = "Mensaje enviado a $number";
				$newStatusPackage = ($id_estatus == 5 ? 5 : 2);

				//restart bot buttons
				$sql = "DELETE FROM waba_user_buttons WHERE phone = '521".$number."'";
            	$db->sqlPure($sql, false);
			} else {
				//var_dump('false');
				$success  = 'false';
				$message  = 'Error al enviar el mensaje';
				$newStatusPackage = 6;
			}

			$listIds = explode(",", $ids);
			$nDate   = date('Y-m-d H:i:s');
			foreach ($listIds as $id_package) {
			//var_dump('id_package',$id_package);
				$sqlSaveNotification = "INSERT INTO notification 
				(id_location,n_date,n_user_id,message,id_contact_type,sid,id_package,message_id) 
				VALUES 
				($id_location,'$nDate',$n_user_id,'$fullTemplate',$id_contact_type,'$fullLog',$id_package,'$message_id')";
				$db->sqlPure($sqlSaveNotification, false);

				$sqlLogger = "INSERT INTO logger 
				(datelog, id_package, id_user, new_id_status, old_id_status, desc_mov) 
				VALUES 
				('$nDate', $id_package, $n_user_id, $newStatusPackage, $id_estatus, 'Envío de Mensaje Meta, ".$message_id."')";
				$db->sqlPure($sqlLogger, false);

				$sqlUpdatePackage = "UPDATE package SET 
				n_date = '$nDate', n_user_id = '$n_user_id', id_status=$newStatusPackage 
				WHERE id_package IN ($id_package)";
				$db->sqlPure($sqlUpdatePackage, false);

				$date    = date("Y-m-d H:i:s");
				$read_by = intval($_SESSION['uId']);
				$sent_by = intval($_SESSION['uId']);
				$sql = "INSERT INTO waba_callbacks (datelog, sender_phone, message_id, message_text, raw_json,is_read,read_at,read_by,source,id_location,sent_by) 
				VALUES ('$date', '$wabaPhone', '$message_id', '".addslashes($fullTemplate)."', '$response',1,'$date', $read_by, 'template',$id_location,$sent_by)";
				$inserted = $db->sqlPure($sql, false);
			}
		}else{
			$success  = 'false';
			$message  = "Número $number sin guías para procesar, mensaje no enviado";
		}
		echo json_encode(['success' => $success, 'message' => $message]);
	break;

	case 'getAllMessagesToRead':
		$id_location   = $_POST['id_location'];
		$phone     = $_POST['phone'] ?? '';
		$wabaPhone = $_POST['phoneWaba'];

		if (!$phone) {
			echo json_encode([]);
			exit;
		}

		/*$sql="SELECT 
			id_log,
			datelog,
			sender_phone,
			message_text,
			source,
			message_id,
			CASE 
				WHEN sender_phone = '".$wabaPhone."' THEN 'outgoing' 
				ELSE 'incoming' 
			END AS message_type,
			CASE
				WHEN source IN ('template', 'waba_response_to_user','bot')
				THEN (SELECT user FROM users WHERE id = sent_by LIMIT 1)
				ELSE ''
			END AS who_sent 
		FROM waba_callbacks 
		WHERE 
			(sender_phone = '".$wabaPhone."' AND raw_json LIKE '%".$phone."%') 
			OR (sender_phone = '".$phone."') 
		GROUP BY message_id 
		ORDER BY id_log DESC 
		LIMIT 50
		";*/
		$sql="SELECT 
	id_log,
	datelog,
	sender_phone,
	message_text,
	source,
	message_id,
	CASE 
		WHEN sender_phone = '".$wabaPhone."' THEN 'outgoing' 
		ELSE 'incoming' 
	END AS message_type,
	CASE
		WHEN source IN ('template', 'waba_response_to_user','bot')
		THEN (SELECT user FROM users WHERE id = sent_by LIMIT 1)
		ELSE ''
	END AS who_sent 
FROM waba_callbacks 
WHERE 
(
	sender_phone = '".$wabaPhone."'
	AND raw_json LIKE '%".$phone."%'
) 
OR 
(
	sender_phone = '".$phone."'
	AND
	JSON_UNQUOTE(
		JSON_EXTRACT(
			raw_json,
			'$.entry[0].changes[0].value.metadata.display_phone_number'
		) 
	) = '".$wabaPhone."' 
) 
GROUP BY message_id 
ORDER BY id_log DESC 
LIMIT 50
";
		$mensajes = $db->select($sql);

		echo json_encode($mensajes);
		break;

	case 'markAsRead':
		$tophone    = $_POST['tophone'] ?? '';

		if (!$tophone) {
			echo json_encode([]);
			exit;
		}
		// Marcar como leídos
		$sql = "UPDATE waba_callbacks 
		SET is_read = 1, 
			read_at = '" . date("Y-m-d H:i:s") . "', 
			read_by = " . intval($_SESSION['uId']) . " 
		WHERE sender_phone = '" .$tophone . "' AND is_read = 0";
		$rst = $db->sqlPure($sql, false);

		$sql  = "INSERT INTO waba_user_buttons (phone, button_id, datelog, bot_active) 
        		VALUES ('$tophone', 'btn_horario', '$date', 0)";
    	$db->sqlPure($sql, false);
		echo json_encode(['success' => true, 'data' => $rst]);
	break;
		
	case 'sendMessage':
		$id_location   = $_POST['id_location'];
		$tophone    = $_POST['tophone'] ?? '';
		$msj        = $_POST['msj'] ?? '';
		$tokenWaba  = $_POST['tokenWaba'];
		$wabaPhone  = $_POST['phoneWaba'];
		$phoneNumberId = $_POST['phoneNumberId'];

		if (empty($tophone) || empty($msj)) {
			echo json_encode(['success' => false, 'message' => 'Faltan datos.']);
			exit;
		}

		$url = "https://graph.facebook.com/v23.0/".$phoneNumberId."/messages";

		$payload = [
			"messaging_product" => "whatsapp",
			"to" => $tophone,
			"type" => "text",
			"text" => [
				"body" => $msj
			]
		];

		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_HTTPHEADER, [
			"Authorization: Bearer $tokenWaba",
			"Content-Type: application/json"
		]);
		curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));

		$response = curl_exec($ch);
		$error = curl_error($ch);
		curl_close($ch);

		if ($error) {
			echo json_encode(['success' => false, 'message' => "cURL Error: $error"]);
			exit;
		}

		$decoded = json_decode($response, true);

		if (isset($decoded['messages'][0]['id'])) {
			$message_id = $decoded['messages'][0]['id']; // ID que regresa la API
			$date    = date("Y-m-d H:i:s");
			$read_by = intval($_SESSION['uId']);
			$sent_by = intval($_SESSION['uId']);
			$sql = "INSERT INTO waba_callbacks (datelog, sender_phone, message_id, message_text, raw_json,is_read,read_at,read_by,source,id_location,sent_by) 
            VALUES ('$date', '$wabaPhone', '$message_id', '".addslashes($msj)."', '$response',1,'$date', $read_by,'waba_response_to_user',$id_location,$sent_by)";
			$inserted = $db->sqlPure($sql, false);

			if ($inserted) {
				botAtendido($db, $tophone, $id_location);
				$sql  = "INSERT INTO waba_user_buttons (phone, button_id, datelog, bot_active) 
        		VALUES ('$tophone', 'btn_horario', '$date', 0)";
    			$db->sqlPure($sql, false);
				echo json_encode(['success' => true, 'data' => $decoded]);
			} else {
				echo json_encode(['success' => false, 'message' => 'Error al guardar en DB']);
			}
		} else {
			echo json_encode(['success' => false, 'message' => 'Error al enviar mensaje', 'response' => $decoded]);
		}

	break;

	case 'uploadImage':
		if (!isset($_FILES['image'])) {
			echo json_encode([
				'success' => false,
				'message' => 'No se recibió imagen'
			]);
			exit;
		}
		$uploadDir = '../uploads/waba/images/';
		if (!is_dir($uploadDir)) {
			mkdir($uploadDir, 0777, true);
		}
		$extension = pathinfo(
			$_FILES['image']['name'],
			PATHINFO_EXTENSION
		);
		$fileName = uniqid('img_') . '.' . $extension;
		$targetFile = $uploadDir . $fileName;
		if (move_uploaded_file(
			$_FILES['image']['tmp_name'],
			$targetFile
		)) {
			echo json_encode([
				'success' => true,
				'file' => 'uploads/waba/images/' . $fileName
			]);
		} else {
			echo json_encode([
				'success' => false,
				'message' => 'No se pudo guardar'
			]);
		}
	break;

	case 'uploadImageMeta':
		$phoneNumberId = $_POST['phoneNumberId'];
		$tokenWaba     = $_POST['tokenWaba'];
		$file          = $_POST['file'];
		$fullFilePath = '../'.$file;
		$response = uploadMediaMeta(
			$phoneNumberId,
			$tokenWaba,
			$fullFilePath
		);
		echo json_encode($response);
		exit;
	break;

	case 'sendImageMeta':
		$phoneNumberId = $_POST['phoneNumberId'];
		$tokenWaba     = $_POST['tokenWaba'];
		$toPhone       = $_POST['toPhone'];
		$mediaId       = $_POST['mediaId'];
		$response = sendImageMeta(
			$phoneNumberId,
			$tokenWaba,
			$toPhone,
			$mediaId
		);
		echo json_encode($response);
		exit;
	break;

	case 'saveImageMessage':
		$id_location = intval($_POST['id_location']);
		$messageId   = $_POST['messageId'];
		$imagePath   = $_POST['imagePath'];
		$wabaPhone   = $_POST['phoneWaba'];
		$date    = date("Y-m-d H:i:s");
		$read_by = intval($_SESSION['uId']);
		$sent_by = intval($_SESSION['uId']);
		$sendResponse = json_decode(
			$_POST['sendResponse'],
			true
		);

		$rawJson = json_encode([
			'image_url' => $imagePath,
			'messaging_product' => $sendResponse['messaging_product'] ?? '',
			'contacts' => $sendResponse['contacts'] ?? [],
			'messages' => $sendResponse['messages'] ?? []
		]);
		$messageText = "[IMAGE SAVED] ".$imagePath;

		$sql = "INSERT INTO waba_callbacks ( datelog, sender_phone, message_id, message_text, raw_json, is_read, read_at, read_by, source, id_location, sent_by ) 
			VALUES 
			( '$date', '$wabaPhone', '$messageId',  '".addslashes($messageText)."', '".addslashes($rawJson)."', 1, '$date', $read_by, 'waba_response_to_user', $id_location, $sent_by )";
		$ok = $db->sqlPure($sql,false);
		if ($ok) {
			botAtendido($db, $sendResponse['contacts'][0]['wa_id'] ?? '', $id_location);
		}
		echo json_encode([
			'success' => $ok
		]);
		exit;
	break;

	case 'saveTempMeta':
		$result   = [];
		$success  = 'false';
		$dataJson = [];
		$message  = 'Error al guardar la plantilla';

		$name     = $_POST['mAdtName'];
		$id_cat_parcel = $_POST['mAdtParcel'];
		$template = $_POST['mAdtPlantilla'];
		try{

			$sql= "INSERT INTO cat_template (name, template, id_location, type_template, id_cat_parcel) 
				VALUES 
			('".$name."', '".$template."', 1, 2, ".$id_cat_parcel.")";
			$newId = $db->sqlPure($sql, false);
			$result = [
				'success'  => "true",
				'dataJson' => [$newId],
				'message'  => "Plantilla guardada"
			];
		}catch (Exception $e) {
			$result = [
				'success'  => $success,
				'dataJson' => $dataJson,
				'message'  => $message.": ".$e->getMessage()
			];
		}
		echo json_encode($result);

	break;

	case 'getTemplateMeta':
		$idTemplate     = $_POST['idTemplate'];
		$sql  = "SELECT template FROM cat_template WHERE 1 AND id_template = ".$idTemplate;
		$rstT = $db->select($sql);
		$template = $rstT[0]['template'];
		$result = [
				'success'  => "true",
				'dataJson' => $template,
				'message'  => ''
			];
		echo json_encode($result);
	break;

	case 'infoGuias':
		$phone10 = substr(preg_replace('/\D/', '', $_POST['tophone'] ?? ''), -10);

		if (!$phone10) {
			echo json_encode([]);
			exit;
		}
		// Quién y cuándo puso el estatus actual (logger): el último cambio real a ese estatus.
		// Si nunca cambió (paquete nuevo), el registro inicial. Se ignoran las ediciones sin cambio de estatus.
		$sql = "SELECT 
			p.id_package,
			p.id_status,
			p.id_location,
			cc.contact_name,
			cp.parcel,
			p.tracking,
			p.folio,
			p.marker,
			s.status_desc,
			l.location_desc,
			lg.datelog AS status_date,
			COALESCE(NULLIF(TRIM(u.full_name), ''), u.user) AS status_user,
			(lg.old_id_status <> lg.new_id_status) AS status_changed,
			wa.authorization_date AS preconfirm_date,
			wa.status AS preconfirm_status
		FROM
			package p 
			INNER JOIN cat_contact cc ON cc.id_contact = p.id_contact 
			INNER JOIN cat_parcel cp ON cp.id_cat_parcel = p.id_cat_parcel 
			INNER JOIN cat_status s ON s.id_status = p.id_status 
			INNER JOIN cat_location l ON l.id_location = p.id_location 
			LEFT JOIN logger lg ON lg.id_log = (
				SELECT COALESCE(
					MAX(CASE WHEN x.old_id_status <> x.new_id_status THEN x.id_log END),
					MIN(x.id_log)
				)
				FROM logger x
				WHERE x.id_package = p.id_package AND x.new_id_status = CAST(p.id_status AS CHAR)
			)
			LEFT JOIN users u ON u.id = lg.id_user
			-- Preconfirmación del cliente por WhatsApp (p_confirm.php): 1 = por atender, 2 = ya liberada ahí; una fila por paquete
			LEFT JOIN waba_package_authorization wa ON wa.id_package = p.id_package
		WHERE 
			cc.phone = ? 
			AND p.id_status NOT IN(3,4,8)";
		$rst   = plpQuery($db, $sql, 's', [$phone10]);
		$total = count($rst);
		// Mismas condiciones que Paquetes: Mensaje Enviado (2) o Contactado (7), de la ubicación de la sesión
		$ubicaciones = array_map('intval', explode(',', (string)($_SESSION['uLocation'] ?? '')));
		foreach ($rst as &$g) {
			$g['confirmable'] = in_array((int)$g['id_status'], [2, 7], true) && in_array((int)$g['id_location'], $ubicaciones, true);
		}
		unset($g);

		$jsonRst = ['success' => false, 'data' => []];
		if ($total >= 1) {
			$jsonRst = ['success' => true, 'data' => $rst];
		}
		echo json_encode($jsonRst);
	break;

	// Confirmar paquetes desde el chat. Mismas reglas que pullConfirm (packageController.php): todos o ninguno.
	case 'confirmPackagesChat':
		$phone10     = substr(preg_replace('/\D/', '', $_POST['tophone'] ?? ''), -10);
		$ids         = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($_POST['idsx'] ?? ''))))));
		$ubicaciones = array_map('intval', explode(',', (string)($_SESSION['uLocation'] ?? '')));
		if (strlen($phone10) !== 10 || !$ids) {
			echo json_encode(['success' => false, 'message' => 'Selecciona al menos una guía.']);
			exit;
		}

		$conn = $db->getConnection();
		mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT); // cualquier fallo deshace todo
		try {
			$conn->commit(); // cierra la lectura anterior para ver los datos actuales
			$conn->begin_transaction();
			$marks = implode(',', array_fill(0, count($ids), '?'));
			$rows  = plpQuery($db,
				"SELECT p.id_package, p.id_status, p.id_location, p.folio, p.note, cs.status_desc
				FROM package p
				INNER JOIN cat_contact cc ON cc.id_contact = p.id_contact
				INNER JOIN cat_status cs ON cs.id_status = p.id_status
				WHERE p.id_package IN ($marks) AND cc.phone = ?
				FOR UPDATE",
				str_repeat('i', count($ids)).'s', array_merge($ids, [$phone10])
			);

			$noDisponibles = '';
			foreach ($rows as $p) {
				if (!in_array((int)$p['id_location'], $ubicaciones, true)) {
					$noDisponibles .= 'Folio: '.$p['folio'].", es de otra ubicación\n";
				} elseif (!in_array((int)$p['id_status'], [2, 7], true)) {
					$noDisponibles .= 'Folio: '.$p['folio'].', Estatus: '.$p['status_desc']."\n";
				}
			}
			if ($noDisponibles !== '' || count($rows) !== count($ids)) {
				$conn->rollback();
				echo json_encode(['success' => false, 'message' => "No se confirmó ningún paquete, verifica su estatus:\n"
					.($noDisponibles ?: "Alguna guía ya no corresponde a este número.\n")
					."\nNota: solo se pueden confirmar paquetes con estatus Mensaje Enviado o Contactado."]);
				exit;
			}

			$now   = date('Y-m-d H:i:s');
			$nota  = 'Confirmó '.$_SESSION['uName'].' el día '.date('Y-m-d H:i');
			$desc  = 'Confirmación de Paquete desde Chat '.(count($ids) === 1 ? 'Individual' : 'Grupal');
			$idUser = (int)$_SESSION['uId'];
			foreach ($rows as $p) {
				plpQuery($db, 'INSERT INTO logger (datelog, id_package, id_user, new_id_status, old_id_status, desc_mov) VALUES (?, ?, ?, 5, ?, ?)',
					'siiis', [$now, (int)$p['id_package'], $idUser, (int)$p['id_status'], $desc]);
				plpQuery($db, 'UPDATE package SET id_status = 5, note = ? WHERE id_package = ?',
					'si', [((string)$p['note'] === '' ? '' : $p['note'].', ').$nota, (int)$p['id_package']]);
				// Si el cliente la había preconfirmado, sale de Paquetes Pre Confirmados (p_confirm.php)
				plpQuery($db, 'UPDATE waba_package_authorization SET status = 2 WHERE id_package = ? AND status = 1', 'i', [(int)$p['id_package']]);
			}
			$conn->commit();
			echo json_encode(['success' => true, 'message' => count($ids) === 1 ? '1 paquete confirmado' : count($ids).' paquetes confirmados']);
		} catch (Exception $e) {
			$conn->rollback();
			error_log('confirmPackagesChat: '.$e->getMessage());
			echo json_encode(['success' => false, 'message' => 'No se pudo confirmar, no se hizo ningún cambio.']);
		}
		exit;
	break;

	case 'phoneStats':
		// Historial de paquetes del número en todas las sucursales (igual que infoGuias)
		$phone10 = substr(preg_replace('/\D/', '', $_POST['tophone'] ?? ''), -10);
		if (strlen($phone10) !== 10) {
			echo json_encode(['success' => false, 'message' => 'Número no válido.']);
			exit;
		}

		try {
			// 3 = Entregado, 4 = Devuelto; lo demás sigue en proceso
			$sum = plpQuery($db,
				"SELECT
					COUNT(*) AS total,
					SUM(p.id_status = 3) AS delivered,
					SUM(p.id_status = 4) AS returned,
					SUM(p.id_status NOT IN (3,4)) AS active,
					SUM(p.id_status = 5 OR EXISTS (
						SELECT 1 FROM logger l WHERE l.id_package = p.id_package AND l.new_id_status = '5'
					)) AS confirmed,
					MIN(p.c_date) AS first_date,
					MAX(p.c_date) AS last_date,
					AVG(CASE WHEN p.id_status = 3 AND p.d_date >= p.c_date THEN TIMESTAMPDIFF(MINUTE, p.c_date, p.d_date) END) / 60 AS avg_hours,
					MIN(CASE WHEN p.id_status NOT IN (3,4) THEN p.c_date END) AS oldest_active
				FROM package p
				INNER JOIN cat_contact cc ON cc.id_contact = p.id_contact
				WHERE cc.phone = ?",
				's', [$phone10]
			)[0];

			if ((int)$sum['total'] === 0) {
				echo json_encode(['success' => true, 'data' => null]);
				exit;
			}

			$groupBy = function ($name, $join) use ($db, $phone10) {
				$rows = plpQuery($db,
					"SELECT $name AS name, COUNT(*) AS total
					FROM package p
					INNER JOIN cat_contact cc ON cc.id_contact = p.id_contact
					$join
					WHERE cc.phone = ?
					GROUP BY $name
					ORDER BY total DESC",
					's', [$phone10]
				);
				return array_map(function ($r) {
					return ['name' => (string)$r['name'], 'total' => (int)$r['total']];
				}, $rows);
			};
			$names = $groupBy('UPPER(TRIM(cc.contact_name))', '');

			// Última vez que un paquete pasó a Confirmado (5), aunque después haya cambiado de estatus
			$lastConfirmed = plpQuery($db,
				"SELECT MAX(l.datelog) AS date
				FROM package p
				INNER JOIN cat_contact cc ON cc.id_contact = p.id_contact
				INNER JOIN logger l ON l.id_package = p.id_package
				WHERE cc.phone = ? AND l.new_id_status = '5' AND l.old_id_status <> '5'",
				's', [$phone10]
			)[0]['date'];

			// Último paquete entregado (3) o devuelto (4): cuándo y quién lo registró
			$ultimo = function ($idStatus) use ($db, $phone10) {
				$rows = plpQuery($db,
					"SELECT p.d_date AS date, COALESCE(NULLIF(TRIM(u.full_name), ''), u.user) AS user
					FROM package p
					INNER JOIN cat_contact cc ON cc.id_contact = p.id_contact
					LEFT JOIN users u ON u.id = p.d_user_id
					WHERE cc.phone = ? AND p.id_status = ? AND p.d_date IS NOT NULL
					ORDER BY p.d_date DESC
					LIMIT 1",
					'si', [$phone10, $idStatus]
				);
				return $rows[0] ?? null;
			};

			$oldestDays = $sum['oldest_active'] === null ? null
				: (int)(new DateTime(substr($sum['oldest_active'], 0, 10)))->diff(new DateTime('today'))->days;

			echo json_encode(['success' => true, 'data' => [
				'total'              => (int)$sum['total'],
				'delivered'          => (int)$sum['delivered'],
				'returned'           => (int)$sum['returned'],
				'active'             => (int)$sum['active'],
				'confirmed'          => (int)$sum['confirmed'],
				'last_confirmed'     => $lastConfirmed,
				'first_date'         => $sum['first_date'],
				'last_date'          => $sum['last_date'],
				'last_delivery'      => $ultimo(3),
				'last_return'        => $ultimo(4),
				'avg_hours'          => $sum['avg_hours'] === null ? null : round((float)$sum['avg_hours'], 1),
				'oldest_active_days' => $oldestDays,
				'parcels'            => $groupBy('cp.parcel', 'INNER JOIN cat_parcel cp ON cp.id_cat_parcel = p.id_cat_parcel'),
				'locations'          => $groupBy('l.location_desc', 'INNER JOIN cat_location l ON l.id_location = p.id_location'),
				'names'              => array_slice($names, 0, 5),
				'names_total'        => count($names),
			]]);
		} catch (Exception $e) {
			error_log('phoneStats: '.$e->getMessage());
			echo json_encode(['success' => false, 'message' => 'No se pudo consultar el historial.']);
		}
		exit;
	break;

	case 'deleteTemplateWaba':
		$id_template     = $_POST['id_template'];
		$sql = "DELETE FROM cat_template WHERE id_template = $id_template";
		$db->sqlPure($sql, false);
		echo json_encode(['success' => true, 'data' => '']);
	break;
	
	case 'loadPhonesAuto':
		$id_location   = $_POST['id_location'];
		$mbIdCatParcel   = $_POST['mbIdCatParcel'];
		$idParceIn       = ($mbIdCatParcel==99) ? '1,2,3': $mbIdCatParcel;
		$id_estatus       = $_POST['mBEstatus'];
		$sql = "SELECT DISTINCT cc.phone 
			FROM package p 
			INNER JOIN cat_contact cc 
				ON cc.id_contact = p.id_contact 
			WHERE 
				p.id_location IN (".$id_location.") 
				AND p.id_status IN (".$id_estatus.") 
				AND p.id_cat_parcel IN (".$idParceIn.") 
				ORDER BY cc.phone ASC";
		$rst   = $db->select($sql);
		$total = count($rst);
		if ($total >= 1) {
			$jsonRst = ['success' => true, 'data' => $rst];
		}else{
			$jsonRst = ['success' => false, 'data' => []];
		}
		echo json_encode($jsonRst);
	break;

case 'releaseAuthorizedPackages':

    $packages = $_POST['packages'] ?? [];

    if (empty($packages) || !is_array($packages)) {
        echo json_encode([
            'success' => false,
            'message' => 'No se recibieron paquetes.'
        ]);
        exit;
    }

    $released = 0;

    foreach ($packages as $idPackage) {

        $idPackage = intval($idPackage);

        if ($idPackage <= 0) {
            continue;
        }

        $sql = "UPDATE waba_package_authorization
                SET status = 2
                WHERE id_package = $idPackage";

        $rst = $db->sqlPure($sql, false);

        $released++;
    }

    echo json_encode([
        'success' => true,
        'message' => "Se procesaron $released paquete(s).",
        'total' => $released
    ]);

break;

}