<?php
/*
|--------------------------------------------------------------------------
| Insights › Becas › Alumnos con Beca 100 % — PDF y Excel (2026-12-01)
|--------------------------------------------------------------------------
| Una ficha por alumno: la foto, sus datos (cédula, edad, sede, horario,
| ingreso, desde cuándo tiene la beca, el motivo y la asistencia del mes) y
| los de su representante para ubicarlo (parentesco, cédula, celular,
| correo).
|
| Lo incluye exportar-view.php DESPUÉS de comprobar puede_exportar('becas')
| y auditar; recibe $datos (con $datos['informe'] de datosExportables()),
| $formato ('pdf' | 'xlsx') y $nombreArchivo. Los alumnos son los de la
| pantalla: salen del mismo insightsController::becados().
|
| DATOS DE MENORES (LOPDP). El archivo saca del sistema fotos y cédulas de
| menores: el pie de cada página lo dice, y la descarga queda auditada.
| Las fotos viajan reducidas (miniatura JPEG), no el original.
*/

$inf     = $datos['informe'];
$alumnos = $inf['alumnos'];
$org     = trim((string) $inf['organizacion']);
$titulo  = 'Alumnos con ' . $inf['tipo'];
$sub     = ($org !== '' ? $org . ' · ' : '') . $inf['mes'] . ' · ' . count($alumnos)
         . (count($alumnos) === 1 ? ' alumno activo' : ' alumnos activos');
$genera  = 'Generado el ' . date('d/m/Y H:i') . ' por ' . ds_nombre_usuario();
$AVISO   = 'Contiene datos personales de menores de edad: uso interno, no difundir (LOPDP).';

$dia  = static fn(?string $f): string => $f ? date('d/m/Y', strtotime($f)) : '';
$edad = static fn(array $al): string => $al['edad'] === null ? '' : $al['edad'] . ($al['edad'] === 1 ? ' año' : ' años');

/*
| Miniatura de la foto: JPEG de 300 px de lado mayor (con GD). Un PDF o un
| Excel con 30 fotos de teléfono pesaría decenas de MB; así, unos cientos de
| KB. Sin GD se usa el original si es JPEG o PNG. Las temporales se borran
| al terminar la petición.
*/
$temporales = [];
register_shutdown_function(static function () use (&$temporales): void {
    foreach ($temporales as $t) { if (is_file($t)) { @unlink($t); } }
});
$miniatura = static function (string $ruta) use (&$temporales): string {
    if ($ruta === '' || !is_file($ruta)) { return ''; }
    $info = @getimagesize($ruta);
    if (!$info || $info[0] <= 0 || $info[1] <= 0) { return ''; }
    if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
        $src = @imagecreatefromstring((string) file_get_contents($ruta));
        if ($src !== false) {
            $escala = min(1, 300 / max($info[0], $info[1]));
            $w = max(1, (int) round($info[0] * $escala));
            $h = max(1, (int) round($info[1] * $escala));
            $dst = imagecreatetruecolor($w, $h);
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));   /* PNG transparente → fondo blanco */
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, $info[0], $info[1]);
            $tmp = tempnam(sys_get_temp_dir(), 'dsb');
            if ($tmp !== false && imagejpeg($dst, $tmp, 82)) {
                unset($src, $dst);   /* imagedestroy() no hace nada desde PHP 8 y es obsoleta en 8.5 */
                /* Con extensión: FPDF deduce el tipo de la imagen por ella. */
                $jpg = $tmp . '.jpg';
                if (@rename($tmp, $jpg)) { $temporales[] = $jpg; return $jpg; }
                @unlink($tmp);
                return '';
            }
            unset($src, $dst);   /* imagedestroy() no hace nada desde PHP 8 y es obsoleta en 8.5 */
            if ($tmp !== false) { @unlink($tmp); }
        }
    }
    return in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) ? $ruta : '';
};

