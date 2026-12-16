<?php
session_start();
define( '_VALID_MOS', 1 );

require_once('includes/configuration.php');
require_once('includes/DB.php');
$db = new DB(HOST,USERNAME,PASSWD,DBNAME,PORT,SOCKET);
require_once('includes/session.php');

$id_location = $_SESSION['uLocation'];

$smGuia   = preg_replace('/[^A-Za-z0-9\-]/', '', (string)($_POST['smGuia'] ?? '')); // solo letras, números y guion
$smPhone  = preg_replace('/\D/', '', (string)($_POST['smPhone'] ?? '')); // solo dígitos

$labelSub = "En Ruta";
$sqlRutaFiltro ="SELECT 
        n.message_id 
    FROM package p
    INNER JOIN notification n 
        ON n.id_package = p.id_package 
    INNER JOIN ( 
        SELECT 
            n2.id_package, 
            MAX(n2.id_notification) AS last_notification 
        FROM notification n2 
        INNER JOIN package p2 
            ON n2.id_package = p2.id_package 
        WHERE 1 
        AND p2.id_location IN ($id_location) 
        AND p2.id_status IN (1, 2, 6) 
        AND n2.message_id LIKE 'wamid%' 
        GROUP BY n2.id_package 
    ) ult 
        ON n.id_package = ult.id_package 
    AND n.id_notification = ult.last_notification 
    GROUP BY n.message_id 
    ORDER BY MAX(n.id_notification) DESC";


if(!empty($smGuia) || !empty($smPhone)){
    $labelSub = "Filtro";

    $andGuia ='';
    if(!empty($smGuia)){
        $andGuia = " AND p2.tracking IN('$smGuia')";
    }

    $andPhone ='';
    if(!empty($smPhone)){
        // Antes era una subconsulta correlacionada por cada paquete (~2 s)
        $andPhone = " AND p2.id_contact IN (
			SELECT cc.id_contact
			FROM cat_contact cc
			WHERE cc.phone IN ('".$smPhone."'))";
    }

    $sqlRutaFiltro ="SELECT 
        n.message_id 
    FROM package p 
    INNER JOIN notification n 
        ON n.id_package = p.id_package 
    INNER JOIN (
        SELECT 
            n2.id_package,
            MAX(n2.id_notification) AS last_notification
        FROM notification n2
        INNER JOIN package p2 
            ON n2.id_package = p2.id_package
        WHERE 1
        AND p2.id_location IN ($id_location) 
        $andGuia 
        $andPhone 
        AND n2.message_id LIKE 'wamid%' 
        GROUP BY n2.id_package 
    ) ult 
        ON n.id_package = ult.id_package
    AND n.id_notification = ult.last_notification
    GROUP BY n.message_id 
    ORDER BY MAX(n.id_notification) DESC";
}
$phonesWabaUnicos = $db->select($sqlRutaFiltro);

#Template
$sqlLocationInfo ="SELECT * FROM cat_location WHERE id_location IN($id_location)";
$infoLocation = $db->select($sqlLocationInfo);
$fechaDev = date("d/m/Y", strtotime("+2 days"));
?>
<!DOCTYPE html>
<html lang="es-MX">
      <head>
         <?php include_once('head.php');?>
         <link href="<?php echo BASE_URL;?>/assets/css/libraries/jquery.dataTables.min.css" rel="stylesheet">
		<script src="<?php echo BASE_URL;?>/assets/js/libraries/jquery.dataTables.min.js"></script>

		<link href="<?php echo BASE_URL;?>/assets/css/libraries/buttons.dataTables.min.css" rel="stylesheet">
		<script src="<?php echo BASE_URL;?>/assets/js/libraries/dataTables.buttons.min.js"></script>
		<script src="<?php echo BASE_URL;?>/assets/js/libraries/jszip.min.js"></script>
		<script src="<?php echo BASE_URL;?>/assets/js/libraries/buttons.html5.min.js"></script>
		<link type="text/css" href="<?php echo BASE_URL;?>/assets/css/libraries/dataTables.checkboxes.css" rel="stylesheet"/>
		<script type="text/javascript" src="<?php echo BASE_URL;?>/assets/js/libraries/dataTables.checkboxes.min.js"></script>
