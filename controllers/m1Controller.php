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
        $sql = "SELECT 
            id,
            full_name 
        FROM users 
        WHERE id_location_default IN($id_location) 
        AND id_role = 3 
        ORDER BY full_name
        ";
        echo json_encode($db->select($sql));
    break;

    case 'asignarPaquetes':
        $idRepartidor     = intval($_POST['id_repartidor']);
        $nombreRepartidor = trim($_POST['nombre_repartidor']);
        $paquetes         = $_POST['paquetes'];

        if(empty($paquetes)){
            echo json_encode([
                'success' => false,
                'message' => 'No se recibieron paquetes.'
            ]);
            exit;
        }

        $ids  = implode(',', array_map('intval', $paquetes));
        $rows = $db->select("SELECT id_package,note 
            FROM package 
            WHERE id_package IN ($ids)
        ");

        foreach($rows as $row){
            $dUpN = [];
            $dUpN['note'] = $row['note']
                .($row['note']=='' ? '' : ', ')
                .'Asignado por '.$_SESSION['uName']
                .' al repartidor '.$nombreRepartidor
                .' el '.date('Y-m-d H:i');
            $db->update('package',$dUpN,"id_package=".$row['id_package']);

            saveLog($row['id_package'],9,'Asignado al repartidor '.$nombreRepartidor,true);
        }

        $data = [];
        $data['assigned_user_id'] = $idRepartidor;
        $data['assigned_date']    = date('Y-m-d H:i:s');
        $data['id_status']        = 9; //Asignado a Repartidor

        $db->update('package',$data,"id_package IN ($ids)");

        echo json_encode([
            'success' => true,
            'message' => 'Paquetes asignados correctamente.'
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