<?php
session_start();
define( '_VALID_MOS', 1 );

require_once('includes/configuration.php');
require_once('includes/DB.php');
$db = new DB(HOST,USERNAME,PASSWD,DBNAME,PORT,SOCKET);
require_once('includes/session.php');
$id_location = $_SESSION['uLocation'];

$sql="SELECT 
		cc.phone,
		IF((SELECT count(cc1.contact_name) FROM cat_contact cc1 WHERE cc1.phone = cc.phone AND cc1.id_location IN($id_location) AND cc1.id_contact_status IN (1))=1,
			(SELECT cc2.contact_name FROM cat_contact cc2 WHERE cc2.phone = cc.phone AND cc2.id_location IN($id_location) AND cc2.id_contact_status IN (1) limit 1),
			CONCAT((SELECT cc3.contact_name FROM cat_contact cc3 WHERE cc3.phone = cc.phone AND cc3.id_location IN($id_location) AND cc3.id_contact_status IN (1) LIMIT 1),' <b>+',(SELECT count(cc4.contact_name) FROM cat_contact cc4 WHERE cc4.phone = cc.phone AND cc4.id_location IN($id_location) AND cc4.id_contact_status IN (1))-1,'</b>')
		) AS main_name,
		COUNT(p.tracking) AS total_p,
		GROUP_CONCAT(p.tracking) AS trackings,
		GROUP_CONCAT(p.folio) AS folios,
		GROUP_CONCAT(p.id_package) AS ids 
		FROM package p 
		INNER JOIN cat_contact cc ON cc.id_contact=p.id_contact 
		WHERE 
		p.id_location IN ($id_location) 
		AND p.id_status IN (1,2,5,7) 
		GROUP BY cc.phone, main_name 
HAVING COUNT(p.tracking) > 1 
ORDER BY total_p DESC";
$packages = $db->select($sql);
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

        <script src="<?php echo BASE_URL;?>/assets/js/grouped.js?version=<?php echo time(); ?>"></script>
      </head>
	<body class="dashboard dashboard_1">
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
                              <h2>Usuarios y Paquetes Agrupados</h2>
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
                                    <table id="tbl-inspect" class="table table-striped table-bordered nowrap table-hover" cellspacing="0" style="width:100%">
                                        <thead>
                                            <tr>
                                                <th>phone</th>
                                                <th>main_name</th>
                                                <th>total_p</th>
                                                <th>folios</th>
                                                <th>trackings</th>
                                                <th>ids</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach($packages as $d): ?>
                                                <tr>
                                                <td><?php echo $d['phone']; ?></td>
                                                <td><?php echo $d['main_name']; ?></td>
                                                <td>
                                                <?php 
                                                    // Dividir el string en un array
                                                    $array = explode(',', $d['trackings']);
                                                    // Contadores
                                                    $countJMX   = 0;
                                                    $countCN    = 0;
                                                    $countImile = 0;

                                                    // Recorrer el array y contar los que comienzan con "JMX" y los demás
                                                    foreach ($array as $item) {
                                                        if (strpos($item, 'JMX') === 0) {
                                                            $countJMX++;
                                                        }else if (strpos($item, 'CNMEX') === 0) {
                                                            $countCN++;
                                                        } else {
                                                            $countImile++;
                                                        }
                                                    }
                                                    ?>
                                                    <span class="badge badge-pill badge-info btn-pull-realise" style="cursor: pointer;" title="Liberar Paquetes" data-tpaquetes="<?php echo $d['total_p']; ?>" data-tphone="<?php echo $d['phone']; ?>" data-tname="<?php echo $d['main_name']; ?>" data-tids="<?php echo $d['ids']; ?>" data-tjt="<?php echo $countJMX; ?>" data-timile="<?php echo $countImile; ?>">
                                                        <?php if($countJMX>0){echo "JT:".$countJMX.","; }?> <?php if($countCN>0){echo " CN:".$countCN.","; }?> <?php if($countImile>0){echo " IM:".$countImile.","; }?> TOTAL: <?php echo $d['total_p']; ?>
                                                    </span>

                                                </td>
                                                <td><?php
                                                    $folios_array = explode(",", $d['folios']);
                                                    rsort($folios_array);
                                                    $texto_folios_ordenados = implode(",", $folios_array);
                                                    echo $texto_folios_ordenados; // Mostrar los folios ordenados
                                                ?></td>
                                                <td><?php 
                                                    $guias_array = explode(",", $d['trackings']);
                                                    rsort($guias_array);
                                                    $texto_guias_ordenados = implode(",", $guias_array);
                                                    echo $texto_guias_ordenados; // Mostrar los folios ordenados
                                                ?></td>
                                                <td><?php echo $d['ids']; ?></td>
                                                </tr>
                                            <?php endforeach; ?>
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
		require_once('footer.php');
      ?>
   </body>
</html>