<?php
$url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http");
$url .= "://".$_SERVER['HTTP_HOST'].$_SERVER['REQUEST_URI'];
$pagina = pathinfo(parse_url($url, PHP_URL_PATH), PATHINFO_FILENAME);
$display='initial';
if($pagina=='dashboard'){
   $display='none';
}

$getSelectCatalog = getSelectCatLocationAll();
$protocol  = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https://" : "http://";
// Host
$host = $_SERVER['HTTP_HOST'];

?>
<style>
/* Menú lateral: ligero zoom del icono al pasar el mouse */
#sidebar ul.components li a i {
   display: inline-block;
   transition: transform .2s ease;
}
#sidebar ul.components li a:hover i,
#sidebar ul.components li a:focus i {
   transform: scale(1.25);
}
@media (prefers-reduced-motion: reduce) {
   #sidebar ul.components li a i { transition: none; }
}
</style>
<!-- Mi perfil (se abre desde la foto / nombre del menú lateral) -->
<style>
#modal-profile .profile-photo-img { width:110px; height:110px; border-radius:50%; object-fit:cover; border:3px solid #e2e8f0; }
</style>
<div class="modal fade" id="modal-profile" tabindex="-1" role="dialog" aria-labelledby="modal-profile-title" aria-hidden="true">
   <div class="modal-dialog" role="document">
      <div class="modal-content">
         <div class="modal-header">
            <h3 class="modal-title" id="modal-profile-title">Mi perfil</h3>
            <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
         </div>
         <div class="modal-body" id="profile-modal-root">
            <?php include(__DIR__.'/modal/profile_form.php'); ?>
         </div>
         <div class="modal-footer" style="justify-content:space-between;">
            <a href="change_password.php" class="btn btn-link px-0"><i class="fa fa-key"></i> Cambiar contraseña</a>
            <div>
               <button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
               <button type="button" class="btn btn-primary" id="btn-save-profile-modal">Guardar</button>
            </div>
         </div>
      </div>
   </div>
</div>
<script src="<?php echo BASE_URL;?>/assets/js/profile.js?version=<?php echo time(); ?>"></script>
<script>
$(function () {
   // El modal se mueve al body para que ningún contenedor del layout lo tape
   $('#modal-profile').appendTo('body');
   const $root = $('#profile-modal-root');
   $('#btn-open-profile').on('click keypress', function (e) {
      if (e.type === 'keypress' && e.which !== 13) return;
      PlpProfile.init($root);
      $('#modal-profile').modal('show');
   });
   $('#btn-save-profile-modal').on('click', function () {
      const $btn = $(this).prop('disabled', true);
      PlpProfile.save($root).then(function (r) {
         $btn.prop('disabled', false);
         if (r.success !== 'true') { swal('Atención', r.message, 'warning'); return; }
         $('#modal-profile').modal('hide');
         swal(r.message, '', 'success');
      });
   });
});
</script>

<nav id="sidebar" class="active" style="display: none;">
   <div class="sidebar_blog_1">
      <div class="sidebar-header">
         <div class="logo_section">
            <a href="dashboard.php"><img id="profileImg" class="logo_icon img-responsive" src="images/logo/logo_icon.png" alt="#" /></a>
         </div>
      </div>
      <div class="sidebar_user_info">
         <div class="icon_setting"></div>
         <div class="user_profle_side" id="btn-open-profile" role="button" tabindex="0" title="Mi perfil" style="cursor:pointer;">
            <div class="user_img"><img class="img-responsive sidebar-user-photo" src="<?php echo htmlspecialchars($_SESSION['uPhoto'] ?? 'images/layout_img/user.jpg'); ?>" alt="Foto de perfil" style="object-fit:cover;" /></div>
            <div class="user_info">
               <h6 class="sidebar-user-name"><?php echo htmlspecialchars($_SESSION['uFullName'] ?? $_SESSION["uName"]);?></h6>
               <span class="sidebar-user-role" style="display:inline-block; font-size:11px; font-weight:600; color:#fff; background:rgba(255,255,255,.15); border-radius:10px; padding:1px 8px; margin-bottom:3px;"><?php echo htmlspecialchars($_SESSION['uRoleName'] ?? ''); ?></span>
               <p><?php echo $desc_loc?> <i class="fa fa-pencil" style="font-size:11px; opacity:.7;"></i></p>
            </div>
         </div>
      </div>
   </div>
   <div class="sidebar_blog_2">
      <h4>Panel</h4>
      <ul class="list-unstyled components">
         <?php if($_SESSION["uIdRole"]!=3){ ?>
         <li>
            <a href="dashboard.php" class="onclikload"><i class="fa fa-dashboard blue2_color"></i> <span>Dashboard</span></a>
         </li>
         <?php } ?>
         <li>
            <a href="packages.php" class="onclikload"><i class="fa fa-cubes blue1_color"></i> <span>Paquetes</span></a>
         </li>
         <?php if($_SESSION["uIdRole"]==1){ ?>
         <li>
            <a href="m1.php"><i class="fa fa-map purple_color"></i> <span>CedisMap</span></a>
         </li>
         <?php } ?>
         <li>
            <a href="m2.php"><i class="fa fa-truck purple_color"></i> <span>OnRoute</span></a>
         </li>
         <li>
            <a href="whatsapp.php" class="onclikload"><i class="fa fa-whatsapp green_color"></i> <span>WhatsApp</span></a>
         </li>
         <?php if($_SESSION["uIdRole"]!=3){ ?>
		 <li>
            <a href="reports.php" class="onclikload"><i class="fa fa-bar-chart purple_color"></i> <span>Reportes</span></a>
         </li>
         <li>
            <a href="contacts.php" class="onclikload"><i class="fa fa-users red_color"></i> <span>Contactos</span></a>
         </li>
         <?php } ?>
         <?php if($_SESSION["uIdRole"]==1){ ?>
         <li>
            <?php
            // Solicitudes de dispositivos pendientes (usuarios activos) para avisar al administrador
            $rstPendingDev = $db->select("SELECT COUNT(*) total FROM user_devices d INNER JOIN users u ON u.id = d.id_user WHERE d.status = 0 AND u.status = 1");
            $pendingDevices = (int)($rstPendingDev[0]['total'] ?? 0);
            ?>
            <a href="admin.php" class="onclikload"><i class="fa fa-gears  yellow_color"></i> <span>Admin</span>
               <?php if ($pendingDevices > 0) { ?><span class="badge badge-danger" title="Dispositivos pendientes de autorizar"><?php echo $pendingDevices; ?></span><?php } ?>
            </a>
         </li>
         <?php } ?>
         <li>
			   <a href="#" id="logoff"><i class="fa fa-sign-out orange_color"></i> <span>Salir</span></a>
		   </li>
      </ul>
   </div>
</nav>
