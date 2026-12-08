<?php
session_start();
define('_VALID_MOS', 1);
//error_reporting(E_ALL);
//ini_set('display_errors', '1');

require_once('includes/configuration.php');
require_once('includes/DB.php');

$db = new DB(HOST, USERNAME, PASSWD, DBNAME, PORT, SOCKET);

require_once('includes/session.php');

if($_SESSION["uIdRole"]!=1){
    header('Location: '.BASE_URL.'/dashboard.php');
	die();
}

$id_location = $_SESSION['uLocation'];
$rFIniLib    = date('Y-m-d');
$rFFinLib    = date('Y-m-d');

$status = [6]; // error al enviar mensaje

if (!empty($_POST['status'])) {
    $status = array_map('intval', $_POST['status']);
}

$fphone = trim($_POST['fphone'] ?? '');

$statusSQL = implode(",", $status);

// Días transcurridos desde el registro (igual que la columna TD de packages.php)
$dias = [];
if (!empty($_POST['dias'])) {
    $dias = array_values(array_unique(array_map('intval', (array)$_POST['dias'])));
}

$andPhone = '';
if ($fphone != '') {
    $andPhone = " AND cc.phone LIKE '%".addslashes($fphone)."%'";
}

// Guía(s): una o varias separadas por espacio, coma, punto y coma o renglón.
// Al buscar por guía no se toma en cuenta el estatus (se busca en todos).
$fguias    = trim($_POST['fguias'] ?? '');
$guiasBusq = [];
if ($fguias !== '') {
    $guiasBusq = array_slice(array_values(array_unique(array_filter(
        preg_split('/[\s,;]+/', strtoupper($fguias))
    ))), 0, 300);
}
$cnx = $db->getConnection();
$andStatus = " AND p.id_status IN($statusSQL)";
if (!empty($guiasBusq)) {
    $andStatus = " AND p.tracking IN ('".implode("','", array_map([$cnx, 'real_escape_string'], $guiasBusq))."')";
}

