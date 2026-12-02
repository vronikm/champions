<?php

namespace natacion\controllers;

use PDO;

/**
 * DigiSports Natación: la piscina, sus tarifas, los nadadores con sus
 * representantes, los instructores, los cursos con su horario, las
 * inscripciones y los planes de uso mensual.
 *
 * La caja (cobros, recibos, egresos, lo pendiente) vive en cajaController,
 * que hereda de ésta los accesos a datos, el alcance por sede y la
 * auditoría.
 *
 *
 * ALCANCE POR SEDE
 *
 * Cada piscina está en una sede (general_sede), y un usuario sólo ve las
 * sedes que tiene asignadas (sedes_de_la_sesion, Core › Usuarios). Todo lo
 * que cuelga de una piscina —nadadores, cursos, recibos, egresos— se lee
 * y se escribe con esa condición: pedir por id un registro de otra sede
 * responde «no existe», igual que si no existiera (sin IDOR).
 *
 *
 * ESCRITURAS
 *
 * Cada operación comprueba su permiso (crear / editar / eliminar sobre la
 * pantalla de la que cuelga), valida en el servidor todo lo que llega,
 * escribe en transacción y deja constancia en dsn_auditoria con el antes y
 * el después. Los mensajes de error no cuentan detalles internos: el
 * detalle técnico va al registro de errores del servidor.
 */
class natacionController
{
    /*======================================================================
      Acceso a datos
      ====================================================================*/

    protected function con(): ?PDO
    {
        return seguridad_conexion();
    }

    protected function filas(string $sql, array $params = []): array
    {
        try {
            $con = $this->con();
            if ($con === null) return [];
            $st = $con->prepare($sql);
            $st->execute($params);
            return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            $this->registrarError('consulta', $e);
            return [];
        }
    }

    protected function fila(string $sql, array $params = []): ?array
    {
        return $this->filas($sql, $params)[0] ?? null;
    }

    protected function escalar(string $sql, array $params = [])
    {
        try {
            $con = $this->con();
            if ($con === null) return 0;
            $st = $con->prepare($sql);
            $st->execute($params);
            $f = $st->fetch(PDO::FETCH_NUM);
            return $f === false ? 0 : $f[0];
        } catch (\Throwable $e) {
            $this->registrarError('consulta', $e);
            return 0;
        }
    }

    /** Ejecuta una escritura dentro de una transacción ya abierta. */
    protected function ejecutar(PDO $con, string $sql, array $params = []): int
    {
        $st = $con->prepare($sql);
        $st->execute($params);
        return $st->rowCount();
    }

    protected function registrarError(string $donde, \Throwable $e): void
    {
        error_log('[DigiSports Natación] ' . $donde . ': ' . $e->getMessage());
    }

    /*======================================================================
      Respuestas
      ====================================================================*/

    public function alerta(string $tipo, string $titulo, string $texto, string $icono = 'success', string $url = ''): string
    {
        $a = ['tipo' => $tipo, 'titulo' => $titulo, 'texto' => $texto, 'icono' => $icono];
        if ($url !== '') $a['url'] = $url;
        return json_encode($a, JSON_UNESCAPED_UNICODE);
    }

    protected function error(string $titulo, string $texto): string
    {
        return $this->alerta('simple', $titulo, $texto, 'error');
    }

    protected function sinPermiso(string $que): string
    {
        return $this->alerta('simple', 'Acceso denegado', 'Su rol no tiene permiso para ' . $que . '.', 'error');
    }

    protected function json(array $datos): string
    {
        return json_encode($datos, JSON_UNESCAPED_UNICODE);
    }

    /*======================================================================
      Lectura y validación de lo que llega
      ====================================================================*/

    /** Texto del POST: sin espacios sobrantes, sin etiquetas y con tope. */
    protected function texto(string $campo, int $max = 200): string
    {
        $v = trim(strip_tags((string)($_POST[$campo] ?? '')));
        $v = preg_replace('/\s+/u', ' ', $v) ?? '';
        return mb_substr($v, 0, $max);
    }

    protected function entero(string $campo): int
    {
        return (int)filter_var($_POST[$campo] ?? 0, FILTER_VALIDATE_INT, ['options' => ['default' => 0]]);
    }

    /** Valor monetario: acepta coma decimal; -1 si no es un número. */
    protected function dinero($valor): float
    {
        $v = str_replace([',', '$', ' '], ['.', '', ''], trim((string)$valor));
        if ($v === '' || !is_numeric($v)) return -1.0;
        return round((float)$v, 2);
    }

