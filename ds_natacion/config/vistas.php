<?php
/*
|--------------------------------------------------------------------------
| Vistas navegables del módulo Natación
|--------------------------------------------------------------------------
| Fuente única de verdad sobre qué rutas existen. La usan el front
| controller para resolver URLs y DigiSports Core para validar que un menú
| apunte a una vista real. Las vistas de apoyo (formularios, ficha,
| recibo) heredan el permiso de su lista: ds_core/inc/vistas_apoyo.php.
|
| Los reportes llegarán en una entrega posterior.
*/

return [
    'panel',
    'cobroForm', 'reciboVer', 'reciboPdf',
    'nadadorList', 'nadadorForm', 'nadadorFicha',
    'representanteList', 'representanteForm',
    'cursoList', 'cursoForm', 'cursoInscritos',
    'pendienteList',
    'inscripcionEnlace', 'inscripcionPendientes',   /* Inscripción online (migración 110) */
    'ingresoList',
    'egresoList', 'egresoForm',
    'piscinaList', 'piscinaForm',
    'instructorList', 'instructorForm',
];
