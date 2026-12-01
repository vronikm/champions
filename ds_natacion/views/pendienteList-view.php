<?php
/*
| Por cobrar: nadadores con mensualidades vencidas (el mes en curso
| incluido), de mayor a menor saldo. Desde cada fila: cobrar, ver la ficha
| y escribir por WhatsApp al representante.
*/

use natacion\controllers\cajaController;
use natacion\controllers\natacionController;

$insCaja     = new cajaController();
$insNatacion = $insCaja;
$tituloVista = 'Por cobrar';
$vistaActual = 'pendienteList';
$pendientes  = $insCaja->pendientes();
$total       = round(array_sum(array_column($pendientes, 'saldo')), 2);
$atrasados   = count(array_filter($pendientes, static fn ($p) => $p['desde'] < cajaController::periodoActual()));
$cobrar      = puede_crear('cobroForm');
$h = static fn ($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');

require __DIR__ . '/inc/layout-top.php';
?>
<div class="nt-kpis">
    <div class="nt-kpi"><div class="nt-kpi__icono is-rojo"><i class="fas fa-hand-holding-usd"></i></div>
        <div><div class="nt-kpi__valor"><?php echo natacionController::dinero2($total); ?></div><div class="nt-kpi__texto">por cobrar</div></div></div>
    <div class="nt-kpi"><div class="nt-kpi__icono"><i class="fas fa-users"></i></div>
        <div><div class="nt-kpi__valor"><?php echo count($pendientes); ?></div><div class="nt-kpi__texto">nadadores con saldo</div></div></div>
    <div class="nt-kpi"><div class="nt-kpi__icono is-ambar"><i class="fas fa-history"></i></div>
        <div><div class="nt-kpi__valor"><?php echo $atrasados; ?></div><div class="nt-kpi__texto">deben meses anteriores</div></div></div>
</div>

<div class="card">
    <div class="card-body">
        <?php if (!$pendientes): ?>
            <div class="nt-vacio text-success"><i class="fas fa-check-circle fa-2x mb-2 d-block"></i>Nadie debe mensualidades.</div>
        <?php else: ?>
        <div class="nt-barra">
            <div class="nt-chips" role="group" aria-label="Mostrar">
                <button type="button" class="btn btn-sm nt-chip is-activo" data-chip="" data-para="#ntPendientes" aria-pressed="true">Todos <span><?php echo count($pendientes); ?></span></button>
                <button type="button" class="btn btn-sm nt-chip" data-chip="atrasado" data-para="#ntPendientes" aria-pressed="false"><i class="fas fa-history"></i> Meses anteriores <span><?php echo $atrasados; ?></span></button>
            </div>
            <div class="nt-buscar" role="search"><i class="fas fa-search"></i>
                <input type="search" class="form-control form-control-sm" placeholder="Nadador, cédula o representante…" data-filtrar="#ntPendientes" data-contador="#ntPenContador" data-nombre="nadadores" aria-label="Filtrar"></div>
        </div>
        <div class="table-responsive">
            <table class="table nt-tabla mb-0" id="ntPendientes">
                <thead><tr><th>Nadador</th><th>Debe</th><th>Representante</th><th class="text-end">Saldo</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($pendientes as $p):
                    $detalle = implode(' · ', array_map(static fn ($i) => ucfirst($i['mes']) . ' (' . $i['concepto'] . ') ' . natacionController::dinero2($i['saldo']), $p['items']));
                    $tel = $p['representante_celular'] ?: $p['nadador_celular']; ?>
                    <tr data-grupo="<?php echo $p['desde'] < cajaController::periodoActual() ? 'atrasado' : ''; ?>"
                        data-buscar="<?php echo $h($p['nombre'] . ' ' . $p['nadador_identificacion'] . ' ' . $p['representante']); ?>">
                        <td class="nt-principal"><a href="<?php echo APP_URL; ?>nadadorFicha/?id=<?php echo (int)$p['nadador_id']; ?>"><strong><?php echo $h($p['nombre']); ?></strong></a>
                            <span class="nt-sub"><?php echo $h($p['piscina_nombre']); ?></span></td>
                        <td data-label="Debe"><?php echo (int)$p['meses']; ?> mes<?php echo (int)$p['meses'] === 1 ? '' : 'es'; ?> desde <?php echo $h(natacionController::mesTexto($p['desde'])); ?>
                            <span class="nt-sub"><?php echo $h($detalle); ?></span></td>
                        <td data-label="Representante"><?php echo $h($p['representante'] ?: '—'); ?><?php echo $tel ? '<span class="nt-sub">' . $h($tel) . '</span>' : ''; ?></td>
                        <td data-label="Saldo" class="nt-num text-danger"><strong><?php echo natacionController::dinero2($p['saldo']); ?></strong></td>
                        <td class="nt-acciones">
                            <?php if ($cobrar): ?><a class="btn btn-sm btn-success" href="<?php echo APP_URL; ?>cobroForm/?nadador=<?php echo (int)$p['nadador_id']; ?>" title="Cobrar"><i class="fas fa-cash-register"></i></a><?php endif; ?>
                            <?php $dig = preg_replace('/\D/', '', (string)$tel); if (preg_match('/^09\d{8}$/', $dig)):
                                $msj = 'Hola, le saludamos de la piscina. ' . $p['nombre'] . ' tiene pendiente ' . natacionController::dinero2($p['saldo']) . ' (' . $detalle . '). Gracias.'; ?>
                                <a class="btn btn-sm btn-outline-success" href="https://wa.me/593<?php echo substr($dig, 1); ?>?text=<?php echo rawurlencode($msj); ?>" target="_blank" rel="noopener" title="Recordar por WhatsApp"><i class="fab fa-whatsapp"></i></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr class="nt-sin-resultados" hidden><td colspan="5" class="nt-vacio">Ninguno coincide.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="nt-contador" id="ntPenContador"></div>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/inc/layout-bottom.php'; ?>
