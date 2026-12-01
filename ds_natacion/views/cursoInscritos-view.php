<?php
/*
| Un curso y sus inscritos. Desde aquí se inscribe y se retira.
| La lista sirve también en el borde de la piscina: en el teléfono cada
| nadador es una ficha, con su alerta médica y el contacto del
| representante a un toque.
*/

use natacion\controllers\natacionController;

$insNatacion = new natacionController();
$id    = (int)($_GET['id'] ?? 0);
$curso = $insNatacion->curso($id);
if (!$curso) { header('Location: ' . APP_URL . 'cursoList/'); exit; }

$inscritos  = $insNatacion->inscritosCurso($id);
$horario    = $insNatacion->horariosCurso($id);
$puede      = puede_editar('cursoList') && $curso['curso_estado'] === 'A';
$cupo       = (int)$curso['curso_cupo'];
$activos    = (int)$curso['inscritos'];
$lleno      = $cupo > 0 && $activos >= $cupo;
$yaInscritos = array_map('intval', array_column(array_filter($inscritos, static fn ($i) => $i['inscripcion_estado'] === 'A'), 'inscripcion_nadadorid'));
$candidatos = $puede && !$lleno
    ? array_values(array_filter($insNatacion->nadadoresParaBuscar((int)$curso['curso_piscinaid']), static fn ($n) => !in_array((int)$n['id'], $yaInscritos, true)))
    : [];

$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
$tituloVista = $h($curso['curso_nombre']);
$vistaActual = 'cursoList';

require __DIR__ . '/inc/layout-top.php';
?>
<div class="card mb-3">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between gap-2">
            <dl class="nt-datos flex-grow-1 mb-0">
                <div><dt>Piscina</dt><dd><?php echo $h($curso['piscina_nombre']); ?></dd></div>
                <div><dt>Nivel</dt><dd><?php echo $h(NATACION_NIVELES[$curso['curso_nivel']] ?? ''); ?></dd></div>
                <div><dt>Instructor</dt><dd><?php echo $h($curso['instructor_nombre'] ?: 'Sin asignar'); ?></dd></div>
                <div><dt>Mensualidad</dt><dd><?php echo natacionController::dinero2($curso['curso_valor_mensual']); ?></dd></div>
                <div><dt>Inscritos</dt><dd><?php echo $activos . ($cupo ? ' de ' . $cupo : ''); ?> <?php if ($lleno): ?><span class="badge text-bg-warning">Lleno</span><?php endif; ?></dd></div>
                <div><dt>Horario</dt><dd>
                    <?php if (!$horario): ?><span class="text-warning">Sin horario</span><?php endif; ?>
                    <?php foreach ($horario as $f): ?>
                        <span class="d-block"><?php echo $h(NATACION_DIAS[(int)$f['horario_dia']] . ' ' . $f['inicio'] . '–' . $f['fin'] . ($f['horario_carril'] ? ' · carril ' . $f['horario_carril'] : '')); ?></span>
                    <?php endforeach; ?></dd></div>
            </dl>
            <?php if (puede_editar('cursoList')): ?>
                <div><?php echo ds_boton('editar', 'Editar curso', ['href' => APP_URL . 'cursoForm/?id=' . $id, 'estilo' => 'outline-secondary']); ?></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($puede): ?>
