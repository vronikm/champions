-- =====================================================================
-- 106 · Fútbol › Asistencia por sesión (alumno + día + franja horaria)
-- =====================================================================
-- QUE PROBLEMA RESUELVE
--
-- La asistencia se guardaba en UNA fila por alumno y mes, con una casilla
-- por día (asistencia_D01…D31): no cabían dos marcas el mismo día. Los
-- arqueros que entrenan de 16:00 a 17:00 con un profesor y de 17:00 a 18:00
-- con otro aparecían ya «tomados» en la segunda clase en cuanto el primero
-- pasaba lista.
--
--
-- QUE HACE ESTA MIGRACION
--
-- 1. asistencia_asistencia.asistencia_franja: la hora de la sesión,
--    «1700-1800» (la misma franja que usa Registrar asistencia). La fila
--    pasa a ser por alumno, mes y franja, con clave única. '' es la «marca
--    del día»: las anteriores a este cambio que no se pudieron ubicar.
--
-- 2. Las marcas que ya existen: si ese día de la semana el alumno tenía
--    una sola clase (según sus horarios actuales), la marca pasa a esa
--    franja; si tenía varias o ninguna, se queda como marca del día. Las
--    filas del día que quedan vacías se borran. No se pierde ni se duplica
--    ninguna marca: sólo cambia de fila.
--
-- 3. insights_v_asistencia_dia (antes, 047) da UNA marca por alumno y día:
--    con dos sesiones, la mejor (Presente, Atraso, Justificado, Falta). Así
--    Insights, Cobranza, Pagos y la última asistencia no cuentan dos veces
--    el mismo día.
--
-- SE PUEDE REPETIR. Se detiene si hubiera alumnos con dos filas en el
-- mismo mes (no debería haberlas: el sistema escribía una).
-- Como en la 094: la base de la escuela en @db antes de information_schema.
-- =====================================================================

SET NAMES utf8mb4;

