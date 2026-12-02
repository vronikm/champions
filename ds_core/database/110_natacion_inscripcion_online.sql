-- =====================================================================
-- 110 · Natación › Inscripción online
-- =====================================================================
-- Como Fútbol › Inscripción Online: el personal genera un enlace firmado
-- por piscina y lo comparte por WhatsApp; la familia (o el nadador
-- adulto) llena ds_form/natacion.php desde el teléfono y el nadador queda
-- registrado. «Inscripciones pendientes» lista a los que llegaron así y
-- todavía no tienen curso ni plan de uso.
--
-- 1. dsn_consentimiento: la constancia LOPDP de lo que se aceptó en el
--    formulario público. Una fila por autorización:
--      DATOS   tratamiento de datos personales        (obligatoria)
--      SALUD   tratamiento de datos de salud, art. 26 (obligatoria: el
--              formulario pide la condición médica, dato sensible)
--      IMAGEN  uso de la imagen                       (opcional: se
--              guarda también cuando NO se otorga)
--    consent_textohash es el SHA-256 del texto exacto que se mostró
--    (ds_form/config/consentimientos_natacion.php): si mañana cambia la
--    redacción, cada aceptación sigue ligada a la versión que se leyó.
--    consent_origen = 'FORMULARIO' es la huella de la inscripción online.
--
-- 2. Menú: el grupo «Inscripción online» (después de «Por cobrar») con
--      Generar enlace            inscripcionEnlace
--      Inscripciones pendientes  inscripcionPendientes
--    y los permisos del rol 2 sobre ellas (como la 108).
--
-- No toca datos existentes. SE PUEDE REPETIR.
-- Como en la 094: la base de la escuela en @db.
-- =====================================================================

SET NAMES utf8mb4;

