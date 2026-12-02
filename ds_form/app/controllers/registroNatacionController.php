<?php

namespace app\controllers;

use app\models\mainModel;
use PDO;

require_once __DIR__ . '/../../../ds_core/inc/sri.php';   /* sri_cedula_valida: la misma regla que el panel de Natación */

/**
 * Registro público de un NADADOR desde ds_form/natacion.php (migración 110).
 *
 * Aparte de registroController (Fútbol), que no se toca. Escribe en las
 * tablas de Natación con las mismas reglas que la ficha del nadador del
 * panel (natacionController::guardarNadador):
 *
 *   · la piscina la impone el enlace (sesión), nunca el POST;
 *   · cédula con su dígito verificador; pasaporte de 5 a 20 letras o números;
 *   · menor de NATACION_MAYORIA_EDAD (18): el representante es obligatorio;
 *   · la identificación del nadador no puede estar ya registrada; si el
 *     representante ya existe (por su identificación) se le vincula SIN
 *     cambiar sus datos: un visitante anónimo no modifica registros ajenos;
 *   · autorizaciones: DATOS y SALUD obligatorias, IMAGEN opcional (se guarda
 *     también la negativa), con el hash del texto mostrado.
 *
 * Todo en una transacción: o queda el nadador con sus autorizaciones y su
 * auditoría, o no queda nada.
 */
class registroNatacionController extends mainModel
{
    const MAYORIA_EDAD = 18;            /* = NATACION_MAYORIA_EDAD (ds_natacion/config/app.php) */
    const PARENTESCOS  = ['Padre', 'Madre', 'Abuelo/a', 'Tío/a', 'Hermano/a', 'Tutor legal'];
    const MAX_POR_SESION = 6;           /* hermanos con el mismo enlace; más es sospechoso */

