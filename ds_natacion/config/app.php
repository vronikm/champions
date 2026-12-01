<?php
/*
|--------------------------------------------------------------------------
| Configuración del módulo DigiSports Natación
|--------------------------------------------------------------------------
| La piscina: nadadores y sus representantes, cursos con horario e
| instructor, planes de uso mensual, y la caja (cobros por recibo y
| egresos). Tablas propias con prefijo dsn_ (migraciones 107 a 109).
|
| Lo común al ecosistema (credenciales, sesión, seguridad) viene de ds_core.
*/

require_once __DIR__ . "/../../ds_core/config/app.php";

/*----------  Identidad de este módulo  ----------*/
const APP_URL  = DS_NATACION_URL;
const APP_NAME = "DigiSports - Natación";

// Clave del módulo en seguridad_menu.menu_modulo y seguridad_rol_modulo.
const DS_MODULO = "natacion";

// Sesión única del ecosistema.
const APP_SESSION_NAME = DS_SESSION_NAME;

/* Recursos visuales: SweetAlert2 sale del vendor de Fútbol, como en Arena. */
const DS_VENDOR_URL = DS_FUTBOL_URL . "app/views/dist/";

/*----------  Reglas de negocio  ----------*/

/* Conceptos de cobro (dsn_pago.pago_tipo). */
const NATACION_CONCEPTOS = [
    'ENT' => 'Entrada a la piscina',
    'MEN' => 'Mensualidad de uso',
    'CUR' => 'Mensualidad de curso',
    'INS' => 'Inscripción',
];

/* Tipos de tarifa de una piscina (dsn_tarifa.tarifa_tipo). */
const NATACION_TIPOS_TARIFA = [
    'ENT' => 'Entrada (por ingreso)',
    'MEN' => 'Uso mensual (plan)',
    'INS' => 'Inscripción',
];

/* Formas de pago. Las que no son efectivo piden referencia. */
const NATACION_FORMAS_PAGO = [
    'EFE' => 'Efectivo',
    'TRA' => 'Transferencia',
    'DEP' => 'Depósito',
    'TAR' => 'Tarjeta',
];

/* Niveles de natación (nadador y curso). */
const NATACION_NIVELES = [
    'INI' => 'Inicial',
    'PRI' => 'Principiante',
    'INT' => 'Intermedio',
    'AVA' => 'Avanzado',
    'COM' => 'Competición',
];

/* Categorías de egreso (dsn_egreso.egreso_categoria). */
const NATACION_CATEGORIAS_EGRESO = [
    'MAN' => 'Mantenimiento',
    'QUI' => 'Químicos y tratamiento del agua',
    'SER' => 'Servicios básicos',
    'HON' => 'Honorarios de instructores',
    'SUE' => 'Sueldos',
    'INS' => 'Insumos y materiales',
    'ARR' => 'Arriendo',
    'OTR' => 'Otros',
];

/* Días de la semana (dsn_curso_horario.horario_dia, ISO-8601). */
const NATACION_DIAS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves',
                       5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

/* Mayoría de edad: un nadador menor necesita representante. */
const NATACION_MAYORIA_EDAD = 18;

/* Cuántos meses por adelantado se puede cobrar una mensualidad. */
const NATACION_MESES_ADELANTO = 6;

/*----------  Autocarga del módulo  ----------*/
// El autoloader del núcleo resuelve las clases dentro de ds_core; éste
// resuelve las del espacio de nombres natacion\, en la carpeta del módulo.
spl_autoload_register(function ($clase) {
    if (strpos($clase, 'natacion\\') !== 0) {
        return;
    }

    $relativa = str_replace('\\', '/', substr($clase, strlen('natacion\\')));
    $archivo  = __DIR__ . '/../' . $relativa . '.php';

    if (is_file($archivo)) {
        require_once $archivo;
    }
});
