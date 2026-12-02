<?php
/*
| Ficha del nadador: todo lo suyo en una pantalla.
|
|   · Datos, representante y la alerta médica (arriba, si la hay: es lo
|     primero que necesita saber quien lo recibe en la piscina).
|   · Cursos: inscribir y retirar.
|   · Plan de uso mensual: asignar y finalizar.
|   · Estado de cuenta: los meses con saldo y sus recibos.
*/

use natacion\controllers\cajaController;
use natacion\controllers\natacionController;

$insCaja     = new cajaController();
$insNatacion = $insCaja;
$id = (int)($_GET['id'] ?? 0);
$n  = $insCaja->nadador($id);
if (!$n) { header('Location: ' . APP_URL . 'nadadorList/'); exit; }

$edad          = natacionController::edad($n['nadador_fechanacimiento']);
$inscripciones = $insCaja->inscripcionesNadador($id);
$planes        = $insCaja->planesNadador($id);
$planActivo    = array_values(array_filter($planes, static fn ($p) => $p['plan_estado'] === 'A'))[0] ?? null;
$cuenta        = $insCaja->cuentas($id)[$id] ?? [];
$recibos       = usuario_tiene_permiso('ingresoList') || usuario_tiene_permiso('cobroForm') ? $insCaja->recibosNadador($id) : [];
$cursosDisp    = $n['nadador_estado'] === 'A' ? $insCaja->cursos(true, (int)$n['nadador_piscinaid']) : [];
$inscritosEn   = array_map('intval', array_column(array_filter($inscripciones, static fn ($i) => $i['inscripcion_estado'] === 'A'), 'inscripcion_cursoid'));
$cursosDisp    = array_values(array_filter($cursosDisp, static fn ($c) => !in_array((int)$c['curso_id'], $inscritosEn, true)));
$tarifasMen    = $insCaja->tarifas((int)$n['nadador_piscinaid'], 'MEN');
$saldoTotal    = round(array_sum(array_column($cuenta, 'saldo')), 2);
/* Autorizaciones LOPDP de la inscripción online (migración 110). */
$autorizaciones = (new \natacion\controllers\inscripcionController())->autorizaciones($id);

$puedeInscribir = puede_editar('cursoList') && $n['nadador_estado'] === 'A';
$puedePlan      = puede_editar('nadadorList') && $n['nadador_estado'] === 'A';
$puedeCobrar    = puede_crear('cobroForm') && $n['nadador_estado'] === 'A';

$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
$tituloVista = $h($n['nombre']);
$vistaActual = 'nadadorList';
$iniciales = mb_strtoupper(mb_substr($n['nadador_primernombre'], 0, 1) . mb_substr($n['nadador_apellidopaterno'], 0, 1));

require __DIR__ . '/inc/layout-top.php';
?>
<?php if ($n['nadador_condicion_medica']): ?>
    <div class="alert alert-danger d-flex gap-2 align-items-start" role="alert">
        <i class="fas fa-notes-medical mt-1"></i>
        <div><strong>Condición médica:</strong> <?php echo $h($n['nadador_condicion_medica']); ?></div>
    </div>
<?php endif; ?>

