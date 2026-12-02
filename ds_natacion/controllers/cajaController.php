<?php

namespace natacion\controllers;

use PDO;

/**
 * La caja de Natación: cobros por recibo, lo que se debe, egresos.
 *
 *
 * LO QUE SE DEBE NO SE GUARDA: SE CALCULA
 *
 * Una mensualidad se debe por cada mes de una inscripción a un curso
 * (CUR) o de un plan de uso (MEN), desde el mes de su inicio hasta el de
 * su fin —o hasta el mes en curso, si sigue activa—, al valor pactado. Lo
 * pagado de un mes es la suma de sus líneas de recibo no anuladas. El saldo
 * es la diferencia: así un mes admite abonos, y anular un recibo devuelve
 * la deuda sola, sin procesos mensuales que se olviden de correr.
 *
 * Sin prorrateo: el mes de inicio y el de retiro se deben completos. Quien
 * pacte otra cosa lo refleja en el valor de la inscripción o del plan.
 *
 *
 * UN COBRO ES UN RECIBO
 *
 * Numerado (secuencial del módulo), con una o varias líneas: mensualidades
 * (o abonos), entradas por cantidad e inscripción. El valor de las
 * entradas y de la inscripción sale de la tarifa, nunca del formulario. Un
 * recibo no se edita ni se borra: se anula con motivo, y queda.
 */
class cajaController extends natacionController
{
    /*======================================================================
      Períodos
      ====================================================================*/

    public static function periodoActual(): string
    {
        return date('Y-m');
    }

    public static function periodoMas(string $periodo, int $meses): string
    {
        return date('Y-m', strtotime($periodo . '-01 ' . ($meses >= 0 ? '+' : '') . $meses . ' months'));
    }

    /** Meses 'AAAA-MM' entre dos períodos, ambos incluidos. */
    public static function periodos(string $desde, string $hasta): array
    {
        $r = [];
        for ($p = $desde, $i = 0; $p <= $hasta && $i < 240; $p = self::periodoMas($p, 1), $i++) {
            $r[] = $p;
        }
        return $r;
    }

    /** Último mes que se puede cobrar de una obligación. */
    private static function ultimoPeriodo(?string $hasta, bool $conAdelanto): string
    {
        $tope = self::periodoMas(self::periodoActual(), $conAdelanto ? NATACION_MESES_ADELANTO : 0);
        if ($hasta) {
            $fin = substr($hasta, 0, 7);
            return $fin < $tope ? $fin : $tope;
        }
        return $tope;
    }

    /*======================================================================
      Cuentas: lo que debe cada nadador, mes a mes
      ====================================================================*/

