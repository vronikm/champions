<?php
/*
| Representantes de los nadadores menores de edad.
| Se ven los que representan a nadadores de las sedes del usuario (y los
| que aún no representan a ninguno).
|
| 2026-12-02, como Fútbol › Representantes: el flujo es primero el
| representante y luego su nadador. Cada representante activo tiene
| «Agregar nadador», que abre la ficha del nadador con él ya puesto
| (nadadorForm/?representante=ID). En el teléfono cada fila es una ficha
| y los filtros son de un toque; «Sin nadadores» muestra a quién le falta.
*/

use natacion\controllers\natacionController;

$insNatacion    = new natacionController();
$tituloVista    = 'Representantes';
$vistaActual    = 'representanteList';
$representantes = $insNatacion->representantes();
$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');

$puedeAgregar = puede_crear('nadadorList');
$puedeEditar  = puede_editar('representanteList');

/* Grupos de cada fila para los filtros (natacion.js, data-chip). */
$cuenta = ['activo' => 0, 'sin' => 0, 'inactivo' => 0];
foreach ($representantes as &$r) {
    $r['lista'] = natacionController::listaNadadores($r['lista_nadadores']);
    $activo = $r['representante_estado'] === 'A';
    $grupos = [$activo ? 'activo' : 'inactivo'];
    if ($activo && !$r['lista']) $grupos[] = 'sin';
    foreach ($grupos as $g) $cuenta[$g]++;
    $r['grupos'] = implode(' ', $grupos);
}
unset($r);

require __DIR__ . '/inc/layout-top.php';
?>
<div class="card nt-reps">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h3 class="card-title mb-0"><?php echo count($representantes); ?> representante<?php echo count($representantes) === 1 ? '' : 's'; ?></h3>
        <?php if (puede_crear('representanteList')): ?>
            <?php echo ds_boton('nuevo', 'Nuevo representante', ['href' => APP_URL . 'representanteForm/', 'estilo' => 'primary', 'class' => 'btn-sm nt-reps__nuevo']); ?>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (!$representantes): ?>
            <div class="nt-vacio"><i class="fas fa-user-friends fa-2x mb-2 d-block" aria-hidden="true"></i>
                Todavía no hay representantes.<br>Empiece por crear al representante; después agregue a sus nadadores.</div>
        <?php else: ?>
        <div class="nt-barra">
            <div class="nt-chips nt-reps__chips" role="group" aria-label="Mostrar">
                <button type="button" class="btn btn-sm nt-chip is-activo" data-chip="activo" data-para="#ntRepresentantes" aria-pressed="true">Activos <span><?php echo $cuenta['activo']; ?></span></button>
                <button type="button" class="btn btn-sm nt-chip" data-chip="sin" data-para="#ntRepresentantes" aria-pressed="false"><i class="fas fa-user-plus" aria-hidden="true"></i> Sin nadadores <span><?php echo $cuenta['sin']; ?></span></button>
                <button type="button" class="btn btn-sm nt-chip" data-chip="inactivo" data-para="#ntRepresentantes" aria-pressed="false">Inactivos <span><?php echo $cuenta['inactivo']; ?></span></button>
                <button type="button" class="btn btn-sm nt-chip" data-chip="" data-para="#ntRepresentantes" aria-pressed="false">Todos <span><?php echo count($representantes); ?></span></button>
            </div>
            <div class="nt-buscar" role="search"><i class="fas fa-search" aria-hidden="true"></i>
                <input type="search" class="form-control form-control-sm" placeholder="Nombre, cédula, celular o nadador…" data-filtrar="#ntRepresentantes" data-contador="#ntRepContador" data-nombre="representantes" aria-label="Filtrar representantes">
            </div>
        </div>
        <div class="table-responsive">
            <table class="table nt-tabla nt-reps__tabla mb-0" id="ntRepresentantes">
                <thead><tr><th>Representante</th><th>Contacto</th><th>Nadadores</th><th><span class="visually-hidden">Acciones</span></th></tr></thead>
                <tbody>
                <?php foreach ($representantes as $r):
                    $rid    = (int)$r['representante_id'];
                    $nombre = $r['representante_nombres'] . ' ' . $r['representante_apellidos'];
                    $activo = $r['representante_estado'] === 'A';
                    $cel    = preg_replace('/\D/', '', (string)$r['representante_celular']); ?>
                    <tr class="<?php echo $activo ? '' : 'is-inactivo'; ?>" data-grupo="<?php echo $h($r['grupos']); ?>"
                        data-buscar="<?php echo $h(implode(' ', [$nombre, $r['representante_identificacion'], $r['representante_celular'], implode(' ', $r['lista'])])); ?>">
                        <td class="nt-principal">
                            <div class="nt-reps__quien">
                                <span class="nt-reps__avatar" aria-hidden="true"><?php echo $h(mb_strtoupper(mb_substr($r['representante_nombres'], 0, 1) . mb_substr($r['representante_apellidos'], 0, 1))); ?></span>
                                <span class="min-w-0">
                                    <a class="nt-reps__nombre" href="<?php echo APP_URL; ?>representanteForm/?id=<?php echo $rid; ?>"><?php echo $h($nombre); ?></a>
                                    <span class="nt-sub"><?php echo $h(trim(($r['representante_parentesco'] ? $r['representante_parentesco'] . ' · ' : '') . $r['representante_identificacion'])); ?>
                                        <?php if (!$activo): ?> · <span class="badge text-bg-secondary">Inactivo</span><?php endif; ?></span>
                                </span>
                            </div>
                        </td>
                        <td data-label="Contacto">
                            <span class="nt-reps__contacto">
                            <?php if ($cel !== ''): ?>
                                <a class="nt-reps__tel" href="tel:<?php echo $h($cel); ?>"><i class="fas fa-phone" aria-hidden="true"></i> <?php echo $h($r['representante_celular']); ?></a>
                            <?php else: ?><span class="text-muted">—</span><?php endif; ?>
                            <?php if ($r['representante_correo']): ?><span class="nt-sub nt-reps__correo"><?php echo $h($r['representante_correo']); ?></span><?php endif; ?>
                            </span>
                        </td>
                        <td data-label="Nadadores">
                            <?php if ($r['lista']): ?>
                                <span class="nt-reps__nadadores">
                                <?php foreach ($r['lista'] as $nid => $nnom): ?>
                                    <a class="nt-reps__nadador" href="<?php echo APP_URL; ?>nadadorFicha/?id=<?php echo (int)$nid; ?>"><i class="fas fa-swimmer" aria-hidden="true"></i> <?php echo $h($nnom); ?></a>
                                <?php endforeach; ?>
                                </span>
                            <?php elseif ($activo): ?>
                                <span class="nt-reps__falta"><i class="fas fa-circle-exclamation" aria-hidden="true"></i> Sin nadadores</span>
                            <?php else: ?><span class="text-muted">—</span><?php endif; ?>
                        </td>
                        <td class="nt-acciones">
                            <div class="nt-reps__botones">
                                <?php if ($puedeAgregar && $activo): ?>
                                    <a class="btn btn-sm btn-success nt-reps__agregar" href="<?php echo APP_URL; ?>nadadorForm/?representante=<?php echo $rid; ?>"
                                       title="Agregar nadador" aria-label="Agregar un nadador de <?php echo $h($nombre); ?>">
                                        <i class="fas fa-user-plus" aria-hidden="true"></i><span> Agregar nadador</span></a>
                                <?php endif; ?>
                                <?php echo ds_boton_fila($puedeEditar ? 'editar' : 'ver', $puedeEditar ? 'Editar' : 'Ver', ['href' => APP_URL . 'representanteForm/?id=' . $rid]); ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr class="nt-sin-resultados" hidden><td colspan="4" class="nt-vacio">Ningún representante coincide con el filtro.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="nt-contador" id="ntRepContador"></div>
        <?php endif; ?>
    </div>