    /** La piscina, si está activa y su sede también; null si no. */
    public function piscinaAbierta(int $piscinaId): ?array
    {
        $st = $this->conectar()->prepare(
            "SELECT p.piscina_id, p.piscina_nombre, p.piscina_sedeid, s.sede_nombre
               FROM dsn_piscina p JOIN general_sede s ON s.sede_id = p.piscina_sedeid
              WHERE p.piscina_id = :p AND p.piscina_estado = 'A' AND s.sede_estado = 'A'");
        $st->execute([':p' => $piscinaId]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Textos con el nombre de la escuela puesto: lo que se muestra es lo que se firma. */
    public function textosConsentimiento(): array
    {
        static $textos = null;
        if ($textos === null) {
            $textos = require __DIR__ . '/../../config/consentimientos_natacion.php';
            foreach ($textos as $tipo => $b) {
                $textos[$tipo]['texto'] = str_replace('{ESCUELA}', ESCUELA_NOMBRE, $b['texto']);
            }
        }
        return $textos;
    }

    /*----------  Lectura del POST  ----------*/

    private static function texto(string $campo, int $max): string
    {
        $v = trim(preg_replace('/\s+/u', ' ', strip_tags((string)($_POST[$campo] ?? ''))));
        return mb_substr($v, 0, $max);
    }

    private static function nombreValido(string $s, bool $obligatorio = true): bool
    {
        if ($s === '') return !$obligatorio;
        return (bool)preg_match("/^[\\p{L} '.-]{2,50}$/u", $s);
    }

    private function motivoIdentificacion(string $tipo, string $ident, string $quien): string
    {
        if ($ident === '') return 'Escriba la identificación ' . $quien . '.';
        if ($tipo === 'CED') {
            $ok = function_exists('sri_cedula_valida') ? sri_cedula_valida($ident) : $this->validarCedula($ident);
            return $ok ? '' : 'La cédula ' . $quien . ' no es válida: revise los diez dígitos.';
        }
        return preg_match('/^[A-Za-z0-9-]{5,20}$/', $ident) ? '' : 'El pasaporte ' . $quien . ' debe tener de 5 a 20 letras o números.';
    }

    /*----------  Registro  ----------*/

    public function registrar(int $piscinaId): string
    {
        if (!isset($_POST['csrf_token'], $_SESSION['csrf_token'])
            || !hash_equals($_SESSION['csrf_token'], (string)$_POST['csrf_token'])) {
            return $this->respuesta('simple', 'Acceso denegado', 'La solicitud no es válida. Recargue la página e intente nuevamente.', 'error');
        }
        if ((int)($_SESSION['natacion_registros'] ?? 0) >= self::MAX_POR_SESION) {
            return $this->respuesta('simple', 'Límite alcanzado', 'Ya se registraron varios nadadores desde este enlace. Para inscribir a más, comuníquese con la escuela.', 'warning');
        }

        $piscina = $this->piscinaAbierta($piscinaId);
        if (!$piscina) {
            return $this->respuesta('simple', 'Inscripciones cerradas', 'Esta piscina no está recibiendo inscripciones en línea. Comuníquese con la escuela.', 'error');
        }

        /*----------  Autorizaciones  ----------*/
        $textos = $this->textosConsentimiento();
        $acepta = [];
        foreach ($textos as $tipo => $b) {
            $acepta[$tipo] = ($_POST['acepta_' . strtolower($tipo)] ?? '') === 'S' ? 'S' : 'N';
            if ($b['obligatoria'] && $acepta[$tipo] !== 'S') {
                return $this->respuesta('simple', 'Autorización requerida',
                    'Debe aceptar «' . $b['titulo'] . '» para completar la inscripción.', 'error');
            }
        }

        /*----------  Nadador  ----------*/
        $n = [
            'tipo'      => ($_POST['nadador_tipoidentificacion'] ?? 'CED') === 'PAS' ? 'PAS' : 'CED',
            'ident'     => strtoupper(self::texto('nadador_identificacion', 20)),
            'nombre1'   => self::texto('nadador_primernombre', 50),
            'nombre2'   => self::texto('nadador_segundonombre', 50),
            'apellido1' => self::texto('nadador_apellidopaterno', 50),
            'apellido2' => self::texto('nadador_apellidomaterno', 50),
            'fnac'      => self::texto('nadador_fechanacimiento', 10),
            'genero'    => in_array($_POST['nadador_genero'] ?? '', ['M', 'F'], true) ? $_POST['nadador_genero'] : '',
            'celular'   => preg_replace('/\D/', '', self::texto('nadador_celular', 20)),
            'correo'    => mb_strtolower(self::texto('nadador_correo', 120)),
            'direccion' => self::texto('nadador_direccion', 200),
            'medica'    => self::texto('nadador_condicion_medica', 500),
            'emer_nom'  => self::texto('nadador_emergencia_nombre', 100),
            'emer_tel'  => preg_replace('/\D/', '', self::texto('nadador_emergencia_telefono', 20)),
            'emer_par'  => self::texto('nadador_emergencia_parentesco', 40),
        ];
        if (($m = $this->motivoIdentificacion($n['tipo'], $n['ident'], 'del nadador')) !== '') return $this->respuesta('simple', 'Identificación', $m, 'error');
        if (!self::nombreValido($n['nombre1']) || !self::nombreValido($n['apellido1'])) {
            return $this->respuesta('simple', 'Faltan datos', 'Escriba al menos el primer nombre y el primer apellido del nadador, sólo con letras.', 'error');
        }
        if (!self::nombreValido($n['nombre2'], false) || !self::nombreValido($n['apellido2'], false)) {
            return $this->respuesta('simple', 'Nombre no válido', 'El segundo nombre o apellido del nadador tiene caracteres no permitidos.', 'error');
        }
        $f = \DateTime::createFromFormat('!Y-m-d', $n['fnac']);
        if (!$f || $f->format('Y-m-d') !== $n['fnac'] || $n['fnac'] > date('Y-m-d')) {
            return $this->respuesta('simple', 'Fecha de nacimiento', 'Indique una fecha de nacimiento válida.', 'error');
        }
        $edad = (int)$f->diff(new \DateTime('today'))->y;
        if ($edad > 100) return $this->respuesta('simple', 'Fecha de nacimiento', 'La fecha de nacimiento no es válida.', 'error');
        if ($n['genero'] === '') return $this->respuesta('simple', 'Faltan datos', 'Indique el sexo del nadador.', 'error');
        if ($n['emer_tel'] !== '' && !preg_match('/^\d{7,15}$/', $n['emer_tel'])) {
            return $this->respuesta('simple', 'Teléfono de emergencia', 'El teléfono de emergencia debe tener entre 7 y 15 dígitos.', 'error');
        }
        $esMenor = $edad < self::MAYORIA_EDAD;

        /* El adulto es su propio contacto: celular y correo obligatorios. */
        if (!$esMenor) {
            if (!preg_match('/^09\d{8}$/', $n['celular'])) return $this->respuesta('simple', 'Celular', 'Escriba su celular: 10 dígitos que empiezan con 09.', 'error');
            if (!filter_var($n['correo'], FILTER_VALIDATE_EMAIL)) return $this->respuesta('simple', 'Correo', 'Escriba un correo electrónico válido.', 'error');
        } else {
            $n['celular'] = $n['celular'] !== '' && preg_match('/^\d{7,15}$/', $n['celular']) ? $n['celular'] : '';
            $n['correo']  = filter_var($n['correo'], FILTER_VALIDATE_EMAIL) ? $n['correo'] : '';
        }

        /*----------  Representante (menor de edad)  ----------*/
        $r = null;
        if ($esMenor) {
            $r = [
                'tipo'       => ($_POST['rep_tipoidentificacion'] ?? 'CED') === 'PAS' ? 'PAS' : 'CED',
                'ident'      => strtoupper(self::texto('rep_identificacion', 20)),
                'nombres'    => self::texto('rep_nombres', 100),
                'apellidos'  => self::texto('rep_apellidos', 100),
                'parentesco' => self::texto('rep_parentesco', 40),
                'celular'    => preg_replace('/\D/', '', self::texto('rep_celular', 20)),
                'correo'     => mb_strtolower(self::texto('rep_correo', 120)),
                'direccion'  => self::texto('rep_direccion', 200),
            ];
            if (($m = $this->motivoIdentificacion($r['tipo'], $r['ident'], 'del representante')) !== '') return $this->respuesta('simple', 'Representante', $m, 'error');
            if ($r['ident'] === $n['ident']) return $this->respuesta('simple', 'Representante', 'El representante no puede ser el propio nadador.', 'error');
            if (!preg_match("/^[\\p{L} '.-]{2,100}$/u", $r['nombres']) || !preg_match("/^[\\p{L} '.-]{2,100}$/u", $r['apellidos'])) {
                return $this->respuesta('simple', 'Representante', 'Escriba los nombres y apellidos del representante, sólo con letras.', 'error');
            }
            if (!in_array($r['parentesco'], self::PARENTESCOS, true)) return $this->respuesta('simple', 'Representante', 'Elija el parentesco con el nadador.', 'error');
            if (!preg_match('/^09\d{8}$/', $r['celular'])) return $this->respuesta('simple', 'Representante', 'El celular del representante debe tener 10 dígitos y empezar con 09.', 'error');
            if (!filter_var($r['correo'], FILTER_VALIDATE_EMAIL)) return $this->respuesta('simple', 'Representante', 'Escriba un correo válido del representante: ahí le llegarán los recibos.', 'error');
        }

        /*----------  Guardar  ----------*/
        $pdo = $this->conectar();
        $ip  = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45);   /* REMOTE_ADDR, no X-Forwarded-For: ésa la pone el cliente */
        $ipBin = $ip !== '' ? @inet_pton($ip) : null;
        try {
            $pdo->beginTransaction();

            $st = $pdo->prepare("SELECT nadador_id FROM dsn_nadador WHERE nadador_identificacion = :i FOR UPDATE");
            $st->execute([':i' => $n['ident']]);
            if ($st->fetchColumn()) {
                $pdo->rollBack();
                /* No se dice nada más del registro existente: el formulario es público. */
                return $this->respuesta('simple', 'Ya está inscrito', 'La identificación ' . $n['ident'] . ' ya está registrada en Natación. Si necesita actualizar sus datos, comuníquese con la escuela.', 'warning');
            }

            $repId = null;
            if ($r) {
                $st = $pdo->prepare("SELECT representante_id FROM dsn_representante WHERE representante_identificacion = :i FOR UPDATE");
                $st->execute([':i' => $r['ident']]);
                $repId = (int)$st->fetchColumn() ?: null;
                if (!$repId) {
                    $pdo->prepare(
                        "INSERT INTO dsn_representante (representante_tipoidentificacion, representante_identificacion, representante_nombres,
                                representante_apellidos, representante_parentesco, representante_celular, representante_correo, representante_direccion)
                         VALUES (:t, :i, :n, :a, :p, :c, :co, :d)")
                        ->execute([':t' => $r['tipo'], ':i' => $r['ident'], ':n' => $r['nombres'], ':a' => $r['apellidos'], ':p' => $r['parentesco'],
                                   ':c' => $r['celular'], ':co' => $r['correo'], ':d' => $r['direccion'] ?: null]);
                    $repId = (int)$pdo->lastInsertId();
                    $this->auditar($pdo, 'representante', $repId, 'crear', ['identificacion' => $r['ident'], 'nombres' => $r['nombres'], 'apellidos' => $r['apellidos']], $ipBin);
                }
            }

            $pdo->prepare(
                "INSERT INTO dsn_nadador (nadador_piscinaid, nadador_tipoidentificacion, nadador_identificacion, nadador_primernombre,
                        nadador_segundonombre, nadador_apellidopaterno, nadador_apellidomaterno, nadador_fechanacimiento, nadador_genero,
                        nadador_celular, nadador_correo, nadador_direccion, nadador_representanteid, nadador_nivel, nadador_condicion_medica,
                        nadador_emergencia_nombre, nadador_emergencia_telefono, nadador_emergencia_parentesco, nadador_fechaingreso, nadador_estado)
                 VALUES (:p, :ti, :i, :n, :sn, :a, :sa, :f, :g, :c, :co, :di, :r, 'INI', :me, :en, :et, :ep, CURDATE(), 'A')")
                ->execute([
                    ':p' => $piscinaId, ':ti' => $n['tipo'], ':i' => $n['ident'], ':n' => $n['nombre1'], ':sn' => $n['nombre2'] ?: null,
                    ':a' => $n['apellido1'], ':sa' => $n['apellido2'] ?: null, ':f' => $n['fnac'], ':g' => $n['genero'],
                    ':c' => $n['celular'] ?: null, ':co' => $n['correo'] ?: null, ':di' => $n['direccion'] ?: ($r['direccion'] ?? '') ?: null,
                    ':r' => $repId, ':me' => $n['medica'] ?: null, ':en' => $n['emer_nom'] ?: null, ':et' => $n['emer_tel'] ?: null, ':ep' => $n['emer_par'] ?: null,
                ]);
            $nadadorId = (int)$pdo->lastInsertId();
            $this->auditar($pdo, 'nadador', $nadadorId, 'crear',
                ['identificacion' => $n['ident'], 'piscina' => $piscinaId, 'menor' => $esMenor, 'representante' => $repId], $ipBin);

            $ahora = date('Y-m-d H:i:s');
            $st = $pdo->prepare(
                "INSERT INTO dsn_consentimiento (consent_nadadorid, consent_representanteid, consent_tipo, consent_otorgado,
                        consent_origen, consent_fecha, consent_ip, consent_textohash)
                 VALUES (:n, :r, :t, :o, 'FORMULARIO', :f, :ip, :h)");
            foreach ($textos as $tipo => $b) {
                $st->execute([':n' => $nadadorId, ':r' => $repId, ':t' => $tipo, ':o' => $acepta[$tipo],
                              ':f' => $ahora, ':ip' => $ip ?: null, ':h' => hash('sha256', $b['texto'])]);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[inscripción natación] ' . $e->getMessage());
            if ($e instanceof \PDOException && ($e->errorInfo[1] ?? 0) === 1062) {
                return $this->respuesta('simple', 'Ya está inscrito', 'Esa identificación ya está registrada en Natación. Comuníquese con la escuela.', 'warning');
            }
            return $this->respuesta('simple', 'Error del servidor', 'No se pudo completar la inscripción. Intente más tarde.', 'error');
        }

        $_SESSION['natacion_registros'] = (int)($_SESSION['natacion_registros'] ?? 0) + 1;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));   /* el mismo envío no se repite */

        return json_encode([
            'tipo' => 'exito', 'icono' => 'success', 'titulo' => 'Inscripción registrada',
            'texto' => $n['nombre1'] . ' ' . $n['apellido1'] . ' quedó inscrito en ' . $piscina['piscina_nombre'] . '.',
            'nombre' => $n['nombre1'] . ' ' . $n['apellido1'], 'menor' => $esMenor,
            'csrf' => $_SESSION['csrf_token'],   /* para inscribir a un hermano sin recargar */
        ], JSON_UNESCAPED_UNICODE);
    }

    /** Fila de dsn_auditoria, como natacionController::auditar pero sin usuario: lo hizo el formulario público. */
    private function auditar(PDO $pdo, string $entidad, int $id, string $accion, array $despues, $ipBin): void
    {
        $pdo->prepare(
            "INSERT INTO dsn_auditoria (audit_entidad, audit_entidadid, audit_accion, audit_usuarioid, audit_usuario, audit_ip, audit_antes, audit_despues, audit_nota)
             VALUES (:e, :id, :a, NULL, 'Inscripción online', :ip, NULL, :d, 'Formulario público (ds_form/natacion.php)')")
            ->execute([':e' => $entidad, ':id' => $id, ':a' => $accion, ':ip' => $ipBin ?: null,
                       ':d' => json_encode($despues, JSON_UNESCAPED_UNICODE)]);
    }

    private function respuesta(string $tipo, string $titulo, string $texto, string $icono): string
    {
        return json_encode(['tipo' => $tipo, 'titulo' => $titulo, 'texto' => $texto, 'icono' => $icono], JSON_UNESCAPED_UNICODE);
    }
}
