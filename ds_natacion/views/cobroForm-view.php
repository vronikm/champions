<?php
/*
| Cobrar: la taquilla de la piscina.
|
| Dos modos:
|   · Nadador: se busca por nombre o cédula; aparecen sus mensualidades
|     con saldo (cursos y plan de uso). Se marcan las que paga y, si abona
|     sólo una parte, se corrige el valor. Puede sumar entradas y la
|     inscripción.
|   · Visitante: sólo entradas, por cantidad, sin ficha (nombre opcional).
|
| Los precios de entradas e inscripción vienen de las tarifas; el servidor
| los vuelve a tomar de ahí y recalcula cada saldo con la fila bloqueada.
| Sale un recibo numerado.
*/

use natacion\controllers\cajaController;

$insCaja     = new cajaController();
$insNatacion = $insCaja;
$tituloVista = 'Cobrar';
$vistaActual = 'cobroForm';

$puede    = puede_crear('cobroForm');
$piscinas = $insCaja->piscinas(true);
$nombresPiscina = array_column($piscinas, 'piscina_nombre', 'piscina_id');

$nadadores = array_map(static fn ($n) => [
    'id' => (int)$n['id'], 'nombre' => $n['nombre'], 'ident' => $n['ident'],
    'piscina' => (int)$n['piscina'], 'piscinaNombre' => $nombresPiscina[$n['piscina']] ?? '',
], $insCaja->nadadoresParaBuscar());

$datos = [
    'tarifas'        => $insCaja->tarifasPorPiscina(),
    'nadadores'      => $nadadores,
    'nadadorInicial' => (int)($_GET['nadador'] ?? 0),
];
$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');

require __DIR__ . '/inc/layout-top.php';
?>
<?php if (!$piscinas): ?>
    <div class="card"><div class="card-body nt-vacio">
        <i class="fas fa-water fa-2x mb-2 d-block"></i>No hay piscinas activas en sus sedes.
        <?php if (usuario_tiene_permiso('piscinaList')): ?><a href="<?php echo APP_URL; ?>piscinaForm/">Cree la primera</a>.<?php endif; ?>
    </div></div>
<?php elseif (!$puede): ?>
    <div class="alert alert-warning">Su rol puede ver esta pantalla pero no registrar cobros.</div>
<?php else: ?>
<script type="application/json" id="ntCobroDatos"><?php echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>

