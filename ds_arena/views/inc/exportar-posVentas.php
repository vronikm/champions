<?php
/*
|--------------------------------------------------------------------------
| Arena › Reportes › Ventas — PDF y Excel (2026-12-01)
|--------------------------------------------------------------------------
| Los incluye posVentas-view.php DESPUÉS de comprobar el permiso «exportar»
| y ANTES de pintar nada. Recibe:
|   $formato  'pdf' | 'xlsx'
|   $f        el filtro normalizado (posController::filtroVentas)
|   $resumen  posController::resumenVentas(): las MISMAS cifras de la pantalla
|   $pos, $usuario, $todos, $unDia, $periodo, $vendedorNombre, $diaCorto
|
| Lo que dicen, en el orden de la pantalla: cifras, por forma de pago, cada
| producto, por día, por vendedor y la lista de ventas (todas, también las
| anuladas, marcadas: no suman). El costo y la ganancia sólo salen para
| quien ve las ventas de todos, igual que en pantalla.
*/

$ventasTodas = $pos->ventasPeriodo($f['desde'], $f['hasta'], '', $usuario, 5000);
$org = function_exists('ds_nombre_organizacion') ? trim(ds_nombre_organizacion(0)) : '';
$filtrosTexto = implode(' · ', array_filter([
    $resumen['ventas'] . ($resumen['ventas'] === 1 ? ' venta' : ' ventas'),
    $resumen['anuladas'] ? $resumen['anuladas'] . ($resumen['anuladas'] === 1 ? ' anulada' : ' anuladas') : '',
    $vendedorNombre !== '' ? 'Vendedor ' . $vendedorNombre : ($todos ? 'Todos los vendedores' : 'Vendedor ' . ds_nombre_usuario()),
]));
$generado = 'Generado el ' . date('d/m/Y H:i') . ' por ' . ds_nombre_usuario() . ' · DigiSports Arena';
$nombreArchivo = ds_nombre_archivo('Ventas-Arena-' . $f['desde'] . ($unDia ? '' : '_' . $f['hasta']));
$verDias = !$unDia && count($resumen['dias']) > 0;
$verVendedores = $todos && $usuario === 0 && count($resumen['vendedores']) > 1;

$cifras = [
    ['Vendido', $resumen['total'], $resumen['ventas'] . ' ventas' . ($resumen['descuentos'] > 0 ? ' · descuentos $' . number_format($resumen['descuentos'], 2) : '')],
    ['Ticket promedio', $resumen['ticket'], 'por venta'],
];
if ($todos) {
    $cifras[] = ['Ganancia estimada', $resumen['margen'], ($resumen['total'] > 0 ? round($resumen['margen'] / $resumen['total'] * 100) . ' % · ' : '') . 'venta − costo de lo vendido'];
}
$cifras[] = ['Anuladas', $resumen['anulado'], $resumen['anuladas'] . ($resumen['anuladas'] === 1 ? ' venta' : ' ventas') . ' · no cuentan'];

$estadoDe = static fn (array $v): string => $v['venta_estado'] === 'X' ? 'Anulada' : 'Vigente';
$origenDe = static fn (array $v): string => ($v['venta_origen'] ?? 'P') === 'R' ? 'Registrada después' : 'Punto de venta';

