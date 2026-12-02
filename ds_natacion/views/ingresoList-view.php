<?php
/*
| Balance › Ingresos: los recibos, con filtro por fechas, piscina, forma de
| pago, concepto y estado. Arriba, lo cobrado del período, cuánto entró
| por cada forma de pago (para cuadrar la caja) y por concepto.
|
| 2026-12-02, como Arena › Reportes › Pagos: atajos de periodo, y el
| reporte en PDF y Excel (inc/exportar-caja.php) con las MISMAS cifras.
| Exportar pide el permiso «exportar» sobre Ingresos (Core › Permisos).
| En el teléfono los filtros se pliegan y cada recibo es una ficha.
*/

use natacion\controllers\cajaController;
use natacion\controllers\natacionController;

$insCaja     = new cajaController();
$insNatacion = $insCaja;
$tituloVista = 'Ingresos';
$vistaActual = 'ingresoList';

[$desde, $hasta] = cajaController::filtroFechas($_GET);
$f = [
    'desde' => $desde, 'hasta' => $hasta,
    'piscina' => (int)($_GET['piscina'] ?? 0),
    'forma'   => isset(NATACION_FORMAS_PAGO[$_GET['forma'] ?? '']) ? (string)$_GET['forma'] : '',
    'tipo'    => isset(NATACION_CONCEPTOS[$_GET['tipo'] ?? '']) ? (string)$_GET['tipo'] : '',
    'estado'  => in_array($_GET['estado'] ?? '', ['A', 'T'], true) ? $_GET['estado'] : 'C',
];
$formato       = in_array($_GET['exportar'] ?? '', ['pdf', 'xlsx'], true) ? $_GET['exportar'] : '';
$puedeExportar = puede_exportar('ingresoList');

$recibos  = $insCaja->recibos($f, $formato !== '' ? 2000 : 500);
$totales  = $insCaja->totalesRecibos($f);
$resumen  = $insCaja->resumenIngresos($f);
$piscinas = $insCaja->piscinas();
$h   = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
$din = static fn ($v) => natacionController::dinero2($v);

$periodo  = cajaController::periodoTexto($desde, $hasta);
$sinDatos = !$recibos;
$piscinaNombre = '';
foreach ($piscinas as $p) { if ((int)$p['piscina_id'] === $f['piscina']) $piscinaNombre = $p['piscina_nombre']; }
$filtrosTexto = implode(' · ', array_filter([
    (int)$totales['cantidad'] . ((int)$totales['cantidad'] === 1 ? ' recibo cobrado' : ' recibos cobrados'),
    $piscinaNombre !== '' ? $piscinaNombre : (count($piscinas) > 1 ? 'Todas las piscinas' : ''),
    $f['tipo'] !== '' ? 'Concepto: ' . NATACION_CONCEPTOS[$f['tipo']] : '',
    $f['forma'] !== '' ? 'Forma: ' . NATACION_FORMAS_PAGO[$f['forma']] : '',
    ['C' => '', 'A' => 'Sólo anulados', 'T' => 'Cobrados y anulados'][$f['estado']],
]));
$maxConcepto = max(array_merge([0.01], array_column($resumen['conceptos'], 'total')));
$maxForma    = max(array_merge([0.01], array_values($totales['formas'])));

