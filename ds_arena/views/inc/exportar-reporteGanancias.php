<?php
/*
|--------------------------------------------------------------------------
| Arena › Reportes › Ganancias — PDF y Excel (2026-12-01)
|--------------------------------------------------------------------------
| Reemplazan a «Imprimir». Los incluye reporteGanancias-view.php DESPUÉS de
| comprobar el permiso «exportar» y ANTES de pintar nada. Recibe:
|   $formato  'pdf' | 'xlsx'
|   $g        posController::resumenGanancias(): las MISMAS cifras de la pantalla
|   $inst, $bar, $gastos, $margen, $desde, $hasta, $tituloPeriodo, $etiquetaFila
|
| En el orden de la pantalla: cifras, el cuadro de Instalaciones y el de
| Bar, «¿En qué se gastó?» y el detalle día por día (o mes por mes) con los
| ingresos, egresos y ganancia de cada área.
*/

$org = function_exists('ds_nombre_organizacion') ? trim(ds_nombre_organizacion(0)) : '';
$generado = 'Generado el ' . date('d/m/Y H:i') . ' por ' . ds_nombre_usuario() . ' · DigiSports Arena';
$nombreArchivo = ds_nombre_archivo('Ganancias-Arena-' . $desde . ($desde === $hasta ? '' : '_' . $hasta));
$subtitulo = $tituloPeriodo . ' · ' . count($g['filas']) . ' ' . ($g['porMes'] ? (count($g['filas']) === 1 ? 'mes' : 'meses') : (count($g['filas']) === 1 ? 'día con movimiento' : 'días con movimiento'))
           . ($margen !== null ? ' · margen ' . $margen . ' %' : '');
$unidad = $g['porMes'] ? 'Mes' : 'Día';

$cifras = [
    ['Ganancia total', $g['total'], $g['total'] < 0 ? 'Se gastó más de lo que entró' : 'Instalaciones y bar' . ($margen !== null ? ' · ' . $margen . ' %' : '')],
    ['Ingresos', $g['ingresos'], 'Reservas y ventas'],
    ['Egresos', $g['egresos'], 'Instalaciones y bar'],
    ['Instalaciones', $inst['ganancia'], 'Reservas − sus egresos'],
    ['Bar', $bar['resultado'], 'Ventas − sus egresos'],
];

/* Los dos cuadros, como en pantalla: [etiqueta, valor, tipo] con tipo '' | 'sub' | 'total' | 'resultado'. */
$cuadroInst = [
    ['Cobros de reservas (' . $inst['nCobros'] . ')', $inst['cobros'], ''],
    ['Pagado con monedero (' . $inst['nMonedero'] . ')', $inst['monederoAplicado'], ''],
];
if ($inst['devReservas'] > 0) { $cuadroInst[] = ['Devoluciones de reservas', -$inst['devReservas'], '']; }
$cuadroInst[] = ['Ingresos por reservas', $inst['ingresos'], 'total'];
foreach ($inst['porCategoria'] as $cat => $v) { $cuadroInst[] = [(string)$cat, -$v, 'sub']; }
$cuadroInst[] = ['Egresos de instalaciones', -$inst['egresos'], 'total'];
$cuadroInst[] = ['Ganancia instalaciones', $inst['ganancia'], 'resultado'];

$cuadroBar = [
    ['Ventas en «Vender» (' . $bar['nPos'] . ')', $bar['ventasPos'], ''],
    ['Ventas registradas (' . $bar['nReg'] . ')', $bar['ventasReg'], ''],
];
if ($bar['otrosIngresos'] > 0) { $cuadroBar[] = ['Otros ingresos de caja', $bar['otrosIngresos'], '']; }
$cuadroBar[] = ['Ingresos del bar', $bar['ingresos'], 'total'];
$cuadroBar[] = ['Egresos del bar', -$bar['egresos'], 'sub'];
if ($bar['egresosCaja'] > 0) { $cuadroBar[] = ['Egresos anotados en la caja', -$bar['egresosCaja'], 'sub']; }
$cuadroBar[] = ['Pagos de compras', -$bar['compras'], 'sub'];
$cuadroBar[] = ['Egresos del bar (total)', -$bar['totalEgresos'], 'total'];
$cuadroBar[] = ['Ganancia bar', $bar['resultado'], 'resultado'];

