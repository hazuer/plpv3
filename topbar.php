<style>
.full {
    display: flex;
    align-items: center;
}
.logo_section {
    margin-right: 20px;
}
.left_topbar {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-right: auto; /* Empuja lo demás a la derecha */
}
.search_input {
    padding: 6px 12px;
    border: 1px solid #ccc;
    border-radius: 20px;
    font-size: 14px;
    outline: none;
    transition: all 0.3s ease;
}
.search_input:focus {
    border-color: #03a9f4;
    box-shadow: 0 0 5px rgba(3,169,244,0.4);
}
/* Celular: todo en una sola fila (botones más angostos e iconos más juntos) */
@media (max-width: 576px) {
    .topbar .full { flex-wrap: nowrap; }
    .topbar .sidebar_toggle { padding: 14px 14px 13px; flex: 0 0 auto; }
    .left_topbar { gap: 0; flex: 0 0 auto; margin-right: auto; }
    .left_topbar .icon_info ul.user_profile_dd { margin: 0 0 0 6px; }
    .left_topbar .icon_info ul.user_profile_dd > li { padding: 12px 12px; }
    .left_topbar .icon_info ul.user_profile_dd > li span { padding: 0; }
    .left_topbar .icon_info ul.user_profile_dd li > a::after { display: none; }
    .right_topbar { margin: 0 4px 0 0 !important; flex: 0 1 auto; min-width: 0; }
    .right_topbar .icon_info ul:first-child { display: flex; flex-wrap: nowrap; }
    .right_topbar .icon_info ul li { width: 28px; margin: 15px 0 0 1px; }
    .right_topbar .icon_info span.badge { font-size: 9px; line-height: 13px; width: 16px; height: 16px; padding: 1px 3px; top: -6px; right: -4px; }
}
/* Pantallas muy angostas: el pastel del cumpleaños se oculta (el aviso sigue saliendo) */
@media (max-width: 359px) {
    .right_topbar .birthday-reminder { display: none; }
}
</style>
<div class="topbar">
    <nav class="navbar navbar-expand-lg navbar-light">
        <div class="full">
            <button type="button" id="sidebarCollapse" class="sidebar_toggle">
                <i class="fa fa-chevron-right"></i>
            </button>

            <!-- Logo -->
            <!--<div class="logo_section">
                <a href="index.html"><img class="img-responsive" src="images/logo/logo.png" alt="#" /></a>
            </div>
            -->
            <?php
            $colorActiveMenu = '';
            $nameOptionMenu      = '';
            if($pagina=='packages' || $pagina=='inventory'){ $colorActiveMenu="#2196f3"; $nameOptionMenu='Paquetes'; }

            // Bot de la ubicación actual: lo administran Administrador (1) y Operador CEDIS (2)
            $canManageBot = in_array((int)$_SESSION["uIdRole"], [1, 2], true);
            $enable_bot = 0;
            if($canManageBot && ($pagina=='packages' || $pagina=='inventory' || $pagina=='admin')){
                $idBotLocation = (int)$_SESSION['uLocation'];
                $rstBot = $db->select("SELECT enable_bot FROM cat_location WHERE id_location = $idBotLocation");
                $enable_bot = (int)($rstBot[0]['enable_bot'] ?? 0);
            }
            $text_enable_bot = ($enable_bot==1) ? "Desactivar Bot" : "Activar Bot";
            if($pagina=='whatsapp' || $pagina=='status_meta' || $pagina=='admin_templates' || $pagina=='p_confirm'){$colorActiveMenu="#009688"; $nameOptionMenu='WhatsApp'; }
            if($pagina=='reports' || $pagina=='reportspe'|| $pagina=='prereg' || $pagina=='audit' || $pagina=='grouped' || $pagina=='pre_qr'){ $colorActiveMenu="#673ab7"; $nameOptionMenu='Reportes'; }
            if($pagina=='contacts'){ $colorActiveMenu="#e91e63"; $nameOptionMenu='Contactos'; }
            if($pagina=='admin'){ $colorActiveMenu="#ff9800"; $nameOptionMenu='Admin'; }
            ?>
            <div class="left_topbar" style="margin-left:0px;">
                <div class="icon_info">
                <?php if($_SESSION["uIdRole"]!=3){ ?>
                    <ul class="user_profile_dd" style="display: <?php echo $display; ?>">
                        <li style="background-color: <?php echo $colorActiveMenu;?> !important;"> <!-- #15283c !important -->
                            <a class="dropdown-toggle" data-toggle="dropdown">
                                <span class="xname_user"><i class="fa fa-bars"></i> <span id="name_user"><?php echo $nameOptionMenu;?></span></span>
                            </a>
                            <div class="dropdown-menu">
                                <?php
                                if($pagina=='packages'){
                                ?>
                                    <a href="packages.php"><span>Paquetes</span></a>
                                	<a href="#" id="btn-add-package"><span>Nuevo paquete</span></a>
                                    <?php if($host==NAME_HOST_LOCAL){?>
                                    <a href="#" id="btn-template"><span>Plantilla de bot</span></a>
									<a href="#" id="btn-bot"><span>Crear bot</span></a>
									<a href="handler.php"><span>Envio manual</span></a>
                                    <?php }?>
                                    <a href="#" id="btn-folio"><span>Folio</span></a>
                                    <a href="#" id="btn-ocurre"><span>Crear código barras</span></a>
                                    <a href="#" id="btn-sync"><span>Guías no liberadas</span></a>
                                <?php
                                }
                                if($pagina=='inventory'){
                                ?>
                                    <a href="packages.php"><span>Paquetes</span></a>
                                <?php
                                }
                                if(($pagina=='packages' || $pagina=='inventory') && $canManageBot){
                                ?>
                                    <a href="inventory.php"><span>Inventario</span></a>
                                    <a href="#" id="onOffBot" data-enable="<?php echo $enable_bot; ?>"><span><?php echo $text_enable_bot; ?></span></a>
                                <?php
                                }
                                if($pagina=='whatsapp' || $pagina=='status_meta' || $pagina=='admin_templates' || $pagina=='p_confirm'){
                                ?>
                                 	<!--mesajes-->
									<a href="whatsapp.php"><span>Chats</span></a>
                                    <a href="#" id="new-template"><span>Nueva plantilla meta</span></a>
                                    <a href="admin_templates.php"><span>Admin plantillas meta</span></a>
									<a href="#" id="waba-template"><span>Envío de mensajes meta</span></a>
                                    <a href="status_meta.php"><span>Estatus mensajes enviados</span></a>
                                    <a href="p_confirm.php"><span>Confirmación de paquetes</span></a>
                                <?php
                                }
                                 if($pagina=='reports' || $pagina=='reportspe'|| $pagina=='prereg' || $pagina=='audit' || $pagina=='grouped' || $pagina=='pre_qr'){
                                    ?>
                                    <a href="reports.php"><span>Reporte personalizado</span></a>
									<a href="reportspe.php"><span>Porcentaje entrega</span></a>
                                    <a href="pre_qr.php"><span>Lecturas QR</span></a>
									<a href="prereg.php"><span>Sin rotular</span></a>
									<a href="audit.php"><span>Auditoria</span></a>
                                    <a href="grouped.php"><span>Agrupados</span></a>
                                <?php
                                }
                                if($pagina=='contacts'){
                                ?>
                                 	<a href="#" id="btn-add-contact"><span>Nuevo contacto</span></a>
                                <?php 
								}
                                if($pagina=='admin'){
								?>
                                 <a href="admin.php"><span>Usuarios</span></a>
                                 <a href="#" id="btn-add-user"><span>Nuevo usuario</span></a>
                                 <a href="#" id="onOffBot" data-enable="<?php echo $enable_bot; ?>"><span><?php echo $text_enable_bot; ?></span></a>
                                 <!-- <a href="dashboard.html"><span>Cambiar estatus</span></a>
                                 <a href="dashboard.html"><span>Cambiar ubicación</span></a> -->
                                 <?php 
								}
								?>
                                <?php foreach($getSelectCatalog as $loc){ ?>

                                <?php if($loc['id_location'] != $_SESSION['uLocation']){ ?>

                                    <a 
                                        class="dropdown-item option-location-change" 
                                        href="#"
                                        data-slocation="<?php echo $loc['id_location']; ?>"
                                        data-slocationd="<?php echo $loc['location_desc']; ?>"
                                    >
                                        <span><?php echo $loc['location_desc']; ?></span>
                                    </a>

                                <?php } ?>

                            <?php } ?>
                            </div>
                        </li>
                    </ul>
                <?php } ?>
                </div>
            </div>
            <?php if($_SESSION["uIdRole"]!=3){ ?>
            <input type="text" class="search_input" placeholder="Rotular/Verificar" id="vGuia">
            <?php } ?>
            <!-- Menú de iconos y usuario a la derecha -->
            <div class="right_topbar">
                <div class="icon_info">
                    <ul>
                        <?php if($_SESSION["uIdRole"]==3){ ?>
                        <li><a href="#" id="btn-load-package"><i class="fa fa fa-upload blue1_color fa-lg"></i></a></li>
                        <?php } ?>
                        <?php if($_SESSION["uIdRole"]!=3){ ?>
                        <li><a href="#" id="btn-scan-pre-qr"><i class="fa fa-qrcode yellow_color fa-lg"></i></a></li>
                        <li><a href="#" id="btn-test"><i class="fa fa-mobile blue1_color fa-lg"></i></a></li>
                        <li><a href="#" id="btn-scan-qr"><i class="fa fa-qrcode blue1_color fa-lg"></i></a></li>
                        <?php } ?>
                        <?php if($totalMensajeSinLeer>0){ ?>
                        <li><a href="whatsapp.php" title="Mensajes sin leer"><i class="fa fa-whatsapp green_color fa-lg"></i><span class="badge online_animation"><?php echo (int)$totalMensajeSinLeer; ?></span></a></li>
                        <?php } ?>
                        <?php if($tPConfirm>0){ ?>
                        <li><a href="p_confirm.php" title="Paquetes confirmados"><i class="fa fa-flag-o green_color fa-lg"></i><span class="badge online_animation"><?php echo (int)$tPConfirm; ?></span></a></li>
                        <?php } ?>
                    </ul>
                    <ul class="user_profile_dd">
                        <li>
                            <a class="dropdown-toggle" data-toggle="dropdown">
                                <span class="name_user"><?php echo $desc_loc;?></span></a>
                              <div class="dropdown-menu">
                                <?php foreach($getSelectCatalog as $loc){ ?>
                                <?php if($loc['id_location'] != $_SESSION['uLocation']){ ?>
                                    <a 
                                        class="dropdown-item option-location-change" 
                                        href="#"
                                        data-slocation="<?php echo $loc['id_location']; ?>"
                                        data-slocationd="<?php echo $loc['location_desc']; ?>"
                                    >
                                        <span><?php echo $loc['location_desc']; ?></span>
                                    </a>
                                <?php } ?>

                            <?php } ?>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </nav>
</div>

<select name="option-location" id="option-location" style="display: none;">
    <?php foreach($getSelectCatalog as $loc){ ?>
        <option 
            value="<?php echo $loc['id_location']; ?>"
            <?php echo ($_SESSION['uLocation'] == $loc['id_location']) ? 'selected' : ''; ?>>
            <?php echo $loc['location_desc']; ?>
        </option>
    <?php } ?>

</select>

<?php
// Eventos del día (cumpleaños, avisos, etc.)
include_once(__DIR__.'/topbar_events.php');
?>
