<?php
session_start();
define( '_VALID_MOS', 1 );
ini_set('display_errors',1);
error_reporting(E_ALL);

require_once('includes/configuration.php');
require_once('includes/DB.php');
$db = new DB(HOST,USERNAME,PASSWD,DBNAME,PORT,SOCKET);
require_once('includes/session.php');

$id_location = $_SESSION['uLocation'];

$packages  = [];
	$sql = "SELECT 
    wa.id_authorization,
    wa.id_package,
    wa.tracking,
    wa.phone,
    wa.id_location,
    wa.id_cat_parcel,
    wa.authorization_date,
    wa.template_message_id,
    cl.location_desc,
    cp.parcel AS parcel_desc,
    cc.contact_name AS receiver,
    cct.contact_type,
    p.c_date,
    p.folio,
    p.marker,
    p.address 
FROM waba_package_authorization wa 
INNER JOIN package p 
    ON p.id_package = wa.id_package 
LEFT JOIN cat_contact cc 
    ON cc.id_contact = p.id_contact 
LEFT JOIN cat_location cl 
    ON cl.id_location = wa.id_location 
LEFT JOIN cat_parcel cp 
    ON cp.id_cat_parcel = wa.id_cat_parcel 
LEFT JOIN cat_contact_type cct 
    ON cct.id_contact_type = cc.id_contact_type 
WHERE wa.id_location = $id_location 
AND wa.status = 1 
ORDER BY wa.authorization_date DESC";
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

         <script src="<?php echo BASE_URL;?>/assets/js/p_confirm.js?version=<?php echo time(); ?>"></script>
         <style>
            @media only screen and (max-width: 768px) {
                /* Liberar a todo el ancho; debajo, Excel y el buscador en una sola línea */
                #btn-liberar-seleccionados { width: 100%; height: 38px; }
                #tbl-p-confirm_wrapper .dt-buttons { float: left !important; width: auto; margin: 0 10px 8px 0; }
                #tbl-p-confirm_wrapper .dt-buttons .dt-button { margin: 0; }
                #tbl-p-confirm_filter {
                    float: none;
                    overflow: hidden;
                    margin: 0 0 8px;
                }
                #tbl-p-confirm_filter label {
                    display: flex;
                    align-items: center;
                    margin: 0;
                }
                #tbl-p-confirm_filter input[type="search"] {
                    flex: 1 1 0;
                    min-width: 0;
                }
                #tbl-p-confirm_filter #clear-search { margin-left: 6px; }

                /* Columna de casillas fija a la izquierda (encabezado y filas) */
                #tbl-p-confirm_wrapper table.dataTable > thead > tr > th:first-child,
                #tbl-p-confirm > tbody > tr > td:first-child:not(.dataTables_empty) {
                    position: sticky;
                    left: -1px; /* 1px de más para que no se asome texto en el borde */
                    z-index: 2;
                    padding-left: 10px !important;
                    padding-right: 10px !important;
                    text-align: center;
                    border-right: 1px solid #dee2e6;
                }
                /* Sin flechas de orden: se encimaban con la casilla */
                #tbl-p-confirm_wrapper table.dataTable > thead > tr > th:first-child::before,
                #tbl-p-confirm_wrapper table.dataTable > thead > tr > th:first-child::after { display: none !important; }
                /* Fondos sólidos para tapar lo que pasa por debajo */
                #tbl-p-confirm > tbody > tr { background-color: #fff; }
                #tbl-p-confirm > tbody > tr:nth-of-type(odd) { background-color: #f2f2f2; }
                #tbl-p-confirm > tbody > tr > td:first-child { background-color: inherit; }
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
                              <h2>Paquetes Pre Confirmados</h2>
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
                                 <div class="mb-3">
                                    <button type="button" id="btn-liberar-seleccionados" class="btn btn-success">
                                       <i class="fa fa-unlock"></i> Liberar seleccionados
                                    </button>
                                 </div>
                                 <table id="tbl-p-confirm" class="table table-striped table-hover" cellspacing="0" style="width:100%">
										<thead class="thead-dark">
											<tr>
												<th>
													<input type="checkbox" id="checkAll">
												</th>
												<th>ID</th>
												<th>Paquete</th>
												<th>Ubicación</th>
												<th>Guía</th>
												<th>Teléfono</th>
												<th>Receptor</th>
												<th>Fecha autorización</th>
												<th>Tipo</th>
												<th>ID autorización</th>
											</tr>
										</thead>
										<tbody>
										<?php foreach($packages as $d): ?>
											<tr>
												<td>
													<input 
														type="checkbox" 
														class="check-package" 
														value="<?php echo $d['id_package']; ?>"
													>
												</td>

												<td>
													<?php echo $d['id_package']; ?>
												</td>

												<td>
													<?php echo $d['parcel_desc']; ?>
												</td>

												<td>
													<?php echo $d['location_desc']; ?>
												</td>

												<td>
													<?php echo $d['tracking']; ?>
												</td>

												<td>
													<?php echo $d['phone']; ?>
												</td>

												<td>
													<?php echo $d['receiver']; ?>
												</td>

												<td>
													<?php echo $d['authorization_date']; ?>
												</td>

												<td>
													<?php echo $d['contact_type']; ?>
												</td>

												<td>
													<?php echo $d['id_authorization']; ?>
												</td>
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