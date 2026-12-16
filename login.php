<?php
session_start();
define( '_VALID_MOS', 1 );

require_once('includes/configuration.php');
require_once('includes/DB.php');
$db = new DB(HOST,USERNAME,PASSWD,DBNAME,PORT,SOCKET);
//require_once('includes/session.php');

if(isset($_SESSION["uActive"])){
    if(!empty($_SESSION["mustChangePwd"])){
        header('Location: '.BASE_URL.'/change_password.php');
        die();
    }
    if($_SESSION["uIdRole"]==3){
        header('Location: '.BASE_URL.'/packages.php');
        die();
    }else{
        header('Location: '.BASE_URL.'/dashboard.php');
        die();
    }
	
}

/* Fotos del fondo. Cada columna es una franja en escritorio; en celular rotan a pantalla completa.
   [archivo, ancho original, efecto, encuadre escritorio, encuadre celular]. Sin encuadre celular la foto solo sale en escritorio
   (en la del equipo, la tarjeta taparía las caras). */
$loginPhotos = [
    'left'   => [['equipo', 960, 'zoom-in', '8% 60%', null],  ['carga', 960, 'pan-left', '85% 70%', '80% 60%']],
    'middle' => [['ruta', 1200, 'pan-up', '20% 30%', '15% 30%'],    ['punto', 930, 'zoom-out', '40% 20%', '15% 20%']],
    'right'  => [['entrega', 1200, 'zoom-out', '45% 15%', '45% 0%'], ['sucursal', 1200, 'zoom-in', '75% 35%', '80% 30%']],
];
$assetVersion = function ($path) { return BASE_URL.'/'.$path.'?v='.@filemtime(__DIR__.'/'.$path); };
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Iniciar sesión | <?php echo PAGE_TITLE;?></title>
    <meta name="theme-color" content="#1b2333">
    <link rel="icon" type="image/png" sizes="32x32" href="<?php echo BASE_URL;?>/assets/img/favicon/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="192x192" href="<?php echo BASE_URL;?>/assets/img/favicon/android-icon-192x192.png">
    <link rel="apple-touch-icon" sizes="180x180" href="<?php echo BASE_URL;?>/assets/img/favicon/apple-icon-180x180.png">
    <link rel="preload" as="image" type="image/webp" href="<?php echo BASE_URL;?>/images/logo/logo_icon.webp" fetchpriority="high">
    <link rel="stylesheet" href="<?php echo $assetVersion('assets/css/login.css');?>">
    <script>
        // La presentación se muestra una vez por pestaña y nunca si el usuario pidió menos movimiento.
        (function () {
            var seen = false;
            try { seen = sessionStorage.getItem('login_intro') === '1'; } catch (e) {}
            if (!seen && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
                document.documentElement.classList.add('intro');
            }
        })();
        let base_url = '<?php echo BASE_URL;?>';
    </script>
    <script defer src="<?php echo BASE_URL;?>/assets/js/libraries/sweetalert.min.js"></script>
    <script defer src="<?php echo $assetVersion('assets/js/login.js');?>"></script>
</head>
<body>
    <div class="stage" id="stage" aria-hidden="true">
<?php foreach ($loginPhotos as $column => $photos): ?>
        <div class="stage-col stage-<?php echo $column;?>">
<?php   foreach ($photos as [$file, $width, $fx, $pos, $posMobile]):
            $url = BASE_URL.'/images/login/'.$file;
            $set = $url.'-720.webp 720w, '.$url.'.webp '.$width.'w'; ?>
            <img alt="" decoding="async" data-fx="<?php echo $fx;?>"<?php echo $posMobile === null ? ' data-wide' : '';?> style="--pos:<?php echo $pos;?>;--pos-m:<?php echo $posMobile ?? $pos;?>"
                 sizes="(min-width: 900px) and (orientation: landscape) 40vw, 100vw"
                 data-srcset="<?php echo $set;?>">
<?php   endforeach; ?>
        </div>
<?php endforeach; ?>
    </div>
    <div class="curtain" aria-hidden="true"></div>

    <main class="login">
        <div class="card">
            <div class="logo" id="logo" role="img" aria-label="Logo de Paquetería Los Pinos">
                <span class="logo-ring"></span>
                <span class="logo-trees"></span>
                <span class="logo-plane"></span>
            </div>

            <div class="card-body">
                <h1>Paquetería Los Pinos</h1>
                <p class="lead" id="login-help">Ingresa tus credenciales para acceder al sistema</p>

                <form id="login-form" method="post" novalidate>
                    <div class="field">
                        <label for="username">Usuario</label>
                        <div class="control">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/></svg>
                            <input type="text" name="username" id="username" required autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" enterkeyhint="next" aria-invalid="false">
                        </div>
                        <p class="field-error" id="username-error" hidden>Escribe tu usuario.</p>
                    </div>
                    <div class="field">
                        <label for="password">Contraseña</label>
                        <div class="control">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                            <input type="password" name="password" id="password" required autocomplete="current-password" autocapitalize="none" spellcheck="false" enterkeyhint="go" aria-invalid="false">
                            <button type="button" class="reveal" id="reveal" aria-label="Mostrar contraseña" aria-pressed="false" aria-controls="password">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/><path class="slash" d="M4 4l16 16"/></svg>
                            </button>
                        </div>
                        <p class="field-error" id="password-error" hidden>Escribe tu contraseña.</p>
                    </div>

                    <p class="form-error" id="form-error" role="alert"></p>

                    <button type="submit" class="submit" id="btn-login">
                        <span class="spinner" aria-hidden="true"></span>
                        <span class="submit-text">Iniciar sesión</span>
                    </button>
                </form>
            </div>
        </div>
    </main>

    <button type="button" class="pause" id="pause" aria-label="Pausar fotos de fondo">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path class="i-pause" d="M8 5v14M16 5v14"/><path class="i-play" d="M8 5l11 7-11 7z"/></svg>
    </button>
    <noscript><p class="noscript">Activa JavaScript en tu navegador para iniciar sesión.</p></noscript>
</body>
</html>
