<?php
/*
|--------------------------------------------------------------------------
| Arena › Reportes › Pagos — PDF y Excel (2026-12-01)
|--------------------------------------------------------------------------
| Reemplazan a «Imprimir» y «CSV». Los incluye reportePagos-view.php DESPUÉS
| de comprobar el permiso «exportar» y ANTES de pintar nada. Recibe:
|   $formato  'pdf' | 'xlsx'
|   $f        el filtro normalizado (filtroReportePagos)
|   $datos    arenaController::reportePagos($f): las MISMAS cifras de la
|             pantalla, calculadas una sola vez
|   $periodo, $cajeroNombre, $sedeNombre, $unDia, $horas, $picoHora,
|   $totalHorarios, $diasS  (ya preparados por la vista)
|
| Las dos salidas dicen lo mismo y en el mismo orden que la pantalla:
| cifras, cuadre de caja, formas de pago (y el monedero aparte, que no es
| ingreso), horarios, días y el detalle de cada movimiento.
|
| El Excel lleva importes y fechas como números y fechas de verdad (se
| pueden sumar y filtrar) y la hoja lista para imprimir. Lo arma DsXlsx
| (ds_insights/views/inc/xlsx.php), que no necesita ninguna extensión
| opcional del servidor. El PDF es FPDF, como los recibos de Arena; el logo
| pasa por ds_logo_dibujar, que aplana los PNG con transparencia (el
| hosting no siempre tiene zlib).
*/

$r    = $datos['resumen'];
$movs = $datos['movimientos'];
$org  = function_exists('ds_nombre_organizacion') ? trim(ds_nombre_organizacion((int)$f['sede'])) : '';
$sedeLogo = (int)$f['sede'];

$filtrosTexto = implode(' · ', array_filter([
    $r['nPagos'] . ($r['nPagos'] === 1 ? ' cobro' : ' cobros'),
    $r['nMovimientos'] ? $r['nMovimientos'] . ' de monedero' : '',
    $cajeroNombre !== '' ? 'Cajero ' . $cajeroNombre : 'Todos los cajeros',
    $sedeNombre !== '' ? 'Sede ' . $sedeNombre : '',
]));
$generado = 'Generado el ' . date('d/m/Y H:i') . ' por ' . ds_nombre_usuario() . ' · DigiSports Arena';
$nombreArchivo = ds_nombre_archivo('Pagos-Arena-' . $f['desde'] . ($unDia ? '' : '_' . $f['hasta']));

$TIPOS = ['pago' => 'Cobro', 'deposito' => 'Depósito al monedero', 'devolucion' => 'Devolución del monedero',
          'devreserva' => 'Devolución de reserva'];
$esSalida = static fn (array $m): bool => in_array($m['tipo'], ['devolucion', 'devreserva'], true);
/* Ingreso: el cobro (también con monedero), menos una devolución de reserva; el monedero no. */
$ingresoDe = static fn (array $m): float => (float)(['pago' => $m['valor'], 'devreserva' => -$m['valor']][$m['tipo']] ?? 0);
$diaDe     = static fn (array $m): string => $m['dia'] ?? date('Y-m-d', $m['ts']);
$madrugada = static fn (array $m): bool => $diaDe($m) !== date('Y-m-d', $m['ts']);
/* Una nota corta de cada movimiento: lo que en pantalla va bajo el valor. */
$notaDe = static function (array $m): string {
    $n = [];
    if ($m['esMonedero']) { $n[] = 'con su monedero'; }
    if ($m['tipo'] === 'pago' && $m['codigoForma'] === 'TRA') { $n[] = 'sin banco'; }
    if (in_array($m['tipo'], ['deposito', 'devolucion'], true)) { $n[] = 'ahorro del cliente, no es ingreso'; }
    if ($m['recibido'] !== null && $m['vuelto'] > 0) {
        $n[] = 'recibió $' . number_format((float)$m['recibido'], 2) . ', vuelto $' . number_format((float)$m['vuelto'], 2)
             . ($m['vueltoAMonedero'] ? ' al monedero' : '');
    }
    return implode(' · ', $n);
};

