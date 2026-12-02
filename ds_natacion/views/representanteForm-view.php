<?php
/*
| Ficha del representante y los nadadores a su cargo.
|
| 2026-12-02, como Arena › Clientes: al escribir la identificación se
| comprueba (cédula con su dígito verificador) y se busca
| (natacionController::consultarRepresentante):
|   · si ya es representante de Natación, se avisa y se ofrece abrir su
|     ficha: no se deja crear otro (el servidor también lo rechaza);
|   · si es representante de la escuela de Fútbol, se cargan sus datos en
|     los campos vacíos para no escribirlos de nuevo;
|   · si no está, se dice y se sigue.
| Pensada para el teléfono: tipo como botones, teclado numérico para la
| cédula, parentesco con atajos y «Guardar» siempre a la vista.
*/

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

$tipoActual = ($r['representante_tipoidentificacion'] ?? 'CED') === 'PAS' ? 'PAS' : 'CED';
$PARENTESCOS = ['Padre', 'Madre', 'Abuelo/a', 'Tío/a', 'Hermano/a', 'Tutor legal'];

require __DIR__ . '/inc/layout-top.php';
?>
<div class="row">
<div class="col-lg-8 mb-3">
<form class="FormNatacion nt-rep" id="ntRepForm" method="POST" autocomplete="off" novalidate>
    <input type="hidden" name="modulo_natacion" value="guardarRepresentante">
    <input type="hidden" name="representante_id" value="<?php echo $id; ?>">
    <fieldset <?php echo $editar ? '' : 'disabled'; ?>>

    <?php if (!$id && puede_crear('nadadorList')): ?>
        <?php /* Al crearlo, el servidor lleva a «Nuevo nadador» con él ya puesto. */ ?>
        <ol class="nt-pasos" aria-label="Pasos del registro">
            <li class="is-actual" aria-current="step"><span>1</span> Representante</li>
            <li><span>2</span> Nadador</li>
        </ol>
    <?php endif; ?>

    <!-- ============ Identificación ============ -->
    <div class="card mb-3">
        <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-id-card me-2" aria-hidden="true"></i>Identificación</h3></div>
        <div class="card-body">
            <span class="form-label d-block fw-medium" id="ntRepRotuloTipo">Tipo de identificación</span>
            <div class="btn-group w-100 nt-rep__tipos mb-3" role="radiogroup" aria-labelledby="ntRepRotuloTipo">
                <?php foreach (['CED' => 'Cédula', 'PAS' => 'Pasaporte'] as $codigo => $texto): ?>
                    <input type="radio" class="btn-check" name="representante_tipoidentificacion" id="ntRepTipo<?php echo $codigo; ?>" value="<?php echo $codigo; ?>" <?php echo $tipoActual === $codigo ? 'checked' : ''; ?>>
                    <label class="btn btn-outline-secondary" for="ntRepTipo<?php echo $codigo; ?>"><?php echo $texto; ?></label>
                <?php endforeach; ?>
            </div>

            <label class="form-label fw-medium nt-requerido" for="representante_identificacion">Número</label>
            <div class="input-group nt-rep__ident">
                <input class="form-control form-control-lg" id="representante_identificacion" name="representante_identificacion"
                       maxlength="20" required autocapitalize="characters" spellcheck="false" aria-describedby="ntRepEstado"
                       value="<?php echo $h($r['representante_identificacion'] ?? ''); ?>">
                <span class="input-group-text nt-rep__icono" id="ntRepIcono" aria-hidden="true"><i class="fas fa-magnifying-glass"></i></span>
            </div>
            <div id="ntRepEstado" class="nt-rep__estado" aria-live="polite"></div>
        </div>
    </div>

    <!-- ============ Datos ============ -->
    <div class="card mb-3">
        <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-user me-2" aria-hidden="true"></i>Datos del representante</h3></div>
        <div class="card-body">
            <div id="ntRepOrigen" class="nt-rep__origen d-none" aria-live="polite">
                <i class="fas fa-futbol" aria-hidden="true"></i><span id="ntRepOrigenTexto"></span>
            </div>
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label class="form-label fw-medium nt-requerido" for="representante_nombres">Nombres</label>
                    <input class="form-control" id="representante_nombres" name="representante_nombres" maxlength="100" required autocapitalize="words" value="<?php echo $h($r['representante_nombres'] ?? ''); ?>">
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label fw-medium nt-requerido" for="representante_apellidos">Apellidos</label>
                    <input class="form-control" id="representante_apellidos" name="representante_apellidos" maxlength="100" required autocapitalize="words" value="<?php echo $h($r['representante_apellidos'] ?? ''); ?>">
                </div>
                <div class="col-12">
                    <label class="form-label fw-medium" for="representante_parentesco">Parentesco <small class="text-body-secondary fw-normal">con el nadador</small></label>
                    <input class="form-control" id="representante_parentesco" name="representante_parentesco" maxlength="40" list="ntParentescos" value="<?php echo $h($r['representante_parentesco'] ?? ''); ?>">
                    <div class="nt-rep__chips" role="group" aria-label="Parentescos frecuentes">
                        <?php foreach ($PARENTESCOS as $p): ?><button type="button" class="btn btn-sm" data-parentesco="<?php echo $h($p); ?>"><?php echo $h($p); ?></button><?php endforeach; ?>
                    </div>
                </div>
                <div class="col-12 col-md-5">
                    <label class="form-label fw-medium nt-requerido" for="representante_celular">Celular</label>
                    <input type="tel" class="form-control" id="representante_celular" name="representante_celular" maxlength="15" required inputmode="tel" placeholder="09…" value="<?php echo $h($r['representante_celular'] ?? ''); ?>">
                    <div class="form-text">Para cobros y avisos.</div>
                </div>
                <div class="col-12 col-md-7">
                    <label class="form-label fw-medium" for="representante_correo">Correo</label>
                    <input type="email" class="form-control" id="representante_correo" name="representante_correo" maxlength="120" inputmode="email" autocapitalize="off" spellcheck="false" placeholder="nombre@correo.com" value="<?php echo $h($r['representante_correo'] ?? ''); ?>">
                    <div class="form-text">Para enviarle los recibos.</div>
                </div>
                <div class="col-12<?php echo $id ? ' col-md-8' : ''; ?>">
                    <label class="form-label fw-medium" for="representante_direccion">Dirección</label>
                    <input class="form-control" id="representante_direccion" name="representante_direccion" maxlength="200" value="<?php echo $h($r['representante_direccion'] ?? ''); ?>">
                </div>
                <?php if ($id): ?>
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-medium" for="representante_estado">Estado</label>
                        <select class="form-select" id="representante_estado" name="representante_estado">
                            <option value="A">Activo</option>
                            <option value="I" <?php echo ($r['representante_estado'] ?? 'A') === 'I' ? 'selected' : ''; ?>>Inactivo</option>
                        </select>
                    </div>
                <?php else: ?>
                    <input type="hidden" name="representante_estado" value="A">
                <?php endif; ?>
            </div>
            <datalist id="ntParentescos"><?php foreach ($PARENTESCOS as $p): ?><option value="<?php echo $h($p); ?>"><?php endforeach; ?></datalist>
        </div>
    </div>
    </fieldset>

    <?php /* Guardar siempre a la vista, también en el teléfono. */ ?>
    <div class="nt-rep__barra card">
        <?php echo ds_acciones_form(APP_URL . 'representanteList/', ['soloLectura' => !$editar, 'guardar' => $id ? 'Guardar cambios' : 'Crear representante']); ?>
    </div>