/*==============================================================
| EXCEL (.xlsx)
|==============================================================*/
if ($formato === 'xlsx') {
    require_once DS_HUB_PATH . 'ds_insights/views/inc/xlsx.php';

    $CAB = ['Fecha', 'Hora', 'Número', 'Estado', 'Origen', 'Cliente', 'Vendedor', 'Forma de pago', 'Productos', 'Subtotal', 'Descuento', 'Total'];
    $ULT = count($CAB) - 1;
    $x = new DsXlsx('Ventas ' . date('d-m-Y', strtotime($f['desde'])) . ($unDia ? '' : ' a ' . date('d-m-Y', strtotime($f['hasta']))));
    $x->anchos([11, 8, 13, 10, 17, 26, 14, 26, 50, 11, 11, 11]);
    $x->impresion(true, 'Ventas · ' . $periodo, $generado);

    $B = ['borde' => true, 'tam' => 9];
    $GRIS = 'D9D9D9'; $CEBRA = 'F7F7F7'; $TONO = 'DDEFF3'; $AZUL = '0E7490';

    $conLogo = $x->imagen(function_exists('ds_logo_ruta') ? ds_logo_ruta(0) : '', 0, 0, 62, 52);
    $c0 = $conLogo ? 1 : 0;
    $x->alto(0, 24); $x->alto(1, 17); $x->alto(2, 15);
    $x->celda(0, $c0, ($org !== '' ? $org . ' | ' : '') . 'Ventas · Arena', ['b' => true, 'tam' => 16, 'color' => '1F2937']);
    $x->celda(1, $c0, $periodo . ' · ' . $filtrosTexto, ['tam' => 11, 'color' => '595959']);
    $x->celda(2, $c0, $generado, ['tam' => 9, 'i' => true, 'color' => '7F7F7F']);
    $x->alto(3, 8);

    /* Las cifras, en tarjetas. */
    $f0 = 4;
    $x->alto($f0, 15); $x->alto($f0 + 1, 24); $x->alto($f0 + 2, 24);
    $rangos = count($cifras) === 4 ? [[0, 2], [3, 5], [6, 7], [8, 9]] : [[0, 2], [3, 6], [7, 9]];
    $colores = count($cifras) === 4 ? [$AZUL, '404040', '15803D', 'B91C1C'] : [$AZUL, '404040', 'B91C1C'];
    foreach ($cifras as $i => [$etq, $valor, $nota]) {
        [$c1, $c2] = $rangos[$i];
        $fondo = ['fondo' => 'F7F7F7', 'h' => 'left', 'v' => 'top'];
        foreach ([[0, mb_strtoupper($etq, 'UTF-8'), ['tam' => 8, 'color' => '595959']],
                  [1, round((float)$valor, 2), ['b' => true, 'tam' => 14, 'color' => $colores[$i], 'fmt' => 'usd']],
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
    /* Una tabla corta: la etiqueta ocupa A:E y las cifras van en F, G, H…
       (cada una con su formato: 'usd', 'entero' o 'dinero'). */
    $tabla = static function (array $cab, array $filas, ?array $pie, array $fmts) use ($x, &$fila, $B, $GRIS): void {
        $poner = static function (array $celdas, array $extra) use ($x, &$fila, $B, $fmts): void {
            $e = $B + $extra;
            $x->combinar($fila, 0, $fila, 4, $e + ['h' => 'left']);
            $x->celda($fila, 0, $celdas[0], $e + ['h' => 'left']);
            foreach (array_slice($celdas, 1) as $i => $v) {
                $x->celda($fila, 5 + $i, $v, $e + (is_string($v) ? ['h' => 'center'] : ['fmt' => $fmts[$i] ?? 'usd', 'h' => 'right']));
            }
            $fila++;
        };
        $poner($cab, ['b' => true, 'fondo' => $GRIS]);
        foreach ($filas as $c) { $poner($c, []); }
        if ($pie) { $poner($pie, ['b' => true]); }
        $fila++;
    };

    $seccion('Por forma de pago');
    $tabla(['Forma de pago', 'Pagos', 'Total'],
           array_map(static fn ($fm) => [$fm['forma_nombre'], (int)$fm['n'], round((float)$fm['total'], 2)], $resumen['formas']),
           ['Vendido', '', round($resumen['total'], 2)], ['entero', 'usd']);

    $seccion('Productos vendidos · ' . count($resumen['productos']) . ', de más a menos unidades');
    $cabP = $todos ? ['Producto', 'Unidades', 'Ventas', 'Total', 'Costo', 'Ganancia'] : ['Producto', 'Unidades', 'Ventas', 'Total'];
    $filasP = array_map(static function ($p) use ($todos) {
        $fila = [$p['nombre'], round((float)$p['cantidad'], 2), (int)$p['ventas'], round((float)$p['total'], 2)];
        if ($todos) { $fila[] = round((float)$p['costo'], 2); $fila[] = round((float)$p['total'] - (float)$p['costo'], 2); }
        return $fila;
    }, $resumen['productos']);
    $pieP = $todos ? ['Total', '', '', round($resumen['total'], 2), round($resumen['costo'], 2), round($resumen['margen'], 2)]
                   : ['Total', '', '', round($resumen['total'], 2)];
    $tabla($cabP, $filasP, $pieP, ['dinero', 'entero', 'usd', 'usd', 'usd']);

    if ($verDias) {
        $seccion('Por día');
        $tabla(['Día', 'Ventas', 'Total'],
               array_map(static fn ($d, $v) => [$diaCorto($d) . date('/Y', strtotime($d)), $v['n'], round($v['total'], 2)], array_keys($resumen['dias']), $resumen['dias']),
               ['Total', '', round($resumen['total'], 2)], ['entero', 'usd']);
    }
    if ($verVendedores) {
        $seccion('Por vendedor');
        $tabla(['Vendedor', 'Ventas', 'Total'],
               array_map(static fn ($v) => [$v['vendedor'], (int)$v['n'], round((float)$v['total'], 2)], $resumen['vendedores']),
               ['Total', '', round($resumen['total'], 2)], ['entero', 'usd']);
    }

    /* Cada venta: una fila, para filtrar y sumar. */
    $seccion('Ventas · ' . count($ventasTodas) . ', de la más reciente a la más antigua (las anuladas no suman)');
    $x->alto($fila, 18);
    foreach ($CAB as $i => $t) { $x->celda($fila, $i, $t, ['b' => true, 'tam' => 9, 'fondo' => $GRIS, 'borde' => true, 'h' => 'center']); }
    $fila++;
    $sumas = [0.0, 0.0, 0.0];
    foreach ($ventasTodas as $i => $v) {
        $anulada = $v['venta_estado'] === 'X';
        $e = $B + ($i % 2 ? ['fondo' => $CEBRA] : []) + ($anulada ? ['color' => '9CA3AF'] : []);
        $ts = strtotime($v['venta_fecharegistro']);
        $celdas = [
            [DsXlsx::serie(date('Y-m-d', $ts)), ['fmt' => 'fecha', 'h' => 'center']],
            [date('H:i', $ts), ['h' => 'center']],
            [(string)$v['venta_numero'], ['h' => 'center']],
            [$estadoDe($v), ['h' => 'center']],
            [$origenDe($v), []],
            [(string)$v['cliente_nombre'], []],
            [(string)$v['vendedor'], []],
            [(string)$v['formas'], []],
            [(string)$v['resumen'], []],
            [round((float)$v['venta_subtotal'], 2), ['fmt' => 'dinero', 'h' => 'right']],
            [round((float)$v['venta_descuento'], 2), ['fmt' => 'dinero', 'h' => 'right']],
            [round((float)$v['venta_total'], 2), ['fmt' => 'dinero', 'h' => 'right']],
        ];
        foreach ($celdas as $c => [$val, $extra]) { $x->celda($fila, $c, $val, $e + $extra); }
        if (!$anulada) { $sumas[0] += (float)$v['venta_subtotal']; $sumas[1] += (float)$v['venta_descuento']; $sumas[2] += (float)$v['venta_total']; }
        $fila++;
    }
    $e = ['b' => true, 'tam' => 9, 'fondo' => $GRIS, 'borde' => true];
    $x->combinar($fila, 0, $fila, 8, $e + ['h' => 'right']);
    $x->celda($fila, 0, 'Total de las vigentes', $e + ['h' => 'right']);
    foreach ($sumas as $i => $s) { $x->celda($fila, 9 + $i, round($s, 2), $e + ['fmt' => 'usd', 'h' => 'right']); }
    $fila += 2;
    $x->alto($fila, 26);
    $x->combinar($fila, 0, $fila, $ULT, ['i' => true, 'tam' => 8, 'color' => '7F7F7F', 'ajustar' => true, 'v' => 'top', 'h' => 'left']);
    $x->celda($fila, 0, 'Sólo cuentan las ventas vigentes. «Registrada después»: ingresada en Registrar ventas; la de otro día no entró en ninguna caja. '
        . ($todos ? 'La ganancia es la venta menos el costo de lo vendido (el costo del producto al momento de la venta).' : ''),
        ['i' => true, 'tam' => 8, 'color' => '7F7F7F', 'ajustar' => true, 'v' => 'top', 'h' => 'left']);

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
$pdf->titulo    = ($org !== '' ? $org . ' | ' : '') . 'Ventas · Arena';
$pdf->subtitulo = $periodo . ' · ' . $filtrosTexto;
$pdf->pieTexto  = $generado;
$pdf->SetTitle('Ventas ' . $periodo, true);   /* en UTF-8: el título de la pestaña no pasa por Windows-1252 */
$pdf->SetMargins(10, 10, 10);
$pdf->SetAutoPageBreak(true, 16);
$pdf->AliasNbPages();
$pdf->AddPage();

$UTIL   = $pdf->GetPageWidth() - 20;
$LIMITE = $pdf->GetPageHeight() - 17;
$TONO   = [14, 116, 144];
$usd    = static fn (float $v): string => ($v < 0 ? '-$' : '$') . number_format(abs($v), 2);
$cant   = static fn ($v): string => rtrim(rtrim(number_format((float)$v, 2), '0'), '.');
$queda  = static fn (float $alto): bool => $pdf->GetY() + $alto <= $LIMITE;
$gris   = static function (int $n) use ($pdf): void { $pdf->SetTextColor($n, $n, $n); };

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
/*
| Fila de tabla: la primera columna a la izquierda y las demás a la derecha.
| Con $barra = [valor, máximo], la SEGUNDA columna (vacía) lleva una barra
| en proporción, como «Ingresos por horario» en el reporte de pagos.
*/
$linea = static function (array $celdas, array $anchos, bool $negrita = false, ?array $barra = null) use ($pdf, $queda, $TONO): void {
    if (!$queda(6)) { $pdf->AddPage(); }
    $pdf->SetFont('Helvetica', $negrita ? 'B' : '', 8.8);
    $y = $pdf->GetY();
    foreach ($celdas as $i => $c) {
        $x = $pdf->GetX();
        $pdf->Cell($anchos[$i], 6, $pdf->cabe((string)$c, $anchos[$i]), 'B', 0, $i === 0 ? 'L' : 'R');
        if ($i === 1 && $barra && $barra[1] > 0 && $barra[0] > 0) {
            $pdf->SetFillColor($TONO[0], $TONO[1], $TONO[2]);
            $pdf->Rect($x + 1, $y + 2, max(0.8, ($anchos[1] - 3) * $barra[0] / $barra[1]), 2, 'F');
        }
    }
    $pdf->Ln();
};

/*----------  Cifras  ----------*/
$n = count($cifras);
$w = ($UTIL - ($n - 1) * 3) / $n;
$y = $pdf->GetY();
foreach ($cifras as $i => [$etq, $valor, $nota]) {
    $x = 10 + $i * ($w + 3);
    $pdf->SetFillColor(247, 247, 247);
    $pdf->SetDrawColor($i === 0 ? $TONO[0] : 220, $i === 0 ? $TONO[1] : 220, $i === 0 ? $TONO[2] : 220);
    $pdf->Rect($x, $y, $w, 22, 'DF');
    if ($i === 0) { $pdf->SetFillColor($TONO[0], $TONO[1], $TONO[2]); $pdf->Rect($x, $y, 1.2, 22, 'F'); }
    $pdf->SetXY($x + 2.5, $y + 2);
    $pdf->SetFont('Helvetica', '', 6.8); $gris(90);
    $pdf->Cell($w - 4, 3.5, $pdf->cabe(mb_strtoupper($etq, 'UTF-8'), $w - 4), 0, 2, 'L');
    $pdf->SetFont('Helvetica', 'B', $i === 0 ? 15 : 13); $pdf->SetTextColor(20, 20, 20);
    $pdf->Cell($w - 4, 7.5, $pdf->t($usd((float)$valor)), 0, 2, 'L');
    $pdf->SetFont('Helvetica', '', 6.6); $gris(110);
    $pdf->MultiCell($w - 4, 3, $pdf->t($nota), 0, 'L');
}
$pdf->SetDrawColor(0, 0, 0); $pdf->SetTextColor(0, 0, 0);
$pdf->SetY($y + 25);

/*----------  Por forma de pago  ----------*/
/* Nombre · barra · cifras. */
$A = [70, $UTIL - 130, 28, 32];
$seccion('Por forma de pago', 26);
$linea(['Forma de pago', '', 'Pagos', 'Total'], $A, true);
$max = max(array_map(static fn ($fm) => (float)$fm['total'], $resumen['formas']) ?: [0]);
foreach ($resumen['formas'] as $fm) {
    $linea([$fm['forma_nombre'], '', (int)$fm['n'], $usd((float)$fm['total'])], $A, false, [(float)$fm['total'], $max]);
}
$linea(['Vendido', '', '', $usd($resumen['total'])], $A, true);

/*----------  Productos (la barra, por unidades)  ----------*/
$seccion('Productos vendidos · ' . count($resumen['productos']) . ', de más a menos unidades', 26);
$A = $todos ? [62, $UTIL - 172, 18, 14, 26, 26, 26] : [70, $UTIL - 140, 20, 18, 32];
$linea($todos ? ['Producto', '', 'Unid.', 'Ventas', 'Total', 'Costo', 'Ganancia'] : ['Producto', '', 'Unidades', 'Ventas', 'Total'], $A, true);
$max = max(array_map(static fn ($p) => (float)$p['cantidad'], $resumen['productos']) ?: [0]);
foreach ($resumen['productos'] as $p) {
    $c = [$p['nombre'], '', $cant($p['cantidad']), (int)$p['ventas'], $usd((float)$p['total'])];
    if ($todos) { $c[] = $usd((float)$p['costo']); $c[] = $usd((float)$p['total'] - (float)$p['costo']); }
    $linea($c, $A, false, [(float)$p['cantidad'], $max]);
}
$linea($todos ? ['Total', '', '', '', $usd($resumen['total']), $usd($resumen['costo']), $usd($resumen['margen'])]
              : ['Total', '', '', '', $usd($resumen['total'])], $A, true);

/*----------  Por día / por vendedor  ----------*/
$A = [70, $UTIL - 130, 28, 32];
if ($verDias) {
    $seccion('Por día', 24);
    $linea(['Día', '', 'Ventas', 'Total'], $A, true);
    $max = max(array_column($resumen['dias'], 'total') ?: [0]);
    foreach ($resumen['dias'] as $d => $v) {
        $linea([$diaCorto($d) . date('/Y', strtotime($d)), '', $v['n'], $usd($v['total'])], $A, false, [$v['total'], $max]);
    }
}
if ($verVendedores) {
    $seccion('Por vendedor', 24);
    $linea(['Vendedor', '', 'Ventas', 'Total'], $A, true);
    $max = max(array_map(static fn ($v) => (float)$v['total'], $resumen['vendedores']) ?: [0]);
    foreach ($resumen['vendedores'] as $v) {
        $linea([$v['vendedor'], '', (int)$v['n'], $usd((float)$v['total'])], $A, false, [(float)$v['total'], $max]);
    }
}

/*----------  Las ventas: dos líneas por venta  ----------*/
$W = [22, 30, 70, 44, 24];             /* hora · número · cliente/productos · forma/vendedor · total = 190 */
$cab = static function () use ($pdf, $W): void {
    $pdf->SetFont('Helvetica', 'B', 7.5);
    $pdf->SetFillColor(235, 235, 235);
    foreach (['Hora · fecha', 'Número', 'Cliente · productos', 'Forma de pago · vendedor', 'Total'] as $i => $t) {
        $pdf->Cell($W[$i], 6, $pdf->t($t), 0, 0, $i === 4 ? 'R' : 'L', true);
    }
    $pdf->Ln();
};
$seccion('Ventas · ' . count($ventasTodas) . ', de la más reciente a la más antigua', 30);
$cab();
$pdf->alSaltar = $cab;
$H = 4.4;
foreach ($ventasTodas as $v) {
    if (!$queda(2 * $H + 1)) { $pdf->AddPage(); }
    $anulada = $v['venta_estado'] === 'X';
    $ts = strtotime($v['venta_fecharegistro']);
    $arriba = [date('H:i', $ts), (string)$v['venta_numero'], (string)($v['cliente_nombre'] ?: 'Consumidor final'),
               preg_replace('~\bTransferencia\b~u', 'Transf.', (string)$v['formas']), $usd((float)$v['venta_total'])];
    $abajo  = [date('d/m/Y', $ts), $anulada ? 'ANULADA' : (($v['venta_origen'] ?? 'P') === 'R' ? 'registrada' : ''),
               (string)$v['resumen'], (string)$v['vendedor'], (float)$v['venta_descuento'] > 0 ? 'desc. ' . $usd((float)$v['venta_descuento']) : ''];
    foreach ($arriba as $i => $t) {
        $pdf->SetFont('Helvetica', in_array($i, [1, 4], true) ? 'B' : '', 8.2);
        if ($anulada) { $gris(150); }
        $pdf->Cell($W[$i], $H, $pdf->cabe($t, $W[$i]), 0, 0, $i === 4 ? 'R' : 'L');
    }
    if ($anulada) {   /* tachado: no suma */
        $pdf->SetDrawColor(150, 150, 150);
        $pdf->Line(10 + $UTIL - $W[4] + 6, $pdf->GetY() + $H / 2, 10 + $UTIL - 1, $pdf->GetY() + $H / 2);
    }
    $pdf->Ln();
    $pdf->SetFont('Helvetica', '', 6.8); $gris(105);
    foreach ($abajo as $i => $t) {
        if ($i === 1 && $anulada) { $pdf->SetTextColor(185, 28, 28); $pdf->SetFont('Helvetica', 'B', 6.8); }
        $pdf->Cell($W[$i], $H, $pdf->cabe($t, $W[$i]), 0, 0, $i === 4 ? 'R' : 'L');
        $pdf->SetFont('Helvetica', '', 6.8); $gris(105);
    }
    $pdf->Ln();
    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetDrawColor(225, 225, 225);
    $pdf->Line(10, $pdf->GetY() + 0.4, 10 + $UTIL, $pdf->GetY() + 0.4);
    $pdf->SetDrawColor(0, 0, 0);
    $pdf->SetY($pdf->GetY() + 1);
}
$pdf->alSaltar = null;
if (!$queda(8)) { $pdf->AddPage(); }
$pdf->SetFont('Helvetica', 'B', 9);
$pdf->Cell($UTIL - $W[4], 7, $pdf->t('Total de las vigentes'), 0, 0, 'R');
$pdf->Cell($W[4], 7, $pdf->t($usd($resumen['total'])), 0, 1, 'R');

$contenido = $pdf->Output('S');
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $nombreArchivo . '.pdf"');
header('Content-Length: ' . strlen($contenido));
header('Cache-Control: private, no-store');
echo $contenido;
exit();
