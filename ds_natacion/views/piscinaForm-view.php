<?php
/*
| Ficha de la piscina y sus tarifas.
|
| Las tarifas son los precios que usa la taquilla: ENT (entrada por un
| ingreso), MEN (uso mensual: base de los planes) e INS (inscripción). El
| cajero no escribe precios: los elige de aquí.
*/

use natacion\controllers\natacionController;

$insNatacion = new natacionController();
$id      = (int)($_GET['id'] ?? 0);
$p       = $id ? $insNatacion->piscina($id) : [];
if ($id && !$p) { header('Location: ' . APP_URL . 'piscinaList/'); exit; }

$editar  = $id ? puede_editar('piscinaList') : puede_crear('piscinaList');
$tarifas = $id ? $insNatacion->tarifas($id, '', false) : [];
$sedes   = $insNatacion->sedes((int)($p['piscina_sedeid'] ?? 0));

$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
$tituloVista = $id ? $h($p['piscina_nombre']) : 'Nueva piscina';   /* el armazón lo imprime tal cual */
$vistaActual = 'piscinaList';

require __DIR__ . '/inc/layout-top.php';
?>
<div class="row">
<div class="col-xl-5 mb-3">
<form class="FormNatacion card nt-form" method="POST" autocomplete="off">
    <input type="hidden" name="modulo_natacion" value="guardarPiscina">
    <input type="hidden" name="piscina_id" value="<?php echo $id; ?>">
    <div class="card-header"><h3 class="card-title mb-0">Datos de la piscina</h3></div>
    <div class="card-body">
        <fieldset <?php echo $editar ? '' : 'disabled'; ?>>
        <div class="mb-3">
            <label class="form-label nt-requerido" for="piscina_nombre">Nombre</label>
            <input class="form-control" id="piscina_nombre" name="piscina_nombre" maxlength="100" required value="<?php echo $h($p['piscina_nombre'] ?? ''); ?>" placeholder="Piscina semiolímpica">
        </div>
        <div class="mb-3">
            <label class="form-label nt-requerido" for="piscina_sedeid">Sede</label>
            <select class="form-select" id="piscina_sedeid" name="piscina_sedeid" required>
                <option value="">Seleccione…</option>
                <?php foreach ($sedes as $s): ?>
                    <option value="<?php echo (int)$s['sede_id']; ?>" <?php echo (int)($p['piscina_sedeid'] ?? 0) === (int)$s['sede_id'] ? 'selected' : ''; ?>><?php echo $h($s['sede_nombre']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="row g-2">
            <div class="col-sm-6 mb-3">
                <label class="form-label" for="piscina_tipo">Tipo</label>
                <input class="form-control" id="piscina_tipo" name="piscina_tipo" maxlength="60" value="<?php echo $h($p['piscina_tipo'] ?? ''); ?>" placeholder="Semiolímpica, recreativa…">
            </div>
            <div class="col-6 col-sm-3 mb-3">
                <label class="form-label" for="piscina_carriles">Carriles</label>
                <input type="number" class="form-control" id="piscina_carriles" name="piscina_carriles" min="1" max="20" inputmode="numeric" value="<?php echo $h($p['piscina_carriles'] ?? ''); ?>">
            </div>
            <div class="col-6 col-sm-3 mb-3">
                <label class="form-label" for="piscina_capacidad">Aforo</label>
                <input type="number" class="form-control" id="piscina_capacidad" name="piscina_capacidad" min="1" max="2000" inputmode="numeric" value="<?php echo $h($p['piscina_capacidad'] ?? ''); ?>">
            </div>
        </div>
        <div class="mb-3">
            <label class="form-label" for="piscina_horario_libre">Horario de nado libre</label>
            <input class="form-control" id="piscina_horario_libre" name="piscina_horario_libre" maxlength="200" value="<?php echo $h($p['piscina_horario_libre'] ?? ''); ?>" placeholder="Lun a Vie 06:00–08:00 y 18:00–21:00">
        </div>
        <div class="mb-0">
            <label class="form-label" for="piscina_estado">Estado</label>
            <select class="form-select" id="piscina_estado" name="piscina_estado">
                <option value="A">Activa</option>
                <option value="I" <?php echo ($p['piscina_estado'] ?? 'A') === 'I' ? 'selected' : ''; ?>>Inactiva</option>
            </select>
        </div>
        </fieldset>
    </div>
    <?php echo ds_acciones_form(APP_URL . 'piscinaList/', ['soloLectura' => !$editar]); ?>
</form>
</div>

<div class="col-xl-7 mb-3">
<div class="card">
    <div class="card-header"><h3 class="card-title mb-0">Tarifas</h3></div>
    <div class="card-body">
        <?php if (!$id): ?>
            <p class="nt-aviso mb-0">Guarde primero la piscina para registrar sus tarifas.</p>
        <?php else: ?>
            <p class="nt-aviso">
                <strong>Entrada</strong>: lo que paga quien viene un día. <strong>Uso mensual</strong>: el plan de nado libre por mes.
                <strong>Inscripción</strong>: el cobro único al ingresar. La mensualidad de cada curso se fija en el curso.
            </p>
            <?php if ($tarifas): ?>
            <div class="table-responsive mb-3">
                <table class="table nt-tabla mb-0">
                    <thead><tr><th>Tipo</th><th>Nombre</th><th class="text-end">Valor</th><th>Estado</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($tarifas as $t): ?>
                        <tr class="<?php echo $t['tarifa_estado'] === 'A' ? '' : 'is-inactivo'; ?>">
                            <td data-label="Tipo"><?php echo $h(NATACION_TIPOS_TARIFA[$t['tarifa_tipo']] ?? $t['tarifa_tipo']); ?></td>
                            <td class="nt-principal"><strong><?php echo $h($t['tarifa_nombre']); ?></strong></td>
                            <td data-label="Valor" class="nt-num"><?php echo natacionController::dinero2($t['tarifa_valor']); ?></td>
                            <td data-label="Estado"><span class="badge text-bg-<?php echo $t['tarifa_estado'] === 'A' ? 'success' : 'secondary'; ?>"><?php echo $t['tarifa_estado'] === 'A' ? 'Activa' : 'Inactiva'; ?></span></td>
                            <td class="nt-acciones">
                                <?php if (puede_editar('piscinaList')): ?>
                                <button type="button" class="btn btn-sm btn-outline-secondary" title="Editar tarifa"
                                        data-tarifa='<?php echo $h(json_encode(['id' => (int)$t['tarifa_id'], 'tipo' => $t['tarifa_tipo'], 'nombre' => $t['tarifa_nombre'], 'valor' => $t['tarifa_valor'], 'orden' => (int)$t['tarifa_orden'], 'estado' => $t['tarifa_estado']], JSON_UNESCAPED_UNICODE)); ?>'>
                                    <i class="fas fa-pen"></i></button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <p class="text-muted">Esta piscina aún no tiene tarifas: sin ellas la taquilla no puede vender entradas.</p>
            <?php endif; ?>

            <?php if (puede_editar('piscinaList')): ?>
            <form class="FormNatacion border rounded p-3 nt-form" method="POST" id="ntTarifaForm" autocomplete="off">
                <input type="hidden" name="modulo_natacion" value="guardarTarifa">
                <input type="hidden" name="tarifa_piscinaid" value="<?php echo $id; ?>">
                <input type="hidden" name="tarifa_id" value="0">
                <div class="nt-seccion" id="ntTarifaTitulo">Agregar tarifa</div>
                <div class="row g-2">
                    <div class="col-sm-4">
                        <label class="form-label nt-requerido" for="tarifa_tipo">Tipo</label>
                        <select class="form-select" id="tarifa_tipo" name="tarifa_tipo" required>
                            <?php foreach (NATACION_TIPOS_TARIFA as $k => $v): ?><option value="<?php echo $k; ?>"><?php echo $h($v); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label nt-requerido" for="tarifa_nombre">Nombre</label>
                        <input class="form-control" id="tarifa_nombre" name="tarifa_nombre" maxlength="80" required placeholder="Adulto, Niño…">
                    </div>
                    <div class="col-6 col-sm-2">
                        <label class="form-label nt-requerido" for="tarifa_valor">Valor $</label>
                        <input class="form-control" id="tarifa_valor" name="tarifa_valor" inputmode="decimal" required pattern="\d+([.,]\d{1,2})?" placeholder="0.00">
                    </div>
                    <div class="col-6 col-sm-2">
                        <label class="form-label" for="tarifa_estado">Estado</label>
                        <select class="form-select" id="tarifa_estado" name="tarifa_estado"><option value="A">Activa</option><option value="I">Inactiva</option></select>
                    </div>
                    <input type="hidden" name="tarifa_orden" value="0">
                </div>
                <div class="d-flex justify-content-end gap-2 mt-3">
                    <button type="button" class="btn btn-secondary" id="ntTarifaCancelar" hidden><i class="fas fa-times me-1"></i> Cancelar</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> Guardar tarifa</button>
                </div>
            </form>
            <script>
            document.addEventListener('DOMContentLoaded', function () {
                var f = document.getElementById('ntTarifaForm');
                var cancelar = document.getElementById('ntTarifaCancelar');
                function limpiar() { f.reset(); f.tarifa_id.value = '0'; document.getElementById('ntTarifaTitulo').textContent = 'Agregar tarifa'; cancelar.hidden = true; }
                document.querySelectorAll('[data-tarifa]').forEach(function (b) {
                    b.addEventListener('click', function () {
                        var t = JSON.parse(b.getAttribute('data-tarifa'));
                        f.tarifa_id.value = t.id; f.tarifa_tipo.value = t.tipo; f.tarifa_nombre.value = t.nombre;
                        f.tarifa_valor.value = Number(t.valor).toFixed(2); f.tarifa_estado.value = t.estado; f.tarifa_orden.value = t.orden;
                        document.getElementById('ntTarifaTitulo').textContent = 'Editar tarifa';
                        cancelar.hidden = false; f.scrollIntoView({ behavior: 'smooth' }); f.tarifa_nombre.focus();
                    });
                });
                cancelar.addEventListener('click', limpiar);
            });
            </script>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
</div>
</div>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
