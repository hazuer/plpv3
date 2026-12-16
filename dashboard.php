<?php
session_start();
define( '_VALID_MOS', 1 );
//error_reporting(E_ALL);
//ini_set('display_errors', '1');

require_once('includes/configuration.php');
require_once('includes/DB.php');
$db = new DB(HOST,USERNAME,PASSWD,DBNAME,PORT,SOCKET);
require_once('includes/session.php');

$id_location = $_SESSION['uLocation'];

# total de paquetes
$sql = "SELECT COUNT(*) AS total
    FROM package p
    WHERE 1
    AND p.id_location IN ($id_location)
    AND p.id_status IN(1,2,5,6,7,8)";
$tpackages = (int)$db->select($sql)[0]['total'];

$sqlpre = "SELECT COUNT(*) AS total
    FROM package_tmp p
    WHERE 1
    AND p.id_location IN ($id_location)";
$tpre = (int)$db->select($sqlpre)[0]['total'];

// Obtener el día actual del mes
$diaHoy       = date('j');
// Obtener el último día del mes actual con el día actual del mes
$ultimoDiaMes = date('t'); // Último día del mes actual
$ultimoD      = date('Y-m-' . min($diaHoy, $ultimoDiaMes)); // Ajusta al día actual del mes o al último día del mes si es mayor

// Convertir las fechas a objetos DateTime
#$diaInicial = new DateTime(date('Y-m-01')); // Primer día del mes actual
$diaInicial = new DateTime($ultimoD); // 'Y' es el año actual, 'm' es el mes actual y '01' es el primer día
$diaFinal   = new DateTime($ultimoD); // Último día del mes actual con el día actual del mes

$fini = $diaInicial->format('Y-m-d');
$f1   = $fini . ' 00:00:00';

$ffin = $diaFinal->format('Y-m-d');
$f2   = $ffin . ' 23:59:59';

$rParcel   = (int)($_POST['rParcel'] ?? 99); // solo número: va directo a la consulta
$andParcelIn = "";
if(isset($rParcel)){
	if($rParcel!=99){
		$andParcelIn = " AND p.id_cat_parcel IN ($rParcel)";
	}else{
		$andParcelIn = " AND p.id_cat_parcel IN (1,2,3)";
	}
}
$sql2="SELECT 
    p.id_status, 
    s.status_desc, 
    COUNT(*) AS count 
    FROM package p 
    JOIN cat_status s ON p.id_status = s.id_status 
    WHERE 
        p.c_date BETWEEN '$f1' AND '$f2' 
        AND p.id_location IN ($id_location) 
        $andParcelIn 
    GROUP BY p.id_status, s.status_desc 
    ORDER BY p.id_status";
$rst = $db->select($sql2);
$tpm = 0;

// Recorrer el arreglo y sumar los valores de 'count'
foreach ($rst as $item) {
    $tpm += intval($item['count']); // Convertir a entero antes de sumar
}

// Avance de entrega hoy y meta del 95% (mismo cálculo que la tabla "Avance de entrega hoy";
// sigue su filtro de paquetería). Se usa en la tabla y en el bloque KPI.
//$current_date = date('Y-m-d');
$total_count = 0;
foreach ($rst as $item) {
    $total_count += intval($item['count']);
}
// Calcular paquetes pendientes (NO cuentan para la meta del 95%)
$pendientes = 0;
foreach ($rst as $item) {
    if (in_array($item['id_status'], [1,2,6,7,9,10,11])) {
        $pendientes += intval($item['count']);
    }
}
$entregados = $total_count - $pendientes;
$porcentajeEntregado = ($total_count > 0)
    ? round(($entregados / $total_count) * 100, 1)
    : 0;
$meta95 = ceil($total_count * 0.95);
$faltan95 = max(0, $meta95 - $entregados);

