<?php
/*
| Caja › Egresos: lo que se gasta en la piscina (químicos, mantenimiento,
| servicios, honorarios…). Un egreso no se edita: se anula con motivo.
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
    'categoria' => (string)($_GET['categoria'] ?? ''),
    'estado'    => in_array($_GET['estado'] ?? '', ['A', 'T'], true) ? $_GET['estado'] : 'C',
];
$egresos  = $insCaja->egresos($f);
$totales  = $insCaja->totalesEgresos($f);
$piscinas = $insCaja->piscinas();
$anular   = puede_eliminar('egresoList');
arsort($totales['categorias']);
$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');

require __DIR__ . '/inc/layout-top.php';
?>
<form class="card mb-3" method="GET" action="<?php echo APP_URL; ?>egresoList/">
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
            <div class="col-6 col-md-3"><label class="form-label" for="fCat">Categoría</label>
                <select class="form-select" id="fCat" name="categoria"><option value="">Todas</option>
                    <?php foreach (NATACION_CATEGORIAS_EGRESO as $k => $t): ?><option value="<?php echo $k; ?>" <?php echo $f['categoria'] === $k ? 'selected' : ''; ?>><?php echo $h($t); ?></option><?php endforeach; ?>
                </select></div>
            <div class="col-6 col-md-2"><label class="form-label" for="fEstado">Estado</label>
                <select class="form-select" id="fEstado" name="estado">
                    <option value="C">Registrados</option><option value="A" <?php echo $f['estado'] === 'A' ? 'selected' : ''; ?>>Anulados</option><option value="T" <?php echo $f['estado'] === 'T' ? 'selected' : ''; ?>>Todos</option>
                </select></div>
            <div class="col-12 col-md-1"><?php echo ds_boton_buscar('Ver'); ?></div>
        </div>
    </div>
</form>

<div class="nt-kpis">
    <div class="nt-kpi"><div class="nt-kpi__icono is-rojo"><i class="fas fa-arrow-down"></i></div>
        <div><div class="nt-kpi__valor"><?php echo natacionController::dinero2($totales['total']); ?></div><div class="nt-kpi__texto"><?php echo (int)$totales['cantidad']; ?> egresos</div></div></div>
    <?php foreach (array_slice($totales['categorias'], 0, 3, true) as $k => $v): ?>
        <div class="nt-kpi"><div class="nt-kpi__icono is-ambar"><i class="fas fa-tag"></i></div>
            <div><div class="nt-kpi__valor"><?php echo natacionController::dinero2($v); ?></div><div class="nt-kpi__texto"><?php echo $h(NATACION_CATEGORIAS_EGRESO[$k] ?? $k); ?></div></div></div>
    <?php endforeach; ?>
</div>

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h3 class="card-title mb-0"><?php echo count($egresos); ?> egreso<?php echo count($egresos) === 1 ? '' : 's'; ?> · <?php echo $h($desde); ?> a <?php echo $h($hasta); ?></h3>
        <?php if (puede_crear('egresoList')): ?>
            <?php echo ds_boton('nuevo', 'Registrar egreso', ['href' => APP_URL . 'egresoForm/', 'estilo' => 'primary', 'class' => 'btn-sm']); ?>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (!$egresos): ?>
            <div class="nt-vacio">No hay egresos con esos filtros.</div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table nt-tabla mb-0">
                <thead><tr><th>Fecha</th><th>Concepto</th><th>Categoría</th><th>Beneficiario</th><th>Forma</th><th class="text-end">Valor</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($egresos as $e): $anulado = $e['egreso_estado'] === 'A'; ?>
                    <tr class="<?php echo $anulado ? 'is-anulado' : ''; ?>">
                        <td data-label="Fecha"><?php echo $h($e['egreso_fecha']); ?></td>
                        <td class="nt-principal"><strong><?php echo $h($e['egreso_concepto']); ?></strong>
                            <?php if ($e['egreso_comprobante']): ?><span class="nt-sub">Comprobante <?php echo $h($e['egreso_comprobante']); ?></span><?php endif; ?>
                            <?php if ($anulado): ?><span class="nt-sub text-danger" style="text-decoration:none">Anulado: <?php echo $h($e['egreso_anulado_motivo']); ?></span><?php endif; ?></td>
                        <td data-label="Categoría"><?php echo $h(NATACION_CATEGORIAS_EGRESO[$e['egreso_categoria']] ?? $e['egreso_categoria']); ?></td>
                        <td data-label="Beneficiario"><?php echo $h($e['egreso_beneficiario'] ?: '—'); ?></td>
                        <td data-label="Forma"><?php echo $h(NATACION_FORMAS_PAGO[$e['egreso_forma']] ?? $e['egreso_forma']); ?>
                            <?php if ($e['egreso_referencia']): ?><span class="nt-sub"><?php echo $h($e['egreso_referencia']); ?></span><?php endif; ?></td>
                        <td data-label="Valor" class="nt-num"><strong><?php echo natacionController::dinero2($e['egreso_valor']); ?></strong></td>
                        <td class="nt-acciones">
                            <?php if (!$anulado && $anular): ?>
                            <form class="FormNatacion" method="POST" data-motivo="El egreso «<?php echo $h($e['egreso_concepto']); ?>» por <?php echo natacionController::dinero2($e['egreso_valor']); ?> dejará de descontar de la caja.">
                                <input type="hidden" name="modulo_natacion" value="anularEgreso">
                                <input type="hidden" name="egreso_id" value="<?php echo (int)$e['egreso_id']; ?>">
                                <button class="btn btn-sm btn-outline-danger" title="Anular egreso"><i class="fas fa-ban"></i></button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