<div class="card mb-3">
    <div class="card-body">
        <?php if ($lleno): ?>
            <p class="mb-0 text-warning"><i class="fas fa-exclamation-triangle me-1"></i> El curso tiene todos sus cupos ocupados.</p>
        <?php elseif (!$candidatos): ?>
            <p class="mb-0 text-muted">No hay más nadadores activos de esta piscina para inscribir. <a href="<?php echo APP_URL; ?>nadadorForm/">Registrar un nadador</a></p>
        <?php else: ?>
        <form class="FormNatacion nt-form" method="POST">
            <input type="hidden" name="modulo_natacion" value="inscribirNadador">
            <input type="hidden" name="inscripcion_cursoid" value="<?php echo $id; ?>">
            <div class="row g-2 align-items-end">
                <div class="col-md-6">
                    <label class="form-label" for="insNadador">Inscribir a</label>
                    <input class="form-control" list="ntCandidatos" id="insNadadorTexto" placeholder="Escriba el nombre o la cédula…" autocomplete="off">
                    <datalist id="ntCandidatos">
                        <?php foreach ($candidatos as $n): ?>
                            <option data-id="<?php echo (int)$n['id']; ?>" value="<?php echo $h($n['nombre'] . ' · ' . $n['ident']); ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                    <input type="hidden" name="inscripcion_nadadorid" id="insNadador" required>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="insDesde">Desde</label>
                    <input type="date" class="form-control" id="insDesde" name="inscripcion_desde" required value="<?php echo date('Y-m-d'); ?>">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="insValor">Mensualidad $</label>
                    <input class="form-control" id="insValor" name="inscripcion_valor" inputmode="decimal" pattern="\d+([.,]\d{1,2})?" placeholder="<?php echo number_format((float)$curso['curso_valor_mensual'], 2, '.', ''); ?>" title="Vacío: la del curso. Otro valor: beca o descuento pactado.">
                </div>
                <div class="col-12 text-end"><button class="btn btn-primary"><i class="fas fa-user-plus me-1"></i> Inscribir</button></div>
            </div>
        </form>
        <script>
        document.addEventListener('DOMContentLoaded', function () {
            var t = document.getElementById('insNadadorTexto'), oculto = document.getElementById('insNadador');
            t.addEventListener('input', function () {
                var o = Array.prototype.filter.call(document.querySelectorAll('#ntCandidatos option'), function (x) { return x.value === t.value; })[0];
                oculto.value = o ? o.getAttribute('data-id') : '';
                t.classList.toggle('is-valid', !!o);
            });
            t.form.addEventListener('submit', function (e) {
                if (!oculto.value) { e.preventDefault(); e.stopImmediatePropagation(); Swal.fire({ icon: 'warning', title: 'Elija un nadador', text: 'Escriba y elija un nadador de la lista.' }); }
            }, true);
        });
        </script>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h3 class="card-title mb-0">Nadadores inscritos</h3></div>
    <div class="card-body">
        <?php if (!$inscritos): ?>
            <div class="nt-vacio">Este curso todavía no tiene inscripciones.</div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table nt-tabla mb-0">
                <thead><tr><th>Nadador</th><th>Edad</th><th>Desde</th><th class="text-end">Mensualidad</th><th>Contacto</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($inscritos as $i): $activa = $i['inscripcion_estado'] === 'A'; $tel = $i['representante_celular'] ?: $i['nadador_celular']; ?>
                    <tr class="<?php echo $activa ? '' : 'is-inactivo'; ?>">
                        <td class="nt-principal">
                            <a href="<?php echo APP_URL; ?>nadadorFicha/?id=<?php echo (int)$i['inscripcion_nadadorid']; ?>"><strong><?php echo $h($i['nadador']); ?></strong></a>
                            <?php if ($i['nadador_condicion_medica']): ?><i class="fas fa-notes-medical nt-alerta-medica ms-1" title="<?php echo $h($i['nadador_condicion_medica']); ?>"></i><?php endif; ?>
                        </td>
                        <td data-label="Edad"><?php echo (int)natacionController::edad($i['nadador_fechanacimiento']); ?> años</td>
                        <td data-label="Desde"><?php echo $h($i['inscripcion_desde']); ?><?php echo $i['inscripcion_hasta'] ? ' → ' . $h($i['inscripcion_hasta']) : ''; ?></td>
                        <td data-label="Mensualidad" class="nt-num"><?php echo natacionController::dinero2($i['inscripcion_valor']); ?></td>
                        <td data-label="Contacto"><?php echo $tel ? '<a href="tel:' . $h(preg_replace('/[^\d+]/', '', $tel)) . '">' . $h($tel) . '</a>' : '—'; ?></td>
                        <td data-label="Estado"><span class="badge text-bg-<?php echo $activa ? 'success' : 'secondary'; ?>"><?php echo $activa ? 'Activa' : 'Retirado'; ?></span></td>
                        <td class="nt-acciones">
                            <?php if ($activa && $puede): ?>
                            <form class="FormNatacion" method="POST" data-confirmar="Se retira hoy del curso. Se le cobra hasta este mes inclusive; lo pagado se conserva.">
                                <input type="hidden" name="modulo_natacion" value="retirarInscripcion">
                                <input type="hidden" name="inscripcion_id" value="<?php echo (int)$i['inscripcion_id']; ?>">
                                <button class="btn btn-sm btn-outline-danger" title="Retirar del curso" aria-label="Retirar a <?php echo $h($i['nadador']); ?>"><i class="fas fa-user-minus"></i></button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
