<?php
/*
| La convocatoria de un partido como imagen GD.
|
| Mismo esquema que app/lib/tarjeta_cumple.php: este archivo SÓLO DIBUJA. Qué
| fondo se usa y dónde cae cada pieza lo decide la plantilla activa
| (convocatoria_plantilla, editable en Core › Convocatoria, migraciones 107 y
| 109); qué partido y qué jugadores, la pantalla convocatoria/{torneo}/{equipo}/.
|
| Todo en porcentaje del fondo. Las «y» son la parte de ARRIBA de cada caja,
| para que el editor de Core enseñe la caja donde de verdad cae el texto.
|
| Las piezas (en el orden en que se dibujan):
|   título y subtítulo · torneo (con franja opcional) · escudos, «VS» y el
|   nombre de cada equipo · fecha y lugar (tarjetas con icono, o texto
|   suelto) · la nómina (con recuadro y título opcionales) · indicaciones ·
|   profesor. Un texto vacío o una pieza apagada no se dibuja: así una
|   plantilla de la 107 sin las columnas de la 109 sale igual que antes.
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

    /** Carpeta de los escudos de los rivales (se suben desde la convocatoria). */
    function convocatoria_carpeta_escudos(): string
    {
        return convocatoria_carpeta() . 'escudos/';
    }

    /**
     * Lo que puede llamarse un escudo guardado: rival_{id}_{fecha}.png o
     * torneo_{id}_{fecha}.png (PNG con fondo transparente, tal cual), o
     * «…_c.jpg»: un escudo SIN fondo transparente ya encuadrado en un
     * cuadrado, que en el cartel va dentro de un círculo.
     */
    function convocatoria_es_escudo(string $archivo): bool
    {
        return (bool) preg_match('~^(rival|torneo)_\d+_\d{14}(\.png|_c\.jpg)$~', $archivo);
    }

    /** ¿El escudo guardado va dentro de un círculo? (no tiene el fondo transparente) */
    function convocatoria_escudo_circular(string $archivo): bool
    {
        return (bool) preg_match('~_c\.jpg$~', $archivo);
    }

    /** Lado del cuadrado en que se guarda un escudo encuadrado para el círculo. */
    define('CONVOCATORIA_CIRCULO_LADO', 480);
    /** Límites del encuadre (los mismos que el editor del navegador). */
    define('CONVOCATORIA_CIRCULO_ZOOM', [0.3, 5.0]);
    define('CONVOCATORIA_CIRCULO_MOVER', 1.5);

    /**
     * El encuadre que llega del editor (dist/js/escudo-circulo.js):
     *   circulo_zoom   1 = la imagen entera cabe a lo ancho o alto del círculo
     *   circulo_x/y    corrimiento del centro, en diámetros del círculo
     *   circulo_fondo  color de lo que queda vacío, #RRGGBB
     * Devuelve null si no llegó (se encuadra solo), false si no es válido,
     * o ['zoom', 'x', 'y', 'fondo' => [r, g, b] | null].
     * Lo que se pasa de los límites se acota: no hay valor que rompa el dibujo.
     */
    function convocatoria_encuadre_recibido(array $p): array|false|null
    {
        if (!isset($p['circulo_zoom']) && !isset($p['circulo_x']) && !isset($p['circulo_y'])) { return null; }
        foreach (['circulo_zoom', 'circulo_x', 'circulo_y'] as $c) {
            if (!isset($p[$c]) || !is_numeric($p[$c]) || !is_finite((float) $p[$c])) { return false; }
        }
        $fondo = null;
        $hex = ltrim((string) ($p['circulo_fondo'] ?? ''), '#');
        if ($hex !== '') {
            if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) { return false; }
            $fondo = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
        }
        $m = CONVOCATORIA_CIRCULO_MOVER;
        return [
            'zoom'  => max(CONVOCATORIA_CIRCULO_ZOOM[0], min(CONVOCATORIA_CIRCULO_ZOOM[1], (float) $p['circulo_zoom'])),
            'x'     => max(-$m, min($m, (float) $p['circulo_x'])),
            'y'     => max(-$m, min($m, (float) $p['circulo_y'])),
            'fondo' => $fondo,
        ];
    }

    /**
     * El color de las esquinas (sobre blanco si son transparentes) y si las
     * cuatro se parecen: un logo con fondo liso, lo normal en un JPG.
     * Devuelve ['liso' => bool, 'color' => [r, g, b]].
     */
    function convocatoria_esquinas($src): array
    {
        $sw = imagesx($src); $sh = imagesy($src);
        $esq = [];
        foreach ([[0, 0], [$sw - 1, 0], [0, $sh - 1], [$sw - 1, $sh - 1]] as [$ex, $ey]) {
            $c = imagecolorat($src, $ex, $ey);
            $t = (($c >> 24) & 0x7F) / 127;
            $esq[] = [(int) round((($c >> 16) & 0xFF) * (1 - $t) + 255 * $t),
                      (int) round((($c >> 8) & 0xFF) * (1 - $t) + 255 * $t),
                      (int) round(($c & 0xFF) * (1 - $t) + 255 * $t)];
        }
        $liso = true;
        for ($i = 1; $i < 4 && $liso; $i++) {
            $liso = abs($esq[$i][0] - $esq[0][0]) + abs($esq[$i][1] - $esq[0][1]) + abs($esq[$i][2] - $esq[0][2]) <= 60;
        }
        $prom = [];
        for ($k = 0; $k < 3; $k++) { $prom[] = (int) round(array_sum(array_column($esq, $k)) / 4); }
        return ['liso' => $liso, 'color' => $prom];
    }

    /**
     * El encuadre cuando no llega uno (lo mismo que propone el editor al abrir):
     * fondo liso → el escudo entero y holgado, sobre el color de sus esquinas;
     * foto o fondo variado → la imagen llena el círculo, sobre blanco.
     */
    function convocatoria_encuadre_auto($src): array
    {
        $sw = imagesx($src); $sh = imagesy($src);
        $e  = convocatoria_esquinas($src);
        return $e['liso']
            ? ['zoom' => 0.8, 'x' => 0.0, 'y' => 0.0, 'fondo' => $e['color']]
            : ['zoom' => max($sw, $sh) / min($sw, $sh), 'x' => 0.0, 'y' => 0.0, 'fondo' => [255, 255, 255]];
    }

    /**
     * Dibuja el escudo encuadrado en un cuadrado de CONVOCATORIA_CIRCULO_LADO:
     * el cuadrado es el círculo de adentro del cartel. Misma cuenta que el
     * editor: con zoom 1 la imagen cabe entera en el cuadrado; x/y corren su
     * centro en lados del cuadrado.
     */
    function convocatoria_encuadrar($src, array $enc)
    {
        $lado = CONVOCATORIA_CIRCULO_LADO;
        $sw = imagesx($src); $sh = imagesy($src);
        $fondo = $enc['fondo'] ?? convocatoria_esquinas($src)['color'];
        $dst = imagecreatetruecolor($lado, $lado);
        imagefill($dst, 0, 0, imagecolorallocate($dst, $fondo[0], $fondo[1], $fondo[2]));
        imagealphablending($dst, true);
        $k  = min($lado / $sw, $lado / $sh) * (float) $enc['zoom'];
        $dw = max(1, (int) round($sw * $k)); $dh = max(1, (int) round($sh * $k));
        $x  = (int) round($lado / 2 + (float) $enc['x'] * $lado - $dw / 2);
        $y  = (int) round($lado / 2 + (float) $enc['y'] * $lado - $dh / 2);
        imagecopyresampled($dst, $src, $x, $y, 0, 0, $dw, $dh, $sw, $sh);
        return $dst;
    }

    /**
     * Lee y valida un escudo subido (el del rival o el de la escuela en un
     * torneo). Se valida ANTES de tocar la base: una imagen rechazada no
     * crea el rival ni cambia el torneo. Lo guarda convocatoria_escribir_escudo().
     *
     * Con $exigirTransparente (el escudo de la escuela en el torneo): sólo
     * PNG CON FONDO TRANSPARENTE; sobre el fondo del cartel, un escudo con su
     * recuadro blanco o de color se ve como una etiqueta pegada.
     * Sin él (el escudo del rival): PNG, JPG o WEBP. Si no tiene el fondo
     * transparente, o llega un $encuadre del editor, va dentro de un círculo:
     * se encuadra (con $encuadre o convocatoria_encuadre_auto) en un cuadrado
     * de 480 px y vuelve 'circulo' => true.
     * La transparencia se mira en el borde (convocatoria_fondo_transparente).
     *
     * Del archivo subido no llega nada más al servidor: se lee con GD y se
     * vuelve a dibujar, de 600 px como mucho (480 el encuadrado).
     * Hasta 4 MB, de 64 px a 16 megapíxeles.
     *
     * Devuelve ['img' => imagen GD, 'circulo' => bool]
     * o ['error' => texto para el usuario].
     */
    function convocatoria_leer_escudo(array $f, bool $exigirTransparente = true, ?array $encuadre = null): array
    {
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($f['tmp_name'] ?? ''))) {
            return ['error' => 'No llegó la imagen del escudo. Inténtelo de nuevo.'];
        }
        if ((int) $f['size'] > 4 * 1024 * 1024) {
            return ['error' => 'La imagen del escudo pesa más de 4 MB.'];
        }
        $tmp  = (string) $f['tmp_name'];
        $info = @getimagesize($tmp);
        $tipo = (int) ($info[2] ?? 0);
        if ($exigirTransparente && $tipo !== IMAGETYPE_PNG) {
            return ['error' => 'El escudo debe ser una imagen PNG con el fondo transparente.'];
        }
        if (!in_array($tipo, [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)
            || ($tipo === IMAGETYPE_WEBP && !function_exists('imagecreatefromwebp'))) {
            return ['error' => 'El escudo debe ser una imagen PNG, JPG o WEBP.'];
        }
        if ($info[0] < 64 || $info[1] < 64 || $info[0] * $info[1] > 16000000) {
            return ['error' => 'La imagen del escudo es demasiado pequeña o demasiado grande.'];
        }
        $src = match ($tipo) {
            IMAGETYPE_PNG  => @imagecreatefrompng($tmp),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($tmp),
            default        => @imagecreatefromwebp($tmp),
        };
        if (!$src) {
            return ['error' => 'No se pudo leer la imagen del escudo.'];
        }
        /* Un PNG de paleta devuelve índices, no colores: a color verdadero. */
        if (!imageistruecolor($src)) { imagepalettetotruecolor($src); }
        imagesavealpha($src, true);
        $transparente = convocatoria_fondo_transparente($src);
        if ($exigirTransparente && !$transparente) {
            imagedestroy($src);
            return ['error' => 'El escudo debe tener el fondo transparente: el PNG que eligió tiene fondo de color. Quítele el fondo (por ejemplo con remove.bg) y vuelva a subirlo.'];
        }
        if (!$exigirTransparente && ($encuadre !== null || !$transparente)) {
            $dst = convocatoria_encuadrar($src, $encuadre ?? convocatoria_encuadre_auto($src));
            imagedestroy($src);
            return ['img' => $dst, 'circulo' => true];
        }

        $sw = imagesx($src); $sh = imagesy($src);
        $k  = min(1, 600 / max($sw, $sh));
        $dw = max(1, (int) round($sw * $k)); $dh = max(1, (int) round($sh * $k));
        $dst = imagecreatetruecolor($dw, $dh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $dw, $dh, $sw, $sh);
        imagedestroy($src);
        return ['img' => $dst, 'circulo' => false];
    }

    /**
     * Guarda el escudo leído como «{prefijo}_{id}_{fecha}.png» (con su
     * transparencia) o, si va en círculo, «…_c.jpg»: JPG progresivo de
     * calidad 84, liviano para la web (unos 30-60 KB). Devuelve ['archivo'] o ['error'].
     */
    function convocatoria_escribir_escudo($dst, string $prefijo, int $id, bool $circulo = false): array
    {
        $carpeta = convocatoria_carpeta_escudos();
        if (!is_dir($carpeta) && !@mkdir($carpeta, 0755, true)) {
            imagedestroy($dst);
            return ['error' => 'No se pudo crear la carpeta de los escudos.'];
        }
        /* Nombre nuevo cada vez: si ya hay uno de este segundo (dos subidas
           seguidas), se espera al siguiente. Pisar el archivo dejaría la
           misma URL y el navegador seguiría mostrando el de antes. */
        for ($intento = 0; ; $intento++) {
            $archivo = $prefijo . '_' . $id . '_' . date('YmdHis') . ($circulo ? '_c.jpg' : '.png');
            if (!is_file($carpeta . $archivo) || $intento >= 8) { break; }
            usleep(250000);
        }
        if ($circulo) {
            imageinterlace($dst, true);
            $ok = imagejpeg($dst, $carpeta . $archivo, 84);
        } else {
            $ok = imagepng($dst, $carpeta . $archivo, 9);
        }
        imagedestroy($dst);
        return $ok ? ['archivo' => $archivo] : ['error' => 'No se pudo guardar el escudo.'];
    }

    /**
     * ¿El fondo es transparente? Se mira el borde de la imagen (unos 200
     * puntos repartidos por los cuatro lados): en un escudo recortado la
     * mayor parte del borde es transparente; en uno con fondo, casi nada.
     * Basta con que lo sea un 30 %: los escudos tocan el borde en algunos
     * puntos (la base, las puntas). En GD el alfa va de 0 (opaco) a 127.
     */
    function convocatoria_fondo_transparente($img): bool
    {
        $w = imagesx($img); $h = imagesy($img);
        $puntos = 0; $transparentes = 0;
        $mirar = static function (int $x, int $y) use ($img, &$puntos, &$transparentes): void {
            $puntos++;
            if (((imagecolorat($img, $x, $y) >> 24) & 0x7F) >= 100) { $transparentes++; }
        };
        for ($i = 0; $i < 50; $i++) {
            $x = (int) round(($w - 1) * $i / 49);
            $y = (int) round(($h - 1) * $i / 49);
            $mirar($x, 0); $mirar($x, $h - 1);
            $mirar(0, $y); $mirar($w - 1, $y);
        }
        return $transparentes >= $puntos * 0.3;
    }

    /** Borra un escudo guardado (sólo si el nombre es de los nuestros). */
    function convocatoria_borrar_escudo(string $archivo): void
    {
        if (convocatoria_es_escudo($archivo)) { @unlink(convocatoria_carpeta_escudos() . $archivo); }
    }

    /** Ruta de un escudo guardado, o null si el nombre no es válido o el archivo no está. */
    function convocatoria_ruta_escudo(string $archivo): ?string
    {
        if (!convocatoria_es_escudo($archivo)) { return null; }
        $ruta = convocatoria_carpeta_escudos() . $archivo;
        return is_file($ruta) ? $ruta : null;
    }

    /**
     * Sustituye {torneo} {rival} {dia} {fecha} {hora} {lugar} {equipo}
     * {categoria} {escuela} {sede} {profesor} {n} y quita los separadores que
     * quedan colgando si algún dato vino vacío («Sábado  · » → «Sábado»).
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
            '{escuela}'   => (string)($d['escuela'] ?? ''),
            '{sede}'      => (string)($d['sede'] ?? ''),
            '{profesor}'  => (string)($d['profesor'] ?? ''),
            '{n}'         => (string) count($d['jugadores'] ?? []),
        ]);

        $t = preg_replace('/\s+/u', ' ', $t);
        $t = preg_replace('/^[\s·\-–—|,]+|[\s·\-–—|,]+$/u', '', $t);
        $t = preg_replace('/\(\s*\)/u', '', (string) $t);   /* «Sendero ()» si falta la sede */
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

    /** Los iconos de las tarjetas: la Font Awesome que ya sirve el sistema. */
    function convocatoria_fuente_iconos(): ?string
    {
        $raiz = defined('DS_HUB_PATH') ? rtrim(DS_HUB_PATH, '/\\') : realpath(__DIR__ . '/../../..');
        $f = $raiz . '/ds_core/assets/vendor/fontawesome6/webfonts/fa-solid-900.ttf';
        return is_file($f) ? $f : null;
    }

    /** «#RRGGBB» al color del lienzo; $alfa de GD (0 opaco, 127 invisible). */
    function convocatoria_color($img, string $hex, int $alfa = 0)
    {
        $hex = ltrim($hex, '#');
        if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) { $hex = 'FFFFFF'; }
        return imagecolorallocatealpha($img, hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)), max(0, min(127, $alfa)));
    }

    /** ¿Es un color válido? (los de franja y recuadro pueden venir vacíos = sin ellos). */
    function convocatoria_hay_color(?string $hex): bool
    {
        return (bool) preg_match('/^#[0-9a-fA-F]{6}$/', (string) $hex);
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
     * Dónde y a qué tamaño queda un texto en su caja: arriba en $y, alineado
     * I/C/D y encogido hasta que quepa en el ancho. $alto es la altura de
     * la línea en píxeles. Sirve para dibujar algo DETRÁS antes del texto.
     */
    function convocatoria_ajustar(string $texto, int $x, int $y, int $ancho, int $alto, string $alinea, string $fuente): array
    {
        /* En GD el tamaño va en puntos y la línea de OpenSans mide unas
           1,36 veces eso. */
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
        return ['tam' => $tam, 'x' => (int) $px, 'base' => (int) $base, 'ancho' => $m['ancho']];
    }

    /** Escribe un texto de una línea en su caja (ver convocatoria_ajustar). */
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
        $a = convocatoria_ajustar($texto, $x, $y, $ancho, $alto, $alinea, $fuente);
        imagettftext($img, $a['tam'], 0, $a['x'], $a['base'], $color, $fuente, $texto);
    }

    /**
     * Un texto que puede ocupar DOS líneas (el nombre de un equipo bajo su
     * escudo: «Academia Josué Tenorio Fútbol Club» no cabe en una sin
     * volverse diminuto). Si cabe en una a su tamaño, va en una; si no, se
     * parte por la palabra que deja las dos líneas más parejas.
     */
    function convocatoria_escribir_dos($img, string $texto, int $x, int $y, int $ancho, int $alto,
                                       string $alinea, $color, ?string $fuente): void
    {
        if ($texto === '' || $ancho <= 0) { return; }
        if ($fuente === null || convocatoria_medir($alto / 1.36, $fuente, $texto)['ancho'] <= $ancho) {
            convocatoria_escribir($img, $texto, $x, $y, $ancho, $alto, $alinea, $color, $fuente);
            return;
        }
        $pal = preg_split('/\s+/u', $texto) ?: [$texto];
        if (count($pal) < 2) {
            convocatoria_escribir($img, $texto, $x, $y, $ancho, $alto, $alinea, $color, $fuente);
            return;
        }
        $tam = $alto / 1.36;
        $mejor = null;
        for ($i = 1; $i < count($pal); $i++) {
            $a = implode(' ', array_slice($pal, 0, $i));
            $b = implode(' ', array_slice($pal, $i));
            $w = max(convocatoria_medir($tam, $fuente, $a)['ancho'], convocatoria_medir($tam, $fuente, $b)['ancho']);
            if ($mejor === null || $w < $mejor[2]) { $mejor = [$a, $b, $w]; }
        }
        /* Las dos líneas al mismo tamaño: el de la que menos cabe. */
        $lin = (int) round($alto * 0.92);
        $t1 = convocatoria_ajustar($mejor[0], $x, $y, $ancho, $lin, $alinea, $fuente);
        $t2 = convocatoria_ajustar($mejor[1], $x, $y + $lin, $ancho, $lin, $alinea, $fuente);
        $tam = min($t1['tam'], $t2['tam']);
        foreach ([[$mejor[0], $y], [$mejor[1], $y + $lin]] as [$t, $yy]) {
            $m = convocatoria_medir($tam, $fuente, $t);
            $px = match ($alinea) { 'I' => $x, 'D' => $x + $ancho - $m['ancho'], default => $x + (int)(($ancho - $m['ancho']) / 2) };
            $base = $yy + (int)(($lin - ($m['sube'] + $m['baja'])) / 2) + $m['sube'];
            imagettftext($img, $tam, 0, (int) $px, (int) $base, $color, $fuente, $t);
        }
    }

    /** Rectángulo con las esquinas redondeadas (relleno). */
    function convocatoria_rect_redondo($img, int $x1, int $y1, int $x2, int $y2, int $r, $color): void
    {
        $r = max(0, min($r, (int)(($x2 - $x1) / 2), (int)(($y2 - $y1) / 2)));
        if ($r === 0) { imagefilledrectangle($img, $x1, $y1, $x2, $y2, $color); return; }
        imagefilledrectangle($img, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledrectangle($img, $x1, $y1 + $r, $x1 + $r - 1, $y2 - $r, $color);
        imagefilledrectangle($img, $x2 - $r + 1, $y1 + $r, $x2, $y2 - $r, $color);
        foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$cx, $cy]) {
            imagefilledellipse($img, $cx, $cy, 2 * $r, 2 * $r, $color);
        }
    }

    /**
     * Un escudo SIN fondo transparente («…_c.jpg»), dentro de un círculo con
     * el aro del color del cartel: así su recuadro no daña el diseño. Mismo
     * tamaño y aro que el círculo de iniciales.
     *
     * El archivo ya viene encuadrado en un cuadrado (convocatoria_encuadrar,
     * con lo que el usuario ajustó en el editor): ese cuadrado llena el
     * círculo de adentro. Si no fuera cuadrado, se recorta al centro.
     *
     * Se dibuja punto a punto con el borde suavizado: imagefilledellipse()
     * deja el borde dentado.
     */
    function convocatoria_escudo_en_circulo($img, $src, array $caja, string $hexAro): void
    {
        $d  = (int) round(min($caja['w'], $caja['h']) * 0.86);
        if ($d < 8) { return; }
        $sw = imagesx($src); $sh = imagesy($src);
        $aro = max(3, (int) round($d * 0.035));
        $di  = $d - 2 * $aro;                       /* diámetro de adentro */

        /* El cuadrado del escudo, del tamaño del círculo de adentro. */
        $capa = imagecreatetruecolor($di, $di);
        imagefill($capa, 0, 0, imagecolorallocate($capa, 255, 255, 255));
        imagealphablending($capa, true);
        $m = min($sw, $sh);
        imagecopyresampled($capa, $src, 0, 0, (int) (($sw - $m) / 2), (int) (($sh - $m) / 2), $di, $di, $m, $m);

        /* Círculo con aro, borde suavizado, sobre fondo transparente. */
        $hex = ltrim($hexAro, '#');
        if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) { $hex = 'FFFFFF'; }
        $ar = hexdec(substr($hex, 0, 2)); $ag = hexdec(substr($hex, 2, 2)); $ab = hexdec(substr($hex, 4, 2));
        $out = imagecreatetruecolor($d, $d);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        $r  = $d / 2; $ri = $di / 2;
        for ($y = 0; $y < $d; $y++) {
            for ($x = 0; $x < $d; $x++) {
                $dist = sqrt(($x + 0.5 - $r) ** 2 + ($y + 0.5 - $r) ** 2);
                $a = max(0.0, min(1.0, $r - $dist + 0.5));          /* borde de afuera */
                if ($a <= 0) { continue; }
                $t = max(0.0, min(1.0, $ri - $dist + 0.5));         /* 1 = dentro del aro */
                if ($t > 0) {
                    $cx = min($di - 1, max(0, $x - $aro)); $cy = min($di - 1, max(0, $y - $aro));
                    $c  = imagecolorat($capa, $cx, $cy);
                    $cr = (int) round((($c >> 16) & 0xFF) * $t + $ar * (1 - $t));
                    $cg = (int) round((($c >> 8) & 0xFF) * $t + $ag * (1 - $t));
                    $cb = (int) round(($c & 0xFF) * $t + $ab * (1 - $t));
                } else {
                    $cr = $ar; $cg = $ag; $cb = $ab;
                }
                imagesetpixel($out, $x, $y, imagecolorallocatealpha($out, $cr, $cg, $cb, 127 - (int) round(127 * $a)));
            }
        }
        imagedestroy($capa);

        imagealphablending($img, true);
        imagecopy($img, $out, $caja['x'] + (int) (($caja['w'] - $d) / 2), $caja['y'] + (int) (($caja['h'] - $d) / 2), 0, 0, $d, $d);
        imagedestroy($out);
    }

    /**
     * Un escudo dentro de su caja, sin deformarlo y centrado. Si no tiene el
     * fondo transparente («…_c.jpg»), dentro de un círculo. Sin archivo
     * (un rival al que aún no le subieron el escudo): un círculo con sus
     * iniciales, para que el cartel no quede cojo.
     */
    function convocatoria_escudo($img, ?string $ruta, string $nombre, array $caja, string $hexFondo, string $hexAro, ?string $fuente): void
    {
        if ($caja['w'] <= 0 || $caja['h'] <= 0) { return; }
        $src = null;
        if ($ruta !== null && $ruta !== '' && is_file($ruta)) {
            $tipo = @getimagesize($ruta)[2] ?? 0;
            $src = match ($tipo) {
                IMAGETYPE_PNG  => @imagecreatefrompng($ruta),
                IMAGETYPE_JPEG => @imagecreatefromjpeg($ruta),
                IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($ruta) : null,
                IMAGETYPE_GIF  => @imagecreatefromgif($ruta),
                default        => null,
            } ?: null;
        }
        if ($src) {
            if (!imageistruecolor($src)) { imagepalettetotruecolor($src); }
            /* Escudo sin fondo transparente («…_c.jpg»): dentro de un círculo. */
            if (convocatoria_escudo_circular(basename((string) $ruta))) {
                convocatoria_escudo_en_circulo($img, $src, $caja, $hexAro);
                imagedestroy($src);
                return;
            }
            $sw = imagesx($src); $sh = imagesy($src);
            /* Un logo guardado con fondo blanco (sin transparencia) dejaría un
               cuadro blanco sobre el cartel: si las cuatro esquinas son blanco
               opaco, ese blanco que toca el borde se vuelve transparente. */
            $esquinas = [[0, 0], [$sw - 1, 0], [0, $sh - 1], [$sw - 1, $sh - 1]];
            $blanco = true;
            foreach ($esquinas as [$ex, $ey]) {
                $c = imagecolorat($src, $ex, $ey);
                if ((($c >> 24) & 0x7F) > 0 || (($c >> 16) & 0xFF) < 245 || (($c >> 8) & 0xFF) < 245 || ($c & 0xFF) < 245) { $blanco = false; break; }
            }
            if ($blanco) {
                imagealphablending($src, false);
                imagesavealpha($src, true);
                $transparente = imagecolorallocatealpha($src, 255, 255, 255, 127);
                foreach ($esquinas as [$ex, $ey]) {
                    if (((imagecolorat($src, $ex, $ey) >> 24) & 0x7F) === 0) { imagefill($src, $ex, $ey, $transparente); }
                }
            }
            $k = min($caja['w'] / $sw, $caja['h'] / $sh);
            $dw = (int) round($sw * $k); $dh = (int) round($sh * $k);
            imagealphablending($img, true);
            imagecopyresampled($img, $src, $caja['x'] + (int)(($caja['w'] - $dw) / 2), $caja['y'] + (int)(($caja['h'] - $dh) / 2),
                0, 0, $dw, $dh, $sw, $sh);
            imagedestroy($src);
            return;
        }

        $d  = (int) round(min($caja['w'], $caja['h']) * 0.86);
        $cx = $caja['x'] + (int)($caja['w'] / 2);
        $cy = $caja['y'] + (int)($caja['h'] / 2);
        imagefilledellipse($img, $cx, $cy, $d, $d, convocatoria_color($img, $hexAro));
        $aro = max(3, (int) round($d * 0.035));
        imagefilledellipse($img, $cx, $cy, $d - 2 * $aro, $d - 2 * $aro, convocatoria_color($img, $hexFondo));
        $ini = '';
        foreach (preg_split('/\s+/u', trim($nombre)) ?: [] as $pal) {
            if (mb_strlen($pal, 'UTF-8') < 3 && $ini !== '') { continue; }   /* «de», «la» */
            $ini .= mb_strtoupper(mb_substr($pal, 0, 1, 'UTF-8'), 'UTF-8');
            if (mb_strlen($ini, 'UTF-8') >= 2) { break; }
        }
        if ($ini !== '') {
            $lado = (int) round($d * 0.62);
            convocatoria_escribir($img, $ini, $cx - (int)($lado / 2), $cy - (int)($d * 0.2), $lado, (int) round($d * 0.4),
                'C', convocatoria_color($img, $hexAro), $fuente);
        }
    }

    /**
     * El recuadro de una tarjeta: redondeado, del color de fondo, con una
     * sombra suave (dos capas muy transparentes, apenas desplazadas). Lo
     * usan la fecha, el lugar, las indicaciones y el profesor.
     */
    function convocatoria_fondo_tarjeta($img, array $caja, string $hexFondo): void
    {
        ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h] = $caja;
        if ($w <= 0 || $h <= 0) { return; }
        /* El redondeo, como en una tarjeta de fecha (6,5 % del alto del cartel). */
        $r = (int) round(min($h, imagesy($img) * 0.065) * 0.18);
        $sombra = max(2, (int) round(min($h, imagesy($img) * 0.065) * 0.035));
        convocatoria_rect_redondo($img, $x, $y + $sombra, $x + $w, $y + $h + $sombra, $r, convocatoria_color($img, '#13294B', 118));
        convocatoria_rect_redondo($img, $x - 1, $y + (int)($sombra / 2), $x + $w + 1, $y + $h + (int)($sombra / 2), $r, convocatoria_color($img, '#13294B', 112));
        convocatoria_rect_redondo($img, $x, $y, $x + $w, $y + $h, $r, convocatoria_color($img, $hexFondo));
    }

    /**
     * Un color de texto que se lea sobre $hexFondo: el pedido o, si casi no
     * se distingue del fondo (un texto blanco pensado para un cartel oscuro
     * que ahora va dentro de una tarjeta blanca), $hexAlterno.
     */
    function convocatoria_legible(string $hexTexto, string $hexFondo, string $hexAlterno): string
    {
        $luz = static function (string $hex): float {
            $h = ltrim($hex, '#');
            if (!preg_match('/^[0-9a-f]{6}$/i', $h)) { return 0.0; }
            return (0.299 * hexdec(substr($h, 0, 2)) + 0.587 * hexdec(substr($h, 2, 2)) + 0.114 * hexdec(substr($h, 4, 2))) / 255;
        };
        return abs($luz($hexTexto) - $luz($hexFondo)) < 0.3 ? $hexAlterno : $hexTexto;
    }

    /** El cuadrado de color con el icono en blanco, como el de las tarjetas. */
    function convocatoria_cuadro_icono($img, int $x, int $y, int $lado, string $icono, string $hex, ?string $fuenteI): void
    {
        convocatoria_rect_redondo($img, $x, $y, $x + $lado, $y + $lado, (int) round($lado * 0.2), convocatoria_color($img, $hex));
        if ($fuenteI !== null) {
            convocatoria_escribir($img, $icono, $x, $y + (int)($lado * 0.18), $lado, (int) round($lado * 0.64),
                'C', convocatoria_color($img, '#FFFFFF'), $fuenteI);
        }
    }

    /**
     * Tarjeta con icono: un recuadro claro con un cuadrado de color a la
     * izquierda (el icono en blanco) y, a su derecha, el título en negrita y
     * el dato debajo. Como «FECHA / Sábado, 06 de diciembre» del cartel.
     */
    function convocatoria_tarjeta($img, array $caja, string $icono, string $titulo, string $valor, int $altoValor,
                                  array $colores, ?string $fuenteB, ?string $fuenteR, ?string $fuenteI): void
    {
        ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h] = $caja;
        if ($w <= 0 || $h <= 0) { return; }
        convocatoria_fondo_tarjeta($img, $caja, $colores['fondo']);

        $lado = (int) round($h * 0.72);
        $m = (int)(($h - $lado) / 2);
        convocatoria_cuadro_icono($img, $x + $m, $y + $m, $lado, $icono, $colores['icono'], $fuenteI);

        $tx = $x + $m + $lado + (int) round($m * 1.3);
        $tw = $x + $w - $m - $tx;
        $altoTit = (int) round($h * 0.34);
        $altoVal = min($altoValor, (int) round($h * 0.36));
        convocatoria_escribir($img, $titulo, $tx, $y + (int) round($h * 0.12), $tw, $altoTit, 'I',
            convocatoria_color($img, $colores['titulo']), $fuenteB);
        convocatoria_escribir($img, $valor, $tx, $y + (int) round($h * 0.52), $tw, $altoVal, 'I',
            convocatoria_color($img, $colores['valor']), $fuenteR);
    }

    /**
     * La lista de convocados repartida en columnas dentro de su caja.
     *
     * Cada jugador es ['n' => '1. ', 't' => 'NOMBRE', 'x' => 'DELANTERO' o
     * '']. El número va en su color (el dorado del cartel), la posición
     * detrás del nombre, a menor tamaño y atenuada: lo que se lee primero es
     * el nombre. Sin posición, sólo el nombre.
     *
     * Con columnas en automático se prueba con 1, 2 y 3 y se queda la que
     * permite la letra más grande: 8 jugadores caben en una columna, 25 no.
     * Con $hexLinea, una raya vertical separa las columnas.
     */
    function convocatoria_lista($img, array $items, array $caja, int $tamMax, int $columnasFijas,
                                string $hex, ?string $fuente, ?string $hexNum = null, ?string $hexLinea = null): void
    {
        $n = count($items);
        if ($n === 0 || $caja['w'] <= 0 || $caja['h'] <= 0) { return; }

        $color = convocatoria_color($img, $hex);
        $colorNum = convocatoria_hay_color($hexNum) ? convocatoria_color($img, (string) $hexNum) : $color;
        /* La posición, en el mismo color con algo de transparencia. */
        $colorPos = convocatoria_color($img, $hex, 40);
        $SEP = '  ·  ';
        $PROP = 0.72;   /* tamaño de la posición respecto al nombre */

        /* Ancho de un jugador a un tamaño dado (número + nombre + separador + posición). */
        $anchoDe = static function (array $it, float $tam) use ($fuente, $SEP, $PROP): int {
            if ($fuente === null) { return 0; }
            $w = convocatoria_medir($tam, $fuente, $it['n'] . $it['t'])['ancho'];
            if ($it['x'] !== '') { $w += convocatoria_medir($tam * $PROP, $fuente, $SEP . $it['x'])['ancho']; }
            return $w;
        };

        $hueco = (int) round($caja['w'] * ($hexLinea ? 0.06 : 0.03));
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

        if (!$una && $hexLinea) {
            $linea = convocatoria_color($img, $hexLinea, 50);
            for ($c = 1; $c < $mejor['cols']; $c++) {
                $lx = $x0 + $c * $anchoReal + ($c - 1) * $hueco + (int)($hueco / 2);
                imagefilledrectangle($img, $lx - 1, $y0, $lx, $y0 + $mejor['filas'] * $mejor['alto'], $linea);
            }
        }

        foreach (array_values($items) as $i => $it) {
            $col = intdiv($i, $mejor['filas']);
            $fil = $i % $mejor['filas'];
            $x = $una ? $caja['x'] : $x0 + $col * ($anchoReal + $hueco);
            $w = $una ? $caja['w'] : $anchoReal;
            $y = $y0 + $fil * $mejor['alto'];

            if ($fuente === null) {
                $t = $it['n'] . $it['t'] . ($it['x'] !== '' ? ' - ' . $it['x'] : '');
                convocatoria_escribir($img, $t, $x, $y, $w, $mejor['alto'], $una ? 'C' : 'I', $color, null);
                continue;
            }
            $m = convocatoria_medir($mejor['tam'], $fuente, $it['n'] . $it['t']);
            $px = $una ? $x + (int)(($w - $anchoDe($it, $mejor['tam'])) / 2) : $x;
            $base = $y + (int)(($mejor['alto'] - ($m['sube'] + $m['baja'])) / 2) + $m['sube'];
            $wn = $it['n'] !== '' ? convocatoria_medir($mejor['tam'], $fuente, $it['n'])['ancho'] : 0;
            if ($it['n'] !== '') { imagettftext($img, $mejor['tam'], 0, (int)$px, (int)$base, $colorNum, $fuente, $it['n']); }
            imagettftext($img, $mejor['tam'], 0, (int)($px + $wn), (int)$base, $color, $fuente, $it['t']);
            /* La posición en la MISMA línea base que el nombre. */
            if ($it['x'] !== '') {
                imagettftext($img, $mejor['tam'] * $PROP, 0, (int)($px + $m['ancho']), (int)$base, $colorPos, $fuente, $SEP . $it['x']);
            }
        }
    }

    /**
     * Las indicaciones: título centrado y una viñeta por línea, partidas por
     * palabras si no caben. La letra baja hasta que todo entra en la caja.
     */
    function convocatoria_indicaciones($img, string $titulo, array $lineas, array $caja, int $altoLinea,
                                       string $hex, string $hexTitulo, ?string $fuenteB, ?string $fuenteR,
                                       ?array $tarjeta = null): void
    {
        if (($titulo === '' && $lineas === []) || $caja['w'] <= 0 || $caja['h'] <= 0) { return; }
        /* En tarjeta ($tarjeta = fondo, icono, fuenteI): el recuadro blanco
           ocupa la caja, el texto va dentro con margen y el título lleva a
           su izquierda el cuadro del icono, como la fecha y el lugar. */
        if ($tarjeta !== null) {
            convocatoria_fondo_tarjeta($img, $caja, (string) $tarjeta['fondo']);
            $hex       = convocatoria_legible($hex, (string) $tarjeta['fondo'], '#333333');
            $hexTitulo = convocatoria_legible($hexTitulo, (string) $tarjeta['fondo'], '#13294B');
            $pad = max(10, (int) round(min($caja['w'], $caja['h']) * 0.12));
            $caja = ['x' => $caja['x'] + $pad, 'y' => $caja['y'] + (int) round($pad * 0.85),
                     'w' => $caja['w'] - 2 * $pad, 'h' => $caja['h'] - (int) round($pad * 1.7)];
        }
        if ($fuenteR === null || $fuenteB === null) {
            $y = $caja['y'];
            foreach (array_merge($titulo !== '' ? [$titulo] : [], array_map(fn($l) => '- ' . $l, $lineas)) as $l) {
                imagestring($img, 3, $caja['x'], $y, $l, convocatoria_color($img, $hex));
                $y += 14;
            }
            return;
        }
        $vineta = '•  ';
        $partir = static function (string $texto, float $tam, int $ancho) use ($fuenteR, $vineta): array {
            $res = []; $act = '';
            foreach (preg_split('/\s+/u', $texto) ?: [] as $pal) {
                $prueba = $act === '' ? $pal : $act . ' ' . $pal;
                $pref = $res === [] ? $vineta : '    ';
                if ($act !== '' && convocatoria_medir($tam, $fuenteR, $pref . $prueba)['ancho'] > $ancho) {
                    $res[] = $act; $act = $pal;
                } else {
                    $act = $prueba;
                }
            }
            if ($act !== '') { $res[] = $act; }
            return $res;
        };

        $alto = max(8, $altoLinea);
        for ($intento = 0; $intento < 40; $intento++) {
            $tam = $alto / 1.36;
            /* Entre línea y línea, un 30 % de aire: las viñetas no se pegan. */
            $paso = (int) round($alto * 1.3);
            /* El título: una línea algo mayor; en tarjeta, la del cuadro del icono. */
            $ladoIcono = (int) round($alto * 1.7);
            $altoTit = $titulo === '' ? 0 : ($tarjeta !== null ? $ladoIcono + (int) round($alto * 0.45) : (int) round($alto * 1.6));
            $bloques = [];
            $total = $altoTit;
            foreach ($lineas as $l) {
                $p = $partir($l, $tam, $caja['w']);
                $bloques[] = $p;
                $total += count($p) * $paso;
            }
            if ($total <= $caja['h'] || $alto <= 8) { break; }
            $alto = (int) floor($alto * 0.94);
        }

        $y = $caja['y'];
        if ($titulo !== '' && $tarjeta !== null) {
            convocatoria_cuadro_icono($img, $caja['x'], $y, $ladoIcono, (string)($tarjeta['icono_glifo'] ?? "\u{f46d}"),
                (string) $tarjeta['icono'], $tarjeta['fuenteI'] ?? null);
            $tx = $caja['x'] + $ladoIcono + (int) round($alto * 0.7);
            $altoT = (int) round($alto * 1.15);
            convocatoria_escribir($img, $titulo, $tx, $y + (int)(($ladoIcono - $altoT) / 2), $caja['x'] + $caja['w'] - $tx, $altoT, 'I',
                convocatoria_color($img, $hexTitulo), $fuenteB);
            $y += $altoTit;
        } elseif ($titulo !== '') {
            convocatoria_escribir($img, $titulo, $caja['x'], $y, $caja['w'], (int) round($alto * 1.25), 'C', convocatoria_color($img, $hexTitulo), $fuenteB);
            $y += $altoTit;
        }
        $color = convocatoria_color($img, $hex);
        $sangria = convocatoria_medir($tam, $fuenteR, $vineta)['ancho'];
        foreach ($bloques as $p) {
            foreach ($p as $k => $l) {
                $m = convocatoria_medir($tam, $fuenteR, $l);
                $base = $y + (int)(($paso - ($m['sube'] + $m['baja'])) / 2) + $m['sube'];
                if ($k === 0) { imagettftext($img, $tam, 0, $caja['x'], $base, $color, $fuenteR, $vineta); }
                imagettftext($img, $tam, 0, $caja['x'] + $sangria, $base, $color, $fuenteR, $l);
                $y += $paso;
            }
        }
    }

    /**
     * Las indicaciones de un texto con una por línea: sin caracteres de
     * control ni viñetas escritas a mano, como mucho 8 de 140 letras (es un
     * cartel). La usan el dibujo, Core al guardar la plantilla y la pantalla
     * de la convocatoria al recibir las que se cambiaron.
     */
    function convocatoria_lineas_indicaciones(string $texto): array
    {
        $res = [];
        foreach (preg_split('/\R/u', $texto) ?: [] as $l) {
            $l = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $l) ?? '';
            $l = trim(preg_replace('/^[\s•·\-\*]+/u', '', $l) ?? '');
            $l = trim(preg_replace('/\s+/u', ' ', $l) ?? '');
            if ($l === '') { continue; }
            $res[] = mb_substr($l, 0, 140, 'UTF-8');
            if (count($res) >= 8) { break; }
        }
        return $res;
    }

    /**
     * Dibuja la convocatoria. $d:
     *   torneo, rival, fecha (Y-m-d), hora (H:i), lugar, equipo, categoria,
     *   escuela, sede, profesor
     *   jugadores: ['nombre', 'posicion'] ya en el orden en que deben salir
     *   escudo_local / escudo_rival: ruta del archivo o null
     *   indicaciones: texto (una por línea); null = el de la plantilla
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
        imagealphablending($img, true);

        /* Una columna de la 109 puede no estar (plantilla anterior sin la
           migración): entonces la pieza va apagada. */
        $v   = static fn(string $k, $def = '') => $p[$k] ?? $def;
        $on  = static fn(string $k): bool => ($p[$k] ?? 'N') === 'S';
        $pxW = static fn($val): int => (int) round($W * (float)$val / 100);
        $pxH = static fn($val): int => (int) round($H * (float)$val / 100);
        $may = ($p['mayusculas'] ?? 'S') === 'S';
        $fmt = static fn(string $t): string => $may ? mb_strtoupper($t, 'UTF-8') : $t;
        $fuente  = convocatoria_fuente(true);
        $fuenteR = convocatoria_fuente(false);
        $caja = static fn(string $k, ?string $h = null): array => [
            'x' => $pxW($p[$k . '_x'] ?? 0), 'y' => $pxH($p[$k . '_y'] ?? 0),
            'w' => $pxW($p[$k . '_ancho'] ?? 0), 'h' => $h === null ? 0 : $pxH($p[$k . '_' . $h] ?? 0),
        ];
        $texto = static function (string $k) use ($v, $d): string {
            $plantilla = (string) $v($k . '_texto');
            /* «{profesor} – Profesor encargado» sin profesor no se dibuja. */
            if (str_contains($plantilla, '{profesor}') && trim((string)($d['profesor'] ?? '')) === '') { return ''; }
            return convocatoria_texto($plantilla, $d);
        };

        /* ── Título, subtítulo y torneo (con su franja) ── */
        foreach (['titulo', 'subtitulo', 'torneo', 'rival'] as $k) {
            $t = $fmt($texto($k));
            if ($t === '' || !isset($p[$k . '_x'])) { continue; }
            $c = $caja($k);
            $alto = max(8, $pxW($p[$k . '_tam']));
            if ($k === 'torneo' && $fuente !== null && convocatoria_hay_color((string) $v('torneo_fondo'))) {
                /* La franja: un paralelogramo algo más ancho que el texto. */
                $a = convocatoria_ajustar($t, $c['x'], $c['y'], $c['w'], $alto, (string) $p['torneo_alinea'], $fuente);
                $padX = (int) round($alto * 0.9); $padY = (int) round($alto * 0.25); $sesgo = (int) round(($alto + 2 * $padY) * 0.35);
                $x1 = $a['x'] - $padX; $x2 = $a['x'] + $a['ancho'] + $padX;
                $y1 = $c['y'] - $padY; $y2 = $c['y'] + $alto + $padY;
                imagefilledpolygon($img, [$x1 + $sesgo, $y1, $x2 + $sesgo, $y1, $x2 - $sesgo, $y2, $x1 - $sesgo, $y2],
                    convocatoria_color($img, (string) $v('torneo_fondo')));
            }
            convocatoria_escribir($img, $t, $c['x'], $c['y'], $c['w'], $alto,
                (string) $p[$k . '_alinea'], convocatoria_color($img, (string) $p[$k . '_color']), $fuente);
        }

        /* ── Escudos, «VS» y los nombres debajo ── */
        if ($on('escudos_activo')) {
            $aro = (string) $v('vs_color', '#D4A73C');
            $relleno = (string) $v('local_color', '#13294B');
            convocatoria_escudo($img, $d['escudo_local'] ?? null, (string)($d['equipo'] ?? ''), $caja('escudol', 'alto'), $relleno, $aro, $fuente);
            convocatoria_escudo($img, $d['escudo_rival'] ?? null, (string)($d['rival'] ?? ''), $caja('escudov', 'alto'), $relleno, $aro, $fuente);
        }
        if (isset($p['vs_x'])) {
            $t = $fmt($texto('vs'));
            $c = $caja('vs');
            convocatoria_escribir($img, $t, $c['x'], $c['y'], $c['w'], max(8, $pxW($p['vs_tam'])),
                (string) $p['vs_alinea'], convocatoria_color($img, (string) $p['vs_color']), $fuente);
            foreach (['local', 'visita'] as $k) {
                $t = $fmt($texto($k));
                $c = $caja($k);
                convocatoria_escribir_dos($img, $t, $c['x'], $c['y'], $c['w'], max(8, $pxW($p[$k . '_tam'])),
                    (string) $p[$k . '_alinea'], convocatoria_color($img, (string) $p[$k . '_color']), $fuente);
            }
        }

        /* ── Fecha y lugar: tarjetas con icono, o texto suelto como en la 107 ── */
        $iconos = ['fecha' => "\u{f073}", 'lugar' => "\u{f3c5}"];   /* calendario, ubicación */
        foreach (['fecha', 'lugar'] as $k) {
            if ($on('tarjetas_activo')) {
                convocatoria_tarjeta($img, $caja($k, 'alto'), $iconos[$k], $fmt((string) $v($k . '_titulo')), $texto($k),
                    max(8, $pxW($p[$k . '_tam'])),
                    ['fondo' => (string) $v('tarjeta_fondo', '#FFFFFF'), 'icono' => (string) $v('tarjeta_icono', '#13294B'),
                     'titulo' => (string) $v('tarjeta_titulo_color', '#13294B'), 'valor' => (string) $p[$k . '_color']],
                    $fuente, $fuenteR, convocatoria_fuente_iconos());
                continue;
            }
            $c = $caja($k);
            convocatoria_escribir($img, $fmt($texto($k)), $c['x'], $c['y'], $c['w'], max(8, $pxW($p[$k . '_tam'])),
                (string) $p[$k . '_alinea'], convocatoria_color($img, (string) $p[$k . '_color']), $fuente);
        }

        /* ── La nómina ── */
        $numerar = ($p['lista_numerar'] ?? 'S') === 'S';
        $items = [];
        foreach (array_values($d['jugadores'] ?? []) as $i => $j) {
            /* ['nombre', 'posicion'] o, por compatibilidad, sólo el nombre. */
            $nom = is_array($j) ? (string)($j['nombre'] ?? '') : (string) $j;
            $pos = is_array($j) ? trim((string)($j['posicion'] ?? '')) : '';
            /* «No definido» no se pone: sólo una posición de verdad. */
            if (mb_strtolower($pos, 'UTF-8') === 'no definido') { $pos = ''; }
            $items[] = ['n' => $numerar ? ($i + 1) . '. ' : '', 't' => $fmt($nom), 'x' => $pos !== '' ? $fmt($pos) : ''];
        }
        $cl = $caja('lista', 'alto');
        $conRecuadro = convocatoria_hay_color((string) $v('lista_fondo'));
        $hexTitLista = (string) $v('lista_titulo_color', '#D4A73C');
        $tituloLista = $fmt(convocatoria_texto((string) $v('lista_titulo'), $d));
        $tamLista = max(8, $pxW($p['lista_tam']));
        $interior = $cl;
        if ($conRecuadro) {
            $r = (int) round(min($cl['w'], $cl['h']) * 0.06);
            convocatoria_rect_redondo($img, $cl['x'], $cl['y'], $cl['x'] + $cl['w'], $cl['y'] + $cl['h'], $r,
                convocatoria_color($img, $hexTitLista));
            $borde = max(2, (int) round($W * 0.0025));
            convocatoria_rect_redondo($img, $cl['x'] + $borde, $cl['y'] + $borde, $cl['x'] + $cl['w'] - $borde, $cl['y'] + $cl['h'] - $borde,
                max(0, $r - $borde), convocatoria_color($img, (string) $v('lista_fondo')));
            $pad = (int) round($cl['w'] * 0.035);
            $interior = ['x' => $cl['x'] + $pad, 'y' => $cl['y'] + (int) round($pad * 0.6),
                         'w' => $cl['w'] - 2 * $pad, 'h' => $cl['h'] - (int) round($pad * 1.2)];
        }
        if ($tituloLista !== '') {
            $altoTit = (int) round(min($tamLista * 1.05, $interior['h'] * 0.14));
            convocatoria_escribir($img, $tituloLista, $interior['x'], $interior['y'], $interior['w'], $altoTit, 'C',
                convocatoria_color($img, $hexTitLista), $fuente);
            $hueco = (int) round($altoTit * 1.35);
            $interior['y'] += $hueco;
            $interior['h'] -= $hueco;
        }
        convocatoria_lista($img, $items, $interior, $tamLista, (int) $p['lista_columnas'],
            (string) $p['lista_color'], $fuente, (string) $v('lista_numero_color', ''), $conRecuadro ? $hexTitLista : null);

        /* ── Indicaciones ── */
        if ($on('indic_activo')) {
            $lineas = convocatoria_lineas_indicaciones((string)($d['indicaciones'] ?? $v('indic_texto')));
            convocatoria_indicaciones($img, $lineas !== [] ? $fmt((string) $v('indic_titulo')) : '', $lineas, $caja('indic', 'alto'),
                max(8, $pxW($v('indic_tam', 1.75))), (string) $v('indic_color', '#222222'), (string) $v('indic_titulo_color', '#13294B'),
                $fuente, $fuenteR,
                /* Con las tarjetas encendidas, en un recuadro blanco como la fecha. */
                $on('tarjetas_activo') ? ['fondo' => (string) $v('tarjeta_fondo', '#FFFFFF'), 'icono' => (string) $v('tarjeta_icono', '#13294B'),
                                          'icono_glifo' => "\u{f46d}", 'fuenteI' => convocatoria_fuente_iconos()] : null);
        }

        /* ── Profesor: en tarjeta con icono (título y nombre) o en una línea ── */
        if (isset($p['profesor_x'])) {
            $t = $texto('profesor');
            if ($on('tarjetas_activo') && isset($p['profesor_alto'])) {
                if ($t !== '') {
                    convocatoria_tarjeta($img, $caja('profesor', 'alto'), "\u{f51c}", $fmt((string) $v('profesor_titulo', 'Profesor a cargo')), $t,
                        max(8, $pxW($p['profesor_tam'])),
                        ['fondo' => (string) $v('tarjeta_fondo', '#FFFFFF'), 'icono' => (string) $v('tarjeta_icono', '#13294B'),
                         'titulo' => (string) $v('tarjeta_titulo_color', '#13294B'),
                         'valor' => convocatoria_legible((string) $p['profesor_color'], (string) $v('tarjeta_fondo', '#FFFFFF'), '#333333')],
                        $fuente, $fuenteR, convocatoria_fuente_iconos());
                }
            } else {
                $c = $caja('profesor');
                convocatoria_escribir($img, $t, $c['x'], $c['y'], $c['w'], max(8, $pxW($p['profesor_tam'])),
                    (string) $p['profesor_alinea'], convocatoria_color($img, (string) $p['profesor_color']), $fuente);
            }
        }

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
                    convocatoria_color($final, (string) $p['pie_color']), $fuenteR);
                $img = $final;
            }
        }

        return $img;
    }
}
