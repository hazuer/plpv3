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


/* =====================================================
   BANNER CUMPLEAÑOS
===================================================== */

.birthday-overlay {
    display: none;
    position: fixed;
    z-index: 99999;
    inset: 0;

    background: rgba(0, 0, 0, 0.45);

    align-items: center;
    justify-content: center;

    backdrop-filter: blur(3px);
}

.birthday-banner {
    position: relative;
    width: 90%;
    max-width: 850px;
    min-height: 400px;

    padding: 45px 35px;

    overflow: hidden;
    text-align: center;

    border-radius: 30px;

    background:
        linear-gradient(
            135deg,
            #ffffff,
            #f3f9ff
        );

    box-shadow:
        0 25px 70px rgba(0,0,0,.35);

    animation: birthdayEntrada .7s ease;
}

@keyframes birthdayEntrada {
    from {
        opacity: 0;
        transform: scale(.75) translateY(30px);
    }

    to {
        opacity: 1;
        transform: scale(1) translateY(0);
    }
}

.birthday-title {
    position: relative;
    z-index: 5;

    margin: 0;

    font-size: clamp(42px, 7vw, 72px);
    font-weight: 900;

    color: #ff9800;

    text-shadow:
        3px 3px 0 #fff,
        6px 6px 0 #1976d2;
}

.birthday-name {
    position: relative;
    z-index: 5;

    display: inline-block;

    margin: 15px 0;

    padding: 8px 35px;

    font-size: clamp(42px, 6vw, 65px);
    font-weight: 900;

    color: #fff;

    background: linear-gradient(
        135deg,
        #2196f3,
        #673ab7
    );

    border-radius: 20px;

    transform: rotate(-2deg);

    box-shadow:
        0 7px 0 #1565c0,
        0 12px 20px rgba(0,0,0,.25);
}

.birthday-message {
    position: relative;
    z-index: 5;

    margin: 10px auto 20px;

    font-size: 21px;
    color: #444;
}

.birthday-message strong {
    color: #e91e63;
}

.birthday-song {
    position: relative;
    z-index: 5;

    display: inline-block;

    padding: 15px 30px;

    border: 2px dashed #ff9800;
    border-radius: 18px;

    background: rgba(255,255,255,.9);

    font-size: 17px;
    line-height: 1.5;

    color: #444;
}

.birthday-song-title {
    margin-bottom: 7px;

    font-size: 22px;
    font-weight: bold;

    color: #673ab7;
}

.birthday-close {
    position: absolute;

    top: 12px;
    right: 15px;

    z-index: 20;

    width: 38px;
    height: 38px;

    border: none;
    border-radius: 50%;

    background: #e91e63;
    color: white;

    font-size: 20px;

    cursor: pointer;
}

.birthday-cake {
    position: absolute;

    right: 25px;
    bottom: 10px;

    font-size: 65px;

    animation: cakeFloat 2s ease-in-out infinite;
}

@keyframes cakeFloat {
    0%,100% {
        transform: translateY(0);
    }

    50% {
        transform: translateY(-10px);
    }
}

/* CONFETI */

.birthday-confetti {
    position: absolute;

    top: -20px;

    width: 9px;
    height: 16px;

    opacity: .9;

    animation:
        birthdayConfettiFall linear infinite;
}

@keyframes birthdayConfettiFall {

    0% {
        transform:
            translateY(-30px)
            rotate(0deg);
    }

    100% {
        transform:
            translateY(550px)
            rotate(720deg);
    }
}

@media(max-width:600px) {

    .birthday-banner {
        width: 94%;
        padding: 40px 18px;
    }

    .birthday-song {
        font-size: 15px;
        padding: 12px;
    }

    .birthday-cake {
        font-size: 45px;
    }
}




.confeti {
    position: fixed;
    top: -20px;

    width: 8px;
    height: 14px;

    z-index: 999999;

    pointer-events: none;

    animation-name: caerConfeti;
    animation-timing-function: linear;
    animation-fill-mode: forwards;
}

@keyframes caerConfeti {

    0% {
        transform:
            translateY(0)
            rotate(0deg);
        opacity: 1;
    }

    100% {
        transform:
            translateY(110vh)
            rotate(720deg);
        opacity: .7;
    }
}

.feliz-cumpleanos {
    position: fixed;

    top: 35%;
    left: 50%;

    z-index: 100000;

    transform: translate(-50%, -50%) scale(0);

    font-size: clamp(40px, 7vw, 80px);
    font-weight: 900;

    color: #ff9800;

    text-align: center;
    white-space: nowrap;

    text-shadow:
        3px 3px 0 #fff,
        6px 6px 0 #2196f3,
        9px 9px 15px rgba(0,0,0,.25);

    pointer-events: none;

    animation: aparecerCumpleanos 5s ease forwards;
}

