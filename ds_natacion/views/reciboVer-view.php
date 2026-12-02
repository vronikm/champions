<?php
/*
| Un recibo: para ver, enviar, imprimir o anular.
|
| 2026-12-02, como Fútbol › pagosRecibo y Arena › reciboPago: el recibo
| sale en PDF (reciboPdf/, cajaController::reciboPdf) para verlo, imprimirlo
| o descargarlo, y se envía por correo (con el PDF adjunto, a la dirección
| que se elija) o por WhatsApp (la pieza del núcleo: el PDF y el mensaje en
| un solo envío). Va a quien corresponde: el representante del nadador, el
| nadador adulto o, si es un visitante, a quien se escriba.
| En el teléfono, «Enviar recibo» va primero: es lo que se hace al cobrar.
| Un recibo anulado se ve y se imprime, pero no se envía.
*/

use natacion\controllers\cajaController;
use natacion\controllers\natacionController;

$insCaja     = new cajaController();
$insNatacion = $insCaja;
$id = (int)($_GET['id'] ?? 0);
$r  = $insCaja->recibo($id);
if (!$r) { header('Location: ' . APP_URL . (usuario_tiene_permiso('ingresoList') ? 'ingresoList/' : 'cobroForm/')); exit; }

$lineas  = $insCaja->lineasRecibo($id);
$anulado = $r['recibo_estado'] === 'A';
$sede    = (int)$r['piscina_sedeid'];
$logo    = ds_logo_url($sede);
$numero  = cajaController::numeroRecibo($r['recibo_numero']);
$dest    = cajaController::destinatarioRecibo($r);
$enviar  = !$anulado && cajaController::puedeEnviarRecibo();
$pdf     = APP_URL . 'reciboPdf/?id=' . $id;
$forma   = NATACION_FORMAS_PAGO[$r['recibo_forma']] ?? $r['recibo_forma'];
$nadador = trim(preg_replace('/\s+/u', ' ', (string)$r['nadador']));

$h   = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
$din = static fn ($v) => natacionController::dinero2($v);
$tituloVista = 'Recibo Nº ' . $numero;
$vistaActual = 'ingresoList';

/* Volver: a la ficha del nadador si lo hay; si no, a Ingresos o a Cobrar. */
$volver = $r['recibo_nadadorid'] && usuario_tiene_permiso('nadadorList')
    ? ['url' => APP_URL . 'nadadorFicha/?id=' . (int)$r['recibo_nadadorid'], 'texto' => 'Ficha del nadador']
    : (usuario_tiene_permiso('ingresoList') ? ['url' => APP_URL . 'ingresoList/', 'texto' => 'Ingresos'] : ['url' => APP_URL . 'cobroForm/', 'texto' => 'Cobrar']);
$fichaDest = $dest['ficha'] !== '' && usuario_tiene_permiso(strtok($dest['ficha'], '/') === 'representanteForm' ? 'representanteList' : 'nadadorList')
    && puede_editar(strtok($dest['ficha'], '/') === 'representanteForm' ? 'representanteList' : 'nadadorList')
    ? APP_URL . $dest['ficha'] : '';

/* WhatsApp: la pieza es del núcleo (ds_core/inc/whatsappRecibo.php). */
if ($enviar) {
    $conceptos = array_map(static fn ($l) => $l['pago_descripcion'] . ((int)$l['pago_cantidad'] > 1 && !str_contains($l['pago_descripcion'], '×') ? ' ×' . (int)$l['pago_cantidad'] : ''), $lineas);
    if (count($conceptos) > 4) { $conceptos = array_merge(array_slice($conceptos, 0, 3), ['y ' . (count($conceptos) - 3) . ' conceptos más']); }
    $waDatos = [
        'repre'     => $dest['nombre'],
        'subtitulo' => $dest['subtitulo'],
        'celular'   => preg_replace('/\D/', '', $dest['celular']),
        'intro'     => ds_nombre_organizacion($sede) . ' le confirma el pago registrado en Natación:',
        'lineas'    => array_values(array_filter([
            '🧾 Recibo N.º ' . $numero,
            $nadador !== '' ? '🏊 Nadador: ' . $nadador : '',
            '📌 ' . implode(' · ', $conceptos),
            '💵 Total pagado: USD ' . number_format((float)$r['recibo_total'], 2) . ' (' . $forma . ')',
            '📅 Fecha: ' . date('d/m/Y', strtotime($r['recibo_fecha'])),
        ])),
        'recibo'    => 'Natacion-' . $numero,
        'pdf'       => $pdf,
    ];
}

