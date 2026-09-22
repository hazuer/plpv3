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

$sql = "SELECT 
    p.id_package,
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
    AND p.id_status IN($statusSQL) 
    ";

    if ($fphone != '') {
        $sql .= " AND cc.phone LIKE '%".addslashes($fphone)."%'";
    }
$packages = $db->select($sql);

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