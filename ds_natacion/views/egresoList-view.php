<?php
/*
| Balance › Egresos: lo que se gasta en la piscina (químicos, mantenimiento,
| servicios, honorarios…). Un egreso no se edita: se anula con motivo.
|
| 2026-12-02, como Arena › Reportes › Pagos: atajos de periodo, desglose por
| categoría y por forma de pago, y el reporte en PDF y Excel
| (inc/exportar-caja.php) con las MISMAS cifras. Exportar pide el permiso
| «exportar» sobre Egresos. En el teléfono cada egreso es una ficha.
*/

use natacion\controllers\cajaController;
use natacion\controllers\natacionController;

$insCaja     = new cajaController();
$insNatacion = $insCaja;
$tituloVista = 'Egresos';
$vistaActual = 'egresoList';

[$desde, $hasta] = cajaController::filtroFechas($_GET);
$f = [
    'desde' => $desde, 'hasta' => $hasta,
    'piscina'   => (int)($_GET['piscina'] ?? 0),
    'categoria' => isset(NATACION_CATEGORIAS_EGRESO[$_GET['categoria'] ?? '']) ? (string)$_GET['categoria'] : '',
    'estado'    => in_array($_GET['estado'] ?? '', ['A', 'T'], true) ? $_GET['estado'] : 'C',
];
$formato       = in_array($_GET['exportar'] ?? '', ['pdf', 'xlsx'], true) ? $_GET['exportar'] : '';
$puedeExportar = puede_exportar('egresoList');

$egresos  = $insCaja->egresos($f, $formato !== '' ? 2000 : 500);
$totales  = $insCaja->totalesEgresos($f);
$resumen  = $insCaja->resumenEgresos($f);
$piscinas = $insCaja->piscinas();
$anular   = puede_eliminar('egresoList');
arsort($totales['categorias']);
$h   = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
$din = static fn ($v) => natacionController::dinero2($v);

$periodo  = cajaController::periodoTexto($desde, $hasta);
$sinDatos = !$egresos;
$piscinaNombre = '';
foreach ($piscinas as $p) { if ((int)$p['piscina_id'] === $f['piscina']) $piscinaNombre = $p['piscina_nombre']; }
$filtrosTexto = implode(' · ', array_filter([
    (int)$totales['cantidad'] . ((int)$totales['cantidad'] === 1 ? ' egreso' : ' egresos'),
    $piscinaNombre !== '' ? $piscinaNombre : (count($piscinas) > 1 ? 'Todas las piscinas' : ''),
    $f['categoria'] !== '' ? 'Categoría: ' . NATACION_CATEGORIAS_EGRESO[$f['categoria']] : '',
    ['C' => '', 'A' => 'Sólo anulados', 'T' => 'Registrados y anulados'][$f['estado']],
]));
$maxCat   = max(array_merge([0.01], array_values($totales['categorias'])));
$maxForma = max(array_merge([0.01], array_column($resumen['formas'], 'total')));

