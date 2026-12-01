<?php
/*
|--------------------------------------------------------------------------
| Insights › Becas › Alumnos con Beca 100 % (2026-12-01)
|--------------------------------------------------------------------------
| Se abre desde la tarjeta «Con Beca 100 %» de Becas y descuentos
| (becas/?anio=&mes=&detalle=DBC). Es la misma vista «becas»: hereda sus
| cuatro controles de acceso y su permiso, sin un menú ni una migración
| nuevos. Exportar (PDF, Excel) pide además puede_exportar('becas').
|
| Los alumnos son exactamente los que cuenta la tarjeta del mes
| (insightsController::becados(), misma condición que beneficios()).
|
| Pensada primero para el teléfono: una ficha por alumno con la foto, sus
| datos, el representante y botones grandes para llamarlo o escribirle.
| Buscar y filtrar por sede no recargan la página.
|
| LOPDP: fotos y cédulas de menores. Cada consulta queda en
| insights_auditoria (VER_BECADOS); las fotos se sirven por el proxy con
| sesión (ds_futbol/app/media.php), nunca por su ruta.
|
| Lo incluye becas-view.php, que ya definió $insInsights, $pMes, $nombreMes,
| $anioSel, $mesSel y $rvH.
*/

$becados = $insInsights->becados($pMes, 'DBC');
$insInsights->auditar('VER_BECADOS', 'becas', [
    'desde' => $pMes['desde'], 'hasta' => $pMes['hasta'], 'filas' => count($becados),
]);

$bcFecha = static fn(?string $f): string => $f ? date('d/m/Y', strtotime($f)) : '—';
$bcBuscar = static function (string $s): string {
    $s = function_exists('ds_sin_tildes') ? ds_sin_tildes($s) : $s;
    return mb_strtolower(preg_replace('/\s+/', ' ', $s), 'UTF-8');
};
/* Celular de Ecuador (09…) → +593 9… para WhatsApp; otro formato, sin WhatsApp. */
$bcWhatsapp = static function (string $cel): string {
    if (preg_match('~^0(9\d{8})$~', $cel, $m)) { return '593' . $m[1]; }
    if (preg_match('~^5939\d{8}$~', $cel)) { return $cel; }
    return '';
};
$bcAsistencia = static function (?float $pct): array {
    if ($pct === null) { return ['Sin registros', 'text-bg-light border']; }
    if ($pct >= 80)    { return [number_format($pct, 0) . ' % asistencia', 'text-bg-success']; }
    if ($pct >= 60)    { return [number_format($pct, 0) . ' % asistencia', 'text-bg-warning']; }
    return [number_format($pct, 0) . ' % asistencia', 'text-bg-danger'];
};
$sedesLista = array_values(array_unique(array_column($becados, 'sede')));
sort($sedesLista);
$volver = APP_URL . 'becas/?anio=' . $anioSel . '&mes=' . $mesSel;

$tituloVista = 'Alumnos con Beca 100 %';
$vistaActual = 'becas';
require_once __DIR__ . '/layout-top.php';
?>