// ---------- KPI nuevos ----------
// Lecturas PRE-QR de hoy para la ubicación destino de la sesión (como el reporte pre_qr.php)
$rstPreQr = $db->select("SELECT COUNT(*) AS total, SUM(p.id_package IS NULL) AS sin_registrar
    FROM package_pre_qr q
    LEFT JOIN package p ON p.tracking = q.qr_code
    WHERE q.id_location_dest IN ($id_location)
    AND q.scan_date BETWEEN '".date('Y-m-d')." 00:00:00' AND '".date('Y-m-d')." 23:59:59'");
$kpiPreQr        = (int)($rstPreQr[0]['total'] ?? 0);
$kpiPreQrSinReg  = (int)($rstPreQr[0]['sin_registrar'] ?? 0);

// Paquetes con repartidores: Asignado (9), En Ruta (10) y Entrega fallida (11), como OnRoute (m2.php)
$rstRep = $db->select("SELECT COUNT(*) AS total,
    COUNT(DISTINCT p.assigned_user_id) AS repartidores,
    SUM(p.id_status = 11) AS fallidas
    FROM package p
    WHERE p.id_location IN ($id_location)
    AND p.id_status IN (9,10,11)");
$kpiRep          = (int)($rstRep[0]['total'] ?? 0);
$kpiRepUsuarios  = (int)($rstRep[0]['repartidores'] ?? 0);
$kpiRepFallidas  = (int)($rstRep[0]['fallidas'] ?? 0);
// Confirmados: $tPConfirm ya viene de includes/session.php (misma consulta que el ícono del topbar)
$kpiParcelTxt    = ['1' => 'J&T', '2' => 'IMILE', '3' => 'CNMEX'][(string)$rParcel] ?? 'Todas';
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
		<script src="<?php echo BASE_URL;?>/assets/js/libraries/pdfmake.min.js"></script>
		<script src="<?php echo BASE_URL;?>/assets/js/libraries/buttons.html5.min.js"></script>
		<link type="text/css" href="<?php echo BASE_URL;?>/assets/css/libraries/dataTables.checkboxes.css" rel="stylesheet"/>
		<script type="text/javascript" src="<?php echo BASE_URL;?>/assets/js/libraries/dataTables.checkboxes.min.js"></script>

        <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
        <script src="<?php echo BASE_URL;?>/assets/js/dashboard.js?version=<?php echo time(); ?>"></script>
        <style>
            /* Bloque KPI */
            .kpi-body { padding: 10px 12px; }
            .kpi-grupo { font-size: 12px; color: #777; margin: 2px 0 5px; }
            .kpi-fila { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; margin-bottom: 10px; }
            .kpi-fila:last-child { margin-bottom: 0; }
            .kpi-fila-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .kpi-doble { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 12px; }
            .kpi-doble .kpi-fila { margin-bottom: 0; }
            @media (max-width: 1199px) { .kpi-doble { grid-template-columns: minmax(0, 1fr); } .kpi-doble .kpi-fila { margin-bottom: 10px; } .kpi-doble > div:last-child .kpi-fila { margin-bottom: 0; } }
            .kpi { display: flex; align-items: center; gap: 10px; padding: 6px 10px; border: 1px solid #e5e5e5; border-radius: 8px; background: #fff; color: #333 !important; text-decoration: none !important; transition: transform .15s ease, border-color .15s ease; }
            .kpi:hover { transform: scale(1.03); border-color: #b5b5b5; }
            .kpi > i { font-size: 24px; width: 26px; text-align: center; }
            .kpi > span { display: flex; flex-direction: column; min-width: 0; line-height: 1.2; }
            .kpi-w { flex: 1; }
            .kpi-n { font-size: 20px; }
            .kpi-l { font-size: 13px; font-weight: 600; }
            .kpi small { font-size: 11px; color: #888; }
            .kpi-barra { display: block; height: 4px; margin-top: 4px; background: #eee; border-radius: 2px; overflow: hidden; }
            .kpi-barra > span { display: block; height: 4px; }
            @media (max-width: 576px) { .kpi-fila { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
            /* Productividad de hoy */
            .prod-totales { font-size: 14px; color: #555; }
            .prod-dot { display: inline-block; width: 10px; height: 10px; border-radius: 2px; margin-right: 3px; }
            .counter_no:hover,
            .counter_no:hover .couter_icon {
                transform: scale(1.05);
            }

            .counter_no:hover .couter_icon {
                color: #007bff; /* ejemplo: cambia color del ícono */
                transition: all 0.3s ease;
            }
        </style>
    </head>
    <body class="dashboard dashboard_1">
        <div class="full_container">
            <div class="inner_container">
                <?php include_once('sidebar.php');?>
                <div id="content">
                    <?php include_once('topbar.php');?>
                    <div class="midde_cont">
                        <div class="container-fluid">
                            <div class="row column_title"><br>
                                <!-- <div class="col-md-12">
                                    <div class="page_title">
                                        <h2>Dashboard</h2>
                                    </div>
                                </div> -->
                            </div>
                            <div class="row column1">
                                <!-- KPI: 3 filas (entrada, reparto, clientes). Los lugares vacíos quedan libres a propósito -->
                                <div class="col-md-12 col-lg-6 d-flex">
                                    <div class="card w-100 shadow-sm mb-4">
                                        <div class="card-header text-center bg-light">
                                            <h4 class="mb-0">KPI's</h4>
                                        </div>
                                        <div class="card-body kpi-body">
                                            <div class="kpi-grupo">Entrada de paquetes</div>
                                            <div class="kpi-fila">
                                                <a href="pre_qr.php" class="kpi" title="Lecturas QR de hoy con destino a esta ubicación">
                                                    <i class="fa fa-qrcode" style="color:#ffc107;"></i>
                                                    <span><b class="kpi-n"><?php echo $kpiPreQr; ?></b><span class="kpi-l">Lecturas QR</span><small>hoy · <?php echo $kpiPreQrSinReg; ?> sin registrar</small></span>
                                                </a>
                                                <a href="prereg.php" class="kpi" title="Preregistrados sin rotular">
                                                    <i class="fa fa-tags" style="color:#ff9800;"></i>
                                                    <span><b class="kpi-n"><?php echo $tpre; ?></b><span class="kpi-l">Sin rotular</span><small>preregistro</small></span>
                                                </a>
                                                <a href="packages.php" class="kpi" title="Nuevo, mensaje enviado, confirmado, error de mensaje, contactado y devolución en proceso">
                                                    <i class="fa fa-cubes" style="color:#03a9f4;"></i>
                                                    <span><b class="kpi-n"><?php echo $tpackages; ?></b><span class="kpi-l">En sucursal</span><small>por entregar</small></span>
                                                </a>
                                            </div>
                                            <!-- Reparto y Atención a clientes lado a lado (uno debajo del otro en pantallas medianas y celular) -->
                                            <div class="kpi-doble">
                                            <div>
                                            <div class="kpi-grupo">Reparto</div>
                                            <div class="kpi-fila kpi-fila-2">
                                                <a href="m2.php" class="kpi" title="Asignados, en ruta y entrega fallida (OnRoute)">
                                                    <i class="fa fa-truck" style="color:#673ab7;"></i>
                                                    <span><b class="kpi-n"><?php echo $kpiRep; ?></b><span class="kpi-l">Con repartidores</span><small><?php echo $kpiRepUsuarios; ?> repartidor(es) · <?php echo $kpiRepFallidas; ?> fallida(s)</small></span>
                                                </a>
                                                <a href="#frm-reports" class="kpi" title="Avance de entrega de hoy (<?php echo $kpiParcelTxt; ?>): meta 95%">
                                                    <i class="fa fa-bullseye" style="color:<?php echo $faltan95 > 0 ? '#e53935' : '#4caf50'; ?>;"></i>
                                                    <span class="kpi-w"><b class="kpi-n"><?php echo $faltan95; ?></b><span class="kpi-l">Faltan para el 95%</span><small><?php echo $porcentajeEntregado; ?>% entregado hoy · <?php echo htmlspecialchars($kpiParcelTxt); ?></small>
                                                    <span class="kpi-barra"><span style="width:<?php echo min(100, max(0, $porcentajeEntregado)); ?>%; background:<?php echo $porcentajeEntregado >= 95 ? '#4caf50' : '#ff9800'; ?>;"></span></span></span>
                                                </a>
                                            </div>
                                            </div>
                                            <div>
                                            <div class="kpi-grupo">Atención a clientes</div>
                                            <div class="kpi-fila kpi-fila-2">
                                                <a href="whatsapp.php" class="kpi" title="Mensajes de WhatsApp sin leer">
                                                    <i class="fa fa-whatsapp" style="color:#009688;"></i>
                                                    <span><b class="kpi-n"><?php echo $totalMensajeSinLeer; ?></b><span class="kpi-l">Mensajes nuevos</span><small>sin leer</small></span>
                                                </a>
                                                <a href="p_confirm.php" class="kpi" title="Paquetes confirmados por WhatsApp pendientes">
                                                    <i class="fa fa-check-circle" style="color:#4caf50;"></i>
                                                    <span><b class="kpi-n"><?php echo (int)$tPConfirm; ?></b><span class="kpi-l">Confirmados</span><small>por entregar</small></span>
                                                </a>
                                            </div>
                                            </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <!-- Productividad de hoy: rotulados y entregados por usuario en una sola gráfica -->
                                <div class="col-md-12 col-lg-6 d-flex">
                                    <div class="card w-100 shadow-sm mb-4">
<?php
$hoyProd = date('Y-m-d');

// Rotulados de hoy por usuario (consulta original de "P. Rotulados")
$andFechasrotulacion = " AND p.v_date BETWEEN '$hoyProd 00:00:00' AND '$hoyProd 23:59:59'";
$sql = "SELECT u.id, u.user, COUNT(p.id_package) AS rotulados_hoy
        FROM package p
        INNER JOIN users u ON u.id = p.v_user_id
        WHERE 1
        AND p.id_location IN ($id_location)
        $andFechasrotulacion
        GROUP BY u.id, u.user
        ORDER BY u.user";
$rstRot = $db->select($sql);
$tpr = array_sum(array_column($rstRot, 'rotulados_hoy'));

// Entregados de hoy por usuario (consulta original de "P. Entregados")
$andFechasLiberacion = " AND p.d_date BETWEEN '$hoyProd 00:00:00' AND '$hoyProd 23:59:59'";
$sql = "SELECT u.id, u.user, COUNT(p.id_package) AS entregados_hoy
        FROM package p
        INNER JOIN users u ON u.id = p.d_user_id
        WHERE p.id_status IN (3)
        AND p.id_location IN ($id_location)
        $andFechasLiberacion
        GROUP BY u.id, u.user
        ORDER BY u.user";
$resultados = $db->select($sql);
$tpe = array_sum(array_column($resultados, 'entregados_hoy'));

// Registrados hoy por usuario, separados: manual = formulario (id_type_mode 1), OCR (3); no incluye los de puppeteer (2)
$sql = "SELECT u.id, u.user, SUM(p.id_type_mode = 1) AS manuales_hoy, SUM(p.id_type_mode = 3) AS ocr_hoy
        FROM package p
        INNER JOIN users u ON u.id = p.c_user_id
        WHERE p.id_type_mode IN (1, 3)
        AND p.id_location IN ($id_location)
        AND p.c_date BETWEEN '$hoyProd 00:00:00' AND '$hoyProd 23:59:59'
        GROUP BY u.id, u.user
        ORDER BY u.user";
$rstMan = $db->select($sql);
$tpm_man = array_sum(array_column($rstMan, 'manuales_hoy'));
$tpm_ocr = array_sum(array_column($rstMan, 'ocr_hoy'));

// Se juntan los usuarios de las dos consultas; al que le falte un tipo se le pone 0
$prodUsuarios = [];
foreach ($rstRot as $r) {
    $prodUsuarios[$r['id']] = ['user' => $r['user'], 'rot' => (int)$r['rotulados_hoy'], 'ent' => 0, 'man' => 0, 'ocr' => 0];
}
foreach ($resultados as $r) {
    if (!isset($prodUsuarios[$r['id']])) {
        $prodUsuarios[$r['id']] = ['user' => $r['user'], 'rot' => 0, 'ent' => 0, 'man' => 0, 'ocr' => 0];
    }
    $prodUsuarios[$r['id']]['ent'] = (int)$r['entregados_hoy'];
}
foreach ($rstMan as $r) {
    if (!isset($prodUsuarios[$r['id']])) {
        $prodUsuarios[$r['id']] = ['user' => $r['user'], 'rot' => 0, 'ent' => 0, 'man' => 0, 'ocr' => 0];
    }
    $prodUsuarios[$r['id']]['man'] = (int)$r['manuales_hoy'];
    $prodUsuarios[$r['id']]['ocr'] = (int)$r['ocr_hoy'];
}
// Los más activos arriba (rotulados + entregados + manual + OCR); empate por nombre
uasort($prodUsuarios, function ($x, $y) {
    return (($y['rot'] + $y['ent'] + $y['man'] + $y['ocr']) <=> ($x['rot'] + $x['ent'] + $x['man'] + $x['ocr'])) ?: strcmp($x['user'], $y['user']);
});
$prodLbl = array_column($prodUsuarios, 'user');
$prodRot = array_column($prodUsuarios, 'rot');
$prodEnt = array_column($prodUsuarios, 'ent');
$prodMan = array_column($prodUsuarios, 'man');
$prodOcr = array_column($prodUsuarios, 'ocr');
// Alto según el número de usuarios, para que las barras no se encimen
$prodAlto = max(160, count($prodLbl) * 48 + 50);
?>
                                        <div class="card-header bg-light d-flex justify-content-between align-items-center flex-wrap">
                                            <h4 class="mb-0">Productividad de hoy</h4>
                                            <span class="prod-totales"><span class="prod-dot" style="background:#2196f3;"></span><b><?php echo $tpr; ?></b> rotulados &nbsp; <span class="prod-dot" style="background:#4caf50;"></span><b><?php echo $tpe; ?></b> entregados &nbsp; <span class="prod-dot" style="background:#ff9800;"></span><b><?php echo $tpm_man; ?></b> manual &nbsp; <span class="prod-dot" style="background:#9c27b0;"></span><b><?php echo $tpm_ocr; ?></b> OCR</span>
                                        </div>
                                        <div class="card-body d-flex flex-column">
                                            <!-- Llena el alto de la tarjeta (igual al bloque KPI); con muchos usuarios crece -->
                                            <div style="position: relative; width: 100%; flex: 1 1 auto; min-height: <?php echo (int)$prodAlto; ?>px;">
                                                <canvas id="cht_prod"></canvas>
                                            </div>
<script>
(function () {
    const lbl = <?php echo json_encode($prodLbl, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>;
    const rot = <?php echo json_encode($prodRot); ?>;
    const ent = <?php echo json_encode($prodEnt); ?>;
    const man = <?php echo json_encode($prodMan); ?>;
    const ocr = <?php echo json_encode($prodOcr); ?>;
    const canvas = document.getElementById('cht_prod');
    if (!lbl.length) {
        canvas.parentElement.outerHTML = '<p class="text-center" style="margin:60px 0;">Todavía no hay paquetes rotulados, entregados ni registrados a mano o por OCR hoy.</p>';
        return;
    }
    new Chart(canvas.getContext('2d'), {
        type: 'bar',
        data: {
            labels: lbl,
            datasets: [
                { label: 'Rotulados',  data: rot, backgroundColor: 'rgba(33,150,243,0.8)', borderColor: '#2196f3', borderWidth: 1, borderRadius: 3, maxBarThickness: 22 },
                { label: 'Entregados', data: ent, backgroundColor: 'rgba(76,175,80,0.8)',  borderColor: '#4caf50', borderWidth: 1, borderRadius: 3, maxBarThickness: 22 },
                { label: 'Manual',      data: man, backgroundColor: 'rgba(255,152,0,0.8)',  borderColor: '#ff9800', borderWidth: 1, borderRadius: 3, maxBarThickness: 22 },
                { label: 'OCR',        data: ocr, backgroundColor: 'rgba(156,39,176,0.8)', borderColor: '#9c27b0', borderWidth: 1, borderRadius: 3, maxBarThickness: 22 }
            ]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: function (context) {
                            return ' ' + context.parsed.x + ' ' + context.dataset.label.toLowerCase();
                        }
                    }
                }
            },
            scales: {
                x: { beginAtZero: true, ticks: { precision: 0 }, title: { display: true, text: 'Paquetes' } },
                y: { grid: { display: false } }
            }
        }
    });
})();
</script>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <!-- ---------- -->
                        <?php
                            $statusCounts = [];
                            $sql ="SELECT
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
                            $phonesWabaUnicos = $db->select($sql);
                        ?>
                        <div class="row graph margin_bottom_30">
                            <div class="col-md-8 col-lg-8">
                                <div class="white_shd full" style="display: block !important;">
                                    <div class="full graph_head">
                                        <div class="heading1 margin_0 w-100" style="text-align: center;">
                                            <form id="frm-reports" action="<?php echo BASE_URL;?>/dashboard.php" method="POST">
                                                <div class="row">
                                                    <div class="col-md-7">
                                                        <div class="form-group">
                                                            <h5 class="mb-0">
                                                                <?php echo "Avance de entrega hoy: " . $ultimoD ; ?>
                                                            </h5>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-3">
                                                        <div class="form-group">
                                                            <select name="rParcel" id="rParcel" class="form-control">
                                                                <option value="99" <?php echo ($rParcel==99) ? 'selected': ''; ?>>Todas</option>
                                                                <option value="1" <?php echo ($rParcel==1) ? 'selected': ''; ?>>J&T</option>
                                                                <option value="2" <?php echo ($rParcel==2) ? 'selected': ''; ?>>IMILE</option>
                                                                <option value="3" <?php echo ($rParcel==3) ? 'selected': ''; ?>>CNMEX</option>
                                                            </select>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-1"><br>
                                                        <div class="form-group" style="margin-top: -19px;">
                                                            <button type="submit" class="btn btn-success" title="Filtrar" data-dismiss="modal">Filtrar</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                    <div class="full graph_revenue" style="display: block !important;">
                                        <div class="row">
                                            <div class="col-12">
                                                <div class="content">
                                                    <div class="area_chart" style="padding:15px; text-align:left;">


                                                     <!-- ---------- chart -->
                                                     <div class="row">
                                                        <div class='col-md-6'>
                                                            <?php
                                                            // Avance al 95%: calculado arriba (se usa también en el bloque KPI)
                                                            // Crear la tabla HTML
                                                            echo "<table class='table table-striped table-bordered nowrap table-hover' cellspacing='0' style='width:100%'>";
                                                                echo "<tr>
                                                                        <td colspan='6'>
                                                                            <h6>Paquetes registrados el día $ultimoD, Total: <b>$total_count (100%)</b></h6><br>
                                                                            <h6>Entregados: <b>$entregados ($porcentajeEntregado%)</b></h6><br>
                                                                            <h6>Faltan para llegar al <b>95%: $faltan95 paquete(s)</b></h6>
                                                                        </td>
                                                                    </tr>";
                                                            echo "<tr><th>Estatus</th><th>Total</th><th>Porcentaje</th></tr>";

                                                            // Recorrer el arreglo y generar las filas de la tabla
                                                            foreach ($rst as $row) {
                                                                $p= round(((100/$tpm)*$row["count"]),2);
                                                                echo "<tr>";
                                                                echo "<td>" . $row["status_desc"] . "</td>";
                                                                echo "<td>" . $row["count"] . "</td>";
                                                                echo "<td>" . $p . "%</td>";
                                                                echo "</tr>";
                                                            }
                                                            echo "</table>";

                                                            $labels = [];
                                                            $data = [];
                                                            ?>
                                                        </div>
                                                        <div class='col-md-6'>
                                                            <canvas id="myChart"></canvas>
                                                            <?php
                                                                foreach ($rst as $item) {
                                                                $labels[] = $item['status_desc']; // Nombre del estado
                                                                $data[]   = (int)$item['count'];    // Cantidad (convertida a número)
                                                                }

                                                                // Convertir arrays PHP a JSON para JavaScript
                                                                $labelsJson = json_encode($labels);
                                                                $dataJson   = json_encode($data);
                                                            ?>
                                                            <script>
                                                                // Convertir los datos de PHP a JavaScript
                                                                const labels1     = <?php echo $labelsJson; ?>;
                                                                const dataValues1 = <?php echo $dataJson; ?>;

                                                                // Crear el gráfico con Chart.js
                                                                const ctx = document.getElementById('myChart').getContext('2d');
                                                                new Chart(ctx, {
                                                                type: 'pie', // Puedes cambiar a 'pie' o 'doughnut'
                                                                data: {
                                                                    labels: labels1,
                                                                    datasets: [{
                                                                        label: 'Total',
                                                                        data: dataValues1,
                                                                        backgroundColor: [
                                                                            'rgba(54, 162, 235, 0.6)',   // azul claro
                                                                            'rgba(75, 192, 192, 0.6)',   // verde agua
                                                                            'rgba(255, 99, 132, 0.6)',   // rojo rosado
                                                                            'rgba(255, 206, 86, 0.6)',   // amarillo
                                                                            'rgba(153, 102, 255, 0.6)',  // morado
                                                                            'rgba(255, 159, 64, 0.6)',   // naranja
                                                                            'rgba(60, 179, 113, 0.6)',   // verde medio
                                                                            'rgba(199, 199, 199, 0.6)'   // gris claro
                                                                        ],
                                                                        borderColor: [
                                                                            'rgba(54, 162, 235, 1)',   // azul claro
                                                                            'rgba(75, 192, 192, 1)',   // verde agua
                                                                            'rgba(255, 99, 132, 1)',   // rojo rosado
                                                                            'rgba(255, 206, 86, 1)',   // amarillo
                                                                            'rgba(153, 102, 255, 1)',  // morado
                                                                            'rgba(255, 159, 64, 1)',   // naranja
                                                                            'rgba(60, 179, 113, 1)',   // verde medio
                                                                            'rgba(199, 199, 199, 1)'   // gris claro
                                                                            ],
                                                                        borderWidth: 1
                                                                    }]
                                                                },
                                                                options: {
                                                                    responsive: true,
                                                                    plugins: {
                                                                        title: {
                                                                            display: true,          // Muestra el título
                                                                            text: 'Total: <?php echo $tpm; ?> paquetes',  // Título del gráfico
                                                                            font: {
                                                                                size: 18,           // Tamaño de la fuente
                                                                                family: 'Arial',     // Familia tipográfica
                                                                            },
                                                                            padding: 20             // Espaciado alrededor del título
                                                                        },
                                                                        legend: {
                                                                        position: 'top',      // Posición de la leyenda
                                                                        }
                                                                    },
                                                                    // Establecer la altura directamente
                                                                    maintainAspectRatio: false,
                                                                }
                                                                });
                                                            </script>
                                                        </div>
                                                    </div>
                                                    <!-- ---------- chart -->


                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-4 col-lg-4">
                                <?php
                                // Estatus de todos los mensajes en una sola consulta (antes: 2 consultas por mensaje)
                                $bestStatus = [];
                                if ($phonesWabaUnicos) {
                                    $cnx = $db->getConnection();
                                    $inWamid = implode(',', array_map(function ($m) use ($cnx) {
                                        return "'".$cnx->real_escape_string($m['message_id'])."'";
                                    }, $phonesWabaUnicos));
                                    $sqlWabaStatus = "SELECT message_id, status_name, id_status
                                        FROM waba_status
                                        WHERE message_id IN ($inWamid)";
                                    // Prioridad igual a ORDER BY FIELD(status_name,'read','delivered','sent'), id_status DESC:
                                    // failed/deleted (0) > read (1) > delivered (2) > sent (3); empate: id_status mayor
                                    $prio = ['read' => 1, 'delivered' => 2, 'sent' => 3];
                                    foreach ($db->select($sqlWabaStatus) as $ws) {
                                        $k = strtolower($ws['message_id']);
                                        $p = $prio[$ws['status_name']] ?? 0;
                                        $cur = $bestStatus[$k] ?? null;
                                        if ($cur === null || $p < $cur['p'] || ($p == $cur['p'] && $ws['id_status'] > $cur['id'])) {
                                            $bestStatus[$k] = ['p' => $p, 'id' => (int)$ws['id_status'], 'status' => $ws['status_name']];
                                        }
                                    }
                                }
                                foreach ($phonesWabaUnicos as $item) {
                                    $k = strtolower($item['message_id']);
                                    $statusName = isset($bestStatus[$k]) ? $bestStatus[$k]['status'] : 'Pendiente..';
                                    if (!isset($statusCounts[$statusName])) $statusCounts[$statusName] = 0;
                                    $statusCounts[$statusName]++;
                                }
                            ?>
                                <div class="white_shd full" style="display: block !important;">
                                    <div class="full graph_head">
                                        <div class="heading1 margin_0" style="text-align: center;">
                                            <h2>Estatus Mensajes Enviados Meta <br><?php echo count($phonesWabaUnicos); ?> - En Ruta</h2>
                                        </div>
                                    </div>
                                    <div class="full graph_revenue" style="display: block !important;">
                                        <div class="row">
                                            <div class="col-12">
                                                <?php
                                                    $labels = array_keys($statusCounts);
                                                    $data = array_values($statusCounts);
                                                ?>
                                                <div style="width: 100%; max-width: 600px; height: 300px;">
                                                    <canvas id="statusChart"></canvas>
                                                </div>
                                                <script>
                                                    // Datos pasados desde PHP
                                                    const labels     = <?php echo json_encode($labels, JSON_UNESCAPED_UNICODE); ?>;
                                                    const dataValues = <?php echo json_encode($data); ?>;

                                                    // Si no hay datos, mostrar mensaje
                                                    if (!labels || labels.length === 0) {
                                                        document.getElementById('statusChart').insertAdjacentHTML('afterend', '<p>No hay estatus para mostrar.</p>');
                                                    } else {
                                                        const ctx = document.getElementById('statusChart').getContext('2d');
                                                        

                                                        // Colores fijos por estatus
                                                        const statusColors = {
                                                            "sent":        "rgba(54, 162, 235, 0.7)",  // azul
                                                            "delivered":   "rgba(255, 205, 86, 0.7)",  // amarillo
                                                            "read":        "rgba(75, 192, 192, 0.7)",  // verde
                                                            "failed":      "rgba(255, 99, 132, 0.7)",  // rojo
                                                            "SIN ESTATUS": "rgba(201, 203, 207, 0.7)"  // gris
                                                        };

                                                        // Construir arrays de colores según los labels que vengan de PHP
                                                        const backgroundColors = labels.map(label => statusColors[label] || "rgba(153, 102, 255, 0.7)");
                                                        const borderColors     = labels.map(label => statusColors[label] ? statusColors[label].replace("0.7", "1") : "rgba(153, 102, 255, 1)");

                                                        // Crear gráfico
                                                        new Chart(ctx, {
                                                            type: 'bar',
                                                            data: {
                                                                labels: labels,
                                                                datasets: [{
                                                                    label: 'Cantidad por estatus',
                                                                    data: dataValues,
                                                                    backgroundColor: backgroundColors,
                                                                    borderColor: borderColors,
                                                                    borderWidth: 1
                                                                }]
                                                            },
                                                            options: {
                                                                responsive: true,
                                                                plugins: {
                                                                    legend: { display: false },
                                                                    tooltip: {
                                                                        callbacks: {
                                                                            label: function(context) {
                                                                                return ' ' + context.parsed.y + ' mensajes';
                                                                            }
                                                                        }
                                                                    }
                                                                },
                                                                scales: {
                                                                    y: {
                                                                        beginAtZero: true,
                                                                        ticks: { precision: 0 },
                                                                        title: { display: true, text: 'Cantidad' }
                                                                    },
                                                                    x: {
                                                                        title: { display: true, text: 'Estatus' }
                                                                    }
                                                                }
                                                            }
                                                        });
                                                    }
                                                    </script>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>
                        <!-- ---------- -->
                    </div>
                </div>
            </div>
        </div>
        <?php
            require_once('footer.php');
        ?>
    </body>
</html>