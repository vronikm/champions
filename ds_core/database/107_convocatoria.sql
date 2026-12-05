-- =====================================================================
-- 107 · Convocatoria del equipo: la plantilla de la imagen, configurable
-- =====================================================================
-- QUE RESUELVE
--
-- Desde Torneos › Equipos se genera la imagen de la convocatoria de un
-- partido —torneo, rival, fecha y hora, lugar y la lista de convocados— para
-- compartirla con los representantes. COMO se ve esa imagen (el fondo y
-- donde cae cada texto) se decide en Core › Convocatoria, con el mismo
-- editor de cajas que la tarjeta de cumpleanos (056/058).
--
-- Mismo modelo que cumple_plantilla y por los mismos motivos:
--   · todo en PORCENTAJE del fondo, para poder cambiarlo por otro de
--     distinta resolucion sin rehacer coordenadas;
--   · una fila por plantilla y solo una activa, garantizado en la base con
--     un indice unico sobre una columna generada (como la 058).
--
-- Las «y» de los textos son la PARTE DE ARRIBA de su caja (en la tarjeta de
-- cumpleanos son la base del texto): asi la caja del editor coincide con lo
-- que sale dibujado.
--
-- La plantilla sembrada apunta a «fondo.png», que NO viaja con el codigo: el
-- fondo se sube desde Core. Mientras falte, el generador dibuja un fondo
-- verde liso para que la pantalla funcione igual.
--
-- El permiso de la pantalla de Core NO se concede aqui a ningun rol (igual
-- que la 057): se da en Core › Permisos.
--
-- IDEMPOTENTE: se puede ejecutar mas de una vez sin efectos.
-- =====================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS convocatoria_plantilla (
    plantilla_id         INT AUTO_INCREMENT PRIMARY KEY,
    plantilla_nombre     VARCHAR(80)  NOT NULL,

    -- Solo el nombre del archivo: la carpeta la pone el codigo
    -- (ds_futbol/app/views/imagenes/convocatorias/).
    plantilla_archivo    VARCHAR(120) NOT NULL,

    -- 'A' es la que se usa; 'I' guardada. Solo una 'A' (indice de abajo).
    plantilla_estado     CHAR(1)      NOT NULL DEFAULT 'I',
    plantilla_activa     TINYINT UNSIGNED
        GENERATED ALWAYS AS (CASE WHEN plantilla_estado = 'A' THEN 1 END) VIRTUAL
        COMMENT '1 si es la plantilla en uso; NULL si no. Solo para el indice unico.',

    -- Todos los textos en MAYUSCULAS (S/N): el estilo de cartel.
    mayusculas           CHAR(1)      NOT NULL DEFAULT 'S',

    -- ---- La lista de convocados: una caja con alto propio ----
    -- Se reparte en columnas y la letra se ajusta sola al numero de
    -- jugadores; «tam» es el tamano MAXIMO, en % del ancho del fondo.
    lista_x              DECIMAL(6,3) NOT NULL DEFAULT 10.000,
    lista_y              DECIMAL(6,3) NOT NULL DEFAULT 37.000,
    lista_ancho          DECIMAL(6,3) NOT NULL DEFAULT 80.000,
    lista_alto           DECIMAL(6,3) NOT NULL DEFAULT 32.000,
    lista_tam            DECIMAL(6,3) NOT NULL DEFAULT 4.500,
    lista_color          CHAR(7)      NOT NULL DEFAULT '#FFFFFF',
    lista_columnas       TINYINT UNSIGNED NOT NULL DEFAULT 0,   -- 0 automatico, 1 a 3 fijas
    lista_numerar        CHAR(1)      NOT NULL DEFAULT 'S',

    -- ---- Los cuatro textos: caja (x, y arriba, ancho), letra y plantilla ----
    -- En «_texto» se sustituyen {torneo} {rival} {dia} {fecha} {hora}
    -- {lugar} {equipo} {categoria}.
    torneo_x             DECIMAL(6,3) NOT NULL DEFAULT 8.000,
    torneo_y             DECIMAL(6,3) NOT NULL DEFAULT 25.000,
    torneo_ancho         DECIMAL(6,3) NOT NULL DEFAULT 84.000,
    torneo_tam           DECIMAL(6,3) NOT NULL DEFAULT 4.200,
    torneo_color         CHAR(7)      NOT NULL DEFAULT '#F2C94C',
    torneo_alinea        CHAR(1)      NOT NULL DEFAULT 'C',
    torneo_texto         VARCHAR(80)  NOT NULL DEFAULT 'Torneo {torneo}',

    rival_x              DECIMAL(6,3) NOT NULL DEFAULT 8.000,
    rival_y              DECIMAL(6,3) NOT NULL DEFAULT 31.000,
    rival_ancho          DECIMAL(6,3) NOT NULL DEFAULT 84.000,
    rival_tam            DECIMAL(6,3) NOT NULL DEFAULT 3.800,
    rival_color          CHAR(7)      NOT NULL DEFAULT '#FFFFFF',
    rival_alinea         CHAR(1)      NOT NULL DEFAULT 'C',
    rival_texto          VARCHAR(80)  NOT NULL DEFAULT '{equipo} vs {rival}',

    fecha_x              DECIMAL(6,3) NOT NULL DEFAULT 8.000,
    fecha_y              DECIMAL(6,3) NOT NULL DEFAULT 71.000,
    fecha_ancho          DECIMAL(6,3) NOT NULL DEFAULT 84.000,
    fecha_tam            DECIMAL(6,3) NOT NULL DEFAULT 3.400,
    fecha_color          CHAR(7)      NOT NULL DEFAULT '#F2C94C',
    fecha_alinea         CHAR(1)      NOT NULL DEFAULT 'C',
    fecha_texto          VARCHAR(80)  NOT NULL DEFAULT '{dia} {fecha} · {hora}',

    lugar_x              DECIMAL(6,3) NOT NULL DEFAULT 8.000,
    lugar_y              DECIMAL(6,3) NOT NULL DEFAULT 76.000,
    lugar_ancho          DECIMAL(6,3) NOT NULL DEFAULT 84.000,
    lugar_tam            DECIMAL(6,3) NOT NULL DEFAULT 3.000,
    lugar_color          CHAR(7)      NOT NULL DEFAULT '#FFFFFF',
    lugar_alinea         CHAR(1)      NOT NULL DEFAULT 'C',
    lugar_texto          VARCHAR(80)  NOT NULL DEFAULT '{lugar}',

    -- ---- El pie: la linea de Core › Organizacion (escuela_pie_pdf), la
    -- misma de los recibos PDF, en una franja AÑADIDA debajo del fondo para
    -- no tapar nada del diseno.
    pie_activo           CHAR(1)      NOT NULL DEFAULT 'S',
    pie_fondo            CHAR(7)      NOT NULL DEFAULT '#FFFFFF',
    pie_color            CHAR(7)      NOT NULL DEFAULT '#555555',

    plantilla_usuarioid  INT          NULL,
    plantilla_modificado DATETIME     NULL,

    UNIQUE KEY uk_convocatoria_plantilla_nombre (plantilla_nombre),
    UNIQUE KEY uq_convocatoria_plantilla_activa (plantilla_activa)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- La plantilla inicial, activa, solo si la tabla esta vacia.
INSERT INTO convocatoria_plantilla (plantilla_nombre, plantilla_archivo, plantilla_estado)
SELECT 'Convocatoria', 'fondo.png', 'A'
  FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM convocatoria_plantilla LIMIT 1) AS ya);

