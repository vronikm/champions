<?php
/*
|--------------------------------------------------------------------------
| Panel operativo del dashboard
|--------------------------------------------------------------------------
| Lo que necesita quien está en la cancha, no quien mira la caja: qué
| horarios lleva, cuántos alumnos hay en cada uno y en qué días del mes ya
| pasó lista.
|
| El alcance sale de los datos y los permisos, no del número de rol:
|   · Si el empleado tiene horarios asignados, ve los suyos.
|   · Si no tiene ninguno y puede ver el reporte de asistencia, ve los de
|     las sedes que le hayan asignado. Es el caso de quien acompaña la
|     operación de una sede sin dar clase (secretaría, gerencia).
|   · Si no tiene ninguno ni ese permiso —un profesor al que aún no le
|     asignaron horario—, se le dice así y no ve nada más.
|
| Antes el segundo caso no pedía el permiso y un profesor sin horario veía
| todos los horarios de su sede, con alumnos y profesores (2026-11-28).
| No se decide por el tipo de personal de la ficha (TPP): en las escuelas
| hermanas hay gerentes con ficha de entrenador y profesores con ficha de
| empleado. El permiso, en cambio, no lo tiene ningún rol de profesor.
|
| Espera recibir $insDashboard ya instanciado.
|
| Desde el 2026-10-23 los colores salen del tema (futbol.css, «PANEL
| OPERATIVO»): antes eran fijos en un <style> propio y en el tema claro
| los días «sin clase» casi no se veían; «pendiente» usaba el amarillo de
| la marca y el mes entero parecía un botón. El calendario es una
| cuadrícula de semanas (L a D) y la tabla, fichas en el teléfono.
*/

$empleadoSesion = empleado_actual();
$usuarioSesion  = usuario_actual_id();

$horarios     = $empleadoSesion > 0 ? $insDashboard->horariosDelEmpleado($empleadoSesion) : [];
$vistaPropia  = !empty($horarios);
$sedesUsuario = [];
$verSedes     = usuario_tiene_permiso('reporteAsistencia');

if (!$vistaPropia && $verSedes) {
    $sedesUsuario = $insDashboard->sedesDelUsuario($usuarioSesion);
    $ids = array_map('intval', array_column($sedesUsuario, 'sede_id'));
    $horarios = $ids ? $insDashboard->horariosDeSedes($ids) : [];
}

$idsHorario = array_map('intval', array_column($horarios, 'horario_id'));

/* Mes en curso. La asistencia se guarda por AAAAMM en una fila por alumno. */
$hoy      = (int)date('j');
$mesActual = (int)date('n');
$anioActual = (int)date('Y');
$aniomes  = (int)date('Ym');
$diasMes  = (int)date('t');

$asistencia = $idsHorario ? $insDashboard->diasConAsistencia($idsHorario, $aniomes) : [];

/* Días de la semana en los que hay clase, según las franjas del horario. */
$diasProgramados = [];
foreach ($horarios as $fila) {
    foreach (explode(',', (string)$fila['dias']) as $d) {
        $d = (int)trim($d);
        if ($d >= 1 && $d <= 7) { $diasProgramados[$d] = true; }
    }
}

/* Estado de cada día del mes. */
$registrados = [];
foreach ($asistencia as $porHorario) {
    foreach (array_keys($porHorario) as $dia) { $registrados[$dia] = true; }
}

$calendario = [];
$conRegistro = 0;
$pendientes  = 0;

for ($d = 1; $d <= $diasMes; $d++) {
    $semana    = (int)date('N', mktime(0, 0, 0, $mesActual, $d, $anioActual));
    $hayClase  = isset($diasProgramados[$semana]);
    $registrado = isset($registrados[$d]);

    if ($registrado)          { $estado = 'registrada'; $conRegistro++; }
    elseif (!$hayClase)       { $estado = 'sin-clase'; }
    elseif ($d > $hoy)        { $estado = 'proxima'; }
    else                      { $estado = 'pendiente'; $pendientes++; }

    $calendario[$d] = ['estado' => $estado, 'semana' => $semana, 'hoy' => ($d === $hoy)];
}
/* Huecos antes del día 1, para que cada día caiga bajo su columna (L a D). */
$huecos = $calendario ? $calendario[1]['semana'] - 1 : 0;

$totalAlumnos = 0;
foreach ($horarios as $fila) { $totalAlumnos += (int)$fila['alumnos']; }