$nota = 'Ingresos por reservas: lo pagado por reservas (también con monedero), menos las devoluciones de reservas. Los depósitos y '
      . 'retiros del monedero no son ingreso: son el ahorro de los clientes. Bar: lo vendido (anuladas fuera) y los otros ingresos '
      . 'de caja, menos sus egresos y los pagos de compras.';

/*==============================================================
| EXCEL (.xlsx)
|==============================================================*/
if ($formato === 'xlsx') {
    require_once DS_HUB_PATH . 'ds_insights/views/inc/xlsx.php';

    $ULT = 7;
    $x = new DsXlsx('Ganancias ' . date('d-m-Y', strtotime($desde)) . ($desde === $hasta ? '' : ' a ' . date('d-m-Y', strtotime($hasta))));
    $x->anchos([22, 14, 14, 14, 14, 14, 14, 16]);
    $x->impresion(false, 'Ganancias · ' . $tituloPeriodo, $generado);

    $B = ['borde' => true, 'tam' => 9];
    $GRIS = 'D9D9D9'; $CEBRA = 'F7F7F7'; $TONO = 'DDEFF3'; $ROJO = 'B91C1C'; $VERDE = '15803D';
    $colorDe = static fn (float $v) => $v < 0 ? $ROJO : $VERDE;

    $conLogo = $x->imagen(function_exists('ds_logo_ruta') ? ds_logo_ruta(0) : '', 0, 0, 62, 52);
    $c0 = $conLogo ? 1 : 0;
    $x->alto(0, 24); $x->alto(1, 17); $x->alto(2, 15);
    $x->celda(0, $c0, ($org !== '' ? $org . ' | ' : '') . 'Ganancias · Arena', ['b' => true, 'tam' => 16, 'color' => '1F2937']);
    $x->celda(1, $c0, $subtitulo, ['tam' => 11, 'color' => '595959']);
    $x->celda(2, $c0, $generado, ['tam' => 9, 'i' => true, 'color' => '7F7F7F']);
    $x->alto(3, 8);

    /* Cifras: la ganancia total (A:B) y las otras cuatro (C:D, E, F, G:H). */
    $f0 = 4;
    $x->alto($f0, 15); $x->alto($f0 + 1, 24); $x->alto($f0 + 2, 24);
    $rangos = [[0, 1], [2, 3], [4, 4], [5, 6], [7, 7]];
    foreach ($cifras as $i => [$etq, $valor, $notaC]) {
        [$c1, $c2] = $rangos[$i];
        $color = $i === 1 ? $VERDE : ($i === 2 ? $ROJO : $colorDe((float)$valor));
        $fondo = ['fondo' => 'F7F7F7', 'h' => 'left', 'v' => 'top'];
        foreach ([[0, mb_strtoupper($etq, 'UTF-8'), ['tam' => 8, 'color' => '595959']],
                  [1, round((float)$valor, 2), ['b' => true, 'tam' => 14, 'color' => $color, 'fmt' => 'usd']],
                  [2, $notaC, ['tam' => 8, 'color' => '7F7F7F', 'ajustar' => true]]] as [$d, $v, $e]) {
            $x->combinar($f0 + $d, $c1, $f0 + $d, $c2, $e + $fondo);
            $x->celda($f0 + $d, $c1, $v, $e + $fondo);
        }
    }
    $fila = $f0 + 4;

    $seccion = static function (string $t) use ($x, &$fila, $ULT, $TONO): void {
        $e = ['b' => true, 'tam' => 11, 'fondo' => $TONO, 'borde' => true, 'h' => 'left'];
        $x->alto($fila, 20);
        $x->combinar($fila, 0, $fila, $ULT, $e);
        $x->celda($fila++, 0, $t, $e);
    };
    /* Un cuadro de dos columnas: la etiqueta en A:C y el valor en D. */
    $cuadro = static function (array $lineas) use ($x, &$fila, $B, $GRIS): void {
        foreach ($lineas as [$etq, $v, $tipo]) {
            $e = $B + match ($tipo) { 'total' => ['b' => true], 'resultado' => ['b' => true, 'fondo' => $GRIS, 'tam' => 10], 'sub' => ['color' => '595959'], default => [] };
            $x->combinar($fila, 0, $fila, 2, $e + ['h' => 'left']);
            $x->celda($fila, 0, ($tipo === 'sub' ? '    ' : '') . $etq, $e + ['h' => 'left']);
            $x->celda($fila, 3, round((float)$v, 2), $e + ['fmt' => 'usd', 'h' => 'right'] + ((float)$v < 0 ? ['color' => 'B91C1C'] : []));
            $fila++;
        }
        $fila++;
    };

    $seccion('Instalaciones');
    $cuadro($cuadroInst);
    $seccion('Bar');
    $cuadro($cuadroBar);

    if ($gastos) {
        $seccion('¿En qué se gastó? · egresos por categoría');
        $e = ['b' => true, 'tam' => 9, 'fondo' => $GRIS, 'borde' => true];
        $x->combinar($fila, 0, $fila, 1, $e); $x->celda($fila, 0, 'Categoría', $e);
        $x->celda($fila, 2, 'Área', $e + ['h' => 'center']);
        $x->celda($fila, 3, 'Valor', $e + ['h' => 'right']);
        $x->celda($fila++, 4, '% de egresos', $e + ['h' => 'right']);
        foreach ($gastos as $gx) {
            $x->combinar($fila, 0, $fila, 1, $B); $x->celda($fila, 0, $gx['categoria'], $B);
            $x->celda($fila, 2, $gx['area'], $B + ['h' => 'center']);
            $x->celda($fila, 3, round($gx['valor'], 2), $B + ['fmt' => 'usd', 'h' => 'right']);
            $x->celda($fila++, 4, $g['egresos'] > 0 ? round($gx['valor'] / $g['egresos'] * 100, 1) : 0, $B + ['fmt' => 'dinero', 'h' => 'right']);
        }
        $x->combinar($fila, 0, $fila, 2, $B + ['b' => true, 'h' => 'right']); $x->celda($fila, 0, 'Total egresos', $B + ['b' => true, 'h' => 'right']);
        $x->celda($fila, 3, round($g['egresos'], 2), $B + ['b' => true, 'fmt' => 'usd', 'h' => 'right']);
        $x->celda($fila, 4, null, $B);
        $fila += 2;
    }

    /* Día por día: de la más antigua a la más reciente, para leer en orden. */
    $seccion(($g['porMes'] ? 'Mes por mes' : 'Día por día') . ' · ' . count($g['filas']));
    $cab = [$unidad, 'Inst. ingresos', 'Inst. egresos', 'Inst. ganancia', 'Bar ingresos', 'Bar egresos', 'Bar ganancia', 'Ganancia total'];
    $x->alto($fila, 18);
    foreach ($cab as $i => $t) { $x->celda($fila, $i, $t, ['b' => true, 'tam' => 9, 'fondo' => $GRIS, 'borde' => true, 'h' => 'center', 'ajustar' => true]); }
    $fila++;
    $filas = $g['filas'];
    ksort($filas);
    $sum = array_fill(0, 7, 0.0);
    $i = 0;
    foreach ($filas as $k => $d) {
        $e = $B + ($i++ % 2 ? ['fondo' => $CEBRA] : []);
        $vals = [$d['instIngresos'], $d['instEgresos'], $d['instGanancia'], $d['barIngresos'], $d['barEgresos'], $d['barGanancia'], $d['total']];
        if ($g['porMes']) { $x->celda($fila, 0, $etiquetaFila($k), $e); }
        else { $x->celda($fila, 0, DsXlsx::serie($k), $e + ['fmt' => 'fecha', 'h' => 'left']); }
        foreach ($vals as $j => $v) {
            $x->celda($fila, $j + 1, round((float)$v, 2), $e + ['fmt' => 'dinero', 'h' => 'right'] + ((float)$v < 0 ? ['color' => 'B91C1C'] : []) + ($j === 6 ? ['b' => true] : []));
            $sum[$j] += (float)$v;
        }
        $fila++;
    }
    $e = ['b' => true, 'tam' => 9, 'fondo' => $GRIS, 'borde' => true];
    $x->celda($fila, 0, 'Total', $e);
    foreach ($sum as $j => $v) { $x->celda($fila, $j + 1, round($v, 2), $e + ['fmt' => 'usd', 'h' => 'right']); }
    $fila += 2;
    $x->alto($fila, 40);
    $x->combinar($fila, 0, $fila, $ULT, ['i' => true, 'tam' => 8, 'color' => '7F7F7F', 'ajustar' => true, 'v' => 'top', 'h' => 'left']);
    $x->celda($fila, 0, $nota, ['i' => true, 'tam' => 8, 'color' => '7F7F7F', 'ajustar' => true, 'v' => 'top', 'h' => 'left']);

    $bin = $x->binario();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $nombreArchivo . '.xlsx"');
    header('Content-Length: ' . strlen($bin));
    header('Cache-Control: private, no-store');
    echo $bin;
    exit();
}