/* Las líneas del cuadre, tal como en pantalla. */
$cuadre = [['Cobros en efectivo', $r['cobrosEfectivo'], false]];
if ($r['vueltoMonederoEfectivo'] > 0) { $cuadre[] = ['+ Vuelto que quedó en el monedero (ahorro del cliente)', $r['vueltoMonederoEfectivo'], false]; }
if ($r['depositosEfectivo'] > 0)      { $cuadre[] = ['+ Depósitos en efectivo al monedero (ahorro del cliente)', $r['depositosEfectivo'], false]; }
$cuadre[] = ['Efectivo recibido', $r['efectivo'], true];
if ($r['devEfectivo'] > 0) {
    $cuadre[] = ['− Devoluciones de reservas en efectivo', -$r['devEfectivo'], false];
    $cuadre[] = ['Efectivo que queda (debe haber en caja, más el fondo inicial)', $r['efectivoNeto'], true];
}

/* Las cuatro cifras de arriba. */
$cifras = [
    ['Ingresos por reservas', $r['ingresos'], 'Lo pagado por reservas, también con monedero'
        . ($r['devEfectivo'] + $r['devBancos'] + $r['devMonedero'] > 0 ? ', menos lo devuelto' : '')],
    ['Efectivo', $r['efectivoNeto'], 'Debe estar en la caja'],
    ['Transferencia y tarjeta', $r['bancosNeto'], 'Se verifica en el banco'],
    ['Monedero de clientes', $r['monederoNeto'], 'Ahorro de los clientes: no es ingreso'],
];

$horasCon   = array_filter($horas, static fn ($v) => $v['n'] > 0);
$horasSin   = array_filter($horas, static fn ($v) => $v['n'] === 0);
$franja     = static fn (array $v): string => $v['desde'] . ' – ' . $v['hasta'];
$diaCorto   = static fn (string $d): string => ucfirst($diasS[(int)date('w', strtotime($d))]) . ' ' . date('d/m/Y', strtotime($d));

