-- =====================================================================
-- 107 · Natación › Esquema base (piscinas, nadadores, cursos)
-- =====================================================================
-- QUE PROBLEMA RESUELVE
--
-- Champions administra también una piscina: cursos de natación con
-- mensualidad, uso libre de la piscina por mes y entradas sueltas. Es un
-- módulo nuevo, Natación (ds_natacion), con TABLAS PROPIAS (prefijo dsn_)
-- como Arena (dsa_) y League (dsl_): no toca las de Fútbol, así que sus
-- listados, reportes, Insights y facturas siguen igual. Quien hace fútbol y
-- natación tiene una ficha en cada módulo.
--
--
-- QUE HACE ESTA MIGRACION (entrega 1)
--
--   dsn_piscina        la piscina, en una sede (general_sede)
--   dsn_tarifa         sus precios: ENT entrada, MEN mensualidad de uso,
--                      INS inscripción
--   dsn_representante  el representante de un nadador menor
--   dsn_nadador        el nadador (o cliente adulto de la piscina)
--   dsn_instructor     los instructores; usuarioid los enlaza a su cuenta
--                      del sistema (para tomar asistencia, entrega 3)
--   dsn_curso          el curso: nivel, instructor, cupo, mensualidad
--   dsn_curso_horario  sus franjas: día de la semana, horas y carril
--   dsn_inscripcion    nadador en curso, desde/hasta: la base de la
--                      mensualidad del curso (entrega 2)
--
-- Los cobros, la caja, la asistencia, los honorarios, la inscripción en
-- línea y la facturación llegan en las migraciones siguientes.
--
-- SE PUEDE REPETIR: CREATE TABLE IF NOT EXISTS.
-- Como en la 094: la base de la escuela en @db antes de information_schema.
-- =====================================================================

SET NAMES utf8mb4;

