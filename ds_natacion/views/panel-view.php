<?php
/*
| Panel de Natación.
|
| Contesta lo que pregunta quien abre la piscina por la mañana:
|   1. ¿Qué tengo que hacer?   accesos: Cobrar, Nuevo nadador.
|   2. ¿Cómo va la caja?       hoy y el mes (sólo con permiso sobre
|                              Ingresos: el dinero no se enseña a cualquiera).
|   3. ¿Qué clases hay hoy?    con instructor, carril e inscritos.
|   4. ¿Quién debe?            el total por cobrar, con enlace.
*/

use natacion\controllers\cajaController;
use natacion\controllers\natacionController;

$insCaja     = new cajaController();
$insNatacion = $insCaja;
$tituloVista = 'Panel';
$vistaActual = 'panel';

$verDinero  = usuario_tiene_permiso('ingresoList');
$verDeuda   = usuario_tiene_permiso('pendienteList');
$op         = $insCaja->resumenOperacion();
$caja       = $verDinero ? $insCaja->resumenCaja() : null;
$pendientes = $verDeuda ? $insCaja->pendientes() : [];
$porCobrar  = round(array_sum(array_column($pendientes, 'saldo')), 2);
$clases     = $insCaja->clasesDelDia((int)date('N'));
$ultimos    = $verDinero ? $insCaja->recibos(['desde' => date('Y-m-d', strtotime('-7 days')), 'hasta' => date('Y-m-d')], 6) : [];
$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
$n = static fn (int $c, string $uno, string $varios) => $c . ' ' . ($c === 1 ? $uno : $varios);
$ahora = date('H:i');

require __DIR__ . '/inc/layout-top.php';
?>
<?php if ($op['piscinas'] === 0): ?>
    <div class="alert alert-info d-flex gap-2 align-items-center">
        <i class="fas fa-info-circle"></i>
        <div>Para empezar, registre la piscina y sus tarifas en
            <?php if (usuario_tiene_permiso('piscinaList')): ?><a href="<?php echo APP_URL; ?>piscinaForm/">Configuración › Piscinas y tarifas</a><?php else: ?>Configuración › Piscinas y tarifas (pídalo a un administrador)<?php endif; ?>.</div>
    </div>
<?php endif; ?>

<div class="d-flex flex-wrap gap-2 mb-3 nt-touch">
    <?php if (puede_crear('cobroForm')): ?><a class="btn btn-success btn-lg" href="<?php echo APP_URL; ?>cobroForm/"><i class="fas fa-cash-register me-1"></i> Cobrar</a><?php endif; ?>
    <?php if (puede_crear('nadadorList')): ?><a class="btn btn-outline-primary btn-lg" href="<?php echo APP_URL; ?>nadadorForm/"><i class="fas fa-user-plus me-1"></i> Nuevo nadador</a><?php endif; ?>
    <?php if (puede_crear('egresoList')): ?><a class="btn btn-outline-secondary btn-lg" href="<?php echo APP_URL; ?>egresoForm/"><i class="fas fa-file-invoice-dollar me-1"></i> Egreso</a><?php endif; ?>
</div>

