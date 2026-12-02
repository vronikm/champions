<?php
/*
| Arena › Reportes › Ventas (migración 095; en el menú, después de «Pagos Reservas»).
|
| Las ventas de un periodo (o una búsqueda por número o cliente en todas
| las fechas), con sus cifras: total, ticket promedio, margen, por forma de
| pago, cada producto, por día y por vendedor. Cada venta: su comprobante
| y, con autorización, su anulación. Quien supervisa ve las de todos (y
| puede elegir un vendedor); el resto, las suyas.
|
| 2026-12-01, como Reportes › Pagos:
|   · periodo con atajos (Hoy, Ayer, Últimos 7 días, Este mes) y las
|     flechas de día anterior / siguiente cuando es un solo día; el enlace
|     antiguo ?dia=AAAA-MM-DD sigue funcionando;
|   · PDF y Excel (permiso «exportar» sobre posVentas), armados por
|     inc/exportar-posVentas.php con las mismas cifras;
|   · en el teléfono: accesos a cada sección, productos plegados y la
|     lista con búsqueda y filtros en pantalla.
*/

use arena\controllers\posController;

$insArena = $pos = new posController();

$tituloVista = 'Ventas';
$vistaActual = 'posVentas';

$hoy      = date('Y-m-d');
$f        = $pos->filtroVentas($_GET);
$buscar   = $f['buscar'];
$unDia    = $f['desde'] === $f['hasta'];
$todos    = $pos->supervisaCajas() || $pos->puedeAutorizar();
/* Sin supervisión, siempre las propias: el vendedor de la URL no cuenta. */
$usuario  = $todos ? $f['vendedor'] : (int)($_SESSION['usuarioid'] ?? 0);
$ventas   = $pos->ventasPeriodo($f['desde'], $f['hasta'], $buscar, $usuario);
$resumen  = $pos->resumenVentas($f['desde'], $f['hasta'], $usuario);
$autoriza = $pos->puedeAutorizar();
$puedeAnular   = puede_crear('posVenta') || $autoriza;
$puedeExportar = puede_exportar('posVentas');
$formato  = in_array($_GET['exportar'] ?? '', ['pdf', 'xlsx'], true) ? $_GET['exportar'] : '';

$vendedores = $todos ? $pos->vendedoresVentas() : [];
$vendedorNombre = '';
foreach ($vendedores as $u) { if ((int)$u['usuario_id'] === $usuario) { $vendedorNombre = $u['usuario_usuario']; } }

