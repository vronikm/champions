<?php
/*
| Arena › Reportes › Ganancias (migración 101).
|
| La ganancia del período en una sola pantalla:
|   Instalaciones = lo pagado por reservas, también con monedero (el monedero
|                   en sí es ahorro de los clientes, no ingreso) − Egresos Instalaciones
|   Bar           = lo vendido + otros ingresos de caja − egresos del bar (Egresos,
|                   egresos anotados en caja y pagos de compras)
|   Total         = las dos
| con el detalle por día (o por mes si el período pasa de dos meses). Los
| cálculos son los de posController::resumenGanancias, los mismos de cada
| pantalla de egresos.
|
| 2026-12-01, como Reportes › Pagos:
|   · PDF y Excel en lugar de «Imprimir» (permiso «exportar» sobre
|     reporteGanancias), armados por inc/exportar-reporteGanancias.php con
|     las mismas cifras;
|   · «¿En qué se gastó?»: los egresos por categoría, de las dos áreas;
|   · día por día con sus ingresos y egresos, una barra por la ganancia (o
|     la pérdida) y filtros; en el teléfono, accesos a cada sección.
*/

use arena\controllers\posController;

$insArena = $pos = new posController();

$tituloVista = 'Ganancias';
$vistaActual = 'reporteGanancias';

require __DIR__ . '/inc/egresos-periodo.php';

$g    = $pos->resumenGanancias($desde, $hasta);
$inst = $g['inst'];
$bar  = $g['bar'];
$conInstalaciones = $pos->egresosConAmbito();
$puedeExportar = puede_exportar('reporteGanancias');
$formato = in_array($_GET['exportar'] ?? '', ['pdf', 'xlsx'], true) ? $_GET['exportar'] : '';

$fechaCorta    = static fn ($d) => date('d/m/Y', strtotime($d));
$diasSemana    = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
$meses         = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$tituloPeriodo = $desde === $hasta ? $fechaCorta($desde) : $fechaCorta($desde) . ' – ' . $fechaCorta($hasta);
$etiquetaFila  = static fn ($k) => strlen($k) === 7
    ? ucfirst($meses[(int)substr($k, 5, 2)]) . ' ' . substr($k, 0, 4)
    : $diasSemana[(int)date('w', strtotime($k))] . ' ' . date('d/m/Y', strtotime($k));
$enlace = static fn ($vista) => APP_URL . $vista . '/?desde=' . $desde . '&amp;hasta=' . $hasta;
$urlExportar = static fn (string $f) => APP_URL . 'reporteGanancias/?' . http_build_query(['desde' => $desde, 'hasta' => $hasta, 'exportar' => $f]);

/* ¿En qué se gastó? Las categorías de las dos áreas en una sola lista, de mayor a menor. */
$gastos = [];
foreach ($inst['porCategoria'] as $cat => $v) { if ($v > 0) { $gastos[] = ['area' => 'Instalaciones', 'categoria' => (string)$cat, 'valor' => (float)$v]; } }
foreach ($bar['porCategoria'] as $cat => $v)  { if ($v > 0) { $gastos[] = ['area' => 'Bar', 'categoria' => (string)$cat, 'valor' => (float)$v]; } }
usort($gastos, static fn ($a, $b) => $b['valor'] <=> $a['valor']);
$maxGasto = $gastos ? $gastos[0]['valor'] : 0.0;
$margen   = $g['ingresos'] > 0 ? round($g['total'] / $g['ingresos'] * 100) : null;
$hayDatos = (bool)$g['filas'];

/*----------  PDF y Excel: antes de pintar nada  ----------*/
if ($formato !== '') {
    if (!$puedeExportar) {
        http_response_code(403);
        exit('Su rol no puede exportar este reporte.');
    }
    if (!$hayDatos) {
        header('Location: ' . APP_URL . 'reporteGanancias/?desde=' . $desde . '&hasta=' . $hasta);
        exit();
    }
    require __DIR__ . '/inc/exportar-reporteGanancias.php';   /* termina con exit() */
}

