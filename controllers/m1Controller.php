<?php
session_start();
//error_reporting(E_ALL);
//ini_set('display_errors', '1');

define( '_VALID_MOS', 1 );

require_once('../includes/configuration.php');
require_once('../includes/DB.php');
require_once('../includes/functions.php');
$db = new DB(HOST,USERNAME,PASSWD,DBNAME,PORT,SOCKET);

header('Content-Type: application/json; charset=utf-8');

$id_location = $_SESSION['uLocation'];
$option      = $_POST["option"] ?? "";

switch($option){

    case "getColonia":
        $cp = $_POST["cp"];
        $sql = "SELECT 
            id_postal_code,
            neighborhood
        FROM cat_postal_code 
        WHERE cp='$cp' 
        AND id_location IN($id_location) 
        ORDER BY neighborhood
        ";
        echo json_encode($db->select($sql));
    break;

    case "getRepartidores":
        // m1 pide solo activos (para asignar); m2 los sigue viendo todos
        $soloActivos = !empty($_POST['activos']) ? " AND status = 1" : "";
        $sql = "SELECT
            id,
            full_name
        FROM users
        WHERE id_location_default IN($id_location)
        AND id_role = 3
        $soloActivos
        ORDER BY full_name
        ";
        echo json_encode($db->select($sql));
    break;

    // Asignación manual, paso 1: revisar las guías sin asignar nada
    case 'revisarGuiasAsignacion':
        $guias = preg_split('/[\s,;]+/', strtoupper(trim($_POST['guias'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        if (empty($guias)) {
            echo json_encode(['success' => false, 'message' => 'Ingresa al menos una guía.']);
            exit;
        }
        if (count($guias) > 300) {
            echo json_encode(['success' => false, 'message' => 'Máximo 300 guías por asignación.']);
            exit;
        }

        $cnx   = $db->getConnection();
        $lista = implode("','", array_map([$cnx, 'real_escape_string'], array_unique($guias)));
        $rows  = consultarPaquetesAsignacion("p.tracking IN ('$lista')");
        $porGuia = [];
        foreach ($rows as $r) {
            $porGuia[strtoupper($r['tracking'])] = $r;
        }

        $resultado = [];
        $vistas    = [];
        foreach ($guias as $g) {
            if (isset($vistas[$g])) {
                $resultado[] = ['tracking' => $g, 'ok' => false, 'motivo' => 'Repetida en la lista'];
                continue;
            }
            $vistas[$g] = true;
            if (!isset($porGuia[$g])) {
                $resultado[] = ['tracking' => $g, 'ok' => false, 'motivo' => 'No existe'];
                continue;
            }
            $r      = $porGuia[$g];
            $motivo = motivoNoAsignable($r, $id_location);
            $resultado[] = [
                'tracking'    => $r['tracking'],
                'ok'          => $motivo === '',
                'motivo'      => $motivo,
                'id_package'  => (int)$r['id_package'],
                'folio'       => $r['folio'],
                'marker'      => $r['marker'],
                'receiver'    => $r['receiver'],
                'phone'       => $r['phone'],
                'parcel'      => $r['parcel'],
                'status_desc' => $r['status_desc'],
            ];
        }
        echo json_encode(['success' => true, 'guias' => $resultado]);
    break;

    // Asignación (desde el mapa o manual): solo se asignan los paquetes que cumplen las reglas
    case 'asignarPaquetes':
        $idRepartidor = intval($_POST['id_repartidor'] ?? 0);
        $paquetes     = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['paquetes'] ?? [])))));

        if (empty($paquetes)) {
            echo json_encode(['success' => false, 'message' => 'No se recibieron paquetes.']);
            exit;
        }

        // Repartidor activo de la sucursal; el nombre se toma de la base
        $rep = $db->select("SELECT id, full_name FROM users
            WHERE id = $idRepartidor
            AND id_role = 3
            AND status = 1
            AND id_location_default IN ($id_location)
            LIMIT 1");
        if (empty($rep)) {
            echo json_encode(['success' => false, 'message' => 'El repartidor no está activo o no pertenece a esta sucursal.']);
            exit;
        }
        $nombreRepartidor = $rep[0]['full_name'];

        $cnx   = $db->getConnection();
        $ids   = implode(',', $paquetes);
        $fecha = date('Y-m-d H:i:s');
        $idUsr = (int)$_SESSION['uId'];

        // Todo en una transacción; FOR UPDATE evita que otro usuario cambie los paquetes a la mitad
        $cnx->begin_transaction(MYSQLI_TRANS_START_READ_WRITE);
        try {
            $rows = consultarPaquetesAsignacion("p.id_package IN ($ids)", true);

            $validos    = [];
            $rechazados = [];
            foreach ($rows as $r) {
                $motivo = motivoNoAsignable($r, $id_location);
                if ($motivo === '') {
                    $validos[(int)$r['id_package']] = $r;
                } else {
                    $rechazados[] = ['tracking' => $r['tracking'], 'motivo' => $motivo];
                }
            }
            $encontrados = array_map('intval', array_column($rows, 'id_package'));
            foreach (array_diff($paquetes, $encontrados) as $idFalta) {
                $rechazados[] = ['tracking' => 'id '.$idFalta, 'motivo' => 'No existe'];
            }

            if (!empty($validos)) {
                $idsValidos = implode(',', array_keys($validos));
                $nota = $cnx->real_escape_string('Asignado por '.$_SESSION['uName'].' al repartidor '.$nombreRepartidor.' el '.date('Y-m-d H:i'));
                $cnx->query("UPDATE package SET
                        assigned_user_id = $idRepartidor,
                        assigned_date = '$fecha',
                        id_status = 9,
                        note = CONCAT(IF(note IS NULL OR note = '', '', CONCAT(note, ', ')), '$nota')
                    WHERE id_package IN ($idsValidos)");

                $desc = $cnx->real_escape_string('Asignado al repartidor '.$nombreRepartidor);
                $valuesLog = [];
                foreach ($validos as $idPkg => $r) {
                    $valuesLog[] = "('$fecha', $idPkg, $idUsr, '9', '".(int)$r['id_status']."', '$desc')";
                }
                $cnx->query("INSERT INTO logger (datelog, id_package, id_user, new_id_status, old_id_status, desc_mov) VALUES ".implode(',', $valuesLog));
            }
            $cnx->commit();
        } catch (Throwable $e) {
            $cnx->rollback();
            echo json_encode(['success' => false, 'message' => 'No se pudo asignar, intenta de nuevo.']);
            exit;
        }

        echo json_encode([
            'success'    => !empty($validos),
            'asignados'  => count($validos),
            'rechazados' => $rechazados,
            'repartidor' => $nombreRepartidor,
            'message'    => empty($validos)
                ? 'Ningún paquete se pudo asignar.'
                : count($validos).' paquete(s) asignado(s) a '.$nombreRepartidor.'.'
        ]);
    break;

    case 'loadPackage':
        $tracking   = trim($_POST['tracking']);
        $idLocation = intval($_POST['id_location']);
        $sql = "SELECT
                p.id_package,
                p.id_status,
                p.note,
                p.assigned_user_id,
                u.full_name 
            FROM package p 
            LEFT JOIN users u 
                ON u.id = p.assigned_user_id 
            WHERE p.tracking = '$tracking' 
            AND p.id_location = $idLocation 
            AND p.id_status IN (9)
            LIMIT 1";
        $package = $db->select($sql);
        if (empty($package)) {
            echo json_encode([
                'success' => false,
                'message' => 'Guía no disponible'
            ]);
            exit;
        }

        $package = $package[0];

        // Actualizar paquete
        $data = [];
        //$data['assigned_user_id'] = $_SESSION['uId'];
        //$data['assigned_date']    = date('Y-m-d H:i:s');
        $data['id_status']        = 10;
        $db->update(
            'package',
            $data,
            "id_package=".$package['id_package']
        );

        // Nota
        $note = $package['note'];
        $note .= ($note == '' ? '' : ', ')
                .'Enrutado por '.$_SESSION['uName']
                .' el '.date('Y-m-d H:i');
        $db->update(
            'package',
            ['note'=>$note],
            "id_package=".$package['id_package']
        );
        // Log
        saveLog(
            $package['id_package'],
            10,
            'Paquete en ruta',
            true
        );
        echo json_encode([
            'success' => true,
            'message' => 'Guía enrutada correctamente.'
        ]);
    break;

    case 'confirmarDireccion':
        $paquetes   = $_POST['paquetes'] ?? [];
        $newAddress = trim($_POST['newAddress'] ?? '');
        if (empty($paquetes)) {
            echo json_encode([
                'success' => false,
                'message' => 'No se recibieron paquetes.'
            ]);
            exit;
        }
        if ($newAddress == '') {
            echo json_encode([
                'success' => false,
                'message' => 'La dirección no puede estar vacía.'
            ]);
            exit;
        }

        $ids = implode(',', array_map('intval', $paquetes));

        // Obtener dirección actual y nota
        $rows = $db->select("SELECT 
                id_package,
                address,
                note 
            FROM package 
            WHERE id_package IN ($ids)
        ");

        foreach ($rows as $row) {
            $currentAddress = trim($row['address']);
            $descripcion = 'Dirección actualizada por '
                . $_SESSION['uName']
                . '. Anterior: "' . $currentAddress
                . '". Nueva: "' . $newAddress . '"';

            $data = [];
            $data['address'] = $newAddress;
            $data['note'] = $row['note']
                . ($row['note'] == '' ? '' : ', ')
                . $descripcion
                . ' el '
                . date('Y-m-d H:i');
            $db->update(
                'package',
                $data,
                "id_package = " . intval($row['id_package'])
            );
            saveLog(
                $row['id_package'],
                getCurrentStatus($row['id_package']),
                $descripcion,
                true
            );
        }

        echo json_encode([
            'success' => true,
            'message' => 'Dirección actualizada correctamente.'
        ]);

    break;
}

function saveLog($id_package,$new_id_status,$desc_mov,$currentStatus=false){
	global $db;

	$old_id_status = 1;
	if($currentStatus){
		$old_id_status = getCurrentStatus($id_package);
	}

	$dataLog['id_log']        = null;
	$dataLog['datelog']       = date("Y-m-d H:i:s");
	$dataLog['id_package']    = $id_package;
	$dataLog['id_user']       = $_SESSION["uId"];
	$dataLog['new_id_status'] = $new_id_status;
	$dataLog['old_id_status'] = $old_id_status;
	$dataLog['desc_mov']      = $desc_mov;
	#$dataLog['ip']            = $ip;
	$db->insert('logger',$dataLog);
}

function getCurrentStatus($id_package){
	global $db;
	$sqlGetCurrentStatus="SELECT id_status old_id_status FROM package WHERE id_package IN ($id_package)";
	$records           = $db->select($sqlGetCurrentStatus);
	$id_status_current = $records[0]['old_id_status'];
	return $id_status_current;
}

// Datos de los paquetes para revisar/asignar. $bloquear = true para usar dentro de una transacción.
function consultarPaquetesAsignacion($where, $bloquear = false){
	global $db;
	$sql = "SELECT
			p.id_package,
			p.tracking,
			p.folio,
			p.marker,
			p.id_location,
			p.id_status,
			cs.status_desc,
			cc.contact_name receiver,
			cc.phone,
			cp.parcel,
			u.full_name assigned_name
		FROM package p
		LEFT JOIN cat_status cs ON cs.id_status = p.id_status
		LEFT JOIN cat_contact cc ON cc.id_contact = p.id_contact
		LEFT JOIN cat_parcel cp ON cp.id_cat_parcel = p.id_cat_parcel
		LEFT JOIN users u ON u.id = p.assigned_user_id
		WHERE $where";
	if ($bloquear) {
		// Dentro de la transacción abierta: consulta directa (DB::select hace su propio commit)
		$res = $db->getConnection()->query(str_replace(["\r", "\n"], ' ', $sql)." FOR UPDATE");
		return $res->fetch_all(MYSQLI_ASSOC);
	}
	return $db->select($sql);
}

// Motivo por el que un paquete no se puede asignar ('' = sí se puede)
function motivoNoAsignable($r, $idLocation){
	if ((int)$r['id_location'] !== (int)$idLocation) {
		return 'Pertenece a otra sucursal';
	}
	if ((int)$r['id_status'] === 9) {
		return 'Ya asignada a '.($r['assigned_name'] ?: 'otro repartidor');
	}
	// Estatus que se pueden asignar: Nuevo, Mensaje Enviado, Error al enviar mensaje, Contactado
	if (!in_array((int)$r['id_status'], [1, 2, 6, 7], true)) {
		return 'Estatus no permitido: '.$r['status_desc'];
	}
	return '';
}