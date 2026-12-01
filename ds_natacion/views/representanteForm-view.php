<?php
/* Ficha del representante y los nadadores a su cargo. */

use natacion\controllers\natacionController;

$insNatacion = new natacionController();
$id = (int)($_GET['id'] ?? 0);
$r  = $id ? $insNatacion->representante($id) : [];
if ($id && !$r) { header('Location: ' . APP_URL . 'representanteList/'); exit; }

$editar    = $id ? puede_editar('representanteList') : puede_crear('representanteList');
$nadadores = $id ? $insNatacion->nadadoresDeRepresentante($id) : [];
$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
$tituloVista = $id ? $h($r['representante_nombres'] . ' ' . $r['representante_apellidos']) : 'Nuevo representante';
$vistaActual = 'representanteList';

require __DIR__ . '/inc/layout-top.php';
?>
<div class="row">
<div class="col-lg-8 mb-3">
<form class="FormNatacion card nt-form" method="POST" autocomplete="off">
    <input type="hidden" name="modulo_natacion" value="guardarRepresentante">
    <input type="hidden" name="representante_id" value="<?php echo $id; ?>">
    <div class="card-body">
        <fieldset <?php echo $editar ? '' : 'disabled'; ?>>
        <div class="row g-3">
            <div class="col-5 col-md-3">
                <label class="form-label" for="representante_tipoidentificacion">Tipo</label>
                <select class="form-select" id="representante_tipoidentificacion" name="representante_tipoidentificacion">
                    <option value="CED">Cédula</option>
                    <option value="PAS" <?php echo ($r['representante_tipoidentificacion'] ?? '') === 'PAS' ? 'selected' : ''; ?>>Pasaporte</option>
                </select>
            </div>
            <div class="col-7 col-md-4">
                <label class="form-label nt-requerido" for="representante_identificacion">Identificación</label>
                <input class="form-control" id="representante_identificacion" name="representante_identificacion" maxlength="20" required inputmode="numeric" value="<?php echo $h($r['representante_identificacion'] ?? ''); ?>">
            </div>
            <div class="col-md-5">
                <label class="form-label" for="representante_parentesco">Parentesco</label>
                <input class="form-control" id="representante_parentesco" name="representante_parentesco" maxlength="40" list="ntParentescos" value="<?php echo $h($r['representante_parentesco'] ?? ''); ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label nt-requerido" for="representante_nombres">Nombres</label>
                <input class="form-control" id="representante_nombres" name="representante_nombres" maxlength="100" required value="<?php echo $h($r['representante_nombres'] ?? ''); ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label nt-requerido" for="representante_apellidos">Apellidos</label>
                <input class="form-control" id="representante_apellidos" name="representante_apellidos" maxlength="100" required value="<?php echo $h($r['representante_apellidos'] ?? ''); ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label nt-requerido" for="representante_celular">Celular</label>
                <input type="tel" class="form-control" id="representante_celular" name="representante_celular" maxlength="20" required inputmode="tel" value="<?php echo $h($r['representante_celular'] ?? ''); ?>">
            </div>
            <div class="col-md-8">
                <label class="form-label" for="representante_correo">Correo</label>
                <input type="email" class="form-control" id="representante_correo" name="representante_correo" maxlength="120" value="<?php echo $h($r['representante_correo'] ?? ''); ?>">
            </div>
            <div class="col-md-9">
                <label class="form-label" for="representante_direccion">Dirección</label>
                <input class="form-control" id="representante_direccion" name="representante_direccion" maxlength="200" value="<?php echo $h($r['representante_direccion'] ?? ''); ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="representante_estado">Estado</label>
                <select class="form-select" id="representante_estado" name="representante_estado">
                    <option value="A">Activo</option>
                    <option value="I" <?php echo ($r['representante_estado'] ?? 'A') === 'I' ? 'selected' : ''; ?>>Inactivo</option>
                </select>
            </div>
        </div>
        <datalist id="ntParentescos"><option value="Padre"><option value="Madre"><option value="Abuelo/a"><option value="Tío/a"><option value="Hermano/a"><option value="Tutor legal"></datalist>
        </fieldset>
    </div>
    <?php echo ds_acciones_form(APP_URL . 'representanteList/', ['soloLectura' => !$editar]); ?>
</form>
</div>
<?php if ($id): ?>
<div class="col-lg-4 mb-3">
    <div class="card">
        <div class="card-header"><h3 class="card-title mb-0">Nadadores a su cargo</h3></div>
        <ul class="list-group list-group-flush">
            <?php if (!$nadadores): ?><li class="list-group-item text-muted">Ninguno.</li><?php endif; ?>
            <?php foreach ($nadadores as $n): ?>
                <li class="list-group-item d-flex justify-content-between align-items-center">
                    <span><a href="<?php echo APP_URL; ?>nadadorFicha/?id=<?php echo (int)$n['nadador_id']; ?>"><?php echo $h($n['nombre']); ?></a>
                        <span class="nt-sub"><?php echo $h($n['piscina_nombre']); ?> · <?php echo (int)natacionController::edad($n['nadador_fechanacimiento']); ?> años</span></span>
                    <?php if ($n['nadador_estado'] !== 'A'): ?><span class="badge text-bg-secondary">Inactivo</span><?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
<?php endif; ?>
</div>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
