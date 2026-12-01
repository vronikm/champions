-- =====================================================================
-- 109 · Natación › Cobros, planes de uso, egresos y auditoría
-- =====================================================================
-- Ejecutar después de 107_natacion_esquema.sql y 108_natacion_menus.sql.
--
-- QUE PROBLEMA RESUELVE
--
-- La piscina cobra cuatro cosas:
--
--   ENT  la entrada suelta (nado por un día). Se vende en taquilla, por
--        cantidad, también a quien no tiene ficha: «3 entradas de Niño».
--   MEN  la mensualidad por USO de la piscina (nado libre). El nadador
--        tiene un PLAN (dsn_plan) desde un mes: cada mes desde entonces
--        se le debe, como la pensión de Fútbol.
--   CUR  la mensualidad del CURSO. La debe cada mes de su inscripción
--        (dsn_inscripcion), al valor congelado al inscribirse.
--   INS  la inscripción (matrícula), un cobro único por tarifa.
--
-- Una mensualidad se puede pagar en ABONOS: lo que se debe de un mes es
-- su valor menos lo cobrado (no anulado) para ese mes. No hay tabla de
-- deudas: se calcula de las inscripciones y los planes, así que no hay
-- un proceso mensual que olvidar ni deudas que se desincronicen.
--
-- Cada cobro es un RECIBO numerado (dsn_recibo) con sus líneas
-- (dsn_pago). Un recibo no se edita: se anula con motivo y queda para
-- la auditoría. Igual los egresos.
--
--
-- LO QUE HABÍA ANTES (borrador del 2026-11-29)
--
-- Un borrador de esta migración creó dsn_pago (una fila por cobro, sin
-- recibo ni abonos) y dsn_egreso (sin anulación). Si se aplicó y las
-- tablas están VACÍAS, se reemplazan. Si tienen filas, la migración se
-- detiene sin tocar nada: hay que revisarlas a mano.
--
-- SE PUEDE REPETIR.
-- Como en la 094: la base de la escuela en @db.
-- =====================================================================

SET NAMES utf8mb4;

