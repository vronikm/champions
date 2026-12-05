<?php
/*
|--------------------------------------------------------------------------
| Core — Convocatoria
|--------------------------------------------------------------------------
| El fondo de la imagen de convocatoria y dónde cae cada pieza: título,
| torneo, escudos con «VS» y los nombres, fecha y lugar (tarjetas con
| icono), la nómina, las indicaciones y el profesor. La imagen se genera en
| Fútbol › Torneos › Equipos › Convocatoria (migraciones 107 y 109).
|
| Mismo editor que la tarjeta de cumpleaños (assets/js/tarjeta-editor.js,
| con el mapa de campos en data-mapa): se arrastran las cajas sobre el fondo
| y los números se escriben solos. Todo en % del fondo.
|
| A diferencia de la tarjeta, el fondo va DETRÁS de las cajas: los textos se
| dibujan encima de la imagen, no asoman por una ventana.
|
| Sin la migración 109 la pantalla enseña sólo las piezas de la 107.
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
    $con109 = array_key_exists('escudos_activo', $p);

    /* Áreas del lienzo: [etiqueta, color, mapa de campos, de qué depende
       que se vea]. Las de texto no tienen alto propio: lo da el tamaño de
       letra («t»). «si» es el id del campo que la enciende: una casilla, o
       el texto (vacío = no se dibuja); sin «si», siempre a la vista. */
    $texto = static fn(string $k, string $etq, string $tono): array =>
        [$etq, $tono, ['x' => $k . '_x', 'y' => $k . '_y', 'w' => $k . '_ancho', 'h' => null, 't' => $k . '_tam'], $k . '_texto'];
    $areas = [];
    if ($con109) {
        $areas['titulo']    = $texto('titulo', 'Título', 'secondary');
        $areas['subtitulo'] = $texto('subtitulo', 'Subtítulo', 'secondary');
    }
    $areas['torneo'] = $texto('torneo', 'Torneo', 'warning');
    if ($con109) {
        $areas['escudol'] = ['Escudo local', 'dark', ['x' => 'escudol_x', 'y' => 'escudol_y', 'w' => 'escudol_ancho', 'h' => 'escudol_alto'], 'escudos_activo'];
        $areas['escudov'] = ['Escudo rival', 'dark', ['x' => 'escudov_x', 'y' => 'escudov_y', 'w' => 'escudov_ancho', 'h' => 'escudov_alto'], 'escudos_activo'];
        $areas['vs']      = $texto('vs', 'VS', 'warning');
        $areas['local']   = $texto('local', 'Nombre local', 'info');
        $areas['visita']  = $texto('visita', 'Nombre rival', 'info');
    }
    $areas['rival'] = $texto('rival', 'Rival (una línea)', 'danger');
    foreach (['fecha' => 'Fecha y hora', 'lugar' => 'Lugar'] as $k => $etq) {
        $areas[$k] = $con109
            ? [$etq, 'success', ['x' => $k . '_x', 'y' => $k . '_y', 'w' => $k . '_ancho', 'h' => $k . '_alto'], $k . '_texto']
            : $texto($k, $etq, 'success');
    }
    $areas['lista'] = ['Convocados', 'primary', ['x' => 'lista_x', 'y' => 'lista_y', 'w' => 'lista_ancho', 'h' => 'lista_alto'], null];
    if ($con109) {
        $areas['indic']    = ['Indicaciones', 'secondary', ['x' => 'indic_x', 'y' => 'indic_y', 'w' => 'indic_ancho', 'h' => 'indic_alto'], 'indic_activo'];
        $areas['profesor'] = $texto('profesor', 'Profesor', 'info');
        /* En tarjeta, la caja del profesor tiene alto propio (109, bloque 1b). */
        if (array_key_exists('profesor_alto', $p) && ($p['tarjetas_activo'] ?? 'N') === 'S') {
            $areas['profesor'][2]['h'] = 'profesor_alto';
            unset($areas['profesor'][2]['t']);
        }
    }
    $mapaJs = [];
    foreach ($areas as $k => [, , $m]) { $mapaJs[$k] = $m; }
    /* ¿Se ve la pieza con lo guardado? */
    $visible = static function (?string $si) use ($p): bool {
        if ($si === null) { return true; }
        return str_ends_with($si, '_activo') ? ($p[$si] ?? 'N') === 'S' : trim((string)($p[$si] ?? '')) !== '';
    };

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
      enctype="multipart/form-data" autocomplete="off" id="formPlantillaConv">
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
                        Arrastre cada caja para moverla, o su tirador para cambiar el ancho (y el alto en las
                        cajas que lo tienen). La altura de los textos sigue al <strong>tamaño de letra</strong>.
                        Las piezas apagadas o con el texto vacío no se ven aquí ni en la imagen.
                    </p>

                    <div id="lienzo" data-mapa="<?php echo $e(json_encode($mapaJs)); ?>" data-entrada="plantilla_fondo"
                         style="position:relative; width:100%; aspect-ratio:<?php echo $relacion; ?>;
                                background:#0B3D20; overflow:hidden; user-select:none; border-radius:8px;">
                        <img id="marcoImg" alt="Fondo de la convocatoria"
                             src="<?php echo $p['fondo_existe'] ? $e($urlFondo($p['plantilla_archivo'])) : 'data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw=='; ?>"
                             style="position:absolute; inset:0; width:100%; height:100%; pointer-events:none; z-index:1;">

                        <?php foreach ($areas as $clave => [$etq, $tono, $m, $si]): ?>
                            <div class="caja-area" data-area="<?php echo $clave; ?>" <?php echo $si ? 'data-si="' . $e($si) . '"' : ''; ?>
                                 <?php echo $visible($si) ? '' : 'hidden'; ?>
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
                        El escudo de su equipo es el logo de <strong>Core › Organización</strong> (o el de la sede);
                        el del rival se sube al generar la convocatoria. El pie es el de los recibos.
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
                            Lo ideal: 1080 × 1350 o 1080 × 1440 (vertical de redes) o 1080 × 1920 (estado de WhatsApp).
                        </div>
                    </div>

                    <div class="form-check form-switch mb-3">
                        <input type="hidden" name="mayusculas" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="mayusculas" name="mayusculas" value="1"
                               <?php echo $p['mayusculas'] === 'S' ? 'checked' : ''; ?> <?php echo $dis; ?>>
                        <label class="form-check-label" for="mayusculas">Títulos, nombres y nómina en MAYÚSCULAS</label>
                        <div class="form-text">El dato de las tarjetas, las indicaciones y el profesor van como se escriben.</div>
                    </div>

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
                    /* Un color que puede faltar (franja, recuadro): casilla + color. */
                    $colorOpc = static function (string $campo, string $etq, string $porDefecto) use ($p, $dis): void {
                        $usa = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $p[$campo]) === 1; ?>
                        <div class="col-12 col-sm-6">
                            <div class="d-flex align-items-center gap-2">
                                <div class="form-check form-switch m-0">
                                    <input type="hidden" name="<?php echo $campo; ?>_usar" value="0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="<?php echo $campo; ?>_usar"
                                           name="<?php echo $campo; ?>_usar" value="1" <?php echo $usa ? 'checked' : ''; ?> <?php echo $dis; ?>>
                                    <label class="form-check-label small" for="<?php echo $campo; ?>_usar"><?php echo $etq; ?></label>
                                </div>
                                <input type="color" class="form-control form-control-sm form-control-color" aria-label="Color: <?php echo $etq; ?>"
                                       id="<?php echo $campo; ?>" name="<?php echo $campo; ?>"
                                       value="<?php echo htmlspecialchars($usa ? (string) $p[$campo] : $porDefecto, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $dis; ?>>
                            </div>
                        </div>
                    <?php };
                    $interruptor = static function (string $campo, string $etq, string $ayuda = '') use ($p, $dis): void { ?>
                        <div class="form-check form-switch mb-2">
                            <input type="hidden" name="<?php echo $campo; ?>" value="0">
                            <input class="form-check-input" type="checkbox" role="switch" id="<?php echo $campo; ?>" name="<?php echo $campo; ?>" value="1"
                                   <?php echo ($p[$campo] ?? 'N') === 'S' ? 'checked' : ''; ?> <?php echo $dis; ?>>
                            <label class="form-check-label" for="<?php echo $campo; ?>"><?php echo $etq; ?></label>
                            <?php if ($ayuda !== ''): ?><div class="form-text"><?php echo $ayuda; ?></div><?php endif; ?>
                        </div>
                    <?php };
                    $alinear = static function (string $k) use ($p, $dis): void { ?>
                        <div class="col-6 col-sm-3">
                            <label for="<?php echo $k; ?>_alinea" class="form-label small mb-1">Alineación</label>
                            <select class="form-select form-select-sm" id="<?php echo $k; ?>_alinea" name="<?php echo $k; ?>_alinea" <?php echo $dis; ?>>
                                <?php foreach (['I' => 'Izquierda', 'C' => 'Centro', 'D' => 'Derecha'] as $v => $t): ?>
                                    <option value="<?php echo $v; ?>" <?php echo $p[$k . '_alinea'] === $v ? 'selected' : ''; ?>><?php echo $t; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php };
                    $campoTexto = static function (string $campo, string $etq, int $max, string $ph = '', string $col = 'col-12 col-sm-6') use ($p, $dis, $e): void { ?>
                        <div class="<?php echo $col; ?>">
                            <label for="<?php echo $campo; ?>" class="form-label small mb-1"><?php echo $etq; ?></label>
                            <input type="text" class="form-control form-control-sm" id="<?php echo $campo; ?>" name="<?php echo $campo; ?>"
                                   value="<?php echo $e($p[$campo]); ?>" maxlength="<?php echo $max; ?>"
                                   placeholder="<?php echo $e($ph); ?>" <?php echo $dis; ?>>
                        </div>
                    <?php };
                    /* Un texto de una línea completo: caja, letra, color, alineación y texto. */
                    $textoUI = static function (string $k, bool $conAlto = false) use ($pct, $color, $alinear, $campoTexto): void {
                        $pct($k . '_x', 'Izquierda', $k); $pct($k . '_y', 'Arriba', $k);
                        $pct($k . '_ancho', 'Ancho', $k, 1);
                        if ($conAlto) { $pct($k . '_alto', 'Alto', $k, 1); }
                        $pct($k . '_tam', 'Letra', $k, 0.5, 20);
                        $color($k . '_color');
                        $alinear($k);
                        $campoTexto($k . '_texto', 'Texto', 80, coreController::CONV_TEXTOS[$k]);
                    };
                    /* Una sección plegable. */
                    $seccion = static function (string $id, string $tono, string $titulo, bool $abierta = false): void { ?>
                        <details class="ds-conv-sec border rounded mb-2" id="sec_<?php echo $id; ?>" <?php echo $abierta ? 'open' : ''; ?>>
                            <summary class="px-3 py-2 fw-semibold"><span class="badge text-bg-<?php echo $tono; ?> me-2">&nbsp;</span><?php echo $titulo; ?></summary>
                            <div class="px-3 pb-3">
                    <?php };
                    $finSeccion = static function (): void { ?></div></details><?php };
                    ?>

                    <?php if ($con109): ?>
                        <?php $seccion('encabezado', 'secondary', 'Encabezado: título, subtítulo y torneo', true); ?>
                            <p class="small fw-semibold mb-1 mt-2">Título</p>
                            <div class="row g-2 mb-2"><?php $textoUI('titulo'); ?></div>
                            <p class="small fw-semibold mb-1">Subtítulo</p>
                            <div class="row g-2 mb-2"><?php $textoUI('subtitulo'); ?></div>
                            <p class="small fw-semibold mb-1">Torneo</p>
                            <div class="row g-2 mb-2"><?php $textoUI('torneo'); $colorOpc('torneo_fondo', 'Franja detrás', '#1E7B34'); ?></div>
                        <?php $finSeccion(); ?>

                        <?php $seccion('equipos', 'dark', 'Equipos: escudos, VS y nombres'); ?>
                            <div class="mt-2"><?php $interruptor('escudos_activo', 'Dibujar los escudos',
                                'El de su equipo es el logo de la sede o de la organización; el del rival se sube al generar. Sin escudo, un círculo con las iniciales.'); ?></div>
                            <p class="small fw-semibold mb-1">Escudo de su equipo</p>
                            <div class="row g-2 mb-2"><?php $pct('escudol_x', 'Izquierda', 'escudol'); $pct('escudol_y', 'Arriba', 'escudol');
                                $pct('escudol_ancho', 'Ancho', 'escudol', 1); $pct('escudol_alto', 'Alto', 'escudol', 1); ?></div>
                            <p class="small fw-semibold mb-1">Escudo del rival</p>
                            <div class="row g-2 mb-2"><?php $pct('escudov_x', 'Izquierda', 'escudov'); $pct('escudov_y', 'Arriba', 'escudov');
                                $pct('escudov_ancho', 'Ancho', 'escudov', 1); $pct('escudov_alto', 'Alto', 'escudov', 1); ?></div>
                            <p class="small fw-semibold mb-1">«VS» entre los escudos</p>
                            <div class="row g-2 mb-2"><?php $textoUI('vs'); ?></div>
                            <p class="small fw-semibold mb-1">Nombre de su equipo (debajo del escudo, hasta dos líneas)</p>
                            <div class="row g-2 mb-2"><?php $textoUI('local'); ?></div>
                            <p class="small fw-semibold mb-1">Nombre del rival (debajo del escudo, hasta dos líneas)</p>
                            <div class="row g-2 mb-2"><?php $textoUI('visita'); ?></div>
                            <p class="small fw-semibold mb-1">Rival en una línea</p>
                            <div class="form-text mt-0 mb-1">El «Equipo vs Rival» de la primera versión. Déjelo vacío si usa los escudos.</div>
                            <div class="row g-2 mb-2"><?php $textoUI('rival'); ?></div>
                        <?php $finSeccion(); ?>

                        <?php $seccion('tarjetas', 'success', 'Fecha y lugar'); ?>
                            <div class="mt-2"><?php $interruptor('tarjetas_activo', 'En tarjetas blancas con icono',
                                'Fecha, lugar, indicaciones y profesor, cada uno en su tarjeta. Apagado, van como texto suelto sobre el fondo.'); ?></div>
                            <div class="row g-2 mb-2">
                                <?php $color('tarjeta_fondo', 'Fondo de la tarjeta'); $color('tarjeta_icono', 'Cuadro del icono');
                                      $color('tarjeta_titulo_color', 'Color del título'); ?>
                            </div>
                            <?php foreach (['fecha' => 'Fecha y hora', 'lugar' => 'Lugar'] as $k => $t): ?>
                                <p class="small fw-semibold mb-1"><?php echo $t; ?></p>
                                <div class="row g-2 mb-2">
                                    <?php $textoUI($k, true); $campoTexto($k . '_titulo', 'Título de la tarjeta', 40, '', 'col-12 col-sm-6'); ?>
                                </div>
                            <?php endforeach; ?>
                        <?php $finSeccion(); ?>
                    <?php else: ?>
                        <?php foreach (['torneo' => 'Torneo', 'rival' => 'Rival', 'fecha' => 'Fecha y hora', 'lugar' => 'Lugar'] as $k => $t): ?>
                            <h6 class="fw-bold mt-3"><span class="badge text-bg-<?php echo $areas[$k][1]; ?> me-1">&nbsp;</span><?php echo $t; ?></h6>
                            <div class="row g-2 mb-2"><?php $textoUI($k); ?></div>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <?php $seccion('lista', 'primary', 'Convocados', !$con109); ?>
                        <div class="row g-2 mb-2 mt-1">
                            <?php $pct('lista_x', 'Izquierda', 'lista'); $pct('lista_y', 'Arriba', 'lista');
                                  $pct('lista_ancho', 'Ancho', 'lista', 1); $pct('lista_alto', 'Alto', 'lista', 1);
                                  $pct('lista_tam', 'Letra máx.', 'lista', 0.5, 20); $color('lista_color', 'Nombres'); ?>
                            <?php if ($con109) { $color('lista_numero_color', 'Números'); } ?>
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
                            <?php if ($con109): ?>
                                <?php $colorOpc('lista_fondo', 'Recuadro', '#13294B'); $color('lista_titulo_color', 'Título y borde'); ?>
                                <?php $campoTexto('lista_titulo', 'Título de la nómina', 100, 'Nómina de futbolistas convocados ({n} jugadores)', 'col-12'); ?>
                            <?php endif; ?>
                        </div>
                        <div class="form-text">
                            La letra se reduce sola y la lista se reparte en columnas según el número de convocados.
                            <?php if ($con109): ?><code>{n}</code> es el número de convocados.<?php endif; ?>
                        </div>
                    <?php $finSeccion(); ?>

                    <?php if ($con109): ?>
                        <?php $seccion('indic', 'secondary', 'Indicaciones importantes'); ?>
                            <div class="mt-2"><?php $interruptor('indic_activo', 'Incluir las indicaciones',
                                'Al generar cada convocatoria se pueden cambiar; aquí van las que salen de entrada.'); ?></div>
                            <div class="row g-2 mb-2">
                                <?php $pct('indic_x', 'Izquierda', 'indic'); $pct('indic_y', 'Arriba', 'indic');
                                      $pct('indic_ancho', 'Ancho', 'indic', 1); $pct('indic_alto', 'Alto', 'indic', 1);
                                      $pct('indic_tam', 'Letra máx.', 'indic', 0.5, 20); $color('indic_color', 'Texto');
                                      $color('indic_titulo_color', 'Título'); ?>
                                <?php $campoTexto('indic_titulo', 'Título', 80, 'Indicaciones importantes'); ?>
                                <div class="col-12">
                                    <label for="indic_texto" class="form-label small mb-1">Indicaciones (una por línea)</label>
                                    <textarea class="form-control form-control-sm" id="indic_texto" name="indic_texto" rows="5"
                                              maxlength="1200" <?php echo $dis; ?>><?php echo $e($p['indic_texto']); ?></textarea>
                                    <div class="form-text">
                                        Hasta <?php echo coreController::CONV_INDIC_LINEAS; ?> líneas de
                                        <?php echo coreController::CONV_INDIC_LARGO; ?> letras; la viñeta se pone sola.
                                    </div>
                                </div>
                            </div>
                        <?php $finSeccion(); ?>

                        <?php $seccion('profesor', 'info', 'Profesor a cargo'); ?>
                            <?php $profEnTarjeta = array_key_exists('profesor_alto', $p); ?>
                            <div class="row g-2 mb-2 mt-1">
                                <?php $textoUI('profesor', $profEnTarjeta);
                                      if ($profEnTarjeta) { $campoTexto('profesor_titulo', 'Título de la tarjeta', 60, 'Profesor a cargo'); } ?>
                            </div>
                            <div class="form-text">
                                <code>{profesor}</code> es el profesor del equipo (Torneos › Equipos); al generar se puede cambiar.
                                Si el equipo no tiene profesor, no sale.
                                <?php if ($profEnTarjeta): ?>Con las tarjetas encendidas va en una tarjeta blanca: arriba el título y debajo
                                    el texto (basta <code>{profesor}</code>); el alto es el de la tarjeta.<?php endif; ?>
                            </div>
                        <?php $finSeccion(); ?>
                    <?php endif; ?>

                    <div class="form-text mb-3 mt-2">
                        En los textos se sustituyen <code>{torneo}</code> <code>{rival}</code> <code>{equipo}</code>
                        <code>{categoria}</code> <code>{dia}</code> <code>{fecha}</code> <code>{hora}</code> <code>{lugar}</code>
                        <?php if ($con109): ?><code>{escuela}</code> <code>{sede}</code> <code>{profesor}</code><?php endif; ?>.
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

