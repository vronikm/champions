<?php
/*
| Inscripción online › Generar enlace (2026-12-02, migración 110).
|
| Como Fútbol › Generar enlaces: se elige la piscina y cuánto dura el
| enlace, y se comparte por WhatsApp. La familia —o el nadador adulto—
| llena el formulario (ds_form/natacion.php) desde su teléfono: los datos
| del nadador, los del representante si es menor, su salud y las
| autorizaciones LOPDP. El nadador queda registrado y aparece en
| «Inscripciones pendientes» hasta que se le asigne curso o plan.
| El enlace lo firma inscripcionController::generarEnlace.
*/

use natacion\controllers\inscripcionController;

$insNatacion = new inscripcionController();
$tituloVista = 'Generar enlace de inscripción';
$vistaActual = 'inscripcionEnlace';
$piscinas    = $insNatacion->piscinas(true);
$puede       = puede_crear('inscripcionEnlace');
$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');

require __DIR__ . '/inc/layout-top.php';
?>
<div class="nt-enl">
    <div class="card">
        <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-link me-2" aria-hidden="true"></i>Enlace para compartir por WhatsApp</h3></div>
        <div class="card-body">
            <ol class="nt-enl__como">
                <li><span>1</span>Elija la piscina y cuánto dura el enlace.</li>
                <li><span>2</span>Compártalo con la familia o con el nadador adulto.</li>
                <li><span>3</span>Lo llenan desde el celular y aparece en <a href="<?php echo APP_URL; ?>inscripcionPendientes/">Inscripciones pendientes</a>.</li>
            </ol>

            <?php if (!$piscinas): ?>
                <div class="nt-vacio"><i class="fas fa-water fa-2x mb-2 d-block" aria-hidden="true"></i>No hay piscinas activas en sus sedes.</div>
            <?php elseif (!$puede): ?>
                <div class="alert alert-warning mb-0">Su rol no puede generar enlaces de inscripción.</div>
            <?php else: ?>
            <form id="ntEnlForm" autocomplete="off">
                <fieldset class="mb-3">
                    <legend class="form-label fw-semibold fs-6">Piscina</legend>
                    <div class="nt-enl__opciones">
                        <?php foreach ($piscinas as $i => $p): ?>
                            <input type="radio" class="btn-check" name="piscina_id" id="ntEnlP<?php echo (int)$p['piscina_id']; ?>" value="<?php echo (int)$p['piscina_id']; ?>" <?php echo $i === 0 ? 'checked' : ''; ?>>
                            <label class="btn nt-enl__opcion" for="ntEnlP<?php echo (int)$p['piscina_id']; ?>"><i class="fas fa-water me-1" aria-hidden="true"></i><?php echo $h($p['piscina_nombre']); ?></label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
                <fieldset class="mb-3">
                    <legend class="form-label fw-semibold fs-6">El enlace vence en</legend>
                    <div class="nt-enl__opciones">
                        <?php foreach (inscripcionController::VIGENCIAS as $horas => $texto): ?>
                            <input type="radio" class="btn-check" name="horas" id="ntEnlH<?php echo $horas; ?>" value="<?php echo $horas; ?>" <?php echo $horas === 72 ? 'checked' : ''; ?>>
                            <label class="btn nt-enl__opcion" for="ntEnlH<?php echo $horas; ?>"><?php echo $h($texto); ?></label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
                <button type="submit" class="btn btn-primary btn-lg w-100" id="ntEnlGenerar"><i class="fas fa-wand-magic-sparkles me-1" aria-hidden="true"></i><span>Generar enlace</span></button>
            </form>

            <div id="ntEnlResultado" class="nt-enl__resultado" hidden aria-live="polite">
                <div class="nt-enl__ok"><i class="fas fa-circle-check" aria-hidden="true"></i>
                    <div><strong>Enlace listo · <span id="ntEnlPiscina"></span></strong>
                        <span class="nt-sub">Vence el <span id="ntEnlVence"></span> (<span id="ntEnlVigencia"></span>).</span></div></div>
                <label class="form-label small text-body-secondary mt-3 mb-1" for="ntEnlUrl">Enlace del formulario</label>
                <input class="form-control font-monospace small" id="ntEnlUrl" readonly>
                <div class="nt-enl__botones">
                    <a class="btn btn-whatsapp nt-enl__principal" id="ntEnlWa" href="#" target="_blank" rel="noopener"><i class="fab fa-whatsapp me-1" aria-hidden="true"></i>Compartir por WhatsApp</a>
                    <button type="button" class="btn btn-outline-secondary" id="ntEnlCopiar"><i class="fas fa-copy me-1" aria-hidden="true"></i><span>Copiar</span></button>
                    <a class="btn btn-outline-secondary" id="ntEnlAbrir" href="#" target="_blank" rel="noopener"><i class="fas fa-up-right-from-square me-1" aria-hidden="true"></i>Abrir</a>
                </div>
                <details class="mt-3">
                    <summary class="small">Ver el mensaje que se envía</summary>
                    <pre class="nt-enl__mensaje" id="ntEnlMensaje"></pre>
                </details>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <p class="small text-body-secondary mt-3"><i class="fas fa-shield-halved me-1" aria-hidden="true"></i>
        Cualquiera que tenga el enlace puede inscribir a un nadador en esa piscina mientras no venza: compártalo sólo con quien corresponde.
        El formulario pide las autorizaciones de la LOPDP (datos y datos de salud, obligatorias; uso de imagen, opcional).</p>
