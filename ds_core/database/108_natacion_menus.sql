-- =====================================================================
-- 108 · Natación › Menú, acceso y permisos
-- =====================================================================
-- El menú lateral de Natación sale de seguridad_menu (menu_modulo =
-- 'natacion'), como el de Arena y League. Esta migración deja el menú
-- así:
--
--   1 Panel                 panel
--   2 Cobrar                cobroForm          la taquilla
--   3 Nadadores             nadadorList
--   4 Representantes        representanteList
--   5 Cursos                cursoList
--   6 Por cobrar            pendienteList      mensualidades con saldo
--   7 Caja ›                Ingresos (ingresoList), Egresos (egresoList)
--   8 Configuración ›       Piscinas y tarifas (piscinaList),
--                           Instructores (instructorList)
--
-- Da acceso al módulo a los roles 1 y 2 (seguridad_rol_modulo) y al rol 2
-- todos los permisos sobre sus pantallas. Los demás roles (Secretaria,
-- Profesor…) se configuran en Core › Permisos.
--
-- Sin identificadores fijos: cada opción se busca por su vista (los
-- grupos, por su nombre) y se crea si falta. Las que ya existen se ponen
-- en su sitio, nombre e icono, así que reconcilia un menú creado por un
-- borrador anterior. La vista pagoList del borrador pasa a ingresoList
-- conservando su menu_id y, con él, los permisos ya dados.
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