/*----------  PDF y Excel: antes de pintar nada  ----------*/
if ($formato !== '') {
    if (!$puedeExportar) { http_response_code(403); exit('Su rol no puede exportar este reporte.'); }
    if ($sinDatos) { header('Location: ' . APP_URL . 'ingresoList/?' . http_build_query(array_filter($f))); exit(); }

    $cifras = [['Total cobrado', (float)$totales['total'], (int)$totales['cantidad'] . ' recibos, sin los anulados']];
    foreach (NATACION_FORMAS_PAGO as $k => $t) {
        if (!empty($totales['formas'][$k]) && count($cifras) < 4) $cifras[] = [$t, (float)$totales['formas'][$k], $k === 'EFE' ? 'Debe estar en la caja' : 'Se verifica en el banco'];
    }
    $secciones = [];
    $filas = [];
    foreach ($resumen['conceptos'] as $k => $c) $filas[] = [NATACION_CONCEPTOS[$k] ?? $k, $c['n'], (float)$c['total']];
    $secciones[] = ['titulo' => 'Ingresos por concepto', 'cab' => ['Concepto', 'Recibos', 'Total'], 'filas' => $filas,
                    'total' => ['Total cobrado', '', (float)$totales['total']]];
    $filas = [];
    foreach (NATACION_FORMAS_PAGO as $k => $t) if (!empty($totales['formas'][$k])) $filas[] = [$t, '', (float)$totales['formas'][$k]];
    $secciones[] = ['titulo' => 'Ingresos por forma de pago', 'cab' => ['Forma de pago', '', 'Total'], 'filas' => $filas,
                    'total' => ['Total cobrado', '', (float)$totales['total']]];
    if (count($resumen['dias']) > 1) {
        $filas = [];
        foreach ($resumen['dias'] as $d => $v) $filas[] = [date('d/m/Y', strtotime($d)), $v['n'], (float)$v['total']];
        $secciones[] = ['titulo' => 'Ingresos por día', 'cab' => ['Día', 'Recibos', 'Total'], 'filas' => $filas, 'total' => null];
    }
    if ($resumen['anulados']['n'] > 0) {
        $secciones[] = ['titulo' => 'Recibos anulados (no suman)', 'cab' => ['', 'Recibos', 'Total'],
                        'filas' => [['Anulados en el periodo', $resumen['anulados']['n'], (float)$resumen['anulados']['total']]], 'total' => null];
    }
    $detalle = [];
    foreach ($recibos as $r) {
        $anulado = $r['recibo_estado'] === 'A';
        $detalle[] = [
            'valores' => [cajaController::numeroRecibo($r['recibo_numero']), $r['recibo_fecha'], $r['cliente'], (string)$r['detalle'],
                          NATACION_FORMAS_PAGO[$r['recibo_forma']] ?? $r['recibo_forma'], (string)$r['recibo_referencia'], (string)$r['cajero'],
                          $anulado ? 'Anulado' : 'Cobrado', (float)$r['recibo_total']],
            'anulada' => $anulado,
            'nota'    => $anulado ? 'Anulado: ' . $r['recibo_anulado_motivo'] : (count($piscinas) > 1 ? $r['piscina_nombre'] : ''),
        ];
    }
    $org = trim(ds_nombre_organizacion((int)($piscinas[0]['piscina_sedeid'] ?? 0)));
    $rep = [
        'titulo'  => ($org !== '' ? $org . ' | ' : '') . 'Reporte de ingresos · Natación',
        'hoja'    => 'Ingresos ' . ($desde === $hasta ? date('d-m-Y', strtotime($desde)) : date('d-m', strtotime($desde)) . ' a ' . date('d-m-Y', strtotime($hasta))),   /* Excel: 31 caracteres */
        'periodo' => $periodo, 'filtros' => $filtrosTexto,
        'archivo' => 'Ingresos-Natacion-' . $desde . ($desde === $hasta ? '' : '_' . $hasta),
        'sede'    => (int)($piscinas[0]['piscina_sedeid'] ?? 0),
        'cifras'  => $cifras, 'secciones' => $secciones,
        'detalle' => ['titulo' => 'Detalle · ' . count($recibos) . (count($recibos) === 1 ? ' recibo' : ' recibos'),
                      'cols' => [['Recibo', 15, 10, 'centro'], ['Fecha', 18, 11, 'fecha'], ['Cliente', 34, 28, 'texto'], ['Detalle', 50, 48, 'texto'],
                                 ['Forma', 20, 14, 'texto'], ['Referencia', 18, 14, 'texto'], ['Cajero', 16, 12, 'texto'], ['Estado', 0, 10, 'centro'], ['Total', 19, 11, 'usd']],
                      'filas' => $detalle, 'suma' => 8],
        'nota'    => 'Total cobrado: los recibos no anulados del periodo. El concepto suma las líneas de cada recibo (mensualidades, entradas, inscripciones). '
                   . (count($recibos) >= 2000 ? 'El detalle muestra los 2000 recibos más recientes: acorte el periodo para verlos todos.' : ''),
    ];
    require __DIR__ . '/inc/exportar-caja.php';   /* termina con exit() */
}

$vistaRuta = 'ingresoList/';
$subtitulo = $h($filtrosTexto) . ($resumen['anulados']['n'] ? ' · <span class="text-danger">' . $resumen['anulados']['n'] . ' anulado' . ($resumen['anulados']['n'] === 1 ? '' : 's') . '</span>' : '');
$filtrosActivos = $f['piscina'] || $f['tipo'] !== '' || $f['forma'] !== '' || $f['estado'] !== 'C';