require __DIR__ . '/inc/layout-top.php';
?>
<div class="nt-rv">
    <!-- ==================== Barra superior ==================== -->
    <div class="nt-rv__barra nt-no-imprimir">
        <a class="btn btn-outline-secondary btn-sm" href="<?php echo $h($volver['url']); ?>"><i class="fas fa-arrow-left me-1" aria-hidden="true"></i><?php echo $h($volver['texto']); ?></a>
        <span class="badge rounded-pill <?php echo $anulado ? 'text-bg-danger' : 'text-bg-success'; ?>">
            <i class="fas <?php echo $anulado ? 'fa-ban' : 'fa-check-circle'; ?> me-1" aria-hidden="true"></i><?php echo $anulado ? 'Anulado' : 'Cobrado'; ?></span>
    </div>

    <div class="row g-3">
        <!-- ==================== Enviar (en el teléfono, primero) ==================== -->
        <div class="col-lg-4 order-lg-2 nt-no-imprimir">
            <div class="card nt-rv__enviar">
                <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-paper-plane me-2" aria-hidden="true"></i><?php echo $enviar ? 'Enviar recibo' : 'Recibo'; ?></h3></div>
                <div class="card-body">
                    <?php if ($enviar): ?>
                    <div class="nt-rv__dest">
                        <span class="nt-rv__avatar" aria-hidden="true"><i class="fas <?php echo $dest['quien'] === 'visitante' ? 'fa-user' : 'fa-user-shield'; ?>"></i></span>
                        <span class="min-w-0 flex-grow-1">
                            <strong class="d-block"><?php echo $h($dest['nombre']); ?></strong>
                            <span class="nt-sub"><?php echo $h($dest['subtitulo']); ?></span>
                            <span class="nt-rv__contacto">
                                <span class="<?php echo $dest['correo'] ? '' : 'is-falta'; ?>"><i class="fas fa-envelope fa-fw" aria-hidden="true"></i> <?php echo $h($dest['correo'] ?: 'Sin correo'); ?></span>
                                <span class="<?php echo $dest['celular'] ? '' : 'is-falta'; ?>"><i class="fas fa-mobile-alt fa-fw" aria-hidden="true"></i> <?php echo $h($dest['celular'] ?: 'Sin celular'); ?></span>
                            </span>
                            <?php if ($fichaDest && (!$dest['correo'] || !$dest['celular'])): ?>
                                <a class="small" href="<?php echo $h($fichaDest); ?>">Completar sus datos de contacto →</a>
                            <?php endif; ?>
                        </span>
                    </div>
                    <?php endif; ?>
                    <div class="nt-rv__botones">
                        <?php if ($enviar): ?>
                            <button type="button" class="btn btn-whatsapp nt-rv__principal" data-bs-toggle="modal" data-bs-target="#modalWhatsapp">
                                <i class="fab fa-whatsapp me-1" aria-hidden="true"></i>Enviar por WhatsApp</button>
                            <button type="button" class="btn btn-primary nt-rv__ancho" data-bs-toggle="modal" data-bs-target="#modalCorreo">
                                <i class="fas fa-envelope me-1" aria-hidden="true"></i>Enviar por correo</button>
                        <?php endif; ?>
                        <a class="btn btn-outline-secondary" href="<?php echo $h($pdf); ?>" target="_blank" rel="noopener" title="Abrir el PDF para verlo o imprimirlo">
                            <i class="fas fa-print me-1" aria-hidden="true"></i>Imprimir</a>
                        <a class="btn btn-outline-secondary" href="<?php echo $h($pdf . '&descargar=1'); ?>" title="Guardar el PDF en este equipo">
                            <i class="fas fa-download me-1" aria-hidden="true"></i>Descargar</a>
                    </div>
                </div>
                <?php if (puede_crear('cobroForm') || (!$anulado && puede_eliminar('ingresoList'))): ?>
                <div class="card-footer nt-rv__mas">
                    <?php if (puede_crear('cobroForm')): ?>
                        <a class="btn btn-sm btn-outline-success" href="<?php echo APP_URL; ?>cobroForm/"><i class="fas fa-cash-register me-1" aria-hidden="true"></i>Nuevo cobro</a>
                    <?php endif; ?>
                    <?php if (!$anulado && puede_eliminar('ingresoList')): ?>
                        <form class="FormNatacion" method="POST" data-motivo="El recibo Nº <?php echo $numero; ?> dejará de sumar en caja y las mensualidades que pagaba volverán a quedar pendientes.">
                            <input type="hidden" name="modulo_natacion" value="anularRecibo">
                            <input type="hidden" name="recibo_id" value="<?php echo (int)$r['recibo_id']; ?>">
                            <button class="btn btn-sm btn-outline-danger"><i class="fas fa-ban me-1" aria-hidden="true"></i>Anular recibo</button>
                        </form>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ==================== El recibo ==================== -->
        <div class="col-lg-8 order-lg-1">
            <article class="card nt-rv__hoja" aria-label="Recibo Nº <?php echo $numero; ?>">
                <div class="card-body">
                    <header class="nt-rv__cab">
                        <?php if ($logo): ?><img src="<?php echo $h($logo); ?>" alt="" class="nt-rv__logo"><?php endif; ?>
                        <div class="min-w-0 flex-grow-1">
                            <div class="fw-bold"><?php echo $h(ds_nombre_organizacion_may($sede)); ?></div>
                            <div class="nt-sub">Natación · <?php echo $h($r['piscina_nombre']); ?></div>
                            <?php if ($r['sede_direccion'] || $r['sede_telefono']): ?>
                                <div class="nt-sub"><?php echo $h(implode(' · ', array_filter([$r['sede_direccion'], $r['sede_telefono'] ? 'Tel. ' . $r['sede_telefono'] : '']))); ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="nt-rv__numero">
                            <span>Recibo de pago</span>
                            <strong>Nº <?php echo $numero; ?></strong>
                            <small><?php echo date('d/m/Y', strtotime($r['recibo_fecha'])); ?></small>
                        </div>
                    </header>

                    <?php if ($anulado): ?>
                        <div class="nt-rv__anulado">
                            <span class="nt-sello-anulado">ANULADO</span>
                            <div class="small mt-2"><?php echo $h(date('d/m/Y H:i', strtotime((string)$r['recibo_anulado_fecha']))); ?><?php echo $r['anulado_por'] ? ' · ' . $h($r['anulado_por']) : ''; ?></div>
                            <div class="small"><?php echo $h($r['recibo_anulado_motivo']); ?></div>
                        </div>
                    <?php endif; ?>

                    <div class="nt-rv__monto">
                        <div>
                            <span class="nt-sub">Valor recibido</span>
                            <span class="nt-rv__cifra<?php echo $anulado ? ' text-decoration-line-through' : ''; ?>"><?php echo $din($r['recibo_total']); ?></span>
                        </div>
                        <span class="nt-rv__forma"><i class="fas <?php echo $r['recibo_forma'] === 'EFE' ? 'fa-money-bill-wave' : 'fa-credit-card'; ?> me-1" aria-hidden="true"></i><?php echo $h($forma); ?></span>
                    </div>

                    <dl class="nt-rv__filas">
                        <?php if ($nadador !== ''): ?>
                            <dt>Nadador</dt>
                            <dd><?php echo $h($nadador); ?><?php if ($r['nadador_identificacion']): ?> <span class="text-body-secondary">· <?php echo $h($r['nadador_identificacion']); ?></span><?php endif; ?></dd>
                            <?php if ($dest['quien'] === 'representante'): ?>
                                <dt>Representante</dt>
                                <dd><?php echo $h($dest['nombre']); ?><?php if ($r['representante_parentesco']): ?> <span class="text-body-secondary">· <?php echo $h($r['representante_parentesco']); ?></span><?php endif; ?></dd>
                            <?php endif; ?>
                        <?php else: ?>
                            <dt>Recibí de</dt>
                            <dd><?php echo $h($dest['nombre']); ?></dd>
                        <?php endif; ?>
                        <dt>La cantidad de</dt>
                        <dd><?php echo $h(cajaController::montoEnLetras((float)$r['recibo_total'])); ?></dd>
                        <?php if ($r['recibo_referencia']): ?>
                            <dt>Referencia</dt>
                            <dd><?php echo $h($r['recibo_referencia']); ?></dd>
                        <?php endif; ?>
                        <?php if ($r['recibo_observacion']): ?>
                            <dt>Observación</dt>
                            <dd><?php echo $h($r['recibo_observacion']); ?></dd>
                        <?php endif; ?>
                    </dl>

                    <div class="nt-rv__titulo">Por concepto de</div>
                    <ul class="nt-rv__lineas">
                        <?php foreach ($lineas as $l): ?>
                            <li>
                                <span class="min-w-0"><?php echo $h($l['pago_descripcion']); ?>
                                    <?php if ((int)$l['pago_cantidad'] > 1): ?><span class="nt-sub"><?php echo (int)$l['pago_cantidad']; ?> × <?php echo $din($l['pago_valor_unitario']); ?></span><?php endif; ?></span>
                                <strong class="nt-num"><?php echo $din($l['pago_valor']); ?></strong>
                            </li>
                        <?php endforeach; ?>
                        <li class="nt-rv__total"><span>Total</span><strong class="nt-num"><?php echo $din($r['recibo_total']); ?></strong></li>
                    </ul>

                    <p class="small text-body-secondary mb-0 mt-3">Atendido por <?php echo $h($r['cajero'] ?: '—'); ?> · <?php echo $h(date('d/m/Y H:i', strtotime($r['recibo_creado']))); ?>.
                        Este recibo no reemplaza al comprobante electrónico del SRI.</p>
                </div>
            </article>
        </div>
    </div>
