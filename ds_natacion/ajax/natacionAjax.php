<?php
/*
|--------------------------------------------------------------------------
| Endpoint AJAX de DigiSports Natación
|--------------------------------------------------------------------------
| Mismo guard que Arena: sesión, origen, testigo CSRF y acceso al módulo.
| El permiso de cada acción (crear, editar, anular) lo comprueba el método
| del controlador, porque depende de la operación concreta.
*/

require_once __DIR__ . "/../../ds_core/inc/errores.php"; // antes que config: si falla, sin rutas a la vista
require_once __DIR__ . "/../config/app.php";
require_once __DIR__ . "/../../ds_core/autoload.php";
require_once __DIR__ . "/../../ds_core/modulos.php";
require_once __DIR__ . "/../../ds_core/inc/session_start.php";

use natacion\controllers\natacionController;
use natacion\controllers\cajaController;
use natacion\controllers\inscripcionController;

function natacion_rechazar(int $codigo, array $alerta): void
{
    if (!headers_sent()) {
        http_response_code($codigo);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($alerta, JSON_UNESCAPED_UNICODE);
    exit;
}

/*----------  1. Sesión activa  ----------*/
if (!usuario_autenticado()) {
    natacion_rechazar(401, [
        'tipo'   => 'redireccionar',
        'icono'  => 'warning',
        'titulo' => 'Sesión finalizada',
        'texto'  => 'Su sesión expiró. Vuelva a ingresar.',
        'url'    => DS_FUTBOL_URL . 'login/',
    ]);
}

/*----------  2. Sólo POST, desde el propio sitio y con el testigo  ----------*/
/* Ninguna operación de este módulo se hace por GET: las consultas
   (consultarCuenta, consultarRepresentante) también van por POST, así
   pasan por el testigo y no dejan cédulas en registros de acceso. */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    natacion_rechazar(405, [
        'tipo' => 'simple', 'icono' => 'error',
        'titulo' => 'Método no permitido', 'texto' => 'Esta dirección sólo acepta solicitudes del sistema.',
    ]);
}
if (!origen_es_valido()) {
    natacion_rechazar(403, [
        'tipo' => 'simple', 'icono' => 'error',
        'titulo' => 'Solicitud bloqueada',
        'texto'  => 'La solicitud no proviene del sistema. Recargue la página e inténtelo de nuevo.',
    ]);
}
/* La explicación larga está en ds_futbol/app/views/inc/ajax_guard.php. */
if (!csrf_valido()) {
    natacion_rechazar(403, [
        'tipo' => 'simple', 'icono' => 'error',
        'titulo' => 'Solicitud no verificada',
        'texto'  => 'La solicitud llegó sin el testigo de seguridad de la página. Recargue la pantalla e inténtelo de nuevo.',
    ]);
}

/*----------  3. Acceso al módulo  ----------*/
if (!usuario_tiene_modulo(DS_MODULO)) {
    natacion_rechazar(403, [
        'tipo' => 'simple', 'icono' => 'error',
        'titulo' => 'Acceso denegado', 'texto' => 'Su rol no tiene acceso al módulo Natación.',
    ]);
}

/*----------  Despacho  ----------*/
$operacion = (string)($_POST['modulo_natacion'] ?? '');

/* Lista cerrada: el nombre que llega nunca se usa como método sin pasar
   por aquí. */
$operaciones = [
    /* Configuración y personas */
    'guardarPiscina'         => [natacionController::class, 'guardarPiscina'],
    'guardarTarifa'          => [natacionController::class, 'guardarTarifa'],
    'guardarInstructor'      => [natacionController::class, 'guardarInstructor'],
    'guardarRepresentante'   => [natacionController::class, 'guardarRepresentante'],
    'consultarRepresentante' => [natacionController::class, 'consultarRepresentante'],
    'guardarNadador'         => [natacionController::class, 'guardarNadador'],
    /* Cursos, inscripciones y planes */
    'guardarCurso'           => [natacionController::class, 'guardarCurso'],
    'inscribirNadador'       => [natacionController::class, 'inscribirNadador'],
    'retirarInscripcion'     => [natacionController::class, 'retirarInscripcion'],
    'asignarPlan'            => [natacionController::class, 'asignarPlan'],
    'finalizarPlan'          => [natacionController::class, 'finalizarPlan'],
    /* Caja */
    'consultarCuenta'        => [cajaController::class, 'consultarCuenta'],
    'registrarCobro'         => [cajaController::class, 'registrarCobro'],
    'anularRecibo'           => [cajaController::class, 'anularRecibo'],
    'enviarReciboCorreo'     => [cajaController::class, 'enviarReciboCorreo'],
    /* Inscripción online */
    'generarEnlaceInscripcion' => [inscripcionController::class, 'generarEnlace'],
    'registrarEgreso'        => [cajaController::class, 'registrarEgreso'],
    'anularEgreso'           => [cajaController::class, 'anularEgreso'],
];

if (!isset($operaciones[$operacion])) {
    natacion_rechazar(400, [
        'tipo' => 'simple', 'icono' => 'error',
        'titulo' => 'Operación desconocida', 'texto' => 'La operación solicitada no existe en este módulo.',
    ]);
}

[$clase, $metodo] = $operaciones[$operacion];
header('Content-Type: application/json; charset=utf-8');
echo (new $clase())->$metodo();