-- El titulo del torneo lleva la palabra «Torneo» delante. Solo cambia las
-- plantillas que siguen con el texto original: una ya ajustada en Core no
-- se toca. Se puede volver a correr.
ALTER TABLE convocatoria_plantilla ALTER COLUMN torneo_texto SET DEFAULT 'Torneo {torneo}';
UPDATE convocatoria_plantilla SET torneo_texto = 'Torneo {torneo}' WHERE torneo_texto = '{torneo}';

-- La pantalla de Core, junto a la tarjeta de cumpleanos.
INSERT INTO seguridad_menu
    (menu_modulo, menu_nombre, menu_orden, menu_padreid, menu_hijo,
     menu_vista, menu_icono, menu_estado)
SELECT 'core', 'Convocatoria', 12, 0, 'N',
       'convocatoriaPlantilla', 'nav-icon fas fa-bullhorn', 'A'
 WHERE NOT EXISTS (
       SELECT 1 FROM (SELECT * FROM seguridad_menu) m
        WHERE m.menu_modulo = 'core' AND m.menu_vista = 'convocatoriaPlantilla');

-- Comprobacion: una plantilla activa y la entrada de menu.
SELECT (SELECT COUNT(*) FROM convocatoria_plantilla)                          AS plantillas,
       (SELECT COUNT(*) FROM convocatoria_plantilla WHERE plantilla_estado='A') AS activas,
       (SELECT COUNT(*) FROM seguridad_menu
         WHERE menu_modulo = 'core' AND menu_vista = 'convocatoriaPlantilla')  AS menu,
       IF((SELECT COUNT(*) FROM convocatoria_plantilla WHERE plantilla_estado='A') = 1
          AND (SELECT COUNT(*) FROM seguridad_menu
                WHERE menu_modulo = 'core' AND menu_vista = 'convocatoriaPlantilla') = 1,
          'OK', 'REVISAR') AS estado;