/*----------  PDF y Excel: antes de pintar nada  ----------*/
if ($formato !== '') {
    if (!$puedeExportar) { http_response_code(403); exit('Su rol no puede exportar este reporte.'); }
    if ($sinDatos) { header('Location: ' . APP_URL . 'egresoList/?' . http_build_query(array_filter($f))); exit(); }

    $cifras = [['Total de egresos', (float)$totales['total'], (int)$totales['cantidad'] . ' egresos, sin los anulados']];
    foreach (array_slice($totales['categorias'], 0, 3, true) as $k => $v) {
        $cifras[] = [NATACION_CATEGORIAS_EGRESO[$k] ?? $k, (float)$v, round(100 * $v / max(0.01, $totales['total'])) . ' % del total'];
    }
    $secciones = [];
    $filas = [];
    foreach ($totales['categorias'] as $k => $v) $filas[] = [NATACION_CATEGORIAS_EGRESO[$k] ?? $k, round(100 * $v / max(0.01, $totales['total'])) . ' %', (float)$v];
    $secciones[] = ['titulo' => 'Egresos por categoría', 'cab' => ['Categoría', '% del total', 'Total'], 'filas' => $filas,
                    'total' => ['Total de egresos', '', (float)$totales['total']]];
    $filas = [];
    foreach ($resumen['formas'] as $k => $v) $filas[] = [NATACION_FORMAS_PAGO[$k] ?? $k, $v['n'], (float)$v['total']];
    $secciones[] = ['titulo' => 'Egresos por forma de pago', 'cab' => ['Forma de pago', 'Egresos', 'Total'], 'filas' => $filas,
                    'total' => ['Total de egresos', '', (float)$totales['total']]];
    if (count($resumen['dias']) > 1) {
        $filas = [];
        foreach ($resumen['dias'] as $d => $v) $filas[] = [date('d/m/Y', strtotime($d)), $v['n'], (float)$v['total']];
        $secciones[] = ['titulo' => 'Egresos por día', 'cab' => ['Día', 'Egresos', 'Total'], 'filas' => $filas, 'total' => null];
    }
    if ($resumen['anulados']['n'] > 0) {
        $secciones[] = ['titulo' => 'Egresos anulados (no descuentan)', 'cab' => ['', 'Egresos', 'Total'],
                        'filas' => [['Anulados en el periodo', $resumen['anulados']['n'], (float)$resumen['anulados']['total']]], 'total' => null];
    }
    $detalle = [];
    foreach ($egresos as $e) {
        $anulado = $e['egreso_estado'] === 'A';
        $detalle[] = [
            'valores' => [$e['egreso_fecha'], $e['egreso_concepto'], NATACION_CATEGORIAS_EGRESO[$e['egreso_categoria']] ?? $e['egreso_categoria'],
                          (string)$e['egreso_beneficiario'], NATACION_FORMAS_PAGO[$e['egreso_forma']] ?? $e['egreso_forma'],
                          (string)$e['egreso_referencia'], (string)$e['egreso_comprobante'], (string)$e['registrado_por'],
                          $anulado ? 'Anulado' : 'Registrado', (float)$e['egreso_valor']],
            'anulada' => $anulado,
            'nota'    => $anulado ? 'Anulado: ' . $e['egreso_anulado_motivo'] : (count($piscinas) > 1 ? $e['piscina_nombre'] : ''),
        ];
    }
    $org = trim(ds_nombre_organizacion((int)($piscinas[0]['piscina_sedeid'] ?? 0)));
    $rep = [
        'titulo'  => ($org !== '' ? $org . ' | ' : '') . 'Reporte de egresos · Natación',
        'hoja'    => 'Egresos ' . ($desde === $hasta ? date('d-m-Y', strtotime($desde)) : date('d-m', strtotime($desde)) . ' a ' . date('d-m-Y', strtotime($hasta))),   /* Excel: 31 caracteres */
        'periodo' => $periodo, 'filtros' => $filtrosTexto,
        'archivo' => 'Egresos-Natacion-' . $desde . ($desde === $hasta ? '' : '_' . $hasta),
        'sede'    => (int)($piscinas[0]['piscina_sedeid'] ?? 0),
        'cifras'  => $cifras, 'secciones' => $secciones,
        'detalle' => ['titulo' => 'Detalle · ' . count($egresos) . (count($egresos) === 1 ? ' egreso' : ' egresos'),
                      'cols' => [['Fecha', 18, 11, 'fecha'], ['Concepto', 46, 34, 'texto'], ['Categoría', 30, 24, 'texto'], ['Beneficiario', 30, 24, 'texto'],
                                 ['Forma', 20, 14, 'texto'], ['Referencia', 0, 14, 'texto'], ['Comprobante', 22, 14, 'texto'], ['Registró', 0, 12, 'texto'],
                                 ['Estado', 0, 11, 'centro'], ['Valor', 20, 11, 'usd']],
                      'filas' => $detalle, 'suma' => 9],
        'nota'    => 'Total de egresos: los egresos no anulados del periodo. Un egreso no se edita: se anula con motivo y deja de descontar de la caja. '
                   . (count($egresos) >= 2000 ? 'El detalle muestra los 2000 más recientes: acorte el periodo para verlos todos.' : ''),
    ];
    require __DIR__ . '/inc/exportar-caja.php';   /* termina con exit() */
}

$vistaRuta = 'egresoList/';
$subtitulo = $h($filtrosTexto) . ($resumen['anulados']['n'] ? ' · <span class="text-danger">' . $resumen['anulados']['n'] . ' anulado' . ($resumen['anulados']['n'] === 1 ? '' : 's') . '</span>' : '');
$filtrosActivos = $f['piscina'] || $f['categoria'] !== '' || $f['estado'] !== 'C';