/*==============================================================
| EXCEL (.xlsx)
|==============================================================*/
if ($formato === 'xlsx') {
    require_once DS_HUB_PATH . 'ds_insights/views/inc/xlsx.php';

    $CAB = ['Fecha', 'Hora', 'Tipo', 'Recibo', 'Reserva', 'Cliente', 'Detalle', 'Forma', 'Referencia',
            'Valor', 'Ingreso', 'Entra a caja', 'Recibido', 'Vuelto', 'Vuelto al monedero', 'Cajero', 'Nota'];
    $ULT = count($CAB) - 1;
    $x = new DsXlsx('Pagos ' . date('d-m-Y', strtotime($f['desde'])) . ($unDia ? '' : ' a ' . date('d-m-Y', strtotime($f['hasta']))));
    $x->anchos([11, 8, 20, 12, 16, 28, 34, 26, 14, 11, 11, 11, 10, 9, 10, 14, 30]);
    $x->impresion(true, 'Reporte de pagos · ' . $periodo, $generado);

    $B = ['borde' => true, 'tam' => 9];
    $GRIS = 'D9D9D9'; $CEBRA = 'F7F7F7'; $TONO = 'DDEFF3'; $INFO = 'F2F2F2'; $AZUL = '0E7490';

    /* Cabecera: logo, título y contexto. */
    $conLogo = $x->imagen(function_exists('ds_logo_ruta') ? ds_logo_ruta($sedeLogo) : '', 0, 0, 62, 52);
    $c0 = $conLogo ? 1 : 0;
    $x->alto(0, 24); $x->alto(1, 17); $x->alto(2, 15);
    $x->celda(0, $c0, ($org !== '' ? $org . ' | ' : '') . 'Reporte de pagos · Arena', ['b' => true, 'tam' => 16, 'color' => '1F2937']);
    $x->celda(1, $c0, $periodo . ' · ' . $filtrosTexto, ['tam' => 11, 'color' => '595959']);
    $x->celda(2, $c0, $generado, ['tam' => 9, 'i' => true, 'color' => '7F7F7F']);
    $x->alto(3, 8);

    /* Las cifras, en tarjetas. */
    $f0 = 4;
    $x->alto($f0, 15); $x->alto($f0 + 1, 24); $x->alto($f0 + 2, 24);
    $tarjeta = static function (int $c1, int $c2, string $etq, float $valor, string $nota, string $color) use ($x, $f0): void {
        $fondo = ['fondo' => 'F7F7F7', 'h' => 'left', 'v' => 'top'];
        foreach ([[0, mb_strtoupper($etq, 'UTF-8'), ['tam' => 8, 'color' => '595959']],
                  [1, round($valor, 2), ['b' => true, 'tam' => 14, 'color' => $color, 'fmt' => 'usd']],
                  [2, $nota, ['tam' => 8, 'color' => '7F7F7F', 'ajustar' => true]]] as [$d, $v, $e]) {
            $x->combinar($f0 + $d, $c1, $f0 + $d, $c2, $e + $fondo);
            $x->celda($f0 + $d, $c1, $v, $e + $fondo);
        }
    };
    $tarjeta(0, 2, $cifras[0][0], (float)$cifras[0][1], $cifras[0][2], $AZUL);
    $tarjeta(3, 5, $cifras[1][0], (float)$cifras[1][1], $cifras[1][2], '15803D');
    $tarjeta(6, 7, $cifras[2][0], (float)$cifras[2][1], $cifras[2][2], '404040');
    $tarjeta(8, 11, $cifras[3][0], (float)$cifras[3][1], $cifras[3][2], '7F7F7F');
    $fila = $f0 + 4;

    /* Un título de sección a lo ancho de la hoja. */
    $seccion = static function (string $t) use ($x, &$fila, $ULT, $TONO): void {
        $e = ['b' => true, 'tam' => 11, 'fondo' => $TONO, 'borde' => true, 'h' => 'left'];
        $x->alto($fila, 20);
        $x->combinar($fila, 0, $fila, $ULT, $e);
        $x->celda($fila++, 0, $t, $e);
    };
    /* Una fila «etiqueta (A:E) · cifras (F, G…)». */
    $par = static function (string $etq, array $vals, array $extra = []) use ($x, &$fila, $B): void {
        $e = $B + $extra;
        $x->combinar($fila, 0, $fila, 4, $e + ['h' => 'left', 'ajustar' => true]);
        $x->celda($fila, 0, $etq, $e + ['h' => 'left', 'ajustar' => true]);
        $c = 5;
        foreach ($vals as $v) {
            $x->celda($fila, $c++, $v, $e + (is_float($v) ? ['fmt' => 'usd', 'h' => 'right'] : ['h' => 'center']));
        }
        $fila++;
    };
    $cabPar = static function (string $etq, array $cols) use ($par, $GRIS): void {
        $par($etq, $cols, ['b' => true, 'fondo' => $GRIS]);
    };

    /* Cuadre de caja. */
    $seccion('Cuadre de caja · efectivo');
    foreach ($cuadre as [$etq, $v, $total]) { $par($etq, [round((float)$v, 2)], $total ? ['b' => true] : []); }
    if ($r['devoluciones'] > 0) {
        $par('Hubo $' . number_format($r['devoluciones'], 2) . ' en devoluciones del monedero: si se entregaron en efectivo, réstelas al contar.', [],
             ['i' => true, 'color' => '9A3412']);
    }
    $fila++;

    /* Por forma de pago (y el monedero aparte). */
    $seccion('Ingresos por forma de pago');
    $cabPar('Forma de pago', ['Movimientos', 'Total']);
    foreach ($datos['formas'] as $nombre => $fm) {
        $sale = str_starts_with($nombre, 'Devolución');
        $nota = $fm['monedero'] ? ' (el cliente usó su ahorro)' : (($fm['sinBanco'] ?? false) ? ' (sin banco)' : '');
        $par($nombre . $nota, [(int)$fm['n'], round(($sale ? -1 : 1) * (float)$fm['total'], 2)], $sale ? ['fondo' => $INFO] : []);
    }
    $par('Ingresos por reservas', ['', round((float)$r['ingresos'], 2)], ['b' => true]);
    if (!empty($datos['ahorro'])) {
        $fila++;
        $cabPar('Monedero de clientes (ahorro: no es ingreso)', ['Movimientos', 'Total']);
        foreach ($datos['ahorro'] as $nombre => $a) {
            $par($nombre, [(int)$a['n'], round(($a['salida'] ? -1 : 1) * (float)$a['total'], 2)], ['fondo' => $INFO]);
        }
        $par('Ahorro neto de clientes', ['', round((float)$r['monederoNeto'], 2)], ['b' => true]);
    }
    $fila++;

    /* Por horario. */
    if ($horas) {
        $seccion('Ingresos por horario' . ($picoHora !== null ? ' · el más fuerte: ' . $franja($horas[$picoHora]) : ''));
        $e = ['b' => true, 'tam' => 9, 'fondo' => $GRIS, 'borde' => true];
        foreach ([[0, 1, 'Horario'], [2, 4, 'Días y canchas']] as [$a, $b, $t]) { $x->combinar($fila, $a, $fila, $b, $e); $x->celda($fila, $a, $t, $e); }
        foreach (['Reservas', 'Cobros', 'Con monedero', 'Total'] as $i => $t) { $x->celda($fila, 5 + $i, $t, $e + ['h' => 'center']); }
        $fila++;
        foreach ($horas as $k => $v) {
            $e = $B + ($k === $picoHora ? ['b' => true] : []) + ($v['n'] === 0 ? ['color' => '7F7F7F'] : []);
            $x->combinar($fila, 0, $fila, 1, $e);
            $x->celda($fila, 0, $franja($v) . ($v['definida'] ? '' : ' (fuera de horario)'), $e);
            $x->combinar($fila, 2, $fila, 4, $e);
            $x->celda($fila, 2, implode(' · ', array_filter([$v['dias'], implode(', ', $v['instalaciones'])])), $e);
            $x->celda($fila, 5, (int)$v['reservas'], $e + ['h' => 'center']);
            $x->celda($fila, 6, (int)$v['n'], $e + ['h' => 'center']);
            $x->celda($fila, 7, round((float)$v['monedero'], 2), $e + ['fmt' => 'usd', 'h' => 'right']);
            $x->celda($fila, 8, round((float)$v['total'], 2), $e + ['fmt' => 'usd', 'h' => 'right']);
            $fila++;
        }
        $e = $B + ['b' => true];
        $x->combinar($fila, 0, $fila, 7, $e + ['h' => 'right']);
        $x->celda($fila, 0, 'Total en horarios', $e + ['h' => 'right']);
        $x->celda($fila++, 8, round($totalHorarios, 2), $e + ['fmt' => 'usd', 'h' => 'right']);
        $x->combinar($fila, 0, $fila, $ULT, ['i' => true, 'tam' => 8, 'color' => '7F7F7F', 'h' => 'left']);
        $x->celda($fila++, 0, 'Lo que pagaron las reservas según el horario (Arena › Horarios) en que se juegan, no la hora en que se cobró'
            . ($unDia ? '' : ', sumando todos los días del periodo') . '. Incluye lo pagado con monedero.', ['i' => true, 'tam' => 8, 'color' => '7F7F7F', 'h' => 'left']);
        $fila++;
    }

    /* Por día (periodos de varios días). */
    if (count($datos['dias']) > 1) {
        $seccion('Ingresos por día');
        $cabPar('Día', ['Cobros', 'Total']);
        foreach ($datos['dias'] as $d => $v) { $par($diaCorto($d), [(int)$v['n'], round((float)$v['total'], 2)]); }
        $fila++;
    }

    /* El detalle: una fila por movimiento, para filtrar y sumar. */
    $seccion('Detalle · ' . count($movs) . (count($movs) === 1 ? ' movimiento' : ' movimientos') . ', en orden de hora');
    $x->alto($fila, 18);
    foreach ($CAB as $i => $t) {
        $x->celda($fila, $i, $t, ['b' => true, 'tam' => 9, 'fondo' => $GRIS, 'borde' => true, 'h' => 'center', 'ajustar' => true]);
    }
    $fila++;
    $desdeDetalle = $fila;
    $sumas = ['valor' => 0.0, 'ingreso' => 0.0, 'entra' => 0.0];
    foreach ($movs as $i => $m) {
        $e = $B + ($i % 2 ? ['fondo' => $CEBRA] : []);
        $hora = date('H:i', $m['ts']);
        $nota = trim(($madrugada($m) ? 'cobrado de madrugada, el ' . date('d/m', $m['ts']) . ' · ' : '') . $notaDe($m), ' ·');
        $valor = ($esSalida($m) ? -1 : 1) * (float)$m['valor'];
        $celdas = [
            [DsXlsx::serie($diaDe($m)), ['fmt' => 'fecha', 'h' => 'center']],
            [$hora, ['h' => 'center']],
            [$TIPOS[$m['tipo']] ?? $m['tipo'], []],
            [(string)$m['recibo'], ['h' => 'center']],
            [(string)$m['reserva'], []],
            [(string)$m['cliente'], []],
            [(string)$m['detalle'], []],
            [(string)$m['forma'], []],
            [(string)$m['referencia'], []],
            [round($valor, 2), ['fmt' => 'dinero', 'h' => 'right']],
            [round($ingresoDe($m), 2), ['fmt' => 'dinero', 'h' => 'right']],
            [round((float)$m['entra'], 2), ['fmt' => 'dinero', 'h' => 'right']],
            [$m['recibido'] !== null ? round((float)$m['recibido'], 2) : null, ['fmt' => 'dinero', 'h' => 'right']],
            [$m['vuelto'] > 0 ? round((float)$m['vuelto'], 2) : null, ['fmt' => 'dinero', 'h' => 'right']],
            [$m['vueltoAMonedero'] ? 'Sí' : '', ['h' => 'center']],
            [(string)$m['cajero'], []],
            [$nota, ['color' => '595959']],
        ];
        foreach ($celdas as $c => [$v, $extra]) { $x->celda($fila, $c, $v, $e + $extra); }
        $sumas['valor'] += $valor; $sumas['ingreso'] += $ingresoDe($m); $sumas['entra'] += (float)$m['entra'];
        $fila++;
    }
    $e = ['b' => true, 'tam' => 9, 'fondo' => $GRIS, 'borde' => true];
    $x->combinar($fila, 0, $fila, 8, $e + ['h' => 'right']);
    $x->celda($fila, 0, 'Totales', $e + ['h' => 'right']);
    $x->celda($fila, 9, round($sumas['valor'], 2), $e + ['fmt' => 'usd', 'h' => 'right']);
    $x->celda($fila, 10, round($sumas['ingreso'], 2), $e + ['fmt' => 'usd', 'h' => 'right']);
    $x->celda($fila, 11, round($sumas['entra'], 2), $e + ['fmt' => 'usd', 'h' => 'right']);
    for ($c = 12; $c <= $ULT; $c++) { $x->celda($fila, $c, null, $e); }
    $fila += 2;
    $x->alto($fila, 36);
    $x->combinar($fila, 0, $fila, $ULT, ['i' => true, 'tam' => 8, 'color' => '7F7F7F', 'ajustar' => true, 'v' => 'top', 'h' => 'left']);
    $x->celda($fila, 0, 'Valor: lo cobrado o devuelto (las salidas en negativo). Ingreso: cuenta para «Ingresos por reservas» (también lo pagado con monedero; '
        . 'los depósitos al monedero no). Entra a caja: lo que suma o resta al efectivo y a los bancos. La fecha es la de la jornada: '
        . 'un cobro de madrugada cuenta en el día de la reserva.', ['i' => true, 'tam' => 8, 'color' => '7F7F7F', 'ajustar' => true, 'v' => 'top', 'h' => 'left']);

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
$pdf->titulo    = ($org !== '' ? $org . ' | ' : '') . 'Reporte de pagos · Arena';
$pdf->subtitulo = $periodo . ' · ' . $filtrosTexto;
$pdf->pieTexto  = $generado;
$pdf->sedeLogo  = $sedeLogo;
$pdf->SetTitle('Reporte de pagos ' . $periodo, true);   /* en UTF-8: el título de la pestaña no pasa por Windows-1252 */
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

/* Título de sección; salta de página si no cabe con un poco de contenido. */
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
/* Fila etiqueta · valor(es), con raya fina debajo. */
$linea = static function (string $etq, array $vals, bool $negrita = false, float $wEtq = 0, array $wVals = []) use ($pdf, $UTIL, $gris): void {
    $wVals = $wVals ?: array_fill(0, count($vals), 28);
    $wEtq  = $wEtq ?: $UTIL - array_sum($wVals);
    $pdf->SetFont('Helvetica', $negrita ? 'B' : '', 8.8);
    $pdf->Cell($wEtq, 6, $pdf->cabe($etq, $wEtq), 'B', 0, 'L');
    foreach ($vals as $i => $v) { $pdf->Cell($wVals[$i], 6, $pdf->t((string)$v), 'B', 0, 'R'); }
    $pdf->Ln();
};

/*----------  Las cuatro cifras  ----------*/
$w = ($UTIL - 3 * 3) / 4;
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

/*----------  Cuadre de caja  ----------*/
$seccion('Cuadre de caja · efectivo', 30);
foreach ($cuadre as [$etq, $v, $total]) { $linea($etq, [$usd((float)$v)], $total, 0, [32]); }
$pdf->SetFont('Helvetica', '', 8); $gris(90);
$pdf->MultiCell($UTIL, 4.2, $pdf->t('Debe haber en caja: el efectivo que queda más el fondo inicial con que se abrió.'
    . ($r['devoluciones'] > 0 ? ' Hubo ' . $usd((float)$r['devoluciones']) . ' en devoluciones del monedero: si se entregaron en efectivo, réstelas al contar.' : '')), 0, 'L');
$pdf->SetTextColor(0, 0, 0);

/*----------  Por forma de pago  ----------*/
$seccion('Ingresos por forma de pago', 30);
$linea('Forma de pago', ['Movimientos', 'Total'], true, 0, [28, 32]);
foreach ($datos['formas'] as $nombre => $fm) {
    $sale = str_starts_with($nombre, 'Devolución');
    $nota = $fm['monedero'] ? ' (el cliente usó su ahorro)' : (($fm['sinBanco'] ?? false) ? ' (sin banco)' : '');
    $linea($nombre . $nota, [(int)$fm['n'], $usd(($sale ? -1 : 1) * (float)$fm['total'])], false, 0, [28, 32]);
}
$linea('Ingresos por reservas', ['', $usd((float)$r['ingresos'])], true, 0, [28, 32]);
if (!empty($datos['ahorro'])) {
    $pdf->Ln(2);
    $linea('Monedero de clientes (ahorro: no es ingreso)', ['Movimientos', 'Total'], true, 0, [28, 32]);
    foreach ($datos['ahorro'] as $nombre => $a) {
        $linea($nombre, [(int)$a['n'], $usd(($a['salida'] ? -1 : 1) * (float)$a['total'])], false, 0, [28, 32]);
    }
    $linea('Ahorro neto de clientes', ['', $usd((float)$r['monederoNeto'])], true, 0, [28, 32]);
}

/*----------  Por horario: sólo los que cobraron, con su barra  ----------*/
if ($horasCon) {
    $seccion('Ingresos por horario' . ($picoHora !== null ? ' · el más fuerte: ' . $franja($horas[$picoHora]) : ''), 30);
    $max = max(array_map(static fn ($v) => (float)$v['total'], $horasCon)) ?: 1;
    $W = [26, 66, 50, 20, 28];
    $pdf->SetFont('Helvetica', 'B', 8);
    foreach (['Horario', 'Días y canchas', '', 'Reservas', 'Total'] as $i => $t) { $pdf->Cell($W[$i], 6, $pdf->t($t), 'B', 0, $i >= 3 ? 'R' : 'L'); }
    $pdf->Ln();
    foreach ($horasCon as $k => $v) {
        if (!$queda(6)) { $pdf->AddPage(); }
        $pico = $k === $picoHora;
        $y = $pdf->GetY();
        $pdf->SetFont('Helvetica', $pico ? 'B' : '', 8.5);
        $pdf->Cell($W[0], 6, $pdf->t($franja($v)) . ($v['definida'] ? '' : '*'), 'B', 0, 'L');
        $pdf->SetFont('Helvetica', '', 7.5); $gris(90);
        $pdf->Cell($W[1], 6, $pdf->cabe(implode(' · ', array_filter([$v['dias'], implode(', ', $v['instalaciones'])])), $W[1]), 'B', 0, 'L');
        $pdf->SetTextColor(0, 0, 0);
        $xb = $pdf->GetX();
        $pdf->Cell($W[2], 6, '', 'B', 0);
        $pdf->SetFillColor($TONO[0], $TONO[1], $TONO[2]);
        $pdf->Rect($xb + 1, $y + 2, max(0.8, ($W[2] - 3) * (float)$v['total'] / $max), 2, 'F');
        $pdf->SetFont('Helvetica', '', 8.5);
        $pdf->Cell($W[3], 6, (string)$v['reservas'], 'B', 0, 'R');
        $pdf->SetFont('Helvetica', $pico ? 'B' : '', 8.5);
        $pdf->Cell($W[4], 6, $pdf->t($usd((float)$v['total'])), 'B', 1, 'R');
    }
    $pdf->SetFont('Helvetica', 'B', 8.8);
    $pdf->Cell(array_sum($W) - $W[4], 6.5, $pdf->t('Total en horarios'), 0, 0, 'R');
    $pdf->Cell($W[4], 6.5, $pdf->t($usd($totalHorarios)), 0, 1, 'R');
    $pdf->SetFont('Helvetica', '', 7.5); $gris(100);
    $nota = 'Según el horario (Arena › Horarios) en que se juega la reserva, no la hora del cobro'
          . ($unDia ? '' : ', sumando los días del periodo') . '. Incluye lo pagado con monedero.';
    if ($horasSin) { $nota .= ' Sin ingresos: ' . implode(', ', array_map($franja, $horasSin)) . '.'; }
    if (array_filter($horas, static fn ($v) => !$v['definida'])) { $nota .= ' * Fuera de horario: una hora que no está (o ya no está) en Horarios.'; }
    $pdf->MultiCell($UTIL, 3.8, $pdf->t($nota), 0, 'L');
    $pdf->SetTextColor(0, 0, 0);
}

/*----------  Por día  ----------*/
if (count($datos['dias']) > 1) {
    $seccion('Ingresos por día', 24);
    $linea('Día', ['Cobros', 'Total'], true, 0, [28, 32]);
    foreach ($datos['dias'] as $d => $v) {
        if (!$queda(6)) { $pdf->AddPage(); }
        $linea($diaCorto($d), [(int)$v['n'], $usd((float)$v['total'])], false, 0, [28, 32]);
    }
}

/*----------  Detalle: dos líneas por movimiento  ----------*/
$W = [22, 58, 42, 22, 20, 26];        /* hora · cliente y reserva · forma · cajero · recibo · valor = 190 */
$cabDetalle = static function () use ($pdf, $W): void {
    $pdf->SetFont('Helvetica', 'B', 7.5);
    $pdf->SetFillColor(235, 235, 235);
    foreach (['Hora · fecha', 'Cliente · reserva', 'Forma de pago', 'Cajero', 'Recibo', 'Valor'] as $i => $t) {
        $pdf->Cell($W[$i], 6, $pdf->t($t), 0, 0, $i === 5 ? 'R' : 'L', true);
    }
    $pdf->Ln();
};
$seccion('Detalle · ' . count($movs) . (count($movs) === 1 ? ' movimiento' : ' movimientos') . ', en orden de hora', 30);
$cabDetalle();
$pdf->alSaltar = $cabDetalle;
$H = 4.4;
foreach ($movs as $m) {
    if (!$queda(2 * $H + 1)) { $pdf->AddPage(); }
    $sale = $esSalida($m);
    /* La hora arriba y la fecha (de la jornada) debajo: juntas no caben en la columna. */
    $arriba = [
        date('H:i', $m['ts']),
        (string)$m['cliente'],
        preg_replace('~\bTransferencia\b~u', 'Transf.', (string)$m['forma']),
        (string)$m['cajero'],
        (string)$m['recibo'],
        $usd(($sale ? -1 : 1) * (float)$m['valor']),
    ];
    $abajo = [
        $madrugada($m) ? date('d/m', strtotime($diaDe($m))) . ' · madrug.' : date('d/m/Y', strtotime($diaDe($m))),
        trim(($m['reserva'] !== '' ? $m['reserva'] . ' · ' : '') . $m['detalle']),
        $m['referencia'] !== '' ? 'Ref. ' . $m['referencia'] : '',
        '',
        '',
        $notaDe($m),
    ];
    $y0 = $pdf->GetY();
    foreach ($arriba as $i => $t) {
        $pdf->SetFont('Helvetica', ($i === 1 || $i === 5) ? 'B' : '', 8.2);
        if ($i === 5 && $sale) { $pdf->SetTextColor(185, 28, 28); }
        $pdf->Cell($W[$i], $H, $pdf->cabe($t, $W[$i]), 0, 0, $i === 5 ? 'R' : 'L');
        $pdf->SetTextColor(0, 0, 0);
    }
    $pdf->Ln();
    $pdf->SetFont('Helvetica', '', 6.8); $gris(105);
    foreach ($abajo as $i => $t) {
        /* La nota del valor puede ser larga: ocupa también las columnas de cajero y recibo si están vacías. */
        if ($i === 3 && $abajo[5] !== '') { continue; }
        if ($i === 4 && $abajo[5] !== '') { continue; }
        $ancho = $i === 5 && $t !== '' ? $W[3] + $W[4] + $W[5] : $W[$i];
        if ($i === 5 && $t !== '') { $pdf->SetX(10 + $W[0] + $W[1] + $W[2]); }
        $pdf->Cell($ancho, $H, $pdf->cabe($t, $ancho), 0, 0, $i === 5 ? 'R' : 'L');
    }
    $pdf->Ln();
    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetDrawColor(225, 225, 225);
    $pdf->Line(10, $pdf->GetY() + 0.4, 10 + $UTIL, $pdf->GetY() + 0.4);
    $pdf->SetDrawColor(0, 0, 0);
    $pdf->SetY($pdf->GetY() + 1);
}
$pdf->alSaltar = null;

$contenido = $pdf->Output('S');
/* Primero se genera y después van las cabeceras: si algo falla, el aviso no llega como «PDF». */
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $nombreArchivo . '.pdf"');
header('Content-Length: ' . strlen($contenido));
header('Cache-Control: private, no-store');
echo $contenido;
exit();
