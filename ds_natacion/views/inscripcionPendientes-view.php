<?php
/*
| Inscripción online › Inscripciones pendientes (2026-12-02, migración 110).
|
| Como Fútbol › Inscripciones pendientes: los nadadores que llegaron por el
| formulario público y todavía no tienen curso ni plan de uso. Es la lista
| de tareas del personal: abrir la ficha, inscribirlo en un curso o darle
| un plan, y la fila sale sola de aquí (inscripcionController::pendientes).
| Lo más antiguo arriba en rojo: es a quien más se le debe una llamada.
*/

use natacion\controllers\inscripcionController;
use natacion\controllers\natacionController;

$insNatacion = new inscripcionController();
$tituloVista = 'Inscripciones pendientes';
$vistaActual = 'inscripcionPendientes';
$pendientes  = $insNatacion->pendientes();
$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');

require __DIR__ . '/inc/layout-top.php';
?>
<div class="card nt-pend">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h3 class="card-title mb-0"><?php echo count($pendientes); ?> por completar</h3>
        <?php if (usuario_tiene_permiso('inscripcionEnlace')): ?>
            <a class="btn btn-sm btn-primary nt-pend__enlace" href="<?php echo APP_URL; ?>inscripcionEnlace/"><i class="fas fa-link me-1" aria-hidden="true"></i>Generar enlace</a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (!$pendientes): ?>
            <div class="nt-vacio"><i class="fas fa-circle-check fa-2x mb-2 d-block text-success" aria-hidden="true"></i>
                No hay inscripciones online pendientes.<br>Cuando una familia llene el formulario, el nadador aparecerá aquí hasta que tenga curso o plan.</div>
        <?php else: ?>
        <p class="small text-body-secondary">Se inscribieron en línea y aún no tienen <strong>curso</strong> ni <strong>plan de uso</strong>.
            Abra su ficha para asignarlo; la fila sale sola de esta lista.</p>
        <div class="nt-barra">
            <div class="nt-buscar" role="search"><i class="fas fa-search" aria-hidden="true"></i>
                <input type="search" class="form-control form-control-sm" placeholder="Nombre, cédula o representante…" data-filtrar="#ntPendientes" data-contador="#ntPendContador" data-nombre="pendientes" aria-label="Filtrar pendientes">
            </div>
        </div>
        <div class="table-responsive">
            <table class="table nt-tabla mb-0" id="ntPendientes">
                <thead><tr><th>Nadador</th><th>Contacto</th><th>Espera</th><th><span class="visually-hidden">Acciones</span></th></tr></thead>
                <tbody>
                <?php foreach ($pendientes as $p):
                    $edad = natacionController::edad($p['nadador_fechanacimiento']);
                    $tel  = preg_replace('/\D/', '', (string)($p['representante_celular'] ?: $p['nadador_celular']));
                    $dias = (int)$p['dias_espera']; ?>
                    <tr data-buscar="<?php echo $h(implode(' ', [$p['nombre'], $p['nadador_identificacion'], $p['representante'], $p['piscina_nombre']])); ?>">
                        <td class="nt-principal">
                            <a class="fw-semibold" href="<?php echo APP_URL; ?>nadadorFicha/?id=<?php echo (int)$p['nadador_id']; ?>"><?php echo $h($p['nombre']); ?></a>
                            <?php if ($p['tiene_alerta']): ?><i class="fas fa-notes-medical text-danger ms-1" title="Tiene una condición médica" aria-label="Tiene una condición médica"></i><?php endif; ?>
                            <?php if (!$p['imagen']): ?><span class="badge text-bg-warning ms-1 nt-pend__sinimg" title="No autorizó el uso de su imagen: no publique sus fotos">Sin permiso de imagen</span><?php endif; ?>
                            <span class="nt-sub"><?php echo $h($p['piscina_nombre']); ?><?php echo $edad !== null ? ' · ' . $edad . ' años' : ''; ?> · <?php echo $h($p['nadador_identificacion']); ?></span>
                        </td>
                        <td data-label="Contacto">
                            <span class="d-block"><?php echo $h($p['representante'] ? trim($p['representante']) : 'El propio nadador'); ?></span>
                            <?php if ($tel !== ''): ?>
                                <span class="nt-pend__tel">
                                    <a href="tel:<?php echo $h($tel); ?>" class="btn btn-sm btn-outline-secondary" aria-label="Llamar al <?php echo $h($tel); ?>"><i class="fas fa-phone" aria-hidden="true"></i></a>
                                    <?php if (preg_match('/^09\d{8}$/', $tel)): ?>
                                        <a href="https://wa.me/593<?php echo substr($tel, 1); ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success" aria-label="Escribir por WhatsApp"><i class="fab fa-whatsapp" aria-hidden="true"></i></a>
                                    <?php endif; ?>
                                    <span class="small"><?php echo $h($tel); ?></span>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Espera">
                            <span class="badge rounded-pill <?php echo $dias >= 3 ? 'text-bg-danger' : ($dias >= 1 ? 'text-bg-warning' : 'text-bg-success'); ?>">
                                <?php echo $dias === 0 ? 'Hoy' : ($dias === 1 ? 'Ayer' : 'Hace ' . $dias . ' días'); ?></span>
                            <span class="nt-sub"><?php echo $h(date('d/m/Y H:i', strtotime($p['fecha_online']))); ?></span>
                        </td>
                        <td class="nt-acciones">
                            <a class="btn btn-sm btn-success nt-pend__asignar" href="<?php echo APP_URL; ?>nadadorFicha/?id=<?php echo (int)$p['nadador_id']; ?>">
                                <i class="fas fa-user-check me-1" aria-hidden="true"></i>Asignar curso o plan</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr class="nt-sin-resultados" hidden><td colspan="4" class="nt-vacio">Ninguno coincide con el filtro.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="nt-contador" id="ntPendContador"></div>
        <?php endif; ?>
    </div>
</div>
<style>
    .nt-pend__tel { display: inline-flex; gap: .3rem; align-items: center; margin-top: .25rem; }
    @media (max-width: 767.98px) {
        .nt-pend .nt-tabla td[data-label="Contacto"] { align-items: flex-start; }
        .nt-pend .nt-tabla td[data-label="Contacto"] > span:first-child { text-align: right; }
        .nt-pend .nt-tabla td[data-label="Contacto"] { flex-wrap: wrap; }
        .nt-pend .nt-tabla td.nt-acciones { display: block; }
        .nt-pend__asignar { width: 100%; min-height: 44px; display: inline-flex !important; align-items: center; justify-content: center; font-weight: 600; }
        .nt-pend__tel .btn { min-width: 44px; min-height: 44px; display: inline-flex; align-items: center; justify-content: center; }
        .nt-pend__enlace { min-height: 44px; display: inline-flex; align-items: center; }
    }
</style>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