<style>
    .ds-conv-sec > summary { cursor: pointer; list-style: none; }
    .ds-conv-sec > summary::-webkit-details-marker { display: none; }
    .ds-conv-sec > summary::after { content: '\f078'; font-family: 'Font Awesome 6 Free'; font-weight: 900; float: right;
        font-size: .75rem; margin-top: .3rem; transition: transform .15s; }
    .ds-conv-sec[open] > summary::after { transform: rotate(180deg); }
    .ds-conv-sec[open] > summary { border-bottom: 1px solid var(--bs-border-color); margin-bottom: .25rem; }
</style>

<script src="<?php echo ds_recurso('ds_core/assets/js/tarjeta-editor.js'); ?>"></script>
<script>
/* Cada caja se ve sólo si su pieza sale en la imagen: la casilla que la
   enciende o su texto (vacío = no se dibuja). Al tocar una caja del lienzo
   se abre su sección del ajuste fino. */
(function () {
    var lienzo = document.getElementById('lienzo');
    if (!lienzo) { return; }
    lienzo.querySelectorAll('.caja-area[data-si]').forEach(function (caja) {
        var campo = document.getElementById(caja.getAttribute('data-si'));
        if (!campo) { return; }
        var ver = function () { caja.hidden = campo.type === 'checkbox' ? !campo.checked : campo.value.trim() === ''; };
        campo.addEventListener(campo.type === 'checkbox' ? 'change' : 'input', ver);
    });
    var seccionDe = { titulo: 'encabezado', subtitulo: 'encabezado', torneo: 'encabezado', escudol: 'equipos', escudov: 'equipos',
                      vs: 'equipos', local: 'equipos', visita: 'equipos', rival: 'equipos', fecha: 'tarjetas', lugar: 'tarjetas',
                      lista: 'lista', indic: 'indic', profesor: 'profesor' };
    lienzo.addEventListener('dblclick', function (e) {
        var caja = e.target.closest('.caja-area');
        var sec = caja && document.getElementById('sec_' + seccionDe[caja.getAttribute('data-area')]);
        if (sec) { sec.open = true; sec.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
    });
})();
</script>

<?php endif; ?>

<?php require_once __DIR__ . '/inc/layout-bottom.php'; ?>