<form class="FormNatacion nt-cobro" id="ntCobro" method="POST" autocomplete="off" novalidate>
    <input type="hidden" name="modulo_natacion" value="registrarCobro">
    <input type="hidden" name="nadador_id" id="cobroNadador" value="">

    <div class="row">
    <div class="col-lg-7">
        <div class="card mb-3">
            <div class="card-body">
                <div class="row g-2 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label" for="cobroPiscina">Piscina</label>
                        <select class="form-select" id="cobroPiscina" name="piscina_id">
                            <?php foreach ($piscinas as $p): ?><option value="<?php echo (int)$p['piscina_id']; ?>"><?php echo $h($p['piscina_nombre']); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-6">
                        <span class="form-label d-block mb-2">¿A quién se cobra?</span>
                        <div class="nt-modo" role="group" aria-label="Tipo de cliente">
                            <input type="radio" class="btn-check" name="modo" id="modoNadador" value="nadador" checked>
                            <label class="btn btn-outline-primary" for="modoNadador"><i class="fas fa-swimmer me-1"></i> Nadador</label>
                            <input type="radio" class="btn-check" name="modo" id="modoVisitante" value="visitante">
                            <label class="btn btn-outline-primary" for="modoVisitante"><i class="fas fa-ticket-alt me-1"></i> Visitante</label>
                        </div>
                    </div>
                </div>

                <div data-solo-nadador>
                    <div class="nt-buscador">
                        <label class="form-label" for="cobroBuscar">Nadador</label>
                        <input type="search" class="form-control" id="cobroBuscar" placeholder="Nombre o cédula…" aria-controls="cobroResultados">
                        <ul class="nt-resultados" id="cobroResultados" role="listbox"></ul>
                    </div>
                    <div class="nt-elegido" id="cobroElegido" hidden>
                        <div><strong data-nombre></strong><span class="nt-sub" data-ident></span></div>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-cambiar><i class="fas fa-exchange-alt me-1"></i> Cambiar</button>
                    </div>
                </div>

                <div data-solo-visitante hidden>
                    <label class="form-label" for="cobroCliente">Nombre del visitante <span class="text-muted">(opcional)</span></label>
                    <input class="form-control" id="cobroCliente" name="cliente" maxlength="150" placeholder="Consumidor final">
                </div>
            </div>
        </div>

        <div class="card mb-3" data-solo-nadador>
            <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-calendar-check me-1"></i> Mensualidades por cobrar</h3></div>
            <div class="card-body">
                <div id="cobroMeses"><div class="text-muted py-2">Busque al nadador para ver sus mensualidades.</div></div>
                <details class="mt-2" id="cobroAdelantosCaja" hidden>
                    <summary class="text-primary">Cobrar meses por adelantado</summary>
                    <div id="cobroAdelantos" class="mt-2"></div>
                </details>
                <p class="small text-muted mt-2 mb-0">Para un abono, marque el mes y escriba sólo lo que paga: el resto queda pendiente.</p>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-ticket-alt me-1"></i> Entradas a la piscina</h3></div>
            <div class="card-body">
                <div id="cobroEntradas"></div>
                <p class="text-muted small mb-2" id="cobroSinEntradas" hidden>Esta piscina no tiene tarifas de entrada.</p>
                <button type="button" class="btn btn-outline-primary btn-sm" id="cobroEntradaAgregar"><i class="fas fa-plus me-1"></i> Agregar entrada</button>
            </div>
        </div>

        <div class="card mb-3" data-solo-nadador>
            <div class="card-body">
                <label class="form-label" for="cobroInscripcion"><i class="fas fa-id-card me-1"></i> Inscripción</label>
                <select class="form-select" id="cobroInscripcion" name="ins_tarifa"></select>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-wallet me-1"></i> Pago</h3></div>
            <div class="card-body">
                <span class="form-label d-block mb-2">Forma de pago</span>
                <div class="nt-formas mb-3" role="group" aria-label="Forma de pago">
                    <?php $primera = true; foreach (NATACION_FORMAS_PAGO as $k => $t): ?>
                        <input type="radio" class="btn-check" name="forma" id="forma<?php echo $k; ?>" value="<?php echo $k; ?>" <?php echo $primera ? 'checked' : ''; ?>>
                        <label class="btn btn-outline-primary" for="forma<?php echo $k; ?>"><?php echo $h($t); ?></label>
                    <?php $primera = false; endforeach; ?>
                </div>
                <div class="mb-3" id="cobroReferenciaCaja" hidden>
                    <label class="form-label nt-requerido" for="cobroReferencia">Nº de transferencia, depósito o voucher</label>
                    <input class="form-control" id="cobroReferencia" name="referencia" maxlength="60">
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label" for="cobroFecha">Fecha</label>
                        <input type="date" class="form-control" id="cobroFecha" name="fecha" value="<?php echo date('Y-m-d'); ?>"
                               max="<?php echo date('Y-m-d'); ?>" min="<?php echo date('Y-m-d', strtotime('-30 days')); ?>">
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="cobroObs">Observación</label>
                        <input class="form-control" id="cobroObs" name="observacion" maxlength="300">
                    </div>
                </div>
                <div class="nt-cobro-pie">
                    <div class="nt-total mb-2"><span>Total</span><strong id="cobroTotal" data-total>$0.00</strong></div>
                    <button type="submit" class="btn btn-success btn-lg w-100" id="cobroEnviar" data-enviar disabled><i class="fas fa-check me-1"></i> Registrar cobro</button>
                </div>
            </div>
        </div>
    </div>
    </div>

    <?php /* Teléfono: el total y el botón, fijos abajo (ver natacion.css). */ ?>
    <div class="nt-cobro-barra" aria-live="polite">
        <div><span class="small text-muted">Total</span><strong data-total>$0.00</strong></div>
        <button type="submit" class="btn btn-success" data-enviar disabled><i class="fas fa-check me-1"></i> Registrar cobro</button>
    </div>
</form>
<?php endif; ?>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