/*==============================================================
| PDF — A4 vertical
|==============================================================*/
require_once __DIR__ . '/pdf-reporte.php';

$pdf = new DsPdfReporteArena('P', 'mm', 'A4');
$pdf->titulo    = ($org !== '' ? $org . ' | ' : '') . 'Ganancias · Arena';
$pdf->subtitulo = $subtitulo;
$pdf->pieTexto  = $generado;
$pdf->SetTitle('Ganancias ' . $tituloPeriodo, true);   /* en UTF-8: el título de la pestaña no pasa por Windows-1252 */
$pdf->SetMargins(10, 10, 10);
$pdf->SetAutoPageBreak(true, 16);
$pdf->AliasNbPages();
$pdf->AddPage();

$UTIL   = $pdf->GetPageWidth() - 20;
$LIMITE = $pdf->GetPageHeight() - 17;
$TONO   = [14, 116, 144];
$usd    = static fn (float $v): string => ($v < 0 ? '-$' : '$') . number_format(abs($v), 2);
$queda  = static fn (float $alto): bool => $pdf->GetY() + $alto <= $LIMITE;
$gris   = static function (int $n) use ($pdf): void { $pdf->SetTextColor($n, $n, $n); };
$rojoSi = static function (float $v) use ($pdf): void { if ($v < 0) { $pdf->SetTextColor(185, 28, 28); } };

