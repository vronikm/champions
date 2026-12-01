<?php
/* Configuración › Instructores de natación. */

use natacion\controllers\natacionController;

$insNatacion  = new natacionController();
$tituloVista  = 'Instructores';
$vistaActual  = 'instructorList';
$instructores = $insNatacion->instructores();
$activos      = count(array_filter($instructores, static fn ($i) => $i['instructor_estado'] === 'A'));
$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');

require __DIR__ . '/inc/layout-top.php';
?>
<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h3 class="card-title mb-0"><?php echo $activos; ?> instructor<?php echo $activos === 1 ? '' : 'es'; ?> activo<?php echo $activos === 1 ? '' : 's'; ?></h3>
        <?php if (puede_crear('instructorList')): ?>
            <?php echo ds_boton('nuevo', 'Nuevo instructor', ['href' => APP_URL . 'instructorForm/', 'estilo' => 'primary', 'class' => 'btn-sm']); ?>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (!$instructores): ?>
            <div class="nt-vacio"><i class="fas fa-user-tie fa-2x mb-2 d-block"></i>Todavía no hay instructores registrados.</div>
        <?php else: ?>
        <div class="nt-barra">
            <div class="nt-buscar" role="search"><i class="fas fa-search"></i>
                <input type="search" class="form-control form-control-sm" placeholder="Filtrar…" data-filtrar="#ntInstructores" data-contador="#ntInstContador" data-nombre="instructores" aria-label="Filtrar instructores">
            </div>
        </div>
        <div class="table-responsive">
            <table class="table nt-tabla mb-0" id="ntInstructores">
                <thead><tr><th>Instructor</th><th>Identificación</th><th>Sede</th><th>Especialidad</th><th>Contacto</th><th>Cursos</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($instructores as $i): ?>
                    <tr class="<?php echo $i['instructor_estado'] === 'A' ? '' : 'is-inactivo'; ?>"
                        data-buscar="<?php echo $h($i['instructor_nombre'] . ' ' . $i['instructor_identificacion'] . ' ' . $i['instructor_especialidad'] . ' ' . $i['sede_nombre']); ?>">
                        <td class="nt-principal"><strong><?php echo $h($i['instructor_nombre']); ?></strong></td>
                        <td data-label="Identificación"><code><?php echo $h($i['instructor_identificacion']); ?></code></td>
                        <td data-label="Sede"><?php echo $h($i['sede_nombre']); ?></td>
                        <td data-label="Especialidad"><?php echo $h($i['instructor_especialidad'] ?: '—'); ?></td>
                        <td data-label="Contacto"><?php echo $h($i['instructor_celular'] ?: '—'); ?></td>
                        <td data-label="Cursos"><?php echo (int)$i['cursos']; ?></td>
                        <td data-label="Estado"><span class="badge text-bg-<?php echo $i['instructor_estado'] === 'A' ? 'success' : 'secondary'; ?>"><?php echo $i['instructor_estado'] === 'A' ? 'Activo' : 'Inactivo'; ?></span></td>
                        <td class="nt-acciones">
                            <?php echo ds_boton_fila(puede_editar('instructorList') ? 'editar' : 'ver', puede_editar('instructorList') ? 'Editar' : 'Ver', ['href' => APP_URL . 'instructorForm/?id=' . (int)$i['instructor_id']]); ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr class="nt-sin-resultados" hidden><td colspan="8" class="nt-vacio">Ningún instructor coincide con el filtro.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="nt-contador" id="ntInstContador"></div>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