</div>

<?php if ($enviar): ?>
<!-- ==================== Enviar por correo ==================== -->
<div class="modal fade" id="modalCorreo" tabindex="-1" aria-labelledby="modalCorreoTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
        <form class="modal-content" id="ntCorreoForm" novalidate>
            <div class="modal-header">
                <h5 class="modal-title" id="modalCorreoTitulo"><i class="fas fa-envelope me-2" aria-hidden="true"></i>Enviar recibo por correo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="small text-body-secondary mb-3">Se enviará el recibo <strong>Nº <?php echo $numero; ?></strong> en PDF, como archivo adjunto.</p>
                <label for="ntCorreoDestino" class="form-label">Correo del destinatario <span class="text-danger">*</span></label>
                <input type="email" class="form-control form-control-lg" id="ntCorreoDestino" required maxlength="120" inputmode="email" autocomplete="email"
                       value="<?php echo $h($dest['correo']); ?>" placeholder="nombre@correo.com">
                <div class="invalid-feedback">Escriba un correo válido.</div>
                <?php if (!$dest['correo']): ?>
                    <div class="form-text text-warning-emphasis"><i class="fas fa-exclamation-triangle me-1" aria-hidden="true"></i>
                        <?php echo $dest['quien'] === 'visitante' ? 'Escriba el correo del cliente.' : 'No tiene correo registrado: escríbalo aquí' . ($fichaDest ? ' y regístrelo en su ficha.' : '.'); ?></div>
                <?php else: ?>
                    <div class="form-text">Es el correo de <?php echo $h($dest['nombre']); ?>. Puede cambiarlo sólo para este envío.</div>
                <?php endif; ?>
                <label for="ntCorreoNota" class="form-label mt-3">Nota <span class="text-body-secondary small">(opcional)</span></label>
                <textarea class="form-control" id="ntCorreoNota" rows="3" maxlength="500" placeholder="Por ejemplo: ¡Gracias por nadar con nosotros!"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary" id="ntCorreoEnviar"><i class="fas fa-paper-plane me-1" aria-hidden="true"></i><span>Enviar recibo</span></button>
            </div>
        </form>
    </div>
