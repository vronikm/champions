<?php
/*
| Un recibo: para mostrar, imprimir o anular.
| La impresión quita el armazón (menú, cabecera): sale sólo el recibo.
*/

use natacion\controllers\cajaController;
use natacion\controllers\natacionController;

$insCaja     = new cajaController();
$insNatacion = $insCaja;
$id = (int)($_GET['id'] ?? 0);
$r  = $insCaja->recibo($id);
if (!$r) { header('Location: ' . APP_URL . (usuario_tiene_permiso('ingresoList') ? 'ingresoList/' : 'cobroForm/')); exit; }

$lineas  = $insCaja->lineasRecibo($id);
$anulado = $r['recibo_estado'] === 'A';
$sede    = (int)$r['piscina_sedeid'];
$logo    = ds_logo_url($sede);
$numero  = cajaController::numeroRecibo($r['recibo_numero']);

$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
$tituloVista = 'Recibo Nº ' . $numero;
$vistaActual = 'ingresoList';

require __DIR__ . '/inc/layout-top.php';
?>
<div class="nt-recibo">
    <div class="d-flex flex-wrap gap-2 justify-content-end mb-3 nt-no-imprimir nt-touch">
        <?php if (puede_crear('cobroForm')): ?>
            <a class="btn btn-success" href="<?php echo APP_URL; ?>cobroForm/"><i class="fas fa-cash-register me-1"></i> Nuevo cobro</a>
        <?php endif; ?>
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i class="fas fa-print me-1"></i> Imprimir</button>
        <?php if (!$anulado && puede_eliminar('ingresoList')): ?>
            <form class="FormNatacion d-inline" method="POST" data-motivo="El recibo Nº <?php echo $numero; ?> dejará de sumar en caja y las mensualidades que pagaba volverán a quedar pendientes.">
                <input type="hidden" name="modulo_natacion" value="anularRecibo">
                <input type="hidden" name="recibo_id" value="<?php echo (int)$r['recibo_id']; ?>">
                <button class="btn btn-outline-danger"><i class="fas fa-ban me-1"></i> Anular</button>
            </form>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="nt-recibo__cab mb-3">
                <div class="d-flex gap-3 align-items-center">
                    <?php if ($logo): ?><img src="<?php echo $h($logo); ?>" alt="" class="nt-recibo__logo"><?php endif; ?>
                    <div>
                        <strong><?php echo $h(ds_nombre_organizacion($sede)); ?></strong>
                        <span class="nt-sub"><?php echo $h($r['piscina_nombre']); ?><?php echo $r['sede_direccion'] ? ' · ' . $h($r['sede_direccion']) : ''; ?></span>
                        <?php if ($r['sede_telefono']): ?><span class="nt-sub">Tel. <?php echo $h($r['sede_telefono']); ?></span><?php endif; ?>
                    </div>
                </div>
                <div class="text-end">
                    <div class="text-muted small">RECIBO</div>
                    <div class="nt-recibo__numero">Nº <?php echo $numero; ?></div>
                    <div class="small"><?php echo $h($r['recibo_fecha']); ?></div>
                </div>
            </div>

            <?php if ($anulado): ?>
                <div class="text-center my-3"><span class="nt-sello-anulado">ANULADO</span>
                    <div class="small text-muted mt-2"><?php echo $h($r['recibo_anulado_fecha']); ?> · <?php echo $h($r['anulado_por'] ?: ''); ?> · <?php echo $h($r['recibo_anulado_motivo']); ?></div></div>
            <?php endif; ?>

            <dl class="nt-datos mb-3">
                <?php if ($r['nadador']): ?>
                    <div><dt>Nadador</dt><dd><?php echo $h($r['nadador']); ?> <span class="nt-sub"><?php echo $h($r['nadador_identificacion']); ?></span></dd></div>
                    <?php if ($r['representante']): ?><div><dt>Representante</dt><dd><?php echo $h($r['representante']); ?></dd></div><?php endif; ?>
                <?php else: ?>
                    <div><dt>Cliente</dt><dd><?php echo $h($r['recibo_cliente'] ?: 'Consumidor final'); ?></dd></div>
                <?php endif; ?>
                <div><dt>Forma de pago</dt><dd><?php echo $h(NATACION_FORMAS_PAGO[$r['recibo_forma']] ?? $r['recibo_forma']); ?><?php echo $r['recibo_referencia'] ? ' · ' . $h($r['recibo_referencia']) : ''; ?></dd></div>
            </dl>

            <table class="table table-sm mb-2">
                <thead><tr><th>Concepto</th><th class="text-end">Cant.</th><th class="text-end">Valor</th></tr></thead>
                <tbody>
                <?php foreach ($lineas as $l): ?>
                    <tr>
                        <td><?php echo $h($l['pago_descripcion']); ?></td>
                        <td class="text-end"><?php echo (int)$l['pago_cantidad']; ?></td>
                        <td class="text-end nt-num"><?php echo natacionController::dinero2($l['pago_valor']); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr><th colspan="2" class="text-end">Total</th><th class="text-end nt-num fs-5"><?php echo natacionController::dinero2($r['recibo_total']); ?></th></tr></tfoot>
            </table>
            <?php if ($r['recibo_observacion']): ?><p class="small mb-2"><strong>Observación:</strong> <?php echo $h($r['recibo_observacion']); ?></p><?php endif; ?>
            <p class="small text-muted mb-0">Atendido por <?php echo $h($r['cajero'] ?: '—'); ?> · <?php echo $h($r['recibo_creado']); ?>. Este recibo no es un comprobante tributario.</p>
        </div>
    </div>
</div>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
