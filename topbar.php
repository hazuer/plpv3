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
/* Botones de la izquierda pegados entre sí y a todo el alto de la barra */
.topbar .sidebar_toggle { align-self: stretch; }
.left_topbar .icon_info ul.user_profile_dd { margin: 0; }
/* Flecha: apunta a la izquierda cuando el menú lateral está abierto.
   "active" significa abierto hasta 1199px y angosto en pantallas más grandes (css/responsive.css) */
#sidebarCollapse i { transition: transform .3s; }
@media (max-width: 1199px) {
    #sidebar.active + #content #sidebarCollapse i { transform: rotate(180deg); }
}
@media (min-width: 1200px) {
    #sidebar:not(.active) + #content #sidebarCollapse i { transform: rotate(180deg); }
}
/* Menú izquierdo: crece según el texto más largo para que no se salga */
.left_topbar .user_profile_dd .dropdown-menu {
    left: 0;
    right: auto;
    width: max-content;
    min-width: max(100%, 10rem);
}
.left_topbar .user_profile_dd .dropdown-menu a { display: block; white-space: nowrap; }
.icon_info ul.user_profile_dd li div a:not(.dropdown-item):not(.mm-opcion) { padding: 8px 15px; }
/* Celular: todo en una sola fila (botones más angostos e iconos más juntos) */
@media (max-width: 576px) {
    .topbar .full { flex-wrap: nowrap; }
    .topbar .sidebar_toggle { padding: 14px 14px 13px; flex: 0 0 auto; }
    .left_topbar { gap: 0; flex: 0 0 auto; margin-right: auto; }
    .left_topbar .icon_info ul.user_profile_dd > li { padding: 12px 20px; }
    .left_topbar .icon_info ul.user_profile_dd > li span { padding: 0; }
    .left_topbar .icon_info ul.user_profile_dd li > a::after { display: none; }
    .right_topbar { margin: 0 !important; flex: 0 1 auto; min-width: 0; }
    .right_topbar .icon_info ul:first-child { display: flex; flex-wrap: nowrap; }
    .right_topbar .icon_info ul li { width: 28px; margin: 15px 0 0 1px; }
    .right_topbar .icon_info span.badge { font-size: 9px; line-height: 13px; width: 16px; height: 16px; padding: 1px 3px; top: -6px; right: -4px; }
}
/* Menú de ubicación para celular y tablet (hasta 1024px, igual que js/custom.js).
   Afuera quedan mensajes, confirmaciones y el pastel de cumpleaños; en escritorio no se muestra. */
