<?php
/*
| Representantes de los nadadores menores de edad.
| Se ven los que representan a nadadores de las sedes del usuario (y los
| que aún no representan a ninguno).
*/

use natacion\controllers\natacionController;

$insNatacion    = new natacionController();
$tituloVista    = 'Representantes';
$vistaActual    = 'representanteList';
$representantes = $insNatacion->representantes();
$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');

require __DIR__ . '/inc/layout-top.php';
?>
<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h3 class="card-title mb-0"><?php echo count($representantes); ?> representante<?php echo count($representantes) === 1 ? '' : 's'; ?></h3>
        <?php if (puede_crear('representanteList')): ?>
            <?php echo ds_boton('nuevo', 'Nuevo representante', ['href' => APP_URL . 'representanteForm/', 'estilo' => 'primary', 'class' => 'btn-sm']); ?>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (!$representantes): ?>
            <div class="nt-vacio"><i class="fas fa-user-friends fa-2x mb-2 d-block"></i>
                Todavía no hay representantes. Se registran solos al crear la ficha de un nadador menor de edad.</div>
        <?php else: ?>
        <div class="nt-barra">
            <div class="nt-buscar" role="search"><i class="fas fa-search"></i>
                <input type="search" class="form-control form-control-sm" placeholder="Nombre, cédula, celular o nadador…" data-filtrar="#ntRepresentantes" data-contador="#ntRepContador" data-nombre="representantes" aria-label="Filtrar representantes">
            </div>
        </div>
        <div class="table-responsive">
            <table class="table nt-tabla mb-0" id="ntRepresentantes">
                <thead><tr><th>Representante</th><th>Identificación</th><th>Contacto</th><th>Representa a</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($representantes as $r): ?>
                    <tr class="<?php echo $r['representante_estado'] === 'A' ? '' : 'is-inactivo'; ?>"
                        data-buscar="<?php echo $h(implode(' ', [$r['representante_nombres'], $r['representante_apellidos'], $r['representante_identificacion'], $r['representante_celular'], $r['nombres_nadadores']])); ?>">
                        <td class="nt-principal"><strong><?php echo $h($r['representante_nombres'] . ' ' . $r['representante_apellidos']); ?></strong>
                            <span class="nt-sub"><?php echo $h($r['representante_parentesco'] ?: ''); ?></span></td>
                        <td data-label="Identificación"><code><?php echo $h($r['representante_identificacion']); ?></code></td>
                        <td data-label="Contacto"><?php echo $h($r['representante_celular'] ?: '—'); ?>
                            <?php if ($r['representante_correo']): ?><span class="nt-sub"><?php echo $h($r['representante_correo']); ?></span><?php endif; ?></td>
                        <td data-label="Representa a"><?php echo $r['nombres_nadadores'] ? $h($r['nombres_nadadores']) : '<span class="text-muted">—</span>'; ?></td>
                        <td data-label="Estado"><span class="badge text-bg-<?php echo $r['representante_estado'] === 'A' ? 'success' : 'secondary'; ?>"><?php echo $r['representante_estado'] === 'A' ? 'Activo' : 'Inactivo'; ?></span></td>
                        <td class="nt-acciones">
                            <?php echo ds_boton_fila(puede_editar('representanteList') ? 'editar' : 'ver', puede_editar('representanteList') ? 'Editar' : 'Ver', ['href' => APP_URL . 'representanteForm/?id=' . (int)$r['representante_id']]); ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr class="nt-sin-resultados" hidden><td colspan="6" class="nt-vacio">Ningún representante coincide con el filtro.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="nt-contador" id="ntRepContador"></div>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
