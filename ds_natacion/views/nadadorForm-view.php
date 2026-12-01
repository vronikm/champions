<?php
/*
| Ficha (alta y edición) del nadador.
|
| Un menor de edad necesita representante: el bloque se vuelve
| obligatorio al poner la fecha de nacimiento (y el servidor lo exige). Al
| escribir la cédula del representante se busca en Natación y, si el rol
| tiene acceso, en Fútbol, para no volver a escribir a una familia que ya
| está en la escuela.
|
| LOPDP: la condición médica es un dato sensible. Se pide sólo lo que el
| instructor necesita saber en el agua, y se explica para qué.
*/

use natacion\controllers\natacionController;

$insNatacion = new natacionController();
$id = (int)($_GET['id'] ?? 0);
$n  = $id ? $insNatacion->nadador($id) : [];
if ($id && !$n) { header('Location: ' . APP_URL . 'nadadorList/'); exit; }

$editar   = $id ? puede_editar('nadadorList') : puede_crear('nadadorList');
$piscinas = $insNatacion->piscinas(true);
if ($id && !in_array((int)$n['nadador_piscinaid'], array_map('intval', array_column($piscinas, 'piscina_id')), true)) {
    $piscinas[] = ['piscina_id' => $n['nadador_piscinaid'], 'piscina_nombre' => $n['piscina_nombre'] . ' (inactiva)'];
}
$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
$v = static fn (string $k, $omision = '') => $h($n[$k] ?? $omision);
$tituloVista = $id ? 'Editar · ' . $h($n['nombre']) : 'Nuevo nadador';
$vistaActual = 'nadadorList';