</form>
</div>

<?php if ($id): ?>
<div class="col-lg-4 mb-3">
    <div class="card">
        <div class="card-header d-flex align-items-center gap-2">
            <h3 class="card-title mb-0">Nadadores a su cargo</h3>
            <span class="badge rounded-pill text-bg-secondary ms-auto"><?php echo count($nadadores); ?></span>
        </div>
        <ul class="list-group list-group-flush">
            <?php if (!$nadadores): ?><li class="list-group-item text-body-secondary">Ninguno todavía.</li><?php endif; ?>
            <?php foreach ($nadadores as $n): ?>
                <li class="list-group-item d-flex align-items-center gap-2">
                    <span class="nt-rep__avatar" aria-hidden="true"><?php echo $h(mb_strtoupper(mb_substr(trim((string)$n['nombre']), 0, 1))); ?></span>
                    <span class="min-w-0 flex-grow-1"><a href="<?php echo APP_URL; ?>nadadorFicha/?id=<?php echo (int)$n['nadador_id']; ?>"><?php echo $h($n['nombre']); ?></a>
                        <span class="nt-sub"><?php echo $h($n['piscina_nombre']); ?> · <?php echo (int)natacionController::edad($n['nadador_fechanacimiento']); ?> años</span></span>
                    <?php if ($n['nadador_estado'] !== 'A'): ?><span class="badge text-bg-secondary">Inactivo</span><?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if (puede_crear('nadadorList') && $r['representante_estado'] === 'A'): ?>
        <div class="card-footer">
            <a class="btn btn-success w-100 nt-rep__agregar" href="<?php echo APP_URL; ?>nadadorForm/?representante=<?php echo $id; ?>">
                <i class="fas fa-user-plus me-1" aria-hidden="true"></i>Agregar nadador</a>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