$seccion = static function (string $t, float $minimo = 22) use ($pdf, $UTIL, $queda, $TONO): void {
    if (!$queda($minimo)) { $pdf->alSaltar = null; $pdf->AddPage(); }
    $pdf->Ln(2);
    $pdf->SetFont('Helvetica', 'B', 10);
    $pdf->SetTextColor($TONO[0], $TONO[1], $TONO[2]);
    $pdf->Cell($UTIL, 6, $pdf->t($t), 0, 1, 'L');
    $pdf->SetDrawColor(210, 210, 210);
    $pdf->Line($pdf->GetX(), $pdf->GetY(), $pdf->GetX() + $UTIL, $pdf->GetY());
    $pdf->SetDrawColor(0, 0, 0);
    $pdf->SetTextColor(0, 0, 0);
    $pdf->Ln(1);
};

/*----------  Cifras: cinco recuadros  ----------*/
$n = count($cifras);
$w = ($UTIL - ($n - 1) * 2.5) / $n;
$y = $pdf->GetY();
foreach ($cifras as $i => [$etq, $valor, $notaC]) {
    $x = 10 + $i * ($w + 2.5);
    $pdf->SetFillColor(247, 247, 247);
    $pdf->SetDrawColor($i === 0 ? $TONO[0] : 220, $i === 0 ? $TONO[1] : 220, $i === 0 ? $TONO[2] : 220);
    $pdf->Rect($x, $y, $w, 22, 'DF');
    if ($i === 0) { $pdf->SetFillColor($TONO[0], $TONO[1], $TONO[2]); $pdf->Rect($x, $y, 1.2, 22, 'F'); }
    $pdf->SetXY($x + 2.5, $y + 2);
    $pdf->SetFont('Helvetica', '', 6.6); $gris(90);
    $pdf->Cell($w - 4, 3.5, $pdf->cabe(mb_strtoupper($etq, 'UTF-8'), $w - 4), 0, 2, 'L');
    $pdf->SetFont('Helvetica', 'B', $i === 0 ? 13.5 : 12); $pdf->SetTextColor(20, 20, 20); $rojoSi((float)$valor);
    $pdf->Cell($w - 4, 7.5, $pdf->t($usd((float)$valor)), 0, 2, 'L');
    $pdf->SetFont('Helvetica', '', 6.4); $gris(110);
    $pdf->MultiCell($w - 4, 3, $pdf->t($notaC), 0, 'L');
}
$pdf->SetDrawColor(0, 0, 0); $pdf->SetTextColor(0, 0, 0);
$pdf->SetY($y + 25);