<script src="<?php echo BASE_URL;?>/assets/js/whatsapp.js?version=<?php echo time(); ?>"></script>
         <script src="<?php echo BASE_URL;?>/assets/js/status_meta.js?version=<?php echo time(); ?>"></script>
         <style>
            /* Filtros y botones en una sola línea, todos de la misma altura */
            #frm-est-meta > .row {
                align-items: center;
                gap: 8px;
                margin: 0 0 12px;
            }
            #frm-est-meta > .row > div {
                flex: 0 0 auto;
                width: auto;
                max-width: none;
                padding: 0;
            }
            #frm-est-meta > .row > .sm-field { width: 220px; }
            #frm-est-meta label,
            #frm-est-meta br { display: none; }
            #frm-est-meta .form-group { margin-bottom: 0; }
            #frm-est-meta .form-control,
            #frm-est-meta .btn { height: 38px; }

            @media only screen and (max-width: 768px) {
                /* Celular: campos arriba y botones abajo, en dos columnas iguales */
                #frm-est-meta > .row > div,
                #frm-est-meta > .row > .sm-field {
                    flex: 0 0 calc(50% - 4px);
                    width: calc(50% - 4px);
                }
                #frm-est-meta .btn { width: 100%; }
                #frm-est-meta .form-control { padding-left: 8px; padding-right: 8px; }

                /* Excel a la izquierda y el buscador de la tabla en el espacio restante */
                #tbl-reports_wrapper .dt-buttons { float: left !important; width: auto; margin: 0 10px 8px 0; }
                #tbl-reports_wrapper .dt-buttons .dt-button { margin: 0; }
                #tbl-reports_filter {
                    float: none;
                    overflow: hidden;
                    margin: 0 0 8px;
                }
                #tbl-reports_filter label {
                    display: flex;
                    align-items: center;
                    margin: 0;
                }
                #tbl-reports_filter input[type="search"] {
                    flex: 1 1 0;
                    min-width: 0;
                }
                #tbl-reports_filter #clear-search { margin-left: 6px; }
            }
         </style>
      </head>
	<body class="dashboard dashboard_1"><body class="dashboard dashboard_1">
      <div class="full_container">
         <div class="inner_container">
            <!-- Sidebar  -->
                <?php include_once('sidebar.php');?>
            <!-- end sidebar -->
            <!-- right content -->
            <div id="content">
               <!-- topbar -->
               <?php include_once('topbar.php');?>
               <!-- end topbar -->
               <!-- dashboard inner -->
               <div class="midde_cont">
                  <div class="container-fluid">
                    <div class="row column_title">
                        <div class="col-md-12">
                           <div class="page_title">
                              <h2>Estatus Mensajes Enviados Meta - <?php echo $labelSub; ?></h2>
                           </div>
                        </div>
                     </div>
                     <!-- row -->
                     <div class="row">
                        <!-- table section -->
                        <div class="col-md-12">
                           <div class="white_shd full margin_bottom_30">

                              <div class="table_section padding_infor_info">
                                 <div class="table-responsive-sm">

                                    <form id="frm-est-meta" action="<?php echo BASE_URL;?>/status_meta.php" method="POST">
										<div class="row">
											<div class="col-md-2 sm-field">
												<div class="form-group">
													<label for="smGuia"><b></b></label>
													<input type="text" placeholder="Buscar Guía" class="form-control" name="smGuia" id="smGuia" value="<?php echo $smGuia; ?>" autocomplete="off">
												</div>
											</div>
                                            <div class="col-md-2 sm-field">
												<div class="form-group">
													<label for="smPhone"><b></b></label>
													<input type="text" placeholder="Buscar Teléfono" class="form-control" name="smPhone" id="smPhone" value="<?php echo $smPhone; ?>" autocomplete="off">
												</div>
											</div>
                                             <div class="col-md-1"><br>
												<div class="form-group">
													<button id="btn-filter-msj" type="submit" class="btn btn-success" data-dismiss="modal">Filtrar</button>
												</div>
                                            </div>
                                            <div class="col-md-1"><br>
                                                <button id="btn-borrar" type="button" class="btn btn-default">Borrar</button>
                                            </div>
                                        </div>

                                    </form>
                                 <table id="tbl-reports"class="table table-striped table-hover" cellspacing="0" style="width:100%">
										<thead class="thead-dark">
											 <tr>
                                                <th>Guía</th>
                                                <th>Phone</th>
                                                <th>F. Notificación</th>
                                                <th>Contacto</th>
                                                <th>Último Estatus</th>
                                                <th>Message ID</th>
                                            </tr>
										</thead>
										 <tbody>
                                        <?php
                                            // Datos de todos los mensajes en 2 consultas (antes: 3 consultas por mensaje)
                                            $wamidInfo   = []; // último envío con contacto (antes $sqlGetWamid)
                                            $wamidGuias  = []; // guías del mensaje, en orden de tracking (antes $sqlGuias)
                                            $wamidStatus = []; // historial de estatus (antes $sqlWabaStatus)
                                            if ($phonesWabaUnicos) {
                                                $cnx = $db->getConnection();
                                                $inWamid = implode(',', array_map(function ($m) use ($cnx) {
                                                    return "'".$cnx->real_escape_string($m['message_id'])."'";
                                                }, $phonesWabaUnicos));

                                                $sqlWamids = "SELECT
                                                        n.message_id,
                                                        n.n_date,
                                                        p.tracking,
                                                        cc.id_contact,
                                                        cc.phone,
                                                        cc.contact_name
                                                    FROM package p
                                                    INNER JOIN notification n ON n.id_package = p.id_package
                                                    LEFT JOIN cat_contact cc ON cc.id_contact = p.id_contact
                                                    WHERE n.message_id IN ($inWamid)
                                                    ORDER BY p.tracking ASC";
                                                foreach ($db->select($sqlWamids) as $r) {
                                                    $k = strtolower($r['message_id']);
                                                    $wamidGuias[$k][] = $r['tracking'];
                                                    // Igual que antes: solo envíos con contacto, el de n_date más reciente
                                                    if ($r['id_contact'] !== null && (!isset($wamidInfo[$k]) || $r['n_date'] > $wamidInfo[$k]['n_date'])) {
                                                        $wamidInfo[$k] = $r;
                                                    }
                                                }

                                                $sqlWabaStatus = "SELECT
                                                        message_id,
                                                        GROUP_CONCAT(
                                                            CONCAT(status_name,' (',DATE_FORMAT(datelog,'%d/%m/%Y %H:%i:%s'),')')
                                                            ORDER BY datelog ASC
                                                            SEPARATOR '<br>↓<br>'
                                                        ) AS status_history,
                                                        MAX(CASE WHEN status_name='failed' THEN raw_json END) AS raw_json
                                                    FROM waba_status
                                                    WHERE message_id IN ($inWamid)
                                                    GROUP BY message_id";
                                                foreach ($db->select($sqlWabaStatus) as $r) {
                                                    $wamidStatus[strtolower($r['message_id'])] = $r;
                                                }
                                            }

                                            foreach ($phonesWabaUnicos as $item) {
                                                $k = strtolower($item['message_id']);
                                                $info = $wamidInfo[$k] ?? null;
                                                $dtsWamid = [[
                                                    'n_date'       => $info['n_date'] ?? null,
                                                    'message_id'   => $info['message_id'] ?? null,
                                                    'phone'        => $info['phone'] ?? null,
                                                    'contact_name' => $info['contact_name'] ?? null,
                                                ]];
                                                $guias = implode(", ", $wamidGuias[$k] ?? []);

                                                // Sin envío con contacto, antes se buscaba message_id='' y salía 'Pendiente'
                                                $statusRow = $info ? [($wamidStatus[$k] ?? ['status_history' => null, 'raw_json' => null])] : [];

                                                $statusHistory = !empty($statusRow[0]['status_history'])
                                                    ? $statusRow[0]['status_history']
                                                    : 'Pendiente';
                                                $errorMessage = '';
                                                if (!empty($statusRow[0]['raw_json'])) {
                                                    $errorData = json_decode($statusRow[0]['raw_json'], true);
                                                    if (isset($errorData['entry'][0]['changes'][0]['value']['statuses'][0]['errors'][0]['message'])) {
                                                        $errorMessage = $errorData['entry'][0]['changes'][0]['value']['statuses'][0]['errors'][0]['message'];
                                                    }
                                                }

                                                // if (!isset($statusCounts[$statusName])) $statusCounts[$statusName] = 0;
                                                // $statusCounts[$statusName]++;

                                                //$statusDate = $statusRow ? $statusRow[0]['datelog'] : '-';
                                                echo "<tr>";
                                                echo "<td>{$guias}</td>";
                                                echo "<td>{$dtsWamid[0]['phone']}</td>";
                                                echo "<td>{$dtsWamid[0]['n_date']}</td>";
                                                echo "<td>{$dtsWamid[0]['contact_name']}</td>";
                                                echo "<td title=\"".$errorMessage."\">$statusHistory</td>";
                                                echo "<td>{$dtsWamid[0]['message_id']}</td>";
                                                echo "</tr>";
                                            }
                                        ?>
                                        </tbody>
									</table>

                                 </div>
                              </div>
                           </div>
                        </div>
                     </div>
                  </div>
         
               </div>
               <!-- end dashboard inner -->
            </div>
         </div>
      </div>
      <?php
      require_once('modal/waba-template.php');
      require_once('footer.php');
      ?>
   </body>
</html>