require __DIR__ . '/inc/layout-top.php';
?>
<details class="card mb-3 nt-caja__filtros nt-no-imprimir" id="ntCajaFiltros" <?php echo $filtrosActivos ? 'open' : ''; ?>>
    <summary class="card-header"><i class="fas fa-filter" aria-hidden="true"></i>Filtros<?php if ($filtrosActivos): ?> <span class="badge rounded-pill text-bg-primary">activos</span><?php endif; ?><i class="fas fa-chevron-down" aria-hidden="true"></i></summary>
    <form class="card-body" method="GET" action="<?php echo APP_URL; ?>ingresoList/">
        <div class="row g-2 align-items-end">
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fDesde">Desde</label><input type="date" class="form-control" id="fDesde" name="desde" value="<?php echo $h($desde); ?>"></div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fHasta">Hasta</label><input type="date" class="form-control" id="fHasta" name="hasta" value="<?php echo $h($hasta); ?>"></div>
            <?php if (count($piscinas) > 1): ?>
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fPiscina">Piscina</label>
                <select class="form-select" id="fPiscina" name="piscina"><option value="">Todas</option>
                    <?php foreach ($piscinas as $p): ?><option value="<?php echo (int)$p['piscina_id']; ?>" <?php echo $f['piscina'] === (int)$p['piscina_id'] ? 'selected' : ''; ?>><?php echo $h($p['piscina_nombre']); ?></option><?php endforeach; ?>
                </select></div>
            <?php endif; ?>
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fTipo">Concepto</label>
                <select class="form-select" id="fTipo" name="tipo"><option value="">Todos</option>
                    <?php foreach (NATACION_CONCEPTOS as $k => $t): ?><option value="<?php echo $k; ?>" <?php echo $f['tipo'] === $k ? 'selected' : ''; ?>><?php echo $h($t); ?></option><?php endforeach; ?>
                </select></div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fForma">Forma</label>
                <select class="form-select" id="fForma" name="forma"><option value="">Todas</option>
                    <?php foreach (NATACION_FORMAS_PAGO as $k => $t): ?><option value="<?php echo $k; ?>" <?php echo $f['forma'] === $k ? 'selected' : ''; ?>><?php echo $h($t); ?></option><?php endforeach; ?>
                </select></div>
            <div class="col-6 col-md-1"><label class="form-label small mb-1" for="fEstado">Estado</label>
                <select class="form-select" id="fEstado" name="estado">
                    <option value="C">Cobrados</option><option value="A" <?php echo $f['estado'] === 'A' ? 'selected' : ''; ?>>Anulados</option><option value="T" <?php echo $f['estado'] === 'T' ? 'selected' : ''; ?>>Todos</option>
                </select></div>
            <div class="col-12 col-md"><button type="submit" class="btn btn-primary w-100"><i class="fas fa-magnifying-glass me-1" aria-hidden="true"></i>Consultar</button></div>
        </div>
    </form>
</details>

<?php require __DIR__ . '/inc/caja-periodo.php'; ?>

<div class="nt-kpis nt-kpis--caja">
    <div class="nt-kpi"><div class="nt-kpi__icono is-verde"><i class="fas fa-coins" aria-hidden="true"></i></div>
        <div><div class="nt-kpi__valor"><?php echo $din($totales['total']); ?></div><div class="nt-kpi__texto"><?php echo (int)$totales['cantidad']; ?> recibos cobrados</div></div></div>
    <?php foreach (NATACION_FORMAS_PAGO as $k => $t): if (empty($totales['formas'][$k])) continue; ?>
        <div class="nt-kpi"><div class="nt-kpi__icono"><i class="fas <?php echo $k === 'EFE' ? 'fa-money-bill' : ($k === 'TAR' ? 'fa-credit-card' : 'fa-university'); ?>" aria-hidden="true"></i></div>
            <div><div class="nt-kpi__valor"><?php echo $din($totales['formas'][$k]); ?></div><div class="nt-kpi__texto"><?php echo $h($t); ?><?php echo $k === 'EFE' ? ' · en caja' : ''; ?></div></div></div>
    <?php endforeach; ?>
</div>