/*==============================================================
| EXCEL (.xlsx) — una fila por alumno, con su foto
|==============================================================
*/
if ($formato === 'xlsx') {
    require_once __DIR__ . '/xlsx.php';

    $x = new DsXlsx(mb_substr($inf['tipo'] . ' ' . $inf['mes'], 0, 31, 'UTF-8'));
    $x->impresion(true, $titulo . ' · ' . $inf['mes'], $AVISO);
    $x->anchos([5, 11, 20, 20, 13, 12, 7, 16, 24, 12, 12, 26, 11, 28, 12, 14, 13, 28]);

    $cab   = ['b' => true, 'color' => 'FFFFFF', 'fondo' => '15803D', 'borde' => true, 'h' => 'center', 'ajustar' => true];
    $celda = ['borde' => true, 'v' => 'center', 'ajustar' => true];
    $repre = ['borde' => true, 'v' => 'center', 'ajustar' => true, 'fondo' => 'F3F7F4'];

    /* Cabecera: logo, título y contexto. */
    $x->alto(0, 42);
    $logo = function_exists('ds_logo_ruta') ? ds_logo_ruta(0) : '';
    $x->imagen($logo, 0, 1, 52, 40);
    $x->combinar(0, 2, 0, 17);
    $x->celda(0, 2, $titulo, ['b' => true, 'tam' => 15, 'v' => 'center']);
    $x->combinar(1, 2, 1, 17);
    $x->celda(1, 2, $sub, ['tam' => 10, 'color' => '444444']);
    $x->combinar(2, 2, 2, 17);
    $x->celda(2, 2, $genera . '. ' . $AVISO, ['i' => true, 'tam' => 9, 'color' => '7A7A7A']);

    /* Grupos de columnas: el alumno y su representante. */
    $x->combinar(4, 0, 4, 12, ['b' => true, 'fondo' => 'DCEFE2', 'borde' => true, 'h' => 'center']);
    $x->celda(4, 0, 'ALUMNO', ['b' => true, 'fondo' => 'DCEFE2', 'borde' => true, 'h' => 'center']);
    $x->combinar(4, 13, 4, 17, ['b' => true, 'fondo' => 'FFF3D6', 'borde' => true, 'h' => 'center']);
    $x->celda(4, 13, 'REPRESENTANTE', ['b' => true, 'fondo' => 'FFF3D6', 'borde' => true, 'h' => 'center']);

    $CAB = ['N°', 'Foto', 'Apellidos', 'Nombres', 'Cédula', 'F. nacimiento', 'Edad', 'Sede', 'Horario',
            'Ingreso', 'Beca desde', 'Motivo', 'Asistencia del mes %',
            'Nombre', 'Parentesco', 'Cédula', 'Celular', 'Correo'];
    $x->alto(5, 30);
    foreach ($CAB as $c => $t) { $x->celda(5, $c, $t, $cab); }

    $fila = 6;
    foreach ($alumnos as $i => $al) {
        $x->alto($fila, 62);
        $x->celda($fila, 0, $i + 1, $celda + ['h' => 'center']);
        $x->celda($fila, 1, null, $celda);
        $x->imagen($miniatura($al['fotoRuta']), $fila, 1, 56, 58);
        $x->celda($fila, 2, $al['apellidos'], $celda + ['b' => true]);
        $x->celda($fila, 3, $al['nombres'], $celda + ['b' => true]);
        $x->celda($fila, 4, $al['cedula'], $celda);                                   /* texto: conserva el 0 inicial */
        $x->celda($fila, 5, $al['nacimiento'] ? DsXlsx::serie($al['nacimiento']) : '', $celda + ['fmt' => 'fecha', 'h' => 'center']);
        $x->celda($fila, 6, $al['edad'], $celda + ['h' => 'center']);
        $x->celda($fila, 7, $al['sede'], $celda);
        $x->celda($fila, 8, $al['horario'] !== '' ? $al['horario'] : 'Sin horario', $celda);
        $x->celda($fila, 9, $al['ingreso'] ? DsXlsx::serie($al['ingreso']) : '', $celda + ['fmt' => 'fecha', 'h' => 'center']);
        $x->celda($fila, 10, $al['desde'] ? DsXlsx::serie($al['desde']) : '', $celda + ['fmt' => 'fecha', 'h' => 'center']);
        $x->celda($fila, 11, $al['detalle'], $celda);
        $x->celda($fila, 12, $al['asistencia'] === null ? 'Sin registros' : round($al['asistencia'], 1), $celda + ['h' => 'center', 'fmt' => 'dinero']);
        $x->celda($fila, 13, $al['repre'] !== '' ? $al['repre'] : 'Sin representante', $repre + ['b' => true]);
        $x->celda($fila, 14, $al['parentesco'], $repre);
        $x->celda($fila, 15, $al['repreCedula'], $repre);
        $x->celda($fila, 16, $al['celular'], $repre);
        $x->celda($fila, 17, $al['correo'], $repre);
        $fila++;
    }
    if ($alumnos === []) {
        $x->combinar($fila, 0, $fila, 17);
        $x->celda($fila, 0, 'Ningún alumno activo con ' . $inf['tipo'] . ' en ' . $inf['mes'] . '.', ['i' => true]);
    }

    $bin = $x->binario();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $nombreArchivo . '.xlsx"');
    header('Content-Length: ' . strlen($bin));
    header('Cache-Control: no-store');
    echo $bin;
    exit();
}

/*==============================================================
| PDF — A4 vertical, una ficha por alumno
|==============================================================
*/
require_once DS_HUB_PATH . 'ds_futbol/app/lib/fpdf.php';

