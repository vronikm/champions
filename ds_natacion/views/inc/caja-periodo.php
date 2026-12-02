<?php
/*
| La cabecera de Balance › Ingresos y Egresos (2026-12-02), como Arena ›
| Reportes › Pagos: atajos de periodo de un toque, el periodo en grande y
| los botones PDF y Excel (sólo con el permiso «exportar» y si hay datos).
| Recibe: $vistaRuta ('ingresoList/'), $f (el filtro), $periodo, $subtitulo,
| $puedeExportar, $sinDatos, $h. Los atajos conservan los demás filtros.
*/

$urlCaja = static function (array $cambios) use ($f, $vistaRuta): string {
    $q = array_filter(array_merge($f, $cambios), static fn ($v) => $v !== null && $v !== '' && $v !== 0);
    return APP_URL . $vistaRuta . '?' . http_build_query($q);
};
$hoy = date('Y-m-d');
$atajosCaja = [
    'Hoy'            => [$hoy, $hoy],
    'Ayer'           => [date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
    'Últimos 7 días' => [date('Y-m-d', strtotime('-6 days')), $hoy],
    'Este mes'       => [date('Y-m-01'), $hoy],
    'Mes pasado'     => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
];
?>
<div class="nt-caja__atajos nt-no-imprimir" role="group" aria-label="Periodos frecuentes">
    <?php foreach ($atajosCaja as $nombre => [$d, $hh]): $activo = $f['desde'] === $d && $f['hasta'] === $hh; ?>
        <a href="<?php echo $h($urlCaja(['desde' => $d, 'hasta' => $hh])); ?>" class="btn btn-sm nt-chip<?php echo $activo ? ' is-activo' : ''; ?>"
           <?php echo $activo ? 'aria-current="true"' : ''; ?>><?php echo $h($nombre); ?></a>
    <?php endforeach; ?>
</div>
<div class="nt-caja__cabecera">
    <div class="min-w-0">
        <h2 class="nt-caja__titulo"><?php echo $h($periodo); ?></h2>
        <p class="nt-caja__sub mb-0"><?php echo $subtitulo; /* ya escapado por la vista */ ?></p>
    </div>
    <?php if ($puedeExportar && !$sinDatos): ?>
        <?php /* El PDF se abre en otra pestaña (verlo, imprimirlo o compartirlo desde el teléfono); el Excel se descarga. */ ?>
        <div class="nt-caja__exportar nt-no-imprimir">
            <a class="btn btn-outline-danger" href="<?php echo $h($urlCaja(['exportar' => 'pdf'])); ?>" target="_blank" rel="noopener"
               title="El reporte en PDF (A4), listo para imprimir o compartir"><i class="fas fa-file-pdf me-1" aria-hidden="true"></i>PDF</a>
            <a class="btn btn-outline-success" href="<?php echo $h($urlCaja(['exportar' => 'xlsx'])); ?>"
               title="El reporte en Excel, con el detalle para filtrar y sumar"><i class="fas fa-file-excel me-1" aria-hidden="true"></i>Excel</a>
        </div>
    <?php endif; ?>
</div>