require __DIR__ . '/inc/layout-top.php';
?>
<div class="row justify-content-center">
<div class="col-xl-10">
<form class="FormNatacion card nt-form" method="POST" autocomplete="off">
    <input type="hidden" name="modulo_natacion" value="guardarNadador">
    <input type="hidden" name="nadador_id" value="<?php echo $id; ?>">
    <div class="card-body">
    <fieldset <?php echo $editar ? '' : 'disabled'; ?>>

        <div class="nt-seccion">Datos del nadador</div>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label nt-requerido" for="nadador_piscinaid">Piscina</label>
                <select class="form-select" id="nadador_piscinaid" name="nadador_piscinaid" required>
                    <?php if (count($piscinas) !== 1): ?><option value="">Seleccione…</option><?php endif; ?>
                    <?php foreach ($piscinas as $p): ?>
                        <option value="<?php echo (int)$p['piscina_id']; ?>" <?php echo (int)($n['nadador_piscinaid'] ?? 0) === (int)$p['piscina_id'] ? 'selected' : ''; ?>><?php echo $h($p['piscina_nombre']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-5 col-md-3">
                <label class="form-label" for="nadador_tipoidentificacion">Tipo</label>
                <select class="form-select" id="nadador_tipoidentificacion" name="nadador_tipoidentificacion">
                    <option value="CED">Cédula</option>
                    <option value="PAS" <?php echo ($n['nadador_tipoidentificacion'] ?? '') === 'PAS' ? 'selected' : ''; ?>>Pasaporte</option>
                </select>
            </div>
            <div class="col-7 col-md-5">
                <label class="form-label nt-requerido" for="nadador_identificacion">Identificación</label>
                <input class="form-control" id="nadador_identificacion" name="nadador_identificacion" maxlength="20" required inputmode="numeric" value="<?php echo $v('nadador_identificacion'); ?>">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label nt-requerido" for="nadador_primernombre">Primer nombre</label>
                <input class="form-control" id="nadador_primernombre" name="nadador_primernombre" maxlength="50" required value="<?php echo $v('nadador_primernombre'); ?>">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label" for="nadador_segundonombre">Segundo nombre</label>
                <input class="form-control" id="nadador_segundonombre" name="nadador_segundonombre" maxlength="50" value="<?php echo $v('nadador_segundonombre'); ?>">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label nt-requerido" for="nadador_apellidopaterno">Primer apellido</label>
                <input class="form-control" id="nadador_apellidopaterno" name="nadador_apellidopaterno" maxlength="50" required value="<?php echo $v('nadador_apellidopaterno'); ?>">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label" for="nadador_apellidomaterno">Segundo apellido</label>
                <input class="form-control" id="nadador_apellidomaterno" name="nadador_apellidomaterno" maxlength="50" value="<?php echo $v('nadador_apellidomaterno'); ?>">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label nt-requerido" for="nadador_fechanacimiento">Nacimiento</label>
                <input type="date" class="form-control" id="nadador_fechanacimiento" name="nadador_fechanacimiento" required max="<?php echo date('Y-m-d'); ?>" value="<?php echo $v('nadador_fechanacimiento'); ?>">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label" for="nadador_genero">Género</label>
                <select class="form-select" id="nadador_genero" name="nadador_genero">
                    <option value="">—</option>
                    <option value="M" <?php echo ($n['nadador_genero'] ?? '') === 'M' ? 'selected' : ''; ?>>Masculino</option>
                    <option value="F" <?php echo ($n['nadador_genero'] ?? '') === 'F' ? 'selected' : ''; ?>>Femenino</option>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label" for="nadador_nivel">Nivel</label>
                <select class="form-select" id="nadador_nivel" name="nadador_nivel">
                    <?php foreach (NATACION_NIVELES as $k => $t): ?>
                        <option value="<?php echo $k; ?>" <?php echo ($n['nadador_nivel'] ?? 'INI') === $k ? 'selected' : ''; ?>><?php echo $h($t); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label" for="nadador_estado">Estado</label>
                <select class="form-select" id="nadador_estado" name="nadador_estado">
                    <option value="A">Activo</option>
                    <option value="I" <?php echo ($n['nadador_estado'] ?? 'A') === 'I' ? 'selected' : ''; ?>>Inactivo</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="nadador_celular">Celular</label>
                <input type="tel" class="form-control" id="nadador_celular" name="nadador_celular" maxlength="20" inputmode="tel" value="<?php echo $v('nadador_celular'); ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="nadador_correo">Correo</label>
                <input type="email" class="form-control" id="nadador_correo" name="nadador_correo" maxlength="120" value="<?php echo $v('nadador_correo'); ?>">
            </div>
            <div class="col-md-5">
                <label class="form-label" for="nadador_direccion">Dirección</label>
                <input class="form-control" id="nadador_direccion" name="nadador_direccion" maxlength="200" value="<?php echo $v('nadador_direccion'); ?>">
            </div>
        </div>

        <div class="nt-seccion">Representante</div>
        <div id="ntRepresentante" data-mayoria="<?php echo NATACION_MAYORIA_EDAD; ?>">
            <p class="nt-aviso" id="ntRepAviso">Indique la fecha de nacimiento.</p>
            <div class="row g-3">
                <div class="col-5 col-md-2">
                    <label class="form-label" for="rep_tipoidentificacion">Tipo</label>
                    <select class="form-select" id="rep_tipoidentificacion" name="rep_tipoidentificacion">
                        <option value="CED">Cédula</option>
                        <option value="PAS" <?php echo ($n['representante_tipoidentificacion'] ?? '') === 'PAS' ? 'selected' : ''; ?>>Pasaporte</option>
                    </select>
                </div>
                <div class="col-7 col-md-3">
                    <label class="form-label nt-rep-etiqueta" for="rep_identificacion">Identificación</label>
                    <input class="form-control" id="rep_identificacion" name="rep_identificacion" maxlength="20" inputmode="numeric" data-rep-obligatorio value="<?php echo $v('representante_identificacion'); ?>">
                    <small class="form-text" id="ntRepBusqueda" aria-live="polite"></small>
                </div>
                <div class="col-md-3">
                    <label class="form-label nt-rep-etiqueta" for="rep_nombres">Nombres</label>
                    <input class="form-control" id="rep_nombres" name="rep_nombres" maxlength="100" data-rep-obligatorio value="<?php echo $v('representante_nombres'); ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label nt-rep-etiqueta" for="rep_apellidos">Apellidos</label>
                    <input class="form-control" id="rep_apellidos" name="rep_apellidos" maxlength="100" data-rep-obligatorio value="<?php echo $v('representante_apellidos'); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="rep_parentesco">Parentesco</label>
                    <input class="form-control" id="rep_parentesco" name="rep_parentesco" maxlength="40" list="ntParentescos" value="<?php echo $v('representante_parentesco'); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label nt-rep-etiqueta" for="rep_celular">Celular</label>
                    <input type="tel" class="form-control" id="rep_celular" name="rep_celular" maxlength="20" inputmode="tel" data-rep-obligatorio value="<?php echo $v('representante_celular'); ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="rep_correo">Correo</label>
                    <input type="email" class="form-control" id="rep_correo" name="rep_correo" maxlength="120" value="<?php echo $v('representante_correo'); ?>">
                </div>
                <div class="col-12">
                    <label class="form-label" for="rep_direccion">Dirección</label>
                    <input class="form-control" id="rep_direccion" name="rep_direccion" maxlength="200" value="<?php echo $v('representante_direccion'); ?>">
                </div>
            </div>
            <datalist id="ntParentescos"><option value="Padre"><option value="Madre"><option value="Abuelo/a"><option value="Tío/a"><option value="Hermano/a"><option value="Tutor legal"></datalist>
        </div>

        <div class="nt-seccion">Salud y emergencia</div>
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label" for="nadador_condicion_medica">Condición médica que el instructor debe conocer</label>
                <textarea class="form-control" id="nadador_condicion_medica" name="nadador_condicion_medica" maxlength="500" rows="2"
                          placeholder="Asma, epilepsia, alergias, otitis frecuente… Déjelo vacío si no hay nada que advertir."><?php echo $v('nadador_condicion_medica'); ?></textarea>
                <small class="form-text">Dato sensible (LOPDP): sólo se usa para la seguridad del nadador en el agua y lo ve el personal del módulo.</small>
            </div>
            <div class="col-md-5">
                <label class="form-label" for="nadador_emergencia_nombre">Contacto de emergencia</label>
                <input class="form-control" id="nadador_emergencia_nombre" name="nadador_emergencia_nombre" maxlength="100" value="<?php echo $v('nadador_emergencia_nombre'); ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="nadador_emergencia_telefono">Teléfono de emergencia</label>
                <input type="tel" class="form-control" id="nadador_emergencia_telefono" name="nadador_emergencia_telefono" maxlength="20" inputmode="tel" value="<?php echo $v('nadador_emergencia_telefono'); ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="nadador_emergencia_parentesco">Parentesco</label>
                <input class="form-control" id="nadador_emergencia_parentesco" name="nadador_emergencia_parentesco" maxlength="40" list="ntParentescos" value="<?php echo $v('nadador_emergencia_parentesco'); ?>">
            </div>
        </div>
    </fieldset>
    </div>
    <?php echo ds_acciones_form($id ? APP_URL . 'nadadorFicha/?id=' . $id : APP_URL . 'nadadorList/', ['soloLectura' => !$editar]); ?>
</form>
</div>
</div>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
