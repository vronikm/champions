<?php
/*
| Alta y edición de un curso con su horario semanal.
| El servidor no deja guardar cruces: el mismo instructor a la misma hora,
| ni el mismo carril de la piscina ocupado por otro curso.
*/

use natacion\controllers\natacionController;

$insNatacion = new natacionController();
$id = (int)($_GET['id'] ?? 0);
$c  = $id ? $insNatacion->curso($id) : [];
if ($id && !$c) { header('Location: ' . APP_URL . 'cursoList/'); exit; }

$editar       = $id ? puede_editar('cursoList') : puede_crear('cursoList');
$piscinas     = $insNatacion->piscinas(true);
$instructores = $insNatacion->instructores(true);
$horarios     = $id ? $insNatacion->horariosCurso($id) : [];
if (!$horarios) $horarios = [['horario_dia' => 0, 'inicio' => '', 'fin' => '', 'horario_carril' => '']];

$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
$tituloVista = $id ? 'Editar · ' . $h($c['curso_nombre']) : 'Nuevo curso';
$vistaActual = 'cursoList';

$filaHorario = static function (array $f) use ($h): string {
    $dias = '<option value="">Día…</option>';
    foreach (NATACION_DIAS as $k => $d) {
        $dias .= '<option value="' . $k . '"' . ((int)$f['horario_dia'] === $k ? ' selected' : '') . '>' . $h($d) . '</option>';
    }
    return '<div class="nt-horario-fila">'
         . '<div><label class="form-label small mb-1">Día</label><select class="form-select" name="horario_dia[]">' . $dias . '</select></div>'
         . '<div><label class="form-label small mb-1">Desde</label><input type="time" class="form-control" name="horario_inicio[]" value="' . $h($f['inicio']) . '"></div>'
         . '<div><label class="form-label small mb-1">Hasta</label><input type="time" class="form-control" name="horario_fin[]" value="' . $h($f['fin']) . '"></div>'
         . '<div><label class="form-label small mb-1">Carril</label><input class="form-control" name="horario_carril[]" maxlength="20" placeholder="1-2" value="' . $h($f['horario_carril'] ?? '') . '"></div>'
         . '<div><button type="button" class="btn btn-outline-danger" data-quitar-franja title="Quitar franja" aria-label="Quitar franja"><i class="fas fa-times"></i></button></div>'
         . '</div>';
};

