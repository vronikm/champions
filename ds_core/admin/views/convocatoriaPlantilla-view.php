<?php
/*
|--------------------------------------------------------------------------
| Core — Convocatoria
|--------------------------------------------------------------------------
| El fondo de la imagen de convocatoria y dónde cae cada texto: torneo,
| rival, fecha y hora, lugar y la lista de convocados. La imagen se genera en
| Fútbol › Torneos › Equipos › Convocatoria (migración 107).
|
| Mismo editor que la tarjeta de cumpleaños (assets/js/tarjeta-editor.js,
| con el mapa de campos en data-mapa): se arrastran las cajas sobre el fondo
| y los números se escriben solos. Todo en % del fondo.
|
| A diferencia de la tarjeta, el fondo va DETRÁS de las cajas: los textos se
| dibujan encima de la imagen, no asoman por una ventana.
*/

use admin\controllers\coreController;

$insCore = new coreController();

$plantillas = $insCore->plantillasConvocatoria();
$p          = $insCore->plantillaConvocatoria(isset($_GET['p']) ? (int) $_GET['p'] : 0);

$puedeEditar   = puede_editar('convocatoriaPlantilla');
$puedeCrear    = puede_crear('convocatoriaPlantilla');
$puedeEliminar = puede_eliminar('convocatoriaPlantilla');
$dis           = $puedeEditar ? '' : 'disabled';

$carpetaFondos = DS_HUB_PATH . 'ds_futbol/app/views/imagenes/convocatorias/';
$urlFondo = static function (string $archivo) use ($carpetaFondos): string {
    $r = $carpetaFondos . basename($archivo);
    return DS_FUTBOL_URL . 'app/views/imagenes/convocatorias/' . rawurlencode(basename($archivo))
         . (is_file($r) ? '?v=' . filemtime($r) : '');
};
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$tituloVista = 'Convocatoria';
$vistaActual = 'convocatoriaPlantilla';

require_once __DIR__ . '/inc/layout-top.php';
?>

<?php if ($p === null): ?>
    <div class="card">
        <div class="card-body">
            <p class="mb-0 text-muted">
                No hay ninguna plantilla de convocatoria. Ejecute la migración
                <code>107_convocatoria.sql</code>.
            </p>
        </div>
    </div>
<?php else: ?>

<?php
    /* Áreas del lienzo: [etiqueta, color, mapa de campos]. Las de texto no
       tienen alto propio: lo da el tamaño de letra («t»). */
    $areas = [
        'lista'  => ['Convocados', 'primary', ['x' => 'lista_x', 'y' => 'lista_y', 'w' => 'lista_ancho', 'h' => 'lista_alto']],
        'torneo' => ['Torneo',     'warning', ['x' => 'torneo_x', 'y' => 'torneo_y', 'w' => 'torneo_ancho', 'h' => null, 't' => 'torneo_tam']],
        'rival'  => ['Rival',      'danger',  ['x' => 'rival_x', 'y' => 'rival_y', 'w' => 'rival_ancho', 'h' => null, 't' => 'rival_tam']],
        'fecha'  => ['Fecha y hora', 'success', ['x' => 'fecha_x', 'y' => 'fecha_y', 'w' => 'fecha_ancho', 'h' => null, 't' => 'fecha_tam']],
        'lugar'  => ['Lugar',      'info',    ['x' => 'lugar_x', 'y' => 'lugar_y', 'w' => 'lugar_ancho', 'h' => null, 't' => 'lugar_tam']],
    ];
    $mapaJs = [];
    foreach ($areas as $k => [, , $m]) { $mapaJs[$k] = $m; }

    $vistaPrevia = DS_FUTBOL_URL . 'convocatoriaImagen/0/?muestra=1&plantilla=' . (int) $p['plantilla_id']
                 . '&v=' . rawurlencode((string) $p['plantilla_modificado']);
    $relacion = max(1, (int) $p['fondo_ancho']) . '/' . max(1, (int) $p['fondo_alto']);
?>