<?php if ($resumen['conceptos']): ?>
<div class="nt-desglose">
    <div class="card">
        <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-tags me-1" aria-hidden="true"></i>Por concepto</h3></div>
        <?php foreach ($resumen['conceptos'] as $k => $c): ?>
            <div class="nt-desglose__fila"><span><?php echo $h(NATACION_CONCEPTOS[$k] ?? $k); ?></span><span class="nt-n"><?php echo $c['n']; ?> rec.</span><strong><?php echo $din($c['total']); ?></strong>
                <div class="nt-desglose__barra" aria-hidden="true"><span style="width: <?php echo round(100 * $c['total'] / $maxConcepto, 1); ?>%"></span></div></div>
        <?php endforeach; ?>
    </div>
    <div class="card">
        <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-wallet me-1" aria-hidden="true"></i>Por forma de pago</h3></div>
        <?php foreach (NATACION_FORMAS_PAGO as $k => $t): if (empty($totales['formas'][$k])) continue; ?>
            <div class="nt-desglose__fila"><span><?php echo $h($t); ?></span><span class="nt-n"><?php echo $k === 'EFE' ? 'en caja' : 'banco'; ?></span><strong><?php echo $din($totales['formas'][$k]); ?></strong>
                <div class="nt-desglose__barra" aria-hidden="true"><span style="width: <?php echo round(100 * $totales['formas'][$k] / $maxForma, 1); ?>%"></span></div></div>
        <?php endforeach; ?>
        <div class="nt-desglose__fila nt-desglose__total"><span>Total cobrado</span><span></span><strong><?php echo $din($totales['total']); ?></strong></div>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h3 class="card-title mb-0"><i class="fas fa-receipt me-1" aria-hidden="true"></i><?php echo count($recibos); ?> recibo<?php echo count($recibos) === 1 ? '' : 's'; ?></h3>
        <?php if (puede_crear('cobroForm')): ?><a class="btn btn-success btn-sm nt-caja__accion" href="<?php echo APP_URL; ?>cobroForm/"><i class="fas fa-cash-register me-1" aria-hidden="true"></i>Cobrar</a><?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (!$recibos): ?>
            <div class="nt-vacio"><i class="fas fa-receipt fa-2x mb-2 d-block" aria-hidden="true"></i>No hay recibos con esos filtros.<br>Pruebe con otro periodo.</div>
        <?php else: ?>
        <div class="nt-barra"><div class="nt-buscar" role="search"><i class="fas fa-search" aria-hidden="true"></i>
            <input type="search" class="form-control form-control-sm" placeholder="Número, cliente o concepto…" data-filtrar="#ntRecibos" data-contador="#ntRecContador" data-nombre="recibos" aria-label="Filtrar recibos"></div></div>
        <div class="table-responsive">
            <table class="table nt-tabla mb-0" id="ntRecibos">
                <thead><tr><th>Recibo</th><th>Cliente</th><th>Detalle</th><th>Forma</th><th class="text-end">Total</th><th><span class="visually-hidden">Acciones</span></th></tr></thead>
                <tbody>
                <?php foreach ($recibos as $r): $num = cajaController::numeroRecibo($r['recibo_numero']); $anulado = $r['recibo_estado'] === 'A'; ?>
                    <tr class="<?php echo $anulado ? 'is-anulado' : ''; ?>"
                        data-buscar="<?php echo $h($num . ' ' . $r['cliente'] . ' ' . $r['detalle'] . ' ' . $r['recibo_referencia']); ?>">
                        <td class="nt-principal"><a href="<?php echo APP_URL; ?>reciboVer/?id=<?php echo (int)$r['recibo_id']; ?>"><strong>Nº <?php echo $num; ?></strong></a>
                            <?php if ($anulado): ?><span class="badge text-bg-danger ms-1">Anulado</span><?php endif; ?>
                            <span class="nt-sub"><?php echo $h(date('d/m/Y', strtotime($r['recibo_fecha']))); ?><?php echo $r['cajero'] ? ' · ' . $h($r['cajero']) : ''; ?></span></td>
                        <td data-label="Cliente"><?php echo $h($r['cliente']); ?><span class="nt-sub"><?php echo count($piscinas) > 1 ? $h($r['piscina_nombre']) : ''; ?></span></td>
                        <td data-label="Detalle"><small><?php echo $h($r['detalle']); ?></small></td>
                        <td data-label="Forma"><?php echo $h(NATACION_FORMAS_PAGO[$r['recibo_forma']] ?? $r['recibo_forma']); ?>
                            <?php if ($r['recibo_referencia']): ?><span class="nt-sub"><?php echo $h($r['recibo_referencia']); ?></span><?php endif; ?></td>
                        <td data-label="Total" class="nt-num"><strong><?php echo $din($r['recibo_total']); ?></strong></td>
                        <td class="nt-acciones"><?php echo ds_boton_fila('ver', 'Ver recibo', ['href' => APP_URL . 'reciboVer/?id=' . (int)$r['recibo_id']]); ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr class="nt-sin-resultados" hidden><td colspan="6" class="nt-vacio">Ningún recibo coincide.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="nt-contador" id="ntRecContador"></div>
        <?php if (count($recibos) >= 500): ?><p class="small text-warning-emphasis mt-2 mb-0">Se muestran los 500 más recientes: acorte el periodo para ver el resto (el PDF y el Excel llevan hasta 2000).</p><?php endif; ?>
        <?php endif; ?>
    </div>
</div>
<script>
/* En pantallas anchas los filtros van abiertos; en el teléfono, plegados salvo que haya alguno activo. */
(function () { var d = document.getElementById('ntCajaFiltros'); if (d && window.matchMedia('(min-width: 768px)').matches) d.open = true; })();
</script>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
