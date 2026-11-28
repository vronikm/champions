-- =====================================================================
-- 105 · Fútbol › Honorarios de empleados: el mes de cada pago
-- =====================================================================
-- QUE PROBLEMA RESUELVE
--
-- La pantalla de honorarios (empleadoIE) tiene que decir qué meses le
-- faltan por pagar a cada empleado y repartir un anticipo entre varios
-- meses. Para eso cada pago tiene que saber a qué mes corresponde, y hasta
-- ahora sólo lo decía un texto libre (ingreso_periodo): «Febrero 2025»,
-- «ENE 2026», «Abril», «Bono Diciembre 2024», «,»… No se puede contar con
-- él.
--
--
-- QUE HACE ESTA MIGRACION
--
-- 1. empleado_ingreso.ingreso_aniomes (AAAAMM), con un índice por
--    empleado y mes. ingreso_periodo se conserva: los reportes lo
--    muestran. Desde ahora la pantalla escribe los dos.
--
-- 2. Lo llena en los pagos que ya existen:
--      · el mes, del texto del periodo («ene», «MARZ», «Bono Diciembre»…);
--        si no nombra ninguno, del mes de la fecha de factura;
--      · el año, del texto, salvo que deje el mes DESPUÉS del día en que
--        se registró el pago (había «Diciembre 2025» registrado en enero
--        de 2025) o más de un año antes («NOVIEMBRE 2015» por 2025); si no
--        hay año o no sirve, la última vez que cayó ese
--        mes sin pasar del registro.
--    No se usa la fecha de factura para el año: había facturas con fecha
--    2026-12-31 registradas en abril de 2026.
--
-- 3. Tipos de pago (catálogo tipo_ingreso): «Pago honorarios» (TIH, ya
--    existía), «Anticipo honorarios» (TIA) y «Pago personalizado» (TIP).
--    «Reconocimiento» (TIR) y «Horas Extras» (TIX) quedan inactivos: los
--    pagos antiguos los conservan y los reportes los siguen nombrando.
--
-- SE PUEDE REPETIR: sólo llena los pagos sin mes y sólo crea lo que falte.
-- Como en la 094: la base de la escuela en @db antes de information_schema.
-- =====================================================================

SET NAMES utf8mb4;

