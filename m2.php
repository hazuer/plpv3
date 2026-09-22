<?php
session_start();
define('_VALID_MOS', 1);
//error_reporting(E_ALL);
//ini_set('display_errors', '1');

require_once('includes/configuration.php');
require_once('includes/DB.php');

$db = new DB(HOST, USERNAME, PASSWD, DBNAME, PORT, SOCKET);

require_once('includes/session.php');

$id_location = $_SESSION['uLocation'];
// $rFIniLib    = date('Y-m-d');
// $rFFinLib    = date('Y-m-d');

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
    REGEXP_SUBSTR(p.address, '62[0-9]{3}') AS cp_extraido,
    p.assigned_user_id,
    u.full_name 
    FROM package p 
    LEFT JOIN cat_contact cc ON cc.id_contact=p.id_contact 
    LEFT JOIN cat_status cs ON cs.id_status=p.id_status 
    LEFT JOIN cat_parcel cp ON cp.id_cat_parcel=p.id_cat_parcel 
    LEFT JOIN users u ON u.id=p.assigned_user_id 
    WHERE 1 
    AND p.id_location IN ($id_location) 
    AND p.id_status IN(9,10,11) 
    ";
$packages = $db->select($sql);

$fullSessionLocation = getCatLocationById($_SESSION['uLocation']);
$centerAdrressLocation = $fullSessionLocation[0]['address'];
?>

<!DOCTYPE html>
<html lang="es-MX">
    <head>
        <?php include_once('head.php'); ?>
        <script src="https://maps.googleapis.com/maps/api/js?key=AIzaSyAuO1OabBzuNL7LOecWWzpAOh1n_Om1ILc&loading=async&callback=iniciarMapaRuta" async defer></script>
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
                                    Panel de control - <?php echo count($packages); ?> paquetes cargados
                                    </h4>
                                    <div class="row">
                                        <!-- FILTRO -->
                                        <div class="col-md-12">
                                            <div class="form-group">
                                                <label for="filtroCP">
                                                    <b>Estatus</b>
                                                </label>
                                                <select id="filtroCP" class="form-control">
                                                    <option value="all">Todo</option>
                                                    <option value="11">Entrega Fallida</option>
                                                    <option value="10">En Ruta</option>
                                                    <option value="9">Asignado a Repartidor</option>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row">
                                        <!-- FILTRO -->
                                        <div class="col-md-12">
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
    </script>
    <script src="<?php echo BASE_URL;?>/assets/js/m2.js?version=<?php echo time(); ?>"></script>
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