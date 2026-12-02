<?php
/*
| Reportes › Pagos (2026-11-19, migración 088)
|
| Para cerrar el día: cuánto se recaudó, en qué forma, en qué horario, y cuánto
| efectivo tiene que haber en la caja. Cómo se cuenta cada peso está en
| arenaController::reportePagos().
|
| ORDEN DE LECTURA (pensado para el teléfono, de arriba abajo)
|
|   1. El periodo: hoy por defecto, con atajos de un toque.
|   2. Las cifras: recaudado, efectivo, bancos, monedero, número de cobros.
|   3. El cuadre de la caja: lo que debe haber y, si se escribe lo contado,
|      la diferencia (no se guarda: es una cuenta en pantalla).
|   4. Por forma de pago y por horario (las franjas de Arena › Horarios).
|   5. El detalle de cada cobro, con su recibo.
|
| Acceso: permiso «ver» sobre reportePagos (Core › Permisos). El PDF y el
| Excel piden además «exportar»: es la acción por la que la información sale
| del sistema (ds_core/database/045). Reemplazan a «Imprimir» y «CSV»
| (2026-12-01); los arma inc/exportar-reportePagos.php con las mismas cifras.
|
| En el teléfono (2026-12-01): accesos a cada sección arriba, los horarios
| sin ingresos plegados, y el detalle en fichas con búsqueda y filtros (el
| nombre del cliente ya no se aplasta: las notas del valor van al pie).
*/

use arena\controllers\arenaController;

$insArena = new arenaController();

$tituloVista = 'Reporte de pagos';
$vistaActual = 'reportePagos';

$f     = $insArena->filtroReportePagos($_GET);
$datos = $insArena->reportePagos($f);
$r     = $datos['resumen'];
$movs  = $datos['movimientos'];

$puedeExportar = puede_exportar('reportePagos');
$unDia         = $f['desde'] === $f['hasta'];
/* ?exportar=pdf|xlsx; se atiende más abajo, con los datos ya preparados. */
$formato       = in_array($_GET['exportar'] ?? '', ['pdf', 'xlsx'], true) ? $_GET['exportar'] : '';

$cajeros = $insArena->cajerosPagos();
$sedes   = $insArena->sedesConInstalaciones((int)$f['sede']);

$e   = static fn ($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$din = static fn ($v) => '$' . number_format((float)$v, 2);

$meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto',
          'septiembre', 'octubre', 'noviembre', 'diciembre'];
$diasS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
$largo = static function (string $d) use ($meses, $diasS): string {
    $t = strtotime($d);
    return ucfirst($diasS[(int)date('w', $t)]) . ' ' . (int)date('j', $t) . ' de ' . $meses[(int)date('n', $t)] . ' de ' . date('Y', $t);
};
$periodo = $unDia ? $largo($f['desde'])
                  : 'Del ' . date('d/m/Y', strtotime($f['desde'])) . ' al ' . date('d/m/Y', strtotime($f['hasta']));