// Opciones del filtro: solo los días que existen con los demás filtros, con su total de paquetes
$diasOpciones = $db->select("SELECT
        DATEDIFF(NOW(), p.c_date) AS td,
        COUNT(*) AS total
    FROM package p
    LEFT JOIN cat_contact cc ON cc.id_contact=p.id_contact
    WHERE 1
    AND p.id_location IN ($id_location)
    $andStatus
    $andPhone
    GROUP BY td
    ORDER BY td");

// Si al cambiar estatus/teléfono un día elegido ya no existe, se descarta
$dias = array_values(array_intersect($dias, array_map('intval', array_column($diasOpciones, 'td'))));

// Al buscar por guía tampoco se filtra por días, para no ocultar guías que sí existen
if (!empty($guiasBusq)) {
    $dias = [];
}

$andDias = '';
if (!empty($dias)) {
    $andDias = " AND DATEDIFF(NOW(), p.c_date) IN (".implode(',', $dias).")";
}

$sql = "SELECT
    p.id_package,
    DATEDIFF(NOW(), p.c_date) AS tdt,
    p.tracking,
    cc.phone,
    p.id_location,
    p.c_date,
    p.folio,
    cc.contact_name receiver,
    cs.id_status,
    cs.status_desc,
    p.note,
    p.address,
    p.marker,
    p.id_cat_parcel,
    cp.parcel,
    REGEXP_SUBSTR(p.address, '62[0-9]{3}') AS cp_extraido 
FROM package p 
    LEFT JOIN cat_contact cc ON cc.id_contact=p.id_contact 
    LEFT JOIN cat_status cs ON cs.id_status=p.id_status 
    LEFT JOIN cat_parcel cp ON cp.id_cat_parcel=p.id_cat_parcel 
WHERE 1 
    AND p.id_location IN ($id_location) 
    $andStatus
    $andPhone
    $andDias
    ";
$packages = $db->select($sql);

// Guías buscadas que no se encontraron en la sucursal
$guiasNoEncontradas = [];
if (!empty($guiasBusq)) {
    $encontradas = array_map('strtoupper', array_column($packages, 'tracking'));
    $guiasNoEncontradas = array_values(array_diff($guiasBusq, $encontradas));

    // Para las no encontradas: decir si existen en otra sucursal (y en qué estatus) o si no existen
    if (!empty($guiasNoEncontradas)) {
        $listaNo = implode("','", array_map([$cnx, 'real_escape_string'], $guiasNoEncontradas));
        $otras = $db->select("SELECT p.tracking, cl.location_desc, cs.status_desc
            FROM package p
            LEFT JOIN cat_location cl ON cl.id_location = p.id_location
            LEFT JOIN cat_status cs ON cs.id_status = p.id_status
            WHERE p.tracking IN ('$listaNo')");
        $infoOtras = [];
        foreach ($otras as $o) {
            $infoOtras[strtoupper($o['tracking'])] = $o['location_desc'].' · '.$o['status_desc'];
        }
        foreach ($guiasNoEncontradas as $i => $g) {
            $guiasNoEncontradas[$i] = $g.' ('.($infoOtras[$g] ?? 'no existe').')';
        }
    }
}

// Teléfono sin resultados: mostrar dónde están sus paquetes (estatus y sucursal) para entender por qué no aparecen
$telefonoResumen = [];
if ($fphone !== '' && empty($guiasBusq) && empty($packages)) {
    $telefonoResumen = $db->select("SELECT
            cl.location_desc,
            cs.status_desc,
            COUNT(*) AS total
        FROM package p
        INNER JOIN cat_contact cc ON cc.id_contact = p.id_contact
        LEFT JOIN cat_location cl ON cl.id_location = p.id_location
        LEFT JOIN cat_status cs ON cs.id_status = p.id_status
        WHERE cc.phone LIKE '%".addslashes($fphone)."%'
        GROUP BY cl.location_desc, cs.status_desc
        ORDER BY total DESC");
}

$fullSessionLocation = getCatLocationById($_SESSION['uLocation']);
$centerAdrressLocation = $fullSessionLocation[0]['address'];
?>

<!DOCTYPE html>
<html lang="es-MX">
    <head>
        <?php include_once('head.php'); ?>
        <!-- CSS -->
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-select@1.14.0-beta3/dist/css/bootstrap-select.min.css">

        <!-- JS -->
        <script src="https://cdn.jsdelivr.net/npm/bootstrap-select@1.14.0-beta3/dist/js/bootstrap-select.min.js"></script>
                <script src="https://maps.googleapis.com/maps/api/js?key=AIzaSyAuO1OabBzuNL7LOecWWzpAOh1n_Om1ILc&loading=async&libraries=places&callback=iniciarMapaRuta" async defer></script>
        <style>
        .panel-control{
            background:#fff;
            border-radius:12px;
            padding:20px;
            box-shadow:0 2px 10px rgba(0,0,0,.08);
        }
        #mapa-entregas{
            width:100%;
            height:700px;
            border-radius:12px;
            overflow:hidden;
            background:#f5f5f5;
        }
        .form-group{
            margin-bottom:18px;
        }
        .btn-block{
            width:100%;
        }
        .alert{
            font-size:14px;
            font-weight:600;
        }
        #mapLoader{
            position:absolute;
            top:0;
            left:0;
            width:100%;
            height:700px;
            background:rgba(255,255,255,.92);
            z-index:999;
            display:flex;
            align-items:center;
            justify-content:center;
            border-radius:12px;
        }
        .loader-content{
            text-align:center;
            font-size:18px;
            font-weight:600;
        }
        .custom-spinner{
            width:70px;
            height:70px;
            border:7px solid #e5e5e5;
            border-top:7px solid #007bff;
            border-radius:50%;
            animation:spin 1s linear infinite;
            margin:auto;
        }
        @keyframes spin{
            0%{
                transform:rotate(0deg);
            }
            100%{
                transform:rotate(360deg);
            }
        }
        @media(max-width:768px){
            #mapa-entregas{
                height:500px;
                margin-top:20px;
            }
        }
        </style>
    </head>
    <body class="dashboard dashboard_1">
    <div class="full_container">
        <div class="inner_container">
            <?php include_once('sidebar.php'); ?>
            <div id="content">
                <?php include_once('topbar.php'); ?>
                <div class="midde_cont">
                    <div class="container-fluid">
                        <div class="row" style="margin-bottom:15px;"></div>
                        <div class="row">

                            <!-- PANEL -->
                            <div class="col-md-3">
                                <div class="panel-control">
                                    <h4 class="mb-4">
                                        <?php echo count($packages); ?> paquetes cargados
                                    </h4>
                                    <?php if (empty($packages)) { ?>
                                    <div class="alert alert-warning" style="padding:8px 10px; font-size:13px;">
                                        No se encontraron paquetes con los filtros seleccionados.
                                        <?php if (!empty($telefonoResumen)) { ?>
                                        <br><b>Paquetes de ese teléfono:</b>
                                        <ul style="padding-left:18px; margin:4px 0 0;">
                                            <?php foreach ($telefonoResumen as $telRes) { ?>
                                            <li><?= (int)$telRes['total'] ?> <?= htmlspecialchars($telRes['status_desc'].' · '.$telRes['location_desc'], ENT_QUOTES, 'UTF-8') ?></li>
                                            <?php } ?>
                                        </ul>
                                        <small>En el mapa solo se cargan paquetes de esta sucursal en Nuevo, Mensaje Enviado, Error al enviar mensaje o Contactado.</small>
                                        <?php } elseif ($fphone !== '' && empty($guiasBusq)) { ?>
                                        <br>Ese teléfono no tiene paquetes registrados.
                                        <?php } ?>
                                    </div>
                                    <?php } ?>
                                    <div class="row">
                                        <!-- ESTATUS -->
                                        <div class="col-md-12">
                                            <div class="form-group">
                                                <label><b>Estatus</b></label>
                                                <select id="filtroStatus" name="status[]" class="selectpicker form-control" multiple data-actions-box="true" data-live-search="true" title="Selecciona estatus">
                                                    <option value="1" <?= in_array(1, $status) ? 'selected' : '' ?>>NVO</option>
                                                    <option value="2" <?= in_array(2, $status) ? 'selected' : '' ?>>MENV</option>
                                                    <option value="6" <?= in_array(6, $status) ? 'selected' : '' ?>>ERROR</option>
                                                    <option value="7" <?= in_array(7, $status) ? 'selected' : '' ?>>CONT</option>
                                                </select>
                                            </div>
                                        </div>
                                        <!-- DÍAS TRANSCURRIDOS (TD): solo los días que existen, con su total -->
                                        <div class="col-md-12">
                                            <div class="form-group">
                                                <label><b>Días transcurridos</b></label>
                                                <select id="filtroDias" name="dias[]" class="selectpicker form-control" multiple data-actions-box="true" data-selected-text-format="count > 4" title="Selecciona días (opcional)">
                                                    <?php foreach ($diasOpciones as $op) {
                                                        $td = (int)$op['td']; ?>
                                                    <option value="<?= $td ?>" <?= in_array($td, $dias, true) ? 'selected' : '' ?>><?= $td ?> <?= $td == 1 ? 'día' : 'días' ?> (<?= (int)$op['total'] ?>)</option>
                                                    <?php } ?>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-12">
                                            <div class="form-group">
                                                <label for="fguias"><b>Guía(s)</b></label>
                                                <textarea class="form-control" name="fguias" id="fguias" rows="2" autocomplete="off"
                                                    placeholder="Una o varias, separadas por espacio, coma o renglón"
                                                    title="Al buscar por guía no se toman en cuenta Estatus ni Días"><?php echo htmlspecialchars($fguias, ENT_QUOTES, 'UTF-8'); ?></textarea>
                                                <?php if (!empty($guiasBusq)) { ?>
                                                <small class="text-muted">Buscando <?= count($guiasBusq) ?> guía(s) en todos los estatus.</small>
                                                <?php } ?>
                                                <?php if (!empty($guiasNoEncontradas)) { ?>
                                                <div class="alert alert-warning" style="padding:6px 10px; margin:6px 0 0; font-size:12px; word-break:break-all;">
                                                    No encontradas en esta sucursal (<?= count($guiasNoEncontradas) ?>):<br>
                                                    <?= htmlspecialchars(implode(', ', $guiasNoEncontradas), ENT_QUOTES, 'UTF-8') ?>
                                                </div>
                                                <?php } ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-9">
                                            <div class="form-group">
                                                    <label for="fphone">
                                                        <b>Teléfono</b>
                                                    </label>
                                                    <input type="text" class="form-control" name="fphone" id="fphone" value="<?php echo $fphone;?>" autocomplete="off" >
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="form-group">
                                                <label><b>&nbsp;</b></label>
                                                <button id="btnFiltrarStatus" class="btn btn-primary btn-block">
                                                    <i class="fa fa-filter"></i> 
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    <hr>
                                    <div class="row">
                                        <!-- FILTRO -->
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label for="filtroCP">
                                                    <b>Código Postal</b>
                                                </label>
                                                <select id="filtroCP" class="form-control">
                                                    <option value="all">
                                                        Selecciona
                                                    </option>
                                                </select>
                                            </div>
                                            <div class="form-group">
                                                <label><b>Colonia</b></label>
                                                <select id="filtroColonia" class="form-control">
                                                    <option value="">Selecciona una colonia</option>
                                                </select>
                                            </div>
                                        </div>
                                        <!-- SELECCIONAR -->
                                        <div class="col-md-3">
                                            <div class="form-group">
                                                <label><b>&nbsp;</b></label>
                                                <button id="btnSeleccionarCP" class="btn btn-success btn-block" >
                                                    <i class="fa fa-check"></i>
                                                </button>
                                            </div>
                                        </div>
                                        <!-- DESMARCAR -->
                                        <div class="col-md-3">
                                            <div class="form-group">
                                                <label><b>&nbsp;</b></label>
                                                <button id="btnDesmarcar" class="btn btn-danger btn-block" >
                                                    <i class="fa fa-remove"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    <div id="contadorSeleccionados" class="alert alert-info text-center">
                                        0 paquetes seleccionados
                                    </div>
                                    <div class="row">
                                        <!-- FILTRO -->
                                        <div class="col-md-6">
                                            <!-- REPARTIDOR -->
                                            <div class="form-group">
                                                <label for="repartidorSelect">
                                                <b>Seleccionar repartidor</b>
                                                </label>
                                                <select id="repartidorSelect" class="form-control">
                                                    <option value="">Seleccionar</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <!-- ASIGNAR -->
                                            <div class="form-group">
                                                <label><b>&nbsp;</b></label>
                                                <button id="btnAsignar" class="btn btn-success btn-block" disabled>
                                                    Asignar paquetes
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    <!-- ASIGNACIÓN MANUAL POR GUÍAS -->
                                    <div class="row">
                                        <div class="col-md-12">
                                            <button id="btnAbrirManual" type="button" class="btn btn-outline-primary btn-block" style="margin-bottom:15px;">
                                                <i class="fa fa-list"></i> Asignación manual
                                            </button>
                                        </div>
                                    </div>
                                    <!-- CONTADORES -->
                                     <div class="row">
                                        <div class="col-md-6">
                                            <div id="contadorNotificaciones" class="alert alert-success text-center" style=" cursor:pointer; user-select:none;">
                                                <i class="fa fa-whatsapp green_color"></i> 0 Not. Ent.
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div id="xnotif" class="alert alert-success text-center" style=" cursor:pointer; user-select:none;">
                                                <i class="fa fa-whatsapp yellow_color"></i> 0 Conf. Dir.
                                            </div>
                                        </div>
                                    </div>
                                    <!-- ALERTAS -->
                                    <div id="alertSinUbicacion" class="alert alert-warning text-center">
                                    ⚠ Sin localización exacta: 0
                                    </div>
                                    <div class="alert alert-info text-center">
                                    📍 Dirección confirmada
                                    </div>
                                </div>
                            </div>

                            <!-- MAPA -->
                            <div class="col-md-9" style="position:relative;">
                                <div id="mapa-entregas"></div>
                                <div id="mapLoader">
                                    <div class="loader-content">
                                        <div class="custom-spinner"></div>
                                        <div id="loaderText" style="margin-top:15px;">
                                            Cargando mapa...
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script>
    const paquetesRaw = <?php echo json_encode($packages); ?>;
    const direccionSucursal = '<?php echo $centerAdrressLocation; ?>';
 $(function () {
    $('.selectpicker').selectpicker();
});
    </script>
    <!-- Asignación manual por guías -->
    <div class="modal fade" id="modal-asignacion-manual" tabindex="-1" role="dialog" aria-labelledby="modal-asignacion-manual-title" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h3 class="modal-title" id="modal-asignacion-manual-title">Asignación manual</h3>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label for="manualRepartidor"><b>Repartidor</b></label>
                        <select id="manualRepartidor" class="form-control">
                            <option value="">Seleccionar</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="manualGuias"><b>Guías</b></label>
                        <textarea id="manualGuias" class="form-control" rows="4" autocomplete="off"
                            placeholder="Separadas por coma, espacio o renglón"></textarea>
                        <small class="text-muted">Solo se asignan guías de esta sucursal en estatus Nuevo, Mensaje Enviado, Error al enviar mensaje o Contactado.</small>
                    </div>
                    <button id="btnRevisarManual" type="button" class="btn btn-primary"><i class="fa fa-search"></i> Revisar guías</button>
                    <span id="manualResumen" style="margin-left:10px;"></span>
                    <div id="manualResultado" style="display:none; margin-top:10px; max-height:320px; overflow:auto;">
                        <table class="table table-sm" style="font-size:13px;">
                            <thead class="thead-dark">
                                <tr><th>#</th><th>Guía</th><th>Folio</th><th>Destinatario</th><th>Paquetería</th><th>Estatus</th><th>Resultado</th></tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
                    <button id="btnAsignarManual" type="button" class="btn btn-success" disabled>Asignar</button>
                </div>
            </div>
        </div>
    </div>
    <script src="<?php echo BASE_URL;?>/assets/js/m1.js?version=<?php echo time(); ?>"></script>
    <?php
    include('modal/folio.php');
    include('modal/template.php');
    include('modal/package.php');
    //include('modal/release.php');
    include('modal/sync.php');
    include('modal/bot.php');
    include('modal/sms-report.php');
    include('modal/evidence.php');
    include('modal/evidence-camera.php');
    include('modal/qr-ocr.php');
    require_once('footer.php');
    ?>
    </body>
</html>