SET @db := DATABASE();
SET @sql := IF(@db IS NULL OR @db = 'information_schema',
    'SELECT * FROM abra_primero_la_base_de_la_escuela',
    'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 1. Columna e índice
SET @falta := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'empleado_ingreso' AND COLUMN_NAME = 'ingreso_aniomes');
SET @sql := IF(@falta,
    CONCAT("ALTER TABLE `", @db, "`.empleado_ingreso
        ADD COLUMN ingreso_aniomes INT NULL DEFAULT NULL COMMENT 'Mes de honorarios al que corresponde, AAAAMM (105)' AFTER ingreso_periodo"),
    'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @falta := (SELECT COUNT(*) = 0 FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'empleado_ingreso' AND INDEX_NAME = 'ix_ingreso_empleado_mes');
SET @sql := IF(@falta,
    CONCAT("ALTER TABLE `", @db, "`.empleado_ingreso ADD KEY ix_ingreso_empleado_mes (ingreso_empleadoid, ingreso_aniomes)"),
    'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 2. El mes de los pagos que ya existen
SET @sql := CONCAT("UPDATE `", @db, "`.empleado_ingreso i
    JOIN (
        SELECT b.ingreso_id,
               CASE WHEN b.y IS NOT NULL AND b.y * 100 + b.m <= b.tope AND b.y >= FLOOR(b.tope / 100) - 1 THEN b.y * 100 + b.m
                    ELSE (FLOOR(b.tope / 100) - (b.m > MOD(b.tope, 100))) * 100 + b.m END AS aniomes
          FROM (
            SELECT x.ingreso_id,
                   CASE
                     WHEN LOWER(x.ingreso_periodo) REGEXP '(^|[^a-z])ene' THEN 1
                     WHEN LOWER(x.ingreso_periodo) REGEXP '(^|[^a-z])feb' THEN 2
                     WHEN LOWER(x.ingreso_periodo) REGEXP '(^|[^a-z])mar' THEN 3
                     WHEN LOWER(x.ingreso_periodo) REGEXP '(^|[^a-z])abr' THEN 4
                     WHEN LOWER(x.ingreso_periodo) REGEXP '(^|[^a-z])may' THEN 5
                     WHEN LOWER(x.ingreso_periodo) REGEXP '(^|[^a-z])jun' THEN 6
                     WHEN LOWER(x.ingreso_periodo) REGEXP '(^|[^a-z])jul' THEN 7
                     WHEN LOWER(x.ingreso_periodo) REGEXP '(^|[^a-z])ago' THEN 8
                     WHEN LOWER(x.ingreso_periodo) REGEXP '(^|[^a-z])sep' OR LOWER(x.ingreso_periodo) REGEXP '(^|[^a-z])set' THEN 9
                     WHEN LOWER(x.ingreso_periodo) REGEXP '(^|[^a-z])oct' THEN 10
                     WHEN LOWER(x.ingreso_periodo) REGEXP '(^|[^a-z])nov' THEN 11
                     WHEN LOWER(x.ingreso_periodo) REGEXP '(^|[^a-z])dic' THEN 12
                     ELSE MONTH(x.ingreso_fechafactura) END AS m,
                   CAST(NULLIF(REGEXP_SUBSTR(x.ingreso_periodo, '20[0-9]{2}'), '') AS UNSIGNED) AS y,
                   CAST(DATE_FORMAT(x.ingreso_fechasistema, '%Y%m') AS UNSIGNED) AS tope
              FROM `", @db, "`.empleado_ingreso x
             WHERE x.ingreso_aniomes IS NULL
          ) b
    ) z ON z.ingreso_id = i.ingreso_id
    SET i.ingreso_aniomes = z.aniomes
    WHERE i.ingreso_aniomes IS NULL");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 3. Tipos de pago
SET @tabla := NULL;
SET @sql := CONCAT("SELECT tabla_id INTO @tabla FROM `", @db, "`.general_tabla WHERE tabla_nombre = 'tipo_ingreso' LIMIT 1");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql := IF(@tabla IS NULL, 'DO 0',
    CONCAT("INSERT INTO `", @db, "`.general_tabla_catalogo (catalogo_valor, catalogo_tablaid, catalogo_descripcion, catalogo_estado)
            SELECT n.valor, ", @tabla, ", n.descripcion, 'A'
              FROM (SELECT 'TIA' AS valor, 'Anticipo honorarios' AS descripcion
                    UNION ALL SELECT 'TIP', 'Pago personalizado') n
             WHERE NOT EXISTS (SELECT 1 FROM `", @db, "`.general_tabla_catalogo c WHERE c.catalogo_valor = n.valor)"));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql := IF(@tabla IS NULL, 'DO 0',
    CONCAT("UPDATE `", @db, "`.general_tabla_catalogo SET catalogo_descripcion = 'Pago honorarios', catalogo_estado = 'A'
             WHERE catalogo_valor = 'TIH' AND catalogo_tablaid = ", @tabla));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql := IF(@tabla IS NULL, 'DO 0',
    CONCAT("UPDATE `", @db, "`.general_tabla_catalogo SET catalogo_estado = 'I'
             WHERE catalogo_valor IN ('TIR', 'TIX') AND catalogo_tablaid = ", @tabla, " AND catalogo_estado = 'A'"));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Comprobación
SET @sql := CONCAT("SELECT COUNT(*) AS pagos, SUM(ingreso_aniomes IS NULL) AS sin_mes, MIN(ingreso_aniomes) AS primero, MAX(ingreso_aniomes) AS ultimo
                      FROM `", @db, "`.empleado_ingreso");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql := CONCAT("SELECT catalogo_valor, catalogo_descripcion, catalogo_estado FROM `", @db, "`.general_tabla_catalogo
                     WHERE catalogo_tablaid = ", COALESCE(@tabla, 0), " ORDER BY catalogo_valor");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Para deshacerla:
-- ALTER TABLE empleado_ingreso DROP KEY ix_ingreso_empleado_mes, DROP COLUMN ingreso_aniomes;
-- UPDATE general_tabla_catalogo SET catalogo_estado = 'A' WHERE catalogo_valor IN ('TIR', 'TIX');
-- DELETE FROM general_tabla_catalogo WHERE catalogo_valor IN ('TIA', 'TIP');  -- sólo si ningún pago los usa
