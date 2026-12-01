<?php
/*
| Configuración › Piscinas y tarifas.
| Cada piscina está en una sede; sus tarifas (entrada, uso mensual,
| inscripción) se administran en su ficha (piscinaForm).
*/

use natacion\controllers\natacionController;

$insNatacion = new natacionController();
$tituloVista = 'Piscinas y tarifas';
$vistaActual = 'piscinaList';
$piscinas    = $insNatacion->piscinas();
$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');

require __DIR__ . '/inc/layout-top.php';
?>
<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h3 class="card-title mb-0"><?php echo count($piscinas); ?> piscina<?php echo count($piscinas) === 1 ? '' : 's'; ?></h3>
        <?php if (puede_crear('piscinaList')): ?>
            <?php echo ds_boton('nuevo', 'Nueva piscina', ['href' => APP_URL . 'piscinaForm/', 'estilo' => 'primary', 'class' => 'btn-sm']); ?>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (!$piscinas): ?>
            <div class="nt-vacio">
                <i class="fas fa-water fa-2x mb-2 d-block"></i>
                Todavía no hay piscinas. Cree la primera para registrar nadadores, cursos y tarifas.
            </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table nt-tabla mb-0">
                <thead><tr><th>Piscina</th><th>Sede</th><th>Carriles</th><th>Capacidad</th><th>Nadadores</th><th>Cursos</th><th>Tarifas</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($piscinas as $p): ?>
                    <tr class="<?php echo $p['piscina_estado'] === 'A' ? '' : 'is-inactivo'; ?>">
                        <td class="nt-principal"><strong><?php echo $h($p['piscina_nombre']); ?></strong>
                            <span class="nt-sub"><?php echo $h($p['piscina_tipo'] ?: ''); ?></span></td>
                        <td data-label="Sede"><?php echo $h($p['sede_nombre']); ?></td>
                        <td data-label="Carriles"><?php echo $p['piscina_carriles'] ? (int)$p['piscina_carriles'] : '—'; ?></td>
                        <td data-label="Capacidad"><?php echo $p['piscina_capacidad'] ? (int)$p['piscina_capacidad'] . ' personas' : '—'; ?></td>
                        <td data-label="Nadadores"><?php echo (int)$p['nadadores']; ?></td>
                        <td data-label="Cursos"><?php echo (int)$p['cursos']; ?></td>
                        <td data-label="Tarifas">
                            <?php if ((int)$p['tarifas'] === 0): ?><span class="badge text-bg-warning">Sin tarifas</span>
                            <?php else: echo (int)$p['tarifas']; endif; ?>
                        </td>
                        <td data-label="Estado"><span class="badge text-bg-<?php echo $p['piscina_estado'] === 'A' ? 'success' : 'secondary'; ?>"><?php echo $p['piscina_estado'] === 'A' ? 'Activa' : 'Inactiva'; ?></span></td>
                        <td class="nt-acciones">
                            <?php echo ds_boton_fila(puede_editar('piscinaList') ? 'editar' : 'ver', puede_editar('piscinaList') ? 'Editar y ver tarifas' : 'Ver', ['href' => APP_URL . 'piscinaForm/?id=' . (int)$p['piscina_id']]); ?>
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