require __DIR__ . '/inc/layout-top.php';
?>
<div class="row justify-content-center">
<div class="col-xl-10">
<form class="FormNatacion card nt-form" method="POST" autocomplete="off">
    <input type="hidden" name="modulo_natacion" value="guardarCurso">
    <input type="hidden" name="curso_id" value="<?php echo $id; ?>">
    <div class="card-body">
    <fieldset <?php echo $editar ? '' : 'disabled'; ?>>
        <div class="nt-seccion">El curso</div>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label nt-requerido" for="curso_nombre">Nombre</label>
                <input class="form-control" id="curso_nombre" name="curso_nombre" maxlength="100" required value="<?php echo $h($c['curso_nombre'] ?? ''); ?>" placeholder="Natación infantil 6 a 9 años">
            </div>
            <div class="col-md-3">
                <label class="form-label nt-requerido" for="curso_piscinaid">Piscina</label>
                <select class="form-select" id="curso_piscinaid" name="curso_piscinaid" required>
                    <?php if (count($piscinas) !== 1): ?><option value="">Seleccione…</option><?php endif; ?>
                    <?php foreach ($piscinas as $p): ?>
                        <option value="<?php echo (int)$p['piscina_id']; ?>" <?php echo (int)($c['curso_piscinaid'] ?? 0) === (int)$p['piscina_id'] ? 'selected' : ''; ?>><?php echo $h($p['piscina_nombre']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="curso_nivel">Nivel</label>
                <select class="form-select" id="curso_nivel" name="curso_nivel">
                    <?php foreach (NATACION_NIVELES as $k => $t): ?><option value="<?php echo $k; ?>" <?php echo ($c['curso_nivel'] ?? 'INI') === $k ? 'selected' : ''; ?>><?php echo $h($t); ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="curso_instructorid">Instructor</label>
                <select class="form-select" id="curso_instructorid" name="curso_instructorid">
                    <option value="">Sin asignar</option>
                    <?php foreach ($instructores as $i): ?>
                        <option value="<?php echo (int)$i['instructor_id']; ?>" <?php echo (int)($c['curso_instructorid'] ?? 0) === (int)$i['instructor_id'] ? 'selected' : ''; ?>><?php echo $h($i['instructor_nombre']); ?></option>
                    <?php endforeach; ?>
                    <?php if (!empty($c['curso_instructorid']) && !in_array((int)$c['curso_instructorid'], array_map('intval', array_column($instructores, 'instructor_id')), true)): ?>
                        <option value="<?php echo (int)$c['curso_instructorid']; ?>" selected><?php echo $h($c['instructor_nombre']); ?> (inactivo)</option>
                    <?php endif; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label nt-requerido" for="curso_valor_mensual">Mensualidad $</label>
                <input class="form-control" id="curso_valor_mensual" name="curso_valor_mensual" inputmode="decimal" required pattern="\d+([.,]\d{1,2})?" value="<?php echo $h(isset($c['curso_valor_mensual']) ? number_format((float)$c['curso_valor_mensual'], 2, '.', '') : ''); ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label" for="curso_cupo">Cupo</label>
                <input type="number" class="form-control" id="curso_cupo" name="curso_cupo" min="0" max="500" inputmode="numeric" value="<?php echo $h($c['curso_cupo'] ?? '0'); ?>" title="0: sin límite">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label" for="curso_edad_min">Edad mín.</label>
                <input type="number" class="form-control" id="curso_edad_min" name="curso_edad_min" min="0" max="100" inputmode="numeric" value="<?php echo $h($c['curso_edad_min'] ?? ''); ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label" for="curso_edad_max">Edad máx.</label>
                <input type="number" class="form-control" id="curso_edad_max" name="curso_edad_max" min="0" max="100" inputmode="numeric" value="<?php echo $h($c['curso_edad_max'] ?? ''); ?>">
            </div>
            <div class="col-md-9">
                <label class="form-label" for="curso_descripcion">Descripción</label>
                <input class="form-control" id="curso_descripcion" name="curso_descripcion" maxlength="300" value="<?php echo $h($c['curso_descripcion'] ?? ''); ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="curso_estado">Estado</label>
                <select class="form-select" id="curso_estado" name="curso_estado">
                    <option value="A">Activo</option>
                    <option value="I" <?php echo ($c['curso_estado'] ?? 'A') === 'I' ? 'selected' : ''; ?>>Inactivo</option>
                </select>
            </div>
        </div>

        <div class="nt-seccion">Horario semanal</div>
        <div id="ntHorario">
            <?php foreach ($horarios as $f) echo $filaHorario($f); ?>
        </div>
        <template id="ntHorarioFila"><?php echo $filaHorario(['horario_dia' => 0, 'inicio' => '', 'fin' => '', 'horario_carril' => '']); ?></template>
        <button type="button" class="btn btn-outline-primary btn-sm" id="ntHorarioAgregar"><i class="fas fa-plus me-1"></i> Agregar franja</button>
        <?php if ($id && (int)$c['inscritos'] > 0): ?>
            <p class="nt-aviso mt-3 mb-0">Este curso tiene <?php echo (int)$c['inscritos']; ?> inscritos. Si cambia la mensualidad, ellos conservan el valor pactado; el nuevo se aplica a las inscripciones nuevas.</p>
        <?php endif; ?>
    </fieldset>
    </div>
    <?php echo ds_acciones_form($id ? APP_URL . 'cursoInscritos/?id=' . $id : APP_URL . 'cursoList/', ['soloLectura' => !$editar]); ?>
</form>
</div>
</div>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