<!-- Las plantillas: FUERA del formulario del editor (activar y eliminar son
     envíos propios, y HTML no permite anidar formularios). -->
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h3 class="card-title mb-0">Plantillas</h3>
        <?php if ($puedeCrear): ?>
            <button class="btn btn-sm btn-outline-primary" type="button"
                    data-bs-toggle="collapse" data-bs-target="#nuevaPlantilla"
                    aria-expanded="false" aria-controls="nuevaPlantilla">
                <i class="fas fa-plus me-1"></i>Nueva plantilla
            </button>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <p class="text-muted small">
            Cada fondo es una plantilla con sus propias medidas. Sólo una se usa al generar
            convocatorias desde <strong>Fútbol › Torneos › Equipos</strong>.
        </p>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th style="width:64px;">Fondo</th>
                        <th>Plantilla</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($plantillas as $fila):
                    $esActiva = $fila['plantilla_estado'] === 'A';
                    $esVista  = (int) $fila['plantilla_id'] === (int) $p['plantilla_id'];
                    $existe   = is_file($carpetaFondos . basename((string) $fila['plantilla_archivo']));
                ?>
                    <tr<?php echo $esVista ? ' class="table-active"' : ''; ?>>
                        <td>
                            <?php if ($existe): ?>
                                <img src="<?php echo $e($urlFondo($fila['plantilla_archivo'])); ?>" alt="" loading="lazy"
                                     width="48" height="60" style="object-fit:cover; border-radius:4px;">
                            <?php else: ?>
                                <span class="text-warning" title="Todavía no tiene imagen de fondo">
                                    <i class="fas fa-image"></i>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php echo $e($fila['plantilla_nombre']); ?>
                            <?php if ($esActiva): ?><span class="badge text-bg-success ms-1">En uso</span><?php endif; ?>
                            <?php if (!$existe): ?><span class="badge text-bg-warning ms-1">Sin fondo</span><?php endif; ?>
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                <a class="btn btn-sm btn-outline-secondary" href="?p=<?php echo (int) $fila['plantilla_id']; ?>">
                                    <i class="fas fa-sliders me-1"></i>Ajustar
                                </a>
                                <?php if (!$esActiva && $puedeEditar && $existe): ?>
                                    <form class="FormularioAjax d-inline" method="POST" action="<?php echo APP_URL; ?>ajax/coreAjax.php">
                                        <input type="hidden" name="modulo_core" value="activarPlantillaConvocatoria">
                                        <input type="hidden" name="plantilla_id" value="<?php echo (int) $fila['plantilla_id']; ?>">
                                        <?php echo csrf_campo(); ?>
                                        <button type="submit" class="btn btn-sm btn-outline-success">
                                            <i class="fas fa-check me-1"></i>Usar esta
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <?php if (!$esActiva && $puedeEliminar && count($plantillas) > 1): ?>
                                    <form class="FormularioAjax d-inline" method="POST" action="<?php echo APP_URL; ?>ajax/coreAjax.php"
                                          data-confirmar="Se eliminará la plantilla «<?php echo $e($fila['plantilla_nombre']); ?>» y su imagen de fondo. No se puede deshacer.">
                                        <input type="hidden" name="modulo_core" value="eliminarPlantillaConvocatoria">
                                        <input type="hidden" name="plantilla_id" value="<?php echo (int) $fila['plantilla_id']; ?>">
                                        <?php echo csrf_campo(); ?>
                                        <?php echo ds_boton_eliminar('la plantilla ' . $fila['plantilla_nombre']); ?>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($puedeCrear): ?>
            <div class="collapse mt-3" id="nuevaPlantilla">
                <form class="FormularioAjax border rounded p-3" method="POST" action="<?php echo APP_URL; ?>ajax/coreAjax.php"
                      enctype="multipart/form-data" autocomplete="off">
                    <input type="hidden" name="modulo_core" value="nuevaPlantillaConvocatoria">
                    <input type="hidden" name="copiar_de" value="<?php echo (int) $p['plantilla_id']; ?>">
                    <?php echo csrf_campo(); ?>
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-md-4">
                            <label for="nueva_nombre" class="form-label small mb-1">Nombre</label>
                            <input type="text" class="form-control form-control-sm" id="nueva_nombre"
                                   name="plantilla_nombre" maxlength="80" required placeholder="Convocatoria 2027">
                        </div>
                        <div class="col-12 col-md-5">
                            <label for="nueva_fondo" class="form-label small mb-1">Fondo (PNG o JPG)</label>
                            <input type="file" class="form-control form-control-sm" id="nueva_fondo"
                                   name="plantilla_fondo" accept="image/png,image/jpeg" required>
                        </div>
                        <div class="col-12 col-md-3 d-grid">
                            <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-plus me-1"></i>Crear</button>
                        </div>
                    </div>
                    <div class="form-text mt-2">
                        Copia las medidas de «<?php echo $e($p['plantilla_nombre']); ?>» y entra
                        <strong>sin usar</strong>: se ajusta primero y se activa después.
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>