    /**
     * Mensualidades con saldo de un nadador (o de todos los del alcance).
     *
     * Devuelve [nadador_id => [ítem, …]], cada ítem:
     *   clave    'CUR-12-2026-11'  (tipo, inscripción o plan, período)
     *   tipo     CUR | MEN
     *   concepto «Natación infantil» / «Uso libre adulto»
     *   periodo, mes (texto), valor, pagado, saldo, vencido (mes ya llegado)
     *
     * Con $conAdelanto incluye los meses venideros (NATACION_MESES_ADELANTO)
     * de lo que sigue activo, para cobrarlos por adelantado.
     */
    public function cuentas(int $nadadorId = 0, bool $conAdelanto = false): array
    {
        $filtro = $nadadorId > 0 ? ' AND n.nadador_id = :n' : '';
        $p      = $nadadorId > 0 ? [':n' => $nadadorId] : [];
        $alcance = $this->sqlPiscina('n.nadador_piscinaid');

        $obligaciones = array_merge(
            array_map(static fn ($f) => $f + ['tipo' => 'CUR'], $this->filas(
                "SELECT i.inscripcion_id AS ref, i.inscripcion_nadadorid AS nadador, i.inscripcion_desde AS desde,
                        i.inscripcion_hasta AS hasta, i.inscripcion_valor AS valor, i.inscripcion_estado AS estado, c.curso_nombre AS concepto
                   FROM dsn_inscripcion i
                   JOIN dsn_curso c ON c.curso_id = i.inscripcion_cursoid
                   JOIN dsn_nadador n ON n.nadador_id = i.inscripcion_nadadorid
                  WHERE i.inscripcion_valor > 0 AND $alcance $filtro", $p)),
            array_map(static fn ($f) => $f + ['tipo' => 'MEN'], $this->filas(
                "SELECT pl.plan_id AS ref, pl.plan_nadadorid AS nadador, pl.plan_desde AS desde,
                        pl.plan_hasta AS hasta, pl.plan_valor AS valor, pl.plan_estado AS estado, pl.plan_nombre AS concepto
                   FROM dsn_plan pl
                   JOIN dsn_nadador n ON n.nadador_id = pl.plan_nadadorid
                  WHERE pl.plan_valor > 0 AND $alcance $filtro", $p))
        );
        if (!$obligaciones) return [];

        /* Lo pagado, por obligación y mes: una consulta por tipo. */
        $pagado = [];
        foreach (['CUR' => 'pago_inscripcionid', 'MEN' => 'pago_planid'] as $tipo => $col) {
            $ids = array_map(static fn ($o) => (int)$o['ref'], array_filter($obligaciones, static fn ($o) => $o['tipo'] === $tipo));
            if (!$ids) continue;
            foreach ($this->filas(
                "SELECT $col AS ref, pago_periodo, SUM(pago_valor) AS total FROM dsn_pago
                  WHERE pago_estado = 'C' AND $col IN (" . implode(',', array_unique($ids)) . ")
                  GROUP BY $col, pago_periodo") as $f) {
                $pagado[$tipo . '-' . $f['ref'] . '-' . $f['pago_periodo']] = (float)$f['total'];
            }
        }

        $actual = self::periodoActual();
        $r = [];
        foreach ($obligaciones as $o) {
            $adelanto = $conAdelanto && $o['estado'] === 'A';
            foreach (self::periodos(substr($o['desde'], 0, 7), self::ultimoPeriodo($o['hasta'], $adelanto)) as $per) {
                $clave = $o['tipo'] . '-' . $o['ref'] . '-' . $per;
                $valor = (float)$o['valor'];
                $pag   = $pagado[$clave] ?? 0.0;
                $saldo = round($valor - $pag, 2);
                if ($saldo <= 0) continue;
                $r[(int)$o['nadador']][] = [
                    'clave' => $clave, 'tipo' => $o['tipo'], 'concepto' => $o['concepto'],
                    'periodo' => $per, 'mes' => self::mesTexto($per),
                    'valor' => $valor, 'pagado' => round($pag, 2), 'saldo' => $saldo,
                    'vencido' => $per <= $actual,
                ];
            }
        }
        foreach ($r as &$items) {
            usort($items, static fn ($a, $b) => [$a['periodo'], $a['tipo'], $a['concepto']] <=> [$b['periodo'], $b['tipo'], $b['concepto']]);
        }
        return $r;
    }

    /** Nadadores con mensualidades vencidas por cobrar, para «Por cobrar». */
    public function pendientes(): array
    {
        $cuentas = $this->cuentas();
        if (!$cuentas) return [];

        $datos = [];
        foreach ($this->filas(
            "SELECT n.nadador_id, n.nadador_identificacion, n.nadador_celular, p.piscina_nombre,
                    CONCAT_WS(' ', n.nadador_primernombre, n.nadador_apellidopaterno, n.nadador_apellidomaterno) AS nombre,
                    CONCAT(r.representante_nombres, ' ', r.representante_apellidos) AS representante, r.representante_celular
               FROM dsn_nadador n
               JOIN dsn_piscina p ON p.piscina_id = n.nadador_piscinaid
               LEFT JOIN dsn_representante r ON r.representante_id = n.nadador_representanteid
              WHERE n.nadador_id IN (" . implode(',', array_map('intval', array_keys($cuentas))) . ")") as $f) {
            $datos[(int)$f['nadador_id']] = $f;
        }

        $r = [];
        foreach ($cuentas as $nadador => $items) {
            $vencidos = array_values(array_filter($items, static fn ($i) => $i['vencido']));
            if (!$vencidos || !isset($datos[$nadador])) continue;
            $r[] = $datos[$nadador] + [
                'items'  => $vencidos,
                'meses'  => count(array_unique(array_column($vencidos, 'periodo'))),
                'saldo'  => round(array_sum(array_column($vencidos, 'saldo')), 2),
                'desde'  => $vencidos[0]['periodo'],
            ];
        }
        usort($r, static fn ($a, $b) => [$b['saldo'], $a['nombre']] <=> [$a['saldo'], $b['nombre']]);
        return $r;
    }

    /** Lo que la taquilla necesita de un nadador para cobrarle. */
    public function consultarCuenta(): string
    {
        if (!usuario_tiene_permiso('cobroForm')) return $this->json(['ok' => false, 'texto' => 'Sin permiso para cobrar.']);

        $id = $this->entero('nadador_id');
        $n  = $this->nadador($id);
        if (!$n || $n['nadador_estado'] !== 'A') return $this->json(['ok' => false, 'texto' => 'El nadador no existe o está inactivo.']);

        $items = $this->cuentas($id, true)[$id] ?? [];
        return $this->json([
            'ok' => true,
            'nadador' => [
                'id' => (int)$n['nadador_id'], 'nombre' => $n['nombre'], 'identificacion' => $n['nadador_identificacion'],
                'piscina' => (int)$n['nadador_piscinaid'], 'piscinaNombre' => $n['piscina_nombre'],
                'edad' => self::edad($n['nadador_fechanacimiento']),
                'representante' => $n['representante_nombres'] ? trim($n['representante_nombres'] . ' ' . $n['representante_apellidos']) : '',
            ],
            'pendientes' => array_values(array_filter($items, static fn ($i) => $i['vencido'])),
            'adelantos'  => array_values(array_filter($items, static fn ($i) => !$i['vencido'])),
        ]);
    }

    /*======================================================================
      Registrar un cobro
      ====================================================================*/

    public function registrarCobro(): string
    {
        if (!puede_crear('cobroForm')) return $this->sinPermiso('registrar cobros');

        $piscinaId = $this->entero('piscina_id');
        $nadadorId = $this->entero('nadador_id');
        $cliente   = $this->texto('cliente', 150);
        $fecha     = $this->texto('fecha', 10) ?: date('Y-m-d');
        $forma     = (string)($_POST['forma'] ?? '');
        $ref       = $this->texto('referencia', 60);
        $obs       = $this->texto('observacion', 300);

        if (!$this->piscinaPermitida($piscinaId, true)) return $this->error('Piscina no válida', 'Elija una piscina activa de sus sedes.');
        if (!self::fechaValida($fecha) || $fecha > date('Y-m-d') || $fecha < date('Y-m-d', strtotime('-30 days'))) {
            return $this->error('Fecha del cobro', 'La fecha del cobro debe ser de hoy o de los últimos 30 días.');
        }
        if (!isset(NATACION_FORMAS_PAGO[$forma])) return $this->error('Forma de pago', 'Elija cómo pagó.');
        if ($forma !== 'EFE' && $ref === '') return $this->error('Falta la referencia', 'Escriba el número de la transferencia, el depósito o el voucher.');

        $nadador = null;
        if ($nadadorId > 0) {
            $nadador = $this->nadador($nadadorId);
            if (!$nadador || $nadador['nadador_estado'] !== 'A') return $this->error('Nadador no válido', 'El nadador no existe o está inactivo.');
            if ((int)$nadador['nadador_piscinaid'] !== $piscinaId) return $this->error('Otra piscina', 'El nadador está registrado en otra piscina.');
            $cliente = '';
        }

        /* --- Las líneas que llegan --- */
        $meses = [];
        $claves = (array)($_POST['mes_clave'] ?? []);
        $montos = (array)($_POST['mes_monto'] ?? []);
        foreach ($claves as $k => $clave) {
            if (!preg_match('/^(CUR|MEN)-(\d{1,10})-(\d{4}-(0[1-9]|1[0-2]))$/', (string)$clave, $m)) {
                return $this->error('Mensualidad no válida', 'Recargue la pantalla e inténtelo otra vez.');
            }
            if (isset($meses[$clave])) return $this->error('Mensualidad repetida', 'Un mismo mes aparece dos veces en el cobro.');
            $monto = $this->dinero($montos[$k] ?? '');
            if ($monto <= 0) return $this->error('Valor no válido', 'Escriba un valor mayor que cero en cada mensualidad marcada.');
            $meses[$clave] = ['tipo' => $m[1], 'ref' => (int)$m[2], 'periodo' => $m[3], 'monto' => $monto];
        }
        if ($meses && !$nadador) return $this->error('Falta el nadador', 'Las mensualidades se cobran a un nadador registrado.');

        $tarifas = [];
        foreach ($this->tarifas($piscinaId) as $t) $tarifas[(int)$t['tarifa_id']] = $t;

        $entradas = [];
        $entTarifas = (array)($_POST['ent_tarifa'] ?? []);
        $entCant    = (array)($_POST['ent_cantidad'] ?? []);
        foreach ($entTarifas as $k => $tid) {
            $tid = (int)$tid;
            $cant = (int)($entCant[$k] ?? 0);
            if ($tid === 0 && $cant === 0) continue;
            if (!isset($tarifas[$tid]) || $tarifas[$tid]['tarifa_tipo'] !== 'ENT') return $this->error('Entrada no válida', 'Elija una tarifa de entrada de esta piscina.');
            if ($cant < 1 || $cant > 100) return $this->error('Cantidad', 'La cantidad de entradas debe estar entre 1 y 100.');
            $entradas[] = ['tarifa' => $tarifas[$tid], 'cantidad' => $cant];
        }

        $inscripcion = null;
        $insTarifa = $this->entero('ins_tarifa');
        if ($insTarifa > 0) {
            if (!$nadador) return $this->error('Falta el nadador', 'La inscripción se cobra a un nadador registrado.');
            if (!isset($tarifas[$insTarifa]) || $tarifas[$insTarifa]['tarifa_tipo'] !== 'INS') return $this->error('Inscripción no válida', 'Elija una tarifa de inscripción de esta piscina.');
            $inscripcion = $tarifas[$insTarifa];
        }

        if (!$meses && !$entradas && !$inscripcion) return $this->error('Nada que cobrar', 'Marque una mensualidad, agregue entradas o la inscripción.');

        return $this->enTransaccion(function (PDO $con) use ($piscinaId, $nadador, $cliente, $fecha, $forma, $ref, $obs, $meses, $entradas, $inscripcion) {
            $lineas = [];
            $nadadorId = $nadador ? (int)$nadador['nadador_id'] : null;

            /* Mensualidades: se bloquea la inscripción o el plan, y el saldo
               se recalcula aquí dentro. Dos cajas no pueden cobrar el mismo
               mes a la vez por encima de lo que se debe. */
            foreach ($meses as $mes) {
                if ($mes['tipo'] === 'CUR') {
                    $st = $con->prepare("SELECT i.inscripcion_desde AS desde, i.inscripcion_hasta AS hasta, i.inscripcion_valor AS valor,
                                                i.inscripcion_estado AS estado, c.curso_nombre AS concepto
                                           FROM dsn_inscripcion i JOIN dsn_curso c ON c.curso_id = i.inscripcion_cursoid
                                          WHERE i.inscripcion_id = :r AND i.inscripcion_nadadorid = :n FOR UPDATE");
                    $colPago = 'pago_inscripcionid';
                } else {
                    $st = $con->prepare("SELECT plan_desde AS desde, plan_hasta AS hasta, plan_valor AS valor,
                                                plan_estado AS estado, plan_nombre AS concepto
                                           FROM dsn_plan WHERE plan_id = :r AND plan_nadadorid = :n FOR UPDATE");
                    $colPago = 'pago_planid';
                }
                $st->execute([':r' => $mes['ref'], ':n' => $nadadorId]);
                $o = $st->fetch(PDO::FETCH_ASSOC);
                if (!$o) throw new ErrorNegocio('Mensualidad no válida', 'La inscripción o el plan no pertenecen a este nadador.');

                $etiqueta = ($mes['tipo'] === 'CUR' ? 'Curso ' : 'Uso de piscina · ') . $o['concepto'] . ' · ' . self::mesTexto($mes['periodo']);
                $ultimo = self::ultimoPeriodo($o['hasta'], $o['estado'] === 'A');
                if ($mes['periodo'] < substr($o['desde'], 0, 7) || $mes['periodo'] > $ultimo) {
                    throw new ErrorNegocio('Mes fuera de rango', $etiqueta . ': ese mes no corresponde a la inscripción o al plan.');
                }

                $st = $con->prepare("SELECT COALESCE(SUM(pago_valor), 0) FROM dsn_pago WHERE $colPago = :r AND pago_periodo = :p AND pago_estado = 'C'");
                $st->execute([':r' => $mes['ref'], ':p' => $mes['periodo']]);
                $saldo = round((float)$o['valor'] - (float)$st->fetchColumn(), 2);
                if ($saldo <= 0) throw new ErrorNegocio('Mes ya pagado', $etiqueta . ' ya está pagado.', 'warning');
                if ($mes['monto'] > $saldo + 0.001) {
                    throw new ErrorNegocio('Valor mayor que el saldo', $etiqueta . ': el saldo es ' . self::dinero2($saldo) . '.', 'warning');
                }

                $lineas[] = [
                    'tipo' => $mes['tipo'], 'tarifa' => null,
                    'plan' => $mes['tipo'] === 'MEN' ? $mes['ref'] : null,
                    'inscripcion' => $mes['tipo'] === 'CUR' ? $mes['ref'] : null,
                    'periodo' => $mes['periodo'], 'cantidad' => 1, 'unitario' => (float)$o['valor'], 'valor' => $mes['monto'],
                    'descripcion' => $etiqueta . ($mes['monto'] < $saldo ? ' (abono; queda ' . self::dinero2($saldo - $mes['monto']) . ')' : ''),
                ];
            }

            foreach ($entradas as $en) {
                $u = (float)$en['tarifa']['tarifa_valor'];
                $lineas[] = [
                    'tipo' => 'ENT', 'tarifa' => (int)$en['tarifa']['tarifa_id'], 'plan' => null, 'inscripcion' => null, 'periodo' => null,
                    'cantidad' => $en['cantidad'], 'unitario' => $u, 'valor' => round($u * $en['cantidad'], 2),
                    'descripcion' => 'Entrada ' . $en['tarifa']['tarifa_nombre'] . ($en['cantidad'] > 1 ? ' × ' . $en['cantidad'] : ''),
                ];
            }

            if ($inscripcion) {
                $u = (float)$inscripcion['tarifa_valor'];
                $lineas[] = [
                    'tipo' => 'INS', 'tarifa' => (int)$inscripcion['tarifa_id'], 'plan' => null, 'inscripcion' => null, 'periodo' => null,
                    'cantidad' => 1, 'unitario' => $u, 'valor' => $u, 'descripcion' => 'Inscripción ' . $inscripcion['tarifa_nombre'],
                ];
            }

            $total = round(array_sum(array_column($lineas, 'valor')), 2);
            if ($total <= 0) throw new ErrorNegocio('Nada que cobrar', 'El total del cobro es cero.');

            /* Número de recibo: el siguiente, con la tabla bloqueada al final
               del índice para que dos cobros simultáneos no tomen el mismo. */
            $numero = (int)$con->query("SELECT COALESCE(MAX(recibo_numero), 0) + 1 FROM dsn_recibo FOR UPDATE")->fetchColumn();

            $cab = [
                ':num' => $numero, ':p' => $piscinaId, ':n' => $nadadorId, ':cl' => $cliente ?: null, ':f' => $fecha,
                ':fo' => $forma, ':ref' => $ref ?: null, ':t' => $total, ':o' => $obs ?: null, ':u' => usuario_actual_id() ?: null,
            ];
            $this->ejecutar($con,
                "INSERT INTO dsn_recibo (recibo_numero, recibo_piscinaid, recibo_nadadorid, recibo_cliente, recibo_fecha, recibo_forma,
                        recibo_referencia, recibo_total, recibo_observacion, recibo_estado, recibo_usuarioid)
                 VALUES (:num, :p, :n, :cl, :f, :fo, :ref, :t, :o, 'C', :u)", $cab);
            $reciboId = (int)$con->lastInsertId();

            $ins = $con->prepare(
                "INSERT INTO dsn_pago (pago_reciboid, pago_tipo, pago_nadadorid, pago_tarifaid, pago_planid, pago_inscripcionid, pago_periodo,
                        pago_cantidad, pago_valor_unitario, pago_valor, pago_descripcion, pago_estado)
                 VALUES (:r, :t, :n, :ta, :pl, :in, :pe, :c, :u, :v, :d, 'C')");
            foreach ($lineas as $l) {
                $ins->execute([
                    ':r' => $reciboId, ':t' => $l['tipo'], ':n' => $nadadorId, ':ta' => $l['tarifa'], ':pl' => $l['plan'],
                    ':in' => $l['inscripcion'], ':pe' => $l['periodo'], ':c' => $l['cantidad'], ':u' => $l['unitario'],
                    ':v' => $l['valor'], ':d' => mb_substr($l['descripcion'], 0, 200),
                ]);
            }

            $this->auditar($con, 'recibo', $reciboId, 'crear', null, $cab + ['lineas' => $lineas]);

            return $this->alerta('redireccionar', 'Cobro registrado',
                'Recibo Nº ' . self::numeroRecibo($numero) . ' por ' . self::dinero2($total) . '.', 'success',
                APP_URL . 'reciboVer/?id=' . $reciboId);
        }, 'No se registró el cobro', 'No se guardó nada. Inténtelo otra vez.');
    }

    public static function numeroRecibo($n): string
    {
        return str_pad((string)(int)$n, 6, '0', STR_PAD_LEFT);
    }

    /*======================================================================
      Recibos: lectura y anulación
      ====================================================================*/

    /** «Martes 2 de diciembre de 2026» o «Del 01/12/2026 al 02/12/2026». */
    public static function periodoTexto(string $desde, string $hasta): string
    {
        if ($desde !== $hasta) {
            return 'Del ' . date('d/m/Y', strtotime($desde)) . ' al ' . date('d/m/Y', strtotime($hasta));
        }
        $meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $dias  = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
        $t = strtotime($desde);
        return ucfirst($dias[(int)date('w', $t)]) . ' ' . (int)date('j', $t) . ' de ' . $meses[(int)date('n', $t)] . ' de ' . date('Y', $t);
    }

    /** Filtros de fecha de un listado: del 1 del mes a hoy, por omisión. */
    public static function filtroFechas(array $q): array
    {
        $desde = (string)($q['desde'] ?? '');
        $hasta = (string)($q['hasta'] ?? '');
        if (!self::fechaValida($desde)) $desde = date('Y-m-01');
        if (!self::fechaValida($hasta)) $hasta = date('Y-m-d');
        if ($hasta < $desde) [$desde, $hasta] = [$hasta, $desde];
        return [$desde, $hasta];
    }

    private function condicionesRecibos(array $f): array
    {
        $w = ["r.recibo_fecha BETWEEN :d AND :h", $this->sqlPiscina('r.recibo_piscinaid')];
        $p = [':d' => $f['desde'], ':h' => $f['hasta']];
        if (!empty($f['piscina'])) { $w[] = 'r.recibo_piscinaid = :p'; $p[':p'] = (int)$f['piscina']; }
        if (!empty($f['forma']) && isset(NATACION_FORMAS_PAGO[$f['forma']])) { $w[] = 'r.recibo_forma = :fo'; $p[':fo'] = $f['forma']; }
        if (($f['estado'] ?? '') === 'A') $w[] = "r.recibo_estado = 'A'";
        elseif (($f['estado'] ?? '') !== 'T') $w[] = "r.recibo_estado = 'C'";
        if (!empty($f['tipo']) && isset(NATACION_CONCEPTOS[$f['tipo']])) {
            $w[] = 'EXISTS (SELECT 1 FROM dsn_pago x WHERE x.pago_reciboid = r.recibo_id AND x.pago_tipo = :ti)';
            $p[':ti'] = $f['tipo'];
        }
        return [implode(' AND ', $w), $p];
    }

    public function recibos(array $f, int $limite = 500): array
    {
        [$w, $p] = $this->condicionesRecibos($f);
        return $this->filas(
            "SELECT r.*, pi.piscina_nombre,
                    COALESCE(NULLIF(CONCAT_WS(' ', n.nadador_primernombre, n.nadador_apellidopaterno), ''), NULLIF(r.recibo_cliente, ''), 'Visitante') AS cliente,
                    (SELECT GROUP_CONCAT(DISTINCT x.pago_tipo ORDER BY x.pago_tipo) FROM dsn_pago x WHERE x.pago_reciboid = r.recibo_id) AS tipos,
                    (SELECT GROUP_CONCAT(x.pago_descripcion ORDER BY x.pago_id SEPARATOR ' · ') FROM dsn_pago x WHERE x.pago_reciboid = r.recibo_id) AS detalle,
                    u.usuario_usuario AS cajero
               FROM dsn_recibo r
               JOIN dsn_piscina pi ON pi.piscina_id = r.recibo_piscinaid
               LEFT JOIN dsn_nadador n ON n.nadador_id = r.recibo_nadadorid
               LEFT JOIN seguridad_usuario u ON u.usuario_id = r.recibo_usuarioid
              WHERE $w
              ORDER BY r.recibo_fecha DESC, r.recibo_numero DESC
              LIMIT " . max(1, min(2000, $limite)), $p);
    }

    /** Totales del filtro: cuántos, cuánto y cuánto por forma de pago (sólo cobrados). */
    public function totalesRecibos(array $f): array
    {
        [$w, $p] = $this->condicionesRecibos(['estado' => 'C'] + $f);
        $r = ['cantidad' => 0, 'total' => 0.0, 'formas' => []];
        foreach ($this->filas("SELECT r.recibo_forma, COUNT(*) AS c, SUM(r.recibo_total) AS t FROM dsn_recibo r WHERE $w GROUP BY r.recibo_forma", $p) as $x) {
            $r['cantidad'] += (int)$x['c'];
            $r['total']    += (float)$x['t'];
            $r['formas'][$x['recibo_forma']] = (float)$x['t'];
        }
        return $r;
    }

    /**
     * Desgloses del reporte de ingresos (2026-12-02), sobre TODO el filtro
     * (no sólo las filas que se listan): por concepto (líneas de los recibos
     * cobrados), por día y lo anulado. Pantalla, PDF y Excel usan éstos.
     */
    public function resumenIngresos(array $f): array
    {
        [$w, $p] = $this->condicionesRecibos(['estado' => 'C'] + $f);
        $r = ['conceptos' => [], 'dias' => [], 'anulados' => ['n' => 0, 'total' => 0.0]];
        foreach ($this->filas(
            "SELECT x.pago_tipo, COUNT(DISTINCT r.recibo_id) AS n, SUM(x.pago_valor) AS t
               FROM dsn_recibo r JOIN dsn_pago x ON x.pago_reciboid = r.recibo_id
              WHERE $w GROUP BY x.pago_tipo ORDER BY t DESC", $p) as $x) {
            $r['conceptos'][$x['pago_tipo']] = ['n' => (int)$x['n'], 'total' => (float)$x['t']];
        }
        foreach ($this->filas("SELECT r.recibo_fecha AS d, COUNT(*) AS n, SUM(r.recibo_total) AS t FROM dsn_recibo r WHERE $w GROUP BY r.recibo_fecha ORDER BY r.recibo_fecha", $p) as $x) {
            $r['dias'][$x['d']] = ['n' => (int)$x['n'], 'total' => (float)$x['t']];
        }
        [$wa, $pa] = $this->condicionesRecibos(['estado' => 'A'] + $f);
        $a = $this->fila("SELECT COUNT(*) AS n, COALESCE(SUM(r.recibo_total), 0) AS t FROM dsn_recibo r WHERE $wa", $pa);
        $r['anulados'] = ['n' => (int)($a['n'] ?? 0), 'total' => (float)($a['t'] ?? 0)];
        return $r;
    }

    /** Desgloses del reporte de egresos: por forma de pago, por día y lo anulado. */
    public function resumenEgresos(array $f): array
    {
        [$w, $p] = $this->condicionesEgresos(['estado' => 'C'] + $f);
        $r = ['formas' => [], 'dias' => [], 'anulados' => ['n' => 0, 'total' => 0.0]];
        foreach ($this->filas("SELECT e.egreso_forma AS k, COUNT(*) AS n, SUM(e.egreso_valor) AS t FROM dsn_egreso e WHERE $w GROUP BY e.egreso_forma ORDER BY t DESC", $p) as $x) {
            $r['formas'][$x['k']] = ['n' => (int)$x['n'], 'total' => (float)$x['t']];
        }
        foreach ($this->filas("SELECT e.egreso_fecha AS d, COUNT(*) AS n, SUM(e.egreso_valor) AS t FROM dsn_egreso e WHERE $w GROUP BY e.egreso_fecha ORDER BY e.egreso_fecha", $p) as $x) {
            $r['dias'][$x['d']] = ['n' => (int)$x['n'], 'total' => (float)$x['t']];
        }
        [$wa, $pa] = $this->condicionesEgresos(['estado' => 'A'] + $f);
        $a = $this->fila("SELECT COUNT(*) AS n, COALESCE(SUM(e.egreso_valor), 0) AS t FROM dsn_egreso e WHERE $wa", $pa);
        $r['anulados'] = ['n' => (int)($a['n'] ?? 0), 'total' => (float)($a['t'] ?? 0)];
        return $r;
    }

    public function recibo(int $id): ?array
    {
        return $this->fila(
            "SELECT r.*, pi.piscina_nombre, pi.piscina_sedeid, s.sede_nombre, s.sede_direccion, s.sede_telefono, s.sede_email,
                    CONCAT_WS(' ', n.nadador_primernombre, n.nadador_segundonombre, n.nadador_apellidopaterno, n.nadador_apellidomaterno) AS nadador,
                    n.nadador_identificacion, n.nadador_correo, n.nadador_celular,
                    CONCAT(rp.representante_nombres, ' ', rp.representante_apellidos) AS representante, rp.representante_identificacion,
                    rp.representante_id, rp.representante_correo, rp.representante_celular, rp.representante_parentesco,
                    u.usuario_usuario AS cajero, ua.usuario_usuario AS anulado_por
               FROM dsn_recibo r
               JOIN dsn_piscina pi ON pi.piscina_id = r.recibo_piscinaid
               LEFT JOIN general_sede s ON s.sede_id = pi.piscina_sedeid
               LEFT JOIN dsn_nadador n ON n.nadador_id = r.recibo_nadadorid
               LEFT JOIN dsn_representante rp ON rp.representante_id = n.nadador_representanteid
               LEFT JOIN seguridad_usuario u ON u.usuario_id = r.recibo_usuarioid
               LEFT JOIN seguridad_usuario ua ON ua.usuario_id = r.recibo_anulado_usuarioid
              WHERE r.recibo_id = :id AND " . $this->sqlPiscina('r.recibo_piscinaid'),
            [':id' => $id]
        );
    }

    public function lineasRecibo(int $reciboId): array
    {
        return $this->filas("SELECT * FROM dsn_pago WHERE pago_reciboid = :r ORDER BY pago_id", [':r' => $reciboId]);
    }

    /*======================================================================
      Recibos: PDF y envío (2026-12-02, como Fútbol › pagosRecibo y
      Arena › reciboPago)
      ====================================================================*/

    /**
     * A quién se le envía el recibo: el representante del nadador si lo
     * tiene (el menor no recibe), si no el propio nadador; el visitante de
     * taquilla no tiene datos de contacto.
     */
    public static function destinatarioRecibo(array $r): array
    {
        $limpio = static fn ($t) => trim(preg_replace('/\s+/u', ' ', (string)$t));
        if ($limpio($r['representante'] ?? '') !== '') {
            return ['nombre' => $limpio($r['representante']), 'quien' => 'representante',
                    'subtitulo' => 'Representante de ' . $limpio($r['nadador']),
                    'correo' => trim((string)$r['representante_correo']), 'celular' => trim((string)$r['representante_celular']),
                    'ficha' => 'representanteForm/?id=' . (int)$r['representante_id']];
        }
        if ($limpio($r['nadador'] ?? '') !== '') {
            return ['nombre' => $limpio($r['nadador']), 'quien' => 'nadador', 'subtitulo' => 'Nadador titular',
                    'correo' => trim((string)$r['nadador_correo']), 'celular' => trim((string)$r['nadador_celular']),
                    'ficha' => 'nadadorForm/?id=' . (int)$r['recibo_nadadorid']];
        }
        return ['nombre' => $limpio($r['recibo_cliente'] ?? '') ?: 'Consumidor final', 'quien' => 'visitante',
                'subtitulo' => 'Visitante', 'correo' => '', 'celular' => '', 'ficha' => ''];
    }

    /** «Veinticinco dólares con 50/100» (la misma regla que Arena). */
    public static function montoEnLetras(float $valor): string
    {
        $entero = (int)floor(round($valor, 2));
        $cent   = (int)round((round($valor, 2) - $entero) * 100);
        $texto  = $entero === 0 ? 'cero' : self::apocope(self::letras($entero));
        return ucfirst($texto) . ' ' . ($entero === 1 ? 'dólar' : 'dólares') . ' con ' . str_pad((string)$cent, 2, '0', STR_PAD_LEFT) . '/100';
    }

    private static function apocope(string $t): string
    {
        return preg_replace(['/veintiuno$/u', '/uno$/u'], ['veintiún', 'un'], $t);
    }

    private static function letras(int $n): string
    {
        static $base = ['cero', 'uno', 'dos', 'tres', 'cuatro', 'cinco', 'seis', 'siete', 'ocho', 'nueve',
            'diez', 'once', 'doce', 'trece', 'catorce', 'quince', 'dieciséis', 'diecisiete', 'dieciocho',
            'diecinueve', 'veinte', 'veintiuno', 'veintidós', 'veintitrés', 'veinticuatro', 'veinticinco',
            'veintiséis', 'veintisiete', 'veintiocho', 'veintinueve'];
        static $decenas  = [3 => 'treinta', 'cuarenta', 'cincuenta', 'sesenta', 'setenta', 'ochenta', 'noventa'];
        static $centenas = [1 => 'ciento', 'doscientos', 'trescientos', 'cuatrocientos', 'quinientos',
            'seiscientos', 'setecientos', 'ochocientos', 'novecientos'];
        if ($n >= 1000000) {
            $m = intdiv($n, 1000000); $resto = $n % 1000000;
            return ($m === 1 ? 'un millón' : self::apocope(self::letras($m)) . ' millones') . ($resto ? ' ' . self::letras($resto) : '');
        }
        if ($n >= 1000) {
            $k = intdiv($n, 1000); $resto = $n % 1000;
            return ($k === 1 ? 'mil' : self::apocope(self::letras($k)) . ' mil') . ($resto ? ' ' . self::letras($resto) : '');
        }
        if ($n >= 100) {
            if ($n === 100) return 'cien';
            $resto = $n % 100;
            return $centenas[intdiv($n, 100)] . ($resto ? ' ' . self::letras($resto) : '');
        }
        if ($n < 30) return $base[$n];
        $u = $n % 10;
        return $decenas[intdiv($n, 10)] . ($u ? ' y ' . $base[$u] : '');
    }

    /**
     * El PDF del recibo, en memoria: lo abren «Ver / imprimir» y
     * «Descargar», va adjunto por correo y es el archivo que se comparte
     * por WhatsApp. Ancho de media hoja (210 mm) y alto según las líneas.
     * FPDF trabaja en Windows-1252: todo texto pasa por $t().
     */
    public function reciboPdf(array $r, array $lineas): string
    {
        require_once DS_HUB_PATH . 'ds_futbol/app/lib/fpdf.php';
        require_once DS_HUB_PATH . 'ds_futbol/app/lib/barcode.php';

        $t      = static fn ($s) => mb_convert_encoding((string)$s, 'Windows-1252', 'UTF-8');
        $din    = static fn ($v) => '$' . number_format((float)$v, 2);
        $corta  = static function ($pdf, string $s, float $ancho): string {
            while ($pdf->GetStringWidth($s) > $ancho && strlen($s) > 4) { $s = substr($s, 0, -4) . '...'; }
            return $s;
        };
        $sede    = (int)$r['piscina_sedeid'];
        $numero  = self::numeroRecibo($r['recibo_numero']);
        $anulado = $r['recibo_estado'] === 'A';
        $dest    = self::destinatarioRecibo($r);
        $maxL    = 14;                                   /* líneas que caben; el resto se resume */
        $nL      = min(count($lineas), $maxL) + (count($lineas) > $maxL ? 1 : 0);
        /* Cabecera y datos (91) + títulos (6) + líneas + total (10) + QR (27)
           + «Emitido…» (4) + el pie del sistema (ds_pdf_pie, ~9). */
        $alto    = 147 + $nL * 6;

        /* FPDF ordena el tamaño (lado menor, lado mayor): con más de 210 mm
           de alto la hoja tiene que ir en vertical o se gira y se corta. */
        $pdf = new \FPDF($alto <= 210 ? 'L' : 'P', 'mm', [$alto, 210]);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetTitle($t('Recibo Nº ' . $numero), false);
        $pdf->AddPage();
        $pdf->SetLineWidth(0.1);

        /* Cabecera: logo, organización y piscina; número y fecha. */
        $pdf->Rect(10, 10, 190, 40);
        ds_logo_dibujar($pdf, $sede, 15, 14, 30, 30);
        $org = $t(ds_nombre_organizacion_may($sede));
        $tam = 12;
        $pdf->SetFont('Arial', 'B', $tam);
        while ($tam > 9 && $pdf->GetStringWidth($org) > 85) { $tam -= 0.5; $pdf->SetFontSize($tam); }
        $pdf->SetXY(50, 14); $pdf->Cell(85, 6, $corta($pdf, $org, 85), 0, 0, 'L');
        $pdf->SetFont('Arial', '', 8);
        $pdf->SetXY(50, 20); $pdf->Cell(85, 5, $t('Natación · ' . $r['piscina_nombre']), 0, 0, 'L');
        $y = 27;
        foreach (['Dirección: ' => $r['sede_direccion'], 'Teléfono: ' => $r['sede_telefono'], 'Correo: ' => $r['sede_email']] as $et => $v) {
            if (trim((string)$v) === '') continue;
            $pdf->SetXY(50, $y); $pdf->Cell(85, 5, $corta($pdf, $t($et . $v), 85), 0, 0, 'L'); $y += 5;
        }

        $pdf->Rect(140, 14, 55, 15);
        $pdf->SetXY(140, 15); $pdf->SetFont('Arial', '', 7);  $pdf->Cell(55, 4, 'RECIBO DE PAGO', 0, 0, 'C');
        $pdf->SetXY(140, 20); $pdf->SetFont('Arial', 'B', 14); $pdf->Cell(55, 8, $t('Nº ' . $numero), 0, 0, 'C');
        $pdf->Rect(140, 35, 55, 10); $pdf->Line(140, 38, 195, 38);
        $pdf->Line(158.3, 35, 158.3, 45); $pdf->Line(176.6, 35, 176.6, 45);
        $pdf->SetXY(140, 31); $pdf->SetFont('Arial', '', 7); $pdf->Cell(55, 4, 'Fecha de pago', 0, 0, 'L');
        $pdf->SetFont('Arial', '', 5);
        foreach (['DIA', 'MES', $t('AÑO')] as $k => $et) { $pdf->SetXY(140 + $k * 18.33, 35); $pdf->Cell(18.33, 3, $et, 0, 0, 'C'); }
        $pdf->SetFont('Arial', '', 9);
        $fp = strtotime($r['recibo_fecha']);
        foreach ([date('d', $fp), date('m', $fp), date('Y', $fp)] as $k => $v) { $pdf->SetXY(140 + $k * 18.33, 38); $pdf->Cell(18.33, 7, $v, 0, 0, 'C'); }

        /* Datos: por, de quién, en letras, forma de pago. */
        $pdf->Rect(10, 51, 190, 37);
        foreach ([60, 67, 74, 81] as $yy) { $pdf->Line(10, $yy, 200, $yy); }
        $pdf->SetXY(15, 52); $pdf->SetFont('Arial', 'B', 11); $pdf->Cell(25, 8, 'POR', 0, 0, 'L');
        $pdf->SetXY(46, 52); $pdf->Cell(40, 8, $din($r['recibo_total']), 0, 0, 'L');
        if ($anulado) {
            $pdf->SetTextColor(185, 28, 28); $pdf->SetDrawColor(185, 28, 28); $pdf->SetLineWidth(0.6);
            $pdf->Rect(150, 52.5, 45, 7); $pdf->SetXY(150, 52.5); $pdf->Cell(45, 7, 'ANULADO', 0, 0, 'C');
            $pdf->SetTextColor(0); $pdf->SetDrawColor(0); $pdf->SetLineWidth(0.1);
        }
        $de = $r['nadador']
            ? trim(preg_replace('/\s+/u', ' ', $r['nadador'])) . ($r['nadador_identificacion'] ? ' · ' . $r['nadador_identificacion'] : '')
              . ($dest['quien'] === 'representante' ? ' (repr. ' . $dest['nombre'] . ')' : '')
            : $dest['nombre'];
        $filas = [
            [61, 'Recibí de:',       $de],
            [68, 'La cantidad de:',  self::montoEnLetras((float)$r['recibo_total'])],
            [75, 'Forma de pago:',   (NATACION_FORMAS_PAGO[$r['recibo_forma']] ?? $r['recibo_forma']) . ($r['recibo_referencia'] ? ' · Ref. ' . $r['recibo_referencia'] : '')],
            [82, 'Observación:',     (string)$r['recibo_observacion']],
        ];
        foreach ($filas as [$yy, $et, $val]) {
            $pdf->SetXY(15, $yy); $pdf->SetFont('Arial', 'B', 10); $pdf->Cell(30, 5, $t($et), 0, 0, 'L');
            $pdf->SetXY(46, $yy); $pdf->SetFont('Arial', '', 9.5);
            $pdf->Cell(150, 5, $corta($pdf, $t($val !== '' ? $val : '—'), 150), 0, 0, 'L');
        }

        /* Conceptos */
        $y = 91;
        $pdf->SetFillColor(240, 240, 240);
        $pdf->SetXY(10, $y); $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell(140, 6, 'POR CONCEPTO DE', 1, 0, 'L', true); $pdf->Cell(15, 6, 'CANT.', 1, 0, 'C', true); $pdf->Cell(35, 6, 'VALOR', 1, 0, 'R', true);
        $y += 6;
        $pdf->SetFont('Arial', '', 9);
        foreach (array_slice($lineas, 0, $maxL) as $l) {
            $pdf->SetXY(10, $y);
            $pdf->Cell(140, 6, $corta($pdf, ' ' . $t($l['pago_descripcion']), 138), 'LR', 0, 'L');
            $pdf->Cell(15, 6, (string)(int)$l['pago_cantidad'], 'LR', 0, 'C');
            $pdf->Cell(35, 6, $din($l['pago_valor']) . ' ', 'LR', 0, 'R');
            $y += 6;
        }
        if (count($lineas) > $maxL) {
            $resto = array_slice($lineas, $maxL);
            $pdf->SetXY(10, $y);
            $pdf->Cell(140, 6, $t(' … y ' . count($resto) . ' conceptos más'), 'LR', 0, 'L');
            $pdf->Cell(15, 6, '', 'LR'); $pdf->Cell(35, 6, $din(array_sum(array_column($resto, 'pago_valor'))) . ' ', 'LR', 0, 'R');
            $y += 6;
        }
        $pdf->SetXY(10, $y); $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(155, 8, 'TOTAL ', 1, 0, 'R'); $pdf->Cell(35, 8, $din($r['recibo_total']) . ' ', 1, 0, 'R');
        $y += 10;

        /* Pie: quién atendió a la izquierda, QR a la derecha. */
        $pdf->SetFont('Arial', '', 8);
        $pdf->SetXY(15, $y + 4);  $pdf->Cell(100, 5, $t('Atendido por: ' . ($r['cajero'] ?: '—')), 0, 0, 'L');
        $pdf->SetXY(15, $y + 9);  $pdf->Cell(100, 5, $t('Registrado: ' . date('d/m/Y H:i', strtotime($r['recibo_creado']))), 0, 0, 'L');
        if ($anulado) {
            $pdf->SetTextColor(185, 28, 28);
            $pdf->SetXY(15, $y + 14); $pdf->Cell(110, 5, $corta($pdf, $t('Anulado el ' . date('d/m/Y H:i', strtotime((string)$r['recibo_anulado_fecha'])) . ': ' . $r['recibo_anulado_motivo']), 110), 0, 0, 'L');
            $pdf->SetTextColor(0);
        }
        $tmp = '';
        try {
            $qr = (new \barcode_generator())->render_image('qr',
                      'Recibo Natacion ' . $numero . "\nUSD " . number_format((float)$r['recibo_total'], 2)
                      . "\n" . date('d/m/Y', $fp) . "\n" . $r['piscina_nombre'] . ($anulado ? "\nANULADO" : ''),
                      ['sx' => 4, 'sy' => 4, 'p' => -12]);
            $lienzo = imagecreatetruecolor(imagesx($qr), imagesy($qr));
            imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, 255, 255, 255));
            imagecopy($lienzo, $qr, 0, 0, 0, 0, imagesx($qr), imagesy($qr));
            imagedestroy($qr);
            $tmp = (string)tempnam(sys_get_temp_dir(), 'qrnt');
            imagejpeg($lienzo, $tmp, 95);
            imagedestroy($lienzo);
            $pdf->Image($tmp, 168, $y, 27, 27, 'JPG');   /* JPEG: sin zlib en el hosting (ver Arena) */
        } catch (\Throwable $e) {
            error_log('[DS pdf] recibo natación ' . $numero . ' sin QR: ' . $e->getMessage());
        }
        if ($tmp !== '') { @unlink($tmp); }

        $pdf->SetXY(10, $y + 28); $pdf->SetFont('Arial', '', 6);
        $pdf->Cell(190, 2.4, $t('Emitido el ' . date('d/m/Y H:i') . ' · Este recibo no reemplaza al comprobante electrónico del SRI.'), 0, 0, 'C');

        return $pdf->Output('S');
    }

    /** Quién puede enviar un recibo: quien cobra o quien lleva los ingresos. */
    public static function puedeEnviarRecibo(): bool
    {
        return puede_crear('cobroForm') || puede_editar('ingresoList');
    }

    /**
     * Envía el recibo en PDF por correo. Puerta AJAX: «enviarReciboCorreo».
     * Como en Arena: mail() del servidor, todo en UTF-8 (RFC 2047). Queda
     * en la auditoría a qué correo se envió (LOPDP: trazabilidad).
     */
    public function enviarReciboCorreo(): string
    {
        if (!self::puedeEnviarRecibo()) return $this->sinPermiso('enviar recibos');

        $r = $this->recibo($this->entero('recibo_id'));
        if (!$r) return $this->error('Recibo no encontrado', 'El recibo no existe o no pertenece a sus sedes.');
        if ($r['recibo_estado'] === 'A') return $this->error('Recibo anulado', 'Un recibo anulado no se envía.');

        $correo = trim((string)($_POST['correo'] ?? ''));
        if (mb_strlen($correo) > 120 || !filter_var($correo, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n,;]/', $correo)) {
            return $this->error('Correo no válido', 'Revise la dirección de correo del destinatario.');
        }
        $nota = trim(mb_substr((string)($_POST['nota'] ?? ''), 0, 500));

        $numero = self::numeroRecibo($r['recibo_numero']);
        $dest   = self::destinatarioRecibo($r);
        $sede   = (int)$r['piscina_sedeid'];
        $org    = ds_nombre_organizacion($sede);
        $desde  = ds_email_organizacion($sede) ?: (string)ini_get('sendmail_from');
        $enc    = static fn (string $s): string => '=?UTF-8?B?' . base64_encode($s) . '?=';
        $lineas = $this->lineasRecibo((int)$r['recibo_id']);

        $detalle = '';
        foreach ($lineas as $l) { $detalle .= '  · ' . $l['pago_descripcion'] . ': USD ' . number_format((float)$l['pago_valor'], 2) . "\r\n"; }
        $cuerpo = 'Estimado/a ' . $dest['nombre'] . ",\r\n\r\n"
                . 'Adjunto encontrará el recibo Nº ' . $numero . ' de ' . $org . ' (Natación · ' . $r['piscina_nombre'] . ")"
                . ($r['nadador'] && $dest['quien'] === 'representante' ? ', por los pagos de ' . trim(preg_replace('/\s+/u', ' ', $r['nadador'])) : '') . ":\r\n\r\n"
                . $detalle
                . '  Total pagado: USD ' . number_format((float)$r['recibo_total'], 2) . "\r\n"
                . '  Fecha: ' . date('d/m/Y', strtotime($r['recibo_fecha'])) . "\r\n"
                . ($nota !== '' ? "\r\n" . $nota . "\r\n" : '')
                . "\r\nGracias por su preferencia.\r\n" . $org . "\r\n";

        $limite = 'nt' . bin2hex(random_bytes(12));
        $archivo = 'Recibo-Natacion-' . $numero . '.pdf';
        $cabeceras = 'From: ' . $enc($org) . ' <' . $desde . ">\r\n"
                   . "MIME-Version: 1.0\r\n"
                   . 'Content-Type: multipart/mixed; boundary="' . $limite . '"';
        $mensaje = "--$limite\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                 . chunk_split(base64_encode($cuerpo)) . "\r\n"
                 . "--$limite\r\nContent-Type: application/pdf; name=\"$archivo\"\r\nContent-Transfer-Encoding: base64\r\n"
                 . "Content-Disposition: attachment; filename=\"$archivo\"\r\n\r\n"
                 . chunk_split(base64_encode($this->reciboPdf($r, $lineas))) . "\r\n"
                 . "--$limite--";

        /* Sin servidor de correo, mail() avisa con un warning: que no se cuele en el JSON. */
        $enviado = @mail($correo, $enc('Recibo Nº ' . $numero . ' · ' . $org), $mensaje, $cabeceras);

        $con = $this->con();
        if ($con) {
            try { $this->auditar($con, 'recibo', (int)$r['recibo_id'], 'enviar', null, ['correo' => $correo, 'enviado' => $enviado], 'Recibo por correo'); }
            catch (\Throwable $e) { $this->registrarError('Auditoría del envío del recibo', $e); }
        }

        return $enviado
            ? $this->alerta('simple', 'Recibo enviado', 'Se envió el recibo Nº ' . $numero . ' a ' . $correo . '.')
            : $this->error('No se pudo enviar el correo',
                'El servidor de correo no respondió. Descargue el PDF o envíelo por WhatsApp, o inténtelo más tarde.');
    }

    public function recibosNadador(int $nadadorId, int $limite = 30): array
    {
        return $this->filas(
            "SELECT r.recibo_id, r.recibo_numero, r.recibo_fecha, r.recibo_total, r.recibo_forma, r.recibo_estado,
                    (SELECT GROUP_CONCAT(x.pago_descripcion ORDER BY x.pago_id SEPARATOR ' · ') FROM dsn_pago x WHERE x.pago_reciboid = r.recibo_id) AS detalle
               FROM dsn_recibo r
              WHERE r.recibo_nadadorid = :n AND " . $this->sqlPiscina('r.recibo_piscinaid') . "
              ORDER BY r.recibo_fecha DESC, r.recibo_numero DESC LIMIT " . max(1, min(200, $limite)),
            [':n' => $nadadorId]
        );
    }

    public function anularRecibo(): string
    {
        if (!puede_eliminar('ingresoList')) return $this->sinPermiso('anular cobros');

        $id     = $this->entero('recibo_id');
        $motivo = $this->texto('motivo', 250);
        if (mb_strlen($motivo) < 10) return $this->error('Falta el motivo', 'Explique en al menos 10 caracteres por qué se anula el recibo.');

        $recibo = $this->recibo($id);
        if (!$recibo) return $this->error('Recibo no encontrado', 'El recibo no existe o no pertenece a sus sedes.');

        return $this->enTransaccion(function (PDO $con) use ($recibo, $motivo) {
            $st = $con->prepare("SELECT recibo_estado FROM dsn_recibo WHERE recibo_id = :id FOR UPDATE");
            $st->execute([':id' => $recibo['recibo_id']]);
            if ($st->fetchColumn() !== 'C') throw new ErrorNegocio('Ya anulado', 'El recibo ya estaba anulado.', 'warning');

            $this->ejecutar($con,
                "UPDATE dsn_recibo SET recibo_estado = 'A', recibo_anulado_usuarioid = :u, recibo_anulado_fecha = NOW(), recibo_anulado_motivo = :m
                  WHERE recibo_id = :id", [':u' => usuario_actual_id() ?: null, ':m' => $motivo, ':id' => $recibo['recibo_id']]);
            $this->ejecutar($con, "UPDATE dsn_pago SET pago_estado = 'A' WHERE pago_reciboid = :id", [':id' => $recibo['recibo_id']]);
            $this->auditar($con, 'recibo', (int)$recibo['recibo_id'], 'anular',
                ['numero' => $recibo['recibo_numero'], 'total' => $recibo['recibo_total'], 'fecha' => $recibo['recibo_fecha']], null, $motivo);

            return $this->alerta('recargar', 'Recibo anulado',
                'El recibo Nº ' . self::numeroRecibo($recibo['recibo_numero']) . ' ya no suma en caja. Las mensualidades que pagaba vuelven a quedar pendientes.');
        }, 'No se anuló el recibo', 'Inténtelo otra vez.');
    }

    /*======================================================================
      Egresos
      ====================================================================*/

    private function condicionesEgresos(array $f): array
    {
        $w = ["e.egreso_fecha BETWEEN :d AND :h", $this->sqlPiscina('e.egreso_piscinaid')];
        $p = [':d' => $f['desde'], ':h' => $f['hasta']];
        if (!empty($f['piscina'])) { $w[] = 'e.egreso_piscinaid = :p'; $p[':p'] = (int)$f['piscina']; }
        if (!empty($f['categoria']) && isset(NATACION_CATEGORIAS_EGRESO[$f['categoria']])) { $w[] = 'e.egreso_categoria = :c'; $p[':c'] = $f['categoria']; }
        if (($f['estado'] ?? '') === 'A') $w[] = "e.egreso_estado = 'A'";
        elseif (($f['estado'] ?? '') !== 'T') $w[] = "e.egreso_estado = 'C'";
        return [implode(' AND ', $w), $p];
    }

    public function egresos(array $f, int $limite = 500): array
    {
        [$w, $p] = $this->condicionesEgresos($f);
        return $this->filas(
            "SELECT e.*, pi.piscina_nombre, u.usuario_usuario AS registrado_por, ua.usuario_usuario AS anulado_por
               FROM dsn_egreso e
               JOIN dsn_piscina pi ON pi.piscina_id = e.egreso_piscinaid
               LEFT JOIN seguridad_usuario u ON u.usuario_id = e.egreso_usuarioid
               LEFT JOIN seguridad_usuario ua ON ua.usuario_id = e.egreso_anulado_usuarioid
              WHERE $w
              ORDER BY e.egreso_fecha DESC, e.egreso_id DESC
              LIMIT " . max(1, min(2000, $limite)), $p);
    }

    public function totalesEgresos(array $f): array
    {
        [$w, $p] = $this->condicionesEgresos(['estado' => 'C'] + $f);
        $r = ['cantidad' => 0, 'total' => 0.0, 'categorias' => []];
        foreach ($this->filas("SELECT e.egreso_categoria, COUNT(*) AS c, SUM(e.egreso_valor) AS t FROM dsn_egreso e WHERE $w GROUP BY e.egreso_categoria", $p) as $x) {
            $r['cantidad'] += (int)$x['c'];
            $r['total']    += (float)$x['t'];
            $r['categorias'][$x['egreso_categoria']] = (float)$x['t'];
        }
        return $r;
    }

    public function registrarEgreso(): string
    {
        if (!puede_crear('egresoList')) return $this->sinPermiso('registrar egresos');

        $d = [
            ':p'   => $this->entero('egreso_piscinaid'),
            ':f'   => $this->texto('egreso_fecha', 10) ?: date('Y-m-d'),
            ':c'   => (string)($_POST['egreso_categoria'] ?? ''),
            ':co'  => $this->texto('egreso_concepto', 160),
            ':b'   => $this->texto('egreso_beneficiario', 150) ?: null,
            ':cp'  => $this->texto('egreso_comprobante', 60) ?: null,
            ':v'   => $this->dinero($_POST['egreso_valor'] ?? ''),
            ':fo'  => (string)($_POST['egreso_forma'] ?? ''),
            ':ref' => $this->texto('egreso_referencia', 60) ?: null,
            ':o'   => $this->texto('egreso_observacion', 300) ?: null,
            ':u'   => usuario_actual_id() ?: null,
        ];

        if (!$this->piscinaPermitida($d[':p'])) return $this->error('Piscina no válida', 'Elija una piscina de sus sedes.');
        if (!self::fechaValida($d[':f']) || $d[':f'] > date('Y-m-d') || $d[':f'] < date('Y-m-d', strtotime('-60 days'))) {
            return $this->error('Fecha', 'La fecha del egreso debe ser de hoy o de los últimos 60 días.');
        }
        if (!isset(NATACION_CATEGORIAS_EGRESO[$d[':c']])) return $this->error('Categoría', 'Elija la categoría del egreso.');
        if ($d[':co'] === '') return $this->error('Concepto', 'Escriba en qué se gastó.');
        if ($d[':v'] <= 0 || $d[':v'] > 100000) return $this->error('Valor', 'Escriba un valor mayor que cero.');
        if (!isset(NATACION_FORMAS_PAGO[$d[':fo']])) return $this->error('Forma de pago', 'Elija cómo se pagó.');
        if ($d[':fo'] !== 'EFE' && !$d[':ref']) return $this->error('Falta la referencia', 'Escriba el número de la transferencia, el depósito o el voucher.');

        return $this->enTransaccion(function (PDO $con) use ($d) {
            $this->ejecutar($con,
                "INSERT INTO dsn_egreso (egreso_piscinaid, egreso_fecha, egreso_categoria, egreso_concepto, egreso_beneficiario, egreso_comprobante,
                        egreso_valor, egreso_forma, egreso_referencia, egreso_observacion, egreso_estado, egreso_usuarioid)
                 VALUES (:p, :f, :c, :co, :b, :cp, :v, :fo, :ref, :o, 'C', :u)", $d);
            $this->auditar($con, 'egreso', (int)$con->lastInsertId(), 'crear', null, $d);
            return $this->alerta('redireccionar', 'Egreso registrado', 'Se registró el egreso de ' . self::dinero2($d[':v']) . '.', 'success', APP_URL . 'egresoList/');
        }, 'No se registró el egreso', 'Revise los datos e inténtelo otra vez.');
    }

    public function anularEgreso(): string
    {
        if (!puede_eliminar('egresoList')) return $this->sinPermiso('anular egresos');

        $id     = $this->entero('egreso_id');
        $motivo = $this->texto('motivo', 250);
        if (mb_strlen($motivo) < 10) return $this->error('Falta el motivo', 'Explique en al menos 10 caracteres por qué se anula el egreso.');

        $eg = $this->fila("SELECT e.* FROM dsn_egreso e WHERE e.egreso_id = :id AND " . $this->sqlPiscina('e.egreso_piscinaid'), [':id' => $id]);
        if (!$eg) return $this->error('Egreso no encontrado', 'El egreso no existe o no pertenece a sus sedes.');

        return $this->enTransaccion(function (PDO $con) use ($eg, $motivo) {
            $n = $this->ejecutar($con,
                "UPDATE dsn_egreso SET egreso_estado = 'A', egreso_anulado_usuarioid = :u, egreso_anulado_fecha = NOW(), egreso_anulado_motivo = :m
                  WHERE egreso_id = :id AND egreso_estado = 'C'", [':u' => usuario_actual_id() ?: null, ':m' => $motivo, ':id' => $eg['egreso_id']]);
            if ($n === 0) throw new ErrorNegocio('Ya anulado', 'El egreso ya estaba anulado.', 'warning');
            $this->auditar($con, 'egreso', (int)$eg['egreso_id'], 'anular', $eg, null, $motivo);
            return $this->alerta('recargar', 'Egreso anulado', 'El egreso ya no descuenta de la caja.');
        }, 'No se anuló el egreso', 'Inténtelo otra vez.');
    }

    /*======================================================================
      Panel
      ====================================================================*/

    public function resumenCaja(): array
    {
        $hoy = date('Y-m-d');
        $mes = date('Y-m-01');
        $ap  = $this->sqlPiscina('recibo_piscinaid');
        $ae  = $this->sqlPiscina('egreso_piscinaid');
        return [
            'ingresosHoy' => (float)$this->escalar("SELECT COALESCE(SUM(recibo_total), 0) FROM dsn_recibo WHERE recibo_estado = 'C' AND recibo_fecha = :h AND $ap", [':h' => $hoy]),
            'recibosHoy'  => (int)$this->escalar("SELECT COUNT(*) FROM dsn_recibo WHERE recibo_estado = 'C' AND recibo_fecha = :h AND $ap", [':h' => $hoy]),
            'ingresosMes' => (float)$this->escalar("SELECT COALESCE(SUM(recibo_total), 0) FROM dsn_recibo WHERE recibo_estado = 'C' AND recibo_fecha BETWEEN :d AND :h AND $ap", [':d' => $mes, ':h' => $hoy]),
            'egresosHoy'  => (float)$this->escalar("SELECT COALESCE(SUM(egreso_valor), 0) FROM dsn_egreso WHERE egreso_estado = 'C' AND egreso_fecha = :h AND $ae", [':h' => $hoy]),
            'egresosMes'  => (float)$this->escalar("SELECT COALESCE(SUM(egreso_valor), 0) FROM dsn_egreso WHERE egreso_estado = 'C' AND egreso_fecha BETWEEN :d AND :h AND $ae", [':d' => $mes, ':h' => $hoy]),
            'entradasHoy' => (int)$this->escalar(
                "SELECT COALESCE(SUM(p.pago_cantidad), 0) FROM dsn_pago p JOIN dsn_recibo r ON r.recibo_id = p.pago_reciboid
                  WHERE p.pago_tipo = 'ENT' AND p.pago_estado = 'C' AND r.recibo_fecha = :h AND " . $this->sqlPiscina('r.recibo_piscinaid'), [':h' => $hoy]),
        ];
    }

    public function resumenOperacion(): array
    {
        $an = $this->sqlPiscina('n.nadador_piscinaid');
        return [
            'nadadores' => (int)$this->escalar("SELECT COUNT(*) FROM dsn_nadador n WHERE n.nadador_estado = 'A' AND $an"),
            'menores'   => (int)$this->escalar("SELECT COUNT(*) FROM dsn_nadador n WHERE n.nadador_estado = 'A' AND n.nadador_fechanacimiento > DATE_SUB(CURDATE(), INTERVAL " . NATACION_MAYORIA_EDAD . " YEAR) AND $an"),
            'cursos'    => (int)$this->escalar("SELECT COUNT(*) FROM dsn_curso c WHERE c.curso_estado = 'A' AND " . $this->sqlPiscina('c.curso_piscinaid')),
            'inscritos' => (int)$this->escalar("SELECT COUNT(*) FROM dsn_inscripcion i JOIN dsn_nadador n ON n.nadador_id = i.inscripcion_nadadorid WHERE i.inscripcion_estado = 'A' AND $an"),
            'planes'    => (int)$this->escalar("SELECT COUNT(*) FROM dsn_plan pl JOIN dsn_nadador n ON n.nadador_id = pl.plan_nadadorid WHERE pl.plan_estado = 'A' AND $an"),
            'piscinas'  => (int)$this->escalar("SELECT COUNT(*) FROM dsn_piscina WHERE piscina_estado = 'A' AND " . $this->sqlPiscina('piscina_id')),
        ];
    }
}