/*----------  Instalaciones y Bar, lado a lado  ----------*/
$col = ($UTIL - 6) / 2;
$cuadroPdf = static function (string $titulo, array $lineas, float $x0, float $y0) use ($pdf, $col, $usd, $TONO, $gris, $rojoSi): float {
    $pdf->SetXY($x0, $y0);
    $pdf->SetFont('Helvetica', 'B', 10);
    $pdf->SetTextColor($TONO[0], $TONO[1], $TONO[2]);
    $pdf->Cell($col, 6, $pdf->t($titulo), 'B', 2, 'L');
    $pdf->SetTextColor(0, 0, 0);
    foreach ($lineas as [$etq, $v, $tipo]) {
        $pdf->SetX($x0);
        $fondo = $tipo === 'resultado';
        if ($fondo) { $pdf->SetFillColor(235, 235, 235); }
        $pdf->SetFont('Helvetica', in_array($tipo, ['total', 'resultado'], true) ? 'B' : '', $tipo === 'sub' ? 7.8 : 8.6);
        if ($tipo === 'sub') { $gris(90); }
        $pdf->Cell($col - 28, 5.4, $pdf->cabe(($tipo === 'sub' ? '   ' : '') . $etq, $col - 28), $tipo === 'total' ? 'T' : 0, 0, 'L', $fondo);
        $pdf->SetTextColor(0, 0, 0); $rojoSi((float)$v);
        $pdf->Cell(28, 5.4, $pdf->t($usd((float)$v)), $tipo === 'total' ? 'T' : 0, 2, 'R', $fondo);
        $pdf->SetTextColor(0, 0, 0);
    }
    return $pdf->GetY();
};
if (!$queda(6 + 5.4 * max(count($cuadroInst), count($cuadroBar)))) { $pdf->AddPage(); }
$pdf->Ln(2);
$y0 = $pdf->GetY();
$fin1 = $cuadroPdf('Instalaciones', $cuadroInst, 10, $y0);
$fin2 = $cuadroPdf('Bar', $cuadroBar, 10 + $col + 6, $y0);
$pdf->SetXY(10, max($fin1, $fin2) + 2);

/*----------  ¿En qué se gastó?  ----------*/
if ($gastos) {
    $seccion('¿En qué se gastó? · egresos por categoría', 26);
    $A = [64, 26, $UTIL - 138, 18, 30];
    $max = $gastos[0]['valor'];
    $pdf->SetFont('Helvetica', 'B', 8);
    foreach (['Categoría', 'Área', '', '%', 'Valor'] as $i => $t) { $pdf->Cell($A[$i], 6, $pdf->t($t), 'B', 0, $i >= 3 ? 'R' : 'L'); }
    $pdf->Ln();
    foreach ($gastos as $gx) {
        if (!$queda(6)) { $pdf->AddPage(); }
        $y = $pdf->GetY();
        $pdf->SetFont('Helvetica', '', 8.6);
        $pdf->Cell($A[0], 6, $pdf->cabe($gx['categoria'], $A[0]), 'B', 0, 'L');
        $pdf->SetFont('Helvetica', '', 7.6); $gris(90);
        $pdf->Cell($A[1], 6, $pdf->t($gx['area']), 'B', 0, 'L');
        $pdf->SetTextColor(0, 0, 0);
        $xb = $pdf->GetX();
        $pdf->Cell($A[2], 6, '', 'B', 0);
        $pdf->SetFillColor($TONO[0], $TONO[1], $TONO[2]);
        $pdf->Rect($xb + 1, $y + 2, max(0.8, ($A[2] - 3) * $gx['valor'] / $max), 2, 'F');
        $pdf->SetFont('Helvetica', '', 8.6);
        $pdf->Cell($A[3], 6, $g['egresos'] > 0 ? round($gx['valor'] / $g['egresos'] * 100) . ' %' : '', 'B', 0, 'R');
        $pdf->Cell($A[4], 6, $pdf->t($usd($gx['valor'])), 'B', 1, 'R');
    }
    $pdf->SetFont('Helvetica', 'B', 8.8);
    $pdf->Cell($UTIL - $A[4], 6.5, $pdf->t('Total egresos'), 0, 0, 'R');
    $pdf->Cell($A[4], 6.5, $pdf->t($usd($g['egresos'])), 0, 1, 'R');
}