    protected static function fechaValida(string $f): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) return false;
        [$a, $m, $d] = array_map('intval', explode('-', $f));
        return checkdate($m, $d, $a) && $a >= 1900 && $a <= 2100;
    }

    protected static function horaValida(string $h): bool
    {
        return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $h);
    }

    protected static function opcion(string $valor, array $permitidos, string $omision): string
    {
        return array_key_exists($valor, $permitidos) ? $valor : $omision;
    }

    /** Motivo del rechazo de una identificación, o '' si vale. */
    protected function motivoIdentificacion(string $tipo, string $identificacion): string
    {
        if ($identificacion === '') {
            return 'Escriba el número de identificación.';
        }
        if ($tipo === 'CED') {
            return sri_cedula_valida($identificacion) ? '' : 'La cédula ' . $identificacion . ' no es válida: revise los diez dígitos.';
        }
        return preg_match('/^[A-Za-z0-9-]{5,20}$/', $identificacion) ? '' : 'El pasaporte debe tener de 5 a 20 letras o números.';
    }

    protected static function celularValido(string $c): bool
    {
        return $c === '' || (bool)preg_match('/^\+?\d{7,15}$/', $c);
    }

    protected static function correoValido(string $c): bool
    {
        return $c === '' || filter_var($c, FILTER_VALIDATE_EMAIL) !== false;
    }

    protected function celular(string $campo): string
    {
        return preg_replace('/[\s().-]/', '', $this->texto($campo, 20)) ?? '';
    }

    /** Años cumplidos a una fecha (hoy, si no se indica). */
    public static function edad(?string $nacimiento, ?string $a = null): ?int
    {
        if (!$nacimiento || !self::fechaValida(substr($nacimiento, 0, 10))) return null;
        try {
            return (new \DateTime(substr($nacimiento, 0, 10)))->diff(new \DateTime($a ?? 'today'))->y;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function e($v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }

    public static function dinero2($v): string
    {
        return '$' . number_format((float)$v, 2);
    }

    /** «2026-11» → «noviembre 2026». */
    public static function mesTexto(string $periodo): string
    {
        static $meses = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
                         'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        if (!preg_match('/^(\d{4})-(\d{2})$/', $periodo, $m)) return $periodo;
        return ($meses[(int)$m[2]] ?? $m[2]) . ' ' . $m[1];
    }

    /*======================================================================
      Alcance por sede
      ====================================================================*/

    /** Condición SQL: la piscina de la columna está en las sedes del usuario. */
    protected function sqlPiscina(string $columna): string
    {
        $sedes = sql_sedes_de_la_sesion('piscina_sedeid');
        if ($sedes === '1 = 1') return '1 = 1';
        return $columna . ' IN (SELECT piscina_id FROM dsn_piscina WHERE ' . $sedes . ')';
    }

    protected function piscinaPermitida(int $id, bool $soloActiva = false): bool
    {
        if ($id <= 0) return false;
        return (int)$this->escalar(
            "SELECT COUNT(*) FROM dsn_piscina WHERE piscina_id = :id AND " . $this->sqlPiscina('piscina_id')
            . ($soloActiva ? " AND piscina_estado = 'A'" : ''),
            [':id' => $id]
        ) === 1;
    }

    /*======================================================================
      Auditoría
      ====================================================================*/

    protected function auditar(PDO $con, string $entidad, int $id, string $accion,
                               ?array $antes = null, ?array $despues = null, string $nota = ''): void
    {
        $this->ejecutar($con,
            "INSERT INTO dsn_auditoria (audit_entidad, audit_entidadid, audit_accion, audit_usuarioid, audit_usuario,
                                        audit_ip, audit_antes, audit_despues, audit_nota)
             VALUES (:e, :id, :a, :u, :us, :ip, :antes, :despues, :nota)",
            [
                ':e' => $entidad, ':id' => $id, ':a' => $accion,
                ':u' => usuario_actual_id() ?: null,
                ':us' => mb_substr((string)($_SESSION['usuario'] ?? ''), 0, 50),
                ':ip' => intentos_ip_binaria(),
                ':antes' => $antes === null ? null : json_encode($antes, JSON_UNESCAPED_UNICODE),
                ':despues' => $despues === null ? null : json_encode($despues, JSON_UNESCAPED_UNICODE),
                ':nota' => mb_substr($nota, 0, 250),
            ]
        );
    }

    /**
     * Ejecuta $trabajo en una transacción. Devuelve lo que devuelva, o el
     * error genérico si algo falla (el detalle va al registro del servidor).
     */
    protected function enTransaccion(callable $trabajo, string $errorTitulo, string $errorTexto): string
    {
        $con = $this->con();
        if ($con === null) {
            return $this->error('Sin conexión', 'No fue posible conectar con la base de datos. Inténtelo en unos minutos.');
        }
        try {
            $con->beginTransaction();
            $respuesta = $trabajo($con);
            if ($con->inTransaction()) $con->commit();
            return $respuesta;
        } catch (\Throwable $e) {
            if ($con->inTransaction()) $con->rollBack();
            if ($e instanceof ErrorNegocio) {
                return $this->alerta('simple', $e->titulo, $e->getMessage(), $e->icono);
            }
            $this->registrarError($errorTitulo, $e);
            if ($e instanceof \PDOException && ($e->errorInfo[1] ?? 0) === 1062) {
                return $this->error($errorTitulo, 'Ya existe un registro con esos datos (identificación o nombre repetido).');
            }
            return $this->error($errorTitulo, $errorTexto);
        }
    }

    /*======================================================================
      Sedes y piscinas
      ====================================================================*/

    /** Sedes activas del usuario, para el alta de una piscina o un instructor. */
    public function sedes(int $actual = 0): array
    {
        return $this->filas(
            "SELECT sede_id, sede_nombre FROM general_sede
              WHERE " . sql_sede_activa('sede_id', $actual) . " AND " . sql_sedes_de_la_sesion('sede_id') . "
              ORDER BY sede_nombre"
        );
    }

    public function piscinas(bool $soloActivas = false): array
    {
        return $this->filas(
            "SELECT p.*, s.sede_nombre,
                    (SELECT COUNT(*) FROM dsn_curso c WHERE c.curso_piscinaid = p.piscina_id AND c.curso_estado = 'A') AS cursos,
                    (SELECT COUNT(*) FROM dsn_nadador n WHERE n.nadador_piscinaid = p.piscina_id AND n.nadador_estado = 'A') AS nadadores,
                    (SELECT COUNT(*) FROM dsn_tarifa t WHERE t.tarifa_piscinaid = p.piscina_id AND t.tarifa_estado = 'A') AS tarifas
               FROM dsn_piscina p
               LEFT JOIN general_sede s ON s.sede_id = p.piscina_sedeid
              WHERE " . $this->sqlPiscina('p.piscina_id')
              . ($soloActivas ? " AND p.piscina_estado = 'A'" : '') . "
              ORDER BY p.piscina_estado = 'A' DESC, s.sede_nombre, p.piscina_nombre"
        );
    }

    public function piscina(int $id): ?array
    {
        return $this->fila(
            "SELECT p.*, s.sede_nombre FROM dsn_piscina p LEFT JOIN general_sede s ON s.sede_id = p.piscina_sedeid
              WHERE p.piscina_id = :id AND " . $this->sqlPiscina('p.piscina_id'),
            [':id' => $id]
        );
    }

    public function guardarPiscina(): string
    {
        $id = $this->entero('piscina_id');
        if (!($id > 0 ? puede_editar('piscinaList') : puede_crear('piscinaList'))) {
            return $this->sinPermiso($id > 0 ? 'modificar piscinas' : 'crear piscinas');
        }

        $antes = null;
        if ($id > 0) {
            $antes = $this->piscina($id);
            if (!$antes) return $this->error('Piscina no encontrada', 'La piscina no existe o no pertenece a sus sedes.');
        }

        $d = [
            ':s'   => $this->entero('piscina_sedeid'),
            ':n'   => $this->texto('piscina_nombre', 100),
            ':t'   => $this->texto('piscina_tipo', 60) ?: null,
            ':car' => $this->entero('piscina_carriles') ?: null,
            ':cap' => $this->entero('piscina_capacidad') ?: null,
            ':h'   => $this->texto('piscina_horario_libre', 200) ?: null,
            ':e'   => ($_POST['piscina_estado'] ?? 'A') === 'I' ? 'I' : 'A',
        ];

        if ($d[':n'] === '') return $this->error('Faltan datos', 'Escriba el nombre de la piscina.');
        if (!in_array($d[':s'], array_map('intval', array_column($this->sedes((int)($antes['piscina_sedeid'] ?? 0)), 'sede_id')), true)) {
            return $this->error('Sede no válida', 'Elija una de sus sedes activas.');
        }
        if (($d[':car'] ?? 0) < 0 || ($d[':car'] ?? 0) > 20) return $this->error('Carriles', 'Indique entre 1 y 20 carriles, o déjelo vacío.');
        if (($d[':cap'] ?? 0) < 0 || ($d[':cap'] ?? 0) > 2000) return $this->error('Capacidad', 'La capacidad debe estar entre 1 y 2000 personas.');

        return $this->enTransaccion(function (PDO $con) use ($id, $d, $antes) {
            if ($id > 0) {
                $this->ejecutar($con,
                    "UPDATE dsn_piscina SET piscina_sedeid = :s, piscina_nombre = :n, piscina_tipo = :t, piscina_carriles = :car,
                            piscina_capacidad = :cap, piscina_horario_libre = :h, piscina_estado = :e
                      WHERE piscina_id = :id", $d + [':id' => $id]);
                $this->auditar($con, 'piscina', $id, 'editar', $antes, $d);
                return $this->alerta('redireccionar', 'Piscina actualizada', 'Los datos de la piscina se guardaron.', 'success', APP_URL . 'piscinaForm/?id=' . $id);
            }
            $this->ejecutar($con,
                "INSERT INTO dsn_piscina (piscina_sedeid, piscina_nombre, piscina_tipo, piscina_carriles, piscina_capacidad, piscina_horario_libre, piscina_estado)
                 VALUES (:s, :n, :t, :car, :cap, :h, :e)", $d);
            $nuevo = (int)$con->lastInsertId();
            $this->auditar($con, 'piscina', $nuevo, 'crear', null, $d);
            return $this->alerta('redireccionar', 'Piscina creada', 'Ahora registre sus tarifas: entrada, uso mensual e inscripción.', 'success', APP_URL . 'piscinaForm/?id=' . $nuevo);
        }, 'No se guardó la piscina', 'Revise los datos e inténtelo otra vez.');
    }

    /*======================================================================
      Tarifas
      ====================================================================*/

    public function tarifas(int $piscinaId, string $tipo = '', bool $soloActivas = true): array
    {
        $p = [':p' => $piscinaId];
        $sql = "SELECT t.* FROM dsn_tarifa t WHERE t.tarifa_piscinaid = :p AND " . $this->sqlPiscina('t.tarifa_piscinaid');
        if ($tipo !== '') { $sql .= " AND t.tarifa_tipo = :t"; $p[':t'] = $tipo; }
        if ($soloActivas) $sql .= " AND t.tarifa_estado = 'A'";
        return $this->filas($sql . " ORDER BY t.tarifa_estado = 'A' DESC, t.tarifa_tipo, t.tarifa_orden, t.tarifa_nombre", $p);
    }

    /** Tarifas activas de las piscinas del usuario, agrupadas por piscina (para la taquilla). */
    public function tarifasPorPiscina(): array
    {
        $r = [];
        foreach ($this->filas(
            "SELECT t.tarifa_id, t.tarifa_piscinaid, t.tarifa_tipo, t.tarifa_nombre, t.tarifa_valor
               FROM dsn_tarifa t JOIN dsn_piscina p ON p.piscina_id = t.tarifa_piscinaid
              WHERE t.tarifa_estado = 'A' AND p.piscina_estado = 'A' AND " . $this->sqlPiscina('t.tarifa_piscinaid') . "
              ORDER BY t.tarifa_tipo, t.tarifa_orden, t.tarifa_nombre") as $t) {
            $r[(int)$t['tarifa_piscinaid']][] = [
                'id' => (int)$t['tarifa_id'], 'tipo' => $t['tarifa_tipo'],
                'nombre' => $t['tarifa_nombre'], 'valor' => (float)$t['tarifa_valor'],
            ];
        }
        return $r;
    }

    public function tarifa(int $id): ?array
    {
        return $this->fila(
            "SELECT t.* FROM dsn_tarifa t WHERE t.tarifa_id = :id AND " . $this->sqlPiscina('t.tarifa_piscinaid'),
            [':id' => $id]
        );
    }

    public function guardarTarifa(): string
    {
        if (!puede_editar('piscinaList')) return $this->sinPermiso('modificar tarifas');

        $id      = $this->entero('tarifa_id');
        $piscina = $this->entero('tarifa_piscinaid');
        $d = [
            ':t' => (string)($_POST['tarifa_tipo'] ?? ''),
            ':n' => $this->texto('tarifa_nombre', 80),
            ':v' => $this->dinero($_POST['tarifa_valor'] ?? ''),
            ':o' => max(0, min(999, $this->entero('tarifa_orden'))),
            ':e' => ($_POST['tarifa_estado'] ?? 'A') === 'I' ? 'I' : 'A',
        ];

        if (!$this->piscinaPermitida($piscina)) return $this->error('Piscina no válida', 'La piscina no existe o no pertenece a sus sedes.');
        if (!isset(NATACION_TIPOS_TARIFA[$d[':t']])) return $this->error('Tipo de tarifa', 'Elija si es entrada, uso mensual o inscripción.');
        if ($d[':n'] === '') return $this->error('Faltan datos', 'Escriba el nombre de la tarifa (Adulto, Niño, Tercera edad…).');
        if ($d[':v'] < 0 || $d[':v'] > 10000) return $this->error('Valor no válido', 'Escriba un valor entre 0 y 10.000.');

        $antes = null;
        if ($id > 0) {
            $antes = $this->tarifa($id);
            if (!$antes || (int)$antes['tarifa_piscinaid'] !== $piscina) return $this->error('Tarifa no válida', 'La tarifa no pertenece a esta piscina.');
        }

        return $this->enTransaccion(function (PDO $con) use ($id, $piscina, $d, $antes) {
            if ($id > 0) {
                $this->ejecutar($con,
                    "UPDATE dsn_tarifa SET tarifa_tipo = :t, tarifa_nombre = :n, tarifa_valor = :v, tarifa_orden = :o, tarifa_estado = :e
                      WHERE tarifa_id = :id", $d + [':id' => $id]);
                $this->auditar($con, 'tarifa', $id, 'editar', $antes, $d);
                $texto = 'El nuevo valor se aplica a los cobros desde ahora. Los planes de uso ya asignados conservan su valor.';
            } else {
                $this->ejecutar($con,
                    "INSERT INTO dsn_tarifa (tarifa_piscinaid, tarifa_tipo, tarifa_nombre, tarifa_valor, tarifa_orden, tarifa_estado)
                     VALUES (:p, :t, :n, :v, :o, :e)", $d + [':p' => $piscina]);
                $this->auditar($con, 'tarifa', (int)$con->lastInsertId(), 'crear', null, $d + [':p' => $piscina]);
                $texto = 'La tarifa ya se puede usar al cobrar.';
            }
            return $this->alerta('redireccionar', $id > 0 ? 'Tarifa actualizada' : 'Tarifa agregada', $texto, 'success', APP_URL . 'piscinaForm/?id=' . $piscina);
        }, 'No se guardó la tarifa', 'Revise los datos e inténtelo otra vez.');
    }

    /*======================================================================
      Instructores
      ====================================================================*/

    public function instructores(bool $soloActivos = false): array
    {
        return $this->filas(
            "SELECT i.*, s.sede_nombre,
                    (SELECT COUNT(*) FROM dsn_curso c WHERE c.curso_instructorid = i.instructor_id AND c.curso_estado = 'A') AS cursos
               FROM dsn_instructor i LEFT JOIN general_sede s ON s.sede_id = i.instructor_sedeid
              WHERE " . sql_sedes_de_la_sesion('i.instructor_sedeid')
              . ($soloActivos ? " AND i.instructor_estado = 'A'" : '') . "
              ORDER BY i.instructor_estado = 'A' DESC, i.instructor_nombre"
        );
    }

    public function instructor(int $id): ?array
    {
        return $this->fila(
            "SELECT i.* FROM dsn_instructor i WHERE i.instructor_id = :id AND " . sql_sedes_de_la_sesion('i.instructor_sedeid'),
            [':id' => $id]
        );
    }

    public function guardarInstructor(): string
    {
        $id = $this->entero('instructor_id');
        if (!($id > 0 ? puede_editar('instructorList') : puede_crear('instructorList'))) {
            return $this->sinPermiso($id > 0 ? 'modificar instructores' : 'registrar instructores');
        }

        $antes = null;
        if ($id > 0) {
            $antes = $this->instructor($id);
            if (!$antes) return $this->error('Instructor no encontrado', 'El instructor no existe o no pertenece a sus sedes.');
        }

        $d = [
            ':s'  => $this->entero('instructor_sedeid'),
            ':i'  => strtoupper($this->texto('instructor_identificacion', 20)),
            ':n'  => $this->texto('instructor_nombre', 150),
            ':c'  => $this->celular('instructor_celular') ?: null,
            ':co' => mb_strtolower($this->texto('instructor_correo', 120)) ?: null,
            ':es' => $this->texto('instructor_especialidad', 100) ?: null,
            ':h'  => $this->dinero($_POST['instructor_honorarios'] ?? '0'),
            ':f'  => $this->texto('instructor_fechaingreso', 10) ?: null,
            ':e'  => ($_POST['instructor_estado'] ?? 'A') === 'I' ? 'I' : 'A',
        ];

        if ($d[':n'] === '') return $this->error('Faltan datos', 'Escriba el nombre del instructor.');
        $motivo = $this->motivoIdentificacion(strlen($d[':i']) === 10 && ctype_digit($d[':i']) ? 'CED' : 'PAS', $d[':i']);
        if ($motivo !== '') return $this->error('Identificación', $motivo);
        if (!in_array($d[':s'], array_map('intval', array_column($this->sedes((int)($antes['instructor_sedeid'] ?? 0)), 'sede_id')), true)) {
            return $this->error('Sede no válida', 'Elija una de sus sedes activas.');
        }
        if (!self::celularValido((string)$d[':c'])) return $this->error('Celular', 'El celular debe tener entre 7 y 15 dígitos.');
        if (!self::correoValido((string)$d[':co'])) return $this->error('Correo', 'El correo electrónico no es válido.');
        if ($d[':h'] < 0) return $this->error('Honorarios', 'Escriba un valor válido para los honorarios, o 0.');
        if ($d[':f'] !== null && !self::fechaValida($d[':f'])) return $this->error('Fecha de ingreso', 'La fecha de ingreso no es válida.');
        if ($id > 0 && $d[':e'] === 'I' && (int)$this->escalar("SELECT COUNT(*) FROM dsn_curso WHERE curso_instructorid = :i AND curso_estado = 'A'", [':i' => $id]) > 0) {
            return $this->alerta('simple', 'Tiene cursos activos', 'Antes de desactivarlo, asigne sus cursos a otro instructor.', 'warning');
        }

        return $this->enTransaccion(function (PDO $con) use ($id, $d, $antes) {
            if ($id > 0) {
                $this->ejecutar($con,
                    "UPDATE dsn_instructor SET instructor_sedeid = :s, instructor_identificacion = :i, instructor_nombre = :n,
                            instructor_celular = :c, instructor_correo = :co, instructor_especialidad = :es,
                            instructor_honorarios = :h, instructor_fechaingreso = :f, instructor_estado = :e
                      WHERE instructor_id = :id", $d + [':id' => $id]);
                $this->auditar($con, 'instructor', $id, 'editar', $antes, $d);
            } else {
                $this->ejecutar($con,
                    "INSERT INTO dsn_instructor (instructor_sedeid, instructor_identificacion, instructor_nombre, instructor_celular,
                            instructor_correo, instructor_especialidad, instructor_honorarios, instructor_fechaingreso, instructor_estado)
                     VALUES (:s, :i, :n, :c, :co, :es, :h, :f, :e)", $d);
                $this->auditar($con, 'instructor', (int)$con->lastInsertId(), 'crear', null, $d);
            }
            return $this->alerta('redireccionar', 'Instructor guardado', 'La ficha del instructor se guardó.', 'success', APP_URL . 'instructorList/');
        }, 'No se guardó el instructor', 'Revise los datos: la identificación puede estar ya registrada.');
    }

    /*======================================================================
      Representantes
      ====================================================================*/

    /**
     * Un representante no tiene sede: la tienen sus nadadores. Se ve si
     * alguno de sus nadadores está en las sedes del usuario, o si todavía
     * no tiene ninguno.
     */
    protected function sqlRepresentanteVisible(string $alias = 'r'): string
    {
        $sedes = $this->sqlPiscina('n.nadador_piscinaid');
        if ($sedes === '1 = 1') return '1 = 1';
        return "(NOT EXISTS (SELECT 1 FROM dsn_nadador n WHERE n.nadador_representanteid = $alias.representante_id)
                 OR EXISTS (SELECT 1 FROM dsn_nadador n WHERE n.nadador_representanteid = $alias.representante_id AND $sedes))";
    }

    public function representantes(): array
    {
        return $this->filas(
            "SELECT r.*,
                    (SELECT COUNT(*) FROM dsn_nadador n WHERE n.nadador_representanteid = r.representante_id AND n.nadador_estado = 'A') AS nadadores,
                    /* «id:nombre» separados por «||», sólo de las sedes del usuario,
                       para enlazar cada uno a su ficha (ver listaNadadores). */
                    (SELECT GROUP_CONCAT(CONCAT(n.nadador_id, ':', n.nadador_primernombre, ' ', n.nadador_apellidopaterno) ORDER BY n.nadador_primernombre SEPARATOR '||')
                       FROM dsn_nadador n WHERE n.nadador_representanteid = r.representante_id AND n.nadador_estado = 'A'
                        AND " . $this->sqlPiscina('n.nadador_piscinaid') . ") AS lista_nadadores
               FROM dsn_representante r
              WHERE " . $this->sqlRepresentanteVisible('r') . "
              ORDER BY r.representante_estado = 'A' DESC, r.representante_apellidos, r.representante_nombres"
        );
    }

    /** «12:Ana Pérez||15:Luis Pérez» → [12 => 'Ana Pérez', 15 => 'Luis Pérez']. */
    public static function listaNadadores(?string $lista): array
    {
        $salida = [];
        foreach (array_filter(explode('||', (string)$lista)) as $par) {
            [$nid, $nombre] = array_pad(explode(':', $par, 2), 2, '');
            if ((int)$nid > 0) $salida[(int)$nid] = $nombre;
        }
        return $salida;
    }

    public function representante(int $id): ?array
    {
        return $this->fila(
            "SELECT r.* FROM dsn_representante r WHERE r.representante_id = :id AND " . $this->sqlRepresentanteVisible('r'),
            [':id' => $id]
        );
    }

    public function nadadoresDeRepresentante(int $id): array
    {
        return $this->filas(
            "SELECT n.nadador_id, n.nadador_estado, n.nadador_fechanacimiento,
                    CONCAT_WS(' ', n.nadador_primernombre, n.nadador_segundonombre, n.nadador_apellidopaterno, n.nadador_apellidomaterno) AS nombre,
                    p.piscina_nombre
               FROM dsn_nadador n JOIN dsn_piscina p ON p.piscina_id = n.nadador_piscinaid
              WHERE n.nadador_representanteid = :r AND " . $this->sqlPiscina('n.nadador_piscinaid') . "
              ORDER BY n.nadador_estado = 'A' DESC, nombre",
            [':r' => $id]
        );
    }

    /** Datos del representante tal como llegan del formulario (prefijo rep_ o representante_). */
    protected function representanteDePost(string $prefijo): array
    {
        return [
            'tipo'          => ($_POST[$prefijo . 'tipoidentificacion'] ?? 'CED') === 'PAS' ? 'PAS' : 'CED',
            'identificacion'=> strtoupper($this->texto($prefijo . 'identificacion', 20)),
            'nombres'       => $this->texto($prefijo . 'nombres', 100),
            'apellidos'     => $this->texto($prefijo . 'apellidos', 100),
            'parentesco'    => $this->texto($prefijo . 'parentesco', 40),
            'celular'       => $this->celular($prefijo . 'celular'),
            'correo'        => mb_strtolower($this->texto($prefijo . 'correo', 120)),
            'direccion'     => $this->texto($prefijo . 'direccion', 200),
        ];
    }

    protected function motivoRepresentante(array $r): string
    {
        $motivo = $this->motivoIdentificacion($r['tipo'], $r['identificacion']);
        if ($motivo !== '') return 'Representante: ' . $motivo;
        if ($r['nombres'] === '' || $r['apellidos'] === '') return 'Escriba los nombres y apellidos del representante.';
        if ($r['celular'] === '') return 'Escriba el celular del representante: es el contacto para cobros y avisos.';
        if (!self::celularValido($r['celular'])) return 'El celular del representante debe tener entre 7 y 15 dígitos.';
        if (!self::correoValido($r['correo'])) return 'El correo del representante no es válido.';
        return '';
    }

    /**
     * Busca por identificación: primero en Natación y, si no está, en los
     * representantes de Fútbol (sólo si el rol tiene acceso a Fútbol), para
     * no volver a escribir los datos de una familia que ya está en la escuela.
     */
    public function consultarRepresentante(): string
    {
        if (!puede_crear('nadadorList') && !puede_editar('nadadorList') && !puede_crear('representanteList') && !puede_editar('representanteList')) {
            return $this->json(['ok' => false]);
        }
        $ident = strtoupper($this->texto('identificacion', 20));

        /* Con el tipo (ficha del representante, 2026-12-02) se dice también si
           la identificación es válida, con la misma regla que al guardar
           (cédula con su dígito verificador), para avisar antes de escribir
           el resto. Sin el tipo (ficha del nadador) responde como siempre. */
        $tipo = (string)($_POST['tipo'] ?? '');
        $validez = [];
        if (in_array($tipo, ['CED', 'PAS'], true)) {
            $motivo = $this->motivoIdentificacion($tipo, $ident);
            $validez = ['valida' => $motivo === '', 'motivo' => $motivo];
            if ($motivo !== '') {
                return $this->json(['ok' => true, 'origen' => ''] + $validez);
            }
        }
        if (!preg_match('/^[A-Z0-9-]{5,20}$/', $ident)) {
            return $this->json(['ok' => true, 'origen' => ''] + $validez);
        }
        /* Al editar, el propio representante no cuenta como «ya registrado». */
        $excluir = $this->entero('representante_id');

        $r = $this->fila(
            "SELECT representante_id, representante_tipoidentificacion, representante_identificacion, representante_nombres,
                    representante_apellidos, representante_parentesco, representante_celular, representante_correo, representante_direccion,
                    representante_estado,
                    (SELECT COUNT(*) FROM dsn_nadador n WHERE n.nadador_representanteid = representante_id AND n.nadador_estado = 'A') AS nadadores
               FROM dsn_representante WHERE representante_identificacion = :i AND representante_id <> :x",
            [':i' => $ident, ':x' => $excluir]
        );
        if ($r) {
            return $this->json(['ok' => true, 'origen' => 'natacion', 'datos' => [
                'id' => (int)$r['representante_id'], 'tipo' => $r['representante_tipoidentificacion'],
                'nombres' => $r['representante_nombres'], 'apellidos' => $r['representante_apellidos'],
                'parentesco' => (string)$r['representante_parentesco'], 'celular' => (string)$r['representante_celular'],
                'correo' => (string)$r['representante_correo'], 'direccion' => (string)$r['representante_direccion'],
                'activo' => $r['representante_estado'] === 'A', 'nadadores' => (int)$r['nadadores'],
            ]] + $validez);
        }

        if (usuario_tiene_modulo('basketball')) {
            $f = $this->fila(
                "SELECT r.repre_tipoidentificacion, r.repre_primernombre, r.repre_segundonombre, r.repre_apellidopaterno,
                        r.repre_apellidomaterno, r.repre_celular, r.repre_correo, r.repre_direccion,
                        (SELECT c.catalogo_descripcion FROM general_tabla_catalogo c
                          WHERE c.catalogo_tablaid = 4 AND c.catalogo_valor = r.repre_parentesco LIMIT 1) AS parentesco
                   FROM alumno_representante r
                  WHERE r.repre_identificacion = :i AND COALESCE(r.repre_estado, 'A') = 'A' LIMIT 1",
                [':i' => $ident]
            );
            if ($f) {
                return $this->json(['ok' => true, 'origen' => 'futbol', 'datos' => [
                    'id' => 0, 'tipo' => $f['repre_tipoidentificacion'] === 'PAS' ? 'PAS' : 'CED',
                    'nombres' => trim($f['repre_primernombre'] . ' ' . $f['repre_segundonombre']),
                    'apellidos' => trim($f['repre_apellidopaterno'] . ' ' . $f['repre_apellidomaterno']),
                    'parentesco' => (string)$f['parentesco'], 'celular' => (string)$f['repre_celular'],
                    'correo' => (string)$f['repre_correo'], 'direccion' => (string)$f['repre_direccion'],
                ]] + $validez);
            }
        }

        return $this->json(['ok' => true, 'origen' => ''] + $validez);
    }

    /**
     * Crea el representante o, si ya existe con esa identificación, lo
     * devuelve. Sus datos de contacto sólo se actualizan si el rol puede
     * editar representantes.
     */
    protected function asegurarRepresentante(PDO $con, array $r): int
    {
        $st = $con->prepare("SELECT * FROM dsn_representante WHERE representante_identificacion = :i FOR UPDATE");
        $st->execute([':i' => $r['identificacion']]);
        $actual = $st->fetch(PDO::FETCH_ASSOC);

        $d = [
            ':n' => $r['nombres'], ':a' => $r['apellidos'], ':p' => $r['parentesco'] ?: null,
            ':c' => $r['celular'] ?: null, ':co' => $r['correo'] ?: null, ':d' => $r['direccion'] ?: null,
        ];

        if ($actual) {
            $id = (int)$actual['representante_id'];
            /* Sin cambios (p. ej. el nadador se creó desde la ficha del
               representante, que llega ya puesto): no se toca ni se audita. */
            $igual = $actual['representante_estado'] === 'A';
            foreach ([':n' => 'nombres', ':a' => 'apellidos', ':p' => 'parentesco', ':c' => 'celular', ':co' => 'correo', ':d' => 'direccion'] as $k => $campo) {
                $igual = $igual && (string)$actual['representante_' . $campo] === (string)$d[$k];
            }
            if (!$igual && puede_editar('representanteList')) {
                $this->ejecutar($con,
                    "UPDATE dsn_representante SET representante_nombres = :n, representante_apellidos = :a, representante_parentesco = :p,
                            representante_celular = :c, representante_correo = :co, representante_direccion = :d, representante_estado = 'A'
                      WHERE representante_id = :id", $d + [':id' => $id]);
                $this->auditar($con, 'representante', $id, 'editar', $actual, $d, 'Desde la ficha del nadador');
            }
            return $id;
        }

        $this->ejecutar($con,
            "INSERT INTO dsn_representante (representante_tipoidentificacion, representante_identificacion, representante_nombres,
                    representante_apellidos, representante_parentesco, representante_celular, representante_correo, representante_direccion)
             VALUES (:t, :i, :n, :a, :p, :c, :co, :d)", $d + [':t' => $r['tipo'], ':i' => $r['identificacion']]);
        $id = (int)$con->lastInsertId();
        $this->auditar($con, 'representante', $id, 'crear', null, $d + [':i' => $r['identificacion']], 'Desde la ficha del nadador');
        return $id;
    }

    public function guardarRepresentante(): string
    {
        $id = $this->entero('representante_id');
        if (!($id > 0 ? puede_editar('representanteList') : puede_crear('representanteList'))) {
            return $this->sinPermiso($id > 0 ? 'modificar representantes' : 'registrar representantes');
        }

        $r = $this->representanteDePost('representante_');
        $motivo = $this->motivoRepresentante($r);
        if ($motivo !== '') return $this->error('Revise los datos', $motivo);
        $estado = ($_POST['representante_estado'] ?? 'A') === 'I' ? 'I' : 'A';

        /* La identificación de otro representante: se dice quién es, en vez
           del error genérico de la base (la pantalla ya lo avisa al escribirla,
           pero la regla vale aquí). */
        $otro = $this->fila(
            "SELECT representante_id, CONCAT(representante_nombres, ' ', representante_apellidos) AS nombre
               FROM dsn_representante WHERE representante_identificacion = :i AND representante_id <> :x",
            [':i' => $r['identificacion'], ':x' => $id]);
        if ($otro) {
            return $this->error('Ya está registrado', 'La identificación ' . $r['identificacion'] . ' ya es de ' . $otro['nombre']
                . '. Ábralo desde Representantes en lugar de crearlo de nuevo.');
        }

        $antes = null;
        if ($id > 0) {
            $antes = $this->representante($id);
            if (!$antes) return $this->error('Representante no encontrado', 'El representante no existe o no está a su alcance.');
            if ($estado === 'I' && (int)$this->escalar("SELECT COUNT(*) FROM dsn_nadador WHERE nadador_representanteid = :r AND nadador_estado = 'A'", [':r' => $id]) > 0) {
                return $this->alerta('simple', 'Tiene nadadores activos', 'No se puede desactivar mientras represente a nadadores activos.', 'warning');
            }
        }

        $d = [
            ':t' => $r['tipo'], ':i' => $r['identificacion'], ':n' => $r['nombres'], ':a' => $r['apellidos'],
            ':p' => $r['parentesco'] ?: null, ':c' => $r['celular'] ?: null, ':co' => $r['correo'] ?: null,
            ':d' => $r['direccion'] ?: null, ':e' => $estado,
        ];

        return $this->enTransaccion(function (PDO $con) use ($id, $d, $antes) {
            if ($id > 0) {
                $this->ejecutar($con,
                    "UPDATE dsn_representante SET representante_tipoidentificacion = :t, representante_identificacion = :i,
                            representante_nombres = :n, representante_apellidos = :a, representante_parentesco = :p,
                            representante_celular = :c, representante_correo = :co, representante_direccion = :d, representante_estado = :e
                      WHERE representante_id = :id", $d + [':id' => $id]);
                $this->auditar($con, 'representante', $id, 'editar', $antes, $d);
            } else {
                $this->ejecutar($con,
                    "INSERT INTO dsn_representante (representante_tipoidentificacion, representante_identificacion, representante_nombres,
                            representante_apellidos, representante_parentesco, representante_celular, representante_correo,
                            representante_direccion, representante_estado)
                     VALUES (:t, :i, :n, :a, :p, :c, :co, :d, :e)", $d);
                $nuevo = (int)$con->lastInsertId();
                $this->auditar($con, 'representante', $nuevo, 'crear', null, $d);
                /* Como en Fútbol: primero el representante, luego su nadador. */
                if (puede_crear('nadadorList')) {
                    return $this->alerta('redireccionar', 'Representante registrado',
                        'Ahora registre al nadador que representa.', 'success', APP_URL . 'nadadorForm/?representante=' . $nuevo);
                }
            }
            return $this->alerta('redireccionar', 'Representante guardado', 'Los datos del representante se guardaron.', 'success', APP_URL . 'representanteList/');
        }, 'No se guardó el representante', 'Revise los datos: la identificación puede estar ya registrada.');
    }

    /*======================================================================
      Nadadores
      ====================================================================*/

    public function nadadores(): array
    {
        return $this->filas(
            "SELECT n.nadador_id, n.nadador_identificacion, n.nadador_fechanacimiento, n.nadador_nivel, n.nadador_estado,
                    n.nadador_celular, n.nadador_condicion_medica IS NOT NULL AND n.nadador_condicion_medica <> '' AS tiene_alerta,
                    CONCAT_WS(' ', n.nadador_primernombre, n.nadador_segundonombre, n.nadador_apellidopaterno, n.nadador_apellidomaterno) AS nombre,
                    p.piscina_nombre,
                    CONCAT(r.representante_nombres, ' ', r.representante_apellidos) AS representante, r.representante_celular,
                    (SELECT GROUP_CONCAT(c.curso_nombre ORDER BY c.curso_nombre SEPARATOR ', ')
                       FROM dsn_inscripcion i JOIN dsn_curso c ON c.curso_id = i.inscripcion_cursoid
                      WHERE i.inscripcion_nadadorid = n.nadador_id AND i.inscripcion_estado = 'A') AS cursos,
                    (SELECT pl.plan_nombre FROM dsn_plan pl WHERE pl.plan_nadadorid = n.nadador_id AND pl.plan_estado = 'A' LIMIT 1) AS plan
               FROM dsn_nadador n
               JOIN dsn_piscina p ON p.piscina_id = n.nadador_piscinaid
               LEFT JOIN dsn_representante r ON r.representante_id = n.nadador_representanteid
              WHERE " . $this->sqlPiscina('n.nadador_piscinaid') . "
              ORDER BY n.nadador_estado = 'A' DESC, n.nadador_apellidopaterno, n.nadador_primernombre"
        );
    }

    public function nadador(int $id): ?array
    {
        return $this->fila(
            "SELECT n.*, p.piscina_nombre, p.piscina_estado,
                    CONCAT_WS(' ', n.nadador_primernombre, n.nadador_segundonombre, n.nadador_apellidopaterno, n.nadador_apellidomaterno) AS nombre,
                    r.representante_tipoidentificacion, r.representante_identificacion, r.representante_nombres, r.representante_apellidos,
                    r.representante_parentesco, r.representante_celular, r.representante_correo, r.representante_direccion
               FROM dsn_nadador n
               JOIN dsn_piscina p ON p.piscina_id = n.nadador_piscinaid
               LEFT JOIN dsn_representante r ON r.representante_id = n.nadador_representanteid
              WHERE n.nadador_id = :id AND " . $this->sqlPiscina('n.nadador_piscinaid'),
            [':id' => $id]
        );
    }

    /** Nadadores activos, compactos, para los buscadores (taquilla, inscripción). */
    public function nadadoresParaBuscar(int $piscinaId = 0): array
    {
        $p = [];
        $sql = "SELECT n.nadador_id AS id, n.nadador_piscinaid AS piscina, n.nadador_identificacion AS ident,
                       CONCAT_WS(' ', n.nadador_primernombre, n.nadador_segundonombre, n.nadador_apellidopaterno, n.nadador_apellidomaterno) AS nombre,
                       n.nadador_fechanacimiento AS nacimiento
                  FROM dsn_nadador n JOIN dsn_piscina p ON p.piscina_id = n.nadador_piscinaid
                 WHERE n.nadador_estado = 'A' AND p.piscina_estado = 'A' AND " . $this->sqlPiscina('n.nadador_piscinaid');
        if ($piscinaId > 0) { $sql .= " AND n.nadador_piscinaid = :p"; $p[':p'] = $piscinaId; }
        return $this->filas($sql . " ORDER BY nombre", $p);
    }

    public function guardarNadador(): string
    {
        $id = $this->entero('nadador_id');
        if (!($id > 0 ? puede_editar('nadadorList') : puede_crear('nadadorList'))) {
            return $this->sinPermiso($id > 0 ? 'modificar nadadores' : 'registrar nadadores');
        }

        $antes = null;
        if ($id > 0) {
            $antes = $this->nadador($id);
            if (!$antes) return $this->error('Nadador no encontrado', 'El nadador no existe o no pertenece a sus sedes.');
        }

        $tipo = ($_POST['nadador_tipoidentificacion'] ?? 'CED') === 'PAS' ? 'PAS' : 'CED';
        $d = [
            ':p'   => $this->entero('nadador_piscinaid'),
            ':ti'  => $tipo,
            ':i'   => strtoupper($this->texto('nadador_identificacion', 20)),
            ':n'   => $this->texto('nadador_primernombre', 50),
            ':sn'  => $this->texto('nadador_segundonombre', 50) ?: null,
            ':a'   => $this->texto('nadador_apellidopaterno', 50),
            ':sa'  => $this->texto('nadador_apellidomaterno', 50) ?: null,
            ':f'   => $this->texto('nadador_fechanacimiento', 10),
            ':g'   => in_array($_POST['nadador_genero'] ?? '', ['M', 'F'], true) ? $_POST['nadador_genero'] : null,
            ':c'   => $this->celular('nadador_celular') ?: null,
            ':co'  => mb_strtolower($this->texto('nadador_correo', 120)) ?: null,
            ':di'  => $this->texto('nadador_direccion', 200) ?: null,
            ':ni'  => self::opcion((string)($_POST['nadador_nivel'] ?? 'INI'), NATACION_NIVELES, 'INI'),
            ':me'  => $this->texto('nadador_condicion_medica', 500) ?: null,
            ':en'  => $this->texto('nadador_emergencia_nombre', 100) ?: null,
            ':et'  => $this->celular('nadador_emergencia_telefono') ?: null,
            ':ep'  => $this->texto('nadador_emergencia_parentesco', 40) ?: null,
            ':e'   => ($_POST['nadador_estado'] ?? 'A') === 'I' ? 'I' : 'A',
        ];

        /* Validaciones */
        if (!$this->piscinaPermitida($d[':p'], $id === 0)) return $this->error('Piscina no válida', 'Elija una piscina activa de sus sedes.');
        $motivo = $this->motivoIdentificacion($tipo, $d[':i']);
        if ($motivo !== '') return $this->error('Identificación', $motivo);
        if ($d[':n'] === '' || $d[':a'] === '') return $this->error('Faltan datos', 'Escriba al menos el primer nombre y el primer apellido.');
        if (!self::fechaValida($d[':f'])) return $this->error('Fecha de nacimiento', 'Indique la fecha de nacimiento: con ella se sabe si es menor de edad y a qué cursos puede entrar.');
        $edad = self::edad($d[':f']);
        if ($d[':f'] > date('Y-m-d') || $edad === null || $edad > 100) return $this->error('Fecha de nacimiento', 'La fecha de nacimiento no es válida.');
        if (!self::celularValido((string)$d[':c']) || !self::celularValido((string)$d[':et'])) return $this->error('Teléfono', 'Los teléfonos deben tener entre 7 y 15 dígitos.');
        if (!self::correoValido((string)$d[':co'])) return $this->error('Correo', 'El correo electrónico no es válido.');
        if ($id > 0 && $antes && (int)$antes['nadador_piscinaid'] !== $d[':p']
            && (int)$this->escalar("SELECT COUNT(*) FROM dsn_inscripcion WHERE inscripcion_nadadorid = :n AND inscripcion_estado = 'A'", [':n' => $id])
             + (int)$this->escalar("SELECT COUNT(*) FROM dsn_plan WHERE plan_nadadorid = :n AND plan_estado = 'A'", [':n' => $id]) > 0) {
            return $this->alerta('simple', 'Tiene cursos o plan activos', 'Para cambiarlo de piscina, primero retírelo de sus cursos y finalice su plan de uso.', 'warning');
        }

        /* El representante: obligatorio para el menor de edad. */
        $rep = $this->representanteDePost('rep_');
        $esMenor = $edad < NATACION_MAYORIA_EDAD;
        $conRepresentante = $rep['identificacion'] !== '';
        if ($esMenor && !$conRepresentante) {
            return $this->error('Falta el representante', 'El nadador tiene ' . $edad . ' años: registre los datos de su representante.');
        }
        if ($conRepresentante) {
            $motivo = $this->motivoRepresentante($rep);
            if ($motivo !== '') return $this->error('Representante', $motivo);
            if ($rep['identificacion'] === $d[':i']) return $this->error('Representante', 'El representante no puede ser el propio nadador.');
        }

        return $this->enTransaccion(function (PDO $con) use ($id, $d, $antes, $rep, $conRepresentante, $esMenor) {
            $d[':r'] = $conRepresentante ? $this->asegurarRepresentante($con, $rep) : null;

            if ($id > 0) {
                $this->ejecutar($con,
                    "UPDATE dsn_nadador SET nadador_piscinaid = :p, nadador_tipoidentificacion = :ti, nadador_identificacion = :i,
                            nadador_primernombre = :n, nadador_segundonombre = :sn, nadador_apellidopaterno = :a, nadador_apellidomaterno = :sa,
                            nadador_fechanacimiento = :f, nadador_genero = :g, nadador_celular = :c, nadador_correo = :co,
                            nadador_direccion = :di, nadador_representanteid = :r, nadador_nivel = :ni, nadador_condicion_medica = :me,
                            nadador_emergencia_nombre = :en, nadador_emergencia_telefono = :et, nadador_emergencia_parentesco = :ep,
                            nadador_estado = :e
                      WHERE nadador_id = :id", $d + [':id' => $id]);
                $this->auditar($con, 'nadador', $id, 'editar', $antes, $d);
                $nadadorId = $id;
            } else {
                $this->ejecutar($con,
                    "INSERT INTO dsn_nadador (nadador_piscinaid, nadador_tipoidentificacion, nadador_identificacion, nadador_primernombre,
                            nadador_segundonombre, nadador_apellidopaterno, nadador_apellidomaterno, nadador_fechanacimiento, nadador_genero,
                            nadador_celular, nadador_correo, nadador_direccion, nadador_representanteid, nadador_nivel, nadador_condicion_medica,
                            nadador_emergencia_nombre, nadador_emergencia_telefono, nadador_emergencia_parentesco, nadador_fechaingreso, nadador_estado)
                     VALUES (:p, :ti, :i, :n, :sn, :a, :sa, :f, :g, :c, :co, :di, :r, :ni, :me, :en, :et, :ep, CURDATE(), :e)", $d);
                $nadadorId = (int)$con->lastInsertId();
                $this->auditar($con, 'nadador', $nadadorId, 'crear', null, $d, $esMenor ? 'Menor de edad, con representante' : '');
            }

            return $this->alerta('redireccionar', 'Nadador guardado',
                $id > 0 ? 'La ficha se actualizó.' : 'Ahora puede inscribirlo en un curso o asignarle un plan de uso desde su ficha.',
                'success', APP_URL . 'nadadorFicha/?id=' . $nadadorId);
        }, 'No se guardó el nadador', 'Revise los datos: la identificación puede estar ya registrada.');
    }

    /*======================================================================
      Cursos y horarios
      ====================================================================*/

    public function cursos(bool $soloActivos = false, int $piscinaId = 0): array
    {
        $p = [];
        $sql = "SELECT c.*, p.piscina_nombre, i.instructor_nombre,
                       (SELECT COUNT(*) FROM dsn_inscripcion x WHERE x.inscripcion_cursoid = c.curso_id AND x.inscripcion_estado = 'A') AS inscritos,
                       (SELECT GROUP_CONCAT(CONCAT(h.horario_dia, '|', TIME_FORMAT(h.horario_hora_inicio, '%H:%i'), '|', TIME_FORMAT(h.horario_hora_fin, '%H:%i'))
                                            ORDER BY h.horario_dia, h.horario_hora_inicio SEPARATOR ';')
                          FROM dsn_curso_horario h WHERE h.horario_cursoid = c.curso_id) AS horario
                  FROM dsn_curso c
                  JOIN dsn_piscina p ON p.piscina_id = c.curso_piscinaid
                  LEFT JOIN dsn_instructor i ON i.instructor_id = c.curso_instructorid
                 WHERE " . $this->sqlPiscina('c.curso_piscinaid');
        if ($soloActivos) $sql .= " AND c.curso_estado = 'A'";
        if ($piscinaId > 0) { $sql .= " AND c.curso_piscinaid = :p"; $p[':p'] = $piscinaId; }
        return $this->filas($sql . " ORDER BY c.curso_estado = 'A' DESC, p.piscina_nombre, c.curso_nombre", $p);
    }

    public function curso(int $id): ?array
    {
        return $this->fila(
            "SELECT c.*, p.piscina_nombre, i.instructor_nombre,
                    (SELECT COUNT(*) FROM dsn_inscripcion x WHERE x.inscripcion_cursoid = c.curso_id AND x.inscripcion_estado = 'A') AS inscritos
               FROM dsn_curso c
               JOIN dsn_piscina p ON p.piscina_id = c.curso_piscinaid
               LEFT JOIN dsn_instructor i ON i.instructor_id = c.curso_instructorid
              WHERE c.curso_id = :id AND " . $this->sqlPiscina('c.curso_piscinaid'),
            [':id' => $id]
        );
    }

    public function horariosCurso(int $cursoId): array
    {
        return $this->filas(
            "SELECT horario_id, horario_dia, TIME_FORMAT(horario_hora_inicio, '%H:%i') AS inicio,
                    TIME_FORMAT(horario_hora_fin, '%H:%i') AS fin, horario_carril
               FROM dsn_curso_horario WHERE horario_cursoid = :c ORDER BY horario_dia, horario_hora_inicio",
            [':c' => $cursoId]
        );
    }

    /** «1|08:00|09:00;3|08:00|09:00» → «Lun 08:00–09:00 · Mié 08:00–09:00». */
    public static function horarioTexto(?string $horario): string
    {
        if (!$horario) return '';
        $partes = [];
        foreach (explode(';', $horario) as $h) {
            [$dia, $ini, $fin] = array_pad(explode('|', $h), 3, '');
            $partes[] = mb_substr(NATACION_DIAS[(int)$dia] ?? '', 0, 3) . ' ' . $ini . '–' . $fin;
        }
        return implode(' · ', $partes);
    }

    /** Clases de un día de la semana, para el panel. */
    public function clasesDelDia(int $dia): array
    {
        return $this->filas(
            "SELECT c.curso_id, c.curso_nombre, c.curso_nivel, p.piscina_nombre, i.instructor_nombre, h.horario_carril,
                    TIME_FORMAT(h.horario_hora_inicio, '%H:%i') AS inicio, TIME_FORMAT(h.horario_hora_fin, '%H:%i') AS fin,
                    (SELECT COUNT(*) FROM dsn_inscripcion x WHERE x.inscripcion_cursoid = c.curso_id AND x.inscripcion_estado = 'A') AS inscritos
               FROM dsn_curso_horario h
               JOIN dsn_curso c ON c.curso_id = h.horario_cursoid
               JOIN dsn_piscina p ON p.piscina_id = c.curso_piscinaid
               LEFT JOIN dsn_instructor i ON i.instructor_id = c.curso_instructorid
              WHERE h.horario_dia = :d AND c.curso_estado = 'A' AND p.piscina_estado = 'A' AND " . $this->sqlPiscina('c.curso_piscinaid') . "
              ORDER BY h.horario_hora_inicio, p.piscina_nombre",
            [':d' => $dia]
        );
    }

    /** Franjas del POST, validadas. Devuelve [franjas, motivo de error]. */
    protected function franjasDePost(): array
    {
        $dias = (array)($_POST['horario_dia'] ?? []);
        $inis = (array)($_POST['horario_inicio'] ?? []);
        $fins = (array)($_POST['horario_fin'] ?? []);
        $cars = (array)($_POST['horario_carril'] ?? []);

        $franjas = [];
        foreach ($dias as $k => $dia) {
            $dia = (int)$dia;
            $ini = trim((string)($inis[$k] ?? ''));
            $fin = trim((string)($fins[$k] ?? ''));
            $car = mb_substr(trim(strip_tags((string)($cars[$k] ?? ''))), 0, 20);
            if ($dia === 0 && $ini === '' && $fin === '') continue;               /* fila vacía */
            if (!isset(NATACION_DIAS[$dia])) return [[], 'Elija el día de cada franja del horario.'];
            if (!self::horaValida($ini) || !self::horaValida($fin)) return [[], 'Revise las horas del horario (formato 24 h, p. ej. 07:30).'];
            $ini = substr($ini, 0, 5); $fin = substr($fin, 0, 5);
            if ($fin <= $ini) return [[], 'En ' . NATACION_DIAS[$dia] . ', la hora de fin debe ser posterior a la de inicio.'];
            foreach ($franjas as $f) {
                if ($f['dia'] === $dia && $ini < $f['fin'] && $f['ini'] < $fin) {
                    return [[], 'Dos franjas del ' . NATACION_DIAS[$dia] . ' se cruzan entre sí.'];
                }
            }
            $franjas[] = ['dia' => $dia, 'ini' => $ini, 'fin' => $fin, 'carril' => $car];
        }
        if (count($franjas) > 21) return [[], 'Un curso admite hasta 21 franjas por semana.'];
        return [$franjas, ''];
    }

    /**
     * Cruces con otros cursos activos: el mismo instructor a la misma hora
     * (en cualquier piscina), o el mismo carril de la misma piscina.
     */
    protected function cruceDeHorario(array $franjas, int $cursoId, int $piscinaId, ?int $instructorId): string
    {
        foreach ($franjas as $f) {
            $base = "SELECT c.curso_nombre FROM dsn_curso_horario h JOIN dsn_curso c ON c.curso_id = h.horario_cursoid
                      WHERE c.curso_estado = 'A' AND c.curso_id <> :c AND h.horario_dia = :d
                        AND h.horario_hora_inicio < :fin AND :ini < h.horario_hora_fin";
            $p = [':c' => $cursoId, ':d' => $f['dia'], ':ini' => $f['ini'] . ':00', ':fin' => $f['fin'] . ':00'];

            if ($instructorId) {
                $otro = $this->escalar($base . " AND c.curso_instructorid = :i LIMIT 1", $p + [':i' => $instructorId]);
                if ($otro) return 'El instructor ya tiene el curso «' . $otro . '» el ' . NATACION_DIAS[$f['dia']] . ' a esa hora.';
            }
            if ($f['carril'] !== '') {
                $otro = $this->escalar($base . " AND c.curso_piscinaid = :p AND h.horario_carril = :car LIMIT 1",
                                       $p + [':p' => $piscinaId, ':car' => $f['carril']]);
                if ($otro) return 'El carril ' . $f['carril'] . ' ya está ocupado por «' . $otro . '» el ' . NATACION_DIAS[$f['dia']] . ' a esa hora.';
            }
        }
        return '';
    }

    public function guardarCurso(): string
    {
        $id = $this->entero('curso_id');
        if (!($id > 0 ? puede_editar('cursoList') : puede_crear('cursoList'))) {
            return $this->sinPermiso($id > 0 ? 'modificar cursos' : 'crear cursos');
        }

        $antes = null;
        if ($id > 0) {
            $antes = $this->curso($id);
            if (!$antes) return $this->error('Curso no encontrado', 'El curso no existe o no pertenece a sus sedes.');
        }

        $d = [
            ':p'  => $this->entero('curso_piscinaid'),
            ':n'  => $this->texto('curso_nombre', 100),
            ':ni' => self::opcion((string)($_POST['curso_nivel'] ?? 'INI'), NATACION_NIVELES, 'INI'),
            ':i'  => $this->entero('curso_instructorid') ?: null,
            ':cu' => max(0, $this->entero('curso_cupo')),
            ':v'  => $this->dinero($_POST['curso_valor_mensual'] ?? ''),
            ':mi' => ($_POST['curso_edad_min'] ?? '') === '' ? null : max(0, $this->entero('curso_edad_min')),
            ':ma' => ($_POST['curso_edad_max'] ?? '') === '' ? null : max(0, $this->entero('curso_edad_max')),
            ':d'  => $this->texto('curso_descripcion', 300) ?: null,
            ':e'  => ($_POST['curso_estado'] ?? 'A') === 'I' ? 'I' : 'A',
        ];

        if (!$this->piscinaPermitida($d[':p'], true)) return $this->error('Piscina no válida', 'Elija una piscina activa de sus sedes.');
        if ($d[':n'] === '') return $this->error('Faltan datos', 'Escriba el nombre del curso.');
        if ($d[':v'] < 0 || $d[':v'] > 10000) return $this->error('Mensualidad', 'Escriba la mensualidad del curso (0 si es gratuito).');
        if ($d[':cu'] > 500) return $this->error('Cupo', 'El cupo no puede pasar de 500.');
        if ($d[':mi'] !== null && $d[':ma'] !== null && $d[':mi'] > $d[':ma']) return $this->error('Edades', 'La edad mínima no puede ser mayor que la máxima.');
        if (($d[':ma'] ?? 0) > 100) return $this->error('Edades', 'La edad máxima no es válida.');
        if ($d[':i'] !== null) {
            $ins = $this->instructor($d[':i']);
            if (!$ins || ($ins['instructor_estado'] !== 'A' && (int)($antes['curso_instructorid'] ?? 0) !== $d[':i'])) {
                return $this->error('Instructor', 'Elija un instructor activo de sus sedes.');
            }
        }
        if ($id > 0 && $d[':cu'] > 0 && $d[':cu'] < (int)$antes['inscritos']) {
            return $this->error('Cupo', 'El curso ya tiene ' . (int)$antes['inscritos'] . ' inscritos: el cupo no puede ser menor.');
        }
        if ($id > 0 && $d[':e'] === 'I' && (int)$antes['inscritos'] > 0) {
            return $this->alerta('simple', 'Tiene inscritos', 'Retire primero a los ' . (int)$antes['inscritos'] . ' nadadores inscritos antes de desactivar el curso.', 'warning');
        }

        [$franjas, $motivo] = $this->franjasDePost();
        if ($motivo !== '') return $this->error('Horario', $motivo);
        if ($d[':e'] === 'A') {
            $cruce = $this->cruceDeHorario($franjas, $id, $d[':p'], $d[':i']);
            if ($cruce !== '') return $this->alerta('simple', 'Cruce de horario', $cruce, 'warning');
        }

        return $this->enTransaccion(function (PDO $con) use ($id, $d, $antes, $franjas) {
            if ($id > 0) {
                $this->ejecutar($con,
                    "UPDATE dsn_curso SET curso_piscinaid = :p, curso_nombre = :n, curso_nivel = :ni, curso_instructorid = :i, curso_cupo = :cu,
                            curso_valor_mensual = :v, curso_edad_min = :mi, curso_edad_max = :ma, curso_descripcion = :d, curso_estado = :e
                      WHERE curso_id = :id", $d + [':id' => $id]);
                $cursoId = $id;
            } else {
                $this->ejecutar($con,
                    "INSERT INTO dsn_curso (curso_piscinaid, curso_nombre, curso_nivel, curso_instructorid, curso_cupo, curso_valor_mensual,
                            curso_edad_min, curso_edad_max, curso_descripcion, curso_estado)
                     VALUES (:p, :n, :ni, :i, :cu, :v, :mi, :ma, :d, :e)", $d);
                $cursoId = (int)$con->lastInsertId();
            }

            $this->ejecutar($con, "DELETE FROM dsn_curso_horario WHERE horario_cursoid = :c", [':c' => $cursoId]);
            $ins = $con->prepare("INSERT INTO dsn_curso_horario (horario_cursoid, horario_dia, horario_hora_inicio, horario_hora_fin, horario_carril)
                                  VALUES (:c, :d, :i, :f, :car)");
            foreach ($franjas as $f) {
                $ins->execute([':c' => $cursoId, ':d' => $f['dia'], ':i' => $f['ini'] . ':00', ':f' => $f['fin'] . ':00', ':car' => $f['carril'] ?: null]);
            }

            $this->auditar($con, 'curso', $cursoId, $id > 0 ? 'editar' : 'crear', $antes, $d + ['horario' => $franjas]);

            $aviso = ($id > 0 && $antes && (float)$antes['curso_valor_mensual'] !== (float)$d[':v'])
                ? 'La nueva mensualidad se aplica a las inscripciones nuevas; los ya inscritos conservan el valor pactado.'
                : 'El curso quedó guardado con su horario.';
            return $this->alerta('redireccionar', 'Curso guardado', $aviso, 'success', APP_URL . 'cursoInscritos/?id=' . $cursoId);
        }, 'No se guardó el curso', 'Revise los datos del curso y su horario.');
    }

    /*======================================================================
      Inscripciones
      ====================================================================*/

    public function inscritosCurso(int $cursoId): array
    {
        return $this->filas(
            "SELECT i.*, n.nadador_identificacion, n.nadador_fechanacimiento, n.nadador_condicion_medica,
                    CONCAT_WS(' ', n.nadador_primernombre, n.nadador_apellidopaterno, n.nadador_apellidomaterno) AS nadador,
                    r.representante_celular, n.nadador_celular
               FROM dsn_inscripcion i
               JOIN dsn_nadador n ON n.nadador_id = i.inscripcion_nadadorid
               LEFT JOIN dsn_representante r ON r.representante_id = n.nadador_representanteid
              WHERE i.inscripcion_cursoid = :c AND " . $this->sqlPiscina('n.nadador_piscinaid') . "
              ORDER BY i.inscripcion_estado = 'A' DESC, n.nadador_apellidopaterno, n.nadador_primernombre",
            [':c' => $cursoId]
        );
    }

    public function inscripcionesNadador(int $nadadorId): array
    {
        return $this->filas(
            "SELECT i.*, c.curso_nombre, c.curso_nivel, i2.instructor_nombre,
                    (SELECT GROUP_CONCAT(CONCAT(h.horario_dia, '|', TIME_FORMAT(h.horario_hora_inicio, '%H:%i'), '|', TIME_FORMAT(h.horario_hora_fin, '%H:%i'))
                                         ORDER BY h.horario_dia, h.horario_hora_inicio SEPARATOR ';')
                       FROM dsn_curso_horario h WHERE h.horario_cursoid = c.curso_id) AS horario
               FROM dsn_inscripcion i
               JOIN dsn_curso c ON c.curso_id = i.inscripcion_cursoid
               LEFT JOIN dsn_instructor i2 ON i2.instructor_id = c.curso_instructorid
              WHERE i.inscripcion_nadadorid = :n AND " . $this->sqlPiscina('c.curso_piscinaid') . "
              ORDER BY i.inscripcion_estado = 'A' DESC, i.inscripcion_desde DESC",
            [':n' => $nadadorId]
        );
    }

    public function inscribirNadador(): string
    {
        if (!puede_editar('cursoList')) return $this->sinPermiso('inscribir nadadores en cursos');

        $cursoId   = $this->entero('inscripcion_cursoid');
        $nadadorId = $this->entero('inscripcion_nadadorid');
        $desde     = $this->texto('inscripcion_desde', 10);
        $valorPost = trim((string)($_POST['inscripcion_valor'] ?? ''));
        $volver    = ($_POST['volver'] ?? '') === 'ficha' ? APP_URL . 'nadadorFicha/?id=' . $nadadorId : APP_URL . 'cursoInscritos/?id=' . $cursoId;

        $curso   = $this->curso($cursoId);
        $nadador = $this->nadador($nadadorId);
        if (!$curso || $curso['curso_estado'] !== 'A') return $this->error('Curso no válido', 'Elija un curso activo de sus sedes.');
        if (!$nadador || $nadador['nadador_estado'] !== 'A') return $this->error('Nadador no válido', 'Elija un nadador activo.');
        if ((int)$curso['curso_piscinaid'] !== (int)$nadador['nadador_piscinaid']) {
            return $this->error('Otra piscina', 'El nadador está registrado en otra piscina que la del curso.');
        }
        if (!self::fechaValida($desde)) return $this->error('Fecha de inicio', 'Indique desde qué fecha empieza el curso.');
        if ($desde < date('Y-m-d', strtotime('-60 days')) || $desde > date('Y-m-d', strtotime('+90 days'))) {
            return $this->error('Fecha de inicio', 'La fecha de inicio debe estar entre los últimos 60 días y los próximos 90.');
        }

        $valor = $valorPost === '' ? (float)$curso['curso_valor_mensual'] : $this->dinero($valorPost);
        if ($valor < 0 || $valor > 10000) return $this->error('Mensualidad', 'Escriba una mensualidad válida (0 si está becado).');

        $edad = self::edad($nadador['nadador_fechanacimiento'], $desde);
        if ($edad !== null && (($curso['curso_edad_min'] !== null && $edad < (int)$curso['curso_edad_min'])
                            || ($curso['curso_edad_max'] !== null && $edad > (int)$curso['curso_edad_max']))) {
            return $this->alerta('simple', 'Fuera del rango de edad',
                'El curso es para ' . ($curso['curso_edad_min'] ?? 0) . ' a ' . ($curso['curso_edad_max'] ?? '—') . ' años y el nadador tendrá ' . $edad . '.', 'warning');
        }

        return $this->enTransaccion(function (PDO $con) use ($curso, $nadador, $desde, $valor, $volver) {
            /* El curso se bloquea mientras se cuenta el cupo: dos
               inscripciones a la vez no pueden pasarse del límite. */
            $st = $con->prepare("SELECT curso_cupo FROM dsn_curso WHERE curso_id = :c FOR UPDATE");
            $st->execute([':c' => $curso['curso_id']]);
            $cupo = (int)$st->fetchColumn();

            $st = $con->prepare("SELECT COUNT(*) FROM dsn_inscripcion WHERE inscripcion_cursoid = :c AND inscripcion_nadadorid = :n AND inscripcion_estado = 'A'");
            $st->execute([':c' => $curso['curso_id'], ':n' => $nadador['nadador_id']]);
            if ((int)$st->fetchColumn() > 0) throw new ErrorNegocio('Ya está inscrito', 'El nadador ya tiene una inscripción activa en este curso.', 'warning');

            if ($cupo > 0) {
                $st = $con->prepare("SELECT COUNT(*) FROM dsn_inscripcion WHERE inscripcion_cursoid = :c AND inscripcion_estado = 'A'");
                $st->execute([':c' => $curso['curso_id']]);
                if ((int)$st->fetchColumn() >= $cupo) throw new ErrorNegocio('Cupo completo', 'El curso tiene sus ' . $cupo . ' cupos ocupados.', 'warning');
            }

            $d = [':c' => $curso['curso_id'], ':n' => $nadador['nadador_id'], ':d' => $desde, ':v' => $valor, ':u' => usuario_actual_id() ?: null];
            $this->ejecutar($con,
                "INSERT INTO dsn_inscripcion (inscripcion_cursoid, inscripcion_nadadorid, inscripcion_desde, inscripcion_valor, inscripcion_estado, inscripcion_usuarioid)
                 VALUES (:c, :n, :d, :v, 'A', :u)", $d);
            $nota = (float)$curso['curso_valor_mensual'] !== $valor
                ? 'Mensualidad pactada ' . number_format($valor, 2) . ' (el curso cobra ' . number_format((float)$curso['curso_valor_mensual'], 2) . ')' : '';
            $this->auditar($con, 'inscripcion', (int)$con->lastInsertId(), 'crear', null, $d, $nota);

            return $this->alerta('redireccionar', 'Inscripción registrada',
                'Desde ' . self::mesTexto(substr($desde, 0, 7)) . ' se le cobrará la mensualidad de ' . self::dinero2($valor) . '.', 'success', $volver);
        }, 'No se registró la inscripción', 'Inténtelo otra vez.');
    }

    public function retirarInscripcion(): string
    {
        if (!puede_editar('cursoList')) return $this->sinPermiso('retirar inscripciones');

        $id    = $this->entero('inscripcion_id');
        $hasta = $this->texto('inscripcion_hasta', 10) ?: date('Y-m-d');
        if (!self::fechaValida($hasta)) return $this->error('Fecha de retiro', 'La fecha de retiro no es válida.');

        $ins = $this->fila(
            "SELECT i.*, c.curso_nombre FROM dsn_inscripcion i JOIN dsn_curso c ON c.curso_id = i.inscripcion_cursoid
              WHERE i.inscripcion_id = :id AND " . $this->sqlPiscina('c.curso_piscinaid'),
            [':id' => $id]
        );
        if (!$ins || $ins['inscripcion_estado'] !== 'A') return $this->alerta('simple', 'Inscripción no disponible', 'La inscripción ya fue retirada o no existe.', 'warning');
        if ($hasta < $ins['inscripcion_desde']) return $this->error('Fecha de retiro', 'El retiro no puede ser anterior al inicio (' . $ins['inscripcion_desde'] . ').');

        $volver = ($_POST['volver'] ?? '') === 'ficha'
            ? APP_URL . 'nadadorFicha/?id=' . (int)$ins['inscripcion_nadadorid']
            : APP_URL . 'cursoInscritos/?id=' . (int)$ins['inscripcion_cursoid'];

        return $this->enTransaccion(function (PDO $con) use ($ins, $hasta, $volver) {
            $this->ejecutar($con, "UPDATE dsn_inscripcion SET inscripcion_estado = 'R', inscripcion_hasta = :h WHERE inscripcion_id = :id AND inscripcion_estado = 'A'",
                            [':h' => $hasta, ':id' => $ins['inscripcion_id']]);
            $this->auditar($con, 'inscripcion', (int)$ins['inscripcion_id'], 'retirar', $ins, ['hasta' => $hasta]);
            return $this->alerta('redireccionar', 'Retiro registrado',
                'Se cobra hasta ' . self::mesTexto(substr($hasta, 0, 7)) . ' inclusive; lo ya pagado se conserva.', 'success', $volver);
        }, 'No se registró el retiro', 'Inténtelo otra vez.');
    }

    /*======================================================================
      Planes de uso mensual de la piscina
      ====================================================================*/

    public function planesNadador(int $nadadorId): array
    {
        return $this->filas(
            "SELECT pl.* FROM dsn_plan pl JOIN dsn_nadador n ON n.nadador_id = pl.plan_nadadorid
              WHERE pl.plan_nadadorid = :n AND " . $this->sqlPiscina('n.nadador_piscinaid') . "
              ORDER BY pl.plan_estado = 'A' DESC, pl.plan_desde DESC",
            [':n' => $nadadorId]
        );
    }

    public function asignarPlan(): string
    {
        if (!puede_editar('nadadorList')) return $this->sinPermiso('asignar planes de uso');

        $nadadorId = $this->entero('plan_nadadorid');
        $tarifaId  = $this->entero('plan_tarifaid');
        $desde     = $this->texto('plan_desde', 10);
        $valorPost = trim((string)($_POST['plan_valor'] ?? ''));

        $nadador = $this->nadador($nadadorId);
        $tarifa  = $this->tarifa($tarifaId);
        if (!$nadador || $nadador['nadador_estado'] !== 'A') return $this->error('Nadador no válido', 'El nadador no existe o está inactivo.');
        if (!$tarifa || $tarifa['tarifa_tipo'] !== 'MEN' || $tarifa['tarifa_estado'] !== 'A'
            || (int)$tarifa['tarifa_piscinaid'] !== (int)$nadador['nadador_piscinaid']) {
            return $this->error('Plan no válido', 'Elija una tarifa de uso mensual activa de la piscina del nadador.');
        }
        if (!self::fechaValida($desde) || $desde < date('Y-m-d', strtotime('-60 days')) || $desde > date('Y-m-d', strtotime('+90 days'))) {
            return $this->error('Fecha de inicio', 'La fecha de inicio debe estar entre los últimos 60 días y los próximos 90.');
        }
        $valor = $valorPost === '' ? (float)$tarifa['tarifa_valor'] : $this->dinero($valorPost);
        if ($valor < 0 || $valor > 10000) return $this->error('Mensualidad', 'Escriba una mensualidad válida.');

        return $this->enTransaccion(function (PDO $con) use ($nadador, $tarifa, $desde, $valor) {
            /* Un plan activo por nadador. Se bloquea la ficha mientras se comprueba. */
            $con->prepare("SELECT nadador_id FROM dsn_nadador WHERE nadador_id = :n FOR UPDATE")->execute([':n' => $nadador['nadador_id']]);
            $st = $con->prepare("SELECT COUNT(*) FROM dsn_plan WHERE plan_nadadorid = :n AND plan_estado = 'A'");
            $st->execute([':n' => $nadador['nadador_id']]);
            if ((int)$st->fetchColumn() > 0) throw new ErrorNegocio('Ya tiene un plan', 'Finalice el plan actual antes de asignar otro.', 'warning');

            $d = [':n' => $nadador['nadador_id'], ':t' => $tarifa['tarifa_id'], ':no' => $tarifa['tarifa_nombre'],
                  ':v' => $valor, ':d' => $desde, ':u' => usuario_actual_id() ?: null];
            $this->ejecutar($con,
                "INSERT INTO dsn_plan (plan_nadadorid, plan_tarifaid, plan_nombre, plan_valor, plan_desde, plan_estado, plan_usuarioid)
                 VALUES (:n, :t, :no, :v, :d, 'A', :u)", $d);
            $this->auditar($con, 'plan', (int)$con->lastInsertId(), 'crear', null, $d);
            return $this->alerta('redireccionar', 'Plan asignado',
                'Desde ' . self::mesTexto(substr($desde, 0, 7)) . ' se le cobrará ' . self::dinero2($valor) . ' por mes.', 'success',
                APP_URL . 'nadadorFicha/?id=' . (int)$nadador['nadador_id']);
        }, 'No se asignó el plan', 'Inténtelo otra vez.');
    }

    public function finalizarPlan(): string
    {
        if (!puede_editar('nadadorList')) return $this->sinPermiso('finalizar planes de uso');

        $id    = $this->entero('plan_id');
        $hasta = $this->texto('plan_hasta', 10) ?: date('Y-m-d');
        $plan  = $this->fila(
            "SELECT pl.* FROM dsn_plan pl JOIN dsn_nadador n ON n.nadador_id = pl.plan_nadadorid
              WHERE pl.plan_id = :id AND " . $this->sqlPiscina('n.nadador_piscinaid'),
            [':id' => $id]
        );
        if (!$plan || $plan['plan_estado'] !== 'A') return $this->alerta('simple', 'Plan no disponible', 'El plan ya fue finalizado o no existe.', 'warning');
        if (!self::fechaValida($hasta) || $hasta < $plan['plan_desde']) return $this->error('Fecha de fin', 'La fecha de fin no puede ser anterior al inicio del plan.');

        return $this->enTransaccion(function (PDO $con) use ($plan, $hasta) {
            $this->ejecutar($con, "UPDATE dsn_plan SET plan_estado = 'F', plan_hasta = :h WHERE plan_id = :id AND plan_estado = 'A'",
                            [':h' => $hasta, ':id' => $plan['plan_id']]);
            $this->auditar($con, 'plan', (int)$plan['plan_id'], 'finalizar', $plan, ['hasta' => $hasta]);
            return $this->alerta('redireccionar', 'Plan finalizado',
                'Se cobra hasta ' . self::mesTexto(substr($hasta, 0, 7)) . ' inclusive.', 'success',
                APP_URL . 'nadadorFicha/?id=' . (int)$plan['plan_nadadorid']);
        }, 'No se finalizó el plan', 'Inténtelo otra vez.');
    }

    /*======================================================================
      Menú lateral (seguridad_menu, como Arena)
      ====================================================================*/

    public function menuLateral(string $vistaActual): string
    {
        $sql = "SELECT m.menu_id, m.menu_vista, m.menu_nombre, m.menu_icono,
                       COALESCE(m.menu_padreid, 0) AS padre, m.menu_hijo
                  FROM seguridad_menu m
                 WHERE m.menu_estado = 'A' AND m.menu_modulo = 'natacion'";

        if (!es_superadministrador()) {
            $sql .= " AND (m.menu_hijo = 'S'
                           OR EXISTS (SELECT 1 FROM seguridad_permiso p
                                       WHERE p.permiso_menuid = m.menu_id
                                         AND p.permiso_rolid  = :rol
                                         AND p.permiso_estado = 'A'
                                         AND p.permiso_ver    = 'S'))";
        }
        $sql .= " ORDER BY m.menu_orden, m.menu_id";

        $filas = $this->filas($sql, es_superadministrador() ? [] : [':rol' => rol_actual()]);

        $hijos = [];
        foreach ($filas as $f) {
            if ((int)$f['padre'] > 0) $hijos[(int)$f['padre']][] = $f;
        }

        $e = static fn ($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $enlace = static function (array $f, string $vistaActual) use ($e): string {
            $activo = ($f['menu_vista'] === $vistaActual) ? ' active' : '';
            return '<li class="nav-item">'
                 . '<a href="' . APP_URL . $e($f['menu_vista']) . '/" class="nav-link' . $activo . '"'
                 . ($activo ? ' aria-current="page"' : '') . '>'
                 . '<i class="nav-icon ' . $e($f['menu_icono']) . '"></i>'
                 . '<p>' . $e($f['menu_nombre']) . '</p>'
                 . '</a></li>';
        };

        $html = '';
        foreach ($filas as $f) {
            if ((int)$f['padre'] > 0) continue;
            if ($f['menu_hijo'] !== 'S') {
                $html .= $enlace($f, $vistaActual);
                continue;
            }
            $suyos = $hijos[(int)$f['menu_id']] ?? [];
            if (!$suyos) continue;
            $abierto = in_array($vistaActual, array_column($suyos, 'menu_vista'), true);
            $html .= '<li class="nav-item' . ($abierto ? ' menu-open' : '') . '">'
                   . '<a href="#" class="nav-link' . ($abierto ? ' active' : '') . '">'
                   . '<i class="nav-icon ' . $e($f['menu_icono']) . '"></i>'
                   . '<p>' . $e($f['menu_nombre']) . '<i class="nav-arrow fas fa-angle-right"></i></p>'
                   . '</a><ul class="nav nav-treeview">';
            foreach ($suyos as $h) $html .= $enlace($h, $vistaActual);
            $html .= '</ul></li>';
        }
        return $html;
    }
}
