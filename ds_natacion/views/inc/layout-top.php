<?php
/*
| Cabecera de las vistas de DigiSports Natación.
| Espera $tituloVista y $vistaActual definidos por la vista que lo incluye.
|
| El armazón está en ds_core/inc/layout-modulo.php, compartido con Arena,
| League y Core.
*/

use natacion\controllers\natacionController;

if (!isset($insNatacion)) {
    $insNatacion = new natacionController();
}

$tituloVista = $tituloVista ?? 'Natación';
$vistaActual = $vistaActual ?? '';

$moduloNombre = 'Natación';
/* Celeste agua oscuro de la familia de --ds-natacion (#38bdf8): con texto
   blanco encima, 5.9 de contraste (el token claro daba 2.1). */
$moduloAcento = '#0369a1';
$moduloInicio = APP_URL . 'panel/';
$moduloMenu   = $insNatacion->menuLateral($vistaActual);

/* natacion.js va con defer: corre al terminar de leer la página, después
   de SweetAlert2, que el pie carga al final del <body>. */
$cabeceraExtra = ($cabeceraExtra ?? '')
    . '<meta name="nt-ajax" content="' . htmlspecialchars(APP_URL . 'ajax/natacionAjax.php', ENT_QUOTES, 'UTF-8') . '">'
    . '<link rel="stylesheet" href="' . ds_recurso('ds_natacion/assets/natacion.css') . '">'
    . '<script defer src="' . ds_recurso('ds_natacion/assets/natacion.js') . '"></script>';

require __DIR__ . "/../../../ds_core/inc/layout-modulo.php";