/*----------  Día por día (o mes por mes), con la barra de la ganancia  ----------*/
$W = [28, 21, 21, 22, 21, 21, 22, 34];  /* día · inst ingresos · egresos · ganancia · bar ingresos · egresos · ganancia · total = 190 */
$cab = static function () use ($pdf, $W, $unidad): void {
    $pdf->SetFont('Helvetica', 'B', 7.2);
    $pdf->SetFillColor(235, 235, 235);
    $t = [$unidad, 'Inst. ingresos', 'Inst. egresos', 'Inst. ganancia', 'Bar ingresos', 'Bar egresos', 'Bar ganancia', 'Ganancia'];
    foreach ($t as $i => $s) { $pdf->Cell($W[$i], 6, $pdf->t($s), 0, 0, $i === 0 ? 'L' : 'R', true); }
    $pdf->Ln();
};
$seccion(($g['porMes'] ? 'Mes por mes' : 'Día por día') . ' · ' . count($g['filas']), 30);
$cab();
$pdf->alSaltar = $cab;
$filas = $g['filas'];
ksort($filas);
$maxAbs = max(array_map(static fn ($d) => abs((float)$d['total']), $filas) ?: [0]);
foreach ($filas as $k => $d) {
    if (!$queda(6)) { $pdf->AddPage(); }
    $y = $pdf->GetY();
    $vals = [$d['instIngresos'], $d['instEgresos'], $d['instGanancia'], $d['barIngresos'], $d['barEgresos'], $d['barGanancia']];
    $pdf->SetFont('Helvetica', '', 8.2);
    $pdf->Cell($W[0], 6, $pdf->t($etiquetaFila($k)), 'B', 0, 'L');
    foreach ($vals as $i => $v) {
        $pdf->SetFont('Helvetica', in_array($i, [2, 5], true) ? 'B' : '', 8.2);
        if (in_array($i, [1, 4], true)) { $gris(100); }
        $rojoSi(in_array($i, [1, 4], true) ? 0.0 : (float)$v);
        $pdf->Cell($W[$i + 1], 6, $pdf->t($usd((float)$v)), 'B', 0, 'R');
        $pdf->SetTextColor(0, 0, 0);
    }
    /* La ganancia del día con su barrita: verde si ganó, roja si perdió. */
    $xb = $pdf->GetX();
    $pdf->SetFont('Helvetica', 'B', 8.4); $rojoSi((float)$d['total']);
    $pdf->Cell($W[7], 6, $pdf->t($usd((float)$d['total'])), 'B', 1, 'R');
    $pdf->SetTextColor(0, 0, 0);
    if ($maxAbs > 0 && (float)$d['total'] != 0) {
        $d['total'] < 0 ? $pdf->SetFillColor(185, 28, 28) : $pdf->SetFillColor(21, 128, 61);
        $pdf->Rect($xb + 1, $y + 2.2, max(0.6, 12 * abs((float)$d['total']) / $maxAbs), 1.6, 'F');
    }
}
$pdf->alSaltar = null;
if (!$queda(8)) { $pdf->AddPage(); }
$pdf->SetFont('Helvetica', 'B', 8.4);
$pdf->Cell($W[0], 7, 'Total', 0, 0, 'L');
foreach ([$inst['ingresos'], $inst['egresos'], $inst['ganancia'], $bar['ingresos'], $bar['totalEgresos'], $bar['resultado'], $g['total']] as $i => $v) {
    $rojoSi((float)$v);
    $pdf->Cell($W[$i + 1], 7, $pdf->t($usd((float)$v)), 0, 0, 'R');
    $pdf->SetTextColor(0, 0, 0);
}
$pdf->Ln(9);
$pdf->SetFont('Helvetica', '', 7.4); $gris(100);
$pdf->MultiCell($UTIL, 3.6, $pdf->t($nota), 0, 'L');

$contenido = $pdf->Output('S');
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $nombreArchivo . '.pdf"');
header('Content-Length: ' . strlen($contenido));
header('Cache-Control: private, no-store');
echo $contenido;
exit();
