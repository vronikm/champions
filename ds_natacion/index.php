<?php
/*
|--------------------------------------------------------------------------
| DigiSports Natación — front controller
|--------------------------------------------------------------------------
| Los mismos tres niveles de control de acceso que el resto del
| ecosistema: sesión, módulo y permiso de lectura sobre la vista.
*/

require_once __DIR__ . "/../ds_core/inc/errores.php"; // antes que config: si falla, sin rutas a la vista
require_once __DIR__ . "/config/app.php";
require_once __DIR__ . "/../ds_core/autoload.php";
require_once __DIR__ . "/../ds_core/modulos.php";
require_once __DIR__ . "/../ds_core/inc/session_start.php";

$listaBlanca = require __DIR__ . "/config/vistas.php";

$url   = isset($_GET['views']) ? explode('/', $_GET['views']) : ['panel'];
$vista = $url[0] !== '' ? $url[0] : 'panel';

/*----------  Nivel 0: sesión activa  ----------*/
if (!usuario_autenticado()) {
    header("Location: " . DS_FUTBOL_URL . "login/");
    exit();
}

/*----------  Nivel 1: acceso al módulo  ----------*/
if (!usuario_tiene_modulo(DS_MODULO)) {
    http_response_code(403);
    require_once __DIR__ . "/views/accesoDenegado-view.php";
    exit();
}

/*----------  Vista existente  ----------*/
if (!in_array($vista, $listaBlanca, true)
    || !is_file(__DIR__ . "/views/" . $vista . "-view.php")) {
    http_response_code(404);
    $vista = 'panel';
}

/*----------  Nivel 2: permiso de lectura sobre la vista  ----------*/
if (!usuario_tiene_permiso($vista)) {
    /* El panel es la puerta del módulo: si el rol no lo tiene, a la
       primera pantalla que sí pueda ver (una secretaria sólo con Cobrar). */
    $primera = $vista === 'panel' ? primera_vista_permitida(DS_MODULO) : '';
    if ($primera !== '' && $primera !== 'panel') {
        header("Location: " . APP_URL . $primera . "/");
        exit();
    }
    http_response_code(403);
    require_once __DIR__ . "/views/accesoDenegado-view.php";
    exit();
}

/* Datos personales de menores y de dinero: que no queden en cachés. */
header('Cache-Control: private, no-store');
header('Referrer-Policy: same-origin');

require_once __DIR__ . "/views/" . $vista . "-view.php";
