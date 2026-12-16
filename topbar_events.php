<?php
/**
 * Eventos del día que se muestran al usuario: cumpleaños, avisos, etc.
 * Se incluye al final de topbar.php, así que ya existen $db y la sesión.
 *
 * Cada evento se calcula con la fecha del día; al cambiar el día deja de
 * mostrarse solo. Cada evento se muestra una vez por día en cada navegador
 * (se recuerda en localStorage).
 *
 * Para agregar un tipo de evento nuevo: armar su lista en PHP y su bloque
 * de HTML/JS más abajo, igual que el de cumpleaños.
 */

// Fecha de hoy en formato MM-DD. EVENTOS_FECHA_PRUEBA permite simular otro día al probar.
$eventosHoy = defined('EVENTOS_FECHA_PRUEBA') ? EVENTOS_FECHA_PRUEBA : date('m-d');

/* =====================================================
   CUMPLEAÑOS: usuarios activos con users.birthday = hoy
===================================================== */
$cumpleDias = ["'".$eventosHoy."'"];
// Quien nació el 29 de febrero lo celebra el 28 en años no bisiestos
if ($eventosHoy === '02-28' && !checkdate(2, 29, (int)date('Y'))) {
    $cumpleDias[] = "'02-29'";
}
$cumpleaneros = $db->select("SELECT id, full_name, user
    FROM users
    WHERE status = 1
    AND birthday IN (".implode(',', $cumpleDias).")
    ORDER BY full_name");

$cumpleNombres = [];
foreach ($cumpleaneros as $c) {
    $nombre = trim($c['full_name']) !== '' ? $c['full_name'] : $c['user'];
    $cumpleNombres[] = '@'.htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8');
}

if (!empty($cumpleNombres)) {
    // Clave única por día y por cumpleañero(s) para mostrarlo una sola vez al día
    $cumpleClave = 'evento_cumple_'.date('Y').'-'.$eventosHoy.'_'.implode('-', array_column($cumpleaneros, 'id'));
?>
<style>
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
    /* Nunca más alto que la pantalla: si no cabe, se desliza por dentro */
    max-height: calc(100vh - 24px);
    max-height: calc(100dvh - 24px);
    overflow-x: hidden;
    overflow-y: auto;
    text-align: center;
    border-radius: 30px;
    background: linear-gradient(135deg, #ffffff, #f3f9ff);
    box-shadow: 0 25px 70px rgba(0,0,0,.35);
    animation: birthdayEntrada .7s ease;
}
@keyframes birthdayEntrada {
    from { opacity: 0; transform: scale(.75) translateY(30px); }
    to   { opacity: 1; transform: scale(1) translateY(0); }
}
.birthday-title {
    position: relative;
    z-index: 5;
    margin: 0;
    font-size: clamp(42px, 7vw, 72px);
    font-weight: 900;
    color: #ff9800;
    text-shadow: 3px 3px 0 #fff, 6px 6px 0 #1976d2;
}
.birthday-name {
    position: relative;
    z-index: 5;
    display: inline-block;
    margin: 15px 0;
    padding: 8px 35px;
    font-size: clamp(32px, 5vw, 55px);
    font-weight: 900;
    color: #fff;
    background: linear-gradient(135deg, #2196f3, #673ab7);
    border-radius: 20px;
    transform: rotate(-2deg);
    box-shadow: 0 7px 0 #1565c0, 0 12px 20px rgba(0,0,0,.25);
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
    position: sticky;            /* siempre visible aunque se deslice el banner */
    top: -33px;                  /* se mide desde el relleno (45px): queda a 12px del borde */
    float: right;
    margin: -33px -20px -5px 0;  /* en la esquina, sin empujar el título */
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
    0%,100% { transform: translateY(0); }
    50%     { transform: translateY(-10px); }
}
#birthdayConfetti {          /* el confeti que cae no debe alargar el banner */
    position: absolute;
    inset: 0;
    overflow: hidden;
    pointer-events: none;
}
.birthday-confetti {
    position: absolute;
    top: -20px;
    width: 9px;
    height: 16px;
    opacity: .9;
    animation: birthdayConfettiFall linear infinite;
}
@keyframes birthdayConfettiFall {
    0%   { transform: translateY(-30px) rotate(0deg); }
    100% { transform: translateY(550px) rotate(720deg); }
}
/* Recordatorio discreto en el topbar durante todo el día */
.birthday-reminder a {
    font-size: 20px;
    line-height: 1;
    cursor: pointer;
    text-decoration: none !important;
}
.birthday-reminder span {
    display: inline-block;
    animation: birthdayLatido 2.5s ease-in-out infinite;
}
@keyframes birthdayLatido {
    0%, 80%, 100% { transform: scale(1); }
    90%           { transform: scale(1.25); }
}
/* Celular vertical u horizontal: textos más chicos */
@media (max-width: 600px), (max-height: 600px) {
    .birthday-banner     { width: 94%; min-height: 0; padding: 14px 16px 18px; border-radius: 22px; }
    .birthday-close      { top: -4px; width: 40px; height: 40px; margin: -4px -6px 0 0; }
    .birthday-title      { clear: both; font-size: clamp(23px, 7.5vw, 36px); line-height: 1.2; text-shadow: 2px 2px 0 #fff, 3px 3px 0 #1976d2; }
    .birthday-name       { margin: 12px 0; padding: 6px 20px; font-size: clamp(20px, 6.5vw, 30px); line-height: 1.25; }
    .birthday-message    { margin: 6px auto 12px; font-size: 16px; line-height: 1.4; }
    .birthday-song       { padding: 10px 12px; font-size: 14px; }
    .birthday-song-title { margin-bottom: 4px; font-size: 17px; }
    .birthday-cake       { position: static; margin-top: 12px; font-size: 38px; line-height: 1; }
}
</style>

<div id="birthdayOverlay" class="birthday-overlay">
    <div class="birthday-banner">
        <div id="birthdayConfetti"></div>

        <button type="button" class="birthday-close" onclick="cerrarCumpleanos()" title="Cerrar">×</button>

        <div class="birthday-title">🎉 ¡Feliz Cumpleaños! 🎉</div>

        <?php foreach ($cumpleNombres as $nombre) { ?>
        <div class="birthday-name"><?php echo $nombre; ?></div><br>
        <?php } ?>

        <div class="birthday-message">
            🎉 ¡Hoy toca celebrar en grande! 🎂<br>
            Que tu día esté lleno de
            <strong>risas, buenos momentos y mucho pastel</strong>.
        </div>

        <div class="birthday-song">
            <div class="birthday-song-title">🎶 Un deseo para ti 🎶</div>
            Que la alegría te acompañe,<br>
            que tus sueños puedan florecer,<br>
            y que este nuevo año de vida<br>
            te dé mil razones para sonreír. 🎵
        </div>

        <div class="birthday-cake">🎂</div>
    </div>
</div>

<script>
(function () {
    const claveCumple = <?php echo json_encode($cumpleClave); ?>;

    function yaSeMostro() {
        try { return localStorage.getItem(claveCumple) === '1'; } catch (e) { return false; }
    }

    function crearConfetiCumpleanos() {
        const container = document.getElementById('birthdayConfetti');
        if (!container || container.children.length > 0) return;
        const colores = ['#e91e63', '#2196f3', '#ff9800', '#4caf50', '#9c27b0', '#00bcd4', '#ffeb3b'];
        for (let i = 0; i < 70; i++) {
            const confetti = document.createElement('div');
            confetti.className = 'birthday-confetti';
            confetti.style.left = Math.random() * 100 + '%';
            confetti.style.background = colores[Math.floor(Math.random() * colores.length)];
            confetti.style.animationDuration = (4 + Math.random() * 5) + 's';
            confetti.style.animationDelay = (Math.random() * 5) + 's';
            confetti.style.transform = `rotate(${Math.random() * 360}deg)`;
            container.appendChild(confetti);
        }
    }

    window.mostrarCumpleanos = function () {
        const overlay = document.getElementById('birthdayOverlay');
        if (!overlay) return;
        overlay.style.display = 'flex';
        crearConfetiCumpleanos();
    };

    window.cerrarCumpleanos = function () {
        const overlay = document.getElementById('birthdayOverlay');
        if (overlay) overlay.style.display = 'none';
        try { localStorage.setItem(claveCumple, '1'); } catch (e) {}
    };

    // Recordatorio discreto: pastel en los íconos del topbar todo el día; al hacer clic vuelve a abrir el banner
    function agregarRecordatorio() {
        if (document.querySelector('.birthday-reminder')) return;
        const li = document.createElement('li');
        li.className = 'birthday-reminder';
        li.innerHTML = '<a href="#"><span>🎂</span></a>';
        // Texto asignado por DOM (no por HTML) para que el nombre no rompa el atributo
        li.querySelector('a').title = 'Hoy cumple años: ' + <?php echo json_encode(html_entity_decode(implode(', ', $cumpleNombres), ENT_QUOTES, 'UTF-8')); ?>;
        li.querySelector('a').addEventListener('click', function (e) {
            e.preventDefault();
            window.mostrarCumpleanos();
        });
        const iconos = document.querySelector('.right_topbar .icon_info ul');
        if (iconos) {
            iconos.insertBefore(li, iconos.firstChild);
        }
    }
    agregarRecordatorio();

    // Banner grande: automáticamente una vez al día
    if (!yaSeMostro()) {
        setTimeout(window.mostrarCumpleanos, 800);
    }
})();
</script>
<?php
}

/* =====================================================
   NAVIDAD: del 1 de diciembre al 6 de enero
   Guirnalda bajo el topbar, nieve ligera y gorro en el logo.
   Botón ❄️ en el topbar para apagarla/prenderla (se recuerda por navegador).
   No recibe clics y respeta "reducir movimiento" del dispositivo.
===================================================== */
$navidadActiva = ($eventosHoy >= '12-01' || $eventosHoy <= '01-06');

// Saludo en fechas especiales: fijo todo el día en el topbar. Poner en false para quitarlo.
$navidadSaludos = true;
$navidadMensajes = [
    '12-24' => '🎄 ¡Feliz Nochebuena!',
    '12-25' => '🎅 ¡Feliz Navidad!',
    '12-31' => '🥂 ¡Feliz fin de año!',
    '01-01' => '🎆 ¡Feliz Año Nuevo!',
    '01-06' => '👑 ¡Feliz Día de Reyes!',
];
$navidadSaludo = ($navidadSaludos && isset($navidadMensajes[$eventosHoy])) ? $navidadMensajes[$eventosHoy] : '';

if ($navidadActiva) {
?>
<style>
/* ---------- Guirnalda de foquitos ---------- */
.navidad-guirnalda {
    position: absolute;
    left: 0;
    right: 0;
    bottom: -9px;
    height: 16px;
    display: flex;
    justify-content: space-around;
    pointer-events: none;
    overflow: hidden;
}
.navidad-guirnalda::before {          /* el cable */
    content: '';
    position: absolute;
    left: 0;
    right: 0;
    top: 2px;
    border-top: 2px solid #2e4a2b;
}
.navidad-foco {
    position: relative;
    width: 7px;
    height: 11px;
    margin-top: 3px;
    border-radius: 50% 50% 50% 50% / 40% 40% 60% 60%;
    animation: navidadBrillo 2.4s ease-in-out infinite;
}
.navidad-foco::before {               /* casquillo */
    content: '';
    position: absolute;
    top: -3px;
    left: 1px;
    width: 5px;
    height: 4px;
    background: #4a5a48;
    border-radius: 1px;
}
.navidad-foco.c1 { background: #ff4d4d; color: #ff4d4d; }
.navidad-foco.c2 { background: #ffd54d; color: #ffd54d; animation-delay: .6s; }
.navidad-foco.c3 { background: #4dd27a; color: #4dd27a; animation-delay: 1.2s; }
.navidad-foco.c4 { background: #4db8ff; color: #4db8ff; animation-delay: 1.8s; }
@keyframes navidadBrillo {
    0%, 100% { opacity: .55; box-shadow: none; }
    50%      { opacity: 1;   box-shadow: 0 0 6px 1px currentColor; }
}

/* ---------- Nieve ligera ---------- */
.navidad-nieve {
    position: fixed;
    inset: 0;
    z-index: 1;               /* debajo del topbar (2) y de los modales */
    pointer-events: none;
    overflow: hidden;
}
.navidad-copo {
    position: absolute;
    top: -12px;
    border-radius: 50%;
    /* Azul hielo con centro blanco: se ve tanto en fondos blancos como en el topbar oscuro */
    background: radial-gradient(circle, #ffffff 0%, #d6ebff 55%, #9cc9f0 100%);
    box-shadow: 0 0 3px rgba(90, 150, 210, .55);
    opacity: .75;
    animation: navidadCaer linear infinite;
    will-change: transform;
}
@keyframes navidadCaer {
    0%   { transform: translate3d(0, 0, 0); }
    50%  { transform: translate3d(18px, 50vh, 0); }
    100% { transform: translate3d(-6px, 104vh, 0); }
}

/* ---------- Gorro navideño: sobre el logo o la foto del usuario (la que esté visible) ---------- */
#sidebar .logo_section a,
#sidebar .user_img { position: relative; }
.navidad-gorro {
    position: absolute;
    top: -6px;
    left: 50%;
    width: 30px;
    height: 24px;
    margin-left: -2px;
    transform: rotate(18deg);
    pointer-events: none;
    z-index: 3;
}
#sidebar .logo_section a .navidad-gorro {   /* sobre el logo: el logo está pegado al borde superior */
    top: 0;
    margin-left: 0;
}
.navidad-gorro::before {             /* cuerpo rojo */
    content: '';
    position: absolute;
    bottom: 5px;
    left: 3px;
    border-left: 12px solid transparent;
    border-right: 12px solid transparent;
    border-bottom: 18px solid #d32f2f;
}
.navidad-gorro::after {              /* borde blanco */
    content: '';
    position: absolute;
    bottom: 0;
    left: 0;
    width: 30px;
    height: 7px;
    background: #fff;
    border-radius: 4px;
}
.navidad-gorro span {                /* pompón */
    position: absolute;
    top: -3px;
    left: 12px;
    width: 7px;
    height: 7px;
    background: #fff;
    border-radius: 50%;
}

/* ---------- Botón ❄️ y saludo ---------- */
.navidad-toggle a {
    font-size: 18px;
    line-height: 1;
    cursor: pointer;
    text-decoration: none !important;
}
.navidad-toggle.apagada a { opacity: .45; filter: grayscale(1); }
/* Saludo fijo en el topbar, en medio del menú y la caja Rotular/Verificar */
.topbar .full.navidad-con-saludo .left_topbar { margin-right: 0; }
.navidad-saludo {
    margin: 0 auto;
    padding: 4px 14px;
    min-width: 0;
    border: 1px solid #f3c1c1;
    border-radius: 20px;
    background: #fff5f5;
    color: #c62828;
    font-size: 15px;
    font-weight: 600;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* Apagada con el botón ❄️ */
body.navidad-off .navidad-guirnalda,
body.navidad-off .navidad-nieve,
body.navidad-off .navidad-gorro { display: none; }

/* Dispositivo con "reducir movimiento": sin nieve y luces fijas */
@media (prefers-reduced-motion: reduce) {
    .navidad-nieve { display: none; }
    .navidad-foco  { animation: none; opacity: .9; }
}
@media (max-width: 600px) {
    /* Celular: no hay espacio en el topbar, se ocultan el saludo y el botón ❄️ */
    .navidad-saludo,
    .navidad-toggle { display: none !important; }
}
</style>

<script>
(function () {
    const CLAVE_OFF = 'evento_navidad_off';
    const esMovil   = window.matchMedia('(max-width: 768px)').matches;

    function estaApagada() {
        try { return localStorage.getItem(CLAVE_OFF) === '1'; } catch (e) { return false; }
    }
    if (estaApagada()) document.body.classList.add('navidad-off');

    // Guirnalda: focos según el ancho de pantalla
    const topbar = document.querySelector('.topbar');
    if (topbar && !topbar.querySelector('.navidad-guirnalda')) {
        const guirnalda = document.createElement('div');
        guirnalda.className = 'navidad-guirnalda';
        const total = Math.min(60, Math.max(12, Math.round(window.innerWidth / 32)));
        for (let i = 0; i < total; i++) {
            const foco = document.createElement('span');
            foco.className = 'navidad-foco c' + ((i % 4) + 1);
            guirnalda.appendChild(foco);
        }
        topbar.appendChild(guirnalda);
    }

    // Nieve ligera: pocos copos (menos en celular)
    if (!document.querySelector('.navidad-nieve')) {
        const nieve = document.createElement('div');
        nieve.className = 'navidad-nieve';
        const copos = esMovil ? 10 : 22;
        for (let i = 0; i < copos; i++) {
            const copo = document.createElement('span');
            const tam  = 3 + Math.random() * 4;
            copo.className = 'navidad-copo';
            copo.style.width  = tam + 'px';
            copo.style.height = tam + 'px';
            copo.style.left   = (Math.random() * 100) + '%';
            copo.style.animationDuration = (10 + Math.random() * 10) + 's';
            copo.style.animationDelay    = (-Math.random() * 20) + 's';  // ya cayendo al abrir la página
            nieve.appendChild(copo);
        }
        document.body.appendChild(nieve);
    }

    // Gorro: el menú lateral muestra el logo (menú cerrado) o la foto del usuario (menú abierto);
    // se coloca sobre el que esté visible y se reacomoda al abrir/cerrar el menú o cambiar el tamaño
    if (!document.querySelector('.navidad-gorro')) {
        const gorro = document.createElement('div');
        gorro.className = 'navidad-gorro';
        gorro.innerHTML = '<span></span>';

        const colocarGorro = function () {
            const visible = [
                document.querySelector('#sidebar .logo_section img.logo_icon'),
                document.querySelector('#sidebar .user_img img')
            ].find(el => el && el.offsetWidth > 0);
            if (!visible) {
                gorro.style.display = 'none';
                return;
            }
            if (gorro.parentElement !== visible.parentElement) {
                visible.parentElement.appendChild(gorro);
            }
            gorro.style.display = '';
        };

        colocarGorro();
        window.addEventListener('load', colocarGorro);
        let esperaResize;
        window.addEventListener('resize', function () {
            clearTimeout(esperaResize);
            esperaResize = setTimeout(colocarGorro, 200);
        });
        const botonMenu = document.getElementById('sidebarCollapse');
        if (botonMenu) {
            botonMenu.addEventListener('click', function () { setTimeout(colocarGorro, 350); });
        }
    }

    // Botón ❄️ en los íconos del topbar para apagar/prender
    const iconos = document.querySelector('.right_topbar .icon_info ul');
    if (iconos && !iconos.querySelector('.navidad-toggle')) {
        const li = document.createElement('li');
        li.className = 'navidad-toggle' + (estaApagada() ? ' apagada' : '');
        li.innerHTML = '<a href="#">❄️</a>';
        const a = li.querySelector('a');
        a.title = estaApagada() ? 'Prender decoración navideña' : 'Apagar decoración navideña';
        a.addEventListener('click', function (e) {
            e.preventDefault();
            const apagar = !document.body.classList.contains('navidad-off');
            document.body.classList.toggle('navidad-off', apagar);
            li.classList.toggle('apagada', apagar);
            a.title = apagar ? 'Prender decoración navideña' : 'Apagar decoración navideña';
            try { localStorage.setItem(CLAVE_OFF, apagar ? '1' : '0'); } catch (err) {}
        });
        iconos.insertBefore(li, iconos.firstChild);
    }

    // Saludo en fechas especiales: fijo todo el día en el topbar, en medio del menú y Rotular/Verificar
    const saludo = <?php echo json_encode($navidadSaludo); ?>;
    const barra  = document.querySelector('.topbar .full');
    if (saludo && barra && !barra.querySelector('.navidad-saludo')) {
        const div = document.createElement('div');
        div.className = 'navidad-saludo';
        div.textContent = saludo;
        div.title = saludo;
        const izquierda = barra.querySelector('.left_topbar');
        barra.insertBefore(div, izquierda ? izquierda.nextSibling : barra.firstChild);
        barra.classList.add('navidad-con-saludo');
    }
})();
</script>
<?php
}