/* Los atajos conservan el cajero y la sede elegidos. */
$url = static function (array $cambios) use ($f): string {
    $q = array_filter(array_merge(
        ['desde' => $f['desde'], 'hasta' => $f['hasta'], 'cajero' => $f['cajero'] ?: null, 'sede' => $f['sede'] ?: null],
        $cambios), static fn ($v) => $v !== null && $v !== '');
    return APP_URL . 'reportePagos/?' . http_build_query($q);
};
$hoy = date('Y-m-d');
$atajos = [
    'Hoy'          => [$hoy, $hoy],
    'Ayer'         => [date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
    'Últimos 7 días' => [date('Y-m-d', strtotime('-6 days')), $hoy],
    'Este mes'     => [date('Y-m-01'), $hoy],
];

/* Ingresos por horario: las franjas de Horarios (horarioList), cada una
   con lo que pagaron las reservas que se jugaron en ella. Las vigentes
   salen aunque no hayan cobrado nada: una franja sin ingresos también es
   un dato (la cancha estuvo parada). */
$horas = $datos['horas'];
$maxHora = 0.0; $picoHora = null; $totalHorarios = 0.0;
foreach ($horas as $k => $v) {
    $totalHorarios += $v['total'];
    if ($v['total'] > $maxHora) { $maxHora = $v['total']; $picoHora = $k; }
}
$franjaTexto = static fn (array $v) => $v['desde'] . ' – ' . $v['hasta'];

$cajeroNombre = '';
foreach ($cajeros as $c) { if ((int)$c['usuario_id'] === $f['cajero']) { $cajeroNombre = $c['usuario_usuario']; } }
$sedeNombre = '';
foreach ($sedes as $s) { if ((int)$s['sede_id'] === $f['sede']) { $sedeNombre = $s['sede_nombre']; } }

$sinDatos = !$movs;

/*----------  PDF y Excel: antes de pintar nada  ----------*/
if ($formato !== '') {
    if (!$puedeExportar) {
        http_response_code(403);
        exit('Su rol no puede exportar este reporte.');
    }
    if ($sinDatos) {
        header('Location: ' . $url([]));
        exit();
    }
    require __DIR__ . '/inc/exportar-reportePagos.php';   /* termina con exit() */
}

$nHorasSin = count(array_filter($horas, static fn ($v) => $v['n'] === 0));
$nSalidas  = count(array_filter($movs, static fn ($m) => in_array($m['tipo'], ['devolucion', 'devreserva'], true)));
$nAhorro   = count(array_filter($movs, static fn ($m) => in_array($m['tipo'], ['deposito', 'devolucion'], true)));

require_once __DIR__ . "/inc/layout-top.php";
?>

<div class="ar-rp">

<?php /* ===================== Periodo y filtros ===================== */ ?>
<form method="GET" action="<?php echo APP_URL; ?>reportePagos/" class="card ar-rp__filtros d-print-none" autocomplete="off">
    <div class="card-body">
        <div class="ar-rp__atajos" role="group" aria-label="Periodos frecuentes">
            <?php foreach ($atajos as $nombre => [$d, $h]):
                $activo = $f['desde'] === $d && $f['hasta'] === $h; ?>
                <a href="<?php echo $e($url(['desde' => $d, 'hasta' => $h])); ?>"
                   class="btn btn-sm <?php echo $activo ? 'btn-primary' : 'btn-outline-secondary'; ?>"
                   <?php echo $activo ? 'aria-current="true"' : ''; ?>><?php echo $e($nombre); ?></a>
            <?php endforeach; ?>
        </div>

        <div class="row g-2 align-items-end mt-1">
            <div class="col-6 col-md-3">
                <label for="rpDesde" class="form-label small mb-1">Desde</label>
                <input type="date" class="form-control" id="rpDesde" name="desde" value="<?php echo $e($f['desde']); ?>" max="<?php echo $hoy; ?>">
            </div>
            <div class="col-6 col-md-3">
                <label for="rpHasta" class="form-label small mb-1">Hasta</label>
                <input type="date" class="form-control" id="rpHasta" name="hasta" value="<?php echo $e($f['hasta']); ?>" max="<?php echo $hoy; ?>">
            </div>
            <div class="<?php echo count($sedes) > 1 ? 'col-6 col-md-2' : 'col-12 col-md-3'; ?>">
                <label for="rpCajero" class="form-label small mb-1">Cajero</label>
                <select class="form-select" id="rpCajero" name="cajero">
                    <option value="0">Todos</option>
                    <?php foreach ($cajeros as $c): ?>
                        <option value="<?php echo (int)$c['usuario_id']; ?>" <?php echo (int)$c['usuario_id'] === $f['cajero'] ? 'selected' : ''; ?>><?php echo $e($c['usuario_usuario']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if (count($sedes) > 1): ?>
            <div class="col-6 col-md-2">
                <label for="rpSede" class="form-label small mb-1">Sede</label>
                <select class="form-select" id="rpSede" name="sede">
                    <option value="0">Todas</option>
                    <?php foreach ($sedes as $s): ?>
                        <option value="<?php echo (int)$s['sede_id']; ?>" <?php echo (int)$s['sede_id'] === $f['sede'] ? 'selected' : ''; ?>><?php echo $e($s['sede_nombre']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div class="col-12 col-md">
                <button type="submit" class="btn btn-primary w-100"><i class="fas fa-magnifying-glass me-1" aria-hidden="true"></i>Consultar</button>
            </div>
        </div>
    </div>
</form>

<?php /* ===================== Encabezado del periodo ===================== */ ?>
<div class="ar-rp__cabecera">
    <div class="min-w-0">
        <h2 class="ar-rp__titulo"><?php echo $e($periodo); ?></h2>
        <p class="ar-rp__sub mb-0">
            <?php echo $r['nPagos']; ?> cobro<?php echo $r['nPagos'] === 1 ? '' : 's'; ?>
            <?php if ($r['nMovimientos']): ?>· <?php echo $r['nMovimientos']; ?> movimiento<?php echo $r['nMovimientos'] === 1 ? '' : 's'; ?> de monedero<?php endif; ?>
            <?php if ($cajeroNombre !== ''): ?>· cajero <strong><?php echo $e($cajeroNombre); ?></strong><?php endif; ?>
            <?php if ($sedeNombre !== ''): ?>· sede <strong><?php echo $e($sedeNombre); ?></strong><?php endif; ?>
        </p>
    </div>
    <?php if ($puedeExportar && !$sinDatos): ?>
        <?php /* El PDF se abre en otra pestaña (verlo, imprimirlo o compartirlo
                 desde el teléfono); el Excel se descarga. */ ?>
        <div class="ar-rp__exportar d-print-none">
            <a class="btn btn-outline-danger" href="<?php echo $e($url(['exportar' => 'pdf'])); ?>" target="_blank" rel="noopener"
               title="El reporte en PDF (A4), listo para imprimir o compartir"><i class="fas fa-file-pdf me-1" aria-hidden="true"></i>PDF</a>
            <a class="btn btn-outline-success" href="<?php echo $e($url(['exportar' => 'xlsx'])); ?>"
               title="El reporte en Excel, con el detalle de cada movimiento para filtrar y sumar"><i class="fas fa-file-excel me-1" aria-hidden="true"></i>Excel</a>
        </div>
    <?php endif; ?>
</div>

<?php if (!$sinDatos): ?>
    <?php /* Teléfono: el reporte es largo; un toque lleva a cada parte. */ ?>
    <nav class="ar-rp__nav d-lg-none" aria-label="Secciones del reporte">
        <a href="#rpCuadre"><i class="fas fa-scale-balanced" aria-hidden="true"></i>Caja</a>
        <a href="#rpFormas"><i class="fas fa-layer-group" aria-hidden="true"></i>Formas</a>
        <?php if ($horas): ?><a href="#rpHorarios"><i class="far fa-clock" aria-hidden="true"></i>Horarios</a><?php endif; ?>
        <?php if (count($datos['dias']) > 1): ?><a href="#rpDias"><i class="far fa-calendar" aria-hidden="true"></i>Días</a><?php endif; ?>
        <a href="#rpDetalle"><i class="fas fa-list" aria-hidden="true"></i>Detalle <span class="badge rounded-pill text-bg-secondary"><?php echo count($movs); ?></span></a>
    </nav>
<?php endif; ?>

<?php if ($f['recortado']): ?>
    <div class="alert alert-warning py-2 small d-print-none" role="status">
        <i class="fas fa-triangle-exclamation me-1" aria-hidden="true"></i>El periodo se acortó a <?php echo arenaController::REPORTE_MAX_DIAS; ?> días.
    </div>
<?php endif; ?>
<?php if ($f['sede'] > 0): ?>
    <div class="alert alert-info py-2 small" role="note">
        <i class="fas fa-circle-info me-1" aria-hidden="true"></i>Con una sede elegida no se incluyen los depósitos ni las devoluciones del monedero: no pertenecen a ninguna sede.
    </div>
<?php endif; ?>

<?php if ($sinDatos): ?>
    <div class="card"><div class="card-body ar-rp__vacio">
        <i class="fas fa-cash-register" aria-hidden="true"></i>
        <p class="mb-1 fw-semibold">No hubo cobros en este periodo.</p>
        <p class="mb-0 small text-body-secondary">Pruebe con otro día o quite el filtro de cajero<?php echo count($sedes) > 1 ? ' o de sede' : ''; ?>.</p>
    </div></div>
<?php else: ?>

<?php /* ===================== Cifras ===================== */ ?>
<div class="ar-rp__cifras">
    <div class="ar-rp__cifra ar-rp__cifra--principal">
        <span class="ar-rp__rotulo"><i class="fas fa-sack-dollar" aria-hidden="true"></i>Ingresos por reservas</span>
        <strong class="ar-rp__valor"><?php echo $din($r['ingresos']); ?></strong>
        <span class="ar-rp__nota">Lo pagado por reservas, también con monedero<?php echo $r['devEfectivo'] + $r['devBancos'] + $r['devMonedero'] > 0 ? ', menos lo devuelto' : ''; ?></span>
    </div>
    <div class="ar-rp__cifra">
        <span class="ar-rp__rotulo"><i class="fas fa-money-bill-wave" aria-hidden="true"></i>Efectivo</span>
        <strong class="ar-rp__valor"><?php echo $din($r['efectivoNeto']); ?></strong>
        <span class="ar-rp__nota">Debe estar en la caja<?php echo $r['depositosEfectivo'] + $r['vueltoMonederoEfectivo'] > 0 ? ' · incluye ' . $din($r['depositosEfectivo'] + $r['vueltoMonederoEfectivo']) . ' de monedero' : ''; ?><?php echo $r['devEfectivo'] > 0 ? ' · ya restados ' . $din($r['devEfectivo']) . ' devueltos' : ''; ?></span>
    </div>
    <div class="ar-rp__cifra">
        <span class="ar-rp__rotulo"><i class="fas fa-building-columns" aria-hidden="true"></i>Transferencia y tarjeta</span>
        <strong class="ar-rp__valor"><?php echo $din($r['bancosNeto']); ?></strong>
        <span class="ar-rp__nota">Se verifica en el banco<?php echo $r['depositosBancos'] > 0 ? ' · incluye ' . $din($r['depositosBancos']) . ' de monedero' : ''; ?><?php echo $r['devBancos'] > 0 ? ' · ya restados ' . $din($r['devBancos']) . ' devueltos' : ''; ?></span>
    </div>
    <div class="ar-rp__cifra ar-rp__cifra--info">
        <span class="ar-rp__rotulo"><i class="fas fa-wallet" aria-hidden="true"></i>Monedero de clientes</span>
        <strong class="ar-rp__valor"><?php echo $din($r['monederoNeto']); ?></strong>
        <span class="ar-rp__nota">Ahorro que dejaron (depósitos y vueltos, menos retiros): no es ingreso</span>
    </div>
</div>

<div class="row g-3">
    <?php /* ===================== Cuadre de caja ===================== */ ?>
    <div class="col-lg-5">
        <div class="card h-100 ar-rp__cuadre ar-rp__ancla" id="rpCuadre"
             data-esperado="<?php echo number_format($r['efectivoNeto'], 2, '.', ''); ?>">
            <div class="card-header">
                <h3 class="card-title mb-0"><i class="fas fa-scale-balanced me-2" aria-hidden="true"></i>Cuadre de caja · efectivo</h3>
            </div>
            <div class="card-body">
                <dl class="ar-rp__cuentas">
                    <div><dt>Cobros en efectivo</dt><dd><?php echo $din($r['cobrosEfectivo']); ?></dd></div>
                    <?php if ($r['vueltoMonederoEfectivo'] > 0): ?>
                        <div><dt>+ Vuelto que quedó en el monedero <small>está en la caja; es ahorro del cliente, no ingreso</small></dt><dd><?php echo $din($r['vueltoMonederoEfectivo']); ?></dd></div>
                    <?php endif; ?>
                    <?php if ($r['depositosEfectivo'] > 0): ?>
                        <div><dt>+ Depósitos en efectivo al monedero <small>están en la caja; son ahorro del cliente, no ingreso</small></dt><dd><?php echo $din($r['depositosEfectivo']); ?></dd></div>
                    <?php endif; ?>
                    <div class="ar-rp__cuentas-total"><dt>Efectivo recibido</dt><dd><?php echo $din($r['efectivo']); ?></dd></div>
                    <?php if ($r['devEfectivo'] > 0): ?>
                        <?php /* Devoluciones de reservas entregadas en efectivo (092): salieron de la caja. */ ?>
                        <div><dt>− Devoluciones de reservas en efectivo <small>salieron de la caja</small></dt><dd>−<?php echo $din($r['devEfectivo']); ?></dd></div>
                        <div class="ar-rp__cuentas-total"><dt>Efectivo que queda</dt><dd><?php echo $din($r['efectivoNeto']); ?></dd></div>
                    <?php endif; ?>
                </dl>

                <?php if ($r['devoluciones'] > 0): ?>
                    <p class="ar-rp__aviso">
                        <i class="fas fa-circle-exclamation me-1" aria-hidden="true"></i>
                        Hubo <strong><?php echo $din($r['devoluciones']); ?></strong> en devoluciones del monedero.
                        Si se entregaron en efectivo, réstelas al contar.
                    </p>
                <?php endif; ?>

                <?php /* La cuenta se hace en pantalla y no se guarda. */ ?>
                <div class="row g-2 d-print-none">
                    <div class="col-6">
                        <label for="rpFondo" class="form-label small mb-1">Fondo inicial</label>
                        <div class="input-group">
                            <span class="input-group-text">$</span>
                            <input type="number" class="form-control" id="rpFondo" inputmode="decimal" step="0.01" min="0" placeholder="0.00">
                        </div>
                    </div>
                    <div class="col-6">
                        <label for="rpContado" class="form-label small mb-1">Efectivo contado</label>
                        <div class="input-group">
                            <span class="input-group-text">$</span>
                            <input type="number" class="form-control" id="rpContado" inputmode="decimal" step="0.01" min="0" placeholder="0.00">
                        </div>
                    </div>
                </div>
                <div class="ar-rp__resultado mt-3" id="rpResultado" aria-live="polite">
                    <div class="ar-rp__debe">Debe haber en caja <strong id="rpDebe"><?php echo $din($r['efectivoNeto']); ?></strong></div>
                    <div class="ar-rp__diferencia" id="rpDiferencia" hidden></div>
                </div>
            </div>
        </div>
    </div>

    <?php /* ===================== Ingresos por forma de pago ===================== */ ?>
    <div class="col-lg-7">
        <div class="card h-100 ar-rp__ancla" id="rpFormas">
            <div class="card-header">
                <h3 class="card-title mb-0"><i class="fas fa-layer-group me-2" aria-hidden="true"></i>Ingresos por forma de pago</h3>
            </div>
            <div class="card-body p-0">
                <ul class="ar-rp__formas">
                    <?php foreach ($datos['formas'] as $nombre => $fm):
                        $sale = str_starts_with($nombre, 'Devolución'); ?>
                        <li class="<?php echo $sale ? 'ar-rp__forma--info' : ''; ?>">
                            <span class="ar-rp__forma-nombre"><?php echo $e($nombre); ?>
                                <small><?php echo $fm['n']; ?> movimiento<?php echo $fm['n'] === 1 ? '' : 's'; ?><?php
                                    echo $fm['monedero'] ? ' · el cliente usó su ahorro' : ''; ?><?php
                                    echo ($fm['sinBanco'] ?? false) ? ' · sin banco: elija el banco en el detalle de cada reserva («Ajustar»)' : ''; ?><?php
                                    echo $sale ? ' · ' . ($fm['nota'] ?? 'salida') : ''; ?></small></span>
                            <strong><?php echo $sale ? '−' : ''; ?><?php echo $din($fm['total']); ?></strong>
                        </li>
                    <?php endforeach; ?>
                    <li class="ar-rp__formas-total"><span>Ingresos por reservas</span><strong><?php echo $din($r['ingresos']); ?></strong></li>
                </ul>
                <?php if (!empty($datos['ahorro'])): ?>
                    <?php /* El monedero, aparte: es de los clientes (2026-11-26). */ ?>
                    <div class="ar-rp__ahorro-titulo"><i class="fas fa-wallet me-1" aria-hidden="true"></i>Monedero de clientes <small>ahorro: no es ingreso</small></div>
                    <ul class="ar-rp__formas ar-rp__formas--ahorro">
                        <?php foreach ($datos['ahorro'] as $nombre => $a): ?>
                            <li class="ar-rp__forma--info">
                                <span class="ar-rp__forma-nombre"><?php echo $e($nombre); ?>
                                    <small><?php echo $a['n']; ?> movimiento<?php echo $a['n'] === 1 ? '' : 's'; ?><?php echo $a['salida'] ? ' · salida, no se resta sola' : ''; ?></small></span>
                                <strong><?php echo $a['salida'] ? '−' : ''; ?><?php echo $din($a['total']); ?></strong>
                            </li>
                        <?php endforeach; ?>
                        <li class="ar-rp__formas-total"><span>Ahorro neto de clientes</span><strong><?php echo $din($r['monederoNeto']); ?></strong></li>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php /* ===================== Por horario ===================== */ ?>
    <?php if ($horas): ?>
    <div class="col-lg-<?php echo count($datos['dias']) > 1 ? '7' : '12'; ?>">
        <div class="card h-100 ar-rp__ancla<?php echo $nHorasSin ? ' ar-rp--sin-plegado' : ''; ?>" id="rpHorarios">
            <div class="card-header d-flex flex-wrap align-items-baseline gap-2">
                <h3 class="card-title mb-0"><i class="far fa-clock me-2" aria-hidden="true"></i>Ingresos por horario</h3>
                <?php if ($picoHora !== null): ?>
                    <small class="text-body-secondary ms-auto">Horario más fuerte: <strong class="text-nowrap"><?php echo $franjaTexto($horas[$picoHora]); ?></strong></small>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php /* Una fila por franja de Horarios, una barra en un solo tono.
                         El valor va al lado de la barra (debajo, en el teléfono):
                         la lista sirve también de tabla. */ ?>
                <ol class="ar-rp__horas" aria-label="Ingresos de cada horario<?php echo $unDia ? '' : ', sumando los días del periodo'; ?>">
                    <?php foreach ($horas as $k => $v):
                        $ancho = $maxHora > 0 ? max($v['total'] > 0 ? 2 : 0, round($v['total'] / $maxHora * 100, 1)) : 0;
                        $meta = array_filter([$v['dias'], implode(', ', $v['instalaciones'])]);
                        $cuantas = $v['reservas'] . ' reserva' . ($v['reservas'] === 1 ? '' : 's'); ?>
                        <li class="<?php echo $k === $picoHora ? 'ar-rp__hora--pico' : ''; ?><?php echo $v['n'] === 0 ? ' ar-rp__hora--vacia' : ''; ?>"
                            title="<?php echo $e($franjaTexto($v) . ' · ' . $din($v['total']) . ($v['n'] ? ' · ' . $cuantas . ' · ' . $v['n'] . ' cobro' . ($v['n'] === 1 ? '' : 's') : ' · sin ingresos')); ?>"
                            tabindex="0">
                            <span class="ar-rp__hora-etq">
                                <strong><?php echo $franjaTexto($v); ?></strong>
                                <?php if (!$v['definida']): ?><span class="badge text-bg-warning ar-rp__fuera">Fuera de horario</span><?php endif; ?>
                                <?php if ($meta): ?><small><?php echo $e(implode(' · ', $meta)); ?></small><?php endif; ?>
                            </span>
                            <span class="ar-rp__hora-pista"><span class="ar-rp__hora-barra" style="width:<?php echo $ancho; ?>%"></span></span>
                            <span class="ar-rp__hora-val">
                                <strong><?php echo $v['n'] ? $din($v['total']) : '—'; ?></strong>
                                <small><?php echo $v['n'] ? $cuantas : 'sin ingresos'; ?><?php
                                    echo $v['monedero'] > 0 ? ' · ' . $din($v['monedero']) . ' monedero' : ''; ?></small>
                            </span>
                        </li>
                    <?php endforeach; ?>
                    <li class="ar-rp__horas-total">
                        <span class="ar-rp__hora-etq"><strong>Total en horarios</strong></span>
                        <span class="ar-rp__hora-pista" aria-hidden="true"></span>
                        <span class="ar-rp__hora-val"><strong><?php echo $din($totalHorarios); ?></strong></span>
                    </li>
                </ol>
                <?php if ($nHorasSin): ?>
                    <?php /* Teléfono: los horarios sin ingresos van plegados (siguen siendo un dato: la cancha estuvo parada). */ ?>
                    <button type="button" class="btn btn-sm btn-link ar-rp__ver-vacias d-sm-none px-0" aria-expanded="false" aria-controls="rpHorarios">
                        <i class="fas fa-chevron-down me-1" aria-hidden="true"></i>Ver <?php echo $nHorasSin; ?> horario<?php echo $nHorasSin === 1 ? '' : 's'; ?> sin ingresos
                    </button>
                <?php endif; ?>
                <p class="small text-body-secondary mb-0 mt-2">
                    Lo que pagaron las reservas según el horario (Arena › Horarios) en que se juegan, no la hora en que se cobró<?php echo $unDia ? '' : ', sumando todos los días del periodo'; ?>.
                    Incluye lo pagado con monedero.
                    <?php if ($r['depositos'] > 0): ?>Los depósitos al monedero (<?php echo $din($r['depositos']); ?>) son ahorro de los clientes: no son ingreso y no se cuentan aquí.<?php endif; ?>
                    <?php if (array_filter($horas, static fn ($v) => !$v['definida'])): ?>«Fuera de horario»: reservas en una hora que no está (o ya no está) en Horarios.<?php endif; ?>
                </p>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php /* ===================== Por día (periodos de varios días) ===================== */ ?>
    <?php if (count($datos['dias']) > 1): ?>
    <div class="col-lg-5">
        <div class="card h-100 ar-rp__ancla" id="rpDias">
            <div class="card-header">
                <h3 class="card-title mb-0"><i class="far fa-calendar me-2" aria-hidden="true"></i>Ingresos por día</h3>
            </div>
            <div class="card-body p-0">
                <ul class="ar-rp__formas">
                    <?php foreach ($datos['dias'] as $d => $v): ?>
                        <li>
                            <a class="ar-rp__forma-nombre" href="<?php echo $e($url(['desde' => $d, 'hasta' => $d])); ?>">
                                <?php echo $e(ucfirst($diasS[(int)date('w', strtotime($d))]) . ' ' . date('d/m', strtotime($d))); ?>
                                <small><?php echo $v['n']; ?> cobro<?php echo $v['n'] === 1 ? '' : 's'; ?></small></a>
                            <strong><?php echo $din($v['total']); ?></strong>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php /* ===================== Detalle ===================== */ ?>
    <div class="col-12">
        <div class="card ar-rp__ancla" id="rpDetalle">
            <div class="card-header d-flex flex-wrap align-items-center gap-2">
                <h3 class="card-title mb-0"><i class="fas fa-list me-2" aria-hidden="true"></i>Detalle</h3>
                <small class="text-body-secondary ms-auto" id="rpCuenta" aria-live="polite"><?php echo count($movs); ?> movimiento<?php echo count($movs) === 1 ? '' : 's'; ?>, en orden de hora</small>
            </div>
            <?php /* Buscar y filtrar en pantalla, sin recargar: no cambia las cifras de arriba ni lo que se exporta. */ ?>
            <div class="ar-rp__buscar d-print-none">
                <div class="input-group input-group-sm">
                    <span class="input-group-text"><i class="fas fa-magnifying-glass" aria-hidden="true"></i></span>
                    <input type="search" class="form-control" id="rpBuscar" placeholder="Buscar cliente, reserva, recibo…" title="Busca por cliente, reserva, recibo, referencia, forma de pago o cajero" aria-label="Buscar en el detalle" autocomplete="off">
                </div>
                <div class="ar-rp__chips" role="group" aria-label="Filtrar el detalle">
                    <button type="button" class="btn btn-sm btn-primary" data-filtro="" aria-pressed="true">Todos</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-filtro="cobro" aria-pressed="false">Cobros</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-filtro="efectivo" aria-pressed="false">Efectivo</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-filtro="banco" aria-pressed="false">Bancos</button>
                    <?php if ($nAhorro): ?><button type="button" class="btn btn-sm btn-outline-secondary" data-filtro="ahorro" aria-pressed="false">Monedero</button><?php endif; ?>
                    <?php if ($nSalidas): ?><button type="button" class="btn btn-sm btn-outline-secondary" data-filtro="salida" aria-pressed="false">Devoluciones</button><?php endif; ?>
                </div>
            </div>
            <div class="card-body p-0">
                <?php /* Tabla en escritorio; una ficha por cobro por debajo de 992 px. */ ?>
                <table class="table mb-0 ar-rp__tabla">
                    <thead>
                        <tr>
                            <th>Hora</th>
                            <th>Cliente y reserva</th>
                            <th>Forma</th>
                            <th>Cajero</th>
                            <th class="text-end">Valor</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($movs as $m):
                        $salida = in_array($m['tipo'], ['devolucion', 'devreserva'], true);
                        $clase = $salida ? 'ar-rp__mov--salida' : ($m['esMonedero'] ? 'ar-rp__mov--monedero' : '');
                        /* Etiquetas para los filtros: qué es y por dónde entró el dinero. */
                        $etiquetas = [];
                        if ($m['tipo'] === 'pago') { $etiquetas[] = 'cobro'; }
                        if (in_array($m['tipo'], ['deposito', 'devolucion'], true)) { $etiquetas[] = 'ahorro'; }
                        if ($salida) { $etiquetas[] = 'salida'; }
                        if ($m['codigoForma'] === 'EFE') { $etiquetas[] = 'efectivo'; }
                        elseif (!$m['esMonedero'] && $m['codigoForma'] !== 'MON' && $m['tipo'] !== 'devolucion') { $etiquetas[] = 'banco'; }
                        $texto = mb_strtolower(implode(' ', [$m['cliente'], $m['reserva'], $m['recibo'], $m['referencia'], $m['cajero'], $m['detalle'], $m['forma']]), 'UTF-8'); ?>
                        <tr class="<?php echo $clase; ?>" data-tipo="<?php echo $e(implode(' ', $etiquetas)); ?>" data-texto="<?php echo $e($texto); ?>">
                            <td class="ar-rp__c-hora">
                                <strong><?php echo date('H:i', $m['ts']); ?></strong>
                                <?php $diaMov = $m['dia'] ?? date('Y-m-d', $m['ts']); ?>
                                <?php if (!$unDia): ?><small class="d-block text-body-secondary"><?php echo date('d/m/Y', strtotime($diaMov)); ?></small><?php endif; ?>
                                <?php if ($diaMov !== date('Y-m-d', $m['ts'])): ?>
                                    <small class="d-block text-body-secondary" title="Cobrado el <?php echo date('d/m/Y H:i', $m['ts']); ?>, después de jugar: cuenta en el día de la reserva"><i class="fas fa-moon me-1" aria-hidden="true"></i>madrugada</small>
                                <?php endif; ?>
                            </td>
                            <td class="ar-rp__c-quien">
                                <strong><?php echo $e($m['cliente']); ?></strong>
                                <small class="d-block text-body-secondary">
                                    <?php if ($m['reserva'] !== ''): ?>
                                        <a href="<?php echo APP_URL; ?>reservaDetalle/?id=<?php echo $m['reservaId']; ?>"><?php echo $e($m['reserva']); ?></a> ·
                                    <?php endif; ?>
                                    <?php echo $e($m['detalle']); ?>
                                </small>
                            </td>
                            <td class="ar-rp__c-forma">
                                <?php echo $e($m['forma']); ?>
                                <?php if ($m['referencia'] !== ''): ?><small class="d-block text-body-secondary">Ref. <?php echo $e($m['referencia']); ?></small><?php endif; ?>
                                <?php if ($m['recibido'] !== null && $m['vuelto'] > 0): ?>
                                    <small class="d-block text-body-secondary">Recibió <?php echo $din($m['recibido']); ?> · vuelto <?php echo $din($m['vuelto']); ?><?php echo $m['vueltoAMonedero'] ? ' al monedero' : ' entregado'; ?></small>
                                <?php endif; ?>
                            </td>
                            <td class="ar-rp__c-cajero"><i class="fas fa-user me-1 text-body-secondary d-lg-none" aria-hidden="true"></i><?php echo $e($m['cajero']); ?></td>
                            <td class="ar-rp__c-valor text-end">
                                <strong class="ar-rp__monto"><?php echo $salida ? '−' : ''; ?><?php echo $din($m['valor']); ?></strong>
                                <?php /* Las notas y el recibo: debajo del valor en escritorio; al pie de la ficha en el teléfono. */ ?>
                                <div class="ar-rp__extra">
                                    <?php if ($m['esMonedero']): ?><small class="ar-rp__nota-mov">con su monedero</small><?php endif; ?>
                                    <?php if ($m['tipo'] === 'pago' && $m['codigoForma'] === 'TRA'): ?><small class="ar-rp__nota-mov ar-rp__nota-mov--alerta">sin banco</small><?php endif; ?>
                                    <?php if (in_array($m['tipo'], ['deposito', 'devolucion'], true)): ?><small class="ar-rp__nota-mov">ahorro del cliente · no es ingreso</small><?php endif; ?>
                                    <?php if ($m['recibo'] !== ''): ?>
                                        <a class="ar-rp__recibo d-print-none" href="<?php echo APP_URL; ?>reciboPago/?id=<?php echo $m['id']; ?>"
                                           title="Ver el recibo <?php echo $e($m['recibo']); ?>"><i class="fas fa-receipt me-1" aria-hidden="true"></i><?php echo $e($m['recibo']); ?></a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="ar-rp__sin-resultados text-body-secondary text-center p-4 mb-0" id="rpSinResultados" hidden>
                    <i class="fas fa-filter-circle-xmark d-block fs-3 mb-2" aria-hidden="true"></i>Ningún movimiento coincide con la búsqueda o el filtro.
                </p>
            </div>
        </div>
    </div>
</div>

<script>
/* Cuadre en pantalla: fondo + efectivo cobrado frente a lo contado. No se
   guarda ni se envía. */
(function () {
    var cuadre = document.getElementById('rpCuadre');
    if (!cuadre) { return; }
    var esperado = parseFloat(cuadre.dataset.esperado) || 0;
    var fondo = document.getElementById('rpFondo'), contado = document.getElementById('rpContado');
    var debe = document.getElementById('rpDebe'), dif = document.getElementById('rpDiferencia');
    var dinero = function (v) { return '$' + Math.abs(v).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','); };
    function calcular() {
        var total = Math.round((esperado + (parseFloat(fondo.value) || 0)) * 100) / 100;
        debe.textContent = dinero(total);
        if (contado.value === '') { dif.hidden = true; return; }
        var d = Math.round(((parseFloat(contado.value) || 0) - total) * 100) / 100;
        dif.hidden = false;
        dif.className = 'ar-rp__diferencia ' + (d === 0 ? 'is-ok' : (d > 0 ? 'is-sobra' : 'is-falta'));
        dif.innerHTML = d === 0
            ? '<i class="fas fa-circle-check me-1" aria-hidden="true"></i>La caja cuadra'
            : (d > 0 ? '<i class="fas fa-circle-up me-1" aria-hidden="true"></i>Sobrante de <strong>' + dinero(d) + '</strong>'
                     : '<i class="fas fa-circle-down me-1" aria-hidden="true"></i>Faltante de <strong>' + dinero(d) + '</strong>');
    }
    fondo.addEventListener('input', calcular);
    contado.addEventListener('input', calcular);
})();

/* Detalle: buscar y filtrar en pantalla (no cambia cifras ni exportación). */
(function () {
    var buscar = document.getElementById('rpBuscar');
    if (!buscar) { return; }
    var filas = Array.prototype.slice.call(document.querySelectorAll('.ar-rp__tabla > tbody > tr'));
    var chips = Array.prototype.slice.call(document.querySelectorAll('.ar-rp__chips [data-filtro]'));
    var cuenta = document.getElementById('rpCuenta'), vacio = document.getElementById('rpSinResultados');
    var total = filas.length, filtro = '';
    var sinTildes = function (s) { return s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); };
    filas.forEach(function (tr) { tr.dataset.busca = sinTildes(tr.dataset.texto || ''); });
    function aplicar() {
        var q = sinTildes(buscar.value.trim()), n = 0;
        filas.forEach(function (tr) {
            var ok = (!filtro || (' ' + tr.dataset.tipo + ' ').indexOf(' ' + filtro + ' ') !== -1)
                  && (!q || tr.dataset.busca.indexOf(q) !== -1);
            tr.hidden = !ok;
            if (ok) { n++; }
        });
        vacio.hidden = n > 0;
        cuenta.textContent = n === total
            ? total + (total === 1 ? ' movimiento' : ' movimientos') + ', en orden de hora'
            : n + ' de ' + total + (total === 1 ? ' movimiento' : ' movimientos');
    }
    chips.forEach(function (b) {
        b.addEventListener('click', function () {
            filtro = b.dataset.filtro;
            chips.forEach(function (c) {
                var activo = c === b;
                c.classList.toggle('btn-primary', activo);
                c.classList.toggle('btn-outline-secondary', !activo);
                c.setAttribute('aria-pressed', activo ? 'true' : 'false');
            });
            aplicar();
        });
    });
    buscar.addEventListener('input', aplicar);
})();

/* Teléfono: mostrar u ocultar los horarios sin ingresos. */
(function () {
    var btn = document.querySelector('.ar-rp__ver-vacias'), card = document.getElementById('rpHorarios');
    if (!btn || !card) { return; }
    var texto = btn.innerHTML;
    btn.addEventListener('click', function () {
        var abierto = card.classList.toggle('ar-rp--vacias-abiertas');
        btn.setAttribute('aria-expanded', abierto ? 'true' : 'false');
        btn.innerHTML = abierto ? '<i class="fas fa-chevron-up me-1" aria-hidden="true"></i>Ocultar los horarios sin ingresos' : texto;
    });
})();
</script>
<?php endif; ?>

</div>

<style>
.ar-rp { --rp-tono: #0e7490; --rp-pista: var(--bs-tertiary-bg); }
[data-bs-theme="dark"] .ar-rp { --rp-tono: #22d3ee; }

.ar-rp__atajos { display: flex; flex-wrap: wrap; gap: .4rem; }
.ar-rp__ahorro-titulo { padding: .6rem 1rem .35rem; font-weight: 600; font-size: .9rem; border-top: 2px solid var(--bs-border-color); background: var(--bs-tertiary-bg); }
.ar-rp__ahorro-titulo small { font-weight: 400; color: var(--bs-secondary-color); margin-left: .25rem; }
.ar-rp__atajos .btn { border-radius: 2rem; }
.ar-rp__cabecera { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: .75rem; margin: .25rem 0 1rem; }
.ar-rp__titulo { font-size: 1.25rem; font-weight: 700; margin: 0; }
.ar-rp__sub { color: var(--bs-secondary-color); font-size: .9rem; }
.ar-rp__exportar { display: flex; gap: .5rem; }
.ar-rp__ancla { scroll-margin-top: 4.5rem; }

/* ---- Accesos a cada sección (teléfono y tableta) ---- */
.ar-rp__nav { display: flex; gap: .4rem; overflow-x: auto; scrollbar-width: none; margin: -.25rem 0 .9rem; padding-bottom: .1rem; }
.ar-rp__nav::-webkit-scrollbar { display: none; }
.ar-rp__nav a {
    flex: none; display: inline-flex; align-items: center; gap: .4rem; min-height: 2.4rem; padding: .3rem .85rem;
    border: 1px solid var(--bs-border-color); border-radius: 2rem; background: var(--bs-body-bg);
    color: var(--bs-body-color); text-decoration: none; font-size: .875rem; white-space: nowrap;
}
.ar-rp__nav a i { color: var(--rp-tono); }
.ar-rp__nav a:active { background: var(--bs-tertiary-bg); }

/* ---- Buscar y filtrar el detalle ---- */
.ar-rp__buscar { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .75rem; padding: .75rem 1rem; border-bottom: 1px solid var(--bs-border-color-translucent); }
.ar-rp__buscar .input-group { flex: 1 1 16rem; max-width: 26rem; }
.ar-rp__chips { display: flex; flex-wrap: wrap; gap: .35rem; }
.ar-rp__chips .btn { border-radius: 2rem; }
.ar-rp__extra small { display: block; color: var(--bs-secondary-color); }
.ar-rp__extra .ar-rp__nota-mov--alerta { color: var(--bs-warning-text-emphasis); }

/* ---- Cifras ---- */
.ar-rp__cifras { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); gap: .75rem; margin-bottom: 1rem; }
.ar-rp__cifra {
    display: flex; flex-direction: column; gap: .2rem; padding: .85rem 1rem;
    border: 1px solid var(--bs-border-color); border-radius: var(--bs-border-radius-lg); background: var(--bs-body-bg);
}
.ar-rp__cifra--principal { border-color: var(--rp-tono); box-shadow: inset 4px 0 0 var(--rp-tono); }
.ar-rp__cifra--info { background: var(--bs-tertiary-bg); }
.ar-rp__rotulo { display: flex; align-items: center; gap: .45rem; font-size: .8rem; text-transform: uppercase; letter-spacing: .03em; color: var(--bs-secondary-color); }
.ar-rp__rotulo i { color: var(--rp-tono); }
.ar-rp__valor { font-size: 1.6rem; line-height: 1.15; font-variant-numeric: tabular-nums; color: var(--bs-emphasis-color); }
.ar-rp__cifra--principal .ar-rp__valor { font-size: 2rem; }
.ar-rp__nota { font-size: .8rem; color: var(--bs-secondary-color); }

/* ---- Cuadre ---- */
.ar-rp__cuentas { margin: 0 0 1rem; }
.ar-rp__cuentas > div { display: flex; justify-content: space-between; gap: 1rem; padding: .4rem 0; border-bottom: 1px dashed var(--bs-border-color); }
.ar-rp__cuentas dt { font-weight: 400; }
.ar-rp__cuentas dt small { display: block; color: var(--bs-secondary-color); }
.ar-rp__cuentas dd { margin: 0; font-variant-numeric: tabular-nums; white-space: nowrap; }
.ar-rp__cuentas-total { border-bottom: 0 !important; font-weight: 700; font-size: 1.05rem; }
.ar-rp__cuentas-total dt { font-weight: 700; }
.ar-rp__aviso { font-size: .85rem; padding: .5rem .65rem; border-radius: .4rem; background: var(--bs-warning-bg-subtle); color: var(--bs-warning-text-emphasis); }
.ar-rp__debe { display: flex; justify-content: space-between; gap: .75rem; font-size: 1.05rem; }
.ar-rp__debe strong { font-variant-numeric: tabular-nums; }
.ar-rp__diferencia { margin-top: .5rem; padding: .55rem .75rem; border-radius: .4rem; font-weight: 600; }
.ar-rp__diferencia.is-ok    { background: var(--bs-success-bg-subtle); color: var(--bs-success-text-emphasis); }
.ar-rp__diferencia.is-sobra { background: var(--bs-warning-bg-subtle); color: var(--bs-warning-text-emphasis); }
.ar-rp__diferencia.is-falta { background: var(--bs-danger-bg-subtle);  color: var(--bs-danger-text-emphasis); }

/* ---- Listas (por forma, por día) ---- */
.ar-rp__formas { list-style: none; margin: 0; padding: 0; }
.ar-rp__formas li { display: flex; justify-content: space-between; align-items: center; gap: 1rem; padding: .65rem 1rem; border-bottom: 1px solid var(--bs-border-color-translucent); }
.ar-rp__formas li strong { font-variant-numeric: tabular-nums; white-space: nowrap; }
.ar-rp__forma-nombre small { display: block; font-size: .8rem; color: var(--bs-secondary-color); }
.ar-rp__forma--info { color: var(--bs-secondary-color); background: var(--bs-tertiary-bg); }
.ar-rp__formas-total { border-bottom: 0 !important; font-weight: 700; font-size: 1.05rem; }

/* ---- Por horario: una serie, un tono; barra fina con el extremo redondeado.
        Escritorio: franja (con días y canchas) · barra · valor. ---- */
.ar-rp__horas { list-style: none; margin: 0; padding: 0; display: grid; gap: .15rem; }
.ar-rp__horas li {
    display: grid; grid-template-columns: minmax(9rem, 14rem) minmax(0, 1fr) 8.5rem; align-items: center; gap: .75rem;
    padding: .45rem .5rem; border-radius: .4rem;
}
.ar-rp__horas li:hover, .ar-rp__horas li:focus-visible { background: var(--bs-tertiary-bg); outline: none; }
.ar-rp__hora-etq { min-width: 0; }
.ar-rp__hora-etq strong { font-variant-numeric: tabular-nums; font-weight: 600; white-space: nowrap; }
.ar-rp__hora-etq small, .ar-rp__hora-val small { display: block; font-size: .78rem; color: var(--bs-secondary-color); line-height: 1.3; }
.ar-rp__fuera { font-size: .68rem; font-weight: 600; vertical-align: .1em; margin-left: .25rem; }
.ar-rp__hora-pista { height: .7rem; }
.ar-rp__hora-barra { display: block; height: 100%; background: var(--rp-tono); border-radius: 0 4px 4px 0; opacity: .75; }
.ar-rp__hora--pico .ar-rp__hora-barra { opacity: 1; }
.ar-rp__hora--pico .ar-rp__hora-etq strong { color: var(--bs-emphasis-color); font-weight: 700; }
.ar-rp__hora-val { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.ar-rp__hora-val strong { font-weight: 600; }
.ar-rp__hora--vacia .ar-rp__hora-etq strong, .ar-rp__hora--vacia .ar-rp__hora-val strong { color: var(--bs-secondary-color); font-weight: 400; }
.ar-rp__horas li.ar-rp__horas-total { border-top: 1px solid var(--bs-border-color); border-radius: 0; margin-top: .25rem; padding-top: .65rem; }
.ar-rp__horas li.ar-rp__horas-total:hover { background: none; }
.ar-rp__horas-total strong { font-weight: 700 !important; font-size: 1.05rem; }

/* ---- Detalle ---- */
.ar-rp__tabla td { vertical-align: top; }
.ar-rp__mov--monedero td { color: var(--bs-secondary-color); }
.ar-rp__mov--salida .ar-rp__c-valor strong { color: var(--bs-danger-text-emphasis); }
.ar-rp__c-valor strong { display: block; }
.ar-rp__recibo { display: inline-block; margin-top: .2rem; font-size: .8rem; white-space: nowrap; }
.ar-rp__vacio { text-align: center; padding: 2.5rem 1rem; }
.ar-rp__vacio > i { font-size: 2rem; color: var(--bs-secondary-color); margin-bottom: .75rem; }

@media (max-width: 991.98px) {
    .ar-rp__tabla, .ar-rp__tabla > tbody { display: block; }
    .ar-rp__tabla > thead { display: none; }
    .ar-rp__tabla > tbody { padding: .6rem; }
    /*
    | Una ficha por movimiento. Antes las notas del valor («ahorro del
    | cliente · no es ingreso») ensanchaban la columna del valor y el nombre
    | del cliente quedaba en una columna de dos letras. Ahora el valor va
    | solo arriba a la derecha y sus notas y el recibo, al pie a lo ancho:
    |
    |   hora   cliente · reserva       valor
    |   hora   forma de pago
    |          cajero
    |   [notas]  [recibo]
    */
    .ar-rp__tabla > tbody > tr {
        display: grid; grid-template-columns: 4.3rem minmax(0, 1fr) auto; gap: .2rem .7rem;
        grid-template-areas: "hora quien valor" "hora forma forma" "hora cajero cajero" "extra extra extra";
        padding: .75rem; margin-bottom: .6rem;
        border: 1px solid var(--bs-border-color); border-radius: var(--bs-border-radius-lg); background: var(--bs-body-bg);
    }
    .ar-rp__tabla > tbody > tr[hidden] { display: none; }
    .ar-rp__tabla > tbody > tr.ar-rp__mov--monedero { background: var(--bs-tertiary-bg); }
    .ar-rp__tabla > tbody > tr.ar-rp__mov--salida { box-shadow: inset 3px 0 0 var(--bs-danger); }
    .ds-core .ar-rp__tabla > tbody > tr > td { display: block; padding: 0 !important; border: 0; background: transparent; }
    .ds-core .ar-rp__tabla > tbody > tr > td.ar-rp__c-valor { display: contents; }
    .ar-rp__c-hora   { grid-area: hora; }
    .ar-rp__c-hora small { white-space: nowrap; font-size: .75rem; }
    .ar-rp__c-quien  { grid-area: quien; min-width: 0; overflow-wrap: anywhere; }
    .ar-rp__monto    { grid-area: valor; text-align: right; white-space: nowrap; font-size: 1.05rem; }
    .ar-rp__c-forma  { grid-area: forma; font-size: .9rem; min-width: 0; }
    .ar-rp__c-cajero { grid-area: cajero; font-size: .8rem; color: var(--bs-secondary-color); }
    .ar-rp__extra {
        grid-area: extra; display: flex; flex-wrap: wrap; align-items: center; gap: .35rem .5rem;
        margin-top: .35rem; padding-top: .45rem; border-top: 1px dashed var(--bs-border-color); text-align: left;
    }
    .ar-rp__extra:not(:has(small, a)) { display: none; }
    .ar-rp__extra small {
        display: inline-block; padding: .1rem .5rem; border-radius: 2rem; font-size: .75rem;
        background: var(--bs-secondary-bg-subtle); color: var(--bs-secondary-text-emphasis);
    }
    .ar-rp__extra .ar-rp__nota-mov--alerta { background: var(--bs-warning-bg-subtle); }
    .ar-rp__recibo { margin: 0 0 0 auto; padding: .3rem .6rem; border: 1px solid var(--bs-border-color); border-radius: 2rem; text-decoration: none; }
    .ar-rp__buscar .input-group { max-width: none; }
}
@media (max-width: 575.98px) {
    .ar-rp__atajos .btn { flex: 1 1 auto; min-height: 2.5rem; display: inline-flex; align-items: center; justify-content: center; }
    .ar-rp__filtros .form-control, .ar-rp__filtros .form-select { min-height: 2.75rem; font-size: 1rem; }
    .ar-rp__filtros .btn-primary { min-height: 2.75rem; }
    .ar-rp__cifras { grid-template-columns: 1fr 1fr; gap: .5rem; }
    .ar-rp__cifra { padding: .7rem .75rem; }
    /* Principal arriba a lo ancho, dos en fila y la de monedero (informativa) a lo ancho al pie. */
    .ar-rp__cifra--principal, .ar-rp__cifra--info { grid-column: 1 / -1; }
    .ar-rp__valor { font-size: 1.3rem; }
    .ar-rp__cifra--principal .ar-rp__valor { font-size: 1.9rem; }
    .ar-rp__exportar { width: 100%; }
    .ar-rp__exportar .btn { flex: 1 1 0; min-height: 2.75rem; }
    .ar-rp__cuadre input { min-height: 2.75rem; font-size: 1rem; }
    /* Teléfono: cada franja es una ficha. Arriba la franja y el valor, la
       barra debajo a lo ancho; los días y canchas, y las reservas, al pie
       de cada lado. */
    .ar-rp__horas { gap: .5rem; }
    .ar-rp__horas li {
        grid-template-columns: minmax(0, 1fr) auto;
        grid-template-areas: "etq val" "pista pista";
        gap: .35rem .75rem; padding: .7rem .75rem;
        border: 1px solid var(--bs-border-color-translucent); border-radius: var(--bs-border-radius-lg);
    }
    .ar-rp__hora-etq { grid-area: etq; }
    .ar-rp__hora-val { grid-area: val; }
    .ar-rp__hora-pista { grid-area: pista; height: .55rem; }
    .ar-rp__hora-etq strong, .ar-rp__hora-val strong { font-size: 1rem; }
    .ar-rp__hora-etq small { white-space: normal; }
    .ar-rp__horas li.ar-rp__horas-total { grid-template-areas: "etq val"; border: 0; border-top: 1px solid var(--bs-border-color); border-radius: 0; }
    .ar-rp__horas-total .ar-rp__hora-pista { display: none; }
    /* Los horarios sin ingresos, plegados hasta que se pidan. */
    .ar-rp--sin-plegado:not(.ar-rp--vacias-abiertas) .ar-rp__hora--vacia { display: none; }
    .ar-rp__horas li.ar-rp__hora--vacia { padding: .45rem .75rem; }
    .ar-rp__horas li.ar-rp__hora--vacia .ar-rp__hora-pista { display: none; }
    /* Buscar y filtrar: el buscador a lo ancho y los filtros en una fila que se desliza. */
    .ar-rp__buscar { padding: .65rem .75rem; }
    .ar-rp__buscar .input-group { flex-basis: 100%; }
    .ar-rp__buscar .form-control { min-height: 2.5rem; font-size: 1rem; }
    .ar-rp__chips { flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; width: 100%; }
    .ar-rp__chips::-webkit-scrollbar { display: none; }
    .ar-rp__chips .btn { flex: none; min-height: 2.25rem; }
    .ar-rp__tabla > tbody { padding: .5rem; }
}

/* ---- Impresión: sólo el reporte ---- */
@media print {
    .app-sidebar, .app-header, .app-footer, .app-content-header .breadcrumb { display: none !important; }
    .app-wrapper, .app-main { margin: 0 !important; padding: 0 !important; }
    .ar-rp .card { break-inside: avoid; box-shadow: none !important; }
    .ar-rp__tabla > tbody > tr { break-inside: avoid; }
    .ar-rp__hora-barra { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .ar-rp a { color: inherit !important; text-decoration: none !important; }
}
</style>

<?php require_once __DIR__ . "/inc/layout-bottom.php"; ?>
