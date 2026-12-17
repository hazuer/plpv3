<?php
session_start();
define( '_VALID_MOS', 1 );

require_once('includes/configuration.php');
require_once('includes/DB.php');
$db = new DB(HOST,USERNAME,PASSWD,DBNAME,PORT,SOCKET);
require_once('includes/session.php');
require_once('includes/recordatorio.php');

// Administración: solo rol Administrador
if ((int)$_SESSION['uIdRole'] !== PLP_ROLE_ADMIN) {
	header('Location: '.BASE_URL.'/'.plpHomeByRole($_SESSION['uIdRole']));
	die();
}

$catRoles     = $db->select("SELECT id_role, role_name FROM cat_roles ORDER BY id_role");
$catLocations = $db->select("SELECT id_location, location_desc FROM cat_location ORDER BY id_location");
$sessionLocId = (int)explode(',', (string)($_SESSION['uLocation'] ?? ''))[0];
$rstBot       = $db->select("SELECT * FROM cat_location WHERE id_location = $sessionLocId");
$botEnabled   = (int)($rstBot[0]['enable_bot'] ?? 0) === 1;
$botLocation  = $rstBot[0]['location_desc'] ?? '';
$botNuevo     = (int)($rstBot[0]['bot_version'] ?? 1) === 2;
?>
<!DOCTYPE html>
<html lang="es-MX">
	<head>
	<?php include_once('head.php');?>
	<link href="<?php echo BASE_URL;?>/assets/css/libraries/jquery.dataTables.min.css" rel="stylesheet">
	<script src="<?php echo BASE_URL;?>/assets/js/libraries/jquery.dataTables.min.js"></script>
	<script>
		const meId = <?php echo (int)$_SESSION['uId']; ?>;
	</script>
	<script src="<?php echo BASE_URL;?>/assets/js/admin.js?version=<?php echo time(); ?>"></script>
	<style>
		#tbl-users td { vertical-align: middle; }
		#tbl-users .badge { font-size: 12px; font-weight: 600; }
		#tbl-users tr.user-inactive td { color: #94a3b8; }
		.user-actions { white-space: nowrap; }
		.user-actions .btn { padding: 2px 8px; margin: 1px; }
		.user-actions .btn i { color: inherit !important; }
		.user-actions .btn:hover i { color: #fff !important; }
		.pwd-temp-box { font-family: Consolas, monospace; font-size: 18px; letter-spacing: 1px; }
		.admin-toolbar { display:flex; gap:.75rem; align-items:center; flex-wrap:wrap; margin-bottom: 1rem; }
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
                     <div class="row column_title">
                        <div class="col-md-12">
                           <div class="page_title">
                              <h2>Administración <span id="users-count"></span></h2>
                           </div>
                        </div>
                     </div>
                     <div class="row">
                        <div class="col-md-12">
                           <div class="white_shd full margin_bottom_30" style="padding: 20px; display: block;">
                              <ul class="nav nav-tabs admin-tabs" role="tablist">
                                 <li class="nav-item">
                                    <a class="nav-link active" id="tab-users-link" data-toggle="tab" href="#tab-users" role="tab" aria-controls="tab-users" aria-selected="true"><i class="fa fa-users"></i> Usuarios</a>
                                 </li>
                                 <li class="nav-item">
                                    <a class="nav-link" id="tab-devices-link" data-toggle="tab" href="#tab-devices" role="tab" aria-controls="tab-devices" aria-selected="false"><i class="fa fa-mobile"></i> Dispositivos <span class="badge badge-danger" id="devices-pending-badge" style="display:none;"></span></a>
                                 </li>
                                 <li class="nav-item">
                                    <a class="nav-link" id="tab-schedules-link" data-toggle="tab" href="#tab-schedules" role="tab" aria-controls="tab-schedules" aria-selected="false"><i class="fa fa-clock-o"></i> Horarios CDI</a>
                                 </li>
                                 <li class="nav-item">
                                    <a class="nav-link" id="tab-bot-link" data-toggle="tab" href="#tab-bot" role="tab" aria-controls="tab-bot" aria-selected="false"><i class="fa fa-whatsapp"></i> Bot</a>
                                 </li>
                                 <li class="nav-item">
                                    <a class="nav-link" id="tab-reminders-link" data-toggle="tab" href="#tab-reminders" role="tab" aria-controls="tab-reminders" aria-selected="false"><i class="fa fa-bell-o"></i> Recordatorios</a>
                                 </li>
                              </ul>
                              <div class="tab-content pt-3">
                                 <div class="tab-pane fade show active" id="tab-users" role="tabpanel" aria-labelledby="tab-users-link">
                                    <div class="admin-toolbar">
                                       <button type="button" class="btn btn-primary" id="btn-add-user-main"><i class="fa fa-user-plus"></i> Nuevo usuario</button>
                                       <select class="form-control" id="flt-user-location" style="width:auto;" title="Sucursal predeterminada del usuario">
                                          <option value="">Todas las sucursales</option>
                                          <?php foreach ($catLocations as $loc) { ?>
                                          <option value="<?php echo (int)$loc['id_location']; ?>" <?php echo ((int)$loc['id_location'] === $sessionLocId) ? 'selected' : ''; ?>><?php echo htmlspecialchars($loc['location_desc']); ?></option>
                                          <?php } ?>
                                       </select>
                                       <div class="custom-control custom-checkbox">
                                          <input type="checkbox" class="custom-control-input" id="chk-show-inactive">
                                          <label class="custom-control-label" for="chk-show-inactive">Mostrar usuarios dados de baja</label>
                                       </div>
                                    </div>
                                    <table id="tbl-users" class="table table-striped table-bordered table-hover" style="width:100%">
                                       <thead>
                                          <tr>
                                             <th>Usuario</th>
                                             <th>Nombre</th>
                                             <th>Rol</th>
                                             <th>Sucursal</th>
                                             <th>Nacimiento</th>
                                             <th>Estatus</th>
                                             <th>Último acceso</th>
                                             <th>Acciones</th>
                                          </tr>
                                       </thead>
                                       <tbody></tbody>
                                    </table>
                                 </div>
                                 <div class="tab-pane fade" id="tab-devices" role="tabpanel" aria-labelledby="tab-devices-link">
                                    <div class="admin-toolbar">
                                       <label for="sel-device-filter" class="mb-0"><b>Mostrar:</b></label>
                                       <select id="sel-device-filter" class="form-control" style="width:auto;">
                                          <option value="0">Pendientes</option>
                                          <option value="1">Autorizados</option>
                                          <option value="2">Bloqueados</option>
                                          <option value="all">Todos</option>
                                       </select>
                                       <small class="text-muted">Usuarios de CDI y repartidores: máximo <?php echo PLP_MAX_DEVICES; ?> dispositivos autorizados. Un equipo compartido se autoriza para cada usuario.</small>
                                    </div>
                                    <table id="tbl-devices" class="table table-striped table-bordered table-hover" style="width:100%">
                                       <thead>
                                          <tr>
                                             <th>Estado</th>
                                             <th>Usuario</th>
                                             <th>Dispositivo</th>
                                             <th>Compartido con</th>
                                             <th>Solicitud</th>
                                             <th>Último acceso</th>
                                             <th>Acciones</th>
                                          </tr>
                                       </thead>
                                       <tbody></tbody>
                                    </table>
                                 </div>
                                 <div class="tab-pane fade" id="tab-schedules" role="tabpanel" aria-labelledby="tab-schedules-link">
                                    <p class="text-muted mb-3">Horario de atención del CDI de tu sesión actual (cámbialo con el selector de ubicación de la barra superior). Lo usa el bot de WhatsApp para responder "¿a qué hora abren?" y en el recordatorio de las 24 horas. Un día sin marcar se informa como <b>cerrado</b>.</p>
                                    <div class="row" id="schedules-container"></div>
                                 </div>
                                 <div class="tab-pane fade" id="tab-bot" role="tabpanel" aria-labelledby="tab-bot-link">
                                    <p class="text-muted mb-3">Bot de WhatsApp del CDI de tu sesión actual (cámbialo con el selector de ubicación de la barra superior).</p>
                                    <div class="admin-toolbar">
                                       <b><?php echo htmlspecialchars($botLocation); ?></b>
                                       <span id="bot-status" class="badge <?php echo $botEnabled ? 'badge-success' : 'badge-secondary'; ?>" style="font-size:13px;"><?php echo $botEnabled ? 'Bot activo' : 'Bot inactivo'; ?></span>
                                       <button type="button" id="onOffBot" class="btn <?php echo $botEnabled ? 'btn-danger' : 'btn-success'; ?>" data-enable="<?php echo $botEnabled ? 1 : 0; ?>" data-location="<?php echo $sessionLocId; ?>"><?php echo $botEnabled ? 'Desactivar Bot' : 'Activar Bot'; ?></button>
                                    </div>
                                    <div class="admin-toolbar">
                                       <b>Respuestas</b>
                                       <span id="bot-version-status" class="badge <?php echo $botNuevo ? 'badge-success' : 'badge-secondary'; ?>" style="font-size:13px;"><?php echo $botNuevo ? 'Bot nuevo' : 'Bot clásico'; ?></span>
                                       <button type="button" id="btn-bot-version" class="btn <?php echo $botNuevo ? 'btn-default' : 'btn-success'; ?>" data-version="<?php echo $botNuevo ? 2 : 1; ?>" data-location="<?php echo $sessionLocId; ?>"><?php echo $botNuevo ? 'Volver al bot clásico' : 'Usar bot nuevo'; ?></button>
                                    </div>
                                    <p class="text-muted">El bot nuevo contesta directo con el estatus real del paquete, se calla 12 horas cuando responde una persona y marca con <b>Atender</b> los chats que necesitan ayuda. El cambio solo aplica a esta ubicación.</p>
                                 </div>
                                 <div class="tab-pane fade" id="tab-reminders" role="tabpanel" aria-labelledby="tab-reminders-link" data-location="<?php echo $sessionLocId; ?>">
                                    <p class="text-muted mb-3">Envía ahora el recordatorio de recolección de J&amp;T solo a los clientes de <b><?php echo htmlspecialchars($botLocation); ?></b> (cambia de ubicación con el selector de la barra superior).
                                       Solo aparecen quienes escribieron en las últimas 24 horas, porque a los demás WhatsApp les rechaza el mensaje.
                                       <?php echo in_array($sessionLocId, RECORDATORIO_AUTO_LOCS, true)
                                          ? 'El envío automático diario sigue activo y no repite a quien ya se lo mandaste desde aquí.'
                                          : 'Esta ubicación no está en el envío automático diario.'; ?></p>
                                    <div class="admin-toolbar">
                                       <button type="button" class="btn btn-success" id="btn-send-reminders" disabled><i class="fa fa-paper-plane"></i> <span>Enviar recordatorios</span></button>
                                       <button type="button" class="btn btn-outline-danger" id="btn-stop-reminders" style="display:none;">Detener</button>
                                       <button type="button" class="btn btn-outline-secondary" id="btn-reload-reminders"><i class="fa fa-refresh" style="color:inherit !important;"></i> Actualizar</button>
                                    </div>
                                    <div class="alert alert-warning py-2" id="reminders-notice" style="display:none;"></div>
                                    <div class="progress mb-2" id="reminders-progress" style="display:none; height:8px;"><div class="progress-bar bg-success" style="width:0;"></div></div>
                                    <p id="reminders-summary" class="mb-2" role="status"></p>
                                    <div class="table-responsive" style="max-height:60vh;">
                                       <table id="tbl-reminders" class="table table-striped table-bordered table-sm mb-0">
                                          <thead><tr><th>Teléfono</th><th>Nombre</th><th>Guías</th><th>Resultado</th></tr></thead>
                                          <tbody></tbody>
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
         </div>
      </div>

      <!-- Modal alta / edición de usuario -->
      <div class="modal fade" id="modal-user" tabindex="-1" role="dialog" aria-labelledby="modal-user-title" aria-hidden="true">
         <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
               <div class="modal-header">
                  <h3 class="modal-title" id="modal-user-title">Usuario</h3>
                  <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
               </div>
               <div class="modal-body">
                  <form id="form-user" onsubmit="return false;" autocomplete="off">
                     <input type="hidden" id="u-id" value="0">
                     <div class="row">
                        <div class="col-md-6 form-group">
                           <label for="u-first-name"><b>Nombre(s) *</b></label>
                           <input type="text" class="form-control" id="u-first-name" maxlength="60" placeholder="Ej. Isidoro">
                        </div>
                        <div class="col-md-6 form-group">
                           <label for="u-last-name"><b>Apellidos *</b></label>
                           <input type="text" class="form-control" id="u-last-name" maxlength="60" placeholder="Ej. Cornelio Landa">
                        </div>
                        <div class="col-md-6 form-group">
                           <label for="u-username"><b>Usuario *</b></label>
                           <div class="input-group">
                              <input type="text" class="form-control" id="u-username" maxlength="25" placeholder="Se genera del nombre">
                              <div class="input-group-append">
                                 <button class="btn btn-outline-secondary" type="button" id="btn-suggest-username" title="Generar de nuevo"><i class="fa fa-refresh"></i></button>
                              </div>
                           </div>
                           <small class="form-text text-muted" id="u-username-help"></small>
                        </div>
                        <div class="col-md-6 form-group">
                           <label for="u-birth-date"><b>Fecha de nacimiento</b></label>
                           <input type="date" class="form-control" id="u-birth-date" max="<?php echo date('Y-m-d'); ?>">
                           <small class="form-text text-muted">Si falta, el usuario la captura al entrar.</small>
                        </div>
                        <div class="col-md-6 form-group">
                           <label for="u-role"><b>Rol *</b></label>
                           <select class="form-control" id="u-role">
                              <?php foreach ($catRoles as $r) { ?>
                                 <option value="<?php echo (int)$r['id_role']; ?>"><?php echo htmlspecialchars($r['role_name']); ?></option>
                              <?php } ?>
                           </select>
                        </div>
                        <div class="col-md-6 form-group">
                           <label for="u-location"><b>Sucursal predeterminada *</b></label>
                           <select class="form-control" id="u-location">
                              <?php foreach ($catLocations as $l) { ?>
                                 <option value="<?php echo (int)$l['id_location']; ?>" <?php echo ((int)$l['id_location'] === (int)$_SESSION['uLocationDefault']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($l['location_desc']); ?></option>
                              <?php } ?>
                           </select>
                        </div>
                        <div class="col-md-12 form-group" id="u-password-group">
                           <label for="u-password"><b>Contraseña temporal *</b></label>
                           <div class="input-group">
                              <input type="text" class="form-control pwd-temp-box" id="u-password" maxlength="64">
                              <div class="input-group-append">
                                 <button class="btn btn-outline-secondary" type="button" id="btn-gen-password"><i class="fa fa-random"></i> Generar</button>
                              </div>
                           </div>
                           <small class="form-text text-muted">Mínimo 8 caracteres con mayúscula, minúscula, número y carácter especial. El usuario deberá cambiarla en su primer acceso.</small>
                        </div>
                     </div>
                  </form>
               </div>
               <div class="modal-footer">
                  <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                  <button type="button" class="btn btn-primary" id="btn-save-user">Guardar</button>
               </div>
            </div>
         </div>
      </div>


      <!-- Modal autorizar / renombrar dispositivo -->
      <div class="modal fade" id="modal-device" tabindex="-1" role="dialog" aria-labelledby="modal-device-title" aria-hidden="true">
         <div class="modal-dialog" role="document">
            <div class="modal-content">
               <div class="modal-header">
                  <h3 class="modal-title" id="modal-device-title">Autorizar dispositivo</h3>
                  <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
               </div>
               <div class="modal-body">
                  <input type="hidden" id="d-id" value="0">
                  <input type="hidden" id="d-mode" value="authorize">
                  <table class="table table-sm mb-3">
                     <tr><th style="width:40%;">Usuario</th><td id="d-user"></td></tr>
                     <tr><th>Navegador / sistema</th><td id="d-browser"></td></tr>
                     <tr><th>Solicitud</th><td id="d-request"></td></tr>
                     <tr><th>IP</th><td id="d-ip"></td></tr>
                     <tr><th>Compartido con</th><td id="d-shared"></td></tr>
                  </table>
                  <div class="alert alert-warning py-2" id="d-old-request" style="display:none;">Este usuario tiene una solicitud más reciente desde otro dispositivo. Revisa que sea el correcto.</div>
                  <div class="alert alert-danger py-2" id="d-limit" style="display:none;"></div>
                  <label for="d-name"><b>Nombre del dispositivo *</b></label>
                  <input type="text" class="form-control" id="d-name" maxlength="100" placeholder='Ej. "Celular Samsung A54 de Karen" o "PC Mostrador Zacatepec"'>
               </div>
               <div class="modal-footer">
                  <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                  <button type="button" class="btn btn-success" id="btn-save-device">Autorizar</button>
               </div>
            </div>
         </div>
      </div>

      <!-- Modal restablecer contraseña -->
      <div class="modal fade" id="modal-reset" tabindex="-1" role="dialog" aria-labelledby="modal-reset-title" aria-hidden="true">
         <div class="modal-dialog" role="document">
            <div class="modal-content">
               <div class="modal-header">
                  <h3 class="modal-title" id="modal-reset-title">Restablecer contraseña</h3>
                  <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
               </div>
               <div class="modal-body">
                  <input type="hidden" id="r-id" value="0">
                  <p>Usuario: <strong id="r-username"></strong></p>
                  <label for="r-password"><b>Contraseña temporal</b></label>
                  <div class="input-group">
                     <input type="text" class="form-control pwd-temp-box" id="r-password" maxlength="64">
                     <div class="input-group-append">
                        <button class="btn btn-outline-secondary" type="button" id="btn-gen-reset"><i class="fa fa-random"></i> Generar</button>
                     </div>
                  </div>
                  <small class="form-text text-muted">Se cerrarán sus sesiones abiertas y deberá cambiarla al entrar. Entrégasela al usuario.</small>
               </div>
               <div class="modal-footer">
                  <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                  <button type="button" class="btn btn-warning" id="btn-save-reset">Restablecer</button>
               </div>
            </div>
         </div>
      </div>

      <?php require_once('footer.php'); ?>
   </body>
</html>
