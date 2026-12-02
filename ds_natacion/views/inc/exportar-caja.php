<?php
/*
|--------------------------------------------------------------------------
| Natación › Balance › Ingresos y Egresos — PDF y Excel (2026-12-02)
|--------------------------------------------------------------------------
| Como Arena › Reportes › Pagos. Lo incluyen ingresoList-view.php y
| egresoList-view.php DESPUÉS de comprobar el permiso «exportar» y ANTES de
| pintar nada, con $formato ('pdf' | 'xlsx') y $rep, el reporte ya armado
| con las MISMAS cifras de la pantalla:
|
|   titulo, periodo, filtros    textos de la cabecera
|   archivo                     nombre del archivo (sin extensión)
|   sede                        sede del logo
|   cifras    [[etiqueta, valor, nota], …]           (hasta 4 tarjetas)
|   secciones [['titulo', 'cab' => [..], 'filas' => [[texto, n, total], …],
|               'total' => [texto, n, total] | null], …]
|   detalle   ['titulo', 'cols' => [[nombre, anchoPdf(mm; 0 = sólo Excel), anchoXlsx, tipo], …],
|              'filas' => [['valores' => [..], 'anulada' => bool, 'nota' => ''], …],
|              'suma' => índice de la columna que se suma (sólo no anuladas)]
|   nota      aclaración al pie
|
| tipos de columna: texto | centro | fecha (Y-m-d) | usd.
| El PDF lo dibuja DsPdfReporteArena (ds_arena/views/inc/pdf-reporte.php)
| con el tono de Natación; el Excel, DsXlsx (ds_insights/views/inc/xlsx.php):
| importes y fechas como números y fechas de verdad, listo para imprimir.
*/

$generado = 'Generado el ' . date('d/m/Y H:i') . ' por ' . ds_nombre_usuario() . ' · DigiSports Natación';
$archivo  = ds_nombre_archivo($rep['archivo']);
$cols     = $rep['detalle']['cols'];
$suma     = $rep['detalle']['suma'];
$totalDet = 0.0;
foreach ($rep['detalle']['filas'] as $fd) { if (!$fd['anulada']) $totalDet += (float)$fd['valores'][$suma]; }