SET @db := DATABASE();
SET @sql := IF(@db IS NULL OR @db = 'information_schema',
    'SELECT * FROM abra_primero_la_base_de_la_escuela',
    'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 1. Columna y clave única
SET @falta := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'asistencia_asistencia' AND COLUMN_NAME = 'asistencia_franja');
SET @sql := IF(@falta,
    CONCAT("ALTER TABLE `", @db, "`.asistencia_asistencia
        ADD COLUMN asistencia_franja VARCHAR(9) NOT NULL DEFAULT '' COMMENT 'Sesión HHMM-HHMM; vacío: marca del día, anterior a la 106' AFTER asistencia_aniomes"),
    'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @falta := (SELECT COUNT(*) = 0 FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'asistencia_asistencia' AND INDEX_NAME = 'uq_asistencia_sesion');
SET @repetidas := 0;
SET @sql := IF(@falta,
    CONCAT("SELECT COUNT(*) INTO @repetidas FROM (SELECT 1 FROM `", @db, "`.asistencia_asistencia
             GROUP BY asistencia_alumnoid, asistencia_aniomes, asistencia_franja HAVING COUNT(*) > 1) x"),
    'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := IF(@repetidas > 0, 'SELECT * FROM hay_alumnos_con_dos_filas_en_el_mismo_mes', 'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := IF(@falta,
    CONCAT("ALTER TABLE `", @db, "`.asistencia_asistencia
        ADD UNIQUE KEY uq_asistencia_sesion (asistencia_alumnoid, asistencia_aniomes, asistencia_franja)"),
    'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Para la comprobación: cuántas marcas hay antes de moverlas.
SET @sql := CONCAT("SELECT COALESCE(SUM((asistencia_D01 IS NOT NULL) + (asistencia_D02 IS NOT NULL) + (asistencia_D03 IS NOT NULL) + (asistencia_D04 IS NOT NULL) + (asistencia_D05 IS NOT NULL) + (asistencia_D06 IS NOT NULL) + (asistencia_D07 IS NOT NULL) + (asistencia_D08 IS NOT NULL) + (asistencia_D09 IS NOT NULL) + (asistencia_D10 IS NOT NULL) + (asistencia_D11 IS NOT NULL) + (asistencia_D12 IS NOT NULL) + (asistencia_D13 IS NOT NULL) + (asistencia_D14 IS NOT NULL) + (asistencia_D15 IS NOT NULL) + (asistencia_D16 IS NOT NULL) + (asistencia_D17 IS NOT NULL) + (asistencia_D18 IS NOT NULL) + (asistencia_D19 IS NOT NULL) + (asistencia_D20 IS NOT NULL) + (asistencia_D21 IS NOT NULL) + (asistencia_D22 IS NOT NULL) + (asistencia_D23 IS NOT NULL) + (asistencia_D24 IS NOT NULL) + (asistencia_D25 IS NOT NULL) + (asistencia_D26 IS NOT NULL) + (asistencia_D27 IS NOT NULL) + (asistencia_D28 IS NOT NULL) + (asistencia_D29 IS NOT NULL) + (asistencia_D30 IS NOT NULL) + (asistencia_D31 IS NOT NULL)), 0) INTO @marcas_antes FROM `", @db, "`.asistencia_asistencia");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 2. Las marcas existentes, a su franja cuando el alumno tenía una sola
--    clase ese día de la semana (horarios no eliminados).
SET @sql := CONCAT("DROP TEMPORARY TABLE IF EXISTS `", @db, "`.tmp_franja_unica");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("CREATE TEMPORARY TABLE `", @db, "`.tmp_franja_unica (alumno INT NOT NULL, dia TINYINT NOT NULL, franja VARCHAR(9) NOT NULL, PRIMARY KEY (alumno, dia))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("INSERT INTO `", @db, "`.tmp_franja_unica (alumno, dia, franja)
            SELECT G.asignahorario_alumnoid, D.detalle_dia,
                   MIN(CONCAT(TIME_FORMAT(HR.hora_inicio, '%H%i'), '-', TIME_FORMAT(HR.hora_fin, '%H%i')))
              FROM `", @db, "`.asistencia_asignahorario G
              JOIN `", @db, "`.asistencia_horario H ON H.horario_id = G.asignahorario_horarioid AND H.horario_estado <> 'E'
              JOIN `", @db, "`.asistencia_horario_detalle D ON D.detalle_horarioid = H.horario_id
              JOIN `", @db, "`.asistencia_hora HR ON HR.hora_id = D.detalle_horaid
             WHERE D.detalle_dia BETWEEN 1 AND 7 AND HR.hora_inicio IS NOT NULL AND HR.hora_fin IS NOT NULL
             GROUP BY G.asignahorario_alumnoid, D.detalle_dia
            HAVING COUNT(DISTINCT CONCAT(TIME_FORMAT(HR.hora_inicio, '%H%i'), '-', TIME_FORMAT(HR.hora_fin, '%H%i'))) = 1");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 01
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D01)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D01
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 0 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D01 IS NOT NULL AND 1 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D01 = VALUES(asistencia_D01)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 0 DAY)) + 1
               SET a.asistencia_D01 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D01 IS NOT NULL AND 1 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 02
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D02)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D02
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 1 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D02 IS NOT NULL AND 2 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D02 = VALUES(asistencia_D02)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 1 DAY)) + 1
               SET a.asistencia_D02 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D02 IS NOT NULL AND 2 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 03
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D03)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D03
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 2 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D03 IS NOT NULL AND 3 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D03 = VALUES(asistencia_D03)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 2 DAY)) + 1
               SET a.asistencia_D03 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D03 IS NOT NULL AND 3 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 04
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D04)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D04
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 3 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D04 IS NOT NULL AND 4 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D04 = VALUES(asistencia_D04)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 3 DAY)) + 1
               SET a.asistencia_D04 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D04 IS NOT NULL AND 4 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 05
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D05)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D05
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 4 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D05 IS NOT NULL AND 5 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D05 = VALUES(asistencia_D05)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 4 DAY)) + 1
               SET a.asistencia_D05 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D05 IS NOT NULL AND 5 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 06
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D06)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D06
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 5 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D06 IS NOT NULL AND 6 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D06 = VALUES(asistencia_D06)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 5 DAY)) + 1
               SET a.asistencia_D06 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D06 IS NOT NULL AND 6 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 07
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D07)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D07
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 6 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D07 IS NOT NULL AND 7 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D07 = VALUES(asistencia_D07)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 6 DAY)) + 1
               SET a.asistencia_D07 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D07 IS NOT NULL AND 7 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 08
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D08)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D08
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 7 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D08 IS NOT NULL AND 8 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D08 = VALUES(asistencia_D08)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 7 DAY)) + 1
               SET a.asistencia_D08 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D08 IS NOT NULL AND 8 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 09
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D09)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D09
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 8 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D09 IS NOT NULL AND 9 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D09 = VALUES(asistencia_D09)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 8 DAY)) + 1
               SET a.asistencia_D09 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D09 IS NOT NULL AND 9 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 10
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D10)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D10
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 9 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D10 IS NOT NULL AND 10 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D10 = VALUES(asistencia_D10)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 9 DAY)) + 1
               SET a.asistencia_D10 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D10 IS NOT NULL AND 10 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 11
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D11)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D11
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 10 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D11 IS NOT NULL AND 11 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D11 = VALUES(asistencia_D11)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 10 DAY)) + 1
               SET a.asistencia_D11 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D11 IS NOT NULL AND 11 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 12
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D12)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D12
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 11 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D12 IS NOT NULL AND 12 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D12 = VALUES(asistencia_D12)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 11 DAY)) + 1
               SET a.asistencia_D12 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D12 IS NOT NULL AND 12 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 13
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D13)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D13
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 12 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D13 IS NOT NULL AND 13 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D13 = VALUES(asistencia_D13)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 12 DAY)) + 1
               SET a.asistencia_D13 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D13 IS NOT NULL AND 13 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 14
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D14)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D14
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 13 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D14 IS NOT NULL AND 14 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D14 = VALUES(asistencia_D14)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 13 DAY)) + 1
               SET a.asistencia_D14 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D14 IS NOT NULL AND 14 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 15
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D15)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D15
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 14 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D15 IS NOT NULL AND 15 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D15 = VALUES(asistencia_D15)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 14 DAY)) + 1
               SET a.asistencia_D15 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D15 IS NOT NULL AND 15 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 16
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D16)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D16
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 15 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D16 IS NOT NULL AND 16 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D16 = VALUES(asistencia_D16)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 15 DAY)) + 1
               SET a.asistencia_D16 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D16 IS NOT NULL AND 16 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 17
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D17)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D17
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 16 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D17 IS NOT NULL AND 17 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D17 = VALUES(asistencia_D17)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 16 DAY)) + 1
               SET a.asistencia_D17 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D17 IS NOT NULL AND 17 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 18
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D18)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D18
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 17 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D18 IS NOT NULL AND 18 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D18 = VALUES(asistencia_D18)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 17 DAY)) + 1
               SET a.asistencia_D18 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D18 IS NOT NULL AND 18 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 19
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D19)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D19
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 18 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D19 IS NOT NULL AND 19 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D19 = VALUES(asistencia_D19)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 18 DAY)) + 1
               SET a.asistencia_D19 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D19 IS NOT NULL AND 19 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 20
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D20)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D20
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 19 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D20 IS NOT NULL AND 20 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D20 = VALUES(asistencia_D20)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 19 DAY)) + 1
               SET a.asistencia_D20 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D20 IS NOT NULL AND 20 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 21
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D21)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D21
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 20 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D21 IS NOT NULL AND 21 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D21 = VALUES(asistencia_D21)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 20 DAY)) + 1
               SET a.asistencia_D21 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D21 IS NOT NULL AND 21 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 22
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D22)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D22
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 21 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D22 IS NOT NULL AND 22 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D22 = VALUES(asistencia_D22)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 21 DAY)) + 1
               SET a.asistencia_D22 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D22 IS NOT NULL AND 22 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 23
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D23)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D23
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 22 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D23 IS NOT NULL AND 23 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D23 = VALUES(asistencia_D23)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 22 DAY)) + 1
               SET a.asistencia_D23 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D23 IS NOT NULL AND 23 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 24
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D24)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D24
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 23 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D24 IS NOT NULL AND 24 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D24 = VALUES(asistencia_D24)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 23 DAY)) + 1
               SET a.asistencia_D24 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D24 IS NOT NULL AND 24 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 25
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D25)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D25
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 24 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D25 IS NOT NULL AND 25 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D25 = VALUES(asistencia_D25)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 24 DAY)) + 1
               SET a.asistencia_D25 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D25 IS NOT NULL AND 25 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 26
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D26)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D26
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 25 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D26 IS NOT NULL AND 26 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D26 = VALUES(asistencia_D26)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 25 DAY)) + 1
               SET a.asistencia_D26 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D26 IS NOT NULL AND 26 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 27
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D27)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D27
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 26 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D27 IS NOT NULL AND 27 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D27 = VALUES(asistencia_D27)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 26 DAY)) + 1
               SET a.asistencia_D27 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D27 IS NOT NULL AND 27 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 28
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D28)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D28
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 27 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D28 IS NOT NULL AND 28 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D28 = VALUES(asistencia_D28)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 27 DAY)) + 1
               SET a.asistencia_D28 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D28 IS NOT NULL AND 28 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 29
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D29)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D29
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 28 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D29 IS NOT NULL AND 29 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D29 = VALUES(asistencia_D29)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 28 DAY)) + 1
               SET a.asistencia_D29 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D29 IS NOT NULL AND 29 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 30
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D30)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D30
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 29 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D30 IS NOT NULL AND 30 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D30 = VALUES(asistencia_D30)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 29 DAY)) + 1
               SET a.asistencia_D30 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D30 IS NOT NULL AND 30 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Día 31