</div>

<style>
    .nt-reps__quien { display: flex; align-items: center; gap: .65rem; min-width: 0; }
    .nt-reps__avatar { flex: none; width: 2.5rem; height: 2.5rem; border-radius: 50%; display: grid; place-items: center;
                       font-size: .9rem; font-weight: 700; background: var(--nt-acento-suave); color: var(--nt-acento); }
    [data-bs-theme="dark"] .nt-reps__avatar { color: #7dd3fc; }
    .nt-reps__nombre { font-weight: 600; color: var(--bs-emphasis-color); text-decoration: none; overflow-wrap: anywhere; }
    .nt-reps__nombre:hover { text-decoration: underline; }
    .nt-reps__tel { text-decoration: none; white-space: nowrap; }
    .nt-reps__contacto { display: flex; flex-direction: column; min-width: 0; }
    .nt-reps__correo { overflow-wrap: anywhere; }
    .nt-reps__nadadores { display: flex; flex-wrap: wrap; gap: .3rem; }
    .nt-reps__nadador { display: inline-flex; align-items: center; gap: .3rem; padding: .15rem .55rem; border-radius: 2rem; font-size: .85rem;
                        text-decoration: none; background: var(--bs-tertiary-bg); color: var(--bs-body-color); border: 1px solid var(--bs-border-color-translucent); }
    .nt-reps__nadador:hover { border-color: var(--nt-acento); }
    .nt-reps__nadador i { color: var(--nt-acento); font-size: .75rem; }
    .nt-reps__falta { color: var(--bs-warning-text-emphasis); font-size: .875rem; white-space: nowrap; }
    .nt-reps__botones { display: inline-flex; gap: .35rem; align-items: center; }
    .nt-reps__botones .btn + .btn { margin-left: 0 !important; }
    @media (min-width: 768px) and (max-width: 1199.98px) {
        .nt-reps__agregar span { display: none; }   /* sólo el icono, con su title */
    }
    /* Teléfono: ficha por representante; «Agregar nadador» ancho y a mano. */
    @media (max-width: 767.98px) {
        .nt-reps__chips { flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; width: 100%; padding-bottom: 2px; }
        .nt-reps__chips::-webkit-scrollbar { display: none; }
        .nt-reps__chips .nt-chip { flex: none; }
        .nt-reps__tabla td[data-label="Nadadores"] { align-items: flex-start; }
        .nt-reps__contacto { align-items: flex-end; }
        .nt-reps__correo { overflow-wrap: normal; word-break: normal; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%; }
        .nt-reps__nadadores { justify-content: flex-end; }
        .nt-reps__tabla td.nt-acciones { display: block; }
        .nt-reps__botones { display: flex; width: 100%; }
        .nt-reps__agregar { flex: 1 1 auto; min-height: 44px; display: inline-flex; align-items: center; justify-content: center; gap: .25rem; font-weight: 600; }
        .nt-reps__nuevo { min-height: 44px; display: inline-flex; align-items: center; }
    }
</style>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