require __DIR__ . '/inc/layout-top.php';
?>
<details class="card mb-3 nt-caja__filtros nt-no-imprimir" id="ntCajaFiltros" <?php echo $filtrosActivos ? 'open' : ''; ?>>
    <summary class="card-header"><i class="fas fa-filter" aria-hidden="true"></i>Filtros<?php if ($filtrosActivos): ?> <span class="badge rounded-pill text-bg-primary">activos</span><?php endif; ?><i class="fas fa-chevron-down" aria-hidden="true"></i></summary>
    <form class="card-body" method="GET" action="<?php echo APP_URL; ?>egresoList/">
        <div class="row g-2 align-items-end">
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fDesde">Desde</label><input type="date" class="form-control" id="fDesde" name="desde" value="<?php echo $h($desde); ?>"></div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fHasta">Hasta</label><input type="date" class="form-control" id="fHasta" name="hasta" value="<?php echo $h($hasta); ?>"></div>
            <?php if (count($piscinas) > 1): ?>
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fPiscina">Piscina</label>
                <select class="form-select" id="fPiscina" name="piscina"><option value="">Todas</option>
                    <?php foreach ($piscinas as $p): ?><option value="<?php echo (int)$p['piscina_id']; ?>" <?php echo $f['piscina'] === (int)$p['piscina_id'] ? 'selected' : ''; ?>><?php echo $h($p['piscina_nombre']); ?></option><?php endforeach; ?>
                </select></div>
            <?php endif; ?>
            <div class="col-6 col-md-3"><label class="form-label small mb-1" for="fCat">Categoría</label>
                <select class="form-select" id="fCat" name="categoria"><option value="">Todas</option>
                    <?php foreach (NATACION_CATEGORIAS_EGRESO as $k => $t): ?><option value="<?php echo $k; ?>" <?php echo $f['categoria'] === $k ? 'selected' : ''; ?>><?php echo $h($t); ?></option><?php endforeach; ?>
                </select></div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fEstado">Estado</label>
                <select class="form-select" id="fEstado" name="estado">
                    <option value="C">Registrados</option><option value="A" <?php echo $f['estado'] === 'A' ? 'selected' : ''; ?>>Anulados</option><option value="T" <?php echo $f['estado'] === 'T' ? 'selected' : ''; ?>>Todos</option>
                </select></div>
            <div class="col-12 col-md"><button type="submit" class="btn btn-primary w-100"><i class="fas fa-magnifying-glass me-1" aria-hidden="true"></i>Consultar</button></div>
        </div>
    </form>
</details>

<?php require __DIR__ . '/inc/caja-periodo.php'; ?>

<div class="nt-kpis nt-kpis--caja">
    <div class="nt-kpi"><div class="nt-kpi__icono is-rojo"><i class="fas fa-arrow-down" aria-hidden="true"></i></div>
        <div><div class="nt-kpi__valor"><?php echo $din($totales['total']); ?></div><div class="nt-kpi__texto"><?php echo (int)$totales['cantidad']; ?> egresos</div></div></div>
    <?php foreach (array_slice($totales['categorias'], 0, 3, true) as $k => $v): ?>
        <div class="nt-kpi"><div class="nt-kpi__icono is-ambar"><i class="fas fa-tag" aria-hidden="true"></i></div>
            <div><div class="nt-kpi__valor"><?php echo $din($v); ?></div><div class="nt-kpi__texto"><?php echo $h(NATACION_CATEGORIAS_EGRESO[$k] ?? $k); ?></div></div></div>
    <?php endforeach; ?>
</div>