</div>

<style>
    .nt-rep .card-title { font-size: 1rem; font-weight: 600; }
    .nt-rep__tipos .btn { min-height: 2.75rem; display: inline-flex; align-items: center; justify-content: center;
                          color: var(--bs-body-color); border-color: var(--bs-border-color); }
    .nt-rep__tipos .btn-check:checked + .btn { background: var(--bs-emphasis-color); border-color: var(--bs-emphasis-color); color: var(--bs-body-bg); }
    .nt-rep__icono { min-width: 3rem; justify-content: center; }
    .nt-rep__icono.is-ok  { color: var(--bs-success); }
    .nt-rep__icono.is-mal { color: var(--bs-danger); }
    .nt-rep__estado { font-size: .875rem; margin-top: .5rem; }
    .nt-rep__estado:empty { display: none; }
    .nt-rep__estado--ok  { color: var(--bs-success-text-emphasis); }
    .nt-rep__estado--mal { color: var(--bs-danger-text-emphasis); }
    .nt-rep__estado--existe {
        padding: .6rem .75rem; border-radius: var(--bs-border-radius);
        border: 1px solid var(--bs-warning-border-subtle); background: var(--bs-warning-bg-subtle); color: var(--bs-warning-text-emphasis);
    }
    .nt-rep__acciones { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: .5rem; }
    .nt-rep__origen {
        display: flex; align-items: center; gap: .6rem; margin-bottom: 1rem; padding: .6rem .75rem;
        border-radius: var(--bs-border-radius); border: 1px solid var(--bs-info-border-subtle);
        background: var(--bs-info-bg-subtle); color: var(--bs-info-text-emphasis); font-size: .875rem;
    }
    .nt-rep__chips { display: flex; gap: .35rem; margin-top: .5rem; overflow-x: auto; scrollbar-width: none; padding-bottom: 2px; }
    .nt-rep__chips::-webkit-scrollbar { display: none; }
    .nt-rep__chips .btn { flex: none; border-radius: 2rem; border: 1px solid var(--bs-border-color); color: var(--bs-body-color); }
    .nt-rep__chips .btn.is-activo { background: var(--bs-emphasis-color); border-color: var(--bs-emphasis-color); color: var(--bs-body-bg); }
    .nt-rep .is-cargado { background-color: var(--bs-info-bg-subtle); transition: background-color 1.5s ease; }
    .nt-rep__barra { position: sticky; bottom: 0; z-index: 5; margin-bottom: 1rem; box-shadow: 0 -.25rem .75rem rgba(0, 0, 0, .08); }
    .nt-rep__barra .card-footer { border-top: 0; background: var(--bs-body-bg); border-radius: var(--bs-border-radius-lg); }
    .nt-rep__avatar { flex: none; width: 2.25rem; height: 2.25rem; border-radius: 50%; display: grid; place-items: center; font-weight: 700;
                      background: var(--bs-info-bg-subtle); color: var(--bs-info-text-emphasis); }
    @media (max-width: 575.98px) {
        .nt-rep .form-control:not(.form-control-lg), .nt-rep .form-select { min-height: 2.75rem; font-size: 1rem; }
        .nt-rep__chips .btn { min-height: 2.25rem; }
        /* La barra fija, en una sola fila: «Guardar» ancho y «Volver» al lado
           (el estándar del sistema los apila y taparía media pantalla). */
        .nt-rep__barra .ds-acciones { flex-direction: row-reverse; flex-wrap: nowrap; align-items: center; padding: .6rem .75rem; }
        .nt-rep__barra .ds-acciones .btn { width: auto; min-height: 2.75rem; white-space: nowrap; }
        .nt-rep__barra .ds-acciones .btn-secondary { flex: none; min-width: 0; }
        .nt-rep__barra .ds-acciones .btn:not(.btn-secondary) { flex: 1 1 auto; min-width: 0; }
    }
    @media (prefers-reduced-motion: reduce) { .nt-rep .is-cargado { transition: none; } }
