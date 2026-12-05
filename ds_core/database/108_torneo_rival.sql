-- =====================================================================
-- 108 · Rivales de la convocatoria: la lista que se va llenando sola
-- =====================================================================
-- En Torneos › Equipos › Convocatoria el «Equipo contrario» se escribia a
-- mano cada vez. Ahora se elige de una lista, y un rival que no esta se
-- guarda al generar la convocatoria para elegirlo la proxima vez.
--
-- POR QUE UNA TABLA NUEVA Y NO dsl_equipo
--   dsl_equipo es del modulo Liga (ds_league): equipos inscritos en una
--   liga que organiza la escuela, con RUC, contacto y escudo. Un rival de
--   un partido es solo un nombre. Atar Futbol a una tabla de otro modulo
--   haria que cambiar uno rompa el otro.
--
-- SIN DUPLICADOS «Club Norte» / «club norte» / «Clúb Norte»
--   La clave unica va sobre el nombre con la intercalacion de la tabla
--   (utf8mb4_0900_ai_ci: sin distinguir mayusculas ni tildes). El codigo
--   guarda con INSERT ... ON DUPLICATE KEY UPDATE, que suma el uso al que ya
--   existe en vez de crear otro.
--
-- rival_ultimo_torneoid / rival_ultimo: para ofrecer primero los rivales
-- del mismo torneo y los usados hace poco.
-- rival_estado: 'A' en la lista, 'I' quitado (un nombre mal escrito). Si se
-- vuelve a usar, se reactiva.
--
-- IDEMPOTENTE: se puede ejecutar mas de una vez sin efectos.
-- =====================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS torneo_rival (
    rival_id               INT AUTO_INCREMENT PRIMARY KEY,
    rival_nombre           VARCHAR(60)  NOT NULL,
    rival_usos             INT UNSIGNED NOT NULL DEFAULT 0,
    rival_ultimo_torneoid  INT          NULL,
    rival_ultimo           DATETIME     NULL,
    rival_estado           CHAR(1)      NOT NULL DEFAULT 'A',
    rival_usuarioid        INT          NULL,
    rival_fecharegistro    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_torneo_rival_nombre (rival_nombre),
    KEY ix_torneo_rival_orden (rival_estado, rival_ultimo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Comprobacion.
SELECT (SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'torneo_rival') AS tabla,
       (SELECT COUNT(*) FROM torneo_rival WHERE rival_estado = 'A')       AS rivales,
       IF((SELECT COUNT(*) FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'torneo_rival'
              AND INDEX_NAME = 'uk_torneo_rival_nombre') > 0, 'OK', 'REVISAR') AS estado;
