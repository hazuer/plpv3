<?php
session_start();
define( '_VALID_MOS', 1 );

require_once('includes/configuration.php');
require_once('includes/DB.php');
$db = new DB(HOST,USERNAME,PASSWD,DBNAME,PORT,SOCKET);
require_once('includes/session.php');
$cnx = $db->getConnection();

// Filtros (mismos que la descarga de guías): ubicación destino = la de la sesión; por defecto el día de hoy
$pqF      = preQrFiltros($_POST, $cnx, $_SESSION['uLocation'] ?? '');
$pqFIni   = $pqF['fIni'];
$pqFFin   = $pqF['fFin'];
$pqParcel = $pqF['parcel'];
$pqUser   = $pqF['user'];
$pqGuia   = $pqF['guia'];
$where    = $pqF['where'];
$pqUbicacion = $fullSessionLocation[0]['location_desc'] ?? '';

$lecturas = $db->select("SELECT
		q.id_pre_qr,
		q.qr_code,
		cp.parcel,
		u.user,
		q.scan_date,
		p.id_package,
		p.folio,
		p.marker,
		p.c_date,
		cs.status_desc,
		cl.location_desc,
		cld.location_desc AS destino_desc,
		pt.id_package AS tmp_id
	FROM package_pre_qr q
	LEFT JOIN cat_parcel cp ON cp.id_cat_parcel = q.id_cat_parcel
	LEFT JOIN users u ON u.id = q.id_user
	LEFT JOIN package p ON p.tracking = q.qr_code
	LEFT JOIN cat_status cs ON cs.id_status = p.id_status
	LEFT JOIN cat_location cl ON cl.id_location = p.id_location
	LEFT JOIN cat_location cld ON cld.id_location = q.id_location_dest
	LEFT JOIN package_tmp pt ON pt.tracking = q.qr_code
	WHERE 1
	$where
	ORDER BY q.scan_date DESC, q.id_pre_qr DESC");

// Resumen
$totalLecturas = count($lecturas);
$enSistema     = 0;
$porParcel     = [];
$porUsuario    = [];
foreach ($lecturas as $l) {
	if (!empty($l['id_package'])) { $enSistema++; }
	$porParcel[$l['parcel']]  = ($porParcel[$l['parcel']] ?? 0) + 1;
	$porUsuario[$l['user']]   = ($porUsuario[$l['user']] ?? 0) + 1;
}
arsort($porUsuario);

// Usuarios que han hecho lecturas para esta ubicación (para el filtro)
$usuarios = $db->select("SELECT u.id, u.user
	FROM users u
	WHERE u.id IN (SELECT DISTINCT q.id_user FROM package_pre_qr q WHERE q.id_location_dest IN (".$pqF['locations']."))
	ORDER BY u.user");

$h = function ($t) { return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8'); };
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
		<style>
			.pre-qr-resumen .card-resumen { border-radius: 6px; padding: 10px 15px; margin-bottom: 15px; color: #fff; }
			.pre-qr-resumen .card-resumen h3 { margin: 0; font-size: 28px; font-weight: bold; color: #fff; }
			.pre-qr-resumen .card-resumen small { font-size: 13px; }
			.pre-qr-resumen .detalle { font-size: 13px; line-height: 1.6; }
			/* Pantallas anchas (celular en horizontal, tablet y escritorio): una sola línea, misma altura.
			   En celular vertical los acomoda assets/css/filtros-movil.css */
			@media only screen and (min-width: 768.02px) {
				#frm-pre-qr > .row { flex-wrap: nowrap; align-items: flex-end; gap: 10px; margin: 0 0 12px; }
				#frm-pre-qr > .row > div { flex: 0 0 auto; width: auto; max-width: none; padding: 0; }
				#frm-pre-qr > .row > .col-md-2 { flex: 1 1 0; min-width: 0; }
				#frm-pre-qr > .row > div > br { display: none; }
				#frm-pre-qr .form-group { margin-bottom: 0; }
				#frm-pre-qr .form-control,
				#frm-pre-qr .btn { height: 36px !important; }
			}
		</style>
         <link rel="stylesheet" href="<?php echo BASE_URL;?>/assets/css/filtros-movil.css?version=<?php echo time(); ?>"/>
      </head>
	<body class="dashboard dashboard_1">
      <div class="full_container">
         <div class="inner_container">
            <?php include_once('sidebar.php');?>
            <div id="content">
               <?php include_once('topbar.php');?>
               <div class="midde_cont">
                  <div class="container-fluid">
                    <div class="row column_title">
                        <div class="col-md-12">
                           <div class="page_title">
                              <h2>Lecturas QR</h2>
                           </div>
                        </div>
                     </div>
                     <div class="row">
                        <div class="col-md-12">
                           <div class="white_shd full margin_bottom_30">
                              <div class="table_section padding_infor_info">

								<form id="frm-pre-qr" class="filtros-movil" action="<?php echo BASE_URL;?>/pre_qr.php" method="POST">
									<div class="row">
										<div class="col-md-2">
											<div class="form-group">
												<label for="pqFIni"><b>Fecha Ini.:</b></label>
												<input type="date" class="form-control" name="pqFIni" id="pqFIni" value="<?php echo $h($pqFIni); ?>">
											</div>
										</div>
										<div class="col-md-2">
											<div class="form-group">
												<label for="pqFFin"><b>Fecha Fin:</b></label>
												<input type="date" class="form-control" name="pqFFin" id="pqFFin" value="<?php echo $h($pqFFin); ?>">
											</div>
										</div>
										<div class="col-md-2">
											<div class="form-group">
												<label for="pqParcel"><b>Paquetería:</b></label>
												<select name="pqParcel" id="pqParcel" class="form-control">
													<option value="99">Todas</option>
													<option value="1" <?php echo $pqParcel==1 ? 'selected' : ''; ?>>J&amp;T</option>
													<option value="2" <?php echo $pqParcel==2 ? 'selected' : ''; ?>>IMILE</option>
													<option value="3" <?php echo $pqParcel==3 ? 'selected' : ''; ?>>CNMEX</option>
												</select>
											</div>
										</div>
										<div class="col-md-2">
											<div class="form-group">
												<label for="pqUser"><b>Usuario:</b></label>
												<select name="pqUser" id="pqUser" class="form-control">
													<option value="99">Todos</option>
													<?php foreach ($usuarios as $u) { ?>
													<option value="<?php echo (int)$u['id']; ?>" <?php echo $pqUser==$u['id'] ? 'selected' : ''; ?>><?php echo $h($u['user']); ?></option>
													<?php } ?>
												</select>
											</div>
										</div>
										<div class="col-md-2 fm-completo">
											<div class="form-group">
												<label for="pqGuia"><b>Guía:</b></label>
												<input type="text" class="form-control" name="pqGuia" id="pqGuia" value="<?php echo $h($pqGuia); ?>" autocomplete="off" title="Al buscar una guía no se toman en cuenta las fechas">
											</div>
										</div>
										<div class="col-md-1"><br>
											<button type="submit" class="btn btn-success">Filtrar</button>
										</div>
										<div class="col-md-1"><br>
											<button id="btn-pq-hoy" type="button" class="btn btn-default">Hoy</button>
										</div>
									</div>
								</form>
								<div class="d-flex justify-content-between align-items-center flex-wrap" style="gap:10px;">
									<span><b>Ubicación destino:</b> <?php echo $h($pqUbicacion); ?> <small class="text-muted">(la de tu sesión; para ver otra, cámbiala en el menú)</small></span>
									<button id="btn-pq-descargar" type="button" class="btn btn-primary fm-boton"><i class="fa fa-download"></i> Descargar guías (<?php echo count($lecturas); ?>)</button>
								</div>
								<hr>

								<div class="row pre-qr-resumen">
									<div class="col-md-3">
										<div class="card-resumen" style="background:#673ab7;">
											<h3><?php echo $totalLecturas; ?></h3>
											<small>Lecturas <?php echo $pqGuia !== '' ? 'de la guía' : ($pqFIni === $pqFFin ? 'del '.date('d/m/Y', strtotime($pqFIni)) : 'del '.date('d/m/Y', strtotime($pqFIni)).' al '.date('d/m/Y', strtotime($pqFFin))); ?></small>
										</div>
									</div>
									<div class="col-md-3">
										<div class="card-resumen" style="background:#4caf50;">
											<h3><?php echo $enSistema; ?></h3>
											<small>Ya registradas en paquetes</small>
										</div>
									</div>
									<div class="col-md-3">
										<div class="card-resumen" style="background:#ff9800;">
											<h3><?php echo $totalLecturas - $enSistema; ?></h3>
											<small>Sin registrar en paquetes</small>
										</div>
									</div>
									<div class="col-md-3 detalle">
										<b>Por paquetería:</b>
										<?php echo $porParcel ? implode(' · ', array_map(function ($k, $v) use ($h) { return $h($k).': '.$v; }, array_keys($porParcel), $porParcel)) : '—'; ?><br>
										<b>Por usuario:</b>
										<?php echo $porUsuario ? implode(' · ', array_map(function ($k, $v) use ($h) { return $h($k).': '.$v; }, array_keys($porUsuario), $porUsuario)) : '—'; ?>
									</div>
								</div>

								<table id="tbl-pre-qr" class="table table-striped table-hover" cellspacing="0" style="width:100%">
									<thead class="thead-dark">
										<tr>
											<th>Guía</th>
											<th>Paquetería</th>
											<th>Ubicación destino</th>
											<th>Leyó</th>
											<th>Fecha lectura</th>
											<th>Puppeteer</th>
											<th>Fecha registro</th>
											<th>Folio</th>
											<th>Ubicación física</th>
											<th>Estatus</th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ($lecturas as $l) { ?>
										<tr>
											<td><?php echo $h($l['qr_code']); ?></td>
											<td><?php echo $h($l['parcel']); ?></td>
											<td><?php echo $h($l['destino_desc']); ?></td>
											<td><?php echo $h($l['user']); ?></td>
											<td data-order="<?php echo $h($l['scan_date']); ?>"><?php echo date('d/m/Y H:i:s', strtotime($l['scan_date'])); ?></td>
											<td><?php echo !empty($l['tmp_id'])
												? '<span class="badge badge-info">Sí</span>'
												: '<span class="badge badge-secondary">No</span>'; ?></td>
											<td><?php echo $h($l['c_date']); ?></td>
											<td><?php echo !empty($l['id_package']) ? '<span style="font-weight:bold; color:'.$h($l['marker']).'">'.$h($l['folio']).'</span>' : ''; ?></td>
											<td><?php echo !empty($l['id_package']) ? $h($l['location_desc']) : ''; ?></td>
											<td><?php echo $h($l['status_desc']); ?></td>
										</tr>
										<?php } ?>
									</tbody>
								</table>

                              </div>
                           </div>
                        </div>
                     </div>
                  </div>
               </div>
            </div>
         </div>
      </div>
      <?php require_once('footer.php'); ?>
      <script>
      $(document).ready(function () {
          $('#tbl-pre-qr').DataTable({
              language: {
                  search: 'Buscar:',
                  lengthMenu: 'Mostrar _MENU_ registros',
                  info: 'Mostrando _START_ a _END_ de _TOTAL_ registros',
                  infoEmpty: 'Mostrando 0 a 0 de 0 registros',
                  infoFiltered: '(filtrado de _MAX_ registros totales)',
                  zeroRecords: 'No se encontraron resultados',
                  emptyTable: 'No hay lecturas en este periodo',
                  paginate: { first: 'Primero', last: 'Último', next: 'Siguiente', previous: 'Anterior' }
              },
              order: [[4, 'desc']],
              lengthMenu: [[50, 100, 500, -1], [50, 100, 500, 'Todos']],
              pageLength: 100,
              scrollX: true,
              dom: 'Bfrtip',
              buttons: [{ extend: 'excel', title: 'Lecturas PRE-QR <?php echo $h($pqFIni.($pqFFin !== $pqFIni ? ' al '.$pqFFin : '')); ?>' }]
          });

          // Descarga de guías (códigos de barras en .zip) con los filtros aplicados en pantalla,
          // igual que Pre-Registro y Paquetes
          const pqFiltrosAplicados = <?php echo json_encode(['pqFIni' => $pqFIni, 'pqFFin' => $pqFFin, 'pqParcel' => $pqParcel, 'pqUser' => $pqUser, 'pqGuia' => $pqGuia], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
          const pqTotal = <?php echo (int)count($lecturas); ?>;
          $('#btn-pq-descargar').click(function () {
              if (pqTotal === 0) {
                  swal('Atención', 'No hay guías con los filtros aplicados', 'warning');
                  return;
              }
              swal({
                  title: 'Descargar guías',
                  text: `Se generarán ${pqTotal} código(s) de barras con los filtros aplicados.`,
                  icon: 'info',
                  buttons: { cancel: 'Cancelar', confirm: { text: 'Generar', value: true } }
              }).then(function (ok) {
                  if (!ok) return;
                  const formData = new FormData();
                  formData.append('option', 'createcbpreqr');
                  Object.keys(pqFiltrosAplicados).forEach(function (k) { formData.append(k, pqFiltrosAplicados[k]); });
                  $.ajax({
                      url: `${base_url}/controllers/packageController.php`,
                      type: 'POST',
                      data: formData,
                      cache: false,
                      contentType: false,
                      processData: false,
                      dataType: 'json',
                      beforeSend: function () {
                          swal({ title: 'Creando códigos', text: 'Espere por favor...', buttons: false, closeOnClickOutside: false });
                      }
                  })
                  .done(function (response) {
                      if (response.success !== 'true') {
                          swal('Atención', response.message || 'No se pudo generar la descarga', 'warning');
                          return;
                      }
                      const link = document.createElement('a');
                      link.href = `${base_url}/controllers/${response.zip}`;
                      link.download = response.zip;
                      document.body.appendChild(link);
                      link.click();
                      document.body.removeChild(link);
                      swal('Éxito!', `Descarga finalizada: ${response.total} guía(s)`, 'success');
                      // Se borra el .zip del servidor cuando el navegador ya lo descargó
                      setTimeout(function () {
                          const fd = new FormData();
                          fd.append('option', 'deleteZip');
                          fd.append('zipFile', response.zip);
                          $.ajax({ url: `${base_url}/controllers/packageController.php`, type: 'POST', data: fd, cache: false, contentType: false, processData: false });
                      }, 2500);
                  })
                  .fail(function () {
                      swal('Error', 'Error de conexión, vuelve a intentarlo', 'error');
                  });
              });
          });

          $('#btn-pq-hoy').click(function () {
              const hoy = '<?php echo date('Y-m-d'); ?>';
              $('#pqFIni, #pqFFin').val(hoy);
              $('#pqParcel, #pqUser').val('99');
              $('#pqGuia').val('');
              $('#frm-pre-qr').submit();
          });
      });
      </script>
   </body>
</html>