/*==============================================================
| EXCEL (.xlsx)
|==============================================================*/
if ($formato === 'xlsx') {
    require_once DS_HUB_PATH . 'ds_insights/views/inc/xlsx.php';

    $ULT  = count($cols) - 1;
    $x    = new DsXlsx($rep['hoja']);
    $x->anchos(array_column($cols, 2));
    $x->impresion(true, $rep['titulo'] . ' · ' . $rep['periodo'], $generado);
    $B = ['borde' => true, 'tam' => 9];
    $GRIS = 'D9D9D9'; $CEBRA = 'F7F7F7'; $TONO = 'DCEBF5'; $AZUL = '0369A1';

    $conLogo = $x->imagen(function_exists('ds_logo_ruta') ? ds_logo_ruta((int)$rep['sede']) : '', 0, 0, 62, 52);
    $c0 = $conLogo ? 1 : 0;
    $x->alto(0, 24); $x->alto(1, 17); $x->alto(2, 15);
    $x->celda(0, $c0, $rep['titulo'], ['b' => true, 'tam' => 16, 'color' => '1F2937']);
    $x->celda(1, $c0, $rep['periodo'] . ' · ' . $rep['filtros'], ['tam' => 11, 'color' => '595959']);
    $x->celda(2, $c0, $generado, ['tam' => 9, 'i' => true, 'color' => '7F7F7F']);
    $x->alto(3, 8);

    /* Las cifras, en tarjetas que se reparten las columnas. */
    $f0 = 4;
    $x->alto($f0, 15); $x->alto($f0 + 1, 24); $x->alto($f0 + 2, 24);
    $n = count($rep['cifras']);
    $tramo = max(1, intdiv($ULT + 1, max(1, $n)));
    foreach ($rep['cifras'] as $i => [$etq, $valor, $nota]) {
        $c1 = $i * $tramo; $c2 = $i === $n - 1 ? $ULT : $c1 + $tramo - 1;
        $fondo = ['fondo' => 'F7F7F7', 'h' => 'left', 'v' => 'top'];
        foreach ([[0, mb_strtoupper($etq, 'UTF-8'), ['tam' => 8, 'color' => '595959']],
                  [1, is_float($valor) ? round($valor, 2) : $valor, ['b' => true, 'tam' => 14, 'color' => $i === 0 ? $AZUL : '404040'] + (is_float($valor) ? ['fmt' => 'usd'] : [])],
                  [2, $nota, ['tam' => 8, 'color' => '7F7F7F', 'ajustar' => true]]] as [$d, $v, $e]) {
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
    /* Etiqueta en las primeras columnas; cifras en las dos últimas. */
    $par = static function (array $valores, array $extra = []) use ($x, &$fila, $B, $ULT): void {
        $e = $B + $extra;
        [$etq, $cant, $total] = $valores;
        $x->combinar($fila, 0, $fila, $ULT - 2, $e + ['h' => 'left']);
        $x->celda($fila, 0, $etq, $e + ['h' => 'left']);
        $x->celda($fila, $ULT - 1, $cant === '' ? null : $cant, $e + ['h' => 'center']);
        $x->celda($fila, $ULT, is_float($total) ? round($total, 2) : $total, $e + (is_float($total) ? ['fmt' => 'usd', 'h' => 'right'] : ['h' => 'right']));
        $fila++;
    };
    foreach ($rep['secciones'] as $s) {
        $seccion($s['titulo']);
        $par($s['cab'], ['b' => true, 'fondo' => $GRIS]);
        foreach ($s['filas'] as $v) $par($v);
        if (!empty($s['total'])) $par($s['total'], ['b' => true]);
        $fila++;
    }

    /* Detalle: una fila por registro, para filtrar y sumar. */
    $seccion($rep['detalle']['titulo']);
    $x->alto($fila, 18);
    foreach ($cols as $i => $c) {
        $x->celda($fila, $i, $c[0], ['b' => true, 'tam' => 9, 'fondo' => $GRIS, 'borde' => true, 'h' => 'center', 'ajustar' => true]);
    }
    $fila++;
    foreach ($rep['detalle']['filas'] as $i => $fd) {
        $e = $B + ($i % 2 ? ['fondo' => $CEBRA] : []) + ($fd['anulada'] ? ['color' => '9CA3AF', 'i' => true] : []);
        foreach ($cols as $c => $col) {
            $v = $fd['valores'][$c];
            switch ($col[3]) {
                case 'fecha': $x->celda($fila, $c, DsXlsx::serie((string)$v), $e + ['fmt' => 'fecha', 'h' => 'center']); break;
                case 'usd':   $x->celda($fila, $c, round((float)$v, 2), $e + ['fmt' => 'dinero', 'h' => 'right']); break;
                case 'centro': $x->celda($fila, $c, (string)$v, $e + ['h' => 'center']); break;
                default:      $x->celda($fila, $c, (string)$v, $e);
            }
        }
        $fila++;
    }
    $e = ['b' => true, 'tam' => 9, 'fondo' => $GRIS, 'borde' => true];
    $x->combinar($fila, 0, $fila, $suma - 1, $e + ['h' => 'right']);
    $x->celda($fila, 0, 'Total (sin anulados)', $e + ['h' => 'right']);
    $x->celda($fila, $suma, round($totalDet, 2), $e + ['fmt' => 'usd', 'h' => 'right']);
    for ($c = $suma + 1; $c <= $ULT; $c++) { $x->celda($fila, $c, null, $e); }
    $fila += 2;
    if (!empty($rep['nota'])) {
        $x->alto($fila, 30);
        $x->combinar($fila, 0, $fila, $ULT, ['i' => true, 'tam' => 8, 'color' => '7F7F7F', 'ajustar' => true, 'v' => 'top', 'h' => 'left']);
        $x->celda($fila, 0, $rep['nota'], ['i' => true, 'tam' => 8, 'color' => '7F7F7F', 'ajustar' => true, 'v' => 'top', 'h' => 'left']);
    }

    $bin = $x->binario();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $archivo . '.xlsx"');
    header('Content-Length: ' . strlen($bin));
    header('Cache-Control: private, no-store');
    echo $bin;
    exit();
}

/*==============================================================
| PDF — A4 vertical (se lee bien también en el teléfono)
|==============================================================*/
require_once DS_HUB_PATH . 'ds_arena/views/inc/pdf-reporte.php';

$pdf = new DsPdfReporteArena('P', 'mm', 'A4');
$pdf->titulo    = $rep['titulo'];
$pdf->subtitulo = $rep['periodo'] . ' · ' . $rep['filtros'];
$pdf->pieTexto  = $generado;
$pdf->sedeLogo  = (int)$rep['sede'];
$pdf->tono      = [3, 105, 161];   /* el acento de Natación */
$pdf->SetTitle($rep['titulo'] . ' ' . $rep['periodo'], true);
$pdf->SetMargins(10, 10, 10);
$pdf->SetAutoPageBreak(true, 16);
$pdf->AliasNbPages();
$pdf->AddPage();

$UTIL   = $pdf->GetPageWidth() - 20;
$LIMITE = $pdf->GetPageHeight() - 17;
$TONO   = [3, 105, 161];
$usd    = static fn (float $v): string => ($v < 0 ? '-$' : '$') . number_format(abs($v), 2);
$queda  = static fn (float $alto): bool => $pdf->GetY() + $alto <= $LIMITE;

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
$linea = static function (array $v, bool $negrita = false) use ($pdf, $UTIL, $usd): void {
    [$etq, $cant, $total] = $v;
    $pdf->SetFont('Helvetica', $negrita ? 'B' : '', 8.8);
    $pdf->Cell($UTIL - 60, 6, $pdf->cabe((string)$etq, $UTIL - 60), 'B', 0, 'L');
    $pdf->Cell(28, 6, $pdf->t((string)$cant), 'B', 0, 'R');
    $pdf->Cell(32, 6, $pdf->t(is_float($total) ? $usd($total) : (string)$total), 'B', 1, 'R');
};

/*----------  Cifras  ----------*/
$n = max(1, count($rep['cifras']));
$w = ($UTIL - 3 * ($n - 1)) / $n;
$y = $pdf->GetY();
foreach ($rep['cifras'] as $i => [$etq, $valor, $nota]) {
    $x = 10 + $i * ($w + 3);
    $pdf->SetFillColor(247, 247, 247);
    $pdf->SetDrawColor($i === 0 ? $TONO[0] : 220, $i === 0 ? $TONO[1] : 220, $i === 0 ? $TONO[2] : 220);
    $pdf->Rect($x, $y, $w, 22, 'DF');
    if ($i === 0) { $pdf->SetFillColor($TONO[0], $TONO[1], $TONO[2]); $pdf->Rect($x, $y, 1.2, 22, 'F'); }
    $pdf->SetXY($x + 2.5, $y + 2);
    $pdf->SetFont('Helvetica', '', 6.8); $pdf->SetTextColor(90, 90, 90);
    $pdf->Cell($w - 4, 3.5, $pdf->cabe(mb_strtoupper($etq, 'UTF-8'), $w - 4), 0, 2, 'L');
    $pdf->SetFont('Helvetica', 'B', $i === 0 ? 15 : 13); $pdf->SetTextColor(20, 20, 20);
    $pdf->Cell($w - 4, 7.5, $pdf->t(is_float($valor) ? $usd($valor) : (string)$valor), 0, 2, 'L');
    $pdf->SetFont('Helvetica', '', 6.6); $pdf->SetTextColor(110, 110, 110);
    $pdf->MultiCell($w - 4, 3, $pdf->t($nota), 0, 'L');
}
$pdf->SetDrawColor(0, 0, 0); $pdf->SetTextColor(0, 0, 0);
$pdf->SetY($y + 25);

/*----------  Desgloses  ----------*/
foreach ($rep['secciones'] as $s) {
    $seccion($s['titulo'], 26);
    $linea($s['cab'], true);
    foreach ($s['filas'] as $v) { if (!$queda(6)) $pdf->AddPage(); $linea($v); }
    if (!empty($s['total'])) $linea($s['total'], true);
}

/*----------  Detalle  ----------*/
$seccion($rep['detalle']['titulo'], 30);
/* Ancho 0 = columna sólo del Excel (p. ej. «Estado»: en el PDF el anulado ya va gris y con su motivo). */
$indices = array_keys(array_filter($cols, static fn ($c) => $c[1] > 0));
$posSuma = array_search($suma, $indices, true);
$cols    = array_values(array_intersect_key($cols, array_flip($indices)));
foreach ($rep['detalle']['filas'] as &$fd) { $fd['valores'] = array_values(array_intersect_key($fd['valores'], array_flip($indices))); }
unset($fd);
$suma   = $posSuma;
$anchos = array_column($cols, 1);
$escala = $UTIL / array_sum($anchos);
$anchos = array_map(static fn ($a) => $a * $escala, $anchos);
$cabecera = static function () use ($pdf, $cols, $anchos): void {
    $pdf->SetFont('Helvetica', 'B', 7.8);
    $pdf->SetFillColor(235, 235, 235);
    foreach ($cols as $i => $c) {
        $pdf->Cell($anchos[$i], 6, $pdf->cabe($c[0], $anchos[$i]), 'B', 0, in_array($c[3], ['usd'], true) ? 'R' : ($c[3] === 'texto' ? 'L' : 'C'), true);
    }
    $pdf->Ln();
};
$cabecera();
$pdf->alSaltar = $cabecera;   /* la cabecera de la tabla se repite en cada hoja */
foreach ($rep['detalle']['filas'] as $i => $fd) {
    $alto = $fd['nota'] !== '' ? 9.5 : 6;
    if (!$queda($alto)) $pdf->AddPage();
    $y = $pdf->GetY();
    if ($i % 2) { $pdf->SetFillColor(248, 248, 248); $pdf->Rect(10, $y, $UTIL, $alto, 'F'); }
    $pdf->SetFont('Helvetica', '', 7.8);
    if ($fd['anulada']) $pdf->SetTextColor(150, 150, 150); else $pdf->SetTextColor(0, 0, 0);
    foreach ($cols as $c => $col) {
        $v = $fd['valores'][$c];
        $txt = match ($col[3]) {
            'fecha' => date('d/m/Y', strtotime((string)$v)),
            'usd'   => $usd((float)$v),
            default => (string)$v,
        };
        $pdf->Cell($anchos[$c], 6, $pdf->cabe($txt, $anchos[$c]), 0, 0, $col[3] === 'usd' ? 'R' : ($col[3] === 'texto' ? 'L' : 'C'));
    }
    $pdf->Ln();
    if ($fd['nota'] !== '') {
        $pdf->SetFont('Helvetica', 'I', 6.8);
        $pdf->SetTextColor($fd['anulada'] ? 185 : 110, $fd['anulada'] ? 28 : 110, $fd['anulada'] ? 28 : 110);
        $pdf->SetX(10 + $anchos[0]);
        $pdf->Cell($UTIL - $anchos[0], 3.5, $pdf->cabe($fd['nota'], $UTIL - $anchos[0]), 0, 1, 'L');
    }
    $pdf->SetDrawColor(225, 225, 225);
    $pdf->Line(10, $pdf->GetY(), 10 + $UTIL, $pdf->GetY());
    $pdf->SetDrawColor(0, 0, 0);
}
$pdf->alSaltar = null;
$pdf->SetTextColor(0, 0, 0);
$pdf->SetFont('Helvetica', 'B', 9);
$antes = array_sum(array_slice($anchos, 0, $suma));
$pdf->Cell($antes, 7, $pdf->t('Total (sin anulados)'), 0, 0, 'R');
$pdf->Cell($anchos[$suma], 7, $pdf->t($usd($totalDet)), 0, 1, 'R');

if (!empty($rep['nota'])) {
    $pdf->Ln(2);
    $pdf->SetFont('Helvetica', '', 7.5); $pdf->SetTextColor(100, 100, 100);
    $pdf->MultiCell($UTIL, 3.8, $pdf->t($rep['nota']), 0, 'L');
}

/* Primero el PDF y después las cabeceras (como Arena). */
$contenido = $pdf->Output('S');
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $archivo . '.pdf"');
header('Content-Length: ' . strlen($contenido));
header('Cache-Control: private, no-store');
echo $contenido;
exit();