.right_topbar .icon_info ul.menu-movil { display: none; }
@media (max-width: 1024px) {
    /* Encima de las columnas fijas de las tablas (z-index 2) y debajo del menú lateral (11) */
    .topbar { z-index: 10; }
    /* Botón de ubicación pegado a la esquina derecha */
    .right_topbar { margin: 0 !important; }

    .right_topbar .icon_info ul.menu-movil { display: block; margin: 0 0 0 10px; }
    .right_topbar .solo-escritorio,
    .right_topbar .navidad-toggle,
    .left_topbar .ubicacion-izquierda,
    .left_topbar .sin-opciones { display: none !important; }

    /* Iconos de afuera (cumpleaños, mensajes, confirmaciones) con aire entre ellos */
    .right_topbar .icon_info ul:first-child > li { margin-left: 12px; }

    .right_topbar .icon_info ul.menu-movil > li { width: auto; margin: 0; padding: 12px; }
    /* Texto y flechita juntos, centrados en el botón */
    .right_topbar .icon_info ul.menu-movil > li > a { display: flex; align-items: center; justify-content: center; height: 36px; }
    .right_topbar .icon_info ul.menu-movil > li > a > span { padding: 0; }
    .right_topbar .icon_info ul.menu-movil > li > a::after { position: static; transform: none; width: auto; height: auto; margin: 0 0 0 8px; line-height: 1; }
    .menu-movil .dropdown-menu {
        left: auto;
        right: 0;
        width: 230px;
        padding: 6px 0;
        max-height: calc(100vh - 70px);
        overflow-y: auto;
        box-shadow: 0 4px 14px rgba(0, 0, 0, 0.25);
    }
    .menu-movil .mm-titulo { padding: 6px 15px; font-size: 13px; line-height: 1.4; color: #15283c; }
    .menu-movil .mm-cambiar { padding: 4px 15px 2px; font-size: 12px; line-height: 1.4; color: #6c757d; }
    .menu-movil .dropdown-divider { margin: 5px 0; }
    .icon_info ul.menu-movil li div a.mm-opcion {
        display: flex;
        align-items: center;
        min-height: 40px;
        padding: 6px 15px;
    }
    .menu-movil .mm-icono { flex: 0 0 26px; margin-right: 8px; font-size: 18px; line-height: 1; text-align: center; }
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

            // Inventario: Administrador (1) y Operador CEDIS (2)
            $canInventory = in_array((int)$_SESSION["uIdRole"], [1, 2], true);
            if($pagina=='whatsapp' || $pagina=='status_meta' || $pagina=='admin_templates' || $pagina=='p_confirm'){$colorActiveMenu="#009688"; $nameOptionMenu='WhatsApp'; }
            if($pagina=='reports' || $pagina=='reportspe'|| $pagina=='prereg' || $pagina=='audit' || $pagina=='grouped' || $pagina=='pre_qr'){ $colorActiveMenu="#673ab7"; $nameOptionMenu='Reportes'; }
            if($pagina=='contacts'){ $colorActiveMenu="#e91e63"; $nameOptionMenu='Contactos'; }
            if($pagina=='admin'){ $colorActiveMenu="#ff9800"; $nameOptionMenu='Admin'; }
            ?>
            <div class="left_topbar" style="margin-left:0px;">
                <div class="icon_info">
                <?php if($_SESSION["uIdRole"]!=3){ ?>
                    <ul class="user_profile_dd<?php echo $nameOptionMenu==='' ? ' sin-opciones' : ''; ?>" style="display: <?php echo $display; ?>">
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
                                if(($pagina=='packages' || $pagina=='inventory') && $canInventory){
                                ?>
                                    <a href="inventory.php"><span>Inventario</span></a>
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
                                 <!-- <a href="dashboard.html"><span>Cambiar estatus</span></a>
                                 <a href="dashboard.html"><span>Cambiar ubicación</span></a> -->
                                 <?php 
								}
								?>
                                <?php foreach($getSelectCatalog as $loc){ ?>

                                <?php if($loc['id_location'] != $_SESSION['uLocation']){ ?>

                                    <a 
                                        class="dropdown-item option-location-change ubicacion-izquierda" 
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
                        <li class="solo-escritorio"><a href="#" id="btn-scan-pre-qr"><i class="fa fa-qrcode yellow_color fa-lg"></i></a></li>
                        <li class="solo-escritorio"><a href="#" id="btn-test"><i class="fa fa-mobile blue1_color fa-lg"></i></a></li>
                        <li class="solo-escritorio"><a href="#" id="btn-scan-qr"><i class="fa fa-qrcode blue1_color fa-lg"></i></a></li>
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
                    <?php
                    // Celular y tablet: un solo menú con herramientas, eventos y cambio de ubicación.
                    // data-abre = botón original del topbar que se acciona (se conserva oculto).
                    $locCorta = trim($fullSessionLocation[0]['desc_short'] ?? '');
                    $locCorta = mb_strtoupper($locCorta !== '' ? $locCorta : mb_substr($desc_loc, 0, 3, 'UTF-8'), 'UTF-8');
                    ?>
                    <ul class="user_profile_dd menu-movil">
                        <li>
                            <a class="dropdown-toggle" data-toggle="dropdown" title="<?php echo htmlspecialchars($desc_loc, ENT_QUOTES, 'UTF-8'); ?>"><span><?php echo htmlspecialchars($locCorta, ENT_QUOTES, 'UTF-8'); ?></span></a>
                            <div class="dropdown-menu">
                                <div class="mm-titulo"><strong><?php echo htmlspecialchars($locCorta, ENT_QUOTES, 'UTF-8'); ?></strong> · <?php echo htmlspecialchars($desc_loc, ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php if($_SESSION["uIdRole"]!=3){ ?>
                                <div class="dropdown-divider"></div>
                                <a href="#" class="mm-opcion" data-abre="#btn-scan-qr"><i class="mm-icono fa fa-qrcode blue1_color"></i><span>Verificar guía</span></a>
                                <a href="#" class="mm-opcion" data-abre="#btn-test"><i class="mm-icono fa fa-mobile blue1_color"></i><span>Registrar con OCR</span></a>
                                <a href="#" class="mm-opcion" data-abre="#btn-scan-pre-qr"><i class="mm-icono fa fa-qrcode yellow_color"></i><span>Lectura QR</span></a>
                                <?php } ?>
                                <!-- Se muestran solo si el evento está activo (topbar_events.php) -->
                                <div class="mm-eventos" style="display: none;">
                                    <div class="dropdown-divider"></div>
                                    <a href="#" class="mm-opcion" data-abre=".navidad-toggle a"><i class="mm-icono" style="font-style: normal;">❄️</i><span class="mm-navidad">Apagar Navidad</span></a>
                                </div>
                                <div class="dropdown-divider"></div>
                                <div class="mm-cambiar">Cambiar a:</div>
                                <?php foreach($getSelectCatalog as $loc){ if($loc['id_location'] == $_SESSION['uLocation']) continue; ?>
                                <a href="#" class="mm-opcion option-location-change"
                                    data-slocation="<?php echo (int)$loc['id_location']; ?>"
                                    data-slocationd="<?php echo htmlspecialchars($loc['location_desc'], ENT_QUOTES, 'UTF-8'); ?>"><span><?php echo htmlspecialchars($loc['location_desc'], ENT_QUOTES, 'UTF-8'); ?></span></a>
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
<script>
// Menú de ubicación en celular: cada opción acciona el botón original del topbar
(function () {
    const menu = document.querySelector('.menu-movil');
    if (!menu) return;
    const textoNavidad = function () {
        menu.querySelector('.mm-navidad').textContent =
            document.body.classList.contains('navidad-off') ? 'Encender Navidad' : 'Apagar Navidad';
    };
    const eventos = menu.querySelector('.mm-eventos');
    eventos.querySelectorAll('[data-abre]').forEach(function (op) {
        if (document.querySelector(op.dataset.abre)) {
            eventos.style.display = '';
        } else {
            op.style.display = 'none';
        }
    });
    textoNavidad();
    menu.querySelectorAll('[data-abre]').forEach(function (op) {
        op.addEventListener('click', function (e) {
            e.preventDefault();
            const original = document.querySelector(op.dataset.abre);
            if (original) original.click();
            textoNavidad();
        });
    });
})();
</script>
