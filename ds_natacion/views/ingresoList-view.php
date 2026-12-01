<?php
/*
| Caja › Ingresos: los recibos, con filtro por fechas, piscina, forma de
| pago, concepto y estado. Arriba, lo cobrado del período y cuánto entró
| por cada forma de pago (para cuadrar la caja). No es un reporte: es la
| lista operativa; los reportes llegarán aparte.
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
    'forma'   => (string)($_GET['forma'] ?? ''),
    'tipo'    => (string)($_GET['tipo'] ?? ''),
    'estado'  => in_array($_GET['estado'] ?? '', ['A', 'T'], true) ? $_GET['estado'] : 'C',
];
$recibos  = $insCaja->recibos($f);
$totales  = $insCaja->totalesRecibos($f);
$piscinas = $insCaja->piscinas();
$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');

require __DIR__ . '/inc/layout-top.php';
?>
<form class="card mb-3 nt-no-imprimir" method="GET" action="<?php echo APP_URL; ?>ingresoList/">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-6 col-md-2"><label class="form-label" for="fDesde">Desde</label><input type="date" class="form-control" id="fDesde" name="desde" value="<?php echo $h($desde); ?>"></div>
            <div class="col-6 col-md-2"><label class="form-label" for="fHasta">Hasta</label><input type="date" class="form-control" id="fHasta" name="hasta" value="<?php echo $h($hasta); ?>"></div>
            <?php if (count($piscinas) > 1): ?>
            <div class="col-6 col-md-2"><label class="form-label" for="fPiscina">Piscina</label>
                <select class="form-select" id="fPiscina" name="piscina"><option value="">Todas</option>
                    <?php foreach ($piscinas as $p): ?><option value="<?php echo (int)$p['piscina_id']; ?>" <?php echo $f['piscina'] === (int)$p['piscina_id'] ? 'selected' : ''; ?>><?php echo $h($p['piscina_nombre']); ?></option><?php endforeach; ?>
                </select></div>
            <?php endif; ?>
            <div class="col-6 col-md-2"><label class="form-label" for="fTipo">Concepto</label>
                <select class="form-select" id="fTipo" name="tipo"><option value="">Todos</option>
                    <?php foreach (NATACION_CONCEPTOS as $k => $t): ?><option value="<?php echo $k; ?>" <?php echo $f['tipo'] === $k ? 'selected' : ''; ?>><?php echo $h($t); ?></option><?php endforeach; ?>
                </select></div>
            <div class="col-6 col-md-2"><label class="form-label" for="fForma">Forma</label>
                <select class="form-select" id="fForma" name="forma"><option value="">Todas</option>
                    <?php foreach (NATACION_FORMAS_PAGO as $k => $t): ?><option value="<?php echo $k; ?>" <?php echo $f['forma'] === $k ? 'selected' : ''; ?>><?php echo $h($t); ?></option><?php endforeach; ?>
                </select></div>
            <div class="col-6 col-md-1"><label class="form-label" for="fEstado">Estado</label>
                <select class="form-select" id="fEstado" name="estado">
                    <option value="C">Cobrados</option><option value="A" <?php echo $f['estado'] === 'A' ? 'selected' : ''; ?>>Anulados</option><option value="T" <?php echo $f['estado'] === 'T' ? 'selected' : ''; ?>>Todos</option>
                </select></div>
            <div class="col-12 col-md-1"><?php echo ds_boton_buscar('Ver'); ?></div>
        </div>
    </div>
</form>

<div class="nt-kpis">
    <div class="nt-kpi"><div class="nt-kpi__icono is-verde"><i class="fas fa-coins"></i></div>
        <div><div class="nt-kpi__valor"><?php echo natacionController::dinero2($totales['total']); ?></div><div class="nt-kpi__texto"><?php echo (int)$totales['cantidad']; ?> recibos cobrados</div></div></div>
    <?php foreach (NATACION_FORMAS_PAGO as $k => $t): if (empty($totales['formas'][$k])) continue; ?>
        <div class="nt-kpi"><div class="nt-kpi__icono"><i class="fas <?php echo $k === 'EFE' ? 'fa-money-bill' : ($k === 'TAR' ? 'fa-credit-card' : 'fa-university'); ?>"></i></div>
            <div><div class="nt-kpi__valor"><?php echo natacionController::dinero2($totales['formas'][$k]); ?></div><div class="nt-kpi__texto"><?php echo $h($t); ?></div></div></div>
    <?php endforeach; ?>
</div>

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h3 class="card-title mb-0"><?php echo count($recibos); ?> recibo<?php echo count($recibos) === 1 ? '' : 's'; ?> · <?php echo $h($desde); ?> a <?php echo $h($hasta); ?></h3>
        <?php if (puede_crear('cobroForm')): ?><a class="btn btn-success btn-sm" href="<?php echo APP_URL; ?>cobroForm/"><i class="fas fa-cash-register me-1"></i> Cobrar</a><?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (!$recibos): ?>
            <div class="nt-vacio">No hay recibos con esos filtros.</div>
        <?php else: ?>
        <div class="nt-barra"><div class="nt-buscar" role="search"><i class="fas fa-search"></i>
            <input type="search" class="form-control form-control-sm" placeholder="Número, cliente o concepto…" data-filtrar="#ntRecibos" data-contador="#ntRecContador" data-nombre="recibos" aria-label="Filtrar recibos"></div></div>
        <div class="table-responsive">
            <table class="table nt-tabla mb-0" id="ntRecibos">
                <thead><tr><th>Recibo</th><th>Fecha</th><th>Cliente</th><th>Detalle</th><th>Forma</th><th class="text-end">Total</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($recibos as $r): $num = cajaController::numeroRecibo($r['recibo_numero']); ?>
                    <tr class="<?php echo $r['recibo_estado'] === 'A' ? 'is-anulado' : ''; ?>"
                        data-buscar="<?php echo $h($num . ' ' . $r['cliente'] . ' ' . $r['detalle'] . ' ' . $r['recibo_referencia']); ?>">
                        <td class="nt-principal"><a href="<?php echo APP_URL; ?>reciboVer/?id=<?php echo (int)$r['recibo_id']; ?>"><strong>Nº <?php echo $num; ?></strong></a>
                            <?php if ($r['recibo_estado'] === 'A'): ?><span class="badge text-bg-danger ms-1">Anulado</span><?php endif; ?></td>
                        <td data-label="Fecha"><?php echo $h($r['recibo_fecha']); ?></td>
                        <td data-label="Cliente"><?php echo $h($r['cliente']); ?><span class="nt-sub"><?php echo count($piscinas) > 1 ? $h($r['piscina_nombre']) : ''; ?></span></td>
                        <td data-label="Detalle"><small><?php echo $h($r['detalle']); ?></small></td>
                        <td data-label="Forma"><?php echo $h(NATACION_FORMAS_PAGO[$r['recibo_forma']] ?? $r['recibo_forma']); ?>
                            <?php if ($r['recibo_referencia']): ?><span class="nt-sub"><?php echo $h($r['recibo_referencia']); ?></span><?php endif; ?></td>
                        <td data-label="Total" class="nt-num"><strong><?php echo natacionController::dinero2($r['recibo_total']); ?></strong></td>
                        <td class="nt-acciones"><?php echo ds_boton_fila('ver', 'Ver recibo', ['href' => APP_URL . 'reciboVer/?id=' . (int)$r['recibo_id']]); ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr class="nt-sin-resultados" hidden><td colspan="7" class="nt-vacio">Ningún recibo coincide.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="nt-contador" id="ntRecContador"></div>
        <?php if (count($recibos) >= 500): ?><p class="small text-warning mt-2 mb-0">Se muestran los 500 más recientes: acorte el rango de fechas para ver el resto.</p><?php endif; ?>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