SET @db := DATABASE();
SET @sql := IF(@db IS NULL OR @db = 'information_schema',
    'SELECT * FROM abra_primero_la_base_de_la_escuela',
    'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------
-- 1. El borrador anterior, si está y vacío, se retira
-- ---------------------------------------------------------------------
SET @pago_borrador := (SELECT COUNT(*) FROM information_schema.COLUMNS
                        WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'dsn_pago' AND COLUMN_NAME = 'pago_forma');
SET @egreso_borrador := (SELECT COUNT(*) FROM information_schema.TABLES
                          WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'dsn_egreso')
                      - (SELECT COUNT(*) FROM information_schema.COLUMNS
                          WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'dsn_egreso' AND COLUMN_NAME = 'egreso_anulado_motivo');

SET @filas_pago := 0;
SET @sql := IF(@pago_borrador = 1, CONCAT('SELECT COUNT(*) INTO @filas_pago FROM `', @db, '`.dsn_pago'), 'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @filas_egreso := 0;
SET @sql := IF(@egreso_borrador = 1, CONCAT('SELECT COUNT(*) INTO @filas_egreso FROM `', @db, '`.dsn_egreso'), 'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Con filas: se detiene aquí (la tabla inexistente hace fallar el script).
SET @sql := IF(@filas_pago > 0 OR @filas_egreso > 0,
    'SELECT * FROM el_borrador_de_dsn_pago_o_dsn_egreso_tiene_filas_revise_a_mano',
    'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql := IF(@pago_borrador = 1, CONCAT('DROP TABLE `', @db, '`.dsn_pago'), 'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := IF(@egreso_borrador = 1, CONCAT('DROP TABLE `', @db, '`.dsn_egreso'), 'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------
-- 2. La inscripción congela su mensualidad y sabe quién la hizo
-- ---------------------------------------------------------------------
-- El valor del curso puede cambiar; lo que debe cada inscrito es lo que
-- se pactó al inscribirlo (también una beca o un descuento).
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'dsn_inscripcion' AND COLUMN_NAME = 'inscripcion_valor') = 0,
    CONCAT('ALTER TABLE `', @db, '`.dsn_inscripcion
              ADD COLUMN inscripcion_valor DECIMAL(10,2) NOT NULL DEFAULT 0.00
                  COMMENT ''Mensualidad pactada al inscribir'' AFTER inscripcion_hasta,
              ADD COLUMN inscripcion_usuarioid INT NULL AFTER inscripcion_estado'),
    'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------
-- 3. Plan de uso mensual de la piscina (nado libre)
-- ---------------------------------------------------------------------
SET @sql := CONCAT("CREATE TABLE IF NOT EXISTS `", @db, "`.dsn_plan (
    plan_id         INT NOT NULL AUTO_INCREMENT,
    plan_nadadorid  INT NOT NULL,
    plan_tarifaid   INT NOT NULL COMMENT 'dsn_tarifa de tipo MEN',
    plan_nombre     VARCHAR(80) NOT NULL COMMENT 'Copia del nombre de la tarifa al asignarlo',
    plan_valor      DECIMAL(10,2) NOT NULL COMMENT 'Mensualidad pactada',
    plan_desde      DATE NOT NULL COMMENT 'Desde su mes se debe la mensualidad',
    plan_hasta      DATE NULL COMMENT 'Último día, al finalizarlo',
    plan_estado     CHAR(1) NOT NULL DEFAULT 'A' COMMENT 'A activo, F finalizado',
    plan_usuarioid  INT NULL,
    plan_creado     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (plan_id),
    KEY ix_dsn_plan_nadador (plan_nadadorid, plan_estado),
    CONSTRAINT fk_dsn_plan_nadador FOREIGN KEY (plan_nadadorid) REFERENCES `", @db, "`.dsn_nadador (nadador_id),
    CONSTRAINT fk_dsn_plan_tarifa  FOREIGN KEY (plan_tarifaid)  REFERENCES `", @db, "`.dsn_tarifa (tarifa_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------
-- 4. Recibo: la cabecera de cada cobro
-- ---------------------------------------------------------------------
SET @sql := CONCAT("CREATE TABLE IF NOT EXISTS `", @db, "`.dsn_recibo (
    recibo_id                INT NOT NULL AUTO_INCREMENT,
    recibo_numero            INT NOT NULL COMMENT 'Secuencial del módulo',
    recibo_piscinaid         INT NOT NULL,
    recibo_nadadorid         INT NULL COMMENT 'Vacío: visitante sin ficha (sólo entradas)',
    recibo_cliente           VARCHAR(150) NULL COMMENT 'Nombre del visitante, opcional',
    recibo_fecha             DATE NOT NULL,
    recibo_forma             CHAR(3) NOT NULL DEFAULT 'EFE' COMMENT 'EFE, TRA, DEP, TAR',
    recibo_referencia        VARCHAR(60) NULL COMMENT 'Nº de transferencia, depósito o voucher',
    recibo_total             DECIMAL(10,2) NOT NULL,
    recibo_observacion       VARCHAR(300) NULL,
    recibo_estado            CHAR(1) NOT NULL DEFAULT 'C' COMMENT 'C cobrado, A anulado',
    recibo_usuarioid         INT NULL,
    recibo_creado            TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    recibo_anulado_usuarioid INT NULL,
    recibo_anulado_fecha     DATETIME NULL,
    recibo_anulado_motivo    VARCHAR(250) NULL,
    PRIMARY KEY (recibo_id),
    UNIQUE KEY uq_dsn_recibo_numero (recibo_numero),
    KEY ix_dsn_recibo_fecha (recibo_fecha, recibo_estado),
    KEY ix_dsn_recibo_piscina (recibo_piscinaid, recibo_fecha),
    KEY ix_dsn_recibo_nadador (recibo_nadadorid),
    CONSTRAINT fk_dsn_recibo_piscina FOREIGN KEY (recibo_piscinaid) REFERENCES `", @db, "`.dsn_piscina (piscina_id),
    CONSTRAINT fk_dsn_recibo_nadador FOREIGN KEY (recibo_nadadorid) REFERENCES `", @db, "`.dsn_nadador (nadador_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------
-- 5. Líneas del recibo
-- ---------------------------------------------------------------------
SET @sql := CONCAT("CREATE TABLE IF NOT EXISTS `", @db, "`.dsn_pago (
    pago_id             INT NOT NULL AUTO_INCREMENT,
    pago_reciboid       INT NOT NULL,
    pago_tipo           CHAR(3) NOT NULL COMMENT 'ENT entrada, MEN uso mensual, CUR curso, INS inscripción',
    pago_nadadorid      INT NULL,
    pago_tarifaid       INT NULL COMMENT 'ENT e INS',
    pago_planid         INT NULL COMMENT 'MEN',
    pago_inscripcionid  INT NULL COMMENT 'CUR',
    pago_periodo        CHAR(7) NULL COMMENT 'AAAA-MM de la mensualidad (MEN, CUR)',
    pago_cantidad       SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    pago_valor_unitario DECIMAL(10,2) NOT NULL,
    pago_valor          DECIMAL(10,2) NOT NULL COMMENT 'Total de la línea (abono, si es parcial)',
    pago_descripcion    VARCHAR(200) NOT NULL,
    pago_estado         CHAR(1) NOT NULL DEFAULT 'C' COMMENT 'El del recibo: C cobrado, A anulado',
    PRIMARY KEY (pago_id),
    KEY ix_dsn_pago_recibo (pago_reciboid),
    KEY ix_dsn_pago_inscripcion (pago_inscripcionid, pago_periodo, pago_estado),
    KEY ix_dsn_pago_plan (pago_planid, pago_periodo, pago_estado),
    KEY ix_dsn_pago_nadador (pago_nadadorid, pago_tipo),
    CONSTRAINT fk_dsn_pago_recibo      FOREIGN KEY (pago_reciboid)      REFERENCES `", @db, "`.dsn_recibo (recibo_id),
    CONSTRAINT fk_dsn_pago_nadador     FOREIGN KEY (pago_nadadorid)     REFERENCES `", @db, "`.dsn_nadador (nadador_id),
    CONSTRAINT fk_dsn_pago_tarifa      FOREIGN KEY (pago_tarifaid)      REFERENCES `", @db, "`.dsn_tarifa (tarifa_id),
    CONSTRAINT fk_dsn_pago_plan        FOREIGN KEY (pago_planid)        REFERENCES `", @db, "`.dsn_plan (plan_id),
    CONSTRAINT fk_dsn_pago_inscripcion FOREIGN KEY (pago_inscripcionid) REFERENCES `", @db, "`.dsn_inscripcion (inscripcion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------
-- 6. Egresos de la piscina
-- ---------------------------------------------------------------------
SET @sql := CONCAT("CREATE TABLE IF NOT EXISTS `", @db, "`.dsn_egreso (
    egreso_id                INT NOT NULL AUTO_INCREMENT,
    egreso_piscinaid         INT NOT NULL,
    egreso_fecha             DATE NOT NULL,
    egreso_categoria         CHAR(3) NOT NULL COMMENT 'MAN, QUI, SER, HON, SUE, INS, ARR, OTR',
    egreso_concepto          VARCHAR(160) NOT NULL,
    egreso_beneficiario      VARCHAR(150) NULL COMMENT 'Proveedor o persona que recibe el pago',
    egreso_comprobante       VARCHAR(60) NULL COMMENT 'Nº de factura o nota de venta',
    egreso_valor             DECIMAL(10,2) NOT NULL,
    egreso_forma             CHAR(3) NOT NULL DEFAULT 'EFE',
    egreso_referencia        VARCHAR(60) NULL,
    egreso_observacion       VARCHAR(300) NULL,
    egreso_estado            CHAR(1) NOT NULL DEFAULT 'C' COMMENT 'C registrado, A anulado',
    egreso_usuarioid         INT NULL,
    egreso_creado            TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    egreso_anulado_usuarioid INT NULL,
    egreso_anulado_fecha     DATETIME NULL,
    egreso_anulado_motivo    VARCHAR(250) NULL,
    PRIMARY KEY (egreso_id),
    KEY ix_dsn_egreso_fecha (egreso_fecha, egreso_estado),
    KEY ix_dsn_egreso_piscina (egreso_piscinaid, egreso_fecha),
    CONSTRAINT fk_dsn_egreso_piscina FOREIGN KEY (egreso_piscinaid) REFERENCES `", @db, "`.dsn_piscina (piscina_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------
-- 7. Auditoría (como dsl_auditoria de League)
-- ---------------------------------------------------------------------
-- Quién creó, cambió o anuló qué, con el antes y el después. Datos de
-- menores y dinero: la LOPDP pide poder contestar «quién tocó esto».
SET @sql := CONCAT("CREATE TABLE IF NOT EXISTS `", @db, "`.dsn_auditoria (
    audit_id        BIGINT NOT NULL AUTO_INCREMENT,
    audit_entidad   VARCHAR(30) NOT NULL,
    audit_entidadid INT NOT NULL,
    audit_accion    VARCHAR(20) NOT NULL,
    audit_usuarioid INT NULL,
    audit_usuario   VARCHAR(50) NOT NULL DEFAULT '',
    audit_ip        VARBINARY(16) NULL,
    audit_antes     JSON NULL,
    audit_despues   JSON NULL,
    audit_nota      VARCHAR(250) NOT NULL DEFAULT '',
    audit_fecha     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (audit_id),
    KEY ix_dsn_audit_ent (audit_entidad, audit_entidadid, audit_fecha),
    KEY ix_dsn_audit_user (audit_usuarioid, audit_fecha),
    KEY ix_dsn_audit_fecha (audit_fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Comprobación
SET @sql := CONCAT("SELECT GROUP_CONCAT(TABLE_NAME ORDER BY TABLE_NAME SEPARATOR ', ') AS tablas_natacion
                      FROM information_schema.TABLES WHERE TABLE_SCHEMA = '", @db, "' AND TABLE_NAME LIKE 'dsn\\_%'");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Para deshacerla (sin datos):
--   DROP TABLE dsn_auditoria, dsn_pago, dsn_recibo, dsn_egreso, dsn_plan;
--   ALTER TABLE dsn_inscripcion DROP COLUMN inscripcion_valor, DROP COLUMN inscripcion_usuarioid;