if (!class_exists('DsPdfBecados')) {
    class DsPdfBecados extends FPDF
    {
        public string $titulo = '';
        public string $subtitulo = '';
        public string $pieTexto = '';

        /** UTF-8 → Windows-1252, que es lo que hablan las fuentes de FPDF. */
        public function t(string $s): string
        {
            $c = @mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
            return is_string($c) ? $c : $s;
        }

        /** El texto recortado con «…» para que quepa en $ancho. */
        public function cabe(string $s, float $ancho): string
        {
            $s = $this->t($s);
            $max = $ancho - 2 * $this->cMargin;
            if ($this->GetStringWidth($s) <= $max) { return $s; }
            $p = chr(133);
            while ($s !== '' && $this->GetStringWidth($s . $p) > $max) { $s = substr($s, 0, -1); }
            return rtrim($s) . $p;
        }

        public function Header(): void
        {
            $x = $this->lMargin;
            $conLogo = function_exists('ds_logo_dibujar') && ds_logo_dibujar($this, 0, $x, 6, 22, 13, 'L');
            $tx = $conLogo ? $x + 25 : $x;
            $this->SetXY($tx, 7);
            $this->SetFont('Helvetica', 'B', 13);
            $this->SetTextColor(20, 20, 20);
            $this->Cell(0, 6, $this->t($this->titulo), 0, 2, 'L');
            $this->SetFont('Helvetica', '', 8.5);
            $this->SetTextColor(90, 90, 90);
            $this->Cell(0, 4.5, $this->t($this->subtitulo), 0, 0, 'L');
            $this->SetDrawColor(21, 128, 61);
            $this->SetLineWidth(0.5);
            $this->Line($x, 21, $this->GetPageWidth() - $this->rMargin, 21);
            $this->SetLineWidth(0.2);
            $this->SetDrawColor(0, 0, 0);
            $this->SetTextColor(0, 0, 0);
            $this->SetY(24);
        }

        public function Footer(): void
        {
            $this->SetY(-12);
            $this->SetFont('Helvetica', 'I', 7);
            $this->SetTextColor(110, 110, 110);
            $this->Cell(0, 4, $this->t($this->pieTexto), 0, 0, 'L');
            $this->SetX($this->lMargin);
            $this->SetFont('Helvetica', '', 7);
            $this->Cell(0, 4, $this->t('Página ' . $this->PageNo() . ' de {nb}'), 0, 0, 'R');
            $this->SetTextColor(0, 0, 0);
        }

        /** «Etiqueta: valor» en una línea de $ancho, recortado si no cabe. */
        public function dato(float $x, float $y, float $ancho, string $etiqueta, string $valor): void
        {
            $this->SetXY($x, $y);
            $this->SetFont('Helvetica', '', 7.5);
            $this->SetTextColor(110, 110, 110);
            $e = $this->t($etiqueta . ' ');
            $we = $this->GetStringWidth($e) + 0.5;
            $this->Cell($we, 4.2, $e, 0, 0, 'L');
            $this->SetFont('Helvetica', 'B', 8);
            $this->SetTextColor(25, 25, 25);
            $this->Cell($ancho - $we, 4.2, $this->cabe($valor !== '' ? $valor : '—', $ancho - $we), 0, 0, 'L');
        }
    }
}

$pdf = new DsPdfBecados('P', 'mm', 'A4');
$pdf->titulo    = $titulo;
$pdf->subtitulo = $sub . ' · ' . $genera;
$pdf->pieTexto  = $AVISO;
$pdf->SetMargins(10, 10, 10);
$pdf->SetAutoPageBreak(false);
$pdf->AliasNbPages();
$pdf->AddPage();

if ($alumnos === []) {
    $pdf->SetFont('Helvetica', 'I', 10);
    $pdf->Cell(0, 8, $pdf->t('Ningún alumno activo con ' . $inf['tipo'] . ' en ' . $inf['mes'] . '.'), 0, 1);
}