<style>
    /* Fichas de becados: primero el teléfono. Colores de Bootstrap (claro y oscuro). */
    .ds-bec__cab .card-body { display: grid; gap: .75rem; }
    .ds-bec__volver { display: inline-flex; align-items: center; gap: .375rem; min-height: 2.75rem; font-weight: 500; text-decoration: none; }
    .ds-bec__titulo { font-size: 1.25rem; font-weight: 700; margin: 0; }
    .ds-bec__sub { font-size: .875rem; color: var(--bs-secondary-color); margin: 0; }
    .ds-bec__filtros { display: grid; grid-template-columns: 1fr; gap: .5rem; }
    .ds-bec__filtros .form-control, .ds-bec__filtros .form-select { min-height: 2.75rem; font-size: 1rem; }
    .ds-bec__buscar { position: relative; }
    .ds-bec__buscar i { position: absolute; left: .875rem; top: 50%; transform: translateY(-50%); color: var(--bs-secondary-color); pointer-events: none; }
    .ds-bec__buscar .form-control { padding-left: 2.5rem; }
    .ds-bec__cuenta { font-size: .875rem; color: var(--bs-secondary-color); margin: 0 0 .75rem; }

    .ds-bec__ficha { height: 100%; border: 1px solid var(--bs-border-color); border-radius: .75rem; background: var(--bs-body-bg);
                     display: flex; flex-direction: column; overflow: hidden; }
    .ds-bec__quien { display: flex; gap: .875rem; align-items: flex-start; padding: .875rem .875rem .5rem; }
    .ds-bec__foto { flex: 0 0 4.5rem; width: 4.5rem; height: 5.5rem; border-radius: .5rem; object-fit: cover;
                    background: var(--bs-tertiary-bg); border: 1px solid var(--bs-border-color); }
    .ds-bec__ini { display: grid; place-items: center; font-size: 1.375rem; font-weight: 700;
                   background: var(--bs-success-bg-subtle); color: var(--bs-success-text-emphasis); border-color: var(--bs-success-border-subtle); }
    .ds-bec__id { min-width: 0; flex: 1 1 auto; }
    .ds-bec__nombre { font-size: 1rem; font-weight: 700; line-height: 1.25; margin: 0; overflow-wrap: anywhere; text-transform: uppercase; }
    .ds-bec__nombre span { display: block; font-weight: 500; text-transform: none; }
    .ds-bec__meta { display: flex; flex-wrap: wrap; gap: .25rem .75rem; font-size: .8125rem; color: var(--bs-secondary-color); margin-top: .25rem; }
    .ds-bec__badge { margin-top: .5rem; font-size: .75rem; font-weight: 600; }
    .ds-bec__num { flex: 0 0 auto; font-size: .75rem; color: var(--bs-secondary-color); }

    .ds-bec__datos { margin: 0; padding: 0 .875rem .75rem; display: grid; grid-template-columns: 1fr 1fr; gap: .5rem .75rem; }
    .ds-bec__datos > div { min-width: 0; }
    .ds-bec__datos .ds-bec__ancho { grid-column: 1 / -1; }
    .ds-bec__datos dt { font-size: .75rem; font-weight: 400; color: var(--bs-secondary-color); }
    .ds-bec__datos dd { margin: 0; font-size: .875rem; font-weight: 600; overflow-wrap: anywhere; }

    .ds-bec__repre { margin-top: auto; padding: .75rem .875rem; background: var(--bs-warning-bg-subtle); border-top: 1px solid var(--bs-warning-border-subtle); }
    .ds-bec__repre h4 { font-size: .6875rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--bs-warning-text-emphasis); margin: 0 0 .25rem; }
    .ds-bec__repre-nombre { font-weight: 700; overflow-wrap: anywhere; }
    .ds-bec__repre-meta { display: flex; flex-wrap: wrap; gap: .125rem .75rem; font-size: .8125rem; color: var(--bs-body-color); margin-top: .125rem; }
    .ds-bec__repre-meta span { color: var(--bs-secondary-color); }
    .ds-bec__contacto { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: .625rem; }
    .ds-bec__contacto .btn, .ds-bec__acciones .btn { flex: 1 1 0; min-height: 2.75rem; display: inline-flex; align-items: center; justify-content: center; gap: .375rem; white-space: nowrap; }
    /* Llamar y Correo: fondo y texto del tema sobre la franja ocre (en oscuro,
       el verde o el gris del contorno no llegaban al contraste). */
    .ds-bec__contacto .btn-outline-success, .ds-bec__contacto .btn-outline-secondary {
        --bs-btn-bg: var(--bs-body-bg); --bs-btn-color: var(--bs-body-color); --bs-btn-border-color: var(--bs-border-color);
        --bs-btn-hover-bg: var(--bs-tertiary-bg); --bs-btn-hover-color: var(--bs-body-color); --bs-btn-hover-border-color: var(--bs-border-color);
        --bs-btn-active-bg: var(--bs-tertiary-bg); --bs-btn-active-color: var(--bs-body-color);
    }
    .ds-bec__contacto .fa-phone { color: var(--bs-success-text-emphasis); }
    .ds-bec__acciones { display: flex; gap: .5rem; padding: .625rem .875rem; border-top: 1px solid var(--bs-border-color); }
    /* El gris de btn-outline-secondary no llega al contraste en modo oscuro. */
    .ds-bec__acciones .btn {
        --bs-btn-color: var(--bs-body-color); --bs-btn-border-color: var(--bs-border-color);
        --bs-btn-hover-color: var(--bs-body-color); --bs-btn-hover-bg: var(--bs-tertiary-bg); --bs-btn-hover-border-color: var(--bs-border-color);
    }
    .ds-bec__aviso { font-size: .8125rem; color: var(--bs-secondary-color); display: flex; gap: .5rem; align-items: baseline; margin: 1rem 0 0; }

    /* Exportar: botones anchos y fáciles de tocar en el teléfono. */
    .ds-bec__exportar .btn-group { display: flex; width: 100%; }
    .ds-bec__exportar .btn { flex: 1 1 0; min-height: 2.75rem; display: inline-flex; align-items: center; justify-content: center; }

    @media (min-width: 576px) {
        .ds-bec__filtros { grid-template-columns: 1fr minmax(12rem, 16rem); }
        .ds-bec__exportar .btn-group { width: auto; }
        .ds-bec__exportar .btn { min-height: 2.375rem; flex: 0 0 auto; }
    }
    @media (min-width: 768px) {
        .ds-bec__encabezado { display: flex; align-items: center; gap: 1rem; }
        .ds-bec__encabezado > div:first-child { margin-right: auto; }
    }