@keyframes aparecerCumpleanos {

    0% {
        transform:
            translate(-50%, -100%)
            scale(0);

        opacity: 0;
    }

    15% {
        transform:
            translate(-50%, -50%)
            scale(1.15);

        opacity: 1;
    }

    25% {
        transform:
            translate(-50%, -50%)
            scale(.95);
    }

    35% {
        transform:
            translate(-50%, -50%)
            scale(1);
    }

    80% {
        transform:
            translate(-50%, -50%)
            scale(1);

        opacity: 1;
    }

    100% {
        transform:
            translate(-50%, -70%)
            scale(.8);

        opacity: 0;
    }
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
            if($pagina=='packages'){ $colorActiveMenu="#2196f3"; $nameOptionMenu='Paquetes'; }
            if($pagina=='whatsapp' || $pagina=='status_meta' || $pagina=='admin_templates' || $pagina=='p_confirm'){$colorActiveMenu="#009688"; $nameOptionMenu='WhatsApp'; }
            if($pagina=='reports' || $pagina=='reportspe'|| $pagina=='prereg' || $pagina=='audit' || $pagina=='grouped'){ $colorActiveMenu="#673ab7"; $nameOptionMenu='Reportes'; }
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
                                 if($pagina=='reports' || $pagina=='reportspe'|| $pagina=='prereg' || $pagina=='audit' || $pagina=='grouped'){
                                    ?>
                                    <a href="reports.php"><span>Reporte personalizado</span></a>
									<a href="reportspe.php"><span>Porcentaje entrega</span></a>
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
                                 <a href="admin.php"><span>Inventario</span></a>
                                 <a href="#" id="onOffBot" data-enable="<?php echo $enable_bot; ?>"><span><?php echo $text_enable_bot; // from admin.php?></span></a>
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
                        <?php 
                        if($totalMensajeSinLeer>0){
                        ?>
                        <li><a href="whatsapp.php"><i class="fa fa-whatsapp green_color fa-lg"></i><span class="badge online_animation"><?php
                         echo $totalMensajeSinLeer;
                        }
                        if($tPConfirm>0){
                        ?>
                        <li><a href="p_confirm.php"><i class="fa fa-flag-o green_color fa-lg"></i><span class="badge online_animation"><?php
                         echo $tPConfirm;
                        }
                        ?></span></a></li>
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

<!-- =====================================================
     FELIZ CUMPLEAÑOS
===================================================== -->

<div id="birthdayOverlay" class="birthday-overlay">

    <div class="birthday-banner">

        <!-- Confeti -->
        <div id="birthdayConfetti"></div>

        <!-- Cerrar -->
        <button
            type="button"
            class="birthday-close"
            onclick="cerrarCumpleanos()">
            ×
        </button>

        <div class="birthday-title">
            🎉 ¡Feliz Cumpleaños! 🎉
        </div>

        <div class="birthday-name">
            @Elia Isabel
        </div>

        <div class="birthday-message">
    🎉  ¡Hoy toca celebrar en grande! 🎂<br>
            Que tu día esté lleno de
            <strong>risas, buenos momentos y mucho pastel</strong>.
        </div>

        <div class="birthday-song">
            <div class="birthday-song-title">
                🎶 Un deseo para ti 🎶
            </div>

            Que la alegría te acompañe,<br>
            que tus sueños puedan florecer,<br>
            y que este nuevo año de vida<br>
            te dé mil razones para sonreír. 🎵
        </div>

        <div class="birthday-cake">
            🎂
        </div>

    </div>

</div>

<script>

function mostrarCumpleanos() {

    if (window.location.href !== 'https://paqueterialospinos.com/dashboard.php') {
        return;
    }

    const overlay = document.getElementById('birthdayOverlay');

    if (!overlay) return;

    overlay.style.display = 'flex';

    crearConfetiCumpleanos();
}

//lanzarConfeti();
function cerrarCumpleanos() {

    const overlay =
        document.getElementById('birthdayOverlay');

    if (!overlay) return;

    overlay.style.display = 'none';
}


function crearConfetiCumpleanos() {

    const container =
        document.getElementById('birthdayConfetti');

    if (!container || container.children.length > 0)
        return;

    const colores = [
        '#e91e63',
        '#2196f3',
        '#ff9800',
        '#4caf50',
        '#9c27b0',
        '#00bcd4',
        '#ffeb3b'
    ];

    for (let i = 0; i < 70; i++) {

        const confetti =
            document.createElement('div');

        confetti.className =
            'birthday-confetti';

        confetti.style.left =
            Math.random() * 100 + '%';

        confetti.style.background =
            colores[
                Math.floor(
                    Math.random() * colores.length
                )
            ];

        confetti.style.animationDuration =
            (4 + Math.random() * 5) + 's';

        confetti.style.animationDelay =
            (Math.random() * 5) + 's';

        confetti.style.transform =
            `rotate(${Math.random() * 360}deg)`;

        container.appendChild(confetti);
    }
}


/* Mostrar automáticamente */

$(document).ready(function () {

    setTimeout(function () {
        //mostrarCumpleanos();
    }, 800);

});




function lanzarConfeti() {

    const colores = [
        '#e91e63',
        '#2196f3',
        '#ff9800',
        '#4caf50',
        '#9c27b0',
        '#00bcd4',
        '#ffeb3b'
    ];

    // ==========================================
    // TEXTO DE CUMPLEAÑOS
    // ==========================================

    const texto = document.createElement('div');

    texto.className = 'feliz-cumpleanos';

texto.innerHTML = '🎉 ¡Feliz Cumpleaños <br>@Elia Isabel! 🎂';

    document.body.appendChild(texto);

    setTimeout(() => {
        texto.remove();
    }, 2500);


    // ==========================================
    // CONFETI
    // ==========================================

    for (let i = 0; i < 80; i++) {

        const confeti = document.createElement('div');

        confeti.className = 'confeti';

        confeti.style.left =
            Math.random() * 100 + 'vw';

        confeti.style.backgroundColor =
            colores[
                Math.floor(
                    Math.random() * colores.length
                )
            ];

        confeti.style.animationDuration =
            (3 + Math.random() * 4) + 's';

        confeti.style.animationDelay =
            Math.random() * 2 + 's';

        document.body.appendChild(confeti);

        setTimeout(() => {
            confeti.remove();
        }, 8000);
    }
}

</script>