<?php if ($totales['categorias']): ?>
<div class="nt-desglose">
    <div class="card">
        <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-tags me-1" aria-hidden="true"></i>Por categoría</h3></div>
        <?php foreach ($totales['categorias'] as $k => $v): ?>
            <div class="nt-desglose__fila"><span><?php echo $h(NATACION_CATEGORIAS_EGRESO[$k] ?? $k); ?></span><span class="nt-n"><?php echo round(100 * $v / max(0.01, $totales['total'])); ?> %</span><strong><?php echo $din($v); ?></strong>
                <div class="nt-desglose__barra is-rojo" aria-hidden="true"><span style="width: <?php echo round(100 * $v / $maxCat, 1); ?>%"></span></div></div>
        <?php endforeach; ?>
    </div>
    <div class="card">
        <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-wallet me-1" aria-hidden="true"></i>Por forma de pago</h3></div>
        <?php foreach ($resumen['formas'] as $k => $v): ?>
            <div class="nt-desglose__fila"><span><?php echo $h(NATACION_FORMAS_PAGO[$k] ?? $k); ?></span><span class="nt-n"><?php echo $v['n']; ?> egr.</span><strong><?php echo $din($v['total']); ?></strong>
                <div class="nt-desglose__barra is-rojo" aria-hidden="true"><span style="width: <?php echo round(100 * $v['total'] / $maxForma, 1); ?>%"></span></div></div>
        <?php endforeach; ?>
        <div class="nt-desglose__fila nt-desglose__total"><span>Total de egresos</span><span></span><strong><?php echo $din($totales['total']); ?></strong></div>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h3 class="card-title mb-0"><i class="fas fa-file-invoice-dollar me-1" aria-hidden="true"></i><?php echo count($egresos); ?> egreso<?php echo count($egresos) === 1 ? '' : 's'; ?></h3>
        <?php if (puede_crear('egresoList')): ?>
            <?php echo ds_boton('nuevo', 'Registrar egreso', ['href' => APP_URL . 'egresoForm/', 'estilo' => 'primary', 'class' => 'btn-sm nt-caja__accion']); ?>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (!$egresos): ?>
            <div class="nt-vacio"><i class="fas fa-file-invoice-dollar fa-2x mb-2 d-block" aria-hidden="true"></i>No hay egresos con esos filtros.<br>Pruebe con otro periodo.</div>
        <?php else: ?>
        <div class="nt-barra"><div class="nt-buscar" role="search"><i class="fas fa-search" aria-hidden="true"></i>
            <input type="search" class="form-control form-control-sm" placeholder="Concepto, beneficiario o comprobante…" data-filtrar="#ntEgresos" data-contador="#ntEgrContador" data-nombre="egresos" aria-label="Filtrar egresos"></div></div>
        <div class="table-responsive">
            <table class="table nt-tabla mb-0" id="ntEgresos">
                <thead><tr><th>Concepto</th><th>Categoría</th><th>Beneficiario</th><th>Forma</th><th class="text-end">Valor</th><th><span class="visually-hidden">Acciones</span></th></tr></thead>
                <tbody>
                <?php foreach ($egresos as $e): $anulado = $e['egreso_estado'] === 'A'; ?>
                    <tr class="<?php echo $anulado ? 'is-anulado' : ''; ?>"
                        data-buscar="<?php echo $h(implode(' ', [$e['egreso_concepto'], $e['egreso_beneficiario'], $e['egreso_comprobante'], $e['egreso_referencia'], NATACION_CATEGORIAS_EGRESO[$e['egreso_categoria']] ?? ''])); ?>">
                        <td class="nt-principal"><strong><?php echo $h($e['egreso_concepto']); ?></strong>
                            <?php if ($anulado): ?><span class="badge text-bg-danger ms-1">Anulado</span><?php endif; ?>
                            <span class="nt-sub"><?php echo $h(date('d/m/Y', strtotime($e['egreso_fecha']))); ?><?php echo $e['egreso_comprobante'] ? ' · Comp. ' . $h($e['egreso_comprobante']) : ''; ?><?php echo count($piscinas) > 1 ? ' · ' . $h($e['piscina_nombre']) : ''; ?></span>
                            <?php if ($anulado): ?><span class="nt-sub text-danger" style="text-decoration:none">Anulado: <?php echo $h($e['egreso_anulado_motivo']); ?></span><?php endif; ?></td>
                        <td data-label="Categoría"><?php echo $h(NATACION_CATEGORIAS_EGRESO[$e['egreso_categoria']] ?? $e['egreso_categoria']); ?></td>
                        <td data-label="Beneficiario"><?php echo $h($e['egreso_beneficiario'] ?: '—'); ?></td>
                        <td data-label="Forma"><?php echo $h(NATACION_FORMAS_PAGO[$e['egreso_forma']] ?? $e['egreso_forma']); ?>
                            <?php if ($e['egreso_referencia']): ?><span class="nt-sub"><?php echo $h($e['egreso_referencia']); ?></span><?php endif; ?></td>
                        <td data-label="Valor" class="nt-num"><strong><?php echo $din($e['egreso_valor']); ?></strong></td>
                        <td class="nt-acciones">
                            <?php if (!$anulado && $anular): ?>
                            <form class="FormNatacion" method="POST" data-motivo="El egreso «<?php echo $h($e['egreso_concepto']); ?>» por <?php echo $din($e['egreso_valor']); ?> dejará de descontar de la caja.">
                                <input type="hidden" name="modulo_natacion" value="anularEgreso">
                                <input type="hidden" name="egreso_id" value="<?php echo (int)$e['egreso_id']; ?>">
                                <button class="btn btn-sm btn-outline-danger" title="Anular egreso" aria-label="Anular el egreso <?php echo $h($e['egreso_concepto']); ?>"><i class="fas fa-ban" aria-hidden="true"></i><span class="nt-caja__anular"> Anular</span></button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr class="nt-sin-resultados" hidden><td colspan="6" class="nt-vacio">Ningún egreso coincide.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="nt-contador" id="ntEgrContador"></div>
        <?php if (count($egresos) >= 500): ?><p class="small text-warning-emphasis mt-2 mb-0">Se muestran los 500 más recientes: acorte el periodo para ver el resto (el PDF y el Excel llevan hasta 2000).</p><?php endif; ?>
        <?php endif; ?>
    </div>
</div>
<style>
    .nt-caja__anular { display: none; }
    @media (max-width: 767.98px) { .nt-caja__anular { display: inline; } }
</style>
<script>
(function () { var d = document.getElementById('ntCajaFiltros'); if (d && window.matchMedia('(min-width: 768px)').matches) d.open = true; })();
</script>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