</style>

<div class="ds-bec">
    <section class="card mb-3 ds-bec__cab" aria-labelledby="bec-titulo">
        <div class="card-body">
            <a class="ds-bec__volver" href="<?php echo $rvH($volver); ?>"><i class="fas fa-arrow-left" aria-hidden="true"></i>Becas y descuentos</a>
            <div class="ds-bec__encabezado">
                <div>
                    <h2 class="ds-bec__titulo" id="bec-titulo"><i class="fas fa-award text-success me-2" aria-hidden="true"></i>Alumnos con Beca 100 %</h2>
                    <p class="ds-bec__sub">Activos en <strong><?php echo $rvH($nombreMes); ?></strong> · <?php echo count($becados) . (count($becados) === 1 ? ' alumno' : ' alumnos'); ?> · no pagan pensión</p>
                </div>
                <?php if ($becados): ?>
                    <div class="ds-bec__exportar"><?php echo ds_botones_exportar('becados', 'becas', $pMes, ['tipo' => 'DBC'], ['pdf', 'xlsx']); ?></div>
                <?php endif; ?>
            </div>
            <?php if (count($becados) > 1): ?>
                <div class="ds-bec__filtros" role="search">
                    <label class="ds-bec__buscar mb-0">
                        <span class="visually-hidden">Buscar alumno o representante</span>
                        <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
                        <input type="search" id="becBuscar" class="form-control" placeholder="Nombre, cédula o representante" autocomplete="off" enterkeyhint="search">
                    </label>
                    <?php if (count($sedesLista) > 1): ?>
                        <label class="mb-0">
                            <span class="visually-hidden">Sede</span>
                            <select id="becSede" class="form-select">
                                <option value="">Todas las sedes</option>
                                <?php foreach ($sedesLista as $s): ?>
                                    <option value="<?php echo $rvH($s); ?>"><?php echo $rvH($s); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <?php if (!$becados): ?>
        <div class="card"><div class="card-body text-body-secondary">
            <i class="fas fa-circle-info me-2" aria-hidden="true"></i>Ningún alumno activo tenía Beca 100 % en <?php echo $rvH($nombreMes); ?>.
        </div></div>
    <?php else: ?>
        <p class="ds-bec__cuenta" id="becCuenta" aria-live="polite">Mostrando <?php echo count($becados); ?> de <?php echo count($becados); ?></p>
        <p class="text-body-secondary" id="becVacio" hidden><i class="fas fa-filter-circle-xmark me-2" aria-hidden="true"></i>Ningún alumno coincide con la búsqueda.</p>

        <div class="row g-3" id="becLista">
            <?php foreach ($becados as $i => $al):
                $nombre = trim($al['nombres'] . ' ' . $al['apellidos']);
                [$asTexto, $asClase] = $bcAsistencia($al['asistencia']);
                $wa = $bcWhatsapp($al['celular']);
                $buscar = $bcBuscar(implode(' ', [$al['apellidos'], $al['nombres'], $al['cedula'], $al['repre'], $al['repreCedula'], $al['horario']]));
            ?>
                <div class="col-12 col-md-6 col-xxl-4" data-buscar="<?php echo $rvH($buscar); ?>" data-sede="<?php echo $rvH($al['sede']); ?>">
                    <article class="ds-bec__ficha" aria-labelledby="bec-al-<?php echo $al['id']; ?>">
                        <header class="ds-bec__quien">
                            <?php if ($al['foto'] !== ''): ?>
                                <img class="ds-bec__foto" src="<?php echo $rvH(media_url('alumno', $al['foto'])); ?>" alt="Foto de <?php echo $rvH($nombre); ?>" loading="lazy" decoding="async" width="72" height="88">
                            <?php else: ?>
                                <?php /* Primer nombre + primer apellido (aquí vienen separados). */
                                      $ini = mb_strtoupper(mb_substr($al['nombres'], 0, 1) . mb_substr($al['apellidos'], 0, 1)); ?>
                                <span class="ds-bec__foto ds-bec__ini" role="img" aria-label="Sin foto"><?php echo $rvH($ini !== '' ? $ini : '?'); ?></span>
                            <?php endif; ?>
                            <div class="ds-bec__id">
                                <h3 class="ds-bec__nombre" id="bec-al-<?php echo $al['id']; ?>"><?php echo $rvH($al['apellidos']); ?><span><?php echo $rvH($al['nombres']); ?></span></h3>
                                <div class="ds-bec__meta">
                                    <?php if ($al['cedula'] !== ''): ?><span><i class="fas fa-id-card me-1" aria-hidden="true"></i><?php echo $rvH($al['cedula']); ?></span><?php endif; ?>
                                    <?php if ($al['edad'] !== null): ?><span><i class="fas fa-cake-candles me-1" aria-hidden="true"></i><?php echo $al['edad'] . ($al['edad'] === 1 ? ' año' : ' años'); ?></span><?php endif; ?>
                                </div>
                                <span class="badge ds-bec__badge <?php echo $asClase; ?>"><?php echo $rvH($asTexto); ?></span>
                            </div>
                            <span class="ds-bec__num">#<?php echo $i + 1; ?></span>
                        </header>

                        <dl class="ds-bec__datos">
                            <div><dt>Sede</dt><dd><?php echo $rvH($al['sede']); ?></dd></div>
                            <div><dt>Nacimiento</dt><dd><?php echo $bcFecha($al['nacimiento']); ?></dd></div>
                            <div class="ds-bec__ancho"><dt>Horario</dt><dd><?php echo $al['horario'] !== '' ? $rvH($al['horario']) : '<span class="text-body-secondary fw-normal">Sin horario</span>'; ?></dd></div>
                            <div><dt>Ingreso</dt><dd><?php echo $bcFecha($al['ingreso']); ?></dd></div>
                            <div><dt>Beca desde</dt><dd><?php echo $bcFecha($al['desde']); ?></dd></div>
                            <?php if ($al['detalle'] !== ''): ?>
                                <div class="ds-bec__ancho"><dt>Motivo</dt><dd class="fw-normal"><?php echo $rvH($al['detalle']); ?></dd></div>
                            <?php endif; ?>
                            <?php if ($al['marcas'] > 0): ?>
                                <div class="ds-bec__ancho"><dt>Asistencia de <?php echo $rvH($nombreMes); ?></dt><dd><?php echo number_format($al['asistencia'], 1); ?> % <span class="fw-normal text-body-secondary">· <?php echo $al['marcas'] . ($al['marcas'] === 1 ? ' día registrado' : ' días registrados'); ?></span></dd></div>
                            <?php endif; ?>
                        </dl>

                        <section class="ds-bec__repre" aria-label="Representante de <?php echo $rvH($nombre); ?>">
                            <h4>Representante</h4>
                            <?php if ($al['repre'] === ''): ?>
                                <div class="text-body-secondary">Sin representante registrado</div>
                            <?php else: ?>
                                <div class="ds-bec__repre-nombre"><?php echo $rvH($al['repre']); ?></div>
                                <div class="ds-bec__repre-meta">
                                    <?php if ($al['parentesco'] !== ''): ?><div><span>Parentesco</span> <?php echo $rvH($al['parentesco']); ?></div><?php endif; ?>
                                    <?php if ($al['repreCedula'] !== ''): ?><div><span>Cédula</span> <?php echo $rvH($al['repreCedula']); ?></div><?php endif; ?>
                                    <?php if ($al['correo'] !== ''): ?><div class="text-break"><span>Correo</span> <?php echo $rvH($al['correo']); ?></div><?php endif; ?>
                                </div>
                                <?php if ($al['celular'] !== '' || $al['correo'] !== ''): ?>
                                    <div class="ds-bec__contacto">
                                        <?php if ($al['celular'] !== ''): ?>
                                            <a class="btn btn-outline-success" href="tel:<?php echo $rvH($al['celular']); ?>" aria-label="Llamar a <?php echo $rvH($al['repre']); ?> al <?php echo $rvH($al['celular']); ?>"><i class="fas fa-phone" aria-hidden="true"></i><?php echo $rvH($al['celular']); ?></a>
                                        <?php endif; ?>
                                        <?php if ($wa !== ''): ?>
                                            <a class="btn btn-success" href="https://wa.me/<?php echo $rvH($wa); ?>" target="_blank" rel="noopener noreferrer" aria-label="WhatsApp a <?php echo $rvH($al['repre']); ?> (se abre aparte)"><i class="fab fa-whatsapp" aria-hidden="true"></i>WhatsApp</a>
                                        <?php endif; ?>
                                        <?php if ($al['correo'] !== ''): ?>
                                            <a class="btn btn-outline-secondary" href="mailto:<?php echo $rvH($al['correo']); ?>" aria-label="Correo a <?php echo $rvH($al['repre']); ?>"><i class="fas fa-envelope" aria-hidden="true"></i>Correo</a>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </section>

                        <footer class="ds-bec__acciones">
                            <a class="btn btn-sm btn-outline-secondary" href="<?php echo DS_FUTBOL_URL . 'pagosNew/' . $al['id'] . '/'; ?>" target="_blank" rel="noopener"
                               title="Pagos de <?php echo $rvH($nombre); ?> (se abre en una pestaña nueva)"><i class="fas fa-list" aria-hidden="true"></i>Pagos</a>
                            <a class="btn btn-sm btn-outline-secondary" href="<?php echo DS_FUTBOL_URL . 'pagosDescuento/' . $al['id'] . '/'; ?>" target="_blank" rel="noopener"
                               title="Beca de <?php echo $rvH($nombre); ?> (se abre en una pestaña nueva)"><i class="fas fa-award" aria-hidden="true"></i>Beca</a>
                        </footer>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>

        <p class="ds-bec__aviso"><i class="fas fa-shield-halved" aria-hidden="true"></i>
            <span>Fotos y datos de menores de edad: uso interno de la escuela. Esta consulta y cada descarga quedan registradas.</span></p>
    <?php endif; ?>
