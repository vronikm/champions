<?php
/*
| Nadadores: alumnos de cursos y clientes con plan de uso.
| Filtro sobre la tabla sin recargar, atajos por situación, y en el
| teléfono cada nadador es una ficha. No se listan datos médicos ni de
| contacto del menor: sólo lo necesario para encontrarlo (LOPDP,
| minimización); el resto está en su ficha.
*/

use natacion\controllers\natacionController;

$insNatacion = new natacionController();
$tituloVista = 'Nadadores';
$vistaActual = 'nadadorList';
$nadadores   = $insNatacion->nadadores();
$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');

$cuenta = ['activo' => 0, 'curso' => 0, 'plan' => 0, 'menor' => 0, 'inactivo' => 0];
foreach ($nadadores as &$n) {
    $n['edad'] = natacionController::edad($n['nadador_fechanacimiento']);
    $g = [];
    if ($n['nadador_estado'] === 'A') {
        $g[] = 'activo';
        if ($n['cursos']) $g[] = 'curso';
        if ($n['plan']) $g[] = 'plan';
        if ($n['edad'] !== null && $n['edad'] < NATACION_MAYORIA_EDAD) $g[] = 'menor';
    } else {
        $g[] = 'inactivo';
    }
    foreach ($g as $x) $cuenta[$x]++;
    $n['grupos'] = implode(' ', $g);
}
unset($n);

require __DIR__ . '/inc/layout-top.php';
?>
<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h3 class="card-title mb-0"><?php echo $cuenta['activo']; ?> nadador<?php echo $cuenta['activo'] === 1 ? '' : 'es'; ?> activo<?php echo $cuenta['activo'] === 1 ? '' : 's'; ?></h3>
        <?php if (puede_crear('nadadorList')): ?>
            <?php echo ds_boton('nuevo', 'Nuevo nadador', ['href' => APP_URL . 'nadadorForm/', 'estilo' => 'primary', 'class' => 'btn-sm']); ?>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (!$nadadores): ?>
            <div class="nt-vacio"><i class="fas fa-swimmer fa-2x mb-2 d-block"></i>Todavía no hay nadadores registrados.</div>
        <?php else: ?>
        <div class="nt-barra">
            <div class="nt-chips" role="group" aria-label="Mostrar">
                <button type="button" class="btn btn-sm nt-chip is-activo" data-chip="activo" data-para="#ntNadadores" aria-pressed="true">Activos <span><?php echo $cuenta['activo']; ?></span></button>
                <button type="button" class="btn btn-sm nt-chip" data-chip="curso" data-para="#ntNadadores" aria-pressed="false"><i class="fas fa-chalkboard-teacher"></i> En curso <span><?php echo $cuenta['curso']; ?></span></button>
                <button type="button" class="btn btn-sm nt-chip" data-chip="plan" data-para="#ntNadadores" aria-pressed="false"><i class="fas fa-water"></i> Con plan <span><?php echo $cuenta['plan']; ?></span></button>
                <button type="button" class="btn btn-sm nt-chip" data-chip="menor" data-para="#ntNadadores" aria-pressed="false"><i class="fas fa-child"></i> Menores <span><?php echo $cuenta['menor']; ?></span></button>
                <button type="button" class="btn btn-sm nt-chip" data-chip="inactivo" data-para="#ntNadadores" aria-pressed="false">Inactivos <span><?php echo $cuenta['inactivo']; ?></span></button>
            </div>
            <div class="nt-buscar" role="search"><i class="fas fa-search"></i>
                <input type="search" class="form-control form-control-sm" placeholder="Nombre, cédula o representante…" data-filtrar="#ntNadadores" data-contador="#ntNadContador" data-nombre="nadadores" aria-label="Filtrar nadadores">
            </div>
        </div>
        <div class="table-responsive">
            <table class="table nt-tabla mb-0" id="ntNadadores">
                <thead><tr><th>Nadador</th><th>Identificación</th><th>Edad</th><th>Nivel</th><th>Cursos / plan</th><th>Representante</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($nadadores as $n): ?>
                    <tr class="<?php echo $n['nadador_estado'] === 'A' ? '' : 'is-inactivo'; ?>" data-grupo="<?php echo $h($n['grupos']); ?>"
                        data-buscar="<?php echo $h(implode(' ', [$n['nombre'], $n['nadador_identificacion'], $n['representante'], $n['piscina_nombre']])); ?>">
                        <td class="nt-principal">
                            <a href="<?php echo APP_URL; ?>nadadorFicha/?id=<?php echo (int)$n['nadador_id']; ?>"><strong><?php echo $h($n['nombre']); ?></strong></a>
                            <?php if ($n['tiene_alerta']): ?><i class="fas fa-notes-medical nt-alerta-medica ms-1" title="Tiene una condición médica registrada"></i><?php endif; ?>
                            <span class="nt-sub"><?php echo $h($n['piscina_nombre']); ?></span>
                        </td>
                        <td data-label="Identificación"><code><?php echo $h($n['nadador_identificacion']); ?></code></td>
                        <td data-label="Edad"><?php echo $n['edad'] !== null ? (int)$n['edad'] . ' años' : '—'; ?></td>
                        <td data-label="Nivel"><?php echo $h(NATACION_NIVELES[$n['nadador_nivel']] ?? $n['nadador_nivel']); ?></td>
                        <td data-label="Cursos / plan">
                            <?php echo $n['cursos'] ? $h($n['cursos']) : ''; ?>
                            <?php if ($n['plan']): ?><span class="badge text-bg-info"><?php echo $h($n['plan']); ?></span><?php endif; ?>
                            <?php if (!$n['cursos'] && !$n['plan']): ?><span class="text-muted">—</span><?php endif; ?>
                        </td>
                        <td data-label="Representante"><?php echo $n['representante'] ? $h($n['representante']) : '<span class="text-muted">—</span>'; ?></td>
                        <td class="nt-acciones">
                            <?php echo ds_boton_fila('ver', 'Ficha', ['href' => APP_URL . 'nadadorFicha/?id=' . (int)$n['nadador_id']]); ?>
                            <?php if (puede_crear('cobroForm') && $n['nadador_estado'] === 'A'): ?>
                                <?php echo ds_boton_fila('pago', 'Cobrar', ['href' => APP_URL . 'cobroForm/?nadador=' . (int)$n['nadador_id'], 'estilo' => 'outline-success']); ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr class="nt-sin-resultados" hidden><td colspan="7" class="nt-vacio">Ningún nadador coincide con el filtro.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="nt-contador" id="ntNadContador"></div>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
