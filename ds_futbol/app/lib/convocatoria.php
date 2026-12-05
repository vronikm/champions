<?php
/*
| La convocatoria de un partido como imagen GD.
|
| Mismo esquema que app/lib/tarjeta_cumple.php: este archivo SÓLO DIBUJA. Qué
| fondo se usa y dónde cae cada texto lo decide la plantilla activa
| (convocatoria_plantilla, editable en Core › Convocatoria, migración 107);
| qué partido y qué jugadores, la pantalla convocatoria/{torneo}/{equipo}/.
|
| Todo en porcentaje del fondo. Las «y» son la parte de ARRIBA de cada caja,
| para que el editor de Core enseñe la caja donde de verdad cae el texto.
|
| Al final se AÑADE debajo del fondo una franja con el pie de Core ›
| Organización (escuela_pie_pdf), el mismo de los recibos PDF: añadida y no
| encima, para no tapar nada del diseño.
*/

if (!function_exists('convocatoria_imagen')) {

    /** Carpeta de los fondos (la misma que usa Core al subirlos). */
    function convocatoria_carpeta(): string
    {
        return realpath(__DIR__ . '/../..') . '/app/views/imagenes/convocatorias/';
    }

    /**
     * Sustituye {torneo} {rival} {dia} {fecha} {hora} {lugar} {equipo}
     * {categoria} y quita los separadores que quedan colgando si algún dato
     * vino vacío («Sábado  · » → «Sábado»).
     */
    function convocatoria_texto(string $plantilla, array $d): string
    {
        $ts   = strtotime((string)($d['fecha'] ?? '')) ?: null;
        $dias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
        $mes  = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
                 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

        /* «Torneo {torneo}» con un torneo que ya se llama «Torneo …» (o lo
           escribieron así en el formulario) no repite la palabra: la que va
           delante de {torneo} en la plantilla se quita del nombre. */
        $torneo = trim((string)($d['torneo'] ?? ''));
        if (preg_match('/(\p{L}+)\s+\{torneo\}/u', $plantilla, $m)) {
            $torneo = preg_replace('/^' . preg_quote($m[1], '/') . '(?:\s+|$)/iu', '', $torneo, 1) ?? $torneo;
        }

        $t = strtr($plantilla, [
            '{torneo}'    => $torneo,
            '{rival}'     => (string)($d['rival'] ?? ''),
            '{dia}'       => $ts ? mb_convert_case($dias[(int)date('w', $ts)], MB_CASE_TITLE, 'UTF-8') : '',
            '{fecha}'     => $ts ? date('j', $ts) . ' de ' . $mes[(int)date('n', $ts)] : '',
            '{hora}'      => (string)($d['hora'] ?? ''),
            '{lugar}'     => (string)($d['lugar'] ?? ''),
            '{equipo}'    => (string)($d['equipo'] ?? ''),
            '{categoria}' => (string)($d['categoria'] ?? ''),
        ]);

        $t = preg_replace('/\s+/u', ' ', $t);
        $t = preg_replace('/^[\s·\-|,]+|[\s·\-|,]+$/u', '', $t);
        return trim((string)$t);
    }

    /** La primera fuente TrueType que exista (misma lista que la tarjeta). */
    function convocatoria_fuente(bool $negrita = true): ?string
    {
        $base = realpath(__DIR__ . '/../..');
        $lista = $negrita ? [
            $base . '/app/views/dist/fonts/OpenSans-Bold.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/dejavu-sans-fonts/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
            '/usr/share/fonts/liberation/LiberationSans-Bold.ttf',
            'C:/Windows/Fonts/arialbd.ttf',
        ] : [
            $base . '/app/views/dist/fonts/OpenSans-Regular.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/dejavu-sans-fonts/DejaVuSans.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf',
            '/usr/share/fonts/liberation/LiberationSans-Regular.ttf',
            'C:/Windows/Fonts/arial.ttf',
        ];
        foreach ($lista as $f) {
            if (is_file($f)) { return $f; }
        }
        return $negrita ? null : convocatoria_fuente(true);
    }

    /** «#RRGGBB» al color del lienzo. */
    function convocatoria_color($img, string $hex)
    {
        $hex = ltrim($hex, '#');
        if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) { $hex = 'FFFFFF'; }
        return imagecolorallocate($img, hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
    }

    /**
     * Ancho en píxeles y subida/bajada de la línea para una letra dada.
     * La altura sale de una muestra fija y no del texto: así dos líneas de
     * la lista quedan alineadas aunque una lleve tildes y la otra no.
     */
    function convocatoria_medir(float $tam, string $fuente, string $texto): array
    {
        $b = imagettfbbox($tam, 0, $fuente, $texto);
        $m = imagettfbbox($tam, 0, $fuente, 'ÁÉÑHgjy');
        return [
            'ancho' => abs($b[2] - $b[0]),
            'sube'  => -min($m[5], $m[7]),
            'baja'  => max($m[1], $m[3]),
        ];
    }

    /**
     * Escribe un texto en su caja: arriba en $y, alineado I/C/D y encogido
     * hasta que quepa en el ancho. $alto es la altura de la línea en píxeles.
     */
    function convocatoria_escribir($img, string $texto, int $x, int $y, int $ancho, int $alto,
                                   string $alinea, $color, ?string $fuente): void
    {
        if ($texto === '' || $ancho <= 0) { return; }

        if ($fuente === null) {
            /* Sin TrueType: la fuente de mapa de bits, mejor que nada. */
            $tw = strlen($texto) * imagefontwidth(5);
            $px = match ($alinea) { 'I' => $x, 'D' => $x + $ancho - $tw, default => $x + (int)(($ancho - $tw) / 2) };
            imagestring($img, 5, $px, $y, $texto, $color);
            return;
        }

        /* La letra se calcula para que la línea mida $alto: en GD el tamaño
           va en puntos y la línea de OpenSans mide unas 1,36 veces eso. */
        $tam = max(6.0, $alto / 1.36);
        $m = convocatoria_medir($tam, $fuente, $texto);
        while ($m['ancho'] > $ancho && $tam > 6) {
            $tam *= 0.95;
            $m = convocatoria_medir($tam, $fuente, $texto);
        }

        $px = match ($alinea) {
            'I' => $x,
            'D' => $x + $ancho - $m['ancho'],
            default => $x + (int)(($ancho - $m['ancho']) / 2),
        };
        /* Centrado en vertical dentro de su línea. */
        $base = $y + (int)(($alto - ($m['sube'] + $m['baja'])) / 2) + $m['sube'];
        imagettftext($img, $tam, 0, (int)$px, (int)$base, $color, $fuente, $texto);
    }

    /**
     * La lista de convocados repartida en columnas dentro de su caja.
     *
     * Cada jugador es ['t' => '1. NOMBRE', 'x' => 'DELANTERO' o '']. La
     * posición («x») va detrás del nombre, a menor tamaño y atenuada: lo
     * que se lee primero es el nombre. Sin posición, sólo el nombre.
     *
     * Con columnas en automático se prueba con 1, 2 y 3 y se queda la que
     * permite la letra más grande: 8 jugadores caben en una columna, 25 no.
     */
    function convocatoria_lista($img, array $items, array $caja, int $tamMax, int $columnasFijas,
                                string $hex, ?string $fuente): void
    {
        $n = count($items);
        if ($n === 0 || $caja['w'] <= 0 || $caja['h'] <= 0) { return; }

        $color = convocatoria_color($img, $hex);
        /* La posición, en el mismo color con algo de transparencia (GD:
           0 opaco, 127 invisible). */
        $h = ltrim($hex, '#');
        $colorPos = preg_match('/^[0-9a-fA-F]{6}$/', $h)
            ? imagecolorallocatealpha($img, hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2)), 40)
            : $color;
        $SEP = '  ·  ';
        $PROP = 0.72;   /* tamaño de la posición respecto al nombre */

        /* Ancho de un jugador a un tamaño dado (nombre + separador + posición). */
        $anchoDe = static function (array $it, float $tam) use ($fuente, $SEP, $PROP): int {
            if ($fuente === null) { return 0; }
            $w = convocatoria_medir($tam, $fuente, $it['t'])['ancho'];
            if ($it['x'] !== '') { $w += convocatoria_medir($tam * $PROP, $fuente, $SEP . $it['x'])['ancho']; }
            return $w;
        };

        $hueco = (int) round($caja['w'] * 0.03);
        $opciones = $columnasFijas >= 1 && $columnasFijas <= 3 ? [$columnasFijas] : [1, 2, 3];

        $mejor = null;
        foreach ($opciones as $cols) {
            if ($cols > $n) { continue; }
            $filas = (int) ceil($n / $cols);
            $alto  = (int) min($tamMax, floor($caja['h'] / $filas));
            $anchoCol = (int) floor(($caja['w'] - $hueco * ($cols - 1)) / $cols);

            /* La letra que deja ese alto, encogida si el jugador más largo no
               cabe en el ancho de la columna. */
            $tam = max(6.0, $alto * 0.85 / 1.36);
            if ($fuente !== null) {
                $largo = 0;
                foreach ($items as $it) { $largo = max($largo, $anchoDe($it, $tam)); }
                if ($largo > $anchoCol) { $tam *= $anchoCol / $largo; }
            }
            if ($mejor === null || $tam > $mejor['tam'] + 0.01) {
                $mejor = ['cols' => $cols, 'filas' => $filas, 'alto' => $alto,
                          'anchoCol' => $anchoCol, 'tam' => $tam];
            }
        }
        if ($mejor === null) { return; }

        /* Con una sola columna, centrada; con varias, cada una alineada a su
           izquierda y el bloque centrado en la caja. */
        $una = $mejor['cols'] === 1;
        $y0  = $caja['y'] + (int)(($caja['h'] - $mejor['filas'] * $mejor['alto']) / 2);

        $anchoReal = $mejor['anchoCol'];
        if (!$una && $fuente !== null) {
            $anchoReal = 0;
            foreach ($items as $it) { $anchoReal = max($anchoReal, $anchoDe($it, $mejor['tam'])); }
            $anchoReal = min($anchoReal, $mejor['anchoCol']);
        }
        $bloque = $mejor['cols'] * $anchoReal + ($mejor['cols'] - 1) * $hueco;
        $x0 = $caja['x'] + (int) max(0, ($caja['w'] - $bloque) / 2);

        foreach (array_values($items) as $i => $it) {
            $col = intdiv($i, $mejor['filas']);
            $fil = $i % $mejor['filas'];
            $x = $una ? $caja['x'] : $x0 + $col * ($anchoReal + $hueco);
            $w = $una ? $caja['w'] : $anchoReal;
            $y = $y0 + $fil * $mejor['alto'];

            if ($fuente === null) {
                $t = $it['t'] . ($it['x'] !== '' ? ' - ' . $it['x'] : '');
                convocatoria_escribir($img, $t, $x, $y, $w, $mejor['alto'], $una ? 'C' : 'I', $color, null);
                continue;
            }
            $m = convocatoria_medir($mejor['tam'], $fuente, $it['t']);
            $px = $una ? $x + (int)(($w - $anchoDe($it, $mejor['tam'])) / 2) : $x;
            $base = $y + (int)(($mejor['alto'] - ($m['sube'] + $m['baja'])) / 2) + $m['sube'];
            imagettftext($img, $mejor['tam'], 0, (int)$px, (int)$base, $color, $fuente, $it['t']);
            /* La posición en la MISMA línea base que el nombre. */
            if ($it['x'] !== '') {
                imagettftext($img, $mejor['tam'] * $PROP, 0, (int)($px + $m['ancho']), (int)$base, $colorPos, $fuente, $SEP . $it['x']);
            }
        }
    }

    /**
     * Dibuja la convocatoria. $d:
     *   torneo, rival, fecha (Y-m-d), hora (H:i), lugar, equipo, categoria
     *   jugadores: lista de nombres ya en el orden en que deben salir.
     * $p: una fila de convocatoria_plantilla.
     *
     * Devuelve la imagen GD (con el pie ya añadido si corresponde).
     */
    function convocatoria_imagen(array $d, array $p)
    {
        /* ── El fondo. basename(): el nombre viene de la base. ── */
        $ruta  = convocatoria_carpeta() . basename((string) $p['plantilla_archivo']);
        $fondo = null;
        $tipo  = is_file($ruta) ? (@getimagesize($ruta)[2] ?? 0) : 0;
        if ($tipo === IMAGETYPE_PNG)  { $fondo = @imagecreatefrompng($ruta); }
        if ($tipo === IMAGETYPE_JPEG) { $fondo = @imagecreatefromjpeg($ruta); }

        if ($fondo) {
            $W = imagesx($fondo);
            $H = imagesy($fondo);
            $img = imagecreatetruecolor($W, $H);
            imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
            imagealphablending($img, true);
            imagecopy($img, $fondo, 0, 0, 0, 0, $W, $H);
            imagedestroy($fondo);
        } else {
            /* Sin fondo subido todavía: verde liso del tamaño de un cartel
               de redes (4:5), para que la pantalla funcione desde el día uno. */
            $W = 1080; $H = 1350;
            $img = imagecreatetruecolor($W, $H);
            imagefill($img, 0, 0, convocatoria_color($img, '#0B3D20'));
        }

        $pxW = static fn($v): int => (int) round($W * (float)$v / 100);
        $pxH = static fn($v): int => (int) round($H * (float)$v / 100);
        $may = ($p['mayusculas'] ?? 'S') === 'S';
        $fmt = static fn(string $t): string => $may ? mb_strtoupper($t, 'UTF-8') : $t;
        $fuente = convocatoria_fuente(true);

        /* ── Los cuatro textos ── */
        foreach (['torneo', 'rival', 'fecha', 'lugar'] as $k) {
            $texto = $fmt(convocatoria_texto((string) $p[$k . '_texto'], $d));
            convocatoria_escribir($img, $texto, $pxW($p[$k . '_x']), $pxH($p[$k . '_y']),
                $pxW($p[$k . '_ancho']), max(8, $pxW($p[$k . '_tam'])),
                (string) $p[$k . '_alinea'], convocatoria_color($img, (string) $p[$k . '_color']), $fuente);
        }

        /* ── La lista ── */
        $numerar = ($p['lista_numerar'] ?? 'S') === 'S';
        $items = [];
        foreach (array_values($d['jugadores'] ?? []) as $i => $j) {
            /* ['nombre', 'posicion'] o, por compatibilidad, sólo el nombre. */
            $nom = is_array($j) ? (string)($j['nombre'] ?? '') : (string) $j;
            $pos = is_array($j) ? trim((string)($j['posicion'] ?? '')) : '';
            /* «No definido» no se pone: sólo una posición de verdad. */
            if (mb_strtolower($pos, 'UTF-8') === 'no definido') { $pos = ''; }
            $items[] = ['t' => ($numerar ? ($i + 1) . '. ' : '') . $fmt($nom), 'x' => $pos !== '' ? $fmt($pos) : ''];
        }
        convocatoria_lista($img, $items,
            ['x' => $pxW($p['lista_x']), 'y' => $pxH($p['lista_y']),
             'w' => $pxW($p['lista_ancho']), 'h' => $pxH($p['lista_alto'])],
            max(8, $pxW($p['lista_tam'])), (int) $p['lista_columnas'],
            (string) $p['lista_color'], $fuente);

        /* ── El pie de Core › Organización, en una franja añadida ── */
        if (($p['pie_activo'] ?? 'S') === 'S') {
            if (!function_exists('ds_pie_pdf_texto') && defined('DS_HUB_PATH')) {
                require_once DS_HUB_PATH . 'ds_core/inc/organizacion.php';
            }
            $pie = function_exists('ds_pie_pdf_texto') ? ds_pie_pdf_texto() : '';
            if ($pie !== '') {
                $alto  = max(24, (int) round($W * 0.035));
                $final = imagecreatetruecolor($W, $H + $alto);
                imagecopy($final, $img, 0, 0, 0, 0, $W, $H);
                imagedestroy($img);
                imagefilledrectangle($final, 0, $H, $W - 1, $H + $alto - 1,
                    convocatoria_color($final, (string) $p['pie_fondo']));
                $margen = (int) round($W * 0.03);
                convocatoria_escribir($final, $pie, $margen, $H + (int) round($alto * 0.2),
                    $W - 2 * $margen, (int) round($alto * 0.6), 'C',
                    convocatoria_color($final, (string) $p['pie_color']), convocatoria_fuente(false));
                $img = $final;
            }
        }

        return $img;
    }
}