</div>

<?php require DS_HUB_PATH . 'ds_core/inc/whatsappRecibo.php'; ?>

<script>
(function () {
    var form = document.getElementById('ntCorreoForm');
    var correo = document.getElementById('ntCorreoDestino');
    var nota = document.getElementById('ntCorreoNota');
    var boton = document.getElementById('ntCorreoEnviar');
    var modal = document.getElementById('modalCorreo');
    var ajax = document.querySelector('meta[name="nt-ajax"]').content;

    modal.addEventListener('shown.bs.modal', function () { correo.focus(); correo.select(); });
    correo.addEventListener('input', function () { correo.classList.remove('is-invalid'); });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!correo.value.trim() || !correo.checkValidity()) { correo.classList.add('is-invalid'); correo.focus(); return; }

        var datos = new FormData();
        datos.append('modulo_natacion', 'enviarReciboCorreo');
        datos.append('recibo_id', '<?php echo (int)$r['recibo_id']; ?>');
        datos.append('correo', correo.value.trim());
        datos.append('nota', nota.value.trim());

        var etiqueta = boton.querySelector('span');
        boton.disabled = true; etiqueta.textContent = 'Enviando…';
        fetch(ajax, { method: 'POST', body: datos, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (a) {
                if (a.icono === 'success') { bootstrap.Modal.getInstance(modal).hide(); }
                Swal.fire({ icon: a.icono || 'info', title: a.titulo || '', text: a.texto || '', confirmButtonText: 'Aceptar', confirmButtonColor: '#0369a1' });
            })
            .catch(function () {
                Swal.fire({ icon: 'error', title: 'Sin conexión', text: 'No fue posible comunicarse con el servidor. El recibo no se envió.' });
            })
            .finally(function () { boton.disabled = false; etiqueta.textContent = 'Enviar recibo'; });
    });
})();
</script>
<?php endif; ?>

