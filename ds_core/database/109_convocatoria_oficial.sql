-- =====================================================================
-- 109 · Convocatoria «oficial de partido»: escudos, VS, tarjetas con
--       icono, nómina en recuadro, indicaciones y profesor
-- =====================================================================
-- QUE RESUELVE
--
-- La imagen de la 107 tenía cuatro textos y la lista. El cartel oficial
-- lleva además:
--   · titulo y subtitulo («Convocatoria» / «Oficial de partido») y el
--     torneo sobre una franja de color;
--   · el escudo de cada equipo, su nombre debajo y «VS» entre los dos;
--   · fecha y hora en una tarjeta con icono, y el lugar en otra;
--   · la nomina en un recuadro con titulo («... ({n} jugadores)»);
--   · las indicaciones importantes (texto de la plantilla, que se puede
--     cambiar al generar cada convocatoria);
--   · el profesor a cargo del equipo.
-- Cada pieza tiene su caja en Core › Convocatoria, como las de la 107.
--
-- ESCUDOS
--   · El de nuestro equipo es el logo de la sede o, si no tiene, el de la
--     organizacion (Core › Organizacion), el mismo de los recibos.
--   · El del rival se sube desde la pantalla de la convocatoria y se
--     guarda con el rival (torneo_rival.rival_escudo) para la proxima vez.
--     Sin escudo se dibuja un circulo con sus iniciales.
--   · Cada torneo puede tener su propio escudo de la escuela
--     (torneo_torneo.torneo_escudo, se elige en Torneos › Nuevo/Editar).
--     Vacio = el de la escuela: asi quedan todos los torneos que ya existen.
--
-- LAS PLANTILLAS QUE YA EXISTEN NO CAMBIAN
--   Al crear las columnas, las piezas nuevas quedan APAGADAS en las
--   plantillas que ya habia: se siguen viendo igual. Se crea aparte la
--   plantilla «Oficial de partido», con el fondo base que viaja con el
--   codigo (oficial_base.png) y las cajas en su sitio. Entra SIN USAR: se
--   activa en Core › Convocatoria con «Usar esta».
--
-- IDEMPOTENTE: se puede ejecutar mas de una vez sin efectos.
-- =====================================================================

SET NAMES utf8mb4;

-- Como en la 106: la base de la escuela en @db antes de information_schema.
-- El phpMyAdmin del hosting deja information_schema como base activa si
-- no se eligio otra; entonces se busca la que tiene convocatoria_plantilla.
SET @db := DATABASE();
SET @db := IF(@db IS NULL OR @db = 'information_schema',
    (SELECT IF(COUNT(DISTINCT TABLE_SCHEMA) = 1, MIN(TABLE_SCHEMA), NULL)
       FROM information_schema.TABLES WHERE TABLE_NAME = 'convocatoria_plantilla'),
    @db);