$ALTO  = 40;                                     /* alto de una ficha */
$ANCHO = $pdf->GetPageWidth() - 20;
$limite = $pdf->GetPageHeight() - 16;
foreach ($alumnos as $i => $al) {
    $y = $pdf->GetY();
    if ($y + $ALTO > $limite) { $pdf->AddPage(); $y = $pdf->GetY(); }
    $x0 = 10;

    /* Marco y franja del representante. */
    $pdf->SetDrawColor(205, 212, 208);
    $pdf->Rect($x0, $y, $ANCHO, $ALTO);
    $xr = $x0 + 128;
    $pdf->SetFillColor(255, 248, 230);
    $pdf->Rect($xr, $y, $ANCHO - 128, $ALTO, 'DF');

    /* La foto, o las iniciales si no hay. */
    $fx = $x0 + 3; $fy = $y + 3; $fw = 26; $fh = $ALTO - 6;
    $foto = $miniatura($al['fotoRuta']);
    $dibujada = $foto !== '' && function_exists('ds_pdf_imagen_encajada') && ds_pdf_imagen_encajada($pdf, $foto, $fx, $fy, $fw, $fh, 'C');
    if (!$dibujada) {
        $pdf->SetFillColor(232, 240, 235);
        $pdf->Rect($fx, $fy, $fw, $fh, 'F');
        $ini = mb_strtoupper(mb_substr($al['nombres'], 0, 1) . mb_substr($al['apellidos'], 0, 1));
        $pdf->SetFont('Helvetica', 'B', 16);
        $pdf->SetTextColor(21, 128, 61);
        $pdf->SetXY($fx, $fy + $fh / 2 - 6);
        $pdf->Cell($fw, 8, $pdf->t($ini !== '' ? $ini : '?'), 0, 2, 'C');
        $pdf->SetFont('Helvetica', '', 6.5);
        $pdf->SetTextColor(110, 110, 110);
        $pdf->Cell($fw, 4, $pdf->t('sin foto'), 0, 0, 'C');
    }

    /* El alumno. */
    $ax = $x0 + 32; $aw = 128 - 34;
    $pdf->SetXY($ax, $y + 2.5);
    $pdf->SetFont('Helvetica', 'B', 10.5);
    $pdf->SetTextColor(20, 20, 20);
    $pdf->Cell($aw - 9, 5.5, $pdf->cabe(mb_strtoupper($al['apellidos']) . ' ' . $al['nombres'], $aw - 9), 0, 0, 'L');
    $pdf->SetFont('Helvetica', '', 7.5);
    $pdf->SetTextColor(110, 110, 110);
    $pdf->Cell(9, 5.5, $pdf->t('N° ' . ($i + 1)), 0, 0, 'R');

    $mitad = $aw / 2;
    $ly = $y + 9;
    $pdf->dato($ax, $ly, $mitad, 'Cédula:', $al['cedula']);
    $pdf->dato($ax + $mitad, $ly, $mitad, 'Edad:', trim($edad($al) . ($al['nacimiento'] ? ' (' . $dia($al['nacimiento']) . ')' : '')));
    $ly += 4.6;
    $pdf->dato($ax, $ly, $aw, 'Sede:', $al['sede']);
    $ly += 4.6;
    $pdf->dato($ax, $ly, $aw, 'Horario:', $al['horario'] !== '' ? $al['horario'] : 'Sin horario');
    $ly += 4.6;
    $pdf->dato($ax, $ly, $mitad, 'Ingreso:', $dia($al['ingreso']));
    $pdf->dato($ax + $mitad, $ly, $mitad, 'Beca desde:', $dia($al['desde']));
    $ly += 4.6;
    $pdf->dato($ax, $ly, $aw, 'Asistencia del mes:', $al['asistencia'] === null
        ? 'Sin registros'
        : number_format($al['asistencia'], 1) . ' % (' . $al['marcas'] . ($al['marcas'] === 1 ? ' día registrado)' : ' días registrados)'));
    $ly += 4.6;
    $pdf->dato($ax, $ly, $aw, 'Motivo:', $al['detalle']);

    /* El representante. */
    $rx = $xr + 3; $rw = $ANCHO - 128 - 6;
    $pdf->SetXY($rx, $y + 2.5);
    $pdf->SetFont('Helvetica', 'B', 6.5);
    $pdf->SetTextColor(150, 100, 0);
    $pdf->Cell($rw, 4, $pdf->t('REPRESENTANTE'), 0, 2, 'L');
    $pdf->SetFont('Helvetica', 'B', 9);
    $pdf->SetTextColor(20, 20, 20);
    $pdf->Cell($rw, 5, $pdf->cabe($al['repre'] !== '' ? $al['repre'] : 'Sin representante registrado', $rw), 0, 0, 'L');
    if ($al['repre'] !== '') {
        $ly = $y + 13;
        $pdf->dato($rx, $ly, $rw, 'Parentesco:', $al['parentesco']);
        $ly += 4.6;
        $pdf->dato($rx, $ly, $rw, 'Cédula:', $al['repreCedula']);
        $ly += 4.6;
        $pdf->dato($rx, $ly, $rw, 'Celular:', $al['celular']);
        $ly += 4.6;
        $pdf->dato($rx, $ly, $rw, 'Correo:', $al['correo']);
    }

    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetDrawColor(0, 0, 0);
    $pdf->SetY($y + $ALTO + 3);
}

$pdf->Output('D', $nombreArchivo . '.pdf');
exit();