</style>

<script>
(function () {
    var form   = document.getElementById('ntRepForm');
    var ident  = document.getElementById('representante_identificacion');
    var estado = document.getElementById('ntRepEstado');
    var icono  = document.getElementById('ntRepIcono');
    var origen = document.getElementById('ntRepOrigen');
    var origenTexto = document.getElementById('ntRepOrigenTexto');
    var AJAX   = (document.querySelector('meta[name="nt-ajax"]') || {}).content || '';
    var BASE   = <?php echo json_encode(APP_URL); ?>;
    var ID     = <?php echo $id; ?>;
    if (!form || !ident || ident.disabled || form.querySelector('fieldset[disabled]')) { return; }

    /* Lo último que dijo el servidor de la identificación escrita: no se
       deja guardar lo que ya se sabe que va a rechazar. */
    var revision = { valor: null, bloquea: '' };
    var DATOS = { nombres: 'representante_nombres', apellidos: 'representante_apellidos', parentesco: 'representante_parentesco',
                  celular: 'representante_celular', correo: 'representante_correo', direccion: 'representante_direccion' };

    function tipo() { return (form.querySelector('[name="representante_tipoidentificacion"]:checked') || {}).value || 'CED'; }
    function texto(s) { var e = document.createElement('span'); e.textContent = s == null ? '' : s; return e.innerHTML; }
    function ajustarTipo() {
        var t = tipo();
        ident.maxLength = t === 'CED' ? 10 : 20;
        ident.inputMode = t === 'CED' ? 'numeric' : 'text';
        ident.placeholder = t === 'CED' ? '10 dígitos' : 'Letras y números';
    }
    function pintar(html, clase, icon) {
        estado.className = 'nt-rep__estado' + (clase ? ' nt-rep__estado--' + clase : '');
        estado.innerHTML = html;
        icono.className = 'input-group-text nt-rep__icono' + (icon === 'ok' ? ' is-ok' : (icon === 'mal' ? ' is-mal' : ''));
        icono.innerHTML = '<i class="fas ' + (icon === 'ok' ? 'fa-circle-check' : (icon === 'mal' ? 'fa-circle-xmark'
            : (icon === 'busca' ? 'fa-spinner fa-spin' : 'fa-magnifying-glass'))) + '"></i>';
    }

    /* Rellena sólo lo vacío: lo escrito a mano no se pisa. Lo que llena se
       marca (data-cargado) para retirarlo si se cambia de identificación. */
    function rellenar(d) {
        var n = 0;
        Object.keys(DATOS).forEach(function (k) {
            var c = document.getElementById(DATOS[k]);
            if (c && !c.value.trim() && d[k]) {
                c.value = d[k]; c.dataset.cargado = d[k];
                c.classList.add('is-cargado');
                setTimeout(function () { c.classList.remove('is-cargado'); }, 1600);
                n++;
            }
        });
        marcarParentesco();
        return n;
    }
    function retirarCargados() {
        Object.keys(DATOS).forEach(function (k) {
            var c = document.getElementById(DATOS[k]);
            if (!c || c.dataset.cargado === undefined) { return; }
            if (c.value === c.dataset.cargado) { c.value = ''; }
            delete c.dataset.cargado;
        });
        marcarParentesco();
    }

    function revisar() {
        var valor = ident.value.trim().toUpperCase();
        if (valor !== ident.value) { ident.value = valor; }
        var clave = tipo() + '|' + valor;
        if (clave === revision.valor) { return; }
        revision = { valor: clave, bloquea: '' };
        retirarCargados();
        origen.classList.add('d-none');
        if (!valor) { pintar('', '', ''); return; }

        pintar('Comprobando…', '', 'busca');
        var d = new FormData();
        d.append('modulo_natacion', 'consultarRepresentante');
        d.append('identificacion', valor);
        d.append('tipo', tipo());
        d.append('representante_id', ID);
        fetch(AJAX, { method: 'POST', body: d, credentials: 'same-origin', cache: 'no-cache' })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (revision.valor !== clave) { return; }          /* ya se escribió otra cosa */
                if (!j.ok) { pintar('', '', ''); revision.valor = null; return; }
                if (j.valida === false) {
                    revision.bloquea = j.motivo || 'Identificación no válida.';
                    pintar('<i class="fas fa-circle-exclamation me-1" aria-hidden="true"></i>' + texto(revision.bloquea), 'mal', 'mal');
                    return;
                }
                var x = j.datos || {};
                var nombre = ((x.nombres || '') + ' ' + (x.apellidos || '')).trim();
                if (j.origen === 'natacion') {
                    /* Ya existe: se abre el suyo, no se crea otro. */
                    revision.bloquea = 'Ya está registrado como representante: ' + nombre + '.';
                    pintar('<i class="fas fa-triangle-exclamation me-1" aria-hidden="true"></i>Ya está registrado: <strong>' + texto(nombre) + '</strong>'
                        + (x.activo === false ? ' (inactivo)' : '')
                        + (x.nadadores ? ' · ' + x.nadadores + (x.nadadores === 1 ? ' nadador activo' : ' nadadores activos') : '') + '.'
                        + '<span class="nt-rep__acciones"><a class="btn btn-sm btn-secondary" href="' + BASE + 'representanteForm/?id=' + (x.id | 0) + '">'
                        + '<i class="fas fa-folder-open me-1" aria-hidden="true"></i>Abrir su ficha</a></span>', 'existe', 'mal');
                    return;
                }
                var tipoTxt = tipo() === 'CED' ? 'Cédula válida' : 'Pasaporte';
                if (j.origen === 'futbol') {
                    var n = rellenar(x);
                    pintar('<i class="fas fa-circle-check me-1" aria-hidden="true"></i>' + tipoTxt + '. No está registrado en Natación.', 'ok', 'ok');
                    origenTexto.innerHTML = '<strong>Representante de la escuela de Fútbol</strong>: ' + texto(nombre)
                        + (n ? '. Se cargaron sus datos: revíselos antes de guardar.' : '. Sus datos ya estaban escritos.');
                    origen.classList.remove('d-none');
                    return;
                }
                pintar('<i class="fas fa-circle-check me-1" aria-hidden="true"></i>' + tipoTxt + '. No está registrado: complete sus datos.', 'ok', 'ok');
            })
            .catch(function () { pintar('', '', ''); revision.valor = null; });
    }

    form.querySelectorAll('[name="representante_tipoidentificacion"]').forEach(function (r) {
        r.addEventListener('change', function () { ajustarTipo(); revisar(); ident.focus(); });
    });
    ident.addEventListener('blur', revisar);
    ident.addEventListener('change', revisar);
    /* Con los diez dígitos de la cédula se comprueba sola, sin salir del campo. */
    ident.addEventListener('input', function () {
        if (tipo() === 'CED') { ident.value = ident.value.replace(/\D/g, ''); }
        /* Otro número: el aviso anterior ya no habla de él, y la comprobación
           se olvida (si se vuelve a escribir el mismo, se consulta de nuevo).
           El servidor valida igual al guardar. */
        if (tipo() + '|' + ident.value.trim().toUpperCase() !== revision.valor) {
            pintar('', '', ''); origen.classList.add('d-none');
            revision = { valor: null, bloquea: '' };
        }
        if (tipo() === 'CED' && ident.value.length === 10) { revisar(); }
    });
    document.getElementById('representante_celular').addEventListener('input', function () {
        this.value = this.value.replace(/[^\d+]/g, '');
    });

    /* Parentesco: un toque en el atajo lo escribe. */
    var parentesco = document.getElementById('representante_parentesco');
    var chips = form.querySelectorAll('[data-parentesco]');
    function marcarParentesco() {
        chips.forEach(function (b) { b.classList.toggle('is-activo', b.dataset.parentesco === parentesco.value.trim()); });
    }
    chips.forEach(function (b) {
        b.addEventListener('click', function () { parentesco.value = b.dataset.parentesco; delete parentesco.dataset.cargado; marcarParentesco(); });
    });
    parentesco.addEventListener('input', marcarParentesco);

    /* Antes que natacion.js (fase de captura): si ya se sabe que el
       servidor lo va a rechazar o falta algo, se dice sin enviar. */
    document.addEventListener('submit', function (e) {
        if (e.target !== form) { return; }
        var problema = '', campo = null;
        var cel = document.getElementById('representante_celular'), correo = document.getElementById('representante_correo');
        if (!ident.value.trim()) { problema = 'Escriba la identificación.'; campo = ident; }
        else if (revision.bloquea) { problema = revision.bloquea; campo = ident; }
        else if (!document.getElementById('representante_nombres').value.trim()) { problema = 'Escriba los nombres.'; campo = document.getElementById('representante_nombres'); }
        else if (!document.getElementById('representante_apellidos').value.trim()) { problema = 'Escriba los apellidos.'; campo = document.getElementById('representante_apellidos'); }
        else if (!/^\+?\d{7,15}$/.test(cel.value.trim())) { problema = 'Escriba el celular (de 7 a 15 dígitos): es el contacto para cobros y avisos.'; campo = cel; }
        else if (correo.value.trim() && !correo.checkValidity()) { problema = 'Revise el correo.'; campo = correo; }
        if (!problema) { return; }
        e.preventDefault();
        e.stopImmediatePropagation();
        campo.classList.add('is-invalid');
        campo.focus();
        Swal.fire({ icon: 'warning', title: 'Revise los datos', text: problema, confirmButtonText: 'Entendido' });
    }, true);
    form.addEventListener('input', function (e) { e.target.classList.remove('is-invalid'); });

    ajustarTipo();
    marcarParentesco();
    /* En la edición, la identificación guardada no se consulta: sólo si se cambia. */
    if (ID && ident.value) { revision.valor = tipo() + '|' + ident.value.trim().toUpperCase(); }
    else if (!ID) { ident.focus(); }
})();
</script>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