$MESES = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$DIAS  = [1 => 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
$largo = static function (string $d) use ($MESES, $DIAS): string {
    $t = strtotime($d);
    return $DIAS[(int)date('N', $t)] . ' ' . date('j', $t) . ' de ' . $MESES[(int)date('n', $t)] . ' de ' . date('Y', $t);
};
$diaCorto = static fn (string $d): string => $DIAS[(int)date('N', strtotime($d))] . ' ' . date('d/m', strtotime($d));
$periodo = $unDia ? $largo($f['desde'])
                  : 'Del ' . date('d/m/Y', strtotime($f['desde'])) . ' al ' . date('d/m/Y', strtotime($f['hasta']));

/* Los enlaces conservan el periodo y el vendedor. */
$url = static function (array $cambios) use ($f, $todos): string {
    $q = array_filter(array_merge(
        ['desde' => $f['desde'], 'hasta' => $f['hasta'], 'vendedor' => $todos && $f['vendedor'] ? $f['vendedor'] : null],
        $cambios), static fn ($v) => $v !== null && $v !== '');
    return APP_URL . 'posVentas/?' . http_build_query($q);
};
$atajos = [
    'Hoy'            => [$hoy, $hoy],
    'Ayer'           => [date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
    'Últimos 7 días' => [date('Y-m-d', strtotime('-6 days')), $hoy],
    'Este mes'       => [date('Y-m-01'), $hoy],
];
$hayDatos  = $resumen['ventas'] + $resumen['anuladas'] > 0;
$recortada = count($ventas) >= posController::VENTAS_LISTA_MAX;

/*----------  PDF y Excel: antes de pintar nada  ----------*/
if ($formato !== '') {
    if (!$puedeExportar) {
        http_response_code(403);
        exit('Su rol no puede exportar este reporte.');
    }
    if (!$hayDatos) {
        header('Location: ' . $url([]));
        exit();
    }
    require __DIR__ . '/inc/exportar-posVentas.php';   /* termina con exit() */
}

/* Para los filtros de la lista. */
$nAnuladas = count(array_filter($ventas, static fn ($v) => $v['venta_estado'] === 'X'));
$nRegistradas = count(array_filter($ventas, static fn ($v) => ($v['venta_origen'] ?? 'P') === 'R'));
$maxForma = max(array_map(static fn ($x) => (float)$x['total'], $resumen['formas']) ?: [0]);
$maxProd  = max(array_map(static fn ($x) => (float)$x['cantidad'], $resumen['productos']) ?: [0]);
$maxDia   = max(array_column($resumen['dias'], 'total') ?: [0]);
$maxVend  = max(array_map(static fn ($x) => (float)$x['total'], $resumen['vendedores']) ?: [0]);
$PROD_VISIBLES = 8;
$verDias = !$unDia && count($resumen['dias']) > 0;
$verVendedores = $todos && $usuario === 0 && count($resumen['vendedores']) > 1;

require_once __DIR__ . "/inc/layout-top.php";
require_once __DIR__ . "/inc/pos-comun.php";
?>
<style>
    .vt { --vt-tono: #0e7490; }
    [data-bs-theme="dark"] .vt { --vt-tono: #22d3ee; }
    .vt-filtros { padding: .75rem; }
    .vt-atajos { display: flex; flex-wrap: wrap; gap: .4rem; margin-bottom: .6rem; }
    .vt-atajos .btn { border-radius: 2rem; }
    .vt-nav-dia { display: grid; grid-template-columns: auto 1fr auto; align-items: center; gap: .5rem; margin-bottom: .6rem; }
    .vt-nav-dia a.btn { width: var(--pos-toque); height: var(--pos-toque); border-radius: 50%; display: inline-grid; place-items: center; padding: 0;
                        --bs-btn-color: var(--bs-body-color); --bs-btn-border-color: var(--bs-border-color); }
    .vt-nav-dia h2 { font-size: 1.1rem; font-weight: 700; margin: 0; text-align: center; }
    .vt-cabecera { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: .75rem; margin: .25rem 0 1rem; }
    .vt-titulo { font-size: 1.25rem; font-weight: 700; margin: 0; }
    .vt-sub { color: var(--bs-secondary-color); font-size: .9rem; margin: 0; }
    .vt-exportar { display: flex; gap: .5rem; }
    .vt-ancla { scroll-margin-top: 4.5rem; }

    /* Accesos a cada sección (teléfono y tableta). */
    .vt-secciones { display: flex; gap: .4rem; overflow-x: auto; scrollbar-width: none; margin: -.25rem 0 .9rem; padding-bottom: .1rem; }
    .vt-secciones::-webkit-scrollbar { display: none; }
    .vt-secciones a { flex: none; display: inline-flex; align-items: center; gap: .4rem; min-height: 2.4rem; padding: .3rem .85rem;
                      border: 1px solid var(--bs-border-color); border-radius: 2rem; background: var(--bs-body-bg);
                      color: var(--bs-body-color); text-decoration: none; font-size: .875rem; white-space: nowrap; }
    .vt-secciones a i { color: var(--vt-tono); }

    /* Listas con barra: forma de pago, producto, día, vendedor. */
    .vt-dos { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1rem; }
    .vt-tarjeta-cab { display: flex; align-items: baseline; gap: .5rem; padding: .85rem 1rem .5rem; }
    .vt-tarjeta-cab h3 { font-size: 1rem; font-weight: 700; margin: 0; }
    .vt-tarjeta-cab small { margin-left: auto; color: var(--bs-secondary-color); }
    .vt-barras { list-style: none; margin: 0; padding: 0 1rem .75rem; }
    .vt-barras li { padding: .45rem 0; border-bottom: 1px solid var(--bs-border-color-translucent); }
    .vt-barras li:last-child { border-bottom: 0; }
    .vt-barras .vt-fila { display: flex; justify-content: space-between; gap: .75rem; align-items: baseline; }
    .vt-barras .vt-fila > span { min-width: 0; overflow-wrap: anywhere; }
    .vt-barras .vt-fila small { color: var(--bs-secondary-color); }
    .vt-barras strong { font-variant-numeric: tabular-nums; white-space: nowrap; }
    .vt-barra { height: .45rem; border-radius: 1rem; background: var(--bs-tertiary-bg); overflow: hidden; margin-top: .3rem; }
    .vt-barra span { display: block; height: 100%; background: var(--vt-tono); border-radius: 1rem; }
    .vt-barras a { color: inherit; }
    .vt-total { display: flex; justify-content: space-between; padding: .6rem 1rem; border-top: 2px solid var(--bs-border-color); font-weight: 700; }
    .vt-plegado .vt-mas { display: none; }
    .vt-ver-mas { margin: 0 1rem .75rem; }

    /* Lista de ventas: buscar y filtrar en pantalla. */
    .vt-buscar { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .75rem; padding: .75rem 1rem; border-bottom: 1px solid var(--bs-border-color-translucent); }
    .vt-buscar .input-group { flex: 1 1 16rem; max-width: 24rem; }
    .vt-chips { display: flex; flex-wrap: wrap; gap: .35rem; }
    .vt-chips .btn { border-radius: 2rem; }
    .vt-lista .pos-fila[hidden] { display: none; }
    .vt-productos { color: var(--bs-secondary-color); font-size: .85rem; }
    .vt-acciones { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: .35rem; grid-column: 1 / -1; }

    /* Escritorio: la venta en una franja; el valor y los botones a la derecha. */
    @media (min-width: 992px) {
        .vt-lista .pos-fila { grid-template-columns: minmax(0, 1fr) 7rem auto; align-items: center; }
        .vt-lista .pos-fila__titulo { grid-column: 1; grid-row: 1; }
        .vt-lista .pos-fila__meta   { grid-column: 1; grid-row: 2; }
        .vt-lista .pos-fila__valor  { grid-column: 2; grid-row: 1 / span 2; font-size: 1.05rem; }
        .vt-lista .vt-acciones      { grid-column: 3; grid-row: 1 / span 2; margin: 0; flex-wrap: nowrap; justify-content: flex-end; min-width: 13rem; }
    }
    @media (max-width: 767.98px) { .vt-dos { grid-template-columns: 1fr; } }
    @media (max-width: 575.98px) {
        .vt-atajos .btn { flex: 1 1 auto; min-height: 2.5rem; display: inline-flex; align-items: center; justify-content: center; }
        .vt-filtros .form-control, .vt-filtros .form-select { min-height: 2.75rem; font-size: 1rem; }
        .vt-filtros .btn-primary { min-height: 2.75rem; }
        .vt-exportar { width: 100%; }
        .vt-exportar .btn { flex: 1 1 0; min-height: 2.75rem; }
        .vt-buscar { padding: .65rem .75rem; }
        .vt-buscar .input-group { flex-basis: 100%; max-width: none; }
        .vt-buscar .form-control { min-height: 2.5rem; font-size: 1rem; }
        .vt-chips { flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; width: 100%; }
        .vt-chips::-webkit-scrollbar { display: none; }
        .vt-chips .btn { flex: none; min-height: 2.25rem; }
        .vt-acciones .btn { flex: 1 1 0; min-height: 2.5rem; }
    }
</style>

<div class="pos vt">
    <?php /* ===================== Periodo y filtros ===================== */ ?>
    <form method="get" action="<?php echo APP_URL; ?>posVentas/" class="pos-tarjeta vt-filtros mb-3" autocomplete="off">
        <div class="vt-atajos" role="group" aria-label="Periodos frecuentes">
            <?php foreach ($atajos as $nombre => [$d, $h]): $activo = $buscar === '' && $f['desde'] === $d && $f['hasta'] === $h; ?>
                <a href="<?php echo $posH($url(['desde' => $d, 'hasta' => $h])); ?>" class="btn btn-sm <?php echo $activo ? 'btn-primary' : 'btn-outline-secondary'; ?>"
                   <?php echo $activo ? 'aria-current="true"' : ''; ?>><?php echo $posH($nombre); ?></a>
            <?php endforeach; ?>
        </div>
        <?php if ($unDia && $buscar === ''): ?>
            <div class="vt-nav-dia">
                <a class="btn btn-outline-secondary" href="<?php echo $posH($url(['desde' => date('Y-m-d', strtotime($f['desde'] . ' -1 day')), 'hasta' => date('Y-m-d', strtotime($f['desde'] . ' -1 day'))])); ?>" aria-label="Día anterior"><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
                <h2><?php echo $posH($DIAS[(int)date('N', strtotime($f['desde']))] . ' ' . date('j', strtotime($f['desde'])) . ' de ' . $MESES[(int)date('n', strtotime($f['desde']))]); ?><?php if ($f['desde'] === $hoy): ?> <span class="badge text-bg-primary align-middle">Hoy</span><?php endif; ?></h2>
                <?php $sig = date('Y-m-d', strtotime($f['desde'] . ' +1 day')); ?>
                <?php if ($sig <= $hoy): ?>
                    <a class="btn btn-outline-secondary" href="<?php echo $posH($url(['desde' => $sig, 'hasta' => $sig])); ?>" aria-label="Día siguiente"><i class="fas fa-chevron-right" aria-hidden="true"></i></a>
                <?php else: ?><span style="width: var(--pos-toque);" aria-hidden="true"></span><?php endif; ?>
            </div>
        <?php endif; ?>
        <div class="row g-2 align-items-end">
            <div class="col-6 col-md-3">
                <label for="vtDesde" class="form-label small mb-1">Desde</label>
                <input type="date" class="form-control" id="vtDesde" name="desde" value="<?php echo $posH($f['desde']); ?>" max="<?php echo $hoy; ?>">
            </div>
            <div class="col-6 col-md-3">
                <label for="vtHasta" class="form-label small mb-1">Hasta</label>
                <input type="date" class="form-control" id="vtHasta" name="hasta" value="<?php echo $posH($f['hasta']); ?>" max="<?php echo $hoy; ?>">
            </div>
            <?php if ($todos): ?>
                <div class="col-12 col-md-3">
                    <label for="vtVendedor" class="form-label small mb-1">Vendedor</label>
                    <select class="form-select" id="vtVendedor" name="vendedor">
                        <option value="0">Todos</option>
                        <?php foreach ($vendedores as $u): ?>
                            <option value="<?php echo (int)$u['usuario_id']; ?>" <?php echo (int)$u['usuario_id'] === $usuario ? 'selected' : ''; ?>><?php echo $posH($u['usuario_usuario']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <div class="col-12 col-md">
                <button type="submit" class="btn btn-primary w-100"><i class="fas fa-magnifying-glass me-1" aria-hidden="true"></i>Consultar</button>
            </div>
        </div>
        <?php /* Buscar una venta concreta, en todas las fechas. */ ?>
        <details class="mt-2"<?php echo $buscar !== '' ? ' open' : ''; ?>>
            <summary class="small text-primary" style="cursor:pointer;"><i class="fas fa-receipt me-1" aria-hidden="true"></i>Buscar una venta por número o cliente, en todas las fechas</summary>
            <div class="input-group mt-2">
                <input type="search" name="q" class="form-control" value="<?php echo $posH($buscar); ?>" maxlength="40" placeholder="Ej.: NV-000033 o el nombre del cliente" aria-label="Número de venta o cliente">
                <button type="submit" class="btn btn-outline-primary">Buscar</button>
                <?php if ($buscar !== ''): ?><a class="btn btn-outline-secondary" href="<?php echo $posH($url([])); ?>">Quitar</a><?php endif; ?>
            </div>
        </details>
    </form>

    <?php if ($buscar !== ''): ?>
        <?php /* ===================== Resultados de la búsqueda ===================== */ ?>
        <div class="vt-cabecera">
            <div><h2 class="vt-titulo">Ventas que coinciden con «<?php echo $posH($buscar); ?>»</h2>
                <p class="vt-sub">En todas las fechas<?php echo $todos ? '' : ' · sólo las suyas'; ?></p></div>
        </div>
    <?php else: ?>
        <?php /* ===================== Encabezado del periodo ===================== */ ?>
        <div class="vt-cabecera">
            <div class="min-w-0">
                <h2 class="vt-titulo"><?php echo $posH($periodo); ?></h2>
                <p class="vt-sub">
                    <?php echo (int)$resumen['ventas']; ?> venta<?php echo $resumen['ventas'] === 1 ? '' : 's'; ?>
                    <?php if ($vendedorNombre !== ''): ?>· vendedor <strong><?php echo $posH($vendedorNombre); ?></strong><?php elseif (!$todos): ?>· sólo las suyas<?php endif; ?>
                    <?php if ($resumen['registradas'] > 0): ?>· <?php echo (int)$resumen['registradas']; ?> registrada<?php echo $resumen['registradas'] === 1 ? '' : 's'; ?> después<?php endif; ?>
                </p>
            </div>
            <?php if ($puedeExportar && $hayDatos): ?>
                <div class="vt-exportar">
                    <a class="btn btn-outline-danger" href="<?php echo $posH($url(['exportar' => 'pdf'])); ?>" target="_blank" rel="noopener"
                       title="El reporte en PDF (A4), listo para imprimir o compartir"><i class="fas fa-file-pdf me-1" aria-hidden="true"></i>PDF</a>
                    <a class="btn btn-outline-success" href="<?php echo $posH($url(['exportar' => 'xlsx'])); ?>"
                       title="El reporte en Excel: cada venta y cada producto, para filtrar y sumar"><i class="fas fa-file-excel me-1" aria-hidden="true"></i>Excel</a>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($f['recortado']): ?>
            <div class="alert alert-warning py-2 small" role="status"><i class="fas fa-triangle-exclamation me-1" aria-hidden="true"></i>El periodo se acortó a <?php echo posController::REPORTE_MAX_DIAS; ?> días.</div>
        <?php endif; ?>

        <?php if ($resumen['ventas'] > 0): ?>
            <nav class="vt-secciones d-lg-none" aria-label="Secciones del reporte">
                <a href="#vtFormas"><i class="fas fa-layer-group" aria-hidden="true"></i>Formas</a>
                <a href="#vtProductos"><i class="fas fa-box" aria-hidden="true"></i>Productos</a>
                <?php if ($verDias): ?><a href="#vtDias"><i class="far fa-calendar" aria-hidden="true"></i>Días</a><?php endif; ?>
                <?php if ($verVendedores): ?><a href="#vtVendedores"><i class="fas fa-user" aria-hidden="true"></i>Vendedores</a><?php endif; ?>
                <a href="#vtLista"><i class="fas fa-list" aria-hidden="true"></i>Ventas <span class="badge rounded-pill text-bg-secondary"><?php echo count($ventas); ?></span></a>
            </nav>
        <?php endif; ?>

        <?php /* ===================== Cifras ===================== */ ?>
        <div class="pos-kpis">
            <div class="pos-kpi pos-kpi--acento"><span class="pos-kpi__etq"><i class="fas fa-sack-dollar" aria-hidden="true"></i>Vendido</span>
                <strong class="pos-kpi__cifra"><?php echo $posDinero($resumen['total']); ?></strong>
                <span class="pos-kpi__nota"><?php echo (int)$resumen['ventas']; ?> ventas<?php echo $resumen['descuentos'] > 0 ? ' · descuentos ' . $posDinero($resumen['descuentos']) : ''; ?></span></div>
            <div class="pos-kpi"><span class="pos-kpi__etq"><i class="fas fa-receipt" aria-hidden="true"></i>Ticket promedio</span>
                <strong class="pos-kpi__cifra"><?php echo $posDinero($resumen['ticket']); ?></strong>
                <span class="pos-kpi__nota">por venta<?php echo $verDias && count($resumen['dias']) > 1 ? ' · ' . $posDinero($resumen['total'] / count($resumen['dias'])) . ' por día con ventas' : ''; ?></span></div>
            <?php if ($todos): ?>
                <div class="pos-kpi pos-kpi--ok"><span class="pos-kpi__etq"><i class="fas fa-chart-line" aria-hidden="true"></i>Ganancia estimada</span>
                    <strong class="pos-kpi__cifra"><?php echo $posDinero($resumen['margen']); ?></strong>
                    <span class="pos-kpi__nota"><?php echo $resumen['total'] > 0 ? round($resumen['margen'] / $resumen['total'] * 100) . ' % · ' : ''; ?>venta − costo de lo vendido</span></div>
            <?php endif; ?>
            <div class="pos-kpi<?php echo $resumen['anuladas'] ? ' pos-kpi--alerta' : ''; ?>"><span class="pos-kpi__etq"><i class="fas fa-ban" aria-hidden="true"></i>Anuladas</span>
                <strong class="pos-kpi__cifra"><?php echo (int)$resumen['anuladas']; ?></strong>
                <span class="pos-kpi__nota"><?php echo $resumen['anuladas'] ? $posDinero($resumen['anulado']) . ' · no cuentan' : 'ninguna'; ?></span></div>
        </div>

        <?php if ($resumen['ventas'] > 0): ?>
            <div class="vt-dos">
                <?php /* ===================== Por forma de pago ===================== */ ?>
                <div class="pos-tarjeta vt-ancla" id="vtFormas">
                    <div class="vt-tarjeta-cab"><h3><i class="fas fa-layer-group me-2 text-body-secondary" aria-hidden="true"></i>Por forma de pago</h3></div>
                    <ul class="vt-barras">
                        <?php foreach ($resumen['formas'] as $fm): $pct = $maxForma > 0 ? (float)$fm['total'] / $maxForma * 100 : 0; ?>
                            <li><div class="vt-fila"><span><?php echo $posH($fm['forma_nombre']); ?> <small>· <?php echo (int)$fm['n']; ?> pago<?php echo (int)$fm['n'] === 1 ? '' : 's'; ?></small></span><strong><?php echo $posDinero($fm['total']); ?></strong></div>
                                <div class="vt-barra"><span style="width:<?php echo round($pct, 1); ?>%"></span></div></li>
                        <?php endforeach; ?>
                    </ul>
                    <div class="vt-total"><span>Vendido</span><span><?php echo $posDinero($resumen['total']); ?></span></div>
                </div>

                <?php /* ===================== Productos ===================== */ ?>
                <?php $nProd = count($resumen['productos']); ?>
                <div class="pos-tarjeta vt-ancla<?php echo $nProd > $PROD_VISIBLES ? ' vt-plegado' : ''; ?>" id="vtProductos">
                    <div class="vt-tarjeta-cab"><h3><i class="fas fa-box me-2 text-body-secondary" aria-hidden="true"></i>Lo más vendido</h3><small><?php echo $nProd; ?> producto<?php echo $nProd === 1 ? '' : 's'; ?></small></div>
                    <ol class="vt-barras">
                        <?php foreach ($resumen['productos'] as $i => $pr): $pct = $maxProd > 0 ? (float)$pr['cantidad'] / $maxProd * 100 : 0; ?>
                            <li class="<?php echo $i >= $PROD_VISIBLES ? 'vt-mas' : ''; ?>">
                                <div class="vt-fila"><span><?php echo $i + 1; ?>. <?php echo $posH($pr['nombre']); ?> <small>· <?php echo $posCant($pr['cantidad']); ?> u.</small></span><strong><?php echo $posDinero($pr['total']); ?></strong></div>
                                <div class="vt-barra"><span style="width:<?php echo round($pct, 1); ?>%"></span></div></li>
                        <?php endforeach; ?>
                    </ol>
                    <?php if ($nProd > $PROD_VISIBLES): ?>
                        <button type="button" class="btn btn-sm btn-link px-0 vt-ver-mas" aria-expanded="false" aria-controls="vtProductos">
                            <i class="fas fa-chevron-down me-1" aria-hidden="true"></i>Ver los <?php echo $nProd; ?> productos</button>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($verDias || $verVendedores): ?>
                <div class="vt-dos">
                    <?php if ($verDias): ?>
                        <?php /* ===================== Por día ===================== */ ?>
                        <div class="pos-tarjeta vt-ancla" id="vtDias">
                            <div class="vt-tarjeta-cab"><h3><i class="far fa-calendar me-2 text-body-secondary" aria-hidden="true"></i>Por día</h3><small><?php echo count($resumen['dias']); ?> con ventas</small></div>
                            <ul class="vt-barras">
                                <?php foreach ($resumen['dias'] as $d => $v): $pct = $maxDia > 0 ? $v['total'] / $maxDia * 100 : 0; ?>
                                    <li><div class="vt-fila"><a href="<?php echo $posH($url(['desde' => $d, 'hasta' => $d])); ?>"><?php echo $posH($diaCorto($d)); ?></a>
                                            <span><small><?php echo $v['n']; ?> venta<?php echo $v['n'] === 1 ? '' : 's'; ?> · </small><strong><?php echo $posDinero($v['total']); ?></strong></span></div>
                                        <div class="vt-barra"><span style="width:<?php echo round($pct, 1); ?>%"></span></div></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                    <?php if ($verVendedores): ?>
                        <?php /* ===================== Por vendedor ===================== */ ?>
                        <div class="pos-tarjeta vt-ancla" id="vtVendedores">
                            <div class="vt-tarjeta-cab"><h3><i class="fas fa-user me-2 text-body-secondary" aria-hidden="true"></i>Por vendedor</h3></div>
                            <ul class="vt-barras">
                                <?php foreach ($resumen['vendedores'] as $v): $pct = $maxVend > 0 ? (float)$v['total'] / $maxVend * 100 : 0; ?>
                                    <li><div class="vt-fila"><a href="<?php echo $posH($url(['vendedor' => (int)$v['venta_usuarioid']])); ?>"><?php echo $posH($v['vendedor']); ?></a>
                                            <span><small><?php echo (int)$v['n']; ?> venta<?php echo (int)$v['n'] === 1 ? '' : 's'; ?> · </small><strong><?php echo $posDinero($v['total']); ?></strong></span></div>
                                        <div class="vt-barra"><span style="width:<?php echo round($pct, 1); ?>%"></span></div></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>

    <?php /* ===================== Lista de ventas ===================== */ ?>
    <div class="pos-tarjeta vt-ancla" id="vtLista">
        <div class="p-3 border-bottom d-flex flex-wrap align-items-center gap-2">
            <h3 class="h6 fw-bold mb-0"><?php echo $buscar !== '' ? 'Resultados' : ($unDia ? 'Ventas del día' : 'Ventas del periodo'); ?>
                <small class="text-body-secondary fw-normal" id="vtCuenta" aria-live="polite">· <?php echo count($ventas); ?></small></h3>
            <?php if (puede_crear('posVenta')): ?>
                <a class="btn btn-primary btn-sm ms-auto" href="<?php echo APP_URL; ?>posVenta/"><i class="fas fa-plus me-1" aria-hidden="true"></i>Nueva venta</a>
            <?php endif; ?>
        </div>
        <?php if ($recortada): ?>
            <p class="small text-body-secondary px-3 pt-2 mb-0"><i class="fas fa-circle-info me-1" aria-hidden="true"></i>Se muestran las <?php echo posController::VENTAS_LISTA_MAX; ?> más recientes; las cifras de arriba y el Excel incluyen todas.</p>
        <?php endif; ?>
        <?php if (!$ventas): ?>
            <p class="text-body-secondary text-center p-4 mb-0"><i class="fas fa-receipt fa-2x d-block mb-2 opacity-50" aria-hidden="true"></i>No hay ventas <?php echo $buscar !== '' ? 'que coincidan' : ($unDia ? 'este día' : 'en este periodo'); ?>.</p>
        <?php else: ?>
            <?php if (count($ventas) > 3): ?>
                <?php /* Filtrar en pantalla: no cambia las cifras ni lo que se exporta. */ ?>
                <div class="vt-buscar">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text"><i class="fas fa-magnifying-glass" aria-hidden="true"></i></span>
                        <input type="search" class="form-control" id="vtFiltrar" placeholder="Filtrar: número, cliente, producto…" aria-label="Filtrar la lista" autocomplete="off">
                    </div>
                    <div class="vt-chips" role="group" aria-label="Filtrar la lista">
                        <button type="button" class="btn btn-sm btn-primary" data-filtro="" aria-pressed="true">Todas</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-filtro="vigente" aria-pressed="false">Vigentes</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-filtro="efectivo" aria-pressed="false">Efectivo</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-filtro="banco" aria-pressed="false">Transferencia</button>
                        <?php if ($nAnuladas): ?><button type="button" class="btn btn-sm btn-outline-secondary" data-filtro="anulada" aria-pressed="false">Anuladas (<?php echo $nAnuladas; ?>)</button><?php endif; ?>
                        <?php if ($nRegistradas): ?><button type="button" class="btn btn-sm btn-outline-secondary" data-filtro="registrada" aria-pressed="false">Registradas</button><?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
            <ul class="pos-lista vt-lista">
                <?php foreach ($ventas as $v):
                    $anulada = $v['venta_estado'] === 'X';
                    $registrada = ($v['venta_origen'] ?? 'P') === 'R';
                    $codigos = array_filter(explode(',', (string)($v['codigos'] ?? '')));
                    $etq = [$anulada ? 'anulada' : 'vigente'];
                    if ($registrada) { $etq[] = 'registrada'; }
                    if (in_array('EFE', $codigos, true)) { $etq[] = 'efectivo'; }
                    if (array_diff($codigos, ['EFE', 'MON'])) { $etq[] = 'banco'; }
                    $texto = mb_strtolower(implode(' ', [$v['venta_numero'], $v['cliente_nombre'], $v['vendedor'], $v['formas'], $v['resumen']]), 'UTF-8');
                    $ts = strtotime($v['venta_fecharegistro']); ?>
                    <li class="pos-fila" data-tipo="<?php echo $posH(implode(' ', $etq)); ?>" data-texto="<?php echo $posH($texto); ?>">
                        <span class="pos-fila__titulo<?php echo $anulada ? ' pos-tachada' : ''; ?>"><?php echo $posH($v['venta_numero']); ?>
                            <?php if ($anulada): ?><span class="badge text-bg-secondary ms-1">Anulada</span><?php endif; ?>
                            <?php if ($registrada): ?><span class="badge text-bg-info ms-1" title="Registrada después en «Registrar ventas»: la de otro día no entró en ninguna caja">Registrada</span><?php endif; ?></span>
                        <span class="pos-fila__valor<?php echo $anulada ? ' pos-tachada' : ''; ?>"><?php echo $posDinero($v['venta_total']); ?></span>
                        <span class="pos-fila__meta">
                            <span><i class="far fa-clock me-1" aria-hidden="true"></i><?php echo $unDia && $buscar === '' ? date('H:i', $ts) : $posH($diaCorto(date('Y-m-d', $ts)) . ' ' . date('H:i', $ts)); ?></span>
                            <span><?php echo $posH($v['formas']); ?></span>
                            <?php if ($v['cliente_nombre']): ?><span><i class="fas fa-user me-1" aria-hidden="true"></i><?php echo $posH($v['cliente_nombre']); ?></span><?php endif; ?>
                            <?php if ($todos): ?><span><i class="fas fa-id-badge me-1" aria-hidden="true"></i><?php echo $posH($v['vendedor']); ?></span><?php endif; ?>
                            <?php if ((float)$v['venta_descuento'] > 0): ?><span>descuento <?php echo $posDinero($v['venta_descuento']); ?></span><?php endif; ?>
                            <span class="w-100 vt-productos"><?php echo $posH(mb_strimwidth((string)$v['resumen'], 0, 110, '…')); ?></span>
                        </span>
                        <span class="vt-acciones">
                            <a class="btn btn-sm btn-outline-secondary" href="<?php echo APP_URL; ?>posTicket/?id=<?php echo (int)$v['venta_id']; ?>" target="_blank" rel="noopener"><i class="fas fa-receipt me-1" aria-hidden="true"></i>Comprobante</a>
                            <?php if (!$anulada && $puedeAnular): ?>
                                <button type="button" class="btn btn-sm btn-outline-danger vt-anular" data-id="<?php echo (int)$v['venta_id']; ?>"
                                        data-numero="<?php echo $posH($v['venta_numero']); ?>" data-total="<?php echo $posH($posDinero($v['venta_total'])); ?>"><i class="fas fa-ban me-1" aria-hidden="true"></i>Anular</button>
                            <?php endif; ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p class="text-body-secondary text-center p-4 mb-0" id="vtSinResultados" hidden>
                <i class="fas fa-filter-circle-xmark d-block fs-3 mb-2" aria-hidden="true"></i>Ninguna venta coincide con el filtro.
            </p>
            <?php /* De a 20: un periodo largo no hace una página interminable en el teléfono. */ ?>
            <div class="p-3 pt-0 text-center"><button type="button" class="btn btn-outline-primary w-100" id="vtVerMas" hidden></button></div>
        <?php endif; ?>
    </div>
</div>

<script>
/* Lista: filtrar en pantalla (no cambia cifras ni exportación) y mostrar de a 20. */
(function () {
    var filas = Array.prototype.slice.call(document.querySelectorAll('.vt-lista > .pos-fila'));
    if (!filas.length) { return; }
    var buscar = document.getElementById('vtFiltrar');
    var chips = Array.prototype.slice.call(document.querySelectorAll('.vt-chips [data-filtro]'));
    var cuenta = document.getElementById('vtCuenta'), vacio = document.getElementById('vtSinResultados'), mas = document.getElementById('vtVerMas');
    var PASO = 20, limite = PASO, total = filas.length, filtro = '';
    var plano = function (s) { return s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); };
    filas.forEach(function (li) { li.dataset.busca = plano(li.dataset.texto || ''); });
    function aplicar() {
        var q = buscar ? plano(buscar.value.trim()) : '', n = 0, vistas = 0;
        filas.forEach(function (li) {
            var ok = (!filtro || (' ' + li.dataset.tipo + ' ').indexOf(' ' + filtro + ' ') !== -1) && (!q || li.dataset.busca.indexOf(q) !== -1);
            if (ok) { n++; }
            li.hidden = !ok || n > limite;
            if (ok && n <= limite) { vistas++; }
        });
        vacio.hidden = n > 0;
        cuenta.textContent = '· ' + (n === total ? total : n + ' de ' + total);
        var faltan = n - vistas;
        mas.hidden = faltan <= 0;
        mas.textContent = 'Ver ' + Math.min(PASO, faltan) + ' más (quedan ' + faltan + ')';
    }
    chips.forEach(function (b) {
        b.addEventListener('click', function () {
            filtro = b.dataset.filtro;
            limite = PASO;
            chips.forEach(function (c) {
                var activo = c === b;
                c.classList.toggle('btn-primary', activo);
                c.classList.toggle('btn-outline-secondary', !activo);
                c.setAttribute('aria-pressed', activo ? 'true' : 'false');
            });
            aplicar();
        });
    });
    if (buscar) { buscar.addEventListener('input', function () { limite = PASO; aplicar(); }); }
    mas.addEventListener('click', function () { limite += PASO; aplicar(); });
    aplicar();
})();

/* Productos: mostrar todos u ocultar los que pasan de los primeros. */
(function () {
    var btn = document.querySelector('.vt-ver-mas'), card = document.getElementById('vtProductos');
    if (!btn || !card) { return; }
    var texto = btn.innerHTML;
    btn.addEventListener('click', function () {
        var plegado = card.classList.toggle('vt-plegado');
        btn.setAttribute('aria-expanded', plegado ? 'false' : 'true');
        btn.innerHTML = plegado ? texto : '<i class="fas fa-chevron-up me-1" aria-hidden="true"></i>Ver menos';
    });
})();
</script>

<?php if ($puedeAnular): ?>
<div class="modal fade pos-hoja" id="vtModalAnular" tabindex="-1" aria-labelledby="vtAnularTitulo">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form id="vtFormAnular" autocomplete="off">
                <div class="modal-header"><h5 class="modal-title" id="vtAnularTitulo"><i class="fas fa-ban me-2 text-danger" aria-hidden="true"></i>Anular venta <span id="vtAnularNum"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
                <div class="modal-body pos">
                    <p class="mb-2">Se devolverá el stock al inventario. Si la venta es de una caja ya cerrada, la devolución del dinero se registra como egreso de su caja abierta.</p>
                    <label class="form-label fw-semibold" for="vtMotivo">¿Por qué se anula?</label>
                    <textarea class="form-control mb-3" id="vtMotivo" rows="2" maxlength="200" required placeholder="Ej.: se cobró dos veces"></textarea>
                    <?php if (!$autoriza): ?>
                        <div class="pos-autoriza">
                            <div class="mb-2"><i class="fas fa-user-shield me-1" aria-hidden="true"></i>La autoriza un supervisor:</div>
                            <input type="text" class="form-control mb-2" id="vtAutU" placeholder="Usuario del supervisor" autocomplete="off">
                            <input type="password" class="form-control" id="vtAutC" placeholder="Contraseña" autocomplete="new-password">
                        </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Volver</button>
                    <button type="submit" class="btn btn-danger pos-btn"><i class="fas fa-ban" aria-hidden="true"></i>Anular</button></div>
            </form>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var m = new bootstrap.Modal(document.getElementById('vtModalAnular')), id = 0;
    document.addEventListener('click', function (e) {
        var b = e.target.closest('.vt-anular'); if (!b) { return; }
        id = b.dataset.id;
        document.getElementById('vtAnularNum').textContent = b.dataset.numero + ' · ' + b.dataset.total;
        document.getElementById('vtMotivo').value = '';
        m.show();
    });
    document.getElementById('vtFormAnular').addEventListener('submit', function (e) {
        e.preventDefault();
        var u = document.getElementById('vtAutU'), c = document.getElementById('vtAutC');
        posEnviar({ modulo_arena: 'posAnularVenta', venta_id: id, motivo: document.getElementById('vtMotivo').value,
                    aut_usuario: u ? u.value : '', aut_clave: c ? c.value : '' })
            .then(function (j) { if (j.ok) { m.hide(); } if (c) { c.value = ''; } posAviso(j); });
    });
});
</script>
<?php endif; ?>

<?php require_once __DIR__ . "/inc/layout-bottom.php"; ?>