<div class="card mb-3">
    <div class="card-body">
        <div class="nt-ficha-cab mb-3">
            <div class="nt-avatar" aria-hidden="true"><?php echo $h($iniciales); ?></div>
            <div class="flex-grow-1">
                <h2 class="h4 mb-0"><?php echo $h($n['nombre']); ?></h2>
                <span class="text-muted"><?php echo $h($n['piscina_nombre']); ?> · <?php echo $edad !== null ? (int)$edad . ' años' : ''; ?> · <?php echo $h(NATACION_NIVELES[$n['nadador_nivel']] ?? ''); ?></span>
                <?php if ($n['nadador_estado'] !== 'A'): ?><span class="badge text-bg-secondary ms-1">Inactivo</span><?php endif; ?>
            </div>
            <div class="d-flex flex-wrap gap-2 nt-touch">
                <?php if ($puedeCobrar): ?>
                    <a class="btn btn-success" href="<?php echo APP_URL; ?>cobroForm/?nadador=<?php echo $id; ?>"><i class="fas fa-cash-register me-1"></i> Cobrar</a>
                <?php endif; ?>
                <?php if (puede_editar('nadadorList')): ?>
                    <?php echo ds_boton('editar', 'Editar', ['href' => APP_URL . 'nadadorForm/?id=' . $id, 'estilo' => 'outline-secondary']); ?>
                <?php endif; ?>
            </div>
        </div>
        <dl class="nt-datos">
            <div><dt>Identificación</dt><dd><?php echo $h(($n['nadador_tipoidentificacion'] === 'PAS' ? 'Pasaporte ' : '') . $n['nadador_identificacion']); ?></dd></div>
            <div><dt>Nacimiento</dt><dd><?php echo $h($n['nadador_fechanacimiento']); ?></dd></div>
            <div><dt>Ingreso</dt><dd><?php echo $h($n['nadador_fechaingreso'] ?: '—'); ?></dd></div>
            <?php if ($n['nadador_celular']): ?><div><dt>Celular</dt><dd><?php echo $h($n['nadador_celular']); ?></dd></div><?php endif; ?>
            <?php if ($n['representante_nombres']): ?>
                <div><dt>Representante<?php echo $n['representante_parentesco'] ? ' (' . $h($n['representante_parentesco']) . ')' : ''; ?></dt>
                    <dd><?php echo $h($n['representante_nombres'] . ' ' . $n['representante_apellidos']); ?>
                        <?php echo ds_botones_contacto($n['representante_celular']); ?></dd></div>
            <?php endif; ?>
            <?php if ($n['nadador_emergencia_nombre']): ?>
                <div><dt>Emergencia</dt><dd><?php echo $h($n['nadador_emergencia_nombre']); ?> <?php echo $h($n['nadador_emergencia_telefono'] ?: ''); ?></dd></div>
            <?php endif; ?>
            <?php if ($autorizaciones): $primera = min(array_column($autorizaciones, 'consent_fecha')); ?>
                <div><dt>Inscripción online · LOPDP</dt>
                    <dd><span class="nt-sub mb-1"><?php echo $h(date('d/m/Y H:i', strtotime($primera))); ?></span>
                        <?php foreach (['DATOS' => 'Datos', 'SALUD' => 'Salud', 'IMAGEN' => 'Imagen'] as $tipo => $texto): if (!isset($autorizaciones[$tipo])) continue; $si = $autorizaciones[$tipo]['consent_otorgado'] === 'S'; ?>
                            <span class="badge rounded-pill <?php echo $si ? 'text-bg-success' : 'text-bg-warning'; ?>" title="<?php echo $si ? 'Autorizado' : 'No autorizado'; ?>">
                                <i class="fas <?php echo $si ? 'fa-check' : 'fa-ban'; ?> me-1" aria-hidden="true"></i><?php echo $texto; ?><span class="visually-hidden"><?php echo $si ? ' autorizado' : ' no autorizado'; ?></span></span>
                        <?php endforeach; ?>
                    </dd></div>
            <?php endif; ?>
        </dl>
    </div>
</div>