$nombreDia   = [1 => 'L', 2 => 'M', 3 => 'X', 4 => 'J', 5 => 'V', 6 => 'S', 7 => 'D'];
$nombreDiaLargo = [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'];
$nombreMes   = [1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril', 5 => 'mayo',
                6 => 'junio', 7 => 'julio', 8 => 'agosto', 9 => 'septiembre',
                10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre'];
$ESTADOS = [
    'registrada' => 'asistencia registrada',
    'pendiente'  => 'con clase, sin registrar',
    'proxima'    => 'clase próxima',
    'sin-clase'  => 'sin clase',
];

/* Se decodifica antes de escapar: limpiarHtml() guarda lo escrito ya escapado. */
$h = static fn($v) => htmlspecialchars(html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');
?>

<div class="card card-outline card-primary ds-op">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <h3 class="card-title me-auto">
            <i class="fas fa-clipboard-list me-2" aria-hidden="true"></i>
            <?php echo ($vistaPropia || !$verSedes) ? 'Mis horarios y asistencia' : 'Horarios de mis sedes'; ?>
        </h3>
        <span class="text-body-secondary small"><?php echo ucfirst($nombreMes[$mesActual]) . ' ' . $anioActual; ?></span>
    </div>

    <div class="card-body">

        <?php if (!$horarios): ?>

            <div class="alert alert-info mb-0">
                <i class="fas fa-info-circle me-1" aria-hidden="true"></i>
                <?php if ($empleadoSesion === 0): ?>
                    Su usuario no está vinculado a una ficha de empleado, así que no se pueden
                    determinar sus horarios. Solicite al administrador que haga la vinculación.
                <?php elseif (!$verSedes): ?>
                    Todavía no tiene horarios asignados. Cuando el administrador le asigne
                    uno, aparecerá aquí con sus alumnos y la asistencia del mes.
                <?php elseif (!$sedesUsuario): ?>
                    Todavía no tiene horarios asignados ni sedes a su cargo.
                <?php else: ?>
                    Las sedes a su cargo no tienen horarios activos.
                <?php endif; ?>
            </div>

        <?php else: ?>

            <!-- =================== Cifras del mes =================== -->
            <?php /* Fichas de una línea (2026-11-28): las info-box de AdminLTE
                     ocupaban media pantalla del teléfono antes del calendario. */ ?>
            <div class="ds-op__cifras mb-3">
                <div class="ds-op__cifra ds-op__cifra--info">
                    <i class="fas fa-calendar-alt" aria-hidden="true"></i>
                    <span class="ds-op__cifra-n"><?php echo count($horarios); ?></span>
                    <span class="ds-op__cifra-t"><?php echo count($horarios) === 1 ? 'Horario' : 'Horarios'; ?></span>
                </div>
                <div class="ds-op__cifra ds-op__cifra--primary">
                    <i class="fas fa-users" aria-hidden="true"></i>
                    <span class="ds-op__cifra-n"><?php echo $totalAlumnos; ?></span>
                    <span class="ds-op__cifra-t">Alumnos a cargo</span>
                </div>
                <div class="ds-op__cifra ds-op__cifra--success">
                    <i class="fas fa-check" aria-hidden="true"></i>
                    <span class="ds-op__cifra-n"><?php echo $conRegistro; ?></span>
                    <span class="ds-op__cifra-t">Días con asistencia</span>
                </div>
                <div class="ds-op__cifra <?php echo $pendientes ? 'ds-op__cifra--danger' : 'ds-op__cifra--secondary'; ?>">
                    <i class="fas fa-exclamation" aria-hidden="true"></i>
                    <span class="ds-op__cifra-n"><?php echo $pendientes; ?></span>
                    <span class="ds-op__cifra-t">Días sin registrar</span>
                </div>
            </div>

            <!-- =================== Calendario del mes =================== -->
            <div class="ds-op__mes">
                <div class="ds-op__calendario">
                    <h4 class="ds-op__titulo">Asistencia de <?php echo $nombreMes[$mesActual]; ?></h4>
                    <div class="ds-op__semana" aria-hidden="true">
                        <?php foreach ($nombreDia as $letra): ?><span><?php echo $letra; ?></span><?php endforeach; ?>
                    </div>
                    <ol class="ds-op__dias" aria-label="Días de <?php echo $nombreMes[$mesActual]; ?>">
                        <?php for ($i = 0; $i < $huecos; $i++): ?><li class="ds-op__hueco" aria-hidden="true"></li><?php endfor; ?>
                        <?php foreach ($calendario as $dia => $info): ?>
                            <li class="ds-op__dia ds-op__dia--<?php echo $info['estado']; ?><?php echo $info['hoy'] ? ' ds-op__dia--hoy' : ''; ?>"
                                title="<?php echo $nombreDiaLargo[$info['semana']] . ' ' . $dia . ' · ' . $ESTADOS[$info['estado']]; ?>"
                                <?php echo $info['hoy'] ? 'aria-current="date"' : ''; ?>>
                                <span class="visually-hidden"><?php echo $nombreDiaLargo[$info['semana']]; ?></span>
                                <span class="ds-op__num"><?php echo $dia; ?></span>
                                <span class="visually-hidden">: <?php echo $ESTADOS[$info['estado']]; ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </div>

                <ul class="ds-op__leyenda list-unstyled">
                    <li><span class="ds-op__muestra ds-op__dia--registrada"></span>Registrada</li>
                    <li><span class="ds-op__muestra ds-op__dia--pendiente"></span>Sin registrar</li>
                    <li><span class="ds-op__muestra ds-op__dia--proxima"></span>Próxima clase</li>
                    <li><span class="ds-op__muestra ds-op__dia--sin-clase"></span>Sin clase</li>
                    <li><span class="ds-op__muestra ds-op__dia--proxima ds-op__dia--hoy"></span>Hoy</li>
                </ul>
            </div>

            <!-- =================== Horarios =================== -->
            <?php /* Fichas (2026-11-28). Sin el botón «Registrar» de cada horario,
                     a pedido: la asistencia se toma desde Registrar asistencia,
                     que junta en una lista a los alumnos que entrenan a la misma
                     hora. Queda «Ver horario». */ ?>
            <h4 class="ds-op__titulo mt-4">Horarios</h4>
            <div class="ds-op__horarios">
                <?php foreach ($horarios as $fila):
                    $id     = (int)$fila['horario_id'];
                    $suyos  = $asistencia[$id] ?? [];
                    $ultimo = $suyos ? max(array_keys($suyos)) : 0;
                    $dias   = array_map('intval', array_filter(explode(',', (string)$fila['dias']), 'strlen'));
                    $sitio  = implode(' · ', array_filter([$h($fila['sede_nombre']), $h($fila['lugares'])], 'strlen'));
                    $alumnosH = (int)$fila['alumnos'];
                ?>
                    <article class="ds-op__horario">
                        <div class="ds-op__horario-cab">
                            <span class="ds-op__horario-hora"><?php echo substr((string)$fila['hora_inicio'], 0, 5); ?> – <?php echo substr((string)$fila['hora_fin'], 0, 5); ?></span>
                            <span class="ds-op__chips">
                                <?php foreach ($dias as $d): if (!isset($nombreDia[$d])) { continue; } ?>
                                    <abbr title="<?php echo $nombreDiaLargo[$d]; ?>" class="ds-op__chip"><?php echo $nombreDia[$d]; ?></abbr>
                                <?php endforeach; ?>
                            </span>
                        </div>
                        <div class="ds-op__horario-nombre"><?php echo $h($fila['horario_nombre']); ?>
                            <?php if ($fila['horario_detalle']): ?><span class="fw-normal text-body-secondary">· <?php echo $h($fila['horario_detalle']); ?></span><?php endif; ?>
                        </div>
                        <?php if ($sitio !== ''): ?>
                            <div class="ds-op__horario-meta"><i class="fas fa-location-dot" aria-hidden="true"></i> <?php echo $sitio; ?></div>
                        <?php endif; ?>
                        <?php if (!$vistaPropia && !empty($fila['profesores'])): ?>
                            <div class="ds-op__horario-meta"><i class="fas fa-user" aria-hidden="true"></i> <?php echo $h($fila['profesores']); ?></div>
                        <?php endif; ?>
                        <div class="ds-op__horario-pie">
                            <span class="ds-op__horario-dato"><i class="fas fa-users" aria-hidden="true"></i> <?php echo $alumnosH . ' ' . ($alumnosH === 1 ? 'alumno' : 'alumnos'); ?></span>
                            <?php if ($ultimo): ?>
                                <span class="ds-op__horario-dato text-success-emphasis"><i class="fas fa-check" aria-hidden="true"></i> Último registro: <?php echo $ultimo . ' de ' . $nombreMes[$mesActual]; ?></span>
                            <?php else: ?>
                                <span class="ds-op__horario-dato text-body-secondary"><i class="fas fa-minus" aria-hidden="true"></i> Sin registro este mes</span>
                            <?php endif; ?>
                            <a href="<?php echo APP_URL; ?>asistenciaVerHorario/<?php echo $id; ?>/" class="btn btn-outline-secondary btn-sm ds-op__horario-ver" aria-label="Ver el horario <?php echo $h($fila['horario_nombre']); ?>">
                                <i class="fas fa-eye me-1" aria-hidden="true"></i>Ver horario
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

        <?php endif; ?>
    </div>
</div>