<form class="FormularioAjax" method="POST" action="<?php echo APP_URL; ?>ajax/coreAjax.php"
      enctype="multipart/form-data" autocomplete="off">
    <input type="hidden" name="modulo_core" value="guardarPlantillaConvocatoria">
    <input type="hidden" name="plantilla_id" value="<?php echo (int) $p['plantilla_id']; ?>">
    <?php echo csrf_campo(); ?>

    <div class="row">
        <!-- ==================== El editor ==================== -->
        <div class="col-12 col-xl-6">
            <div class="card mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h3 class="card-title mb-0">Dónde va cada cosa</h3>
                    <span class="text-muted small"><?php echo (int) $p['fondo_ancho']; ?> × <?php echo (int) $p['fondo_alto']; ?> px</span>
                </div>
                <div class="card-body">
                    <?php if (!$p['fondo_existe']): ?>
                        <div class="callout mb-3" style="border-left-color:var(--bs-warning);">
                            Esta plantilla todavía no tiene imagen de fondo: se genera sobre un verde liso.
                            Súbala en <strong>Cambiar el fondo</strong> y guarde.
                        </div>
                    <?php endif; ?>
                    <p class="text-muted small">
                        Arrastre cada caja para moverla, o su tirador para cambiar el ancho (y el alto en la
                        lista). La altura de los textos sigue al <strong>tamaño de letra</strong>.
                    </p>

                    <div id="lienzo" data-mapa="<?php echo $e(json_encode($mapaJs)); ?>" data-entrada="plantilla_fondo"
                         style="position:relative; width:100%; aspect-ratio:<?php echo $relacion; ?>;
                                background:#0B3D20; overflow:hidden; user-select:none; border-radius:8px;">
                        <img id="marcoImg" alt="Fondo de la convocatoria"
                             src="<?php echo $p['fondo_existe'] ? $e($urlFondo($p['plantilla_archivo'])) : 'data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw=='; ?>"
                             style="position:absolute; inset:0; width:100%; height:100%; pointer-events:none; z-index:1;">

                        <?php foreach ($areas as $clave => [$etq, $tono, $m]): ?>
                            <div class="caja-area" data-area="<?php echo $clave; ?>"
                                 style="position:absolute; box-sizing:border-box; border:2px solid var(--bs-<?php echo $tono; ?>);
                                        background:rgb(from var(--bs-<?php echo $tono; ?>) r g b / .22); cursor:move; z-index:2;
                                        left:<?php echo (float) $p[$m['x']]; ?>%; top:<?php echo (float) $p[$m['y']]; ?>%;
                                        width:<?php echo (float) $p[$m['w']]; ?>%;
                                        height:<?php echo $m['h'] ? (float) $p[$m['h']] . '%' : '4%'; ?>;">
                                <span class="badge text-bg-<?php echo $tono; ?>" style="position:absolute; top:-1px; left:-1px; font-size:.65rem;">
                                    <?php echo $etq; ?>
                                </span>
                                <?php if ($m['h']): ?>
                                    <span class="tirador" style="position:absolute; right:-6px; bottom:-6px; width:14px; height:14px;
                                          background:var(--bs-<?php echo $tono; ?>); border-radius:3px; cursor:nwse-resize;"></span>
                                <?php else: ?>
                                    <span class="tirador tirador-ancho" style="position:absolute; right:-6px; top:50%; transform:translateY(-50%);
                                          width:12px; height:18px; background:var(--bs-<?php echo $tono; ?>); border-radius:3px; cursor:ew-resize;"></span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h3 class="card-title mb-0">Vista previa</h3>
                    <a href="<?php echo $e($vistaPrevia); ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-up-right-from-square me-1"></i>Abrir
                    </a>
                </div>
                <div class="card-body">
                    <img src="<?php echo $e($vistaPrevia); ?>" alt="Vista previa con datos de ejemplo" loading="lazy"
                         style="width:100%; height:auto; border-radius:8px; background:var(--bs-tertiary-bg);">
                    <p class="text-muted small mt-2 mb-0">
                        Con datos de ejemplo (ningún alumno real) y lo <strong>guardado</strong>: guarde para ver los cambios.
                        El pie es el de <strong>Core › Organización</strong>, el mismo de los recibos.
                    </p>
                </div>
            </div>
        </div>

        <!-- ==================== Los números ==================== -->
        <div class="col-12 col-xl-6">
            <div class="card">
                <div class="card-header"><h3 class="card-title mb-0">Ajuste fino</h3></div>
                <div class="card-body">
                    <div class="mb-3">
                        <label for="plantilla_nombre" class="form-label">Nombre de la plantilla</label>
                        <input type="text" class="form-control" id="plantilla_nombre" name="plantilla_nombre"
                               value="<?php echo $e($p['plantilla_nombre']); ?>" maxlength="80" required <?php echo $dis; ?>>
                    </div>
                    <div class="mb-3">
                        <label for="plantilla_fondo" class="form-label">Cambiar el fondo</label>
                        <input type="file" class="form-control" id="plantilla_fondo" name="plantilla_fondo"
                               accept="image/png,image/jpeg" <?php echo $dis; ?>>
                        <div class="form-text">
                            La imagen completa del cartel, con el espacio libre donde irán los textos.
                            PNG o JPG de hasta 8 MB; se guarda optimizada a 2160 px de ancho como máximo.
                            Lo ideal: 1080 × 1350 (vertical de redes) o 1080 × 1920 (estado de WhatsApp).
                        </div>
                    </div>

                    <div class="form-check form-switch mb-3">
                        <input type="hidden" name="mayusculas" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="mayusculas" name="mayusculas" value="1"
                               <?php echo $p['mayusculas'] === 'S' ? 'checked' : ''; ?> <?php echo $dis; ?>>
                        <label class="form-check-label" for="mayusculas">Todo en MAYÚSCULAS</label>
                    </div>

                    <hr>

                    <?php
                    /* Un campo de porcentaje, sincronizado con su caja del lienzo. */
                    $pct = static function (string $campo, string $etq, string $area, float $min = 0, float $max = 100) use ($p, $dis): void { ?>
                        <div class="col-6 col-sm-3">
                            <label for="<?php echo $campo; ?>" class="form-label small mb-1"><?php echo $etq; ?></label>
                            <div class="input-group input-group-sm">
                                <input type="number" step="0.001" min="<?php echo $min; ?>" max="<?php echo $max; ?>"
                                       class="form-control text-end campo-area" id="<?php echo $campo; ?>" name="<?php echo $campo; ?>"
                                       data-area="<?php echo $area; ?>" value="<?php echo (float) $p[$campo]; ?>" <?php echo $dis; ?>>
                                <span class="input-group-text">%</span>
                            </div>
                        </div>
                    <?php };
                    $color = static function (string $campo, string $etq = 'Color') use ($p, $dis): void { ?>
                        <div class="col-6 col-sm-3">
                            <label for="<?php echo $campo; ?>" class="form-label small mb-1"><?php echo $etq; ?></label>
                            <input type="color" class="form-control form-control-sm form-control-color w-100"
                                   id="<?php echo $campo; ?>" name="<?php echo $campo; ?>"
                                   value="<?php echo htmlspecialchars((string) $p[$campo], ENT_QUOTES, 'UTF-8'); ?>" <?php echo $dis; ?>>
                        </div>
                    <?php };
                    ?>

                    <h6 class="fw-bold mt-2"><span class="badge text-bg-primary me-1">&nbsp;</span>Convocados</h6>
                    <div class="row g-2 mb-2">
                        <?php $pct('lista_x', 'Izquierda', 'lista'); $pct('lista_y', 'Arriba', 'lista');
                              $pct('lista_ancho', 'Ancho', 'lista', 1); $pct('lista_alto', 'Alto', 'lista', 1);
                              $pct('lista_tam', 'Letra máx.', 'lista', 0.5, 20); $color('lista_color'); ?>
                        <div class="col-6 col-sm-3">
                            <label for="lista_columnas" class="form-label small mb-1">Columnas</label>
                            <select class="form-select form-select-sm" id="lista_columnas" name="lista_columnas" <?php echo $dis; ?>>
                                <?php foreach ([0 => 'Automático', 1 => '1', 2 => '2', 3 => '3'] as $v => $t): ?>
                                    <option value="<?php echo $v; ?>" <?php echo (int) $p['lista_columnas'] === $v ? 'selected' : ''; ?>><?php echo $t; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-sm-3 d-flex align-items-end">
                            <div class="form-check mb-1">
                                <input type="hidden" name="lista_numerar" value="0">
                                <input class="form-check-input" type="checkbox" id="lista_numerar" name="lista_numerar" value="1"
                                       <?php echo $p['lista_numerar'] === 'S' ? 'checked' : ''; ?> <?php echo $dis; ?>>
                                <label class="form-check-label small" for="lista_numerar">Numerar</label>
                            </div>
                        </div>
                    </div>
                    <div class="form-text mb-2">
                        La letra se reduce sola y la lista se reparte en columnas según el número de convocados.
                    </div>

                    <?php
                    $titulos = ['torneo' => 'Torneo', 'rival' => 'Rival', 'fecha' => 'Fecha y hora', 'lugar' => 'Lugar'];
                    foreach ($titulos as $k => $titulo): ?>
                        <h6 class="fw-bold mt-3"><span class="badge text-bg-<?php echo $areas[$k][1]; ?> me-1">&nbsp;</span><?php echo $titulo; ?></h6>
                        <div class="row g-2 mb-2">
                            <?php $pct($k . '_x', 'Izquierda', $k); $pct($k . '_y', 'Arriba', $k);
                                  $pct($k . '_ancho', 'Ancho', $k, 1); $pct($k . '_tam', 'Letra', $k, 0.5, 20); ?>
                            <?php $color($k . '_color'); ?>
                            <div class="col-6 col-sm-3">
                                <label for="<?php echo $k; ?>_alinea" class="form-label small mb-1">Alineación</label>
                                <select class="form-select form-select-sm" id="<?php echo $k; ?>_alinea" name="<?php echo $k; ?>_alinea" <?php echo $dis; ?>>
                                    <?php foreach (['I' => 'Izquierda', 'C' => 'Centro', 'D' => 'Derecha'] as $v => $t): ?>
                                        <option value="<?php echo $v; ?>" <?php echo $p[$k . '_alinea'] === $v ? 'selected' : ''; ?>><?php echo $t; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-sm-6">
                                <label for="<?php echo $k; ?>_texto" class="form-label small mb-1">Texto</label>
                                <input type="text" class="form-control form-control-sm" id="<?php echo $k; ?>_texto" name="<?php echo $k; ?>_texto"
                                       value="<?php echo $e($p[$k . '_texto']); ?>" maxlength="80"
                                       placeholder="<?php echo $e(coreController::CONV_TEXTOS[$k]); ?>" <?php echo $dis; ?>>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <div class="form-text mb-3">
                        En los textos se sustituyen <code>{torneo}</code> <code>{rival}</code> <code>{equipo}</code>
                        <code>{categoria}</code> <code>{dia}</code> <code>{fecha}</code> <code>{hora}</code> <code>{lugar}</code>.
                        Por ejemplo «<code>{dia} {fecha} · {hora}</code>» sale «Sábado 12 de diciembre · 09:30».
                        Un texto vacío no se dibuja.
                    </div>

                    <hr>

                    <div class="form-check form-switch mb-2">
                        <input type="hidden" name="pie_activo" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="pie_activo" name="pie_activo" value="1"
                               <?php echo $p['pie_activo'] === 'S' ? 'checked' : ''; ?> <?php echo $dis; ?>>
                        <label class="form-check-label" for="pie_activo">Añadir el pie de los recibos al final de la imagen</label>
                        <div class="form-text">
                            Una franja debajo del fondo con el texto de <strong>Core › Organización › Pie de los PDF</strong>
                            <?php $pie = function_exists('ds_pie_pdf_texto') ? ds_pie_pdf_texto() : ''; ?>
                            <?php echo $pie !== '' ? '(«' . $e($pie) . '»).' : '(ahora está vacío: no se añade nada).'; ?>
                        </div>
                    </div>
                    <div class="row g-2">
                        <?php $color('pie_fondo', 'Fondo de la franja'); $color('pie_color', 'Color del texto'); ?>
                    </div>
                </div>

                <?php if ($puedeEditar): ?>
                    <div class="card-footer d-flex justify-content-end">
                        <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-save me-1"></i>Guardar</button>
                    </div>
                <?php else: ?>
                    <div class="card-footer">
                        <span class="text-muted small">Puede consultar la plantilla pero no modificarla: requiere el permiso de editar sobre esta vista.</span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</form>

<script src="<?php echo ds_recurso('ds_core/assets/js/tarjeta-editor.js'); ?>"></script>

<?php endif; ?>

<?php require_once __DIR__ . '/inc/layout-bottom.php'; ?>
