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
    overflow: hidden;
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
    0%,100% { transform: translateY(0); }
    50%     { transform: translateY(-10px); }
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
@media(max-width:600px) {
    .birthday-banner { width: 94%; padding: 40px 18px; }
    .birthday-song   { font-size: 15px; padding: 12px; }
    .birthday-cake   { font-size: 45px; }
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