<?php if ($caja): ?>
<div class="nt-kpis">
    <a class="nt-kpi" href="<?php echo APP_URL; ?>ingresoList/?desde=<?php echo date('Y-m-d'); ?>&hasta=<?php echo date('Y-m-d'); ?>">
        <div class="nt-kpi__icono is-verde"><i class="fas fa-cash-register"></i></div>
        <div><div class="nt-kpi__valor"><?php echo natacionController::dinero2($caja['ingresosHoy']); ?></div>
             <div class="nt-kpi__texto">cobrado hoy · <?php echo $n((int)$caja['recibosHoy'], 'recibo', 'recibos'); ?></div></div></a>
    <div class="nt-kpi"><div class="nt-kpi__icono"><i class="fas fa-ticket-alt"></i></div>
        <div><div class="nt-kpi__valor"><?php echo (int)$caja['entradasHoy']; ?></div><div class="nt-kpi__texto">entradas vendidas hoy</div></div></div>
    <a class="nt-kpi" href="<?php echo APP_URL; ?>ingresoList/">
        <div class="nt-kpi__icono is-verde"><i class="fas fa-arrow-up"></i></div>
        <div><div class="nt-kpi__valor"><?php echo natacionController::dinero2($caja['ingresosMes']); ?></div><div class="nt-kpi__texto">ingresos del mes</div></div></a>
    <a class="nt-kpi" href="<?php echo APP_URL; ?>egresoList/">
        <div class="nt-kpi__icono is-rojo"><i class="fas fa-arrow-down"></i></div>
        <div><div class="nt-kpi__valor"><?php echo natacionController::dinero2($caja['egresosMes']); ?></div><div class="nt-kpi__texto">egresos del mes</div></div></a>
    <div class="nt-kpi">
        <div class="nt-kpi__icono <?php echo $caja['ingresosMes'] - $caja['egresosMes'] >= 0 ? 'is-verde' : 'is-rojo'; ?>"><i class="fas fa-balance-scale"></i></div>
        <div><div class="nt-kpi__valor"><?php echo natacionController::dinero2($caja['ingresosMes'] - $caja['egresosMes']); ?></div><div class="nt-kpi__texto">saldo del mes</div></div></div>
    <?php if ($verDeuda): ?>
    <a class="nt-kpi" href="<?php echo APP_URL; ?>pendienteList/">
        <div class="nt-kpi__icono is-ambar"><i class="fas fa-hand-holding-usd"></i></div>
        <div><div class="nt-kpi__valor"><?php echo natacionController::dinero2($porCobrar); ?></div><div class="nt-kpi__texto">por cobrar · <?php echo $n(count($pendientes), 'nadador', 'nadadores'); ?></div></div></a>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="nt-kpis">
    <a class="nt-kpi" href="<?php echo APP_URL; ?>nadadorList/"><div class="nt-kpi__icono"><i class="fas fa-swimmer"></i></div>
        <div><div class="nt-kpi__valor"><?php echo $op['nadadores']; ?></div><div class="nt-kpi__texto">nadadores activos · <?php echo $n($op['menores'], 'menor', 'menores'); ?></div></div></a>
    <a class="nt-kpi" href="<?php echo APP_URL; ?>cursoList/"><div class="nt-kpi__icono"><i class="fas fa-chalkboard-teacher"></i></div>
        <div><div class="nt-kpi__valor"><?php echo $op['cursos']; ?></div><div class="nt-kpi__texto">cursos · <?php echo $n($op['inscritos'], 'inscripción', 'inscripciones'); ?></div></div></a>
    <div class="nt-kpi"><div class="nt-kpi__icono"><i class="fas fa-water"></i></div>
        <div><div class="nt-kpi__valor"><?php echo $op['planes']; ?></div><div class="nt-kpi__texto">planes de uso activos</div></div></div>
</div>

<div class="row">
<div class="col-lg-7 mb-3">
    <div class="card h-100">
        <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-calendar-day me-1"></i> Clases de hoy · <?php echo $h(NATACION_DIAS[(int)date('N')]); ?></h3></div>
        <?php if (!$clases): ?>
            <div class="card-body text-muted">No hay clases programadas hoy.</div>
        <?php else: ?>
        <ul class="list-group list-group-flush">
            <?php foreach ($clases as $c): $ahoraEn = $c['inicio'] <= $ahora && $ahora < $c['fin']; $paso = $c['fin'] <= $ahora; ?>
                <li class="list-group-item d-flex justify-content-between align-items-center gap-2 <?php echo $paso ? 'text-muted' : ''; ?>">
                    <div>
                        <strong class="nt-num"><?php echo $h($c['inicio'] . '–' . $c['fin']); ?></strong>
                        <?php if ($ahoraEn): ?><span class="badge text-bg-success ms-1">Ahora</span><?php endif; ?>
                        <a href="<?php echo APP_URL; ?>cursoInscritos/?id=<?php echo (int)$c['curso_id']; ?>" class="d-block"><?php echo $h($c['curso_nombre']); ?></a>
                        <span class="nt-sub"><?php echo $h(($c['instructor_nombre'] ?: 'Sin instructor') . ($c['horario_carril'] ? ' · carril ' . $c['horario_carril'] : '') . ' · ' . $c['piscina_nombre']); ?></span>
                    </div>
                    <span class="badge text-bg-light border"><?php echo (int)$c['inscritos']; ?> <i class="fas fa-swimmer"></i></span>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
</div>
<?php if ($verDinero): ?>
<div class="col-lg-5 mb-3">
    <div class="card h-100">
        <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-receipt me-1"></i> Últimos cobros</h3></div>
        <?php if (!$ultimos): ?>
            <div class="card-body text-muted">Sin cobros en los últimos 7 días.</div>
        <?php else: ?>
        <ul class="list-group list-group-flush">
            <?php foreach ($ultimos as $r): ?>
                <li class="list-group-item d-flex justify-content-between gap-2">
                    <div><a href="<?php echo APP_URL; ?>reciboVer/?id=<?php echo (int)$r['recibo_id']; ?>">Nº <?php echo cajaController::numeroRecibo($r['recibo_numero']); ?></a>
                        · <?php echo $h($r['cliente']); ?><span class="nt-sub"><?php echo $h($r['recibo_fecha']); ?></span></div>
                    <strong class="nt-num"><?php echo natacionController::dinero2($r['recibo_total']); ?></strong>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
</div>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