<div class="row">
<div class="col-xl-6 mb-3">
    <!-- Cursos -->
    <div class="card mb-3">
        <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-chalkboard-teacher me-1"></i> Cursos</h3></div>
        <ul class="list-group list-group-flush">
            <?php if (!$inscripciones): ?><li class="list-group-item text-muted">No está inscrito en ningún curso.</li><?php endif; ?>
            <?php foreach ($inscripciones as $i): $activa = $i['inscripcion_estado'] === 'A'; ?>
                <li class="list-group-item d-flex justify-content-between gap-2 align-items-center <?php echo $activa ? '' : 'text-muted'; ?>">
                    <div>
                        <strong><?php echo $h($i['curso_nombre']); ?></strong>
                        <span class="nt-sub"><?php echo $h(natacionController::horarioTexto($i['horario'])); ?><?php echo $i['instructor_nombre'] ? ' · ' . $h($i['instructor_nombre']) : ''; ?></span>
                        <span class="nt-sub">Desde <?php echo $h($i['inscripcion_desde']); ?><?php echo $i['inscripcion_hasta'] ? ' hasta ' . $h($i['inscripcion_hasta']) : ''; ?>
                            · <?php echo natacionController::dinero2($i['inscripcion_valor']); ?>/mes</span>
                    </div>
                    <?php if ($activa && $puedeInscribir): ?>
                        <form class="FormNatacion" method="POST" data-confirmar="Se retira hoy del curso. Se le cobra hasta este mes inclusive.">
                            <input type="hidden" name="modulo_natacion" value="retirarInscripcion">
                            <input type="hidden" name="inscripcion_id" value="<?php echo (int)$i['inscripcion_id']; ?>">
                            <input type="hidden" name="volver" value="ficha">
                            <button class="btn btn-sm btn-outline-danger" title="Retirar del curso"><i class="fas fa-user-minus"></i></button>
                        </form>
                    <?php elseif (!$activa): ?>
                        <span class="badge text-bg-secondary">Retirado</span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if ($puedeInscribir): ?>
        <div class="card-body border-top">
            <?php if (!$cursosDisp): ?>
                <p class="text-muted mb-0">No hay más cursos activos en su piscina.</p>
            <?php else: ?>
            <form class="FormNatacion nt-form" method="POST">
                <input type="hidden" name="modulo_natacion" value="inscribirNadador">
                <input type="hidden" name="inscripcion_nadadorid" value="<?php echo $id; ?>">
                <input type="hidden" name="volver" value="ficha">
                <div class="row g-2 align-items-end">
                    <div class="col-12 col-xxl-6">
                        <label class="form-label" for="insCurso">Inscribir en</label>
                        <select class="form-select" id="insCurso" name="inscripcion_cursoid" required>
                            <option value="">Seleccione el curso…</option>
                            <?php foreach ($cursosDisp as $c): $lleno = (int)$c['curso_cupo'] > 0 && (int)$c['inscritos'] >= (int)$c['curso_cupo']; ?>
                                <option value="<?php echo (int)$c['curso_id']; ?>" <?php echo $lleno ? 'disabled' : ''; ?>>
                                    <?php echo $h($c['curso_nombre'] . ' · ' . natacionController::dinero2($c['curso_valor_mensual']) . ($lleno ? ' · sin cupo' : '')); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-xxl-3">
                        <label class="form-label" for="insDesde">Desde</label>
                        <input type="date" class="form-control" id="insDesde" name="inscripcion_desde" required value="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div class="col-6 col-xxl-3">
                        <label class="form-label" for="insValor">Mensualidad $</label>
                        <input class="form-control" id="insValor" name="inscripcion_valor" inputmode="decimal" placeholder="La del curso" pattern="\d+([.,]\d{1,2})?" title="Vacío: la mensualidad del curso. Otro valor: beca o descuento pactado.">
                    </div>
                    <div class="col-12 text-end"><button class="btn btn-primary"><i class="fas fa-user-plus me-1"></i> Inscribir</button></div>
                </div>
            </form>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Plan de uso -->
    <div class="card">
        <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-water me-1"></i> Plan de uso de la piscina</h3></div>
        <div class="card-body">
            <?php if ($planActivo): ?>
                <div class="d-flex justify-content-between align-items-center gap-2">
                    <div><strong><?php echo $h($planActivo['plan_nombre']); ?></strong>
                        <span class="nt-sub">Desde <?php echo $h($planActivo['plan_desde']); ?> · <?php echo natacionController::dinero2($planActivo['plan_valor']); ?>/mes</span></div>
                    <?php if ($puedePlan): ?>
                    <form class="FormNatacion" method="POST" data-confirmar="El plan termina hoy. Se le cobra hasta este mes inclusive.">
                        <input type="hidden" name="modulo_natacion" value="finalizarPlan">
                        <input type="hidden" name="plan_id" value="<?php echo (int)$planActivo['plan_id']; ?>">
                        <button class="btn btn-sm btn-outline-danger"><i class="fas fa-stop-circle me-1"></i> Finalizar</button>
                    </form>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <p class="text-muted">Sin plan de uso mensual.</p>
                <?php if ($puedePlan && $tarifasMen): ?>
                <form class="FormNatacion nt-form" method="POST">
                    <input type="hidden" name="modulo_natacion" value="asignarPlan">
                    <input type="hidden" name="plan_nadadorid" value="<?php echo $id; ?>">
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-xxl-6">
                            <label class="form-label" for="planTarifa">Plan</label>
                            <select class="form-select" id="planTarifa" name="plan_tarifaid" required>
                                <?php foreach ($tarifasMen as $t): ?><option value="<?php echo (int)$t['tarifa_id']; ?>"><?php echo $h($t['tarifa_nombre'] . ' · ' . natacionController::dinero2($t['tarifa_valor'])); ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-xxl-3">
                            <label class="form-label" for="planDesde">Desde</label>
                            <input type="date" class="form-control" id="planDesde" name="plan_desde" required value="<?php echo date('Y-m-d'); ?>">
                        </div>
                        <div class="col-6 col-xxl-3">
                            <label class="form-label" for="planValor">Mensualidad $</label>
                            <input class="form-control" id="planValor" name="plan_valor" inputmode="decimal" placeholder="La de la tarifa" pattern="\d+([.,]\d{1,2})?">
                        </div>
                        <div class="col-12 text-end"><button class="btn btn-primary"><i class="fas fa-plus me-1"></i> Asignar plan</button></div>
                    </div>
                </form>
                <?php elseif ($puedePlan): ?>
                    <p class="small mb-0">La piscina no tiene tarifas de uso mensual: créelas en <a href="<?php echo APP_URL; ?>piscinaForm/?id=<?php echo (int)$n['nadador_piscinaid']; ?>">Piscinas y tarifas</a>.</p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="col-xl-6 mb-3">
    <!-- Estado de cuenta -->
    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h3 class="card-title mb-0"><i class="fas fa-file-invoice-dollar me-1"></i> Por cobrar</h3>
            <?php if ($saldoTotal > 0): ?><span class="badge text-bg-danger fs-6"><?php echo natacionController::dinero2($saldoTotal); ?></span><?php endif; ?>
        </div>
        <?php if (!$cuenta): ?>
            <div class="card-body text-success"><i class="fas fa-check-circle me-1"></i> Está al día.</div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table nt-tabla mb-0">
                <thead><tr><th>Mes</th><th>Concepto</th><th class="text-end">Valor</th><th class="text-end">Abonado</th><th class="text-end">Saldo</th></tr></thead>
                <tbody>
                <?php foreach ($cuenta as $c): ?>
                    <tr>
                        <td class="nt-principal"><strong><?php echo $h(ucfirst($c['mes'])); ?></strong></td>
                        <td data-label="Concepto"><?php echo $h(($c['tipo'] === 'CUR' ? 'Curso ' : 'Uso · ') . $c['concepto']); ?></td>
                        <td data-label="Valor" class="nt-num"><?php echo natacionController::dinero2($c['valor']); ?></td>
                        <td data-label="Abonado" class="nt-num"><?php echo $c['pagado'] > 0 ? natacionController::dinero2($c['pagado']) : '—'; ?></td>
                        <td data-label="Saldo" class="nt-num text-danger fw-bold"><?php echo natacionController::dinero2($c['saldo']); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <?php if ($recibos): ?>
    <div class="card">
        <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-receipt me-1"></i> Últimos recibos</h3></div>
        <ul class="list-group list-group-flush">
            <?php foreach ($recibos as $r): ?>
                <li class="list-group-item d-flex justify-content-between gap-2 <?php echo $r['recibo_estado'] === 'A' ? 'text-decoration-line-through text-muted' : ''; ?>">
                    <div><a href="<?php echo APP_URL; ?>reciboVer/?id=<?php echo (int)$r['recibo_id']; ?>">Nº <?php echo cajaController::numeroRecibo($r['recibo_numero']); ?></a>
                        · <?php echo $h($r['recibo_fecha']); ?>
                        <span class="nt-sub"><?php echo $h($r['detalle']); ?></span></div>
                    <strong class="nt-num"><?php echo natacionController::dinero2($r['recibo_total']); ?></strong>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
</div>
</div>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