SET @db := DATABASE();
SET @sql := IF(@db IS NULL OR @db = 'information_schema',
    'SELECT * FROM abra_primero_la_base_de_la_escuela',
    'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------
-- 1. Consentimientos
-- ---------------------------------------------------------------------
SET @sql := CONCAT("CREATE TABLE IF NOT EXISTS `", @db, "`.dsn_consentimiento (
    consent_id              INT NOT NULL AUTO_INCREMENT,
    consent_nadadorid       INT NOT NULL,
    consent_representanteid INT NULL COMMENT 'quien aceptó por el menor; NULL si aceptó el propio nadador adulto',
    consent_tipo            VARCHAR(10) NOT NULL COMMENT 'DATOS, SALUD o IMAGEN',
    consent_otorgado        CHAR(1) NOT NULL COMMENT 'S otorgado, N no otorgado',
    consent_origen          VARCHAR(12) NOT NULL DEFAULT 'FORMULARIO' COMMENT 'FORMULARIO = inscripción online',
    consent_fecha           DATETIME NOT NULL,
    consent_ip              VARCHAR(45) NULL,
    consent_textohash       CHAR(64) NOT NULL COMMENT 'SHA-256 del texto mostrado',
    PRIMARY KEY (consent_id),
    KEY idx_dsn_consent_nadador (consent_nadadorid, consent_tipo),
    KEY idx_dsn_consent_origen (consent_origen, consent_fecha),
    CONSTRAINT fk_dsn_consent_nadador FOREIGN KEY (consent_nadadorid) REFERENCES `", @db, "`.dsn_nadador (nadador_id),
    CONSTRAINT fk_dsn_consent_representante FOREIGN KEY (consent_representanteid) REFERENCES `", @db, "`.dsn_representante (representante_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------
-- 2. Menú
-- ---------------------------------------------------------------------
SET @sql := CONCAT("SELECT COUNT(*) INTO @hay_grupo FROM `", @db, "`.seguridad_menu
                     WHERE menu_modulo = 'natacion' AND menu_hijo = 'S' AND menu_nombre = 'Inscripción online'");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Hueco en la posición 7 (sólo la primera vez): los grupos de abajo bajan uno.
SET @sql := IF(@hay_grupo = 0,
    CONCAT("UPDATE `", @db, "`.seguridad_menu SET menu_orden = menu_orden + 1
             WHERE menu_modulo = 'natacion' AND menu_padreid = 0 AND menu_orden >= 7"),
    'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql := IF(@hay_grupo = 0,
    CONCAT("INSERT INTO `", @db, "`.seguridad_menu (menu_modulo, menu_nombre, menu_orden, menu_padreid, menu_hijo, menu_vista, menu_icono, menu_estado)
            VALUES ('natacion', 'Inscripción online', 7, 0, 'S', '', 'nav-icon fas fa-user-plus', 'A')"),
    'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql := CONCAT("SELECT menu_id INTO @grupo_insc FROM `", @db, "`.seguridad_menu
                     WHERE menu_modulo = 'natacion' AND menu_hijo = 'S' AND menu_nombre = 'Inscripción online' LIMIT 1");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

DROP TEMPORARY TABLE IF EXISTS tmp_dsn_menu_insc;
CREATE TEMPORARY TABLE tmp_dsn_menu_insc (
    vista  VARCHAR(60) NOT NULL PRIMARY KEY,
    nombre VARCHAR(60) NOT NULL,
    orden  INT         NOT NULL,
    icono  VARCHAR(80) NOT NULL
) ENGINE=MEMORY DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO tmp_dsn_menu_insc VALUES
    ('inscripcionEnlace',     'Generar enlace',           1, 'nav-icon fas fa-link'),
    ('inscripcionPendientes', 'Inscripciones pendientes', 2, 'nav-icon fas fa-user-clock');

SET @sql := CONCAT("INSERT INTO `", @db, "`.seguridad_menu (menu_modulo, menu_nombre, menu_orden, menu_padreid, menu_hijo, menu_vista, menu_icono, menu_estado)
    SELECT 'natacion', t.nombre, t.orden, @grupo_insc, 'N', t.vista, t.icono, 'A'
      FROM tmp_dsn_menu_insc t
     WHERE NOT EXISTS (SELECT 1 FROM `", @db, "`.seguridad_menu m WHERE m.menu_modulo = 'natacion' AND m.menu_vista = t.vista)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql := CONCAT("UPDATE `", @db, "`.seguridad_menu m JOIN tmp_dsn_menu_insc t ON t.vista = m.menu_vista
                       SET m.menu_nombre = t.nombre, m.menu_orden = t.orden, m.menu_padreid = @grupo_insc,
                           m.menu_hijo = 'N', m.menu_icono = t.icono, m.menu_estado = 'A'
                     WHERE m.menu_modulo = 'natacion'");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

DROP TEMPORARY TABLE IF EXISTS tmp_dsn_menu_insc;

-- Permisos del rol 2 (el 1 no los necesita)
SET @sql := CONCAT("INSERT INTO `", @db, "`.seguridad_permiso (permiso_rolid, permiso_menuid, permiso_ver, permiso_crear, permiso_editar,
                                    permiso_eliminar, permiso_exportar, permiso_estado)
    SELECT 2, m.menu_id, 'S', 'S', 'S', 'S', 'S', 'A'
      FROM `", @db, "`.seguridad_menu m
     WHERE m.menu_modulo = 'natacion' AND m.menu_vista IN ('inscripcionEnlace', 'inscripcionPendientes')
       AND EXISTS (SELECT 1 FROM `", @db, "`.seguridad_rol WHERE rol_id = 2)
       AND NOT EXISTS (SELECT 1 FROM `", @db, "`.seguridad_permiso p WHERE p.permiso_rolid = 2 AND p.permiso_menuid = m.menu_id)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Comprobación
SET @sql := CONCAT("SELECT (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = '", @db, "' AND TABLE_NAME = 'dsn_consentimiento') AS tabla_consentimientos,
                           (SELECT GROUP_CONCAT(CONCAT(IF(menu_padreid > 0, '  › ', ''), menu_nombre) ORDER BY IF(menu_padreid = 0, menu_orden, (SELECT p.menu_orden FROM `", @db, "`.seguridad_menu p WHERE p.menu_id = m.menu_padreid)), menu_padreid > 0, menu_orden SEPARATOR ' | ')
                              FROM `", @db, "`.seguridad_menu m WHERE menu_modulo = 'natacion' AND menu_estado = 'A') AS menu_natacion");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