$maxFila  = max(array_map(static fn ($x) => abs((float)$x['total']), $g['filas']) ?: [0]);
$nPerdida = count(array_filter($g['filas'], static fn ($x) => $x['total'] < 0));

require_once __DIR__ . "/inc/layout-top.php";
require_once __DIR__ . "/inc/pos-comun.php";
?>
<style>
    .gn { --gn-tono: #0e7490; --gn-pos: #15803d; --gn-neg: #b91c1c; }
    [data-bs-theme="dark"] .gn { --gn-tono: #22d3ee; --gn-pos: #4ade80; --gn-neg: #f87171; }
    .gn-periodo { padding: .75rem; display: grid; gap: .6rem; }
    .gn-atajos { display: flex; gap: .4rem; overflow-x: auto; scrollbar-width: none; padding-bottom: 2px; }
    .gn-atajos::-webkit-scrollbar { display: none; }
    .gn-atajos .btn { white-space: nowrap; flex: 0 0 auto; border-radius: 2rem; }
    .gn-fechas { display: grid; grid-template-columns: 1fr 1fr auto; gap: .5rem; align-items: end; }
    @media (max-width: 575.98px) { .gn-fechas { grid-template-columns: 1fr 1fr; } .gn-fechas > :last-child { grid-column: 1 / -1; } }

    .gn-cabecera { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: .75rem; margin: .25rem 0 1rem; }
    .gn-titulo { font-size: 1.25rem; font-weight: 700; margin: 0; }
    .gn-sub { color: var(--bs-secondary-color); font-size: .9rem; margin: 0; }
    .gn-exportar { display: flex; gap: .5rem; }
    .gn-ancla { scroll-margin-top: 4.5rem; }
    .gn-secciones { display: flex; gap: .4rem; overflow-x: auto; scrollbar-width: none; margin: -.25rem 0 .9rem; padding-bottom: .1rem; }
    .gn-secciones::-webkit-scrollbar { display: none; }
    .gn-secciones a { flex: none; display: inline-flex; align-items: center; gap: .4rem; min-height: 2.4rem; padding: .3rem .85rem;
                      border: 1px solid var(--bs-border-color); border-radius: 2rem; background: var(--bs-body-bg);
                      color: var(--bs-body-color); text-decoration: none; font-size: .875rem; white-space: nowrap; }
    .gn-secciones a i { color: var(--gn-tono); }

    /* Las cifras: la ganancia total a lo ancho; ingresos y egresos; las dos áreas. */
    .gn-kpis { display: grid; grid-template-columns: 1.4fr 1fr 1fr 1fr 1fr; gap: .75rem; margin-bottom: 1rem; }
    .gn-kpis .pos-kpi__nota { display: block; }

    .gn-cuadro { list-style: none; margin: 0; padding: 0; }
    .gn-cuadro li { display: flex; justify-content: space-between; gap: .75rem; padding: .45rem 1rem; font-variant-numeric: tabular-nums; }
    .gn-cuadro li > span:last-child { white-space: nowrap; font-weight: 600; }
    .gn-cuadro .gn-sub-li { padding-left: 1.75rem; font-size: .875rem; color: var(--bs-secondary-color); }
    .gn-cuadro .gn-sub-li > span:last-child { font-weight: 500; }
    .gn-cuadro .gn-total { border-top: 1px solid var(--bs-border-color); font-weight: 700; }
    .gn-cuadro .gn-resultado { background: var(--bs-tertiary-bg); font-size: 1.05rem; font-weight: 700; border-top: 2px solid var(--bs-border-color); }
    .gn-cab { display: flex; justify-content: space-between; align-items: center; gap: .5rem; flex-wrap: wrap; }
    /* Qué parte de lo que entró se fue en egresos. */
    .gn-reparto { padding: .6rem 1rem .8rem; border-top: 1px solid var(--bs-border-color-translucent); }
    .gn-reparto__pista { display: flex; height: .55rem; border-radius: 1rem; overflow: hidden; background: var(--bs-tertiary-bg); }
    .gn-reparto__egr { background: var(--gn-neg); opacity: .75; }
    .gn-reparto__gan { background: var(--gn-pos); opacity: .8; }
    .gn-reparto small { display: block; margin-top: .3rem; color: var(--bs-secondary-color); font-size: .78rem; }

    /* Listas con barra. */
    .gn-barras { list-style: none; margin: 0; padding: .25rem 1rem .75rem; }
    .gn-barras li { padding: .45rem 0; border-bottom: 1px solid var(--bs-border-color-translucent); }
    .gn-barras li:last-child { border-bottom: 0; }
    .gn-fila { display: flex; justify-content: space-between; gap: .75rem; align-items: baseline; }
    .gn-fila > span { min-width: 0; overflow-wrap: anywhere; }
    .gn-fila small { color: var(--bs-secondary-color); }
    .gn-fila strong { font-variant-numeric: tabular-nums; white-space: nowrap; }
    .gn-barra { height: .45rem; border-radius: 1rem; background: var(--bs-tertiary-bg); overflow: hidden; margin-top: .3rem; }
    .gn-barra span { display: block; height: 100%; border-radius: 1rem; background: var(--gn-tono); }
    .gn-area { display: inline-block; font-size: .7rem; padding: .05rem .45rem; border-radius: 2rem; margin-left: .3rem; vertical-align: .1em;
               background: var(--bs-secondary-bg-subtle); color: var(--bs-secondary-text-emphasis); }
    .gn-area--bar { background: var(--bs-info-bg-subtle); color: var(--bs-info-text-emphasis); }

    /* Día por día. Escritorio: tabla con la barra de la ganancia. Teléfono: una ficha por día. */
    .gn-chips { display: flex; flex-wrap: wrap; gap: .35rem; }
    .gn-chips .btn { border-radius: 2rem; }
    .gn-tabla { width: 100%; font-variant-numeric: tabular-nums; }
    .gn-tabla th { font-size: .75rem; text-transform: uppercase; color: var(--bs-secondary-color); font-weight: 600; background: var(--bs-tertiary-bg); }
    .gn-tabla th, .gn-tabla td { padding: .5rem .75rem; text-align: right; white-space: nowrap; vertical-align: middle; }
    .gn-tabla th:first-child, .gn-tabla td:first-child { text-align: left; }
    .gn-tabla tbody tr + tr td { border-top: 1px solid var(--bs-border-color-translucent); }
    .gn-tabla small { display: block; font-size: .75rem; color: var(--bs-secondary-color); }
    .gn-tabla tfoot td { border-top: 2px solid var(--bs-border-color); font-weight: 700; }
    .gn-tabla td.gn-c-barra { width: 22%; min-width: 8rem; }
    /* Barra divergente: la ganancia a la derecha del centro (verde) y la pérdida a la izquierda (roja). */
    .gn-div { position: relative; height: .6rem; background: var(--bs-tertiary-bg); border-radius: 1rem; }
    .gn-div::after { content: ""; position: absolute; left: 50%; top: -2px; bottom: -2px; width: 1px; background: var(--bs-border-color); }
    .gn-div span { position: absolute; top: 0; bottom: 0; border-radius: 1rem; }
    .gn-div .gn-div--pos { left: 50%; background: var(--gn-pos); }
    .gn-div .gn-div--neg { right: 50%; background: var(--gn-neg); }
    .gn-fichas { display: none; }
    .gn-dias tr[hidden], .gn-fichas .gn-ficha[hidden] { display: none; }
    @media (max-width: 767.98px) {
        .gn-tabla-envoltura { display: none; }
        .gn-fichas { display: block; }
    }
    .gn-ficha { display: grid; grid-template-columns: 1fr auto; gap: .2rem .75rem; padding: .7rem 1rem; }
    .gn-ficha + .gn-ficha { border-top: 1px solid var(--bs-border-color-translucent); }
    .gn-ficha .gn-div { grid-column: 1 / -1; margin: .15rem 0 .1rem; }
    .gn-ficha__meta { grid-column: 1 / -1; display: grid; grid-template-columns: 1fr 1fr; gap: .1rem .9rem; font-size: .8125rem; color: var(--bs-secondary-color); font-variant-numeric: tabular-nums; }
    .gn-ficha__meta strong { color: var(--bs-body-color); font-weight: 600; }

    @media (max-width: 991.98px) { .gn-kpis { grid-template-columns: 1fr 1fr; } .gn-kpis > :first-child { grid-column: 1 / -1; } }
    @media (max-width: 575.98px) {
        .gn-kpis { gap: .5rem; }
        .gn-exportar { width: 100%; }
        .gn-exportar .btn { flex: 1 1 0; min-height: 2.75rem; }
        .gn-fechas .form-control { min-height: 2.75rem; font-size: 1rem; }
        .gn-chips { flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; }
        .gn-chips::-webkit-scrollbar { display: none; }
        .gn-chips .btn { flex: none; min-height: 2.25rem; }
    }
</style>

<div class="pos gn">
    <?php if (!$conInstalaciones): ?>
        <div class="alert alert-warning">Falta aplicar la migración 101: los egresos de instalaciones no se están contando.</div>
    <?php endif; ?>

    <?php /* ===================== Periodo ===================== */ ?>
    <form class="pos-tarjeta mb-3 gn-periodo" method="GET" action="<?php echo APP_URL; ?>reporteGanancias/" aria-label="Período">
        <div class="gn-atajos" role="group" aria-label="Períodos rápidos">
            <?php foreach ($periodos as $n => [$a, $b]): ?>
                <a class="btn btn-sm <?php echo $periodoActivo === $n ? 'btn-primary' : 'btn-outline-secondary'; ?>"
                   href="<?php echo APP_URL; ?>reporteGanancias/?desde=<?php echo $a; ?>&amp;hasta=<?php echo $b; ?>"<?php echo $periodoActivo === $n ? ' aria-current="true"' : ''; ?>><?php echo $n; ?></a>
            <?php endforeach; ?>
        </div>
        <div class="gn-fechas">
            <div><label class="form-label small fw-semibold mb-1" for="gnDesde">Desde</label><input type="date" class="form-control" id="gnDesde" name="desde" value="<?php echo $desde; ?>" max="<?php echo $hoy; ?>"></div>
            <div><label class="form-label small fw-semibold mb-1" for="gnHasta">Hasta</label><input type="date" class="form-control" id="gnHasta" name="hasta" value="<?php echo $hasta; ?>" max="<?php echo $hoy; ?>"></div>
            <div><button type="submit" class="btn btn-primary pos-btn w-100"><i class="fas fa-magnifying-glass" aria-hidden="true"></i>Consultar</button></div>
        </div>
    </form>

    <?php /* ===================== Encabezado ===================== */ ?>
    <div class="gn-cabecera">
        <div class="min-w-0">
            <h2 class="gn-titulo">Ganancias · <?php echo $tituloPeriodo; ?></h2>
            <p class="gn-sub"><?php echo count($g['filas']); ?> <?php echo $g['porMes'] ? (count($g['filas']) === 1 ? 'mes' : 'meses') : (count($g['filas']) === 1 ? 'día con movimiento' : 'días con movimiento'); ?>
                <?php if ($margen !== null): ?>· margen <?php echo $margen; ?> % de lo que entró<?php endif; ?></p>
        </div>
        <?php if ($puedeExportar && $hayDatos): ?>
            <div class="gn-exportar">
                <a class="btn btn-outline-danger" href="<?php echo $posH($urlExportar('pdf')); ?>" target="_blank" rel="noopener"
                   title="El reporte en PDF (A4), listo para imprimir o compartir"><i class="fas fa-file-pdf me-1" aria-hidden="true"></i>PDF</a>
                <a class="btn btn-outline-success" href="<?php echo $posH($urlExportar('xlsx')); ?>"
                   title="El reporte en Excel, con el detalle <?php echo $g['porMes'] ? 'mes por mes' : 'día por día'; ?>"><i class="fas fa-file-excel me-1" aria-hidden="true"></i>Excel</a>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($hayDatos): ?>
        <nav class="gn-secciones d-lg-none" aria-label="Secciones del reporte">
            <a href="#gnInst"><i class="fas fa-warehouse" aria-hidden="true"></i>Instalaciones</a>
            <a href="#gnBar"><i class="fas fa-cash-register" aria-hidden="true"></i>Bar</a>
            <?php if ($gastos): ?><a href="#gnGastos"><i class="fas fa-tags" aria-hidden="true"></i>Gastos</a><?php endif; ?>
            <a href="#gnDias"><i class="far fa-calendar" aria-hidden="true"></i><?php echo $g['porMes'] ? 'Mes por mes' : 'Día por día'; ?></a>
        </nav>
    <?php endif; ?>

    <?php /* ===================== Cifras ===================== */ ?>
    <div class="gn-kpis">
        <div class="pos-kpi <?php echo $g['total'] < 0 ? 'pos-kpi--alerta' : 'pos-kpi--acento'; ?>"><span class="pos-kpi__etq"><i class="fas fa-sack-dollar" aria-hidden="true"></i>Ganancia total</span>
            <strong class="pos-kpi__cifra"><?php echo $posDinero($g['total']); ?></strong>
            <span class="pos-kpi__nota"><?php echo $g['total'] < 0 ? 'Se gastó más de lo que entró' : 'Instalaciones y bar' . ($margen !== null ? ' · ' . $margen . ' % de lo que entró' : ''); ?></span></div>
        <div class="pos-kpi"><span class="pos-kpi__etq"><i class="fas fa-arrow-down text-success" aria-hidden="true"></i>Ingresos</span>
            <strong class="pos-kpi__cifra pos-pos"><?php echo $posDinero($g['ingresos']); ?></strong>
            <span class="pos-kpi__nota">Reservas y ventas</span></div>
        <div class="pos-kpi"><span class="pos-kpi__etq"><i class="fas fa-arrow-up text-danger" aria-hidden="true"></i>Egresos</span>
            <strong class="pos-kpi__cifra pos-neg"><?php echo $posDinero($g['egresos']); ?></strong>
            <span class="pos-kpi__nota">Instalaciones y bar</span></div>
        <div class="pos-kpi <?php echo $inst['ganancia'] < 0 ? 'pos-kpi--alerta' : 'pos-kpi--ok'; ?>"><span class="pos-kpi__etq"><i class="fas fa-warehouse" aria-hidden="true"></i>Instalaciones</span>
            <strong class="pos-kpi__cifra"><?php echo $posDinero($inst['ganancia']); ?></strong>
            <span class="pos-kpi__nota">Reservas − sus egresos</span></div>
        <div class="pos-kpi <?php echo $bar['resultado'] < 0 ? 'pos-kpi--alerta' : 'pos-kpi--ok'; ?>"><span class="pos-kpi__etq"><i class="fas fa-cash-register" aria-hidden="true"></i>Bar</span>
            <strong class="pos-kpi__cifra"><?php echo $posDinero($bar['resultado']); ?></strong>
            <span class="pos-kpi__nota">Ventas − sus egresos</span></div>
    </div>

    <?php
    /* Barra «de lo que entró, cuánto se fue en egresos y cuánto quedó». */
    $reparto = static function (float $ingresos, float $egresos) use ($posDinero): string {
        if ($ingresos <= 0) { return ''; }
        $pe = min(100, round($egresos / $ingresos * 100, 1));
        return '<div class="gn-reparto" aria-hidden="true"><div class="gn-reparto__pista"><span class="gn-reparto__egr" style="width:' . $pe . '%"></span>'
             . '<span class="gn-reparto__gan" style="width:' . max(0, 100 - $pe) . '%"></span></div>'
             . '<small>De cada $1 que entró, ' . ($egresos >= $ingresos ? 'se gastó todo' : 'se gastaron $' . number_format($egresos / $ingresos, 2) . ' y quedaron $' . number_format(1 - $egresos / $ingresos, 2)) . '</small></div>';
    };
    ?>
    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <div class="pos-tarjeta h-100 overflow-hidden gn-ancla" id="gnInst">
                <div class="p-3 border-bottom gn-cab"><h3 class="h6 fw-bold mb-0"><i class="fas fa-warehouse me-2" aria-hidden="true"></i>Instalaciones</h3>
                    <a class="small" href="<?php echo $enlace('egresoInstalaciones'); ?>">Egresos Instalaciones</a></div>
                <ul class="gn-cuadro">
                    <li><span>Cobros de reservas <small class="text-body-secondary">(<?php echo $inst['nCobros']; ?>)</small></span><span><?php echo $posDinero($inst['cobros']); ?></span></li>
                    <li><span>Pagado con monedero <small class="text-body-secondary">(<?php echo $inst['nMonedero']; ?>)</small></span><span><?php echo $posDinero($inst['monederoAplicado']); ?></span></li>
                    <?php if ($inst['devReservas'] > 0): ?><li><span>Devoluciones de reservas</span><span><?php echo $posDinero(-$inst['devReservas']); ?></span></li><?php endif; ?>
                    <li class="gn-total"><span>Ingresos por reservas</span><span class="pos-pos"><?php echo $posDinero($inst['ingresos']); ?></span></li>
                    <?php foreach (array_slice($inst['porCategoria'], 0, 6, true) as $cat => $v): ?>
                        <li class="gn-sub-li"><span><?php echo $posH($cat); ?></span><span><?php echo $posDinero(-$v); ?></span></li>
                    <?php endforeach; ?>
                    <?php if (count($inst['porCategoria']) > 6): ?>
                        <li class="gn-sub-li"><span>Otras categorías</span><span><?php echo $posDinero(-array_sum(array_slice($inst['porCategoria'], 6))); ?></span></li>
                    <?php endif; ?>
                    <li class="gn-total"><span>Egresos de instalaciones</span><span class="pos-neg"><?php echo $posDinero(-$inst['egresos']); ?></span></li>
                    <li class="gn-resultado"><span>Ganancia instalaciones</span><span class="<?php echo $inst['ganancia'] < 0 ? 'pos-neg' : 'pos-pos'; ?>"><?php echo $posDinero($inst['ganancia']); ?></span></li>
                </ul>
                <?php echo $reparto((float)$inst['ingresos'], (float)$inst['egresos']); ?>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="pos-tarjeta h-100 overflow-hidden gn-ancla" id="gnBar">
                <div class="p-3 border-bottom gn-cab"><h3 class="h6 fw-bold mb-0"><i class="fas fa-cash-register me-2" aria-hidden="true"></i>Bar</h3>
                    <a class="small" href="<?php echo $enlace('posEgresos'); ?>">Egresos del bar</a></div>
                <ul class="gn-cuadro">
                    <li><span>Ventas en «Vender» <small class="text-body-secondary">(<?php echo $bar['nPos']; ?>)</small></span><span><?php echo $posDinero($bar['ventasPos']); ?></span></li>
                    <li><span>Ventas registradas <small class="text-body-secondary">(<?php echo $bar['nReg']; ?>)</small></span><span><?php echo $posDinero($bar['ventasReg']); ?></span></li>
                    <?php if ($bar['otrosIngresos'] > 0): ?><li><span>Otros ingresos de caja</span><span><?php echo $posDinero($bar['otrosIngresos']); ?></span></li><?php endif; ?>
                    <li class="gn-total"><span>Ingresos del bar</span><span class="pos-pos"><?php echo $posDinero($bar['ingresos']); ?></span></li>
                    <li class="gn-sub-li"><span>Egresos del bar</span><span><?php echo $posDinero(-$bar['egresos']); ?></span></li>
                    <?php if ($bar['egresosCaja'] > 0): ?><li class="gn-sub-li"><span>Egresos anotados en la caja</span><span><?php echo $posDinero(-$bar['egresosCaja']); ?></span></li><?php endif; ?>
                    <li class="gn-sub-li"><span>Pagos de compras</span><span><?php echo $posDinero(-$bar['compras']); ?></span></li>
                    <li class="gn-total"><span>Egresos del bar (total)</span><span class="pos-neg"><?php echo $posDinero(-$bar['totalEgresos']); ?></span></li>
                    <li class="gn-resultado"><span>Ganancia bar</span><span class="<?php echo $bar['resultado'] < 0 ? 'pos-neg' : 'pos-pos'; ?>"><?php echo $posDinero($bar['resultado']); ?></span></li>
                </ul>
                <?php echo $reparto((float)$bar['ingresos'], (float)$bar['totalEgresos']); ?>
            </div>
        </div>
    </div>

    <?php /* ===================== ¿En qué se gastó? ===================== */ ?>
    <?php if ($gastos): ?>
        <div class="pos-tarjeta mb-3 gn-ancla" id="gnGastos">
            <div class="p-3 border-bottom gn-cab"><h3 class="h6 fw-bold mb-0"><i class="fas fa-tags me-2" aria-hidden="true"></i>¿En qué se gastó?</h3>
                <small class="text-body-secondary">egresos por categoría · <?php echo $posDinero($g['egresos']); ?></small></div>
            <ul class="gn-barras">
                <?php foreach ($gastos as $x): $pct = $maxGasto > 0 ? $x['valor'] / $maxGasto * 100 : 0; ?>
                    <li><div class="gn-fila"><span><?php echo $posH($x['categoria']); ?><span class="gn-area<?php echo $x['area'] === 'Bar' ? ' gn-area--bar' : ''; ?>"><?php echo $x['area']; ?></span></span>
                            <span><small><?php echo $g['egresos'] > 0 ? round($x['valor'] / $g['egresos'] * 100) . ' % · ' : ''; ?></small><strong><?php echo $posDinero($x['valor']); ?></strong></span></div>
                        <div class="gn-barra"><span style="width:<?php echo round($pct, 1); ?>%"></span></div></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php /* ===================== Día por día (o mes por mes) ===================== */ ?>
    <div class="pos-tarjeta gn-ancla" id="gnDias">
        <div class="p-3 border-bottom gn-cab">
            <h3 class="h6 fw-bold mb-0"><?php echo $g['porMes'] ? 'Mes por mes' : 'Día por día'; ?>
                <small class="text-body-secondary fw-normal" id="gnCuenta">· <?php echo count($g['filas']); ?> <?php echo $g['porMes'] ? 'mes(es)' : 'día(s) con movimiento'; ?></small></h3>
            <?php if ($nPerdida && count($g['filas']) > 1): ?>
                <div class="gn-chips" role="group" aria-label="Filtrar">
                    <button type="button" class="btn btn-sm btn-primary" data-filtro="" aria-pressed="true">Todos</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-filtro="pos" aria-pressed="false">Con ganancia</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-filtro="neg" aria-pressed="false">Con pérdida (<?php echo $nPerdida; ?>)</button>
                </div>
            <?php endif; ?>
        </div>
        <?php if (!$g['filas']): ?>
            <p class="text-body-secondary text-center p-4 mb-0"><i class="fas fa-scale-balanced fa-2x d-block mb-2 opacity-50" aria-hidden="true"></i>No hubo ingresos ni egresos en esas fechas.</p>
        <?php else:
            /* La barra divergente: la mitad del ancho es el día de mayor ganancia o pérdida. */
            $div = static function (float $v) use ($maxFila): string {
                $w = $maxFila > 0 ? round(abs($v) / $maxFila * 50, 1) : 0;
                return '<div class="gn-div" aria-hidden="true">' . ($v != 0 ? '<span class="' . ($v < 0 ? 'gn-div--neg' : 'gn-div--pos') . '" style="width:' . max(0.8, $w) . '%"></span>' : '') . '</div>';
            }; ?>
            <div class="gn-tabla-envoltura table-responsive">
                <table class="gn-tabla gn-dias">
                    <thead><tr><th scope="col"><?php echo $g['porMes'] ? 'Mes' : 'Día'; ?></th><th scope="col">Instalaciones</th><th scope="col">Bar</th><th scope="col"><span class="visually-hidden">Ganancia o pérdida</span></th><th scope="col">Ganancia</th></tr></thead>
                    <tbody>
                        <?php foreach ($g['filas'] as $k => $x): ?>
                            <tr data-signo="<?php echo $x['total'] < 0 ? 'neg' : 'pos'; ?>">
                                <td><?php echo $etiquetaFila($k); ?></td>
                                <td class="<?php echo $x['instGanancia'] < 0 ? 'pos-neg' : ''; ?>"><?php echo $posDinero($x['instGanancia']); ?>
                                    <small><?php echo $posDinero($x['instIngresos']); ?> − <?php echo $posDinero($x['instEgresos']); ?></small></td>
                                <td class="<?php echo $x['barGanancia'] < 0 ? 'pos-neg' : ''; ?>"><?php echo $posDinero($x['barGanancia']); ?>
                                    <small><?php echo $posDinero($x['barIngresos']); ?> − <?php echo $posDinero($x['barEgresos']); ?></small></td>
                                <td class="gn-c-barra"><?php echo $div((float)$x['total']); ?></td>
                                <td class="fw-bold <?php echo $x['total'] < 0 ? 'pos-neg' : 'pos-pos'; ?>"><?php echo $posDinero($x['total']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr><td>Total</td><td><?php echo $posDinero($inst['ganancia']); ?></td><td><?php echo $posDinero($bar['resultado']); ?></td><td></td>
                        <td class="<?php echo $g['total'] < 0 ? 'pos-neg' : 'pos-pos'; ?>"><?php echo $posDinero($g['total']); ?></td></tr></tfoot>
                </table>
            </div>
            <div class="gn-fichas">
                <?php foreach ($g['filas'] as $k => $x): ?>
                    <div class="gn-ficha" data-signo="<?php echo $x['total'] < 0 ? 'neg' : 'pos'; ?>">
                        <span class="fw-semibold"><?php echo $etiquetaFila($k); ?></span>
                        <span class="fw-bold <?php echo $x['total'] < 0 ? 'pos-neg' : 'pos-pos'; ?>" style="font-variant-numeric: tabular-nums;"><?php echo $posDinero($x['total']); ?></span>
                        <?php echo $div((float)$x['total']); ?>
                        <span class="gn-ficha__meta">
                            <span>Instalaciones <strong class="<?php echo $x['instGanancia'] < 0 ? 'pos-neg' : ''; ?>"><?php echo $posDinero($x['instGanancia']); ?></strong><br><?php echo $posDinero($x['instIngresos']); ?> − <?php echo $posDinero($x['instEgresos']); ?></span>
                            <span>Bar <strong class="<?php echo $x['barGanancia'] < 0 ? 'pos-neg' : ''; ?>"><?php echo $posDinero($x['barGanancia']); ?></strong><br><?php echo $posDinero($x['barIngresos']); ?> − <?php echo $posDinero($x['barEgresos']); ?></span>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <p class="small text-body-secondary mt-3 mb-0">
        Ingresos por reservas: lo pagado por reservas (también con monedero), menos las devoluciones de reservas. Los depósitos y
        retiros del monedero no son ingreso: son el ahorro de los clientes. Cobros como en <a href="<?php echo $enlace('reportePagos'); ?>">Reportes › Pagos Reservas</a>.
        Bar: lo vendido (anuladas fuera) y los otros ingresos de caja, menos sus egresos y los pagos de compras.
    </p>
</div>

<script>
/* Día por día: ver todos, sólo los de ganancia o sólo los de pérdida (en pantalla). */
(function () {
    var chips = Array.prototype.slice.call(document.querySelectorAll('.gn-chips [data-filtro]'));
    if (!chips.length) { return; }
    var filas = Array.prototype.slice.call(document.querySelectorAll('.gn-dias tbody tr, .gn-fichas .gn-ficha'));
    chips.forEach(function (b) {
        b.addEventListener('click', function () {
            var f = b.dataset.filtro;
            filas.forEach(function (el) { el.hidden = f !== '' && el.dataset.signo !== f; });
            chips.forEach(function (c) {
                var activo = c === b;
                c.classList.toggle('btn-primary', activo);
                c.classList.toggle('btn-outline-secondary', !activo);
                c.setAttribute('aria-pressed', activo ? 'true' : 'false');
            });
        });
    });
})();
</script>

<?php require_once __DIR__ . "/inc/layout-bottom.php"; ?>