SET @sql := IF(@db IS NULL,
    'SELECT * FROM `DETENIDO_elija_la_base_o_ejecute_antes_la_107`',
    'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 1. Columnas nuevas de la plantilla (todas a la vez: si falta una, faltan todas)
SET @falta := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'convocatoria_plantilla' AND COLUMN_NAME = 'escudos_activo');
SET @sql := IF(@falta, CONCAT("ALTER TABLE `", @db, "`.convocatoria_plantilla
    ADD COLUMN titulo_x       DECIMAL(6,3) NOT NULL DEFAULT 8.000,
    ADD COLUMN titulo_y       DECIMAL(6,3) NOT NULL DEFAULT 3.000,
    ADD COLUMN titulo_ancho   DECIMAL(6,3) NOT NULL DEFAULT 84.000,
    ADD COLUMN titulo_tam     DECIMAL(6,3) NOT NULL DEFAULT 6.400,
    ADD COLUMN titulo_color   CHAR(7)      NOT NULL DEFAULT '#13294B',
    ADD COLUMN titulo_alinea  CHAR(1)      NOT NULL DEFAULT 'C',
    ADD COLUMN titulo_texto   VARCHAR(80)  NOT NULL DEFAULT 'Convocatoria',
    ADD COLUMN subtitulo_x      DECIMAL(6,3) NOT NULL DEFAULT 8.000,
    ADD COLUMN subtitulo_y      DECIMAL(6,3) NOT NULL DEFAULT 8.300,
    ADD COLUMN subtitulo_ancho  DECIMAL(6,3) NOT NULL DEFAULT 84.000,
    ADD COLUMN subtitulo_tam    DECIMAL(6,3) NOT NULL DEFAULT 5.600,
    ADD COLUMN subtitulo_color  CHAR(7)      NOT NULL DEFAULT '#C9A24A',
    ADD COLUMN subtitulo_alinea CHAR(1)      NOT NULL DEFAULT 'C',
    ADD COLUMN subtitulo_texto  VARCHAR(80)  NOT NULL DEFAULT 'Oficial de partido',
    ADD COLUMN torneo_fondo   CHAR(7)      NOT NULL DEFAULT '' COMMENT 'Franja detras del torneo; vacio: sin franja',
    ADD COLUMN escudos_activo CHAR(1)      NOT NULL DEFAULT 'S',
    ADD COLUMN escudol_x      DECIMAL(6,3) NOT NULL DEFAULT 10.000,
    ADD COLUMN escudol_y      DECIMAL(6,3) NOT NULL DEFAULT 18.500,
    ADD COLUMN escudol_ancho  DECIMAL(6,3) NOT NULL DEFAULT 30.000,
    ADD COLUMN escudol_alto   DECIMAL(6,3) NOT NULL DEFAULT 23.000,
    ADD COLUMN escudov_x      DECIMAL(6,3) NOT NULL DEFAULT 60.000,
    ADD COLUMN escudov_y      DECIMAL(6,3) NOT NULL DEFAULT 18.500,
    ADD COLUMN escudov_ancho  DECIMAL(6,3) NOT NULL DEFAULT 30.000,
    ADD COLUMN escudov_alto   DECIMAL(6,3) NOT NULL DEFAULT 23.000,
    ADD COLUMN vs_x       DECIMAL(6,3) NOT NULL DEFAULT 41.000,
    ADD COLUMN vs_y       DECIMAL(6,3) NOT NULL DEFAULT 26.000,
    ADD COLUMN vs_ancho   DECIMAL(6,3) NOT NULL DEFAULT 18.000,
    ADD COLUMN vs_tam     DECIMAL(6,3) NOT NULL DEFAULT 9.000,
    ADD COLUMN vs_color   CHAR(7)      NOT NULL DEFAULT '#D4A73C',
    ADD COLUMN vs_alinea  CHAR(1)      NOT NULL DEFAULT 'C',
    ADD COLUMN vs_texto   VARCHAR(80)  NOT NULL DEFAULT 'VS',
    ADD COLUMN local_x      DECIMAL(6,3) NOT NULL DEFAULT 3.000,
    ADD COLUMN local_y      DECIMAL(6,3) NOT NULL DEFAULT 42.300,
    ADD COLUMN local_ancho  DECIMAL(6,3) NOT NULL DEFAULT 44.000,
    ADD COLUMN local_tam    DECIMAL(6,3) NOT NULL DEFAULT 2.700,
    ADD COLUMN local_color  CHAR(7)      NOT NULL DEFAULT '#13294B',
    ADD COLUMN local_alinea CHAR(1)      NOT NULL DEFAULT 'C',
    ADD COLUMN local_texto  VARCHAR(80)  NOT NULL DEFAULT '{equipo}',
    ADD COLUMN visita_x      DECIMAL(6,3) NOT NULL DEFAULT 53.000,
    ADD COLUMN visita_y      DECIMAL(6,3) NOT NULL DEFAULT 42.300,
    ADD COLUMN visita_ancho  DECIMAL(6,3) NOT NULL DEFAULT 44.000,
    ADD COLUMN visita_tam    DECIMAL(6,3) NOT NULL DEFAULT 2.700,
    ADD COLUMN visita_color  CHAR(7)      NOT NULL DEFAULT '#13294B',
    ADD COLUMN visita_alinea CHAR(1)      NOT NULL DEFAULT 'C',
    ADD COLUMN visita_texto  VARCHAR(80)  NOT NULL DEFAULT '{rival}',
    ADD COLUMN tarjetas_activo      CHAR(1)     NOT NULL DEFAULT 'S',
    ADD COLUMN tarjeta_fondo        CHAR(7)     NOT NULL DEFAULT '#FFFFFF',
    ADD COLUMN tarjeta_icono        CHAR(7)     NOT NULL DEFAULT '#13294B',
    ADD COLUMN tarjeta_titulo_color CHAR(7)     NOT NULL DEFAULT '#13294B',
    ADD COLUMN fecha_alto   DECIMAL(6,3) NOT NULL DEFAULT 6.500,
    ADD COLUMN fecha_titulo VARCHAR(40)  NOT NULL DEFAULT 'Fecha y hora',
    ADD COLUMN lugar_alto   DECIMAL(6,3) NOT NULL DEFAULT 6.500,
    ADD COLUMN lugar_titulo VARCHAR(40)  NOT NULL DEFAULT 'Lugar',
    ADD COLUMN lista_fondo        CHAR(7)      NOT NULL DEFAULT '' COMMENT 'Recuadro de la nomina; vacio: sin recuadro',
    ADD COLUMN lista_titulo       VARCHAR(100) NOT NULL DEFAULT '',
    ADD COLUMN lista_titulo_color CHAR(7)      NOT NULL DEFAULT '#D4A73C',
    ADD COLUMN lista_numero_color CHAR(7)      NOT NULL DEFAULT '#D4A73C',
    ADD COLUMN indic_activo       CHAR(1)      NOT NULL DEFAULT 'S',
    ADD COLUMN indic_x            DECIMAL(6,3) NOT NULL DEFAULT 10.000,
    ADD COLUMN indic_y            DECIMAL(6,3) NOT NULL DEFAULT 84.600,
    ADD COLUMN indic_ancho        DECIMAL(6,3) NOT NULL DEFAULT 80.000,
    ADD COLUMN indic_alto         DECIMAL(6,3) NOT NULL DEFAULT 10.400,
    ADD COLUMN indic_tam          DECIMAL(6,3) NOT NULL DEFAULT 1.900,
    ADD COLUMN indic_color        CHAR(7)      NOT NULL DEFAULT '#222222',
    ADD COLUMN indic_titulo       VARCHAR(80)  NOT NULL DEFAULT 'Indicaciones importantes',
    ADD COLUMN indic_titulo_color CHAR(7)      NOT NULL DEFAULT '#13294B',
    ADD COLUMN indic_texto        VARCHAR(600) NOT NULL DEFAULT '' COMMENT 'Una indicacion por linea; se puede cambiar al generar',
    ADD COLUMN profesor_x      DECIMAL(6,3) NOT NULL DEFAULT 8.000,
    ADD COLUMN profesor_y      DECIMAL(6,3) NOT NULL DEFAULT 96.000,
    ADD COLUMN profesor_ancho  DECIMAL(6,3) NOT NULL DEFAULT 84.000,
    ADD COLUMN profesor_tam    DECIMAL(6,3) NOT NULL DEFAULT 2.100,
    ADD COLUMN profesor_color  CHAR(7)      NOT NULL DEFAULT '#13294B',
    ADD COLUMN profesor_alinea CHAR(1)      NOT NULL DEFAULT 'C',
    ADD COLUMN profesor_texto  VARCHAR(80)  NOT NULL DEFAULT '{profesor} – Profesor encargado'"),
    'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Las plantillas que ya existian siguen viendose igual: lo nuevo, apagado.
-- Solo en la pasada que creo las columnas.
SET @sql := IF(@falta, CONCAT("UPDATE `", @db, "`.convocatoria_plantilla
    SET titulo_texto = '', subtitulo_texto = '', vs_texto = '', local_texto = '', visita_texto = '',
        profesor_texto = '', escudos_activo = 'N', tarjetas_activo = 'N', indic_activo = 'N',
        lista_numero_color = lista_color"),
    'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 1b. Profesor en tarjeta (con las tarjetas encendidas): alto de la caja y
--     titulo («Profesor a cargo»). Aparte del bloque 1 para que tambien
--     llegue a una base que ya tenia las columnas del bloque 1.
SET @falta := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'convocatoria_plantilla' AND COLUMN_NAME = 'profesor_alto');
SET @sql := IF(@falta, CONCAT("ALTER TABLE `", @db, "`.convocatoria_plantilla
    ADD COLUMN profesor_alto   DECIMAL(6,3) NOT NULL DEFAULT 4.600 AFTER profesor_ancho,
    ADD COLUMN profesor_titulo VARCHAR(60)  NOT NULL DEFAULT 'Profesor a cargo' AFTER profesor_texto"),
    'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 2. El escudo de cada rival
SET @falta := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'torneo_rival' AND COLUMN_NAME = 'rival_escudo');
SET @sql := IF(@falta, CONCAT("ALTER TABLE `", @db, "`.torneo_rival
    ADD COLUMN rival_escudo VARCHAR(120) NOT NULL DEFAULT '' COMMENT 'PNG en imagenes/convocatorias/escudos/; vacio: sin escudo' AFTER rival_nombre"),
    'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 2b. El escudo de la escuela propio de un torneo (vacio: el de la escuela)
SET @falta := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'torneo_torneo' AND COLUMN_NAME = 'torneo_escudo');
SET @sql := IF(@falta, CONCAT("ALTER TABLE `", @db, "`.torneo_torneo
    ADD COLUMN torneo_escudo VARCHAR(120) NOT NULL DEFAULT '' COMMENT 'PNG en imagenes/convocatorias/escudos/; vacio: el de la escuela' AFTER torneo_foto"),
    'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 3. La plantilla «Oficial de partido», sin usar, si no esta
SET @sql := CONCAT("INSERT INTO `", @db, "`.convocatoria_plantilla
    (plantilla_nombre, plantilla_archivo, plantilla_estado, mayusculas,
     lista_x, lista_y, lista_ancho, lista_alto, lista_tam, lista_color, lista_columnas, lista_numerar,
     lista_fondo, lista_titulo,
     torneo_x, torneo_y, torneo_ancho, torneo_tam, torneo_color, torneo_alinea, torneo_texto, torneo_fondo,
     rival_texto,
     fecha_x, fecha_y, fecha_ancho, fecha_alto, fecha_tam, fecha_color, fecha_alinea, fecha_texto,
     lugar_x, lugar_y, lugar_ancho, lugar_alto, lugar_tam, lugar_color, lugar_alinea, lugar_texto,
     indic_x, indic_y, indic_ancho, indic_alto, indic_tam,
     profesor_x, profesor_y, profesor_ancho, profesor_alto, profesor_tam, profesor_alinea, profesor_texto,
     indic_texto, plantilla_modificado)
    SELECT 'Oficial de partido', 'oficial_base.png', 'I', 'S',
           8, 57.4, 84, 24, 3.4, '#FFFFFF', 0, 'S',
           '#13294B', 'Nómina de futbolistas convocados ({n} jugadores)',
           17, 13.4, 66, 3.0, '#FFFFFF', 'C', 'Torneo {torneo}', '#1E7B34',
           '',
           8, 49, 41, 6.5, 1.9, '#333333', 'I', '{dia} {fecha} · {hora}',
           51, 49, 41, 6.5, 1.9, '#333333', 'I', '{lugar}',
           8, 82.8, 84, 10.4, 1.75,
           8, 94.2, 84, 4.6, 1.9, 'I', '{profesor}',
           CONCAT_WS(CHAR(10),
             'Llevar el valor del arbitraje y de la inscripción.',
             'Puntualidad: presentarse 30 minutos antes del encuentro para el calentamiento.',
             'Implementos obligatorios: canilleras, medias largas y zapatos de fútbol adecuados.',
             'Documentación: portar la cédula de identidad original.'),
           NOW()
     WHERE NOT EXISTS (SELECT 1 FROM (SELECT plantilla_nombre FROM `", @db, "`.convocatoria_plantilla) x
                        WHERE x.plantilla_nombre = 'Oficial de partido')");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Comprobacion (un SELECT normal: phpMyAdmin no muestra el de un EXECUTE).
SELECT (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'convocatoria_plantilla' AND COLUMN_NAME = 'escudos_activo') AS columnas,
       (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'torneo_rival' AND COLUMN_NAME = 'rival_escudo')             AS escudo_rival,
       (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'torneo_torneo' AND COLUMN_NAME = 'torneo_escudo')           AS escudo_torneo,
       IF((SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'convocatoria_plantilla' AND COLUMN_NAME = 'escudos_activo') = 1
          AND (SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'torneo_rival' AND COLUMN_NAME = 'rival_escudo') = 1
          AND (SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'torneo_torneo' AND COLUMN_NAME = 'torneo_escudo') = 1
          AND (SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'convocatoria_plantilla' AND COLUMN_NAME = 'profesor_alto') = 1,
          'OK', 'REVISAR') AS estado;