</div>

<?php if ($piscinas && $puede): ?>
<script>
(function () {
    var form = document.getElementById('ntEnlForm');
    var boton = document.getElementById('ntEnlGenerar');
    var res = document.getElementById('ntEnlResultado');
    var ajax = document.querySelector('meta[name="nt-ajax"]').content;
    var $ = function (id) { return document.getElementById(id); };

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var datos = new FormData(form);
        datos.append('modulo_natacion', 'generarEnlaceInscripcion');
        boton.disabled = true; boton.querySelector('span').textContent = 'Generando…';
        fetch(ajax, { method: 'POST', body: datos, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (a) {
                if (a.tipo !== 'enlace') { Swal.fire({ icon: a.icono || 'error', title: a.titulo || '', text: a.texto || '' }); return; }
                $('ntEnlPiscina').textContent = a.piscina;
                $('ntEnlVence').textContent = a.vence;
                $('ntEnlVigencia').textContent = a.vigencia;
                $('ntEnlUrl').value = a.url;
                $('ntEnlAbrir').href = a.url;
                $('ntEnlWa').href = 'https://wa.me/?text=' + encodeURIComponent(a.mensaje);
                $('ntEnlMensaje').textContent = a.mensaje;
                res.hidden = false;
                res.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            })
            .catch(function () { Swal.fire({ icon: 'error', title: 'Sin conexión', text: 'No fue posible generar el enlace. Inténtelo de nuevo.' }); })
            .finally(function () { boton.disabled = false; boton.querySelector('span').textContent = 'Generar otro enlace'; });
    });

    $('ntEnlCopiar').addEventListener('click', function () {
        var b = this, et = b.querySelector('span'), url = $('ntEnlUrl');
        var listo = function () { et.textContent = '¡Copiado!'; setTimeout(function () { et.textContent = 'Copiar'; }, 1800); };
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(url.value).then(listo); }
        else { url.select(); try { document.execCommand('copy'); listo(); } catch (e) {} }
    });
})();
</script>
<?php endif; ?>

<style>
    .nt-enl { max-width: 760px; margin: 0 auto; }
    .nt-enl .card-title { font-size: 1rem; font-weight: 600; }
    .nt-enl__como { list-style: none; padding: 0; margin: 0 0 1.25rem; display: grid; gap: .5rem; font-size: .9rem; }
    .nt-enl__como li { display: flex; gap: .6rem; align-items: flex-start; }
    .nt-enl__como span { flex: none; width: 1.5rem; height: 1.5rem; border-radius: 50%; display: grid; place-items: center; font-size: .75rem; font-weight: 700;
                         background: var(--nt-acento-suave); color: var(--nt-acento); }
    .nt-enl__opciones { display: flex; flex-wrap: wrap; gap: .4rem; }
    .nt-enl__opcion { border-radius: 2rem; border: 1px solid var(--bs-border-color); color: var(--bs-body-color); min-height: 44px; display: inline-flex; align-items: center; }
    .btn-check:checked + .nt-enl__opcion { background: var(--nt-acento); border-color: var(--nt-acento); color: #fff; }
    .nt-enl__resultado { margin-top: 1.25rem; padding-top: 1.25rem; border-top: 1px dashed var(--bs-border-color); }
    .nt-enl__ok { display: flex; gap: .6rem; align-items: flex-start; }
    .nt-enl__ok > i { color: var(--bs-success); font-size: 1.4rem; margin-top: .1rem; }
    .nt-enl__botones { display: grid; grid-template-columns: 1fr 1fr; gap: .5rem; margin-top: .75rem; }
    .nt-enl__botones .btn { min-height: 44px; display: inline-flex; align-items: center; justify-content: center; }
    .nt-enl__principal { grid-column: 1 / -1; min-height: 48px !important; font-size: 1.05rem; }
    .nt-enl__mensaje { white-space: pre-wrap; font-size: .85rem; background: var(--bs-tertiary-bg); padding: .75rem; border-radius: .5rem; margin: .5rem 0 0; }
    .btn-whatsapp { background: #25d366; border-color: #25d366; color: #0b1f14; font-weight: 600; }
    .btn-whatsapp:hover { background: #1ebe5b; border-color: #1ebe5b; color: #0b1f14; }
    @media (min-width: 576px) { .nt-enl__botones { grid-template-columns: 2fr 1fr 1fr; } .nt-enl__principal { grid-column: auto; } }
</style>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