</div>

<?php if (count($becados) > 1): ?>
<script>
/* Buscar y filtrar por sede sin recargar: sin tildes ni mayúsculas. */
(function () {
    var buscar = document.getElementById('becBuscar');
    var sede   = document.getElementById('becSede');
    var fichas = Array.prototype.slice.call(document.querySelectorAll('#becLista > [data-buscar]'));
    var cuenta = document.getElementById('becCuenta');
    var vacio  = document.getElementById('becVacio');
    var norm = function (s) { return (s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim(); };
    function filtrar() {
        var palabras = norm(buscar.value).split(/\s+/).filter(Boolean);
        var laSede = sede ? sede.value : '';
        var n = 0;
        fichas.forEach(function (f) {
            var texto = f.getAttribute('data-buscar');
            var ok = (!laSede || f.getAttribute('data-sede') === laSede)
                  && palabras.every(function (p) { return texto.indexOf(p) !== -1; });
            f.hidden = !ok;
            if (ok) { n++; }
        });
        cuenta.textContent = 'Mostrando ' + n + ' de ' + fichas.length;
        vacio.hidden = n !== 0;
    }
    buscar.addEventListener('input', filtrar);
    if (sede) { sede.addEventListener('change', filtrar); }
})();
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/layout-bottom.php'; ?>
