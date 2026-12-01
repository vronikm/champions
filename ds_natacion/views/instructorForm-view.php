<?php
/* Ficha del instructor. Los honorarios mensuales quedan como dato de
   referencia: el cálculo de honorarios llegará con la asistencia. */

use natacion\controllers\natacionController;

$insNatacion = new natacionController();
$id = (int)($_GET['id'] ?? 0);
$i  = $id ? $insNatacion->instructor($id) : [];
if ($id && !$i) { header('Location: ' . APP_URL . 'instructorList/'); exit; }

$editar = $id ? puede_editar('instructorList') : puede_crear('instructorList');
$sedes  = $insNatacion->sedes((int)($i['instructor_sedeid'] ?? 0));
$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
$tituloVista = $id ? $h($i['instructor_nombre']) : 'Nuevo instructor';
$vistaActual = 'instructorList';

require __DIR__ . '/inc/layout-top.php';
?>
<div class="row justify-content-center">
<div class="<?php echo ds_ancho_form(); ?>">
<form class="FormNatacion card nt-form" method="POST" autocomplete="off">
    <input type="hidden" name="modulo_natacion" value="guardarInstructor">
    <input type="hidden" name="instructor_id" value="<?php echo $id; ?>">
    <div class="card-body">
        <fieldset <?php echo $editar ? '' : 'disabled'; ?>>
        <div class="row g-3">
            <div class="col-md-8">
                <label class="form-label nt-requerido" for="instructor_nombre">Nombres y apellidos</label>
                <input class="form-control" id="instructor_nombre" name="instructor_nombre" maxlength="150" required value="<?php echo $h($i['instructor_nombre'] ?? ''); ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label nt-requerido" for="instructor_identificacion">Cédula o pasaporte</label>
                <input class="form-control" id="instructor_identificacion" name="instructor_identificacion" maxlength="20" required value="<?php echo $h($i['instructor_identificacion'] ?? ''); ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label nt-requerido" for="instructor_sedeid">Sede</label>
                <select class="form-select" id="instructor_sedeid" name="instructor_sedeid" required>
                    <option value="">Seleccione…</option>
                    <?php foreach ($sedes as $s): ?>
                        <option value="<?php echo (int)$s['sede_id']; ?>" <?php echo (int)($i['instructor_sedeid'] ?? 0) === (int)$s['sede_id'] ? 'selected' : ''; ?>><?php echo $h($s['sede_nombre']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="instructor_celular">Celular</label>
                <input type="tel" class="form-control" id="instructor_celular" name="instructor_celular" maxlength="20" inputmode="tel" value="<?php echo $h($i['instructor_celular'] ?? ''); ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="instructor_correo">Correo</label>
                <input type="email" class="form-control" id="instructor_correo" name="instructor_correo" maxlength="120" value="<?php echo $h($i['instructor_correo'] ?? ''); ?>">
            </div>
            <div class="col-md-5">
                <label class="form-label" for="instructor_especialidad">Especialidad</label>
                <input class="form-control" id="instructor_especialidad" name="instructor_especialidad" maxlength="100" value="<?php echo $h($i['instructor_especialidad'] ?? ''); ?>" placeholder="Bebés, adultos, competición…">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label" for="instructor_honorarios">Honorarios / mes $</label>
                <input class="form-control" id="instructor_honorarios" name="instructor_honorarios" inputmode="decimal" pattern="\d+([.,]\d{1,2})?" value="<?php echo $h(isset($i['instructor_honorarios']) ? number_format((float)$i['instructor_honorarios'], 2, '.', '') : '0.00'); ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label" for="instructor_fechaingreso">Ingreso</label>
                <input type="date" class="form-control" id="instructor_fechaingreso" name="instructor_fechaingreso" value="<?php echo $h($i['instructor_fechaingreso'] ?? ''); ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="instructor_estado">Estado</label>
                <select class="form-select" id="instructor_estado" name="instructor_estado">
                    <option value="A">Activo</option>
                    <option value="I" <?php echo ($i['instructor_estado'] ?? 'A') === 'I' ? 'selected' : ''; ?>>Inactivo</option>
                </select>
            </div>
        </div>
        </fieldset>
    </div>
    <?php echo ds_acciones_form(APP_URL . 'instructorList/', ['soloLectura' => !$editar]); ?>
</form>
</div>
</div>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