<style>
    .nt-rv { max-width: 1100px; margin: 0 auto; }
    .nt-rv__barra { display: flex; justify-content: space-between; align-items: center; gap: .5rem; margin-bottom: 1rem; }
    .nt-rv .card-title { font-size: 1rem; font-weight: 600; }
    .nt-rv__dest { display: flex; gap: .75rem; align-items: flex-start; margin-bottom: 1rem; }
    .nt-rv__avatar { flex: none; width: 2.75rem; height: 2.75rem; border-radius: 50%; display: grid; place-items: center;
                     background: var(--nt-acento-suave); color: var(--nt-acento); }
    [data-bs-theme="dark"] .nt-rv__avatar { color: #7dd3fc; }
    .nt-rv__contacto { display: flex; flex-direction: column; gap: .1rem; margin-top: .35rem; font-size: .85rem; overflow-wrap: anywhere; }
    .nt-rv__contacto .is-falta { color: var(--bs-warning-text-emphasis); }
    .nt-rv__botones { display: grid; grid-template-columns: 1fr 1fr; gap: .5rem; }
    .nt-rv__botones .btn { min-height: 44px; display: inline-flex; align-items: center; justify-content: center; }
    .nt-rv__principal, .nt-rv__ancho { grid-column: 1 / -1; }
    .nt-rv__principal { min-height: 48px !important; font-size: 1.05rem; }
    .nt-rv__botones .btn { white-space: nowrap; }
    .nt-rv__mas { display: flex; flex-wrap: wrap; gap: .5rem; justify-content: space-between; background: transparent; }
    .nt-rv__mas form { display: inline; margin: 0; }
    .nt-rv__hoja { border-top: 4px solid var(--nt-acento); }
    .nt-rv__cab { display: flex; gap: .9rem; align-items: center; flex-wrap: wrap; padding-bottom: .9rem; border-bottom: 1px dashed var(--bs-border-color); }
    .nt-rv__cab > .min-w-0 { flex: 1 1 10rem; }   /* el logo y la organización comparten renglón */
    .nt-rv__logo { width: 64px; height: 64px; object-fit: contain; border-radius: .6rem; background: #fff; padding: 3px; }
    .nt-rv__numero { text-align: right; margin-left: auto; }
    .nt-rv__numero span { display: block; font-size: .72rem; text-transform: uppercase; letter-spacing: .06em; color: var(--bs-secondary-color); }
    .nt-rv__numero strong { display: block; font-size: 1.35rem; font-variant-numeric: tabular-nums; }
    .nt-rv__numero small { color: var(--bs-secondary-color); }
    .nt-rv__anulado { text-align: center; padding: 1rem 0 .25rem; color: #b91c1c; }
    .nt-rv__monto { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; justify-content: space-between; padding: 1rem 0; }
    .nt-rv__cifra { display: block; font-size: 2rem; font-weight: 700; line-height: 1.1; font-variant-numeric: tabular-nums; }
    .nt-rv__forma { padding: .3rem .75rem; border-radius: 2rem; background: var(--bs-tertiary-bg); border: 1px solid var(--bs-border-color); font-size: .9rem; }
    .nt-rv__filas { display: grid; grid-template-columns: 150px 1fr; gap: .4rem 1rem; margin: 0 0 1rem; }
    .nt-rv__filas dt { font-weight: 600; color: var(--bs-secondary-color); }
    .nt-rv__filas dd { margin: 0; overflow-wrap: anywhere; }
    .nt-rv__titulo { font-size: .75rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--bs-secondary-color); margin-bottom: .35rem; }
    .nt-rv__lineas { list-style: none; margin: 0; padding: 0; border: 1px solid var(--bs-border-color); border-radius: .6rem; overflow: hidden; }
    .nt-rv__lineas li { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; padding: .6rem .8rem; border-bottom: 1px solid var(--bs-border-color-translucent); }
    .nt-rv__lineas li strong { white-space: nowrap; }
    .nt-rv__total { background: var(--bs-tertiary-bg); font-size: 1.1rem; border-bottom: 0 !important; }
    .nt-rv__total span { font-weight: 700; }
    @media (max-width: 575.98px) {
        .nt-rv__numero { text-align: left; margin-left: 0; width: 100%; }
        .nt-rv__filas { grid-template-columns: 1fr; gap: 0; }
        .nt-rv__filas dd { margin-bottom: .6rem; }
        .nt-rv__mas .btn { flex: 1 1 auto; min-height: 44px; }
        .nt-rv__mas form { flex: 1 1 auto; display: flex; }
        .nt-rv__mas form .btn { width: 100%; }
    }
    @media print {
        .nt-rv__hoja { border-top: 0; }
        .nt-rv .col-lg-8 { width: 100%; }
    }
</style>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
