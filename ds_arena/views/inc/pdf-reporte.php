<?php
/*
|--------------------------------------------------------------------------
| DsPdfReporteArena — la hoja PDF de los reportes de Arena (2026-12-01)
|--------------------------------------------------------------------------
| FPDF con la cabecera (logo de la sede, título y contexto, raya del tono
| de Arena) y el pie («Generado el … por …» y «Página X de N»). La usan
| exportar-reportePagos.php y exportar-posVentas.php, y también Natación
| (ds_natacion/views/inc/exportar-caja.php: Ingresos y Egresos), con su
| propio $tono.
|
| $alSaltar: lo que se repite arriba al cambiar de página (las cabeceras
| de la tabla que se está dibujando). t() pasa el texto a Windows-1252,
| que es lo que hablan las fuentes de FPDF; cabe() lo recorta con «…».
*/

require_once DS_HUB_PATH . 'ds_futbol/app/lib/fpdf.php';

if (!class_exists('DsPdfReporteArena')) {
    /** FPDF con la cabecera y el pie del reporte. */
    class DsPdfReporteArena extends FPDF
    {
        public string $titulo = '';
        public string $subtitulo = '';
        public string $pieTexto = '';
        public int $sedeLogo = 0;
        /** Color de la raya de la cabecera (RGB). Natación usa el suyo (2026-12-02). */
        public array $tono = [14, 116, 144];
        /** Lo que se repite arriba al cambiar de página (las cabeceras de una tabla). */
        public $alSaltar = null;

        /** UTF-8 → Windows-1252, que es lo que hablan las fuentes de FPDF. */
        public function t(string $s): string
        {
            $s = str_replace("\u{2212}", '-', $s);   /* el signo menos no existe en Windows-1252 */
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
            $conLogo = function_exists('ds_logo_dibujar') && ds_logo_dibujar($this, $this->sedeLogo, $x, 7, 22, 13, 'L');
            $tx = $conLogo ? $x + 25 : $x;
            $this->SetXY($tx, 8);
            $this->SetFont('Helvetica', 'B', 12.5);
            $this->SetTextColor(20, 20, 20);
            $this->Cell(0, 5.5, $this->t($this->titulo), 0, 2, 'L');
            $this->SetFont('Helvetica', '', 8.5);
            $this->SetTextColor(90, 90, 90);
            $this->Cell(0, 4.5, $this->cabe($this->subtitulo, $this->GetPageWidth() - $tx - $this->rMargin), 0, 0, 'L');
            $this->SetDrawColor($this->tono[0], $this->tono[1], $this->tono[2]);
            $this->SetLineWidth(0.5);
            $this->Line($x, 22, $this->GetPageWidth() - $this->rMargin, 22);
            $this->SetLineWidth(0.2);
            $this->SetDrawColor(0, 0, 0);
            $this->SetTextColor(0, 0, 0);
            $this->SetY(26);
            if (is_callable($this->alSaltar) && $this->PageNo() > 1) { ($this->alSaltar)(); }
        }

        public function Footer(): void
        {
            $this->SetY(-13);
            $this->SetFont('Helvetica', '', 7);
            $this->SetTextColor(110, 110, 110);
            $this->Cell(0, 4, $this->t($this->pieTexto), 0, 0, 'L');
            $this->SetX($this->lMargin);
            $this->Cell(0, 4, $this->t('Página ' . $this->PageNo() . ' de {nb}'), 0, 0, 'R');
            $this->SetTextColor(0, 0, 0);
        }
    }
}
