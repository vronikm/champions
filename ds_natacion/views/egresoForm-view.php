<?php
/* Registrar un egreso de la piscina. */

use natacion\controllers\cajaController;

$insCaja     = new cajaController();
$insNatacion = $insCaja;
$tituloVista = 'Registrar egreso';
$vistaActual = 'egresoList';
$piscinas    = $insCaja->piscinas(true);
$puede       = puede_crear('egresoList');
$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');

require __DIR__ . '/inc/layout-top.php';
?>
<div class="row justify-content-center">
<div class="<?php echo ds_ancho_form(); ?>">
<?php if (!$puede): ?>
    <div class="alert alert-warning">Su rol no puede registrar egresos.</div>
<?php else: ?>
<form class="FormNatacion card nt-form" method="POST" autocomplete="off">
    <input type="hidden" name="modulo_natacion" value="registrarEgreso">
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label nt-requerido" for="egreso_piscinaid">Piscina</label>
                <select class="form-select" id="egreso_piscinaid" name="egreso_piscinaid" required>
                    <?php if (count($piscinas) !== 1): ?><option value="">Seleccione…</option><?php endif; ?>
                    <?php foreach ($piscinas as $p): ?><option value="<?php echo (int)$p['piscina_id']; ?>"><?php echo $h($p['piscina_nombre']); ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-4">
                <label class="form-label nt-requerido" for="egreso_fecha">Fecha</label>
                <input type="date" class="form-control" id="egreso_fecha" name="egreso_fecha" required value="<?php echo date('Y-m-d'); ?>"
                       max="<?php echo date('Y-m-d'); ?>" min="<?php echo date('Y-m-d', strtotime('-60 days')); ?>">
            </div>
            <div class="col-6 col-md-4">
                <label class="form-label nt-requerido" for="egreso_valor">Valor $</label>
                <input class="form-control" id="egreso_valor" name="egreso_valor" inputmode="decimal" required pattern="\d+([.,]\d{1,2})?" placeholder="0.00">
            </div>
            <div class="col-md-5">
                <label class="form-label nt-requerido" for="egreso_categoria">Categoría</label>
                <select class="form-select" id="egreso_categoria" name="egreso_categoria" required>
                    <option value="">Seleccione…</option>
                    <?php foreach (NATACION_CATEGORIAS_EGRESO as $k => $t): ?><option value="<?php echo $k; ?>"><?php echo $h($t); ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-7">
                <label class="form-label nt-requerido" for="egreso_concepto">Concepto</label>
                <input class="form-control" id="egreso_concepto" name="egreso_concepto" maxlength="160" required placeholder="Cloro granulado 45 kg">
            </div>
            <div class="col-md-7">
                <label class="form-label" for="egreso_beneficiario">Proveedor o beneficiario</label>
                <input class="form-control" id="egreso_beneficiario" name="egreso_beneficiario" maxlength="150">
            </div>
            <div class="col-md-5">
                <label class="form-label" for="egreso_comprobante">Nº de factura o nota de venta</label>
                <input class="form-control" id="egreso_comprobante" name="egreso_comprobante" maxlength="60">
            </div>
            <div class="col-md-5">
                <label class="form-label nt-requerido" for="egreso_forma">Forma de pago</label>
                <select class="form-select" id="egreso_forma" name="egreso_forma" required>
                    <?php foreach (NATACION_FORMAS_PAGO as $k => $t): ?><option value="<?php echo $k; ?>"><?php echo $h($t); ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-7" id="egresoRefCaja" hidden>
                <label class="form-label nt-requerido" for="egreso_referencia">Nº de transferencia, depósito o voucher</label>
                <input class="form-control" id="egreso_referencia" name="egreso_referencia" maxlength="60">
            </div>
            <div class="col-12">
                <label class="form-label" for="egreso_observacion">Observación</label>
                <input class="form-control" id="egreso_observacion" name="egreso_observacion" maxlength="300">
            </div>
        </div>
    </div>
    <?php echo ds_acciones_form(APP_URL . 'egresoList/', ['guardar' => 'Registrar egreso']); ?>
</form>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var forma = document.getElementById('egreso_forma'), caja = document.getElementById('egresoRefCaja'), ref = document.getElementById('egreso_referencia');
    function ver() { caja.hidden = forma.value === 'EFE'; ref.required = forma.value !== 'EFE'; }
    forma.addEventListener('change', ver); ver();
});
</script>
<?php endif; ?>
</div>
</div>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
