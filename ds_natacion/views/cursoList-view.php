<?php
/* Cursos de natación: horario, instructor, cupo y mensualidad. */

use natacion\controllers\natacionController;

$insNatacion = new natacionController();
$tituloVista = 'Cursos';
$vistaActual = 'cursoList';
$cursos      = $insNatacion->cursos();
$activos     = count(array_filter($cursos, static fn ($c) => $c['curso_estado'] === 'A'));
$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');

require __DIR__ . '/inc/layout-top.php';
?>
<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h3 class="card-title mb-0"><?php echo $activos; ?> curso<?php echo $activos === 1 ? '' : 's'; ?> activo<?php echo $activos === 1 ? '' : 's'; ?></h3>
        <?php if (puede_crear('cursoList')): ?>
            <?php echo ds_boton('nuevo', 'Nuevo curso', ['href' => APP_URL . 'cursoForm/', 'estilo' => 'primary', 'class' => 'btn-sm']); ?>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (!$cursos): ?>
            <div class="nt-vacio"><i class="fas fa-chalkboard-teacher fa-2x mb-2 d-block"></i>Todavía no hay cursos.</div>
        <?php else: ?>
        <div class="nt-barra">
            <div class="nt-chips" role="group" aria-label="Mostrar">
                <button type="button" class="btn btn-sm nt-chip is-activo" data-chip="A" data-para="#ntCursos" aria-pressed="true">Activos <span><?php echo $activos; ?></span></button>
                <button type="button" class="btn btn-sm nt-chip" data-chip="I" data-para="#ntCursos" aria-pressed="false">Inactivos <span><?php echo count($cursos) - $activos; ?></span></button>
            </div>
            <div class="nt-buscar" role="search"><i class="fas fa-search"></i>
                <input type="search" class="form-control form-control-sm" placeholder="Curso, instructor o nivel…" data-filtrar="#ntCursos" data-contador="#ntCurContador" data-nombre="cursos" aria-label="Filtrar cursos">
            </div>
        </div>
        <div class="table-responsive">
            <table class="table nt-tabla mb-0" id="ntCursos">
                <thead><tr><th>Curso</th><th>Horario</th><th>Instructor</th><th>Edades</th><th>Inscritos</th><th class="text-end">Mensualidad</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($cursos as $c):
                    $cupo = (int)$c['curso_cupo']; $ins = (int)$c['inscritos'];
                    $edades = $c['curso_edad_min'] === null && $c['curso_edad_max'] === null ? 'Todas'
                        : ($c['curso_edad_min'] ?? 0) . ' – ' . ($c['curso_edad_max'] ?? '∞') . ' años'; ?>
                    <tr class="<?php echo $c['curso_estado'] === 'A' ? '' : 'is-inactivo'; ?>" data-grupo="<?php echo $c['curso_estado'] === 'A' ? 'A' : 'I'; ?>"
                        data-buscar="<?php echo $h(implode(' ', [$c['curso_nombre'], $c['instructor_nombre'], NATACION_NIVELES[$c['curso_nivel']] ?? '', $c['piscina_nombre']])); ?>">
                        <td class="nt-principal"><a href="<?php echo APP_URL; ?>cursoInscritos/?id=<?php echo (int)$c['curso_id']; ?>"><strong><?php echo $h($c['curso_nombre']); ?></strong></a>
                            <span class="nt-sub"><?php echo $h((NATACION_NIVELES[$c['curso_nivel']] ?? '') . ' · ' . $c['piscina_nombre']); ?></span></td>
                        <td data-label="Horario"><?php echo $c['horario'] ? $h(natacionController::horarioTexto($c['horario'])) : '<span class="text-warning">Sin horario</span>'; ?></td>
                        <td data-label="Instructor"><?php echo $h($c['instructor_nombre'] ?: '—'); ?></td>
                        <td data-label="Edades"><?php echo $h($edades); ?></td>
                        <td data-label="Inscritos">
                            <?php echo $ins; ?><?php echo $cupo ? ' / ' . $cupo : ''; ?>
                            <?php if ($cupo && $ins >= $cupo): ?><span class="badge text-bg-warning ms-1">Lleno</span><?php endif; ?>
                        </td>
                        <td data-label="Mensualidad" class="nt-num"><?php echo natacionController::dinero2($c['curso_valor_mensual']); ?></td>
                        <td class="nt-acciones">
                            <?php echo ds_boton_fila('detalle', 'Inscritos', ['href' => APP_URL . 'cursoInscritos/?id=' . (int)$c['curso_id']]); ?>
                            <?php if (puede_editar('cursoList')): ?>
                                <?php echo ds_boton_fila('editar', 'Editar curso', ['href' => APP_URL . 'cursoForm/?id=' . (int)$c['curso_id']]); ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr class="nt-sin-resultados" hidden><td colspan="7" class="nt-vacio">Ningún curso coincide con el filtro.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="nt-contador" id="ntCurContador"></div>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