SET @sql := CONCAT("INSERT INTO `", @db, "`.asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, asistencia_D31)
            SELECT a.asistencia_alumnoid, a.asistencia_aniomes, u.franja, a.asistencia_D31
              FROM `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 30 DAY)) + 1
             WHERE a.asistencia_franja = '' AND a.asistencia_D31 IS NOT NULL AND 31 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))
            ON DUPLICATE KEY UPDATE asistencia_D31 = VALUES(asistencia_D31)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("UPDATE `", @db, "`.asistencia_asistencia a
              JOIN `", @db, "`.tmp_franja_unica u ON u.alumno = a.asistencia_alumnoid AND u.dia = WEEKDAY(DATE_ADD(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d'), INTERVAL 30 DAY)) + 1
               SET a.asistencia_D31 = NULL
             WHERE a.asistencia_franja = '' AND a.asistencia_D31 IS NOT NULL AND 31 <= DAY(LAST_DAY(STR_TO_DATE(CONCAT(a.asistencia_aniomes, '01'), '%Y%m%d')))");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Las filas del día que quedaron sin ninguna marca.
SET @sql := CONCAT("DELETE FROM `", @db, "`.asistencia_asistencia WHERE asistencia_franja = '' AND asistencia_D01 IS NULL AND asistencia_D02 IS NULL AND asistencia_D03 IS NULL AND asistencia_D04 IS NULL AND asistencia_D05 IS NULL AND asistencia_D06 IS NULL AND asistencia_D07 IS NULL AND asistencia_D08 IS NULL AND asistencia_D09 IS NULL AND asistencia_D10 IS NULL AND asistencia_D11 IS NULL AND asistencia_D12 IS NULL AND asistencia_D13 IS NULL AND asistencia_D14 IS NULL AND asistencia_D15 IS NULL AND asistencia_D16 IS NULL AND asistencia_D17 IS NULL AND asistencia_D18 IS NULL AND asistencia_D19 IS NULL AND asistencia_D20 IS NULL AND asistencia_D21 IS NULL AND asistencia_D22 IS NULL AND asistencia_D23 IS NULL AND asistencia_D24 IS NULL AND asistencia_D25 IS NULL AND asistencia_D26 IS NULL AND asistencia_D27 IS NULL AND asistencia_D28 IS NULL AND asistencia_D29 IS NULL AND asistencia_D30 IS NULL AND asistencia_D31 IS NULL");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("DROP TEMPORARY TABLE IF EXISTS `", @db, "`.tmp_franja_unica");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 3. insights_v_asistencia_dia: una marca por alumno y día; con dos sesiones,
--    la mejor (Presente, Atraso, Justificado, Falta).
SET @sql := CONCAT("CREATE OR REPLACE VIEW `", @db, "`.insights_v_asistencia_dia AS
SELECT dia_alumnoid, dia_fecha,
       COALESCE(ELT(MAX(FIELD(dia_marca, 'F', 'J', 'A', 'P')), 'F', 'J', 'A', 'P'), MAX(dia_marca)) AS dia_marca
  FROM (
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '01'), '%Y%m%d') AS dia_fecha,
               asistencia_D01 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D01 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '02'), '%Y%m%d') AS dia_fecha,
               asistencia_D02 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D02 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '03'), '%Y%m%d') AS dia_fecha,
               asistencia_D03 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D03 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '04'), '%Y%m%d') AS dia_fecha,
               asistencia_D04 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D04 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '05'), '%Y%m%d') AS dia_fecha,
               asistencia_D05 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D05 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '06'), '%Y%m%d') AS dia_fecha,
               asistencia_D06 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D06 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '07'), '%Y%m%d') AS dia_fecha,
               asistencia_D07 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D07 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '08'), '%Y%m%d') AS dia_fecha,
               asistencia_D08 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D08 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '09'), '%Y%m%d') AS dia_fecha,
               asistencia_D09 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D09 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '10'), '%Y%m%d') AS dia_fecha,
               asistencia_D10 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D10 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '11'), '%Y%m%d') AS dia_fecha,
               asistencia_D11 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D11 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '12'), '%Y%m%d') AS dia_fecha,
               asistencia_D12 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D12 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '13'), '%Y%m%d') AS dia_fecha,
               asistencia_D13 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D13 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '14'), '%Y%m%d') AS dia_fecha,
               asistencia_D14 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D14 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '15'), '%Y%m%d') AS dia_fecha,
               asistencia_D15 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D15 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '16'), '%Y%m%d') AS dia_fecha,
               asistencia_D16 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D16 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '17'), '%Y%m%d') AS dia_fecha,
               asistencia_D17 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D17 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '18'), '%Y%m%d') AS dia_fecha,
               asistencia_D18 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D18 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '19'), '%Y%m%d') AS dia_fecha,
               asistencia_D19 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D19 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '20'), '%Y%m%d') AS dia_fecha,
               asistencia_D20 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D20 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '21'), '%Y%m%d') AS dia_fecha,
               asistencia_D21 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D21 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '22'), '%Y%m%d') AS dia_fecha,
               asistencia_D22 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D22 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '23'), '%Y%m%d') AS dia_fecha,
               asistencia_D23 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D23 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '24'), '%Y%m%d') AS dia_fecha,
               asistencia_D24 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D24 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '25'), '%Y%m%d') AS dia_fecha,
               asistencia_D25 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D25 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '26'), '%Y%m%d') AS dia_fecha,
               asistencia_D26 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D26 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '27'), '%Y%m%d') AS dia_fecha,
               asistencia_D27 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D27 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '28'), '%Y%m%d') AS dia_fecha,
               asistencia_D28 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D28 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '29'), '%Y%m%d') AS dia_fecha,
               asistencia_D29 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D29 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '30'), '%Y%m%d') AS dia_fecha,
               asistencia_D30 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D30 IS NOT NULL
        UNION ALL
        SELECT asistencia_alumnoid AS dia_alumnoid,
               STR_TO_DATE(CONCAT(asistencia_aniomes, '31'), '%Y%m%d') AS dia_fecha,
               asistencia_D31 AS dia_marca
          FROM `", @db, "`.asistencia_asistencia
         WHERE asistencia_D31 IS NOT NULL
       ) x
 GROUP BY dia_alumnoid, dia_fecha");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Comprobación: las mismas marcas que antes, repartidas en filas por sesión.
SET @sql := CONCAT("SELECT @marcas_antes AS marcas_antes, COALESCE(SUM((asistencia_D01 IS NOT NULL) + (asistencia_D02 IS NOT NULL) + (asistencia_D03 IS NOT NULL) + (asistencia_D04 IS NOT NULL) + (asistencia_D05 IS NOT NULL) + (asistencia_D06 IS NOT NULL) + (asistencia_D07 IS NOT NULL) + (asistencia_D08 IS NOT NULL) + (asistencia_D09 IS NOT NULL) + (asistencia_D10 IS NOT NULL) + (asistencia_D11 IS NOT NULL) + (asistencia_D12 IS NOT NULL) + (asistencia_D13 IS NOT NULL) + (asistencia_D14 IS NOT NULL) + (asistencia_D15 IS NOT NULL) + (asistencia_D16 IS NOT NULL) + (asistencia_D17 IS NOT NULL) + (asistencia_D18 IS NOT NULL) + (asistencia_D19 IS NOT NULL) + (asistencia_D20 IS NOT NULL) + (asistencia_D21 IS NOT NULL) + (asistencia_D22 IS NOT NULL) + (asistencia_D23 IS NOT NULL) + (asistencia_D24 IS NOT NULL) + (asistencia_D25 IS NOT NULL) + (asistencia_D26 IS NOT NULL) + (asistencia_D27 IS NOT NULL) + (asistencia_D28 IS NOT NULL) + (asistencia_D29 IS NOT NULL) + (asistencia_D30 IS NOT NULL) + (asistencia_D31 IS NOT NULL)), 0) AS marcas_despues,
               SUM(asistencia_franja <> '') AS filas_con_franja, SUM(asistencia_franja = '') AS filas_del_dia
          FROM `", @db, "`.asistencia_asistencia");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Para deshacerla (sólo si aún no se tomaron dos sesiones el mismo día):
--   volver a juntar las marcas en una fila por alumno y mes, quitar la clave
--   uq_asistencia_sesion y la columna asistencia_franja, y recrear la vista
--   con la 047.