-- El borrador llamaba pagoList a la lista de ingresos
SET @sql := CONCAT("UPDATE `", @db, "`.seguridad_menu m
                       SET m.menu_vista = 'ingresoList'
                     WHERE m.menu_modulo = 'natacion' AND m.menu_vista = 'pagoList'
                       AND NOT EXISTS (SELECT 1 FROM (SELECT menu_id FROM `", @db, "`.seguridad_menu
                                                        WHERE menu_modulo = 'natacion' AND menu_vista = 'ingresoList') x)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Los dos grupos (menu_hijo = 'S', sin vista)
SET @sql := CONCAT("INSERT INTO `", @db, "`.seguridad_menu (menu_modulo, menu_nombre, menu_orden, menu_padreid, menu_hijo, menu_vista, menu_icono, menu_estado)
    SELECT 'natacion', g.nombre, g.orden, 0, 'S', '', g.icono, 'A'
      FROM (SELECT 'Caja' AS nombre, 7 AS orden, 'nav-icon fas fa-wallet' AS icono
            UNION ALL SELECT 'Configuración', 8, 'nav-icon fas fa-cogs') g
     WHERE NOT EXISTS (SELECT 1 FROM `", @db, "`.seguridad_menu m
                        WHERE m.menu_modulo = 'natacion' AND m.menu_hijo = 'S' AND m.menu_nombre = g.nombre)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql := CONCAT("SELECT menu_id INTO @grupo_caja FROM `", @db, "`.seguridad_menu
                     WHERE menu_modulo = 'natacion' AND menu_hijo = 'S' AND menu_nombre = 'Caja' LIMIT 1");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql := CONCAT("SELECT menu_id INTO @grupo_config FROM `", @db, "`.seguridad_menu
                     WHERE menu_modulo = 'natacion' AND menu_hijo = 'S' AND menu_nombre = 'Configuración' LIMIT 1");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Las pantallas: se crean las que faltan…
DROP TEMPORARY TABLE IF EXISTS tmp_dsn_menu;
CREATE TEMPORARY TABLE tmp_dsn_menu (
    vista  VARCHAR(60)  NOT NULL PRIMARY KEY,
    nombre VARCHAR(60)  NOT NULL,
    orden  INT          NOT NULL,
    padre  INT          NOT NULL,
    icono  VARCHAR(80)  NOT NULL
) ENGINE=MEMORY DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO tmp_dsn_menu VALUES
    ('panel',             'Panel',              1, 0,             'nav-icon fas fa-tachometer-alt'),
    ('cobroForm',         'Cobrar',             2, 0,             'nav-icon fas fa-cash-register'),
    ('nadadorList',       'Nadadores',          3, 0,             'nav-icon fas fa-swimmer'),
    ('representanteList', 'Representantes',     4, 0,             'nav-icon fas fa-user-friends'),
    ('cursoList',         'Cursos',             5, 0,             'nav-icon fas fa-chalkboard-teacher'),
    ('pendienteList',     'Por cobrar',         6, 0,             'nav-icon fas fa-hand-holding-usd'),
    ('ingresoList',       'Ingresos',           1, @grupo_caja,   'nav-icon fas fa-money-bill-wave'),
    ('egresoList',        'Egresos',            2, @grupo_caja,   'nav-icon fas fa-file-invoice-dollar'),
    ('piscinaList',       'Piscinas y tarifas', 1, @grupo_config, 'nav-icon fas fa-water'),
    ('instructorList',    'Instructores',       2, @grupo_config, 'nav-icon fas fa-user-tie');

SET @sql := CONCAT("INSERT INTO `", @db, "`.seguridad_menu (menu_modulo, menu_nombre, menu_orden, menu_padreid, menu_hijo, menu_vista, menu_icono, menu_estado)
    SELECT 'natacion', t.nombre, t.orden, t.padre, 'N', t.vista, t.icono, 'A'
      FROM tmp_dsn_menu t
     WHERE NOT EXISTS (SELECT 1 FROM `", @db, "`.seguridad_menu m WHERE m.menu_modulo = 'natacion' AND m.menu_vista = t.vista)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- …y todas quedan en su sitio
SET @sql := CONCAT("UPDATE `", @db, "`.seguridad_menu m JOIN tmp_dsn_menu t ON t.vista = m.menu_vista
                       SET m.menu_nombre = t.nombre, m.menu_orden = t.orden, m.menu_padreid = t.padre,
                           m.menu_hijo = 'N', m.menu_icono = t.icono, m.menu_estado = 'A'
                     WHERE m.menu_modulo = 'natacion'");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

DROP TEMPORARY TABLE IF EXISTS tmp_dsn_menu;

-- Acceso al módulo: roles 1 (superadministrador) y 2 (administrador)
SET @sql := CONCAT("INSERT INTO `", @db, "`.seguridad_rol_modulo (rolmod_rolid, rolmod_modulo, rolmod_estado)
    SELECT r.rol_id, 'natacion', 'A' FROM `", @db, "`.seguridad_rol r
     WHERE r.rol_id IN (1, 2)
       AND NOT EXISTS (SELECT 1 FROM `", @db, "`.seguridad_rol_modulo x WHERE x.rolmod_rolid = r.rol_id AND x.rolmod_modulo = 'natacion')");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Permisos del rol 2 sobre las pantallas de Natación (el 1 no los necesita;
-- los grupos no llevan permiso propio)
SET @sql := CONCAT("INSERT INTO `", @db, "`.seguridad_permiso (permiso_rolid, permiso_menuid, permiso_ver, permiso_crear, permiso_editar,
                                    permiso_eliminar, permiso_exportar, permiso_estado)
    SELECT 2, m.menu_id, 'S', 'S', 'S', 'S', 'S', 'A'
      FROM `", @db, "`.seguridad_menu m
     WHERE m.menu_modulo = 'natacion' AND m.menu_hijo = 'N'
       AND EXISTS (SELECT 1 FROM `", @db, "`.seguridad_rol WHERE rol_id = 2)
       AND NOT EXISTS (SELECT 1 FROM `", @db, "`.seguridad_permiso p WHERE p.permiso_rolid = 2 AND p.permiso_menuid = m.menu_id)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Comprobación
SET @sql := CONCAT("SELECT (SELECT GROUP_CONCAT(CONCAT(IF(menu_padreid > 0, '  › ', ''), menu_nombre)
                                           ORDER BY IF(menu_padreid > 0, (SELECT p.menu_orden FROM `", @db, "`.seguridad_menu p WHERE p.menu_id = s.menu_padreid), menu_orden),
                                                    menu_padreid > 0, menu_orden SEPARATOR ' · ')
                              FROM `", @db, "`.seguridad_menu s WHERE menu_modulo = 'natacion') AS menu,
                           (SELECT GROUP_CONCAT(rolmod_rolid ORDER BY rolmod_rolid) FROM `", @db, "`.seguridad_rol_modulo
                             WHERE rolmod_modulo = 'natacion' AND rolmod_estado = 'A') AS roles_con_acceso,
                           (SELECT COUNT(*) FROM `", @db, "`.seguridad_permiso p JOIN `", @db, "`.seguridad_menu m ON m.menu_id = p.permiso_menuid
                             WHERE m.menu_modulo = 'natacion' AND p.permiso_rolid = 2) AS permisos_rol_2");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Para deshacerla:
--   DELETE p FROM seguridad_permiso p JOIN seguridad_menu m ON m.menu_id = p.permiso_menuid WHERE m.menu_modulo = 'natacion';
--   DELETE FROM seguridad_menu WHERE menu_modulo = 'natacion';
--   DELETE FROM seguridad_rol_modulo WHERE rolmod_modulo = 'natacion';