SET @db := DATABASE();
SET @sql := IF(@db IS NULL OR @db = 'information_schema',
    'SELECT * FROM abra_primero_la_base_de_la_escuela',
    'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- La piscina
SET @sql := CONCAT("CREATE TABLE IF NOT EXISTS `", @db, "`.dsn_piscina (
    piscina_id            INT NOT NULL AUTO_INCREMENT,
    piscina_sedeid        INT NOT NULL COMMENT 'general_sede',
    piscina_nombre        VARCHAR(100) NOT NULL,
    piscina_tipo          VARCHAR(60)  NULL COMMENT 'Semiolímpica, recreativa…',
    piscina_carriles      TINYINT UNSIGNED NULL,
    piscina_capacidad     SMALLINT UNSIGNED NULL COMMENT 'Personas a la vez',
    piscina_horario_libre VARCHAR(200) NULL COMMENT 'Horario de nado libre, como texto',
    piscina_estado        CHAR(1) NOT NULL DEFAULT 'A' COMMENT 'A activa, I inactiva',
    piscina_creado        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (piscina_id),
    KEY ix_piscina_sede (piscina_sedeid),
    CONSTRAINT fk_dsn_piscina_sede FOREIGN KEY (piscina_sedeid) REFERENCES `", @db, "`.general_sede (sede_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Sus precios
SET @sql := CONCAT("CREATE TABLE IF NOT EXISTS `", @db, "`.dsn_tarifa (
    tarifa_id         INT NOT NULL AUTO_INCREMENT,
    tarifa_piscinaid  INT NOT NULL,
    tarifa_tipo       CHAR(3) NOT NULL COMMENT 'ENT entrada, MEN mensualidad de uso, INS inscripción',
    tarifa_nombre     VARCHAR(80) NOT NULL COMMENT 'Adulto, Niño, Tercera edad…',
    tarifa_valor      DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    tarifa_orden      SMALLINT NOT NULL DEFAULT 0,
    tarifa_estado     CHAR(1) NOT NULL DEFAULT 'A',
    PRIMARY KEY (tarifa_id),
    KEY ix_tarifa_piscina (tarifa_piscinaid, tarifa_tipo),
    CONSTRAINT fk_dsn_tarifa_piscina FOREIGN KEY (tarifa_piscinaid) REFERENCES `", @db, "`.dsn_piscina (piscina_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Representantes
SET @sql := CONCAT("CREATE TABLE IF NOT EXISTS `", @db, "`.dsn_representante (
    representante_id                 INT NOT NULL AUTO_INCREMENT,
    representante_tipoidentificacion CHAR(3) NOT NULL DEFAULT 'CED' COMMENT 'CED cédula, PAS pasaporte',
    representante_identificacion     VARCHAR(20) NOT NULL,
    representante_nombres            VARCHAR(100) NOT NULL,
    representante_apellidos          VARCHAR(100) NOT NULL,
    representante_parentesco         VARCHAR(40) NULL,
    representante_celular            VARCHAR(20) NULL,
    representante_correo             VARCHAR(120) NULL,
    representante_direccion          VARCHAR(200) NULL,
    representante_estado             CHAR(1) NOT NULL DEFAULT 'A',
    representante_creado             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (representante_id),
    UNIQUE KEY uq_dsn_representante_identificacion (representante_identificacion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Nadadores
SET @sql := CONCAT("CREATE TABLE IF NOT EXISTS `", @db, "`.dsn_nadador (
    nadador_id                 INT NOT NULL AUTO_INCREMENT,
    nadador_piscinaid          INT NOT NULL,
    nadador_tipoidentificacion CHAR(3) NOT NULL DEFAULT 'CED',
    nadador_identificacion     VARCHAR(20) NOT NULL,
    nadador_primernombre       VARCHAR(50) NOT NULL,
    nadador_segundonombre      VARCHAR(50) NULL,
    nadador_apellidopaterno    VARCHAR(50) NOT NULL,
    nadador_apellidomaterno    VARCHAR(50) NULL,
    nadador_fechanacimiento    DATE NULL,
    nadador_genero             CHAR(1) NULL COMMENT 'M, F',
    nadador_celular            VARCHAR(20) NULL,
    nadador_correo             VARCHAR(120) NULL,
    nadador_direccion          VARCHAR(200) NULL,
    nadador_representanteid    INT NULL COMMENT 'Vacío: adulto, se representa a sí mismo',
    nadador_nivel              CHAR(3) NOT NULL DEFAULT 'INI' COMMENT 'INI, PRI, INT, AVA, COM',
    nadador_condicion_medica   VARCHAR(500) NULL COMMENT 'Asma, epilepsia, alergias… lo que el instructor debe saber',
    nadador_emergencia_nombre  VARCHAR(100) NULL,
    nadador_emergencia_telefono VARCHAR(20) NULL,
    nadador_emergencia_parentesco VARCHAR(40) NULL,
    nadador_foto               VARCHAR(80) NULL,
    nadador_fechaingreso       DATE NULL,
    nadador_estado             CHAR(1) NOT NULL DEFAULT 'A' COMMENT 'A activo, I inactivo',
    nadador_creado             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (nadador_id),
    UNIQUE KEY uq_dsn_nadador_identificacion (nadador_identificacion),
    KEY ix_nadador_piscina (nadador_piscinaid, nadador_estado),
    KEY ix_nadador_representante (nadador_representanteid),
    CONSTRAINT fk_dsn_nadador_piscina FOREIGN KEY (nadador_piscinaid) REFERENCES `", @db, "`.dsn_piscina (piscina_id),
    CONSTRAINT fk_dsn_nadador_representante FOREIGN KEY (nadador_representanteid) REFERENCES `", @db, "`.dsn_representante (representante_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Instructores
SET @sql := CONCAT("CREATE TABLE IF NOT EXISTS `", @db, "`.dsn_instructor (
    instructor_id             INT NOT NULL AUTO_INCREMENT,
    instructor_sedeid         INT NOT NULL,
    instructor_identificacion VARCHAR(20) NOT NULL,
    instructor_nombre         VARCHAR(150) NOT NULL,
    instructor_celular        VARCHAR(20) NULL,
    instructor_correo         VARCHAR(120) NULL,
    instructor_especialidad   VARCHAR(100) NULL,
    instructor_honorarios     DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Mensuales: base de los honorarios (entrega 3)',
    instructor_usuarioid      INT NULL COMMENT 'seguridad_usuario: su cuenta, para tomar asistencia',
    instructor_fechaingreso   DATE NULL,
    instructor_estado         CHAR(1) NOT NULL DEFAULT 'A',
    instructor_creado         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (instructor_id),
    UNIQUE KEY uq_dsn_instructor_identificacion (instructor_identificacion),
    KEY ix_instructor_usuario (instructor_usuarioid),
    CONSTRAINT fk_dsn_instructor_sede FOREIGN KEY (instructor_sedeid) REFERENCES `", @db, "`.general_sede (sede_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Cursos
SET @sql := CONCAT("CREATE TABLE IF NOT EXISTS `", @db, "`.dsn_curso (
    curso_id            INT NOT NULL AUTO_INCREMENT,
    curso_piscinaid     INT NOT NULL,
    curso_nombre        VARCHAR(100) NOT NULL,
    curso_nivel         CHAR(3) NOT NULL DEFAULT 'INI',
    curso_instructorid  INT NULL,
    curso_cupo          SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0: sin límite',
    curso_valor_mensual DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    curso_edad_min      TINYINT UNSIGNED NULL,
    curso_edad_max      TINYINT UNSIGNED NULL,
    curso_descripcion   VARCHAR(300) NULL,
    curso_estado        CHAR(1) NOT NULL DEFAULT 'A',
    curso_creado        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (curso_id),
    KEY ix_curso_piscina (curso_piscinaid, curso_estado),
    KEY ix_curso_instructor (curso_instructorid),
    CONSTRAINT fk_dsn_curso_piscina FOREIGN KEY (curso_piscinaid) REFERENCES `", @db, "`.dsn_piscina (piscina_id),
    CONSTRAINT fk_dsn_curso_instructor FOREIGN KEY (curso_instructorid) REFERENCES `", @db, "`.dsn_instructor (instructor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Franjas del curso
SET @sql := CONCAT("CREATE TABLE IF NOT EXISTS `", @db, "`.dsn_curso_horario (
    horario_id          INT NOT NULL AUTO_INCREMENT,
    horario_cursoid     INT NOT NULL,
    horario_dia         TINYINT UNSIGNED NOT NULL COMMENT '1 lunes … 7 domingo',
    horario_hora_inicio TIME NOT NULL,
    horario_hora_fin    TIME NOT NULL,
    horario_carril      VARCHAR(20) NULL,
    PRIMARY KEY (horario_id),
    KEY ix_horario_curso (horario_cursoid),
    CONSTRAINT fk_dsn_horario_curso FOREIGN KEY (horario_cursoid) REFERENCES `", @db, "`.dsn_curso (curso_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Nadadores en cursos
SET @sql := CONCAT("CREATE TABLE IF NOT EXISTS `", @db, "`.dsn_inscripcion (
    inscripcion_id        INT NOT NULL AUTO_INCREMENT,
    inscripcion_cursoid   INT NOT NULL,
    inscripcion_nadadorid INT NOT NULL,
    inscripcion_desde     DATE NOT NULL COMMENT 'Primer día: desde su mes se cobra la mensualidad',
    inscripcion_hasta     DATE NULL COMMENT 'Último día, al retirarse',
    inscripcion_estado    CHAR(1) NOT NULL DEFAULT 'A' COMMENT 'A activa, R retirada',
    inscripcion_creado    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (inscripcion_id),
    KEY ix_inscripcion_curso (inscripcion_cursoid, inscripcion_estado),
    KEY ix_inscripcion_nadador (inscripcion_nadadorid, inscripcion_estado),
    CONSTRAINT fk_dsn_inscripcion_curso FOREIGN KEY (inscripcion_cursoid) REFERENCES `", @db, "`.dsn_curso (curso_id),
    CONSTRAINT fk_dsn_inscripcion_nadador FOREIGN KEY (inscripcion_nadadorid) REFERENCES `", @db, "`.dsn_nadador (nadador_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Comprobación
SET @sql := CONCAT("SELECT GROUP_CONCAT(TABLE_NAME ORDER BY TABLE_NAME SEPARATOR ', ') AS tablas_natacion
                      FROM information_schema.TABLES WHERE TABLE_SCHEMA = '", @db, "' AND TABLE_NAME LIKE 'dsn\\_%'");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Para deshacerla (sin datos):
--   DROP TABLE dsn_inscripcion, dsn_curso_horario, dsn_curso, dsn_instructor,
--              dsn_nadador, dsn_representante, dsn_tarifa, dsn_piscina;
