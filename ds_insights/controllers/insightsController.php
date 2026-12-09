<?php

namespace insights\controllers;

use PDO;
use InsightsConexion;

require_once __DIR__ . '/../config/conexion.php';

/*
|--------------------------------------------------------------------------
| Controlador de DigiSports Insights
|--------------------------------------------------------------------------
| Sigue la convencion de Arena y League: el controlador habla con PDO
| directamente, sin capa models/. Se eligio asi porque es la convencion de
| los dos modulos recientes, y porque su front controller devuelve 403 de
| verdad y admite DS_PERMISOS_ESTRICTOS, cosa que el de Basketball no.
|
|
| LA CONEXION ES DISTINTA, Y ESE ES EL PUNTO
|
| No usa seguridad_conexion() como los demas modulos, sino
| InsightsConexion, que RECHAZA escribir fuera de insights_*. El encargo
| pide que Insights consulte y no modifique nada de Basketball, Arena ni
| League; con la conexion compartida eso seria una intencion, porque el
| usuario de MySQL tiene escritura sobre las 93 tablas.
|
| Su limite esta escrito en config/conexion.php: inspecciona el texto de la
| sentencia, no lo impone el motor. La garantia fuerte sigue siendo un GRANT
| de solo lectura, que no cambiaria una linea de este archivo.
*/

class insightsController
{
    private ?PDO $con = null;

    /*==============  Acceso a datos  ==============*/

    protected function conexion(): PDO
    {
        if ($this->con === null) {
            $this->con = InsightsConexion::abrir();
        }
        return $this->con;
    }

    /** Varias filas. Siempre con marcadores: nunca concatenando. */
    protected function filas(string $sql, array $params = []): array
    {
        $q = $this->conexion()->prepare($sql);
        $q->execute($params);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Una sola celda, con valor por defecto si no hay fila. */
    protected function escalar(string $sql, array $params = [], $siNada = 0)
    {
        $q = $this->conexion()->prepare($sql);
        $q->execute($params);
        $v = $q->fetchColumn();
        return $v === false ? $siNada : $v;
    }

    /*==============  Ambito de sede del usuario  ==============*/
    /*
    | seguridad_usuario_sede limita a algunos usuarios a determinadas sedes.
    | Insights TIENE que respetarlo: un coordinador que solo ve su sede en
    | Basketball no puede verlas todas porque el informe sea consolidado.
    |
    | Devuelve [] cuando el usuario no esta limitado, y entonces no se filtra.
    | Se distingue de «limitado a ninguna sede», que devolveria una lista
    | vacia de resultados y no acceso total.
    */
    public function sedesDelUsuario(): array
    {
        /* La regla de todo el ecosistema (sedes_de_la_sesion, migración
           072): sin sedes ya no es «sin límite». Se conserva la forma:
           [] = sin límite, [-1] = ninguna (IN (-1) no casa con nada). */
        $permitidas = sedes_de_la_sesion();
        if ($permitidas === null) {
            return [];
        }
        return $permitidas ?: [-1];
    }

    /** El ambito, resuelto una sola vez por peticion. */
    private ?array $ambito = null;

    /*
    | Devuelve el trozo de WHERE que limita una consulta a las sedes del
    | usuario, o cadena vacia si el usuario no esta limitado.
    |
    |     "... WHERE pago_estado = 'C'" . $this->sede('a.alumno_sedeid')
    |
    |
    | POR QUE LOS IDS VAN EN LINEA Y NO COMO PARAMETROS
    |
    | La regla del proyecto es no concatenar NUNCA informacion recibida del
    | usuario. Estos ids no vienen del usuario: se leen de
    | seguridad_usuario_sede con la clave de la sesion y pasan por
    | array_map('intval'). No hay ninguna cadena del exterior en el resultado.
    |
    | Se hace asi porque el mismo fragmento se inserta en subconsultas que ya
    | traen sus propios marcadores, y arrastrar nombres unicos por cada una
    | multiplicaria las oportunidades de equivocarse justo en el codigo que
    | protege el acceso.
    */
    /*
    | Resuelve el ambito una sola vez por peticion y lo devuelve.
    |
    | Existe para que ningun sitio lea $this->ambito directamente: hacerlo
    | funciona solo si otro metodo lo resolvio antes, y esa dependencia
    | invisible ya produjo un filtro que se saltaba en carteraEvolucion().
    */
    protected function ambitoSedes(): array
    {
        if ($this->ambito === null) {
            $this->ambito = $this->sedesDelUsuario();
        }
        return $this->ambito;
    }

    /*
    | El snapshot de cartera guarda la sede en snapshot_sedeid, y NULL cuando
    | el dato no tiene sede: es el caso de League (decision R5). Esas filas se
    | conservan para el usuario limitado, por coherencia con el resto del
    | modulo, donde League tampoco se acota.
    */
    protected function sedeSnapshot(string $columna): string
    {
        $ambito = $this->ambitoSedes();
        if ($ambito === []) {
            return '';
        }
        return ' AND (' . $columna . ' IS NULL OR ' . $columna
             . ' IN (' . implode(',', $ambito) . '))';
    }
    protected function sede(string $columna): string
    {
        $this->ambitoSedes();
        if ($this->ambito === []) {
            return '';
        }
        return ' AND ' . $columna . ' IN (' . implode(',', $this->ambito) . ')';
    }

    /*
    | dsa_pago no tiene sede: la hereda de la reserva que paga. Se resuelve
    | con una subconsulta y no con un JOIN para no alterar el resto de la
    | consulta —varias son agregados, y un JOIN de mas cambiaria los conteos
    | multiplicando filas—.
    */
    protected function sedeReserva(string $columna): string
    {
        $this->ambitoSedes();
        if ($this->ambito === []) {
            return '';
        }
        return ' AND ' . $columna . ' IN (SELECT reserva_id FROM dsa_reserva'
             . ' WHERE reserva_sedeid IN (' . implode(',', $this->ambito) . '))';
    }

    /*
    | insights_v_asistencia_dia y facturas_electronicas tampoco llevan sede:
    | la heredan del alumno. Mismo motivo para la subconsulta.
    */
    /*
    | La cartera (lo que se debe) no cuenta a los alumnos eliminados (E):
    | 2026-10-29, como el resto de reportes de Fútbol.
    */
    private const SIN_ELIMINADOS = " AND pago_alumnoid NOT IN (SELECT alumno_id FROM sujeto_alumno WHERE alumno_estado = 'E')";

    protected function sedeAlumno(string $columna): string
    {
        $this->ambitoSedes();
        if ($this->ambito === []) {
            return '';
        }
        return ' AND ' . $columna . ' IN (SELECT alumno_id FROM sujeto_alumno'
             . ' WHERE alumno_sedeid IN (' . implode(',', $this->ambito) . '))';
    }


    /*==============  Menu lateral  ==============*/
    /*
    | Se arma desde seguridad_menu, no desde una lista en codigo: asi el menu
    | y los permisos no pueden desincronizarse. Un rol solo ve las entradas
    | que tiene concedidas.
    */
    public function menuLateral(string $vistaActual): string
    {
        $sql = "SELECT m.menu_vista, m.menu_nombre, m.menu_icono
                  FROM seguridad_menu m
                 WHERE m.menu_estado = 'A' AND m.menu_modulo = :modulo";

        $params = [':modulo' => DS_MODULO];

        if (!es_superadministrador()) {
            $sql .= " AND EXISTS (SELECT 1 FROM seguridad_permiso p
                                   WHERE p.permiso_menuid = m.menu_id
                                     AND p.permiso_rolid  = :rol
                                     AND p.permiso_estado = 'A'
                                     AND p.permiso_ver    = 'S')";
            $params[':rol'] = rol_actual();
        }
        $sql .= " ORDER BY m.menu_orden";

        $html = '';
        foreach ($this->filas($sql, $params) as $f) {
            if (!insights_vista_visible((string) $f['menu_vista'])) { continue; }
            $activo = ($f['menu_vista'] === $vistaActual) ? ' active' : '';
            $html .= '<li class="nav-item">'
                   . '<a href="' . insights_url((string) $f['menu_vista']) . '" class="nav-link' . $activo . '">'
                   . '<i class="nav-icon ' . htmlspecialchars((string) $f['menu_icono'], ENT_QUOTES, 'UTF-8') . '"></i>'
                   . '<p>' . htmlspecialchars((string) $f['menu_nombre'], ENT_QUOTES, 'UTF-8') . '</p>'
                   . '</a></li>';
        }

        return $html;
    }

    /*==============  Diagnostico de la instalacion  ==============*/
    /*
    | Lo que el panel muestra mientras no haya tableros: si el modulo esta
    | bien montado. Cada linea comprueba una pieza de las que este modulo
    | depende, para que un despliegue incompleto se vea en la primera
    | pantalla y no al abrir un informe.
    */
    public function diagnostico(): array
    {
        $d = [];

        $d['permisos'] = [
            'etiqueta' => 'Permisos',
            'valor'    => permisos_estrictos() ? 'Estrictos' : 'Permisivos',
            'detalle'  => permisos_estrictos()
                ? 'Una vista no registrada se deniega'
                : 'ATENCION: lo no registrado quedaria abierto',
            'ok'       => permisos_estrictos(),
        ];

        $vistas = require __DIR__ . '/../config/vistas.php';
        $registradas = (int) $this->escalar(
            "SELECT COUNT(*) FROM seguridad_menu
              WHERE menu_modulo = :m AND menu_estado = 'A'",
            [':m' => DS_MODULO]
        );
        $d['vistas'] = [
            'etiqueta' => 'Vistas',
            'valor'    => $registradas . ' de ' . count($vistas),
            'detalle'  => 'Registradas en el menú frente a las declaradas',
            'ok'       => $registradas > 0,
        ];

        /* La conexion de solo lectura, comprobada de verdad: se intenta una
           escritura prohibida y se espera que falle. */
        $candado = false;
        try {
            $this->conexion()->prepare('UPDATE alumno_pago SET pago_valor = 0');
        } catch (\Throwable $e) {
            $candado = true;
        }
        $d['conexion'] = [
            'etiqueta' => 'Conexión',
            'valor'    => $candado ? 'Sólo lectura' : 'ESCRITURA ABIERTA',
            'detalle'  => $candado
                ? 'Rechaza escribir fuera de insights_*'
                : 'ATENCION: Insights podría modificar datos de otros módulos',
            'ok'       => $candado,
        ];

        $graficos = is_file(DS_HUB_PATH . 'ds_core/assets/vendor/apexcharts3/js/apexcharts.min.js');
        $d['graficos'] = [
            'etiqueta' => 'Gráficos',
            'valor'    => $graficos ? 'ApexCharts 3' : 'NO INSTALADA',
            'detalle'  => $graficos ? 'Autoalojada, sin CDN' : 'Falta el vendor',
            'ok'       => $graficos,
        ];

        $snapshots = (int) $this->escalar('SELECT COUNT(*) FROM insights_cartera_snapshot');
        $d['cartera'] = [
            'etiqueta' => 'Fotos de cartera',
            'valor'    => (string) $snapshots,
            'detalle'  => $snapshots > 0
                ? 'Capturadas con cli/capturar_cartera.php'
                : 'Aún sin capturar: la cartera no se podrá comparar',
            'ok'       => $snapshots > 0,
        ];

        $asistencia = (int) $this->escalar(
            "SELECT COUNT(*) FROM information_schema.VIEWS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'insights_v_asistencia_dia'"
        );
        $d['asistencia'] = [
            'etiqueta' => 'Asistencia por día',
            'valor'    => $asistencia === 1 ? 'Disponible' : 'NO CREADA',
            'detalle'  => $asistencia === 1
                ? 'Vista que despivota las 31 columnas'
                : 'Falta la migración 047',
            'ok'       => $asistencia === 1,
        ];

        return $d;
    }

    /*==============  Periodo y comparacion  ==============*/
    /*
    | Todo el tablero trabaja con un periodo y su comparable. Se resuelve una
    | sola vez y se pasa a cada consulta: si cada una calculara sus propias
    | fechas, dos tarjetas de la misma pantalla podrian estar mirando meses
    | distintos sin que nadie lo notara.
    */
    public function periodo(?string $desde = null, ?string $hasta = null): array
    {
        $hoy = new \DateTimeImmutable('today');

        $d = $desde !== null && preg_match('~^\d{4}-\d{2}-\d{2}$~', $desde)
            ? new \DateTimeImmutable($desde)
            : $hoy->modify('first day of this month');

        $h = $hasta !== null && preg_match('~^\d{4}-\d{2}-\d{2}$~', $hasta)
            ? new \DateTimeImmutable($hasta)
            : $hoy->modify('last day of this month');

        if ($h < $d) { [$d, $h] = [$h, $d]; }

        /* El comparable es el periodo inmediatamente anterior de la MISMA
           duracion. Comparar un mes con un trimestre daria una variacion sin
           sentido y con aspecto de dato.

           MESES COMPLETOS (2026-11-27): si el periodo va del dia 1 al ultimo
           dia de un mes (uno o varios), se compara con los mismos meses
           completos de antes. Antes se contaban dias: noviembre (30) se
           comparaba con el 2 al 31 de octubre, se perdia el 1 —el dia en que
           se fechan muchas pensiones— y el panel decia -0,2 % donde la caida
           era del 23 %. */
        $dias = (int) $d->diff($h)->days + 1;
        $mesesCompletos = $d->format('d') === '01' && $h->format('Y-m-d') === $h->format('Y-m-t');
        if ($mesesCompletos) {
            $nMeses = ((int) $h->format('Y') * 12 + (int) $h->format('n'))
                    - ((int) $d->format('Y') * 12 + (int) $d->format('n')) + 1;
            $dAnt = $d->modify('-' . $nMeses . ' months');
            $hAnt = $d->modify('-1 day');
        } else {
            $hAnt = $d->modify('-1 day');
            $dAnt = $hAnt->modify('-' . ($dias - 1) . ' days');
        }

        return [
            'desde'    => $d->format('Y-m-d'),
            'hasta'    => $h->format('Y-m-d'),
            'antDesde' => $dAnt->format('Y-m-d'),
            'antHasta' => $hAnt->format('Y-m-d'),
            'dias'     => $dias,
            'meses'    => $mesesCompletos ? $nMeses : 0,
            'etiqueta' => $d->format('d/m/Y') . ' — ' . $h->format('d/m/Y'),
            /* El comparable para leer: «octubre 2026», «julio — septiembre 2026». */
            'antNombre' => $mesesCompletos
                ? self::nombreMes($dAnt) . ($nMeses > 1 ? ' — ' . self::nombreMes($hAnt) : '')
                : $dAnt->format('d/m/Y') . ' — ' . $hAnt->format('d/m/Y'),
        ];
    }

    private static function nombreMes(\DateTimeImmutable $f): string
    {
        $m = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        return $m[(int) $f->format('n') - 1] . ' ' . $f->format('Y');
    }

    /*==============  Ingresos cobrados  ==============*/
    /*
    | Los tres origenes, cada uno con el estado que significa «cobrado» en su
    | modulo: 'C' en Basketball, 'A' en Arena, y en League un abono no
    | anulado. No se unifican los codigos: cada modulo es dueno de los suyos.
    */
    public function ingresos(array $p, bool $anterior = false): array
    {
        $d = $anterior ? $p['antDesde'] : $p['desde'];
        $h = $anterior ? $p['antHasta'] : $p['hasta'];

        /* Solo los módulos del rol: lo demás queda en cero y no se consulta. */
        $r = [
            'basketball' => !insights_ve('basketball') ? 0.0 : (float) $this->escalar(
                "SELECT IFNULL(SUM(pago_valor),0) FROM alumno_pago
                  WHERE pago_estado = 'C' AND pago_fecha BETWEEN :d AND :h"
                . $this->sede('pago_sedeid'),
                [':d' => $d, ':h' => $h]),
            /* Lo cobrado menos lo devuelto en el periodo (dsa_devolucion,
               migración 092): una reserva cancelada y devuelta no es ingreso. */
            'arena' => !insights_ve('arena') ? 0.0 : (float) $this->escalar(
                "SELECT IFNULL(SUM(pago_valor),0) FROM dsa_pago
                  WHERE pago_estado = 'A' AND pago_fecha BETWEEN :d AND :h"
                . $this->sedeReserva('pago_reservaid'),
                [':d' => $d, ':h' => $h])
              - (float) $this->escalar(
                "SELECT IFNULL(SUM(devolucion_valor),0) FROM dsa_devolucion
                  WHERE devolucion_fecha BETWEEN :d AND :h"
                . $this->sedeReserva('devolucion_reservaid'),
                [':d' => $d, ':h' => $h]),
            'league' => !insights_ve('league') ? 0.0 : (float) $this->escalar(
                "SELECT IFNULL(SUM(abono_valor),0) FROM dsl_abono
                  WHERE abono_anulado = 'N' AND abono_fecha BETWEEN :d AND :h",
                [':d' => $d, ':h' => $h]),
        ];
        $r['total'] = $r['basketball'] + $r['arena'] + $r['league'];
        return $r;
    }

    /** Numero de cobros del periodo, en los tres modulos. */
    public function transacciones(array $p, bool $anterior = false): int
    {
        $d = $anterior ? $p['antDesde'] : $p['desde'];
        $h = $anterior ? $p['antHasta'] : $p['hasta'];

        /* Solo los módulos del rol. */
        $n = 0;
        if (insights_ve('basketball')) {
            $n += (int) $this->escalar(
                "SELECT COUNT(*) FROM alumno_pago WHERE pago_estado='C' AND pago_fecha BETWEEN :d AND :h"
                . $this->sede('pago_sedeid'), [':d' => $d, ':h' => $h]);
        }
        if (insights_ve('arena')) {
            $n += (int) $this->escalar(
                "SELECT COUNT(*) FROM dsa_pago WHERE pago_estado='A' AND pago_fecha BETWEEN :d AND :h"
                . $this->sedeReserva('pago_reservaid'), [':d' => $d, ':h' => $h]);
        }
        if (insights_ve('league')) {
            $n += (int) $this->escalar(
                "SELECT COUNT(*) FROM dsl_abono WHERE abono_anulado='N' AND abono_fecha BETWEEN :d AND :h",
                [':d' => $d, ':h' => $h]);
        }
        return $n;
    }

    /*==============  Lo que se debe  ==============*/
    /*
    | SIN comparacion con el periodo anterior, y es deliberado. La cartera de
    | Basketball es una proyeccion desde HOY: subir la pension un dolar la
    | infla 217 sin que nadie deje de pagar. Comparar dos proyecciones hechas
    | desde el mismo instante no mide nada.
    |
    | Para compararla estan las fotos de insights_cartera_snapshot, que es
    | justamente para lo que existen.
    */
    public function porCobrar(): array
    {
        $r = [
            'basketball' => !insights_ve('basketball') ? 0.0 : (float) $this->escalar(
                "SELECT IFNULL(SUM(pago_saldo),0) FROM alumno_pago WHERE pago_estado='P'" . self::SIN_ELIMINADOS
                . $this->sede('pago_sedeid')),
            'arena' => !insights_ve('arena') ? 0.0 : (float) $this->escalar(
                "SELECT IFNULL(SUM(reserva_saldo),0) FROM dsa_reserva WHERE reserva_estado<>'X'"
                . $this->sede('reserva_sedeid')),
            'league' => !insights_ve('league') ? 0.0 : (float) $this->escalar(
                "SELECT IFNULL(SUM(o.obligacion_valor - o.obligacion_descuento + o.obligacion_recargo
                        - IFNULL((SELECT SUM(a.abono_valor) FROM dsl_abono a
                                   WHERE a.abono_obligacionid = o.obligacion_id
                                     AND a.abono_anulado = 'N'), 0)), 0)
                   FROM dsl_obligacion o WHERE o.obligacion_estado <> 'ANULADA'"),
        ];
        $r['total'] = $r['basketball'] + $r['arena'] + $r['league'];
        return $r;
    }

    /*==============  Lo que entro en caja  ==============*/
    /*
    | 2026-11-27. «Ingresos cobrados» cuenta las pensiones por el MES QUE SE
    | PAGA (pago_fecha: en las pensiones es el mes pagado). Esto cuenta el
    | dinero por el DIA EN QUE SE REGISTRO: un pago de septiembre hecho en
    | noviembre entra en noviembre, y un adelanto de diciembre tambien.
    |
    | Futbol, con la misma regla que el reporte de pagos de Futbol filtrado
    | por sede (reporteController::datosPagos): lo pagado de cada pago en su
    | fecha de registro y cada abono en la suya. Arena y League ya fechan
    | sus cobros el dia en que se cobran: es lo mismo que en ingresos().
    */
    public function entroEnCaja(array $p, bool $anterior = false): array
    {
        $d = $anterior ? $p['antDesde'] : $p['desde'];
        $h = $anterior ? $p['antHasta'] : $p['hasta'];

        $futbol = !insights_ve('basketball') ? 0.0 : (float) $this->escalar(
            "SELECT IFNULL(SUM(x.v), 0) FROM (
                SELECT (P.pago_saldo + P.pago_valor) - IFNULL(PT.transaccion_valorcalculado, P.pago_saldo) v
                  FROM alumno_pago P
                  LEFT JOIN (SELECT transaccion_pagoid, MIN(transaccion_id) idt
                               FROM alumno_pago_transaccion WHERE transaccion_estado = 'C'
                              GROUP BY transaccion_pagoid) T ON T.transaccion_pagoid = P.pago_id
                  LEFT JOIN alumno_pago_transaccion PT ON PT.transaccion_id = T.idt
                 WHERE P.pago_estado <> 'E' AND P.pago_fecharegistro BETWEEN :d1 AND :h1"
                . $this->sede('P.pago_sedeid') . "
                UNION ALL
                SELECT T.transaccion_valor
                  FROM alumno_pago P
                  JOIN alumno_pago_transaccion T ON T.transaccion_pagoid = P.pago_id
                 WHERE T.transaccion_estado <> 'E' AND T.transaccion_fecharegistro BETWEEN :d2 AND :h2"
                . $this->sede('P.pago_sedeid') . "
             ) x",
            [':d1' => $d, ':h1' => $h, ':d2' => $d, ':h2' => $h]);

        $ing = $this->ingresos($p, $anterior);
        $r = ['basketball' => $futbol, 'arena' => $ing['arena'], 'league' => $ing['league']];
        $r['total'] = $r['basketball'] + $r['arena'] + $r['league'];
        return $r;
    }

    /*==============  Por cobrar del panel  ==============*/
    /*
    | 2026-11-27. Antes el panel sumaba solo los pagos que alguien registro
    | como pendientes (21 pagos, $362,20 en adfpl) y no veia las pensiones
    | que nadie ha registrado: en noviembre faltaban unos $9.700.
    |
    | Ahora, para Futbol, la cuenta de Becas y descuentos, mes a mes del
    | periodo (sin pasar del mes en curso): por cada alumno ACTIVO ya
    | ingresado, la pension que le toca ese mes —la de su sede, o lo que paga
    | con su beneficio; la beca del 100 % no paga— menos lo que ya pago de
    | ese mes. No debe nada quien tiene el mes justificado (J: no asiste).
    | Arena y League, como siempre (porCobrar()).
    |
    | Devuelve tambien cuantos alumnos deben, para la tarjeta.
    */
    public function porCobrarPanel(array $p): array
    {
        $r = $this->porCobrar();
        if (!insights_ve('basketball')) {
            return $r + ['alumnos' => 0];
        }

        $pagado   = self::SQL_PAGADO;
        $paga     = self::SQL_PAGA_BENEFICIO;
        $mes      = new \DateTimeImmutable(substr($p['desde'], 0, 7) . '-01');
        $ultimo   = min(new \DateTimeImmutable(substr($p['hasta'], 0, 7) . '-01'),
                        new \DateTimeImmutable('first day of this month'));
        $valor    = 0.0;
        $alumnos  = [];
        for (; $mes <= $ultimo; $mes = $mes->modify('+1 month')) {
            $m     = $mes->format('Y-m-01');
            $hasta = $mes->format('Y-m-t');
            foreach ($this->filas(
                "SELECT x.alumno, GREATEST(x.debe - x.pagado, 0) falta FROM (
                    SELECT a.alumno_id alumno,
                           IF(EXISTS (SELECT 1 FROM alumno_pago p
                                       WHERE p.pago_alumnoid = a.alumno_id AND " . self::sqlJustificadaDelMes($m) . "),
                              0,
                              IFNULL((SELECT MIN($paga) FROM alumno_pago_descuento d
                                       WHERE d.descuento_alumnoid = a.alumno_id AND d.descuento_estado = 'S'
                                         AND (d.descuento_fecha IS NULL OR d.descuento_fecha <= '$hasta')),
                                     s.sede_pension)) debe,
                           IFNULL((SELECT SUM($pagado) FROM alumno_pago p
                                    WHERE p.pago_alumnoid = a.alumno_id AND " . self::sqlPensionDelMes($m) . "), 0) pagado
                      FROM sujeto_alumno a
                      JOIN general_sede s ON s.sede_id = a.alumno_sedeid
                     WHERE a.alumno_estado = 'A'
                       AND (a.alumno_fechaingreso IS NULL OR a.alumno_fechaingreso < '1900-01-01' OR a.alumno_fechaingreso <= '$hasta')"
                    . $this->sede('a.alumno_sedeid') . "
                 ) x WHERE x.debe > x.pagado") as $f) {
                $valor += (float) $f['falta'];
                $alumnos[(int) $f['alumno']] = true;
            }
        }

        $r['basketball'] = $valor;
        $r['total']      = $r['basketball'] + $r['arena'] + $r['league'];
        $r['alumnos']    = count($alumnos);
        return $r;
    }

    /*==============  Ocupacion de Arena  ==============*/
    /*
    | horas reservadas / horas de apertura. El denominador NO esta en ninguna
    | tabla: se construye contando cuantas veces cae cada dia de la semana
    | dentro del periodo y multiplicando por lo que dsa_horario declara para
    | ese dia.
    |
    | Se devuelve el porcentaje, y la comparacion se expresa en PUNTOS: pasar
    | de 34,8 % a 31,9 % es -2,9 puntos, no -8,3 %. Confundirlo es un error
    | clasico de tablero.
    */
    public function ocupacion(array $p, bool $anterior = false): array
    {
        $d = $anterior ? $p['antDesde'] : $p['desde'];
        $h = $anterior ? $p['antHasta'] : $p['hasta'];

        if (!insights_ve('arena')) {
            return ['reservadas' => 0.0, 'disponibles' => 0.0, 'pct' => 0.0];
        }

        $reservadas = (float) $this->escalar(
            "SELECT IFNULL(SUM(reserva_horas),0) FROM dsa_reserva
              WHERE reserva_estado IN ('U','C') AND reserva_fecha BETWEEN :d AND :h"
            . $this->sede('reserva_sedeid'),
            [':d' => $d, ':h' => $h]);

        /* Horas de apertura del periodo. El calendario se genera con un
           producto cartesiano de digitos —1000 filas, casi tres anos— para
           no crear una tabla auxiliar solo para contar dias. */
        /* Horas de apertura del periodo. Cuantas veces cae cada dia de la
           semana se calcula en PHP: la version anterior generaba mil filas
           en la base y las correlacionaba por cada horario. Ver
           diasPorSemana(). */
        $dias = $this->sqlDiasPorSemana($d, $h);

        $disponibles = (float) $this->escalar(
            "SELECT IFNULL(SUM(TIME_TO_SEC(TIMEDIFF(h.horario_hasta, h.horario_desde))/3600
                    * ds.veces), 0)
               FROM dsa_horario h
               JOIN $dias ds ON ds.dia = h.horario_dia
               JOIN dsa_instalacion i ON i.instalacion_id = h.horario_instalacionid
              WHERE h.horario_estado = 'A' AND i.instalacion_estado = 'A'"
            . $this->sede('i.instalacion_sedeid'));

        return [
            'reservadas'  => $reservadas,
            'disponibles' => $disponibles,
            'pct'         => $disponibles > 0 ? $reservadas / $disponibles * 100 : 0.0,
        ];
    }

    /*==============  Serie mensual para el grafico  ==============*/
    public function serieMensual(int $meses = 8): array
    {
        $desde = (new \DateTimeImmutable('first day of this month'))
            ->modify('-' . ($meses - 1) . ' months')->format('Y-m-01');

        /* Tope por arriba. Sin el, las reservas FUTURAS de Arena metian
           septiembre y octubre en un grafico titulado «ultimos 8 meses».
           Se descubrio ejecutandolo: devolvia 10 filas. */
        $hasta = (new \DateTimeImmutable('last day of this month'))->format('Y-m-d');

        /* Una rama por cada módulo del rol. */
        $ramas  = [];
        $params = [];
        if (insights_ve('basketball')) {
            $ramas[] = "SELECT DATE_FORMAT(pago_fecha,'%Y-%m') mes, SUM(pago_valor) bk, 0 ar, 0 lg
                   FROM alumno_pago WHERE pago_estado='C'
                    AND pago_fecha BETWEEN :d1 AND :h1"
                     . $this->sede("pago_sedeid") . " GROUP BY 1";
            $params += [':d1' => $desde, ':h1' => $hasta];
        }
        if (insights_ve('arena')) {
            $ramas[] = "SELECT DATE_FORMAT(pago_fecha,'%Y-%m') mes, 0 bk, SUM(pago_valor) ar, 0 lg
                   FROM dsa_pago WHERE pago_estado='A'
                    AND pago_fecha BETWEEN :d2 AND :h2"
                     . $this->sedeReserva("pago_reservaid") . " GROUP BY 1";
            $params += [':d2' => $desde, ':h2' => $hasta];
            /* Lo devuelto resta en el mes en que se devolvió (092). */
            $ramas[] = "SELECT DATE_FORMAT(devolucion_fecha,'%Y-%m') mes, 0 bk, -SUM(devolucion_valor) ar, 0 lg
                   FROM dsa_devolucion WHERE devolucion_fecha BETWEEN :d4 AND :h4"
                     . $this->sedeReserva("devolucion_reservaid") . " GROUP BY 1";
            $params += [':d4' => $desde, ':h4' => $hasta];
        }
        if (insights_ve('league')) {
            $ramas[] = "SELECT DATE_FORMAT(abono_fecha,'%Y-%m') mes, 0 bk, 0 ar, SUM(abono_valor) lg
                   FROM dsl_abono WHERE abono_anulado='N'
                    AND abono_fecha BETWEEN :d3 AND :h3 GROUP BY 1";
            $params += [':d3' => $desde, ':h3' => $hasta];
        }
        if ($ramas === []) { return []; }

        return $this->filas(
            "SELECT mes, SUM(bk) basketball, SUM(ar) arena, SUM(lg) league
               FROM (" . implode("\n UNION ALL\n", $ramas) . ") t
              GROUP BY mes ORDER BY mes",
            $params);
    }

    /*==============  Asistencia  ==============*/
    /*
    | El justificado cuenta como INASISTENCIA: el alumno no fue. Que el
    | representante avisara es otra cosa y tiene su propio indicador, porque
    | disuelto dentro del porcentaje no se veria.
    */
    /*
    | DEL PERIODO Y DE LOS ALUMNOS ACTIVOS (2026-11-27). Antes era toda la
    | historia (desde 2025) e incluia a los alumnos que ya no estan: no
    | cambiaba al elegir otro periodo. Ahora, como en Becas y descuentos.
    | Sin periodo (otras llamadas), la historia de los activos.
    */
    private function asistenciaDelPeriodo(?array $p): string
    {
        $fechas = $p === null ? '' : " AND v.dia_fecha BETWEEN '" . $p['desde'] . "' AND '" . $p['hasta'] . "'";
        return " FROM insights_v_asistencia_dia v
                 JOIN sujeto_alumno a ON a.alumno_id = v.dia_alumnoid AND a.alumno_estado = 'A'
                WHERE 1 = 1" . $fechas . $this->sede('a.alumno_sedeid');
    }

    public function porcentajeAsistencia(?array $p = null): string
    {
        $r = $this->filas("SELECT COUNT(*) t, SUM(v.dia_marca IN ('P','A')) a" . $this->asistenciaDelPeriodo($p));
        $t = (int) ($r[0]['t'] ?? 0);
        return $t > 0 ? number_format((int) $r[0]['a'] / $t * 100, 1) : '—';
    }

    public function porcentajeAvisadas(?array $p = null): string
    {
        $r = $this->filas("SELECT SUM(v.dia_marca IN ('F','J')) inas, SUM(v.dia_marca = 'J') avis" . $this->asistenciaDelPeriodo($p));
        $i = (int) ($r[0]['inas'] ?? 0);
        return $i > 0 ? number_format((int) $r[0]['avis'] / $i * 100, 1) : '—';
    }

    /*==============  Variacion entre periodos  ==============*/
    /*
    | Devuelve null cuando el periodo anterior fue CERO. No es lo mismo que
    | 0 %: pasar de nada a algo no tiene variacion porcentual, tiene infinita,
    | y pintar «+100 %» o «+∞» seria inventar un dato.
    |
    | Se vio al probar el tablero con el periodo enero-agosto: el comparable
    | cae en 2025, donde no hay nada, y la tarjeta habria mostrado una
    | variacion imposible con aspecto de medicion.
    */
    public function variacion(float $actual, float $anterior): ?float
    {
        if ($anterior <= 0.0) { return null; }
        return ($actual - $anterior) / $anterior * 100;
    }

    /*==============  Resumen de cada modulo  ==============*/
    public function resumenModulos(array $p): array
    {
        $ing = $this->ingresos($p);

        /* Las tarjetas de los módulos del rol; las demás ni se calculan. */
        $r = [];
        if (insights_ve('basketball')) { $r += $this->resumenFutbol($ing, $p); }
        if (insights_ve('arena'))      { $r += $this->resumenArena($p, $ing); }
        if (insights_ve('league'))     { $r += $this->resumenLeague($ing); }
        return $r;
    }

    private function resumenFutbol(array $ing, array $p): array
    {
        return [
            'basketball' => [
                'nombre'  => 'Fútbol',
                'icono'   => 'fas fa-futbol',
                'url'     => DS_FUTBOL_URL,
                'ingreso' => $ing['basketball'],
                'lineas'  => [
                    ['alumnos activos', (string) (int) $this->escalar(
                        "SELECT COUNT(*) FROM sujeto_alumno WHERE alumno_estado='A'"
                            . $this->sede('alumno_sedeid'))],
                    ['asistencia del periodo', $this->porcentajeAsistencia($p) . ' %'],
                    ['inasistencias avisadas', $this->porcentajeAvisadas($p) . ' %'],
                ],
            ],
        ];
    }

    private function resumenArena(array $p, array $ing): array
    {
        return [
            'arena' => [
                'nombre'  => 'Arena',
                'icono'   => 'fas fa-warehouse',
                'url'     => DS_ARENA_URL,
                'ingreso' => $ing['arena'],
                'lineas'  => [
                    ['reservas del periodo', (string) (int) $this->escalar(
                        "SELECT COUNT(*) FROM dsa_reserva WHERE reserva_fecha BETWEEN :d AND :h"
                            . $this->sede('reserva_sedeid'),
                        [':d' => $p['desde'], ':h' => $p['hasta']])],
                    ['reservas vigentes', (string) (int) $this->escalar(
                        "SELECT COUNT(*) FROM dsa_reserva
                         WHERE reserva_estado IN ('P','C') AND reserva_fecha >= CURDATE()"
                         . $this->sede("reserva_sedeid"))],
                    ['clientes activos', (string) (int) $this->escalar(
                        "SELECT COUNT(*) FROM dsa_cliente WHERE cliente_estado='A'")],
                ],
            ],
        ];
    }

    private function resumenLeague(array $ing): array
    {
        return [
            'league' => [
                'nombre'  => 'League',
                'icono'   => 'fas fa-trophy',
                'url'     => DS_LEAGUE_URL,
                'ingreso' => $ing['league'],
                'lineas'  => [
                    ['torneos activos', (string) (int) $this->escalar(
                        "SELECT COUNT(*) FROM dsl_torneo WHERE torneo_estado='A'")],
                    ['equipos inscritos', (string) (int) $this->escalar(
                        "SELECT COUNT(*) FROM dsl_inscripcion")],
                    ['partidos por jugar', (string) (int) $this->escalar(
                        "SELECT COUNT(*) FROM dsl_partido p
                           JOIN dsl_estado e ON e.estado_id = p.partido_estadoid
                          WHERE e.estado_final = 'N'")],
                ],
            ],
        ];
    }

    /*==============  Centro de atencion gerencial  ==============*/
    /*
    | Situaciones que merecen mirarse, no una lista de errores. Cada regla
    | solo aparece si de verdad ocurre: un centro de atencion que siempre
    | muestra lo mismo se deja de leer.
    */
    public function requiereAtencion(array $p): array
    {
        $avisos = [];

        /*
        | El indicio mas directo del problema de cobro que aparecio al disenar
        | el modelo: la matricula se retiene, el pago no.
        |
        | SE EXCLUYEN LOS BECADOS, Y NO ES UN DETALLE. La primera version
        | contaba 46 alumnos «sin ningun pago de pension», y 6 de ellos tenian
        | beca activa: no pagan porque se les concedio una, no porque deban.
        | Un tablero que acusa de moroso a un becado se deja de creer, y con
        | razon.
        */
        /* Cada aviso, solo si el rol tiene su módulo. */
        $bk = insights_ve('basketball');
        $sinPagar = !$bk ? 0 : (int) $this->escalar(
            "SELECT COUNT(*) FROM sujeto_alumno a
              WHERE a.alumno_estado = 'A'
                AND NOT EXISTS (SELECT 1 FROM alumno_pago p
                                 WHERE p.pago_alumnoid = a.alumno_id
                                   AND p.pago_rubroid = 'RPE')
                AND NOT EXISTS (SELECT 1 FROM alumno_pago_descuento d
                                  JOIN general_tabla_catalogo c
                                    ON c.catalogo_valor = d.descuento_rubroid
                                   AND c.catalogo_tablaid = 7
                                 WHERE d.descuento_alumnoid = a.alumno_id
                                   AND d.descuento_estado = 'S'
                                   AND c.catalogo_descripcion LIKE 'Beca%')"
            . $this->sede('a.alumno_sedeid'));
        if ($bk && $this->superaUmbral('alumnos_sin_pago', $sinPagar)) {
            $avisos[] = ['tono' => 'danger', 'icono' => 'fa-user-clock',
                'texto' => "$sinPagar alumno(s) activo(s) sin ningún pago de pensión registrado"];
        }

        $carteraArena = !insights_ve('arena') ? 0.0 : (float) $this->escalar(
            "SELECT IFNULL(SUM(reserva_saldo),0) FROM dsa_reserva WHERE reserva_estado <> 'X'"
            . $this->sede('reserva_sedeid'));
        if (insights_ve('arena') && $this->superaUmbral('cartera_arena', $carteraArena)) {
            $avisos[] = ['tono' => 'warning', 'icono' => 'fa-warehouse',
                'texto' => 'Arena tiene $' . number_format($carteraArena, 2) . ' por cobrar en reservas'];
        }

        $vencidas = !$bk ? 0 : (int) $this->escalar(
            "SELECT COUNT(*) FROM alumno_pago WHERE pago_estado = 'P' AND pago_saldo > 0" . self::SIN_ELIMINADOS
            . $this->sede('pago_sedeid'));
        if ($bk && $this->superaUmbral('pagos_pendientes', $vencidas)) {
            $avisos[] = ['tono' => 'warning', 'icono' => 'fa-file-invoice-dollar',
                'texto' => "$vencidas pago(s) de Fútbol con saldo pendiente"];
        }

        /*
        | Becas del 100 % de alumnos activos: cuántas y cuánto se deja de
        | cobrar al mes por ellas (la pensión de su sede, porque no pagan).
        | Por el código DBC y no por la descripción del catálogo, que en
        | adfpl, cdjg y champions es «Beca» y dejaba el aviso siempre mudo.
        | Antes decía que «no constan como descuento»: constan, con lo que
        | pagan (0,00). Ver beneficios().
        */
        $beca = !$bk ? [] : $this->filas(
            "SELECT COUNT(*) n, IFNULL(SUM(s.sede_pension), 0) v
               FROM alumno_pago_descuento d
               JOIN sujeto_alumno a ON a.alumno_id = d.descuento_alumnoid
               JOIN general_sede  s ON s.sede_id   = a.alumno_sedeid
              WHERE d.descuento_estado = 'S' AND d.descuento_rubroid = 'DBC'
                AND a.alumno_estado = 'A'"
            . $this->sede('a.alumno_sedeid'));
        if ($bk && $this->superaUmbral('becas_completas', (float) ($beca[0]['n'] ?? 0))) {
            $nBecas = (int) $beca[0]['n'];
            $avisos[] = ['tono' => 'info', 'icono' => 'fa-graduation-cap',
                'texto' => $nBecas . ($nBecas === 1 ? ' beca del 100 %: $' : ' becas del 100 %: $')
                    . number_format((float) $beca[0]['v'], 2) . ' al mes que no se cobran'];
        }

        $lg = insights_ve('league');
        $sinResultado = !$lg ? 0 : (int) $this->escalar(
            "SELECT COUNT(*) FROM dsl_partido p
               JOIN dsl_estado e ON e.estado_id = p.partido_estadoid
              WHERE e.estado_codigo = 'FINALIZADO'
                AND (p.partido_puntoslocal IS NULL OR p.partido_puntosvisitante IS NULL)");
        if ($lg && $this->superaUmbral('partidos_sin_resultado', $sinResultado)) {
            $avisos[] = ['tono' => 'warning', 'icono' => 'fa-trophy',
                'texto' => "$sinResultado partido(s) finalizado(s) sin resultado registrado"];
        }

        $obligVencidas = !$lg ? 0 : (int) $this->escalar(
            "SELECT COUNT(*) FROM dsl_obligacion
              WHERE obligacion_estado NOT IN ('PAGADA','ANULADA')
                AND obligacion_vence < CURDATE()");
        if ($lg && $this->superaUmbral('obligaciones_vencidas', $obligVencidas)) {
            $avisos[] = ['tono' => 'warning', 'icono' => 'fa-clock',
                'texto' => "$obligVencidas obligación(es) de League vencida(s) sin pagar"];
        }

        return $avisos;
    }

    /*==============  Ingresos por sede  ==============*/
    /*
    | Basketball por pago_sedeid —la sede CONGELADA del pago, no la actual del
    | alumno— y Arena por reserva_sedeid. Ver database/044.
    |
    | League va aparte, como «fuera de sede». No es un hueco que rellenar: sus
    | torneos pueden organizarse fuera de las canchas del club, asi que no
    | tiene sede y repartirlo a prorrateo seria inventar. Se rotula y se
    | suma al total, pero no se atribuye a nadie.
    */
    public function ingresosPorSede(array $p): array
    {
        $filas = $this->filas(
            "SELECT s.sede_id, s.sede_nombre nombre,
                    IFNULL(bk.v, 0) basketball, IFNULL(ar.v, 0) arena
               FROM general_sede s
               LEFT JOIN (SELECT pago_sedeid sede, SUM(pago_valor) v
                            FROM alumno_pago
                           WHERE pago_estado = 'C' AND pago_fecha BETWEEN :d1 AND :h1
                           GROUP BY pago_sedeid) bk ON bk.sede = s.sede_id
               LEFT JOIN (SELECT sede, SUM(v) v FROM (
                              SELECT r.reserva_sedeid sede, p.pago_valor v
                                FROM dsa_pago p
                                JOIN dsa_reserva r ON r.reserva_id = p.pago_reservaid
                               WHERE p.pago_estado = 'A' AND p.pago_fecha BETWEEN :d2 AND :h2
                              UNION ALL
                              /* Lo devuelto en el periodo resta (migración 092). */
                              SELECT r.reserva_sedeid, -d.devolucion_valor
                                FROM dsa_devolucion d
                                JOIN dsa_reserva r ON r.reserva_id = d.devolucion_reservaid
                               WHERE d.devolucion_fecha BETWEEN :d3 AND :h3) x
                           GROUP BY sede) ar ON ar.sede = s.sede_id
              WHERE 1 = 1"
             . $this->sede('s.sede_id') . "
              ORDER BY (IFNULL(bk.v,0) + IFNULL(ar.v,0)) DESC, s.sede_nombre",
            [':d1' => $p['desde'], ':h1' => $p['hasta'], ':d2' => $p['desde'], ':h2' => $p['hasta'],
             ':d3' => $p['desde'], ':h3' => $p['hasta']]);

        $r = [];
        foreach ($filas as $f) {
            /* Lo de un módulo que el rol no tiene cuenta como cero. */
            $bk = insights_ve('basketball') ? (float) $f['basketball'] : 0.0;
            $ar = insights_ve('arena') ? (float) $f['arena'] : 0.0;
            $total = $bk + $ar;
            /* Las sedes sin movimiento en el periodo no se listan: una tabla
               con siete filas a cero no informa, solo estorba. */
            if ($total <= 0) { continue; }
            $r[] = ['nombre' => $f['nombre'], 'basketball' => $bk,
                    'arena' => $ar, 'league' => 0.0, 'total' => $total];
        }

        $league = !insights_ve('league') ? 0.0 : (float) $this->escalar(
            "SELECT IFNULL(SUM(abono_valor),0) FROM dsl_abono
              WHERE abono_anulado = 'N' AND abono_fecha BETWEEN :d AND :h",
            [':d' => $p['desde'], ':h' => $p['hasta']]);

        if ($league > 0) {
            $r[] = ['nombre' => 'Fuera de sede (League)', 'basketball' => 0.0,
                    'arena' => 0.0, 'league' => $league, 'total' => $league, 'sinSede' => true];
        }

        return $r;
    }

    /*==============  Ingresos por concepto  ==============*/
    /*
    | Cada modulo tiene su propio catalogo y NO se unifican: «Pension» de
    | Basketball y «Inscripcion de equipo» de League son cosas distintas y
    | mezclarlas bajo una etiqueta comun perderia el sentido de ambas. Se
    | listan juntas pero identificadas por modulo.
    */
    public function ingresosPorConcepto(array $p): array
    {
        $r = [];

        if (insights_ve('basketball'))
        foreach ($this->filas(
            "SELECT IFNULL(c.catalogo_descripcion, p.pago_rubroid) concepto,
                    COUNT(*) n, SUM(p.pago_valor) v
               FROM alumno_pago p
               LEFT JOIN general_tabla_catalogo c
                      ON c.catalogo_valor = p.pago_rubroid AND c.catalogo_tablaid = 5
              WHERE p.pago_estado = 'C' AND p.pago_fecha BETWEEN :d AND :h"
             . $this->sede('p.pago_sedeid') . "
              GROUP BY p.pago_rubroid ORDER BY v DESC",
            [':d' => $p['desde'], ':h' => $p['hasta']]) as $f) {
            $r[] = ['modulo' => 'Fútbol', 'concepto' => $f['concepto'],
                    'n' => (int) $f['n'], 'valor' => (float) $f['v']];
        }

        /* Arena no tiene catalogo de rubros: lo que distingue un ingreso de
           otro es la clase de instalacion, cancha o residencia. */
        if (insights_ve('arena'))
        foreach ($this->filas(
            "SELECT CASE i.instalacion_clase WHEN 'R' THEN 'Residencias' ELSE 'Canchas' END concepto,
                    COUNT(*) n, SUM(p.pago_valor) v
               FROM dsa_pago p
               JOIN dsa_reserva r     ON r.reserva_id = p.pago_reservaid
               JOIN dsa_instalacion i ON i.instalacion_id = r.reserva_instalacionid
              WHERE p.pago_estado = 'A' AND p.pago_fecha BETWEEN :d AND :h"
             . $this->sede('r.reserva_sedeid') . "
              GROUP BY i.instalacion_clase ORDER BY v DESC",
            [':d' => $p['desde'], ':h' => $p['hasta']]) as $f) {
            $r[] = ['modulo' => 'Arena', 'concepto' => $f['concepto'],
                    'n' => (int) $f['n'], 'valor' => (float) $f['v']];
        }

        /* Lo devuelto de reservas (migración 092), en negativo: así los
           conceptos suman lo mismo que «Ingresos». */
        if (insights_ve('arena')) {
            $dv = $this->filas(
                "SELECT COUNT(*) n, IFNULL(SUM(d.devolucion_valor), 0) v
                   FROM dsa_devolucion d
                   JOIN dsa_reserva r ON r.reserva_id = d.devolucion_reservaid
                  WHERE d.devolucion_fecha BETWEEN :d AND :h"
                 . $this->sede('r.reserva_sedeid'),
                [':d' => $p['desde'], ':h' => $p['hasta']])[0] ?? ['n' => 0, 'v' => 0];
            if ((int) $dv['n'] > 0) {
                $r[] = ['modulo' => 'Arena', 'concepto' => 'Devoluciones de reservas',
                        'n' => (int) $dv['n'], 'valor' => -(float) $dv['v']];
            }
        }

        if (insights_ve('league'))
        foreach ($this->filas(
            "SELECT co.concepto_nombre concepto, COUNT(*) n, SUM(a.abono_valor) v
               FROM dsl_abono a
               JOIN dsl_obligacion o ON o.obligacion_id = a.abono_obligacionid
               JOIN dsl_concepto   co ON co.concepto_id = o.obligacion_conceptoid
              WHERE a.abono_anulado = 'N' AND a.abono_fecha BETWEEN :d AND :h
              GROUP BY co.concepto_id ORDER BY v DESC",
            [':d' => $p['desde'], ':h' => $p['hasta']]) as $f) {
            $r[] = ['modulo' => 'League', 'concepto' => $f['concepto'],
                    'n' => (int) $f['n'], 'valor' => (float) $f['v']];
        }

        return $r;
    }

    /*==============  Descuentos y becas  ==============*/
    /*
    | Lo que paga al mes un alumno con beneficio, sobre alumno_pago_descuento
    | (d) y general_sede (s). descuento_valor es la PENSION QUE PAGA, no el
    | descuento: «Descuento $25» en una sede de $35 paga $25. La beca del
    | 100 % paga 0 (aunque tenga un valor viejo). Ver beneficios().
    */
    const SQL_PAGA_BENEFICIO = "CASE WHEN d.descuento_rubroid = 'DBC' THEN 0
                      ELSE LEAST(GREATEST(d.descuento_valor, 0), s.sede_pension) END";

    /** Nombre del tipo: el catálogo llama «Beca» a la del 100 % en algunos sistemas. */
    private static function nombreBeneficio(string $cod, ?string $catalogo): string
    {
        return ['DBC' => 'Beca 100 %', 'DBP' => 'Beca 50 %'][$cod] ?? ($catalogo ?: $cod);
    }

    /*
    | Resumen para Financiero: por tipo, cuántos alumnos ACTIVOS lo tienen y
    | cuánto se deja de cobrar al mes (pensión de la sede - lo que pagan).
    | El detalle está en beneficios() (Becas y descuentos).
    |
    | 2026-11-19: antes sumaba descuento_valor como si fuera el descuento
    | (era lo que pagan) y estimaba aparte las becas del 100 % como un
    | subsidio «no registrado», buscando la descripción 'Beca 100%', que en
    | adfpl, cdjg y champions se llama «Beca».
    */
    public function descuentos(): array
    {
        $tipos = [];
        if (insights_ve('basketball'))
        foreach ($this->filas(
            "SELECT d.descuento_rubroid cod, MAX(c.catalogo_descripcion) tipo, COUNT(*) n,
                    SUM(s.sede_pension) pension, SUM(" . self::SQL_PAGA_BENEFICIO . ") paga
               FROM alumno_pago_descuento d
               LEFT JOIN general_tabla_catalogo c
                      ON c.catalogo_valor = d.descuento_rubroid AND c.catalogo_tablaid = 7
               JOIN sujeto_alumno a ON a.alumno_id = d.descuento_alumnoid
               JOIN general_sede  s ON s.sede_id   = a.alumno_sedeid
              WHERE d.descuento_estado = 'S' AND a.alumno_estado = 'A'"
             . $this->sede('a.alumno_sedeid') . "
              GROUP BY d.descuento_rubroid") as $f) {
            $pension = (float) $f['pension'];
            $paga    = (float) $f['paga'];
            $tipos[] = [
                'cod'        => $f['cod'],
                'tipo'       => self::nombreBeneficio($f['cod'], $f['tipo']),
                'alumnos'    => (int) $f['n'],
                'pension'    => $pension,
                'paga'       => $paga,
                'beneficio'  => $pension - $paga,
                'porcentaje' => $pension > 0 ? ($pension - $paga) / $pension * 100 : null,
            ];
        }
        usort($tipos, static fn($x, $y) => $y['beneficio'] <=> $x['beneficio']);

        $pension = array_sum(array_column($tipos, 'pension'));
        $total   = array_sum(array_column($tipos, 'beneficio'));
        return [
            'tipos'      => $tipos,
            'alumnos'    => array_sum(array_column($tipos, 'alumnos')),
            'pension'    => $pension,
            'beneficio'  => $total,
            'porcentaje' => $pension > 0 ? $total / $pension * 100 : null,
        ];
    }

    /*==============  Ticket promedio por modulo  ==============*/
    public function ticketPromedio(array $p): array
    {
        $t = [];
        foreach ([
            'basketball' => ["alumno_pago", "pago_valor", "pago_estado='C'", "pago_fecha",
                                 $this->sede("pago_sedeid")],
            'arena'      => ["dsa_pago",    "pago_valor", "pago_estado='A'", "pago_fecha",
                                 $this->sedeReserva("pago_reservaid")],
            'league'     => ["dsl_abono",   "abono_valor", "abono_anulado='N'", "abono_fecha",
                                 ""],
        ] as $m => [$tabla, $col, $cond, $fecha, $ambito]) {
            if (!insights_ve($m)) { continue; }
            $r = $this->filas(
                "SELECT COUNT(*) n, IFNULL(AVG($col),0) a FROM `$tabla`
                  WHERE $cond AND $fecha BETWEEN :d AND :h$ambito",
                [':d' => $p['desde'], ':h' => $p['hasta']]);
            $t[$m] = ['n' => (int) ($r[0]['n'] ?? 0), 'ticket' => (float) ($r[0]['a'] ?? 0)];
        }
        return $t;
    }

    /*==============  Facturacion electronica  ==============*/
    /*
    | Se lee del SRI, no se calcula. Interesa el ESTADO tanto como el importe:
    | una factura emitida y no autorizada es dinero que el sistema cree
    | facturado y el SRI no reconoce.
    */
    public function facturacion(array $p): array
    {
        if (!insights_ve('basketball')) { return []; }   /* son facturas de Fútbol */
        return $this->filas(
            "SELECT estado_sri estado, COUNT(*) n, IFNULL(SUM(total),0) v
               FROM facturas_electronicas
              WHERE fecha_emision BETWEEN :d AND :h"
             . $this->sedeAlumno('alumno_id') . "
              GROUP BY estado_sri ORDER BY v DESC",
            [':d' => $p['desde'], ':h' => $p['hasta']]);
    }

    /*==============  Becas y descuentos  ==============*/
    /*
    | Cuanto cuesta el beneficio, a cuantos alcanza, cuanto pagaron y como
    | asisten, por tipo (Beca 100 % DBC, Beca 50 % DBP, Descuento DDS), EN UN
    | MES ($p: desde = dia 1, hasta = ultimo dia; por omision el mes en
    | curso, ver mesBecas()).
    |
    | QUE GUARDA descuento_valor (corregido el 2026-11-19)
    |
    | Es la PENSION QUE PAGA el alumno con el beneficio, no el descuento:
    | un «Descuento» de $25,00 en una sede de $35,00 paga $25,00 (asi lo
    | cobran pagosNew, Pagos y Cobranza, y asi lo confirman los pagos).
    |
    |   paga      = descuento_valor, sin pasar de la pension de la sede;
    |               la beca del 100 % paga 0 (aunque tenga un valor viejo).
    |   beneficio = pension de la sede - paga: lo que se deja de cobrar.
    |
    | EL MES (2026-11-21). La base no guarda historia: ni cuando se desactivo
    | un beneficio ni cuando un alumno paso a inactivo. Para un mes se cuenta
    | lo que si se sabe: alumnos ACTIVOS que ya habian ingresado y con el
    | beneficio vigente ya concedido (descuento_fecha hasta fin de mes).
    |   pagado      pensiones cobradas DE ESE MES (por su periodo «Mayo /
    |               2026»; si no se entiende o es un año mal escrito, por la
    |               fecha del pago). Completos y abonos; nunca eliminados.
    |   asistencia  los dias de ese mes.
    | Los inactivos con el beneficio vigente son los de hoy.
    */

    /** El mes de la pantalla de becas: ?anio=&mes= o el mes en curso; nunca uno futuro. */
    public function mesBecas($anio = null, $mes = null): array
    {
        $hoy  = new \DateTimeImmutable('first day of this month');
        $anio = (int) $anio;
        $mes  = (int) $mes;
        $d = ($anio >= 2000 && $mes >= 1 && $mes <= 12)
            ? new \DateTimeImmutable(sprintf('%04d-%02d-01', $anio, $mes))
            : $hoy;
        if ($d > $hoy) { $d = $hoy; }
        return $this->periodo($d->format('Y-m-01'), $d->format('Y-m-t'));
    }

    /** Primer año con pagos o asistencia, para el selector de año. */
    public function primerAnioBecas(): int
    {
        $a = (int) $this->escalar("SELECT YEAR(MIN(pago_fecha)) FROM alumno_pago WHERE pago_fecha > '2000-01-01'");
        return $a >= 2000 && $a <= (int) date('Y') ? $a : (int) date('Y');
    }

    /*
    | SQL: las pensiones (rubro RPE, alias p) cobradas de un mes. El periodo
    | escrito manda («Mayo / 2026» → 2026-05-01) si es razonable respecto a
    | la fecha del pago (hasta 12 meses antes o 3 despues, como en Futbol);
    | si no, el mes de la fecha del pago.
    */
    private static function sqlPensionDelMes(string $mes): string
    {
        return "p.pago_rubroid = 'RPE' AND p.pago_estado IN ('C','P') AND p.pago_valor > 0
                AND " . self::sqlMesDeLaPension() . " = '$mes'";
    }

    /** La pension de ese mes esta justificada (J: el alumno no asiste y no la paga). */
    private static function sqlJustificadaDelMes(string $mes): string
    {
        return "p.pago_rubroid = 'RPE' AND p.pago_estado = 'J' AND " . self::sqlMesDeLaPension() . " = '$mes'";
    }

    /** El mes (aaaa-mm-01) al que corresponde una pension p. */
    private static function sqlMesDeLaPension(): string
    {
        $periodo = "STR_TO_DATE(CONCAT(TRIM(SUBSTRING_INDEX(p.pago_periodo, '/', -1)), '-',"
                 . " NULLIF(FIELD(LOWER(TRIM(SUBSTRING_INDEX(p.pago_periodo, '/', 1))), 'enero', 'febrero', 'marzo', 'abril', 'mayo',"
                 . " 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'), 0), '-01'), '%Y-%c-%d')";
        $mesPago = "DATE_FORMAT(p.pago_fecha, '%Y-%m-01')";
        return "(CASE WHEN $periodo IS NOT NULL
                           AND $periodo < $mesPago + INTERVAL 4 MONTH
                           AND $periodo >= $mesPago - INTERVAL 12 MONTH
                      THEN $periodo ELSE $mesPago END)";
    }

    /*
    | Lo PAGADO de una pension p (2026-11-27): completa, su valor; pendiente
    | con abonos, lo abonado (valor - saldo). Antes se sumaba el valor entero
    | tambien de las pendientes: 19 pensiones de $396,20 con solo $104,00
    | pagados contaban como cobradas enteras.
    */
    const SQL_PAGADO = "CASE WHEN p.pago_estado = 'P' THEN p.pago_valor - p.pago_saldo ELSE p.pago_valor END";

    public function beneficios(?array $p = null): array
    {
        $p      = $p ?? $this->mesBecas();
        $mes    = substr($p['desde'], 0, 8) . '01';
        $hasta  = $p['hasta'];
        $paga   = self::SQL_PAGA_BENEFICIO;
        /* Activo, ya ingresado y con el beneficio concedido hasta fin de mes. */
        $enMes  = "a.alumno_estado = 'A'
                   AND (a.alumno_fechaingreso IS NULL OR a.alumno_fechaingreso < '1900-01-01' OR a.alumno_fechaingreso <= '$hasta')
                   AND (d.descuento_fecha IS NULL OR d.descuento_fecha <= '$hasta')";
        $delMes = self::sqlPensionDelMes($mes);
        $pagado = self::SQL_PAGADO;
        /* Con el mes justificado (J) no se le cobra: fuera de lo que deberían pagar. */
        $cobrable = "($enMes) AND NOT EXISTS (SELECT 1 FROM alumno_pago p WHERE p.pago_alumnoid = a.alumno_id AND "
                  . self::sqlJustificadaDelMes($mes) . ")";
        $filas = $this->filas(
            "SELECT d.descuento_rubroid cod,
                    MAX(c.catalogo_descripcion) tipo,
                    SUM($enMes) activos,
                    SUM(a.alumno_estado <> 'A') inactivos,
                    SUM(IF($cobrable, s.sede_pension, 0)) pension,
                    SUM(IF($cobrable, $paga, 0)) paga,
                    MIN(IF($enMes, $paga, NULL)) paga_min,
                    MAX(IF($enMes, $paga, NULL)) paga_max,
                    SUM(($enMes) AND $paga >= s.sede_pension) sin_rebaja,
                    IFNULL(SUM(IF($enMes, (SELECT SUM($pagado) FROM alumno_pago p
                                 WHERE p.pago_alumnoid = a.alumno_id AND $delMes), 0)), 0) pagado,
                    IFNULL(SUM(IF($enMes, (SELECT COUNT(*) FROM alumno_pago p
                                 WHERE p.pago_alumnoid = a.alumno_id AND $delMes), 0)), 0) cuotas
               FROM alumno_pago_descuento d
               LEFT JOIN general_tabla_catalogo c
                      ON c.catalogo_valor = d.descuento_rubroid AND c.catalogo_tablaid = 7
               JOIN sujeto_alumno a ON a.alumno_id = d.descuento_alumnoid
               JOIN general_sede  s ON s.sede_id   = a.alumno_sedeid
              WHERE d.descuento_estado = 'S' AND a.alumno_estado IN ('A', 'I')"
             . $this->sede('a.alumno_sedeid') . "
              GROUP BY d.descuento_rubroid");

        /* La asistencia va en consulta aparte: cruzarla en la de arriba
           multiplicaria las filas de pago por las marcas de asistencia y
           inflaria los importes. Solo los dias del mes y los mismos alumnos
           (activos con el beneficio en el mes), como el grupo de comparacion. */
        $asis = [];
        foreach ($this->filas(
            "SELECT d.descuento_rubroid cod,
                    COUNT(v.dia_marca) marcas,
                    SUM(v.dia_marca IN ('P','A')) asistidas,
                    SUM(v.dia_marca IN ('F','J')) faltadas,
                    SUM(v.dia_marca = 'J') avisadas
               FROM alumno_pago_descuento d
               JOIN sujeto_alumno a ON a.alumno_id = d.descuento_alumnoid
               LEFT JOIN insights_v_asistencia_dia v ON v.dia_alumnoid = a.alumno_id
                     AND v.dia_fecha BETWEEN '{$p['desde']}' AND '$hasta'
              WHERE d.descuento_estado = 'S' AND $enMes"
             . $this->sede('a.alumno_sedeid') . "
              GROUP BY d.descuento_rubroid") as $f) {
            $asis[$f['cod']] = $f;
        }

        $r = [];
        foreach ($filas as $f) {
            $a = $asis[$f['cod']] ?? ['marcas' => 0, 'asistidas' => 0, 'faltadas' => 0, 'avisadas' => 0];
            $marcas  = (int) $a['marcas'];
            $faltas  = (int) $a['faltadas'];
            $activos = (int) $f['activos'];
            $pension = (float) $f['pension'];
            $paga    = (float) $f['paga'];

            $r[] = [
                'cod'        => $f['cod'],
                'tipo'       => self::nombreBeneficio($f['cod'], $f['tipo']),
                'activos'    => $activos,
                'inactivos'  => (int) $f['inactivos'],
                'pension'    => $pension,                     /* pension normal de sus sedes, en el mes */
                'paga'       => $paga,                        /* lo que se les cobra en el mes */
                'beneficio'  => $pension - $paga,             /* lo que se deja de cobrar en el mes */
                'porcentaje' => $pension > 0 ? ($pension - $paga) / $pension * 100 : null,
                'pagaMedia'  => $activos > 0 ? $paga / $activos : null,
                'pagaMin'    => $f['paga_min'] === null ? null : (float) $f['paga_min'],
                'pagaMax'    => $f['paga_max'] === null ? null : (float) $f['paga_max'],
                'sinRebaja'  => (int) $f['sin_rebaja'],
                'pagado'     => (float) $f['pagado'],          /* pensiones de ese mes cobradas */
                'cuotas'     => (int) $f['cuotas'],
                'marcas'     => $marcas,
                'asistencia' => $marcas > 0 ? (int) $a['asistidas'] / $marcas * 100 : null,
                'avisadas'   => $faltas > 0 ? (int) $a['avisadas'] / $faltas * 100 : null,
            ];
        }
        /* El que más cuesta primero; los que no tienen activos, al final. */
        usort($r, static fn($x, $y) => [$y['activos'] > 0, $y['beneficio']] <=> [$x['activos'] > 0, $x['beneficio']]);

        return $r;
    }

    /*==============  Los alumnos sin beneficio, para comparar  ==============*/
    /*
    | El grupo de control en el mismo mes: activos ya ingresados sin un
    | beneficio vigente concedido hasta fin de mes. Pagan la tarifa completa,
    | asi que lo que DEBERIA INGRESAR por ellos es la pension de su sede
    | (deberian); al lado, lo cobrado de ese mes (pagado) y su asistencia.
    */
    public function sinBeneficio(?array $p = null): array
    {
        $p     = $p ?? $this->mesBecas();
        $mes   = substr($p['desde'], 0, 8) . '01';
        $hasta = $p['hasta'];
        $donde = "a.alumno_estado = 'A'
                  AND (a.alumno_fechaingreso IS NULL OR a.alumno_fechaingreso < '1900-01-01' OR a.alumno_fechaingreso <= '$hasta')
                  AND NOT EXISTS (SELECT 1 FROM alumno_pago_descuento d
                                   WHERE d.descuento_alumnoid = a.alumno_id AND d.descuento_estado = 'S'
                                     AND (d.descuento_fecha IS NULL OR d.descuento_fecha <= '$hasta'))"
               . $this->sede('a.alumno_sedeid');

        /* Quien tiene el mes justificado (J) no lo paga: no suma a «debería». */
        $justificado = "EXISTS (SELECT 1 FROM alumno_pago p WHERE p.pago_alumnoid = a.alumno_id AND "
                     . self::sqlJustificadaDelMes($mes) . ")";
        $dinero = $this->filas(
            "SELECT COUNT(*) alumnos, IFNULL(SUM(IF($justificado, 0, s.sede_pension)), 0) deberian,
                    IFNULL(SUM($justificado), 0) justificados,
                    IFNULL(SUM((SELECT SUM(" . self::SQL_PAGADO . ") FROM alumno_pago p
                                 WHERE p.pago_alumnoid = a.alumno_id AND " . self::sqlPensionDelMes($mes) . ")), 0) pagado
               FROM sujeto_alumno a
               JOIN general_sede s ON s.sede_id = a.alumno_sedeid
              WHERE $donde")[0] ?? [];

        $f = $this->filas(
            "SELECT COUNT(v.dia_marca) marcas,
                    SUM(v.dia_marca IN ('P','A')) asistidas,
                    SUM(v.dia_marca IN ('F','J')) faltadas,
                    SUM(v.dia_marca = 'J') avisadas
               FROM sujeto_alumno a
               JOIN insights_v_asistencia_dia v ON v.dia_alumnoid = a.alumno_id
                AND v.dia_fecha BETWEEN '{$p['desde']}' AND '$hasta'
              WHERE $donde")[0] ?? [];
        $marcas = (int) ($f['marcas'] ?? 0);
        $faltas = (int) ($f['faltadas'] ?? 0);

        return [
            'alumnos'    => (int) ($dinero['alumnos'] ?? 0),
            'justificados' => (int) ($dinero['justificados'] ?? 0), /* con el mes justificado: no deben */
            'deberian'   => (float) ($dinero['deberian'] ?? 0),   /* pension de su sede, en el mes */
            'pagado'     => (float) ($dinero['pagado'] ?? 0),     /* pensiones de ese mes cobradas */
            'marcas'     => $marcas,
            'asistencia' => $marcas > 0 ? (int) $f['asistidas'] / $marcas * 100 : null,
            'avisadas'   => $faltas > 0 ? (int) $f['avisadas'] / $faltas * 100 : null,
        ];
    }

    /*==============  Incoherencias del beneficio  ==============*/
    /*
    | Casos que no deberian darse y que conviene mirar. No son errores del
    | sistema: son situaciones reales que el dato deja ver.
    |
    | 2026-11-19: antes devolvia frases («El alumno 47 tiene beca del 100 %
    | y pago $20.00 de pension el 2025-04-14»), una por pago, y nadie sabia
    | quien era el alumno 47. Ahora devuelve los datos para que la vista
    | muestre a cada alumno una vez (nombre, cedula, sede, estado), sus
    | pagos y los enlaces a sus pagos y a su beneficio en ds_futbol:
    |
    |   'becaPagada' => alumnos con beca del 100 % que pagaron pension
    |                   despues de concedida, de mayor a menor importe.
    |   'sinActivo'  => beneficios vigentes en alumnos que no estan activos.
    */
    public function anomaliasBeneficio(): array
    {
        $alumno = "CONCAT_WS(' ', a.alumno_primernombre, a.alumno_segundonombre, a.alumno_apellidopaterno, a.alumno_apellidomaterno) nombre,
                   a.alumno_identificacion cedula, a.alumno_estado estado, s.sede_nombre sede";

        /*
        | Alguien con beca del 100 % que aun asi pago pension DESPUES de que se
        | le concediera.
        |
        | La condicion de la fecha no es un detalle: sin ella, la primera
        | version señalaba dos pagos del alumno 142 hechos en abril y mayo con
        | una beca concedida el 16 de junio. No era una incoherencia, era
        | cronologia — pago la tarifa completa hasta que se le concedio la
        | beca, que es exactamente lo que debia pasar.
        |
        | Un aviso que grita por lo normal se deja de leer, y con el se dejan
        | de leer los que si importan.
        */
        $becaPagada = [];
        foreach ($this->filas(
            "SELECT p.pago_alumnoid alumno, p.pago_fecha fecha, p.pago_valor valor, p.pago_periodo periodo,
                    d.descuento_fecha concedida, $alumno
               FROM alumno_pago p
               JOIN alumno_pago_descuento d ON d.descuento_alumnoid = p.pago_alumnoid
               JOIN sujeto_alumno a ON a.alumno_id = p.pago_alumnoid
               LEFT JOIN general_sede s ON s.sede_id = a.alumno_sedeid
              WHERE d.descuento_rubroid = 'DBC' AND d.descuento_estado = 'S'
                AND p.pago_estado = 'C' AND p.pago_rubroid = 'RPE'
                AND (d.descuento_fecha IS NULL OR p.pago_fecha >= d.descuento_fecha)"
             . $this->sede('p.pago_sedeid') . "
              ORDER BY p.pago_fecha, p.pago_id") as $f) {
            $id = (int) $f['alumno'];
            $becaPagada[$id] ??= [
                'id'        => $id,
                'nombre'    => $this->nombrePersona($f['nombre']),
                'cedula'    => (string) $f['cedula'],
                'estado'    => (string) $f['estado'],
                'sede'      => (string) $f['sede'],
                'concedida' => $f['concedida'],
                'pagos'     => [],
                'total'     => 0.0,
            ];
            $becaPagada[$id]['pagos'][] = [
                'fecha'   => $f['fecha'],
                'valor'   => (float) $f['valor'],
                'periodo' => trim((string) $f['periodo']),
            ];
            $becaPagada[$id]['total'] += (float) $f['valor'];
        }
        $becaPagada = array_values($becaPagada);
        usort($becaPagada, static fn($x, $y) => $y['total'] <=> $x['total']);

        /* Beneficios activos de alumnos que ya no lo estan: no cuestan
           dinero, pero inflan el recuento de becados. */
        $sinActivo = [];
        foreach ($this->filas(
            "SELECT a.alumno_id id, $alumno,
                    d.descuento_rubroid rubro, IFNULL(c.catalogo_descripcion, d.descuento_rubroid) tipo, d.descuento_fecha desde
               FROM alumno_pago_descuento d
               JOIN sujeto_alumno a ON a.alumno_id = d.descuento_alumnoid
               LEFT JOIN general_sede s ON s.sede_id = a.alumno_sedeid
               LEFT JOIN general_tabla_catalogo c
                      ON c.catalogo_valor = d.descuento_rubroid AND c.catalogo_tablaid = 7
              WHERE d.descuento_estado = 'S' AND a.alumno_estado <> 'A'"
             . $this->sede('a.alumno_sedeid') . "
              ORDER BY a.alumno_apellidopaterno, a.alumno_apellidomaterno, a.alumno_primernombre") as $f) {
            $f['id']     = (int) $f['id'];
            /* El catálogo llama «Beca» a la del 100 % en algunos sistemas. */
            $f['tipo']   = ['DBC' => 'Beca 100 %', 'DBP' => 'Beca 50 %'][$f['rubro']] ?? $f['tipo'];
            $f['nombre'] = $this->nombrePersona($f['nombre']);
            $sinActivo[] = $f;
        }

        return ['becaPagada' => $becaPagada, 'sinActivo' => $sinActivo];
    }

    /*==============  Los alumnos de un tipo de beneficio  ==============*/
    /*
    | Quiénes son los que cuenta la tarjeta «Con Beca 100 %» de un mes
    | (2026-12-01): la MISMA condición que beneficios() ($enMes: activos, ya
    | ingresados y con el beneficio concedido hasta fin de mes) y el mismo
    | ámbito de sedes, para que la lista y la tarjeta digan el mismo número.
    |
    | Con la foto, los datos del alumno y los del representante para
    | ubicarlo. Lo usan la pantalla (becas/?detalle=DBC) y su PDF y Excel.
    |
    | Sólo los tipos de BECADOS_TIPOS: el código viaja en la URL.
    */
    const BECADOS_TIPOS = ['DBC'];

    public function becados(array $p, string $cod = 'DBC'): array
    {
        if (!in_array($cod, self::BECADOS_TIPOS, true) || !insights_ve('basketball')) { return []; }
        $hasta = $p['hasta'];
        if (!preg_match('~^\d{4}-\d{2}-\d{2}$~', (string) $hasta)) { return []; }

        $filas = $this->filas(
            "SELECT a.alumno_id id,
                    CONCAT_WS(' ', a.alumno_primernombre, a.alumno_segundonombre) nombres,
                    CONCAT_WS(' ', a.alumno_apellidopaterno, a.alumno_apellidomaterno) apellidos,
                    a.alumno_identificacion cedula, a.alumno_fechanacimiento nacimiento,
                    a.alumno_fechaingreso ingreso, a.alumno_imagen imagen, s.sede_nombre sede,
                    d.desde, d.detalle,
                    (SELECT GROUP_CONCAT(DISTINCT h.horario_nombre ORDER BY h.horario_nombre SEPARATOR ' · ')
                       FROM asistencia_asignahorario g
                       JOIN asistencia_horario h ON h.horario_id = g.asignahorario_horarioid AND h.horario_estado <> 'E'
                      WHERE g.asignahorario_alumnoid = a.alumno_id) horario,
                    CONCAT_WS(' ', r.repre_primernombre, r.repre_segundonombre, r.repre_apellidopaterno, r.repre_apellidomaterno) repre,
                    r.repre_identificacion repre_cedula, r.repre_celular repre_celular, r.repre_correo repre_correo,
                    (SELECT c.catalogo_descripcion FROM general_tabla_catalogo c
                      WHERE c.catalogo_valor = r.repre_parentesco AND c.catalogo_tablaid = 4 LIMIT 1) parentesco
               FROM (SELECT descuento_alumnoid, MIN(descuento_fecha) desde,
                            GROUP_CONCAT(DISTINCT NULLIF(TRIM(descuento_detalle), '') SEPARATOR ' · ') detalle
                       FROM alumno_pago_descuento
                      WHERE descuento_estado = 'S' AND descuento_rubroid = :cod
                        AND (descuento_fecha IS NULL OR descuento_fecha <= :h1)
                      GROUP BY descuento_alumnoid) d
               JOIN sujeto_alumno a ON a.alumno_id = d.descuento_alumnoid
               JOIN general_sede  s ON s.sede_id   = a.alumno_sedeid
               LEFT JOIN alumno_representante r ON r.repre_id = a.alumno_repreid
              WHERE a.alumno_estado = 'A'
                AND (a.alumno_fechaingreso IS NULL OR a.alumno_fechaingreso < '1900-01-01' OR a.alumno_fechaingreso <= :h2)"
             . $this->sede('a.alumno_sedeid') . "
              ORDER BY a.alumno_apellidopaterno, a.alumno_apellidomaterno, a.alumno_primernombre, a.alumno_id",
            [':cod' => $cod, ':h1' => $hasta, ':h2' => $hasta]);
        if ($filas === []) { return []; }

        /* La asistencia del mes de cada uno, aparte (ver beneficios()). */
        $asis = [];
        $ids  = implode(',', array_map(static fn($f) => (int) $f['id'], $filas));
        foreach ($this->filas(
            "SELECT dia_alumnoid id, COUNT(*) marcas, SUM(dia_marca IN ('P','A')) asistidas
               FROM insights_v_asistencia_dia
              WHERE dia_fecha BETWEEN :d AND :h AND dia_alumnoid IN ($ids)
              GROUP BY dia_alumnoid",
            [':d' => $p['desde'], ':h' => $hasta]) as $f) {
            $asis[(int) $f['id']] = $f;
        }

        $carpeta = DS_HUB_PATH . 'ds_futbol' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'views'
                 . DIRECTORY_SEPARATOR . 'imagenes' . DIRECTORY_SEPARATOR . 'fotos' . DIRECTORY_SEPARATOR . 'alumno' . DIRECTORY_SEPARATOR;
        $fecha = static fn($f): ?string => ($f && preg_match('~^\d{4}-\d{2}-\d{2}~', (string) $f) && (string) $f >= '1900-01-01')
            ? substr((string) $f, 0, 10) : null;
        $corte = new \DateTimeImmutable($hasta);

        $r = [];
        foreach ($filas as $f) {
            $id     = (int) $f['id'];
            $imagen = basename(trim((string) $f['imagen']));
            $hayFoto = $imagen !== '' && $imagen[0] !== '.' && is_file($carpeta . $imagen);
            $nac    = $fecha($f['nacimiento']);
            $a      = $asis[$id] ?? null;
            $marcas = $a ? (int) $a['marcas'] : 0;
            $r[] = [
                'id'          => $id,
                'nombres'     => $this->nombrePersona($f['nombres']),
                'apellidos'   => $this->nombrePersona($f['apellidos']),
                'cedula'      => trim((string) $f['cedula']),
                'nacimiento'  => $nac,
                'edad'        => $nac ? (new \DateTimeImmutable($nac))->diff($corte)->y : null,   /* al cierre del mes */
                'ingreso'     => $fecha($f['ingreso']),
                'sede'        => (string) $f['sede'],
                'horario'     => trim((string) $f['horario']),
                'desde'       => $fecha($f['desde']),
                'detalle'     => $this->nombrePersona($f['detalle']),
                /* La foto sólo si el archivo está: sin él, la vista pone iniciales. */
                'foto'        => $hayFoto ? $imagen : '',
                'fotoRuta'    => $hayFoto ? $carpeta . $imagen : '',
                'marcas'      => $marcas,
                'asistencia'  => $marcas > 0 ? (int) $a['asistidas'] / $marcas * 100 : null,
                'repre'       => $this->nombrePersona($f['repre']),
                'repreCedula' => trim((string) $f['repre_cedula']),
                'parentesco'  => trim((string) $f['parentesco']),
                'celular'     => preg_replace('~\D~', '', (string) $f['repre_celular']),
                'correo'      => filter_var(trim((string) $f['repre_correo']), FILTER_VALIDATE_EMAIL) ?: '',
            ];
        }
        return $r;
    }

    /** Nombre de la base listo para mostrar: sin entidades viejas ni espacios de más. */
    private function nombrePersona($v): string
    {
        return preg_replace('/\s+/', ' ', trim(html_entity_decode((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /*==============  Alumnos: el estado hoy  ==============*/
    public function alumnos(array $p): array
    {
        $r = $this->filas(
            "SELECT COUNT(*) total,
                    SUM(alumno_estado = 'A') activos,
                    SUM(alumno_estado = 'I') inactivos,
                    SUM(alumno_estado NOT IN ('A','I')) otros
               FROM sujeto_alumno WHERE 1 = 1"
            . $this->sede('alumno_sedeid'));
        $f = $r[0] ?? [];

        $altas = (int) $this->escalar(
            "SELECT COUNT(*) FROM sujeto_alumno
              WHERE alumno_fechaingreso BETWEEN :d AND :h"
            . $this->sede('alumno_sedeid'),
            [':d' => $p['desde'], ':h' => $p['hasta']]);

        $altasAnt = (int) $this->escalar(
            "SELECT COUNT(*) FROM sujeto_alumno
              WHERE alumno_fechaingreso BETWEEN :d AND :h"
            . $this->sede('alumno_sedeid'),
            [':d' => $p['antDesde'], ':h' => $p['antHasta']]);

        $total = (int) ($f['total'] ?? 0);
        $act   = (int) ($f['activos'] ?? 0);
        $ina   = (int) ($f['inactivos'] ?? 0);

        return [
            'total'     => $total,
            'activos'   => $act,
            'inactivos' => $ina,
            'altas'     => $altas,
            'altasAnt'  => $altasAnt,
            /* Sobre activos + inactivos, no sobre el total: los estados
               distintos de esos dos no son ni permanencia ni abandono. */
            'abandono'  => ($act + $ina) > 0 ? $ina / ($act + $ina) * 100 : null,
        ];
    }

    /*==============  Retencion por cohorte  ==============*/
    /*
    | Cuantos de los que entraron en cada mes siguen activos.
    |
    | SE DEVUELVE LA EXPOSICION, Y NO ES UN ADORNO. Los datos reales van del
    | 38 % en enero al 100 % en agosto, y leerlo como una mejora seria un
    | error: la cohorte de agosto no ha tenido tiempo de irse. Comparar 8
    | meses de exposicion con 0 no compara nada.
    |
    | Con el numero de meses delante, quien lee decide. Sin el, el grafico
    | cuenta una historia falsa muy convincente.
    */
    public function retencionPorCohorte(int $meses = 12): array
    {
        $desde = (new \DateTimeImmutable('first day of this month'))
            ->modify('-' . ($meses - 1) . ' months')->format('Y-m-01');

        $filas = $this->filas(
            "SELECT DATE_FORMAT(alumno_fechaingreso, '%Y-%m') cohorte,
                    COUNT(*) ingresaron,
                    SUM(alumno_estado = 'A') siguen,
                    TIMESTAMPDIFF(MONTH, MIN(alumno_fechaingreso), CURDATE()) meses
               FROM sujeto_alumno
              WHERE alumno_fechaingreso >= :d
                /* Una fecha de ingreso futura es un error de digitación
                   (adfpl: 2027-06 en un alumno registrado en 2026-04): salía
                   como un mes más, con exposición negativa. No cuenta. */
                AND alumno_fechaingreso <= CURDATE()"
             . $this->sede('alumno_sedeid') . "
              GROUP BY cohorte ORDER BY cohorte",
            [':d' => $desde]);

        return array_map(static function (array $f): array {
            $n = (int) $f['ingresaron'];
            return [
                'cohorte'    => $f['cohorte'],
                'ingresaron' => $n,
                'siguen'     => (int) $f['siguen'],
                'meses'      => (int) $f['meses'],
                'retencion'  => $n > 0 ? (int) $f['siguen'] / $n * 100 : null,
            ];
        }, $filas);
    }

    /*==============  Distribuciones  ==============*/

    /** Por sede, con su asistencia. La sede del alumno es la ACTUAL: es una
     *  pregunta sobre el presente, no sobre el historial de pagos. */
    public function alumnosPorSede(): array
    {
        return $this->filas(
            "SELECT s.sede_nombre sede,
                    COUNT(*) alumnos,
                    SUM(a.alumno_estado = 'A') activos,
                    ROUND(AVG(TIMESTAMPDIFF(YEAR, a.alumno_fechanacimiento, CURDATE())), 1) edad
               FROM sujeto_alumno a
               JOIN general_sede s ON s.sede_id = a.alumno_sedeid
              WHERE 1 = 1"
             . $this->sede('a.alumno_sedeid') . "
              GROUP BY s.sede_id
              HAVING activos > 0
              ORDER BY activos DESC");
    }

    /*
    | Por ano de nacimiento, que es lo que este sistema llama categoria: no
    | hay bandas U8/U10 en ninguna tabla, y derivarlas exigiria una fecha de
    | corte que cambia cada ano.
    |
    | Los anos SIN alumnos se rellenan con cero. Un hueco en la serie dice
    | que no hay relevo en esa edad, y omitirlo lo escondería.
    */
    public function alumnosPorAnio(): array
    {
        $filas = $this->filas(
            "SELECT YEAR(alumno_fechanacimiento) anio, COUNT(*) alumnos
               FROM sujeto_alumno
              WHERE alumno_estado = 'A' AND alumno_fechanacimiento IS NOT NULL
                AND TIMESTAMPDIFF(YEAR, alumno_fechanacimiento, CURDATE()) BETWEEN 3 AND 60"
             . $this->sede('alumno_sedeid') . "
              GROUP BY anio ORDER BY anio");

        if ($filas === []) { return []; }

        $por = [];
        foreach ($filas as $f) { $por[(int) $f['anio']] = (int) $f['alumnos']; }

        $r = [];
        for ($a = min(array_keys($por)); $a <= max(array_keys($por)); $a++) {
            $r[] = ['anio' => $a, 'alumnos' => $por[$a] ?? 0,
                    'edad' => (int) date('Y') - $a];
        }
        return $r;
    }

    /*
    | Por entrenador. Un alumno puede tener mas de uno —hay tres asi— y por
    | eso se cuenta con DISTINCT: sumar las columnas daria mas alumnos de los
    | que hay.
    */
    public function alumnosPorEntrenador(): array
    {
        /*
        | OJO CON EL FAN-OUT, QUE AQUI YA MORDIO UNA VEZ.
        |
        | asistencia_horario_detalle tiene UNA FILA POR DIA: los 50 horarios
        | declaran cinco cada uno. Unirla directamente con la asistencia
        | multiplicaba cada marca por cinco, y la tabla mostraba 2.885 marcas
        | para un entrenador cuando en todo el sistema hay 1.245. Medido: la
        | suma salia inflada 4,4 veces.
        |
        | El porcentaje sobrevivia casi de milagro —el multiplicador es
        | uniforme— pero deja de serlo con los tres alumnos que tienen dos
        | entrenadores, y el recuento de marcas era simplemente falso.
        |
        | Se resuelve en dos pasos: primero el CONJUNTO de alumnos de cada
        | entrenador, sin repetir; despues la asistencia sobre ese conjunto.
        */
        return $this->filas(
            "SELECT e.empleado_id id, e.empleado_nombre nombre, e.empleado_estado estado,
                    COUNT(*) alumnos,
                    SUM(al.marcas) marcas,
                    ROUND(SUM(al.asistidas) / NULLIF(SUM(al.marcas),0) * 100, 1) asistencia
               FROM sujeto_empleado e
               JOIN (
                     /* Un alumno por entrenador, sin repetir por dia. */
                     SELECT DISTINCT hd.detalle_profesorid profe, a.alumno_id
                       FROM asistencia_horario_detalle hd
                       JOIN asistencia_asignahorario ah ON ah.asignahorario_horarioid = hd.detalle_horarioid
                       JOIN sujeto_alumno a ON a.alumno_id = ah.asignahorario_alumnoid
                                           AND a.alumno_estado = 'A'"
                     . $this->sede('a.alumno_sedeid') . "
                    ) ap ON ap.profe = e.empleado_id
               JOIN (
                     /* Y sus marcas, contadas una sola vez. */
                     SELECT a2.alumno_id,
                            COUNT(v.dia_marca) marcas,
                            SUM(v.dia_marca IN ('P','A')) asistidas
                       FROM sujeto_alumno a2
                       LEFT JOIN insights_v_asistencia_dia v ON v.dia_alumnoid = a2.alumno_id
                      GROUP BY a2.alumno_id
                    ) al ON al.alumno_id = ap.alumno_id
              GROUP BY e.empleado_id
              ORDER BY alumnos DESC");
    }

    /*==============  Asistencia  ==============*/

    /** Tendencia mensual, con las cuatro marcas separadas. */
    public function asistenciaMensual(): array
    {
        return $this->filas(
            "SELECT DATE_FORMAT(dia_fecha, '%Y-%m') mes,
                    COUNT(*) marcas,
                    SUM(dia_marca = 'P') presentes,
                    SUM(dia_marca = 'A') atrasos,
                    SUM(dia_marca = 'F') faltas,
                    SUM(dia_marca = 'J') justificadas,
                    ROUND(SUM(dia_marca IN ('P','A')) / COUNT(*) * 100, 1) pct
               FROM insights_v_asistencia_dia WHERE 1 = 1"
             . $this->sedeAlumno('dia_alumnoid') . "
              GROUP BY mes ORDER BY mes");
    }

    /** Por sede. */
    public function asistenciaPorSede(): array
    {
        return $this->filas(
            "SELECT s.sede_nombre sede,
                    COUNT(*) marcas,
                    ROUND(SUM(v.dia_marca IN ('P','A')) / COUNT(*) * 100, 1) asistencia,
                    ROUND(SUM(v.dia_marca = 'J') / NULLIF(SUM(v.dia_marca IN ('F','J')),0) * 100, 1) avisadas
               FROM insights_v_asistencia_dia v
               JOIN sujeto_alumno a ON a.alumno_id = v.dia_alumnoid
               JOIN general_sede  s ON s.sede_id   = a.alumno_sedeid
              WHERE 1 = 1"
             . $this->sede('a.alumno_sedeid') . "
              GROUP BY s.sede_id ORDER BY marcas DESC");
    }

    /*==============  Cumplimiento de pago  ==============*/
    /*
    | El indicador que la base pedia y el encargo no: cuantos meses paga de
    | verdad un alumno frente a los que lleva matriculado.
    |
    | Se excluyen los becados del 100 %: no pagan porque se les concedio una
    | beca, y contarlos como incumplidores fue un error real de la primera
    | version del centro de atencion.
    */
    public function cumplimientoPago(): array
    {
        $r = $this->filas(
            "SELECT COUNT(*) alumnos,
                    SUM(pagos) cuotas,
                    SUM(meses) meses,
                    SUM(pagos = 0) sinPagar
               FROM (
                 SELECT a.alumno_id,
                        (SELECT COUNT(*) FROM alumno_pago p
                          WHERE p.pago_alumnoid = a.alumno_id
                            AND p.pago_rubroid = 'RPE' AND p.pago_estado = 'C') pagos,
                        GREATEST(1, TIMESTAMPDIFF(MONTH, a.alumno_fechaingreso, CURDATE())) meses
                   FROM sujeto_alumno a
                  WHERE a.alumno_estado = 'A'"
                 . $this->sede('a.alumno_sedeid') . "
                    AND NOT EXISTS (SELECT 1 FROM alumno_pago_descuento d
                                      JOIN general_tabla_catalogo c
                                        ON c.catalogo_valor = d.descuento_rubroid
                                       AND c.catalogo_tablaid = 7
                                     WHERE d.descuento_alumnoid = a.alumno_id
                                       AND d.descuento_estado = 'S'
                                       AND c.catalogo_descripcion LIKE 'Beca 100%')
               ) t");

        $f = $r[0] ?? [];
        $meses  = (int) ($f['meses'] ?? 0);
        $cuotas = (int) ($f['cuotas'] ?? 0);

        return [
            'alumnos'      => (int) ($f['alumnos'] ?? 0),
            'cuotas'       => $cuotas,
            'mesesDebidos' => $meses,
            'sinPagar'     => (int) ($f['sinPagar'] ?? 0),
            'cumplimiento' => $meses > 0 ? $cuotas / $meses * 100 : null,
        ];
    }

    /*==============  Datos que no cuadran  ==============*/
    /*
    | Insights no corrige datos, pero callarlos seria peor: un informe
    | construido sobre una fecha de nacimiento imposible da un promedio de
    | edad imposible, y nadie sabria por que.
    */
    public function anomaliasAlumno(): array
    {
        $a = [];

        foreach ($this->filas(
            "SELECT alumno_id id, alumno_fechanacimiento nace,
                    TIMESTAMPDIFF(YEAR, alumno_fechanacimiento, CURDATE()) edad
               FROM sujeto_alumno
              WHERE alumno_estado = 'A'"
             . $this->sede('alumno_sedeid') . "
                AND (alumno_fechanacimiento IS NULL
                     OR TIMESTAMPDIFF(YEAR, alumno_fechanacimiento, CURDATE()) < 3
                     OR TIMESTAMPDIFF(YEAR, alumno_fechanacimiento, CURDATE()) > 60)
              ORDER BY nace DESC") as $f) {
            $a[] = ['tono' => 'warning', 'icono' => 'fa-calendar-xmark',
                'texto' => 'El alumno ' . (int) $f['id'] . ' figura con '
                         . ($f['nace'] === null ? 'fecha de nacimiento vacía'
                            : $f['edad'] . ' año(s), nacido el ' . $f['nace'])];
        }

        foreach ($this->filas(
            "SELECT e.empleado_id id, e.empleado_nombre nombre,
                    COUNT(DISTINCT ah.asignahorario_alumnoid) alumnos
               FROM sujeto_empleado e
               JOIN asistencia_horario_detalle hd ON hd.detalle_profesorid = e.empleado_id
               JOIN asistencia_asignahorario  ah ON ah.asignahorario_horarioid = hd.detalle_horarioid
               JOIN sujeto_alumno a ON a.alumno_id = ah.asignahorario_alumnoid
                                   AND a.alumno_estado = 'A'
              WHERE e.empleado_estado <> 'A'"
             . $this->sede('a.alumno_sedeid') . "
              GROUP BY e.empleado_id HAVING alumnos > 0") as $f) {
            $a[] = ['tono' => 'danger', 'icono' => 'fa-user-slash',
                'texto' => 'El entrenador «' . $f['nombre'] . '» está inactivo y tiene '
                         . (int) $f['alumnos'] . ' alumno(s) activo(s) asignado(s)'];
        }

        $sinHorario = (int) $this->escalar(
            "SELECT COUNT(*) FROM sujeto_alumno a
              WHERE a.alumno_estado = 'A'"
             . $this->sede('a.alumno_sedeid') . "
                AND NOT EXISTS (SELECT 1 FROM asistencia_asignahorario ah
                                 WHERE ah.asignahorario_alumnoid = a.alumno_id)");
        if ($sinHorario > 0) {
            $a[] = ['tono' => 'info', 'icono' => 'fa-calendar-day',
                'texto' => "$sinHorario alumno(s) activo(s) sin horario asignado: no se les puede tomar asistencia"];
        }

        return $a;
    }

    /*==============  Cuantas veces cae cada dia de la semana  ==============*/
    /*
    | Devuelve [1..7] => veces, con 1 = lunes, que es como numera
    | dsa_horario.horario_dia.
    |
    | ANTES LO HACIA LA BASE, Y COSTABA CARO
    |
    | La primera version generaba un calendario con un producto cartesiano de
    | digitos —1000 filas— y lo correlacionaba por cada fila del resultado.
    | Medido: el mapa de calor tardaba 112,7 ms y la vista de Arena entera
    | 338 ms, con 264 ms solo de consultas.
    |
    | Contar cuantos lunes hay entre dos fechas es aritmetica: el numero de
    | semanas completas mas los dias sueltos del final. Se hace aqui, en O(1),
    | y la consulta recibe siete numeros en vez de generar mil filas.
    |
    | Los valores se interpolan como enteros en el SQL a proposito: son
    | resultado de un calculo propio, no entrada del usuario, y como marcadores
    | habria que repetirlos en cada consulta que use el calendario.
    */
    protected function diasPorSemana(string $desde, string $hasta): array
    {
        $d = new \DateTimeImmutable($desde);
        $h = new \DateTimeImmutable($hasta);
        if ($h < $d) { return array_fill(1, 7, 0); }

        $total    = (int) $d->diff($h)->days + 1;
        $completas = intdiv($total, 7);
        $sobran    = $total % 7;

        $veces = [];
        for ($i = 1; $i <= 7; $i++) { $veces[$i] = $completas; }

        /* Los dias sueltos empiezan en el dia de la semana de la fecha inicial. */
        $dia = (int) $d->format('N');
        for ($i = 0; $i < $sobran; $i++) {
            $veces[$dia]++;
            $dia = $dia === 7 ? 1 : $dia + 1;
        }

        return $veces;
    }

    /**
     * El conteo anterior como tabla derivada, para unirla en la consulta.
     * Siete filas de enteros calculados por nosotros: no hay entrada externa.
     */
    protected function sqlDiasPorSemana(string $desde, string $hasta): string
    {
        $partes = [];
        foreach ($this->diasPorSemana($desde, $hasta) as $dia => $veces) {
            $partes[] = sprintf('SELECT %d dia, %d veces', $dia, $veces);
        }
        return '(' . implode(' UNION ALL ', $partes) . ')';
    }
    /*==============  Resumen de Arena  ==============*/
    public function arenaResumen(array $p): array
    {
        $r = $this->filas(
            "SELECT COUNT(*) reservas,
                    SUM(reserva_estado = 'X') canceladas,
                    SUM(reserva_estado IN ('U','C')) efectivas,
                    IFNULL(SUM(CASE WHEN reserva_estado <> 'X' THEN reserva_total END), 0) facturado,
                    IFNULL(SUM(CASE WHEN reserva_estado <> 'X' THEN reserva_saldo END), 0) saldo,
                    COUNT(DISTINCT reserva_clienteid) clientes
               FROM dsa_reserva
              WHERE reserva_fecha BETWEEN :d AND :h"
            . $this->sede('reserva_sedeid'),
            [':d' => $p['desde'], ':h' => $p['hasta']]);
        $f = $r[0] ?? [];

        $reservas = (int) ($f['reservas'] ?? 0);

        return [
            'reservas'    => $reservas,
            'canceladas'  => (int) ($f['canceladas'] ?? 0),
            'efectivas'   => (int) ($f['efectivas'] ?? 0),
            'facturado'   => (float) ($f['facturado'] ?? 0),
            'saldo'       => (float) ($f['saldo'] ?? 0),
            'clientes'    => (int) ($f['clientes'] ?? 0),
            'cancelacion' => $reservas > 0 ? (int) $f['canceladas'] / $reservas * 100 : null,
            'hoy'         => (int) $this->escalar(
                "SELECT COUNT(*) FROM dsa_reserva
                  WHERE reserva_fecha = CURDATE() AND reserva_estado <> 'X'"
                . $this->sede('reserva_sedeid')),
            'vigentes'    => (int) $this->escalar(
                "SELECT COUNT(*) FROM dsa_reserva
                  WHERE reserva_estado IN ('P','C') AND reserva_fecha >= CURDATE()"
                . $this->sede('reserva_sedeid')),
        ];
    }

    /*==============  Ranking de instalaciones  ==============*/
    /*
    | Ocupacion e ingreso por hora, que son dos cosas distintas y conviene
    | mirarlas juntas: una residencia se alquila por bloques largos y ocupa
    | mucho rindiendo poco por hora; una cancha, al reves. Con solo una de
    | las dos columnas se decidiria mal.
    */
    public function ocupacionPorInstalacion(array $p): array
    {
        $dias = $this->sqlDiasPorSemana($p['desde'], $p['hasta']);

        return $this->filas(
            "SELECT i.instalacion_nombre nombre,
                    i.instalacion_clase clase,
                    s.sede_nombre sede,
                    IFNULL(r.reservas, 0) reservas,
                    IFNULL(r.horas, 0)    horas,
                    IFNULL(r.ingreso, 0)  ingreso,
                    d.disponibles,
                    ROUND(IFNULL(r.horas,0) / NULLIF(d.disponibles,0) * 100, 1) ocupacion,
                    ROUND(IFNULL(r.ingreso,0) / NULLIF(r.horas,0), 2) ingresoHora
               FROM dsa_instalacion i
               JOIN general_sede s ON s.sede_id = i.instalacion_sedeid
               LEFT JOIN (
                     SELECT reserva_instalacionid iid, COUNT(*) reservas,
                            SUM(reserva_horas) horas, SUM(reserva_total) ingreso
                       FROM dsa_reserva
                      WHERE reserva_estado IN ('U','C')
                        AND reserva_fecha BETWEEN :d AND :h"
                     . $this->sede('reserva_sedeid') . "
                      GROUP BY reserva_instalacionid
                    ) r ON r.iid = i.instalacion_id
               JOIN (
                     SELECT h.horario_instalacionid iid,
                            SUM(TIME_TO_SEC(TIMEDIFF(h.horario_hasta, h.horario_desde))/3600
                                * ds.veces) disponibles
                       FROM dsa_horario h
                       JOIN $dias ds ON ds.dia = h.horario_dia
                      WHERE h.horario_estado = 'A'
                      GROUP BY h.horario_instalacionid
                    ) d ON d.iid = i.instalacion_id
              WHERE i.instalacion_estado = 'A'"
             . $this->sede('i.instalacion_sedeid') . "
              ORDER BY ingreso DESC",
            [':d' => $p['desde'], ':h' => $p['hasta']]);
    }

    /*==============  Mapa de calor  ==============*/
    /*
    | Ocupacion por dia de la semana y hora, en PORCENTAJE y no en numero de
    | reservas. La diferencia importa: cinco reservas a las 21:00 con seis
    | instalaciones abiertas es mucho, y las mismas cinco a las 10:00 con
    | veinte franjas disponibles es poco. Un mapa de conteos pintaria las dos
    | igual.
    |
    | Las franjas en que no abre ninguna instalacion se devuelven como null
    | —no como cero— para poder pintarlas en blanco: cerrado no es vacio.
    */
    public function mapaCalor(array $p): array
    {
        $dias = $this->sqlDiasPorSemana($p['desde'], $p['hasta']);

        $filas = $this->filas(
            "SELECT d.dia, d.hora, IFNULL(o.ocupadas, 0) ocupadas, d.disponibles
               FROM (
                     SELECT IF(h.horario_dia = 7, 1, h.horario_dia + 1) dia,
                            hh.hora,
                            COUNT(*) * MAX(ds.veces) disponibles
                       FROM dsa_horario h
                       JOIN $dias ds ON ds.dia = h.horario_dia
                       JOIN dsa_instalacion i ON i.instalacion_id = h.horario_instalacionid
                                             AND i.instalacion_estado = 'A'"
                     . $this->sede('i.instalacion_sedeid') . "
                       JOIN (SELECT 6 hora UNION SELECT 7 UNION SELECT 8 UNION SELECT 9
                             UNION SELECT 10 UNION SELECT 11 UNION SELECT 12 UNION SELECT 13
                             UNION SELECT 14 UNION SELECT 15 UNION SELECT 16 UNION SELECT 17
                             UNION SELECT 18 UNION SELECT 19 UNION SELECT 20 UNION SELECT 21
                             UNION SELECT 22 UNION SELECT 23) hh
                         ON hh.hora >= HOUR(h.horario_desde) AND hh.hora < HOUR(h.horario_hasta)
                      WHERE h.horario_estado = 'A'
                      GROUP BY dia, hh.hora
                    ) d
               LEFT JOIN (
                     SELECT DAYOFWEEK(reserva_fecha) dia, HOUR(reserva_horainicio) hora,
                            COUNT(*) ocupadas
                       FROM dsa_reserva
                      WHERE reserva_estado IN ('U','C')
                        AND reserva_fecha BETWEEN :d AND :h"
                     . $this->sede('reserva_sedeid') . "
                      GROUP BY dia, hora
                    ) o ON o.dia = d.dia AND o.hora = d.hora
              ORDER BY d.hora, d.dia",
            [':d' => $p['desde'], ':h' => $p['hasta']]);

        $mapa = [];
        foreach ($filas as $f) {
            $disp = (int) $f['disponibles'];
            $mapa[(int) $f['hora']][(int) $f['dia']] =
                $disp > 0 ? (int) $f['ocupadas'] / $disp * 100 : null;
        }
        return $mapa;
    }

    /*==============  Incoherencias de Arena  ==============*/
    public function arenaAnomalias(): array
    {
        $a = [];

        $sinHorario = (int) $this->escalar(
            "SELECT COUNT(*) FROM dsa_instalacion i
              WHERE i.instalacion_estado = 'A'"
             . $this->sede('i.instalacion_sedeid') . "
                AND NOT EXISTS (SELECT 1 FROM dsa_horario h
                                 WHERE h.horario_instalacionid = i.instalacion_id
                                   AND h.horario_estado = 'A')");
        if ($sinHorario > 0) {
            $a[] = ['tono' => 'warning', 'icono' => 'fa-clock',
                'texto' => "$sinHorario instalación(es) activa(s) sin horario: su ocupación no se puede calcular"];
        }

        /* Reservas fuera del horario declarado. No es un error del pasado:
           significa que hoy se puede seguir reservando fuera de hora. */
        $fuera = (int) $this->escalar(
            "SELECT COUNT(*) FROM dsa_reserva r
              WHERE r.reserva_estado <> 'X'"
             . $this->sede('r.reserva_sedeid') . "
                AND NOT EXISTS (
                      SELECT 1 FROM dsa_horario h
                       WHERE h.horario_instalacionid = r.reserva_instalacionid
                         AND h.horario_estado = 'A'
                         AND h.horario_dia = IF(DAYOFWEEK(r.reserva_fecha) = 1, 7, DAYOFWEEK(r.reserva_fecha) - 1)
                         AND r.reserva_horainicio >= h.horario_desde
                         AND r.reserva_horafin   <= h.horario_hasta)");
        if ($fuera > 0) {
            $a[] = ['tono' => 'danger', 'icono' => 'fa-calendar-xmark',
                'texto' => "$fuera reserva(s) caen fuera del horario declarado de su instalación"];
        }

        $sinTarifa = (int) $this->escalar(
            "SELECT COUNT(*) FROM dsa_instalacion i
              WHERE i.instalacion_estado = 'A'"
             . $this->sede('i.instalacion_sedeid') . "
                AND NOT EXISTS (SELECT 1 FROM dsa_tarifa t
                                 WHERE t.tarifa_instalacionid = i.instalacion_id
                                   AND t.tarifa_estado = 'A')");
        if ($sinTarifa > 0) {
            $a[] = ['tono' => 'info', 'icono' => 'fa-tag',
                'texto' => "$sinTarifa instalación(es) sin tarifa vigente"];
        }

        $deudores = (int) $this->escalar(
            "SELECT COUNT(DISTINCT reserva_clienteid) FROM dsa_reserva
              WHERE reserva_estado <> 'X' AND reserva_saldo > 0"
            . $this->sede('reserva_sedeid'));
        if ($deudores > 0) {
            $a[] = ['tono' => 'warning', 'icono' => 'fa-user-clock',
                'texto' => "$deudores cliente(s) con saldo pendiente en sus reservas"];
        }

        return $a;
    }

    /*==============  Resumen de League  ==============*/
    public function leagueResumen(array $p): array
    {
        $partidos = $this->filas(
            "SELECT SUM(e.estado_efectivo = 'S') jugados,
                    SUM(e.estado_final = 'N')    pendientes,
                    SUM(e.estado_codigo = 'SUSPENDIDO') suspendidos,
                    SUM(e.estado_codigo = 'CANCELADO')  cancelados,
                    COUNT(*) total
               FROM dsl_partido p
               JOIN dsl_estado e ON e.estado_id = p.partido_estadoid");
        $f = $partidos[0] ?? [];

        return [
            'torneos'     => (int) $this->escalar("SELECT COUNT(*) FROM dsl_torneo WHERE torneo_estado = 'A'"),
            'categorias'  => (int) $this->escalar("SELECT COUNT(*) FROM dsl_categoria WHERE categoria_estado = 'A'"),
            'equipos'     => (int) $this->escalar("SELECT COUNT(DISTINCT inscripcion_equipoid) FROM dsl_inscripcion"),
            'inscritos'   => (int) $this->escalar("SELECT COUNT(*) FROM dsl_inscripcion"),
            /* Solo los habilitados: una plantilla puede tener fichas que no
               llegaron a habilitarse, y contarlas inflaria el numero de
               jugadores que de verdad pueden jugar. */
            'jugadores'   => (int) $this->escalar(
                "SELECT COUNT(DISTINCT plantilla_personaid) FROM dsl_plantilla
                  WHERE plantilla_rol = 'J' AND plantilla_habilitado = 'S'"),
            'fichas'      => (int) $this->escalar(
                "SELECT COUNT(*) FROM dsl_plantilla WHERE plantilla_rol = 'J'"),
            'jugados'     => (int) ($f['jugados'] ?? 0),
            'pendientes'  => (int) ($f['pendientes'] ?? 0),
            'suspendidos' => (int) ($f['suspendidos'] ?? 0),
            'cancelados'  => (int) ($f['cancelados'] ?? 0),
            'partidos'    => (int) ($f['total'] ?? 0),
            /*
            | El recaudado va SIN filtro de periodo, y es deliberado.
            |
            | La primera version lo filtraba por el periodo por omision —el mes
            | en curso— y la tarjeta decia $0,00 mientras la tabla de torneos,
            | justo debajo, decia $2.250,00: los abonos son de febrero. Dos
            | cifras de lo mismo en la misma pantalla, sin nada que explicara la
            | diferencia.
            |
            | La recaudacion de un torneo es una propiedad del torneo, no de un
            | mes: se cobra la inscripcion una vez y ahi queda. El desglose por
            | periodo esta en la vista financiera, que si tiene selector.
            */
            'recaudado'   => (float) $this->escalar(
                "SELECT IFNULL(SUM(abono_valor),0) FROM dsl_abono WHERE abono_anulado = 'N'"),
            'pendienteCobro' => (float) $this->escalar(
                "SELECT IFNULL(SUM(o.obligacion_valor - o.obligacion_descuento + o.obligacion_recargo
                        - IFNULL((SELECT SUM(a.abono_valor) FROM dsl_abono a
                                   WHERE a.abono_obligacionid = o.obligacion_id
                                     AND a.abono_anulado = 'N'), 0)), 0)
                   FROM dsl_obligacion o WHERE o.obligacion_estado <> 'ANULADA'"),
        ];
    }

    /*==============  Ranking de torneos  ==============*/
    public function torneos(): array
    {
        return $this->filas(
            "SELECT t.torneo_id id, t.torneo_nombre nombre, t.torneo_estado estado,
                    t.torneo_desde desde, t.torneo_hasta hasta,
                    (SELECT COUNT(*) FROM dsl_categoria c WHERE c.categoria_torneoid = t.torneo_id) categorias,
                    (SELECT COUNT(*) FROM dsl_inscripcion i
                       JOIN dsl_categoria c ON c.categoria_id = i.inscripcion_categoriaid
                      WHERE c.categoria_torneoid = t.torneo_id) equipos,
                    (SELECT COUNT(DISTINCT pl.plantilla_personaid) FROM dsl_plantilla pl
                       JOIN dsl_inscripcion i ON i.inscripcion_id = pl.plantilla_inscripcionid
                       JOIN dsl_categoria c ON c.categoria_id = i.inscripcion_categoriaid
                      WHERE c.categoria_torneoid = t.torneo_id AND pl.plantilla_rol = 'J') jugadores,
                    (SELECT COUNT(*) FROM dsl_partido pa
                       JOIN dsl_fase f ON f.fase_id = pa.partido_faseid
                       JOIN dsl_categoria c ON c.categoria_id = f.fase_categoriaid
                      WHERE c.categoria_torneoid = t.torneo_id) partidos,
                    (SELECT COUNT(*) FROM dsl_partido pa
                       JOIN dsl_estado e ON e.estado_id = pa.partido_estadoid
                       JOIN dsl_fase f ON f.fase_id = pa.partido_faseid
                       JOIN dsl_categoria c ON c.categoria_id = f.fase_categoriaid
                      WHERE c.categoria_torneoid = t.torneo_id AND e.estado_efectivo = 'S') jugados,
                    IFNULL((SELECT SUM(ab.abono_valor) FROM dsl_abono ab
                       JOIN dsl_obligacion o ON o.obligacion_id = ab.abono_obligacionid
                       JOIN dsl_categoria c ON c.categoria_id = o.obligacion_categoriaid
                      WHERE c.categoria_torneoid = t.torneo_id AND ab.abono_anulado = 'N'), 0) recaudado
               FROM dsl_torneo t
              ORDER BY recaudado DESC, equipos DESC");
    }

    /*==============  Tabla de posiciones  ==============*/
    /*
    | LA PUNTUACION NO SE CODIFICA AQUI. Sale de dsl_categoria
    | —ptsvictoria, ptsderrota, ptswalkover— y de dsl_estado.estado_efectivo,
    | que dice que partidos cuentan. Un walkover suma; un cancelado es final
    | pero NO cuenta.
    |
    | Escribir «2 puntos por victoria» en el SQL habria funcionado hoy y
    | habria mentido el dia que alguien cambie la regla desde la pantalla de
    | categorias, sin que nada avisara.
    */
    public function tablaPosiciones(int $categoriaId): array
    {
        $cat = $this->filas(
            "SELECT categoria_id, categoria_nombre nombre, categoria_ptsvictoria v,
                    categoria_ptsderrota d, categoria_ptswalkover w
               FROM dsl_categoria WHERE categoria_id = :c",
            [':c' => $categoriaId]);
        if ($cat === []) { return ['categoria' => null, 'filas' => []]; }
        $c = $cat[0];

        $filas = $this->filas(
            "SELECT e.equipo_nombre equipo,
                    COUNT(*) jugados,
                    SUM(x.gano) ganados,
                    SUM(NOT x.gano) perdidos,
                    SUM(x.walkover) walkovers,
                    SUM(x.favor)  favor,
                    SUM(x.contra) contra,
                    SUM(x.favor) - SUM(x.contra) diferencia,
                    SUM(CASE WHEN x.gano THEN :v
                             WHEN x.walkover THEN :w
                             ELSE :d END) puntos
               FROM (
                     SELECT p.partido_localid ins,
                            p.partido_puntoslocal favor, p.partido_puntosvisitante contra,
                            (p.partido_puntoslocal > p.partido_puntosvisitante) gano,
                            (es.estado_codigo = 'WALKOVER') walkover
                       FROM dsl_partido p
                       JOIN dsl_estado es ON es.estado_id = p.partido_estadoid
                       JOIN dsl_fase f ON f.fase_id = p.partido_faseid
                      WHERE es.estado_efectivo = 'S' AND f.fase_categoriaid = :c1
                     UNION ALL
                     SELECT p.partido_visitanteid,
                            p.partido_puntosvisitante, p.partido_puntoslocal,
                            (p.partido_puntosvisitante > p.partido_puntoslocal),
                            (es.estado_codigo = 'WALKOVER')
                       FROM dsl_partido p
                       JOIN dsl_estado es ON es.estado_id = p.partido_estadoid
                       JOIN dsl_fase f ON f.fase_id = p.partido_faseid
                      WHERE es.estado_efectivo = 'S' AND f.fase_categoriaid = :c2
                    ) x
               JOIN dsl_inscripcion i ON i.inscripcion_id = x.ins
               JOIN dsl_equipo e ON e.equipo_id = i.inscripcion_equipoid
              GROUP BY x.ins, e.equipo_nombre
              ORDER BY puntos DESC, diferencia DESC, favor DESC",
            [':v' => (int) $c['v'], ':d' => (int) $c['d'], ':w' => (int) $c['w'],
             ':c1' => $categoriaId, ':c2' => $categoriaId]);

        return ['categoria' => $c, 'filas' => $filas];
    }

    /** Categorias que tienen al menos un partido jugado. */
    public function categoriasConPartidos(): array
    {
        return $this->filas(
            "SELECT c.categoria_id id, c.categoria_nombre nombre, t.torneo_nombre torneo,
                    COUNT(*) jugados
               FROM dsl_partido p
               JOIN dsl_estado es ON es.estado_id = p.partido_estadoid AND es.estado_efectivo = 'S'
               JOIN dsl_fase f ON f.fase_id = p.partido_faseid
               JOIN dsl_categoria c ON c.categoria_id = f.fase_categoriaid
               JOIN dsl_torneo t ON t.torneo_id = c.categoria_torneoid
              GROUP BY c.categoria_id ORDER BY t.torneo_nombre, c.categoria_nombre");
    }

    /*==============  Proximos partidos  ==============*/
    public function proximosPartidos(int $limite = 8): array
    {
        return $this->filas(
            "SELECT p.partido_fecha fecha, p.partido_hora hora,
                    es.estado_codigo estado, es.estado_tono tono,
                    l.equipo_nombre local, v.equipo_nombre visitante,
                    c.categoria_nombre categoria,
                    i.instalacion_nombre escenario
               FROM dsl_partido p
               JOIN dsl_estado es ON es.estado_id = p.partido_estadoid
               JOIN dsl_fase f ON f.fase_id = p.partido_faseid
               JOIN dsl_categoria c ON c.categoria_id = f.fase_categoriaid
               JOIN dsl_inscripcion il ON il.inscripcion_id = p.partido_localid
               JOIN dsl_equipo l ON l.equipo_id = il.inscripcion_equipoid
               JOIN dsl_inscripcion iv ON iv.inscripcion_id = p.partido_visitanteid
               JOIN dsl_equipo v ON v.equipo_id = iv.inscripcion_equipoid
               LEFT JOIN dsa_instalacion i ON i.instalacion_id = p.partido_instalacionid
              WHERE p.partido_fecha >= CURDATE() AND es.estado_final = 'N'
              ORDER BY p.partido_fecha, p.partido_hora
              LIMIT " . max(1, min(50, $limite)));
    }

    /*==============  Escenarios propios frente a externos  ==============*/
    /*
    | League no tiene sede porque sus torneos pueden organizarse fuera del
    | club. Pero partido_instalacionid apunta a una instalacion de Arena
    | cuando SI se juega en casa, asi que ese reparto si se puede saber. Es
    | informacion que aparecio al decidir que League no llevara sede.
    */
    public function escenarios(): array
    {
        $r = $this->filas(
            "SELECT SUM(p.partido_instalacionid IS NOT NULL) propios,
                    SUM(p.partido_instalacionid IS NULL)     externos,
                    COUNT(*) total
               FROM dsl_partido p");
        $f = $r[0] ?? [];
        $t = (int) ($f['total'] ?? 0);

        return [
            'propios'  => (int) ($f['propios'] ?? 0),
            'externos' => (int) ($f['externos'] ?? 0),
            'total'    => $t,
            'pctPropios' => $t > 0 ? (int) $f['propios'] / $t * 100 : null,
        ];
    }

    /*==============  Incoherencias de League  ==============*/
    public function leagueAnomalias(): array
    {
        $a = [];

        $sinResultado = (int) $this->escalar(
            "SELECT COUNT(*) FROM dsl_partido p
               JOIN dsl_estado e ON e.estado_id = p.partido_estadoid
              WHERE e.estado_efectivo = 'S'
                AND (p.partido_puntoslocal IS NULL OR p.partido_puntosvisitante IS NULL)");
        if ($sinResultado > 0) {
            $a[] = ['tono' => 'danger', 'icono' => 'fa-clipboard-question',
                'texto' => "$sinResultado partido(s) cuentan para la clasificación pero no tienen resultado"];
        }

        $atrasados = (int) $this->escalar(
            "SELECT COUNT(*) FROM dsl_partido p
               JOIN dsl_estado e ON e.estado_id = p.partido_estadoid
              WHERE e.estado_final = 'N' AND p.partido_fecha < CURDATE()");
        if ($atrasados > 0) {
            $a[] = ['tono' => 'warning', 'icono' => 'fa-hourglass-end',
                'texto' => "$atrasados partido(s) con fecha pasada siguen sin cerrarse"];
        }

        /* Conceptos sin precio: la inscripcion de equipo tiene 150,00 pero
           los demas estan a cero, asi que arbitraje, escenario y carne no
           generan obligacion aunque se usen. */
        $sinPrecio = (int) $this->escalar(
            "SELECT COUNT(*) FROM dsl_concepto WHERE concepto_activo = 'S' AND concepto_valor = 0");
        if ($sinPrecio > 0) {
            $a[] = ['tono' => 'info', 'icono' => 'fa-tag',
                'texto' => "$sinPrecio concepto(s) activo(s) con precio 0,00: no generarán cobro aunque se usen"];
        }

        $noHabilitados = (int) $this->escalar(
            "SELECT COUNT(*) FROM dsl_plantilla WHERE plantilla_rol = 'J' AND plantilla_habilitado <> 'S'");
        if ($noHabilitados > 0) {
            $a[] = ['tono' => 'info', 'icono' => 'fa-id-card',
                'texto' => "$noHabilitados ficha(s) de jugador sin habilitar: no pueden jugar"];
        }

        return $a;
    }


    /*==================================================================
    | Cartera — lo que se debe
    |==================================================================
    | El tablero ya dice CUANTO se debe. Esta seccion dice de QUE, de QUIEN
    | y DESDE CUANDO, que es lo que permite hacer algo al respecto.
    |
    |
    | LA ANTIGUEDAD NO SE MIDE IGUAL EN LOS TRES MODULOS, Y NO ES UN DESCUIDO
    |
    | Cada uno guarda una fecha distinta y solo uno tiene vencimiento real:
    |
    |     League       obligacion_vence. Es una fecha de vencimiento de
    |                  verdad: antes de ella no se debe nada.
    |
    |     Arena        reserva_fecha, el dia de la reserva. Una reserva
    |                  FUTURA con saldo no es mora: es una reserva que
    |                  todavia no se ha usado. Se separa como «aun no
    |                  vencida» en vez de meterla en el tramo mas reciente,
    |                  que es lo que haria un DATEDIFF a secas y abultaria
    |                  la deuda joven con dinero que ni siquiera es exigible.
    |
    |     Basketball   pago_fecha, la fecha del pago. NO hay vencimiento en
    |                  la tabla, asi que la antiguedad se cuenta desde ahi.
    |                  Es una aproximacion y la pantalla lo rotula: decir
    |                  «90 dias de mora» cuando lo que se sabe es «registrado
    |                  hace 90 dias» seria afirmar mas de lo que el dato
    |                  aguanta.
    |
    | Homogeneizarlo exigiria una fecha de vencimiento en alumno_pago, que es
    | un cambio del modulo Basketball y no de este. Queda anotado.
    */

    /** Los tramos de antiguedad, en un solo sitio para que los tres coincidan. */
    protected function tramosCartera(): array
    {
        return [
            ['clave' => 'porVencer', 'nombre' => 'Aún no vencida', 'desde' => null, 'hasta' => null],
            ['clave' => 'd30',       'nombre' => 'Hasta 30 días',  'desde' => 0,    'hasta' => 30],
            ['clave' => 'd60',       'nombre' => '31 a 60 días',   'desde' => 31,   'hasta' => 60],
            ['clave' => 'd90',       'nombre' => '61 a 90 días',   'desde' => 61,   'hasta' => 90],
            ['clave' => 'mas',       'nombre' => 'Más de 90 días', 'desde' => 91,   'hasta' => null],
        ];
    }

    /*
    | Deuda viva por sede y modulo.
    |
    | League no aparece por sede sino en su propia fila: sus torneos pueden
    | organizarse fuera de las canchas del club y no se le puede atribuir una
    | sede sin inventarla (decision R5). Repartirlo a prorrateo daria una
    | tabla mas bonita y una cifra falsa.
    */
    public function carteraPorSede(): array
    {
        $filas = $this->filas(
            "SELECT s.sede_id, s.sede_nombre nombre,
                    IFNULL(bk.v, 0) basketball, IFNULL(bk.n, 0) bkn,
                    IFNULL(ar.v, 0) arena,      IFNULL(ar.n, 0) arn
               FROM general_sede s
               LEFT JOIN (SELECT pago_sedeid sede, SUM(pago_saldo) v, COUNT(*) n
                            FROM alumno_pago
                           WHERE pago_estado = 'P' AND pago_saldo > 0" . self::SIN_ELIMINADOS . "
                           GROUP BY pago_sedeid) bk ON bk.sede = s.sede_id
               LEFT JOIN (SELECT reserva_sedeid sede, SUM(reserva_saldo) v, COUNT(*) n
                            FROM dsa_reserva
                           WHERE reserva_estado <> 'X' AND reserva_saldo > 0
                           GROUP BY reserva_sedeid) ar ON ar.sede = s.sede_id
              WHERE 1 = 1"
            . $this->sede('s.sede_id') . "
              ORDER BY (IFNULL(bk.v,0) + IFNULL(ar.v,0)) DESC, s.sede_nombre");

        $r = [];
        $bk = insights_ve('basketball');
        $ar = insights_ve('arena');
        foreach ($filas as $f) {
            /* Lo de un módulo que el rol no tiene cuenta como cero. */
            $total = ($bk ? (float) $f['basketball'] : 0.0) + ($ar ? (float) $f['arena'] : 0.0);
            if ($total <= 0) { continue; }
            $r[] = [
                'nombre'     => $f['nombre'],
                'basketball' => $bk ? (float) $f['basketball'] : 0.0, 'bkn' => $bk ? (int) $f['bkn'] : 0,
                'arena'      => $ar ? (float) $f['arena'] : 0.0,      'arn' => $ar ? (int) $f['arn'] : 0,
                'total'      => $total,
            ];
        }
        return $r;
    }

    /*
    | Antiguedad de la deuda, por modulo.
    |
    | Se calcula en SQL con CASE y no en PHP recorriendo filas: son 1.700
    | reservas con saldo y traerlas al servidor para clasificarlas seria mover
    | datos para hacer una suma que la base hace sola.
    */
    public function carteraAntiguedad(): array
    {
        $tramo = static function (string $fecha): string {
            return "CASE WHEN $fecha > CURDATE()                    THEN 'porVencer'
                         WHEN DATEDIFF(CURDATE(), $fecha) <= 30     THEN 'd30'
                         WHEN DATEDIFF(CURDATE(), $fecha) <= 60     THEN 'd60'
                         WHEN DATEDIFF(CURDATE(), $fecha) <= 90     THEN 'd90'
                         ELSE 'mas' END";
        };

        $vacio = [];
        foreach ($this->tramosCartera() as $t) { $vacio[$t['clave']] = ['v' => 0.0, 'n' => 0]; }

        $r = ['basketball' => $vacio, 'arena' => $vacio, 'league' => $vacio];

        if (insights_ve('basketball'))
        foreach ($this->filas(
            "SELECT " . $tramo('pago_fecha') . " tramo, SUM(pago_saldo) v, COUNT(*) n
               FROM alumno_pago
              WHERE pago_estado = 'P' AND pago_saldo > 0" . self::SIN_ELIMINADOS
            . $this->sede('pago_sedeid') . "
              GROUP BY tramo") as $f) {
            $r['basketball'][$f['tramo']] = ['v' => (float) $f['v'], 'n' => (int) $f['n']];
        }

        if (insights_ve('arena'))
        foreach ($this->filas(
            "SELECT " . $tramo('reserva_fecha') . " tramo, SUM(reserva_saldo) v, COUNT(*) n
               FROM dsa_reserva
              WHERE reserva_estado <> 'X' AND reserva_saldo > 0"
            . $this->sede('reserva_sedeid') . "
              GROUP BY tramo") as $f) {
            $r['arena'][$f['tramo']] = ['v' => (float) $f['v'], 'n' => (int) $f['n']];
        }

        /* League usa su vencimiento real, que es lo que deberian tener los
           otros dos. El saldo se calcula: obligacion menos lo abonado. */
        if (insights_ve('league'))
        foreach ($this->filas(
            "SELECT " . $tramo('o.obligacion_vence') . " tramo,
                    SUM(o.obligacion_valor - o.obligacion_descuento + o.obligacion_recargo
                        - IFNULL((SELECT SUM(a.abono_valor) FROM dsl_abono a
                                   WHERE a.abono_obligacionid = o.obligacion_id
                                     AND a.abono_anulado = 'N'), 0)) v,
                    COUNT(*) n
               FROM dsl_obligacion o
              WHERE o.obligacion_estado NOT IN ('PAGADA','ANULADA')
              GROUP BY tramo") as $f) {
            $r['league'][$f['tramo']] = ['v' => (float) $f['v'], 'n' => (int) $f['n']];
        }

        return $r;
    }

    /*
    | Evolucion mensual, leida del snapshot y NO recalculada.
    |
    | Es la razon de ser de insights_cartera_snapshot (decision R10): la deuda
    | de marzo no se puede reconstruir hoy, porque los saldos de entonces ya
    | se cobraron y la tabla solo guarda el estado actual. Preguntarle a la
    | base «cuanto se debia en marzo» devolveria lo que se debe HOY de marzo,
    | que es una cifra distinta y sistematicamente menor.
    */
    public function carteraEvolucion(int $meses = 8): array
    {
        $filas = $this->filas(
            "SELECT snapshot_periodo periodo, snapshot_modulo modulo,
                    SUM(snapshot_valor) v, SUM(snapshot_deudores) d
               FROM insights_cartera_snapshot
              WHERE snapshot_tipo = 'REGISTRADA'"
            . $this->sedeSnapshot('snapshot_sedeid') . "
              GROUP BY snapshot_periodo, snapshot_modulo
              ORDER BY snapshot_periodo DESC
              LIMIT " . (int) ($meses * 3));

        $r = [];
        foreach (array_reverse($filas) as $f) {
            if (!insights_ve((string) $f['modulo'])) { continue; }
            $p = $f['periodo'];
            if (!isset($r[$p])) {
                $r[$p] = ['periodo' => $p, 'basketball' => 0.0, 'arena' => 0.0,
                          'league' => 0.0, 'deudores' => 0, 'total' => 0.0];
            }
            $r[$p][$f['modulo']] = (float) $f['v'];
            $r[$p]['deudores']  += (int) $f['d'];
            $r[$p]['total']     += (float) $f['v'];
        }
        return array_values($r);
    }

    /*
    | La deuda de quien ya no esta.
    |
    | Decision R12: cuenta en un KPI aparte y no en la cartera general. Un
    | alumno retirado con saldo no es cobrable de la misma manera que uno
    | activo, y sumarlos da una cifra que nadie puede gestionar. Separarlos
    | permite decidir sobre cada una: perseguir la primera, provisionar la
    | segunda.
    */
    public function carteraRetirados(): array
    {
        if (!insights_ve('basketball')) { return ['valor' => 0.0, 'alumnos' => 0]; }
        $r = $this->filas(
            "SELECT IFNULL(SUM(p.pago_saldo), 0) v,
                    COUNT(DISTINCT p.pago_alumnoid) alumnos
               FROM alumno_pago p
               JOIN sujeto_alumno a ON a.alumno_id = p.pago_alumnoid
              WHERE p.pago_estado = 'P' AND p.pago_saldo > 0
                AND a.alumno_estado NOT IN ('A', 'E')"
            . $this->sede('p.pago_sedeid'));

        return ['valor' => (float) ($r[0]['v'] ?? 0), 'alumnos' => (int) ($r[0]['alumnos'] ?? 0)];
    }

    /*
    | Quien debe, de mayor a menor.
    |
    | AQUI APARECEN DATOS PERSONALES, y por eso esta acotado de tres maneras:
    |
    |   · solo alumnos ACTIVOS con saldo: la lista sirve para gestionar cobro,
    |     no para tener un fichero de morosos historicos;
    |   · un limite duro, porque una tabla de 300 nombres no se gestiona y
    |     ademas volcarla al navegador va contra el §51;
    |   · el ambito de sede del usuario, como todo lo demas.
    |
    | Se devuelve tambien la fecha del saldo mas antiguo: sin ella la lista
    | ordena por importe y esconde al que debe poco desde hace mucho, que
    | suele ser el caso que hay que atender primero.
    */
    public function carteraDeudores(int $limite = 25): array
    {
        $limite = max(1, min(100, $limite));
        if (!insights_ve('basketball')) { return []; }

        return $this->filas(
            "SELECT a.alumno_id,
                    /* El nombre corto basta para gestionar el cobro. No se trae
                       identificacion ni nombre completo: minimizacion de datos. */
                    IFNULL(NULLIF(a.alumno_nombrecorto, ''),
                           CONCAT(a.alumno_primernombre, ' ', a.alumno_apellidopaterno)) nombre,
                    s.sede_nombre sede,
                    SUM(p.pago_saldo) saldo,
                    COUNT(*) cuotas,
                    MIN(p.pago_fecha) masAntiguo,
                    DATEDIFF(CURDATE(), MIN(p.pago_fecha)) dias
               FROM alumno_pago p
               JOIN sujeto_alumno a ON a.alumno_id = p.pago_alumnoid
               JOIN general_sede  s ON s.sede_id   = p.pago_sedeid
              WHERE p.pago_estado = 'P' AND p.pago_saldo > 0
                AND a.alumno_estado = 'A'"
            . $this->sede('p.pago_sedeid') . "
              GROUP BY a.alumno_id, nombre, s.sede_nombre
              ORDER BY saldo DESC
              LIMIT $limite");
    }


    /*==================================================================
    | Transacciones — el último salto del drill-down
    |==================================================================
    | Aqui el dato deja de ser agregado y pasa a ser un pago concreto de una
    | persona concreta. Por eso «transacciones» es una entrada de menu propia
    | con su propio permiso de lectura: quien puede ver que la sede recaudo
    | $11.000 no tiene por que poder ver quien pago cada cuota (§7).
    |
    |
    | LA PAGINACION ES DEL SERVIDOR, NO DEL NAVEGADOR
    |
    | Son 5.499 transacciones. Volcarlas todas y dejar que DataTables pagine
    | en el navegador es justo lo que prohibe el §51, y ademas no escala: cada
    | mes que pasa la pagina tarda mas en cargar aunque el usuario solo mire
    | las veinte primeras filas.
    |
    | Se piden LIMIT filas y se cuenta aparte. Dos consultas en vez de una,
    | pero la segunda es un COUNT que la base resuelve sin traer nada.
    |
    |
    | SOLO SE CONSULTAN LOS MODULOS QUE SE PIDEN
    |
    | Con el filtro de modulo puesto, la UNION se arma con una sola rama en
    | vez de tres. No es una optimizacion prematura: filtrar por modulo es lo
    | primero que hace cualquiera que busca un pago, y unir 4.841 filas de
    | Arena para acabar descartandolas seria trabajo tirado.
    |
    |
    | LOS NOMBRES SE MUESTRAN, Y SE MUESTRAN AL MINIMO
    |
    | Del alumno va el nombre corto; ni identificacion, ni telefono, ni
    | direccion. Ver quien pago es el proposito de la pantalla —sin eso no
    | sirve para conciliar nada—, pero eso no obliga a arrastrar el resto de
    | la ficha.
    */

    /** Los modulos que esta pantalla sabe listar, con su etiqueta. */
    public function modulosTransaccion(): array
    {
        return insights_modulos();     /* solo los del rol */
    }

    /*
    | Devuelve una pagina de transacciones y cuantas hay en total.
    |
    | $filtros: desde, hasta, modulo ('' = los tres)
    */
    public function transaccionesDetalle(array $filtros, int $pagina = 1, int $porPagina = 50): array
    {
        $porPagina = max(10, min(200, $porPagina));
        $pagina    = max(1, $pagina);

        $modulo = (string) ($filtros['modulo'] ?? '');
        if (!isset($this->modulosTransaccion()[$modulo])) { $modulo = ''; }

        $params = [':d' => $filtros['desde'], ':h' => $filtros['hasta']];
        $ramas  = [];

        $ve = $this->modulosTransaccion();
        if (isset($ve['basketball']) && ($modulo === '' || $modulo === 'basketball')) {
            $ramas[] = "SELECT 'basketball' modulo, p.pago_id id, p.pago_fecha fecha,
                               s.sede_nombre sede,
                               IFNULL(c.catalogo_descripcion, p.pago_rubroid) concepto,
                               IFNULL(NULLIF(a.alumno_nombrecorto, ''),
                                      CONCAT(a.alumno_primernombre, ' ', a.alumno_apellidopaterno)) quien,
                               p.pago_valor valor, p.pago_recibo referencia
                          FROM alumno_pago p
                          JOIN sujeto_alumno a ON a.alumno_id = p.pago_alumnoid
                          LEFT JOIN general_sede s ON s.sede_id = p.pago_sedeid
                          LEFT JOIN general_tabla_catalogo c
                                 ON c.catalogo_valor = p.pago_rubroid AND c.catalogo_tablaid = 5
                         WHERE p.pago_estado = 'C' AND p.pago_fecha BETWEEN :d AND :h"
                     . $this->sede('p.pago_sedeid');
        }

        if (isset($ve['arena']) && ($modulo === '' || $modulo === 'arena')) {
            $ramas[] = "SELECT 'arena' modulo, p.pago_id id, p.pago_fecha fecha,
                               s.sede_nombre sede,
                               i.instalacion_nombre concepto,
                               cl.cliente_nombre quien,
                               p.pago_valor valor, p.pago_referencia referencia
                          FROM dsa_pago p
                          JOIN dsa_reserva r      ON r.reserva_id = p.pago_reservaid
                          LEFT JOIN dsa_instalacion i ON i.instalacion_id = r.reserva_instalacionid
                          LEFT JOIN general_sede  s  ON s.sede_id = r.reserva_sedeid
                          LEFT JOIN dsa_cliente   cl ON cl.cliente_id = r.reserva_clienteid
                         WHERE p.pago_estado = 'A' AND p.pago_fecha BETWEEN :d AND :h"
                     . $this->sede('r.reserva_sedeid');
            /* Lo devuelto (migración 092), en negativo: la suma de la
               pantalla coincide con «Ingresos». */
            $ramas[] = "SELECT 'arena' modulo, d.devolucion_id id, d.devolucion_fecha fecha,
                               s.sede_nombre sede,
                               CONCAT('Devolución · ', i.instalacion_nombre) concepto,
                               cl.cliente_nombre quien,
                               -d.devolucion_valor valor, d.devolucion_referencia referencia
                          FROM dsa_devolucion d
                          JOIN dsa_reserva r      ON r.reserva_id = d.devolucion_reservaid
                          LEFT JOIN dsa_instalacion i ON i.instalacion_id = r.reserva_instalacionid
                          LEFT JOIN general_sede  s  ON s.sede_id = r.reserva_sedeid
                          LEFT JOIN dsa_cliente   cl ON cl.cliente_id = r.reserva_clienteid
                         WHERE d.devolucion_fecha BETWEEN :d AND :h"
                     . $this->sede('r.reserva_sedeid');
        }

        if (isset($ve['league']) && ($modulo === '' || $modulo === 'league')) {
            /* League no tiene sede (R5): la columna va nula y la pantalla lo
               rotula como «fuera de sede» en vez de dejar un hueco. */
            $ramas[] = "SELECT 'league' modulo, ab.abono_id id, ab.abono_fecha fecha,
                               NULL sede,
                               co.concepto_nombre concepto,
                               eq.equipo_nombre quien,
                               ab.abono_valor valor, ab.abono_referencia referencia
                          FROM dsl_abono ab
                          JOIN dsl_obligacion o ON o.obligacion_id = ab.abono_obligacionid
                          LEFT JOIN dsl_concepto co ON co.concepto_id = o.obligacion_conceptoid
                          LEFT JOIN dsl_equipo   eq ON eq.equipo_id   = o.obligacion_equipoid
                         WHERE ab.abono_anulado = 'N' AND ab.abono_fecha BETWEEN :d AND :h";
        }

        if ($ramas === []) {
            return ['filas' => [], 'total' => 0, 'pagina' => 1, 'paginas' => 1, 'suma' => 0.0];
        }

        $union = implode("\n UNION ALL\n", $ramas);

        /* El total y la suma, de una sola pasada sobre la union. */
        $resumen = $this->filas(
            "SELECT COUNT(*) n, IFNULL(SUM(valor), 0) v FROM ($union) t", $params);

        $total   = (int)   ($resumen[0]['n'] ?? 0);
        $suma    = (float) ($resumen[0]['v'] ?? 0);
        $paginas = max(1, (int) ceil($total / $porPagina));
        $pagina  = min($pagina, $paginas);
        $desplaz = ($pagina - 1) * $porPagina;

        /* LIMIT y OFFSET son enteros ya acotados arriba, no texto del usuario:
           van en linea porque MySQL no admite marcadores ahi con emulacion
           desactivada. */
        $filas = $this->filas(
            "SELECT * FROM ($union) t
              ORDER BY t.fecha DESC, t.id DESC
              LIMIT $porPagina OFFSET $desplaz", $params);

        return ['filas' => $filas, 'total' => $total, 'suma' => $suma,
                'pagina' => $pagina, 'paginas' => $paginas, 'porPagina' => $porPagina];
    }


    /*==================================================================
    | Umbrales del centro de atención
    |==================================================================
    | «Requiere tu atencion» avisaba con la condicion mas simple que existe:
    | mayor que cero. Con 266 alumnos eso significa que avisa siempre, y un
    | panel que avisa siempre no avisa de nada: se aprende a no mirarlo.
    |
    | Cual es el numero que merece atencion lo sabe la escuela, no el codigo.
    | Por eso vive en insights_umbral (migracion 054) y no en una constante.
    |
    | El umbral apaga el AVISO, nunca el calculo: las pantallas siguen
    | mostrando la cifra entera. Solo cambia cuando el panel levanta la mano.
    */

    /** Los umbrales, leidos una sola vez por peticion. */
    private ?array $umbralesCache = null;

    public function umbrales(): array
    {
        if ($this->umbralesCache === null) {
            $this->umbralesCache = [];
            foreach ($this->filas(
                "SELECT umbral_id, umbral_codigo, umbral_nombre, umbral_ayuda,
                        umbral_unidad, umbral_valor, umbral_estado, umbral_orden,
                        umbral_modificado
                   FROM insights_umbral
                  ORDER BY umbral_orden, umbral_id") as $u) {
                $this->umbralesCache[$u['umbral_codigo']] = $u;
            }
        }
        return $this->umbralesCache;
    }

    /*
    | ¿La medida merece aviso?
    |
    | Si el codigo no existe en la tabla se avisa igual —comportamiento de
    | antes—. Un umbral que se borra por error no puede tener el efecto de
    | silenciar un aviso en silencio: eso seria justo el fallo que no se
    | descubre nunca.
    */
    protected function superaUmbral(string $codigo, float $medida): bool
    {
        $u = $this->umbrales()[$codigo] ?? null;

        if ($u === null)                  { return $medida > 0; }
        if ($u['umbral_estado'] !== 'A')  { return false; }

        return $medida >= (float) $u['umbral_valor'];
    }

    /*
    | Guarda los umbrales que cambian, y solo esos.
    |
    | Escribe en insights_umbral, que es tabla del propio modulo: el candado
    | de InsightsConexion la admite justamente para esto. No se toca ni una
    | fila de otro modulo.
    |
    | Devuelve cuantos cambiaron de verdad. Reescribir los seis en cada envio
    | ensuciaria la marca de «modificado por» de los que nadie toco, y esa
    | marca es lo que permite entender despues por que un aviso dejo de salir.
    */
    /** El módulo del que avisa cada umbral. */
    const UMBRAL_MODULO = [
        'alumnos_sin_pago'       => 'basketball',
        'pagos_pendientes'       => 'basketball',
        'becas_completas'        => 'basketball',
        'cartera_arena'          => 'arena',
        'partidos_sin_resultado' => 'league',
        'obligaciones_vencidas'  => 'league',
    ];

    /** Los umbrales de los módulos del rol (Indicadores no muestra ni guarda los demás). */
    public function umbralesVisibles(): array
    {
        return array_filter($this->umbrales(), static function (array $u): bool {
            $m = self::UMBRAL_MODULO[$u['umbral_codigo']] ?? null;
            return $m === null || insights_ve($m);
        });
    }

    public function guardarUmbrales(array $enviados): int
    {
        $actuales = $this->umbralesVisibles();
        $cambios  = 0;

        foreach ($enviados as $codigo => $datos) {
            if (!isset($actuales[$codigo])) { continue; }

            $valor  = round(max(0, (float) ($datos['valor'] ?? 0)), 2);
            $estado = ($datos['estado'] ?? 'A') === 'A' ? 'A' : 'I';

            $mismo = abs($valor - (float) $actuales[$codigo]['umbral_valor']) < 0.005
                  && $estado === $actuales[$codigo]['umbral_estado'];
            if ($mismo) { continue; }

            $q = $this->conexion()->prepare(
                "UPDATE insights_umbral
                    SET umbral_valor = :v, umbral_estado = :e,
                        umbral_usuarioid = :u, umbral_modificado = NOW()
                  WHERE umbral_codigo = :c");
            $q->execute([
                ':v' => $valor, ':e' => $estado,
                ':u' => usuario_actual_id(), ':c' => $codigo,
            ]);
            $cambios++;
        }

        if ($cambios > 0) {
            $this->umbralesCache = null;
            $this->auditar('EDITAR_UMBRALES', 'configuracion', ['filas' => $cambios]);
        }

        return $cambios;
    }

    /*==============  Ingresos del mes  ==============*/
    /*
    | Lo cobrado a los alumnos en un mes, en bloques: un bloque por rubro y,
    | las pensiones, uno por sede y lugar de entrenamiento. Cada cobro lleva
    | su importe en la columna de su forma de pago (efectivo, Banco de Loja,
    | Banco Pichincha…). Es el reporte que la escuela armaba a mano en Excel.
    |
    |
    | QUÉ ES UN COBRO DEL MES
    |
    | El dinero que entró en el mes, con la fecha en que entró:
    |   · El pago (alumno_pago, estado C o P) por lo que se pagó AL REGISTRARLO,
    |     en su pago_fecha. pago_valor no sirve tal cual: cada abono posterior
    |     se le suma. Lo inicial se calcula como en el consolidado de pagos de
    |     Fútbol (reporteController::datosPagos): total menos el saldo que
    |     quedaba antes del primer abono. Así las dos pantallas cuadran.
    |   · Cada abono (alumno_pago_transaccion, estado C) en su propia fecha y
    |     con su propia forma de pago.
    | Quedan fuera los eliminados (E) y los justificados (J), que valen 0.
    |
    |
    | LA SEDE Y EL LUGAR
    |
    | La sede es pago_sedeid, la de donde se cobró, igual que en el resto de
    | Insights, y respeta las sedes del usuario. El lugar de entrenamiento es
    | el del horario del alumno —cada alumno tiene uno como máximo—; es el de
    | hoy, no el del día del pago, porque el horario no guarda historia.
    */

    /** Orden de los bloques por rubro, el del reporte de la escuela. Las pensiones van al final. */
    private const RUBROS_INGRESOS_MES = ['RPC', 'RIN', 'RKE', 'RNU', 'ROT', 'RPE'];

    /** Mes pedido como «AAAA-MM»; el actual si no es válido o es futuro. */
    public function mesIngresos(?string $mes): array
    {
        $hoy = new \DateTimeImmutable('first day of this month');
        $d = ($mes !== null && preg_match('~^(\d{4})-(\d{2})$~', $mes, $m)
              && (int) $m[1] >= 2000 && (int) $m[2] >= 1 && (int) $m[2] <= 12)
            ? new \DateTimeImmutable(sprintf('%04d-%02d-01', (int) $m[1], (int) $m[2]))
            : $hoy;
        if ($d > $hoy) { $d = $hoy; }
        return $this->periodo($d->format('Y-m-01'), $d->format('Y-m-t'));
    }

    /**
     * Sedes que el usuario puede elegir en el filtro: las suyas y activas.
     * Una sede inactiva no se ofrece (2026-11-24); lo cobrado en ella sigue
     * saliendo con «Todas».
     */
    public function sedesIngresos(): array
    {
        return $this->filas(
            "SELECT s.sede_id id, s.sede_nombre nombre
               FROM general_sede s
              WHERE s.sede_estado = 'A'"
             . $this->sede('s.sede_id') . "
              ORDER BY s.sede_id");
    }

    /*
    | LAS COLUMNAS DE DINERO
    |
    | Ingresos y egresos usan catálogos distintos (forma_pago y
    | forma_entregaingreso), pero el reporte los pone en las MISMAS columnas:
    | lo que entró y salió por Banco de Loja va en «Banco de Loja», sea de un
    | pago de alumno o de un egreso. Así cada bloque cuadra por banco.
    | Un código que no esté aquí abre su propia columna con su nombre.
    */
    private const COLUMNA_DE_FORMA = [
        'FEF' => 'EFE', 'FTL' => 'BLO', 'FTP' => 'BPI', 'FTR' => 'TRA', 'FTC' => 'TAR',   /* pagos de alumnos */
        'EIE' => 'EFE', 'EBL' => 'BLO', 'EBP' => 'BPI', 'EIT' => 'TRA', 'EIC' => 'CHE', 'EID' => 'DES',   /* egresos */
    ];
    private const COLUMNAS = [
        'EFE' => 'Efectivo', 'BLO' => 'Banco de Loja', 'BPI' => 'Banco Pichincha',
        'TRA' => 'Transferencia', 'TAR' => 'Tarjeta', 'CHE' => 'Cheque', 'DES' => 'Descuento',
    ];

    /**
     * Los cobros y los egresos del mes, en bloques.
     *
     * Egresos: balance_egreso activos del mes (egreso_fechapago), en el
     * bloque que eligió quien los registró (egreso_rubroid y, para
     * pensiones, egreso_lugarid; migración 094). Sin bloque van a «Egresos
     * generales». Los honorarios del personal (empleado_ingreso, por fecha
     * de pago) van en su bloque «Honorarios del personal» (2026-12-01).
     * Cada bloque da ingresos, egresos y neto.
     *
     * @param array $p    periodo de mesIngresos()
     * @param int   $sede 0 = todas las del usuario
     */
    public function ingresosDelMes(array $p, int $sede = 0): array
    {
        $vacio = ['bloques' => [], 'columnas' => [], 'totales' => [], 'egresosTotales' => [],
                  'total' => 0.0, 'egresosTotal' => 0.0, 'neto' => 0.0,
                  'cobros' => 0, 'alumnos' => 0, 'nEgresos' => 0, 'nHonorarios' => 0];
        if (!insights_ve('basketball')) { return $vacio; }

        $params = [':d1' => $p['desde'], ':h1' => $p['hasta'], ':d2' => $p['desde'], ':h2' => $p['hasta']];
        $filtroSede = $this->sede('p.pago_sedeid');
        if ($sede > 0) {
            $filtroSede .= ' AND p.pago_sedeid = :s1';
            $params[':s1'] = $sede;
            $params[':s2'] = $sede;
        }
        $filtroSede2 = str_replace(':s1', ':s2', $filtroSede);

        /* El lugar de entrenamiento del alumno (uno como máximo). */
        $lugar = "LEFT JOIN (SELECT ah.asignahorario_alumnoid alumno, MIN(d.detalle_lugarid) lugar
                               FROM asistencia_asignahorario ah
                               JOIN asistencia_horario_detalle d ON d.detalle_horarioid = ah.asignahorario_horarioid
                              GROUP BY ah.asignahorario_alumnoid) LA ON LA.alumno = a.alumno_id
                  LEFT JOIN asistencia_lugar l ON l.lugar_id = LA.lugar
                  LEFT JOIN torneo_torneo tor ON tor.torneo_id = p.pago_campeonatoid";

        /* El campeonato de cada cobro (rubro RPC): el bloque «Campeonato» se
           agrupa por él (2026-11-24). */
        $comunes = "a.alumno_identificacion ident,
                    CONCAT_WS(' ', a.alumno_primernombre, NULLIF(a.alumno_segundonombre, ''),
                              a.alumno_apellidopaterno, NULLIF(a.alumno_apellidomaterno, '')) alumno,
                    p.pago_sedeid sede_id, s.sede_nombre sede, p.pago_rubroid rubro,
                    l.lugar_nombre lugar, p.pago_campeonatoid campeonato_id, tor.torneo_nombre campeonato";

        $filas = $this->filas(
            "SELECT * FROM (
                SELECT 'pago' tipo, p.pago_id id, $comunes,
                       p.pago_fecha fecha, p.pago_fecharegistro registro, p.pago_periodo periodo,
                       p.pago_formapagoid forma,
                       ROUND((p.pago_saldo + p.pago_valor) - IFNULL(pt.transaccion_valorcalculado, p.pago_saldo), 2) valor
                  FROM alumno_pago p
                  JOIN sujeto_alumno a ON a.alumno_id = p.pago_alumnoid
                  JOIN general_sede  s ON s.sede_id   = p.pago_sedeid
                  LEFT JOIN (SELECT transaccion_pagoid, MIN(transaccion_id) primero
                               FROM alumno_pago_transaccion WHERE transaccion_estado = 'C'
                              GROUP BY transaccion_pagoid) t1 ON t1.transaccion_pagoid = p.pago_id
                  LEFT JOIN alumno_pago_transaccion pt ON pt.transaccion_id = t1.primero
                  $lugar
                 WHERE p.pago_estado IN ('C','P') AND p.pago_fecha BETWEEN :d1 AND :h1" . $filtroSede . "
                UNION ALL
                SELECT 'abono', t.transaccion_id, $comunes,
                       t.transaccion_fecha, t.transaccion_fecharegistro, t.transaccion_periodo,
                       t.transaccion_formapagoid, t.transaccion_valor
                  FROM alumno_pago_transaccion t
                  JOIN alumno_pago   p ON p.pago_id   = t.transaccion_pagoid
                  JOIN sujeto_alumno a ON a.alumno_id = p.pago_alumnoid
                  JOIN general_sede  s ON s.sede_id   = p.pago_sedeid
                  $lugar
                 WHERE t.transaccion_estado = 'C' AND p.pago_estado <> 'E'
                   AND t.transaccion_fecha BETWEEN :d2 AND :h2" . $filtroSede2 . "
             ) x
             WHERE x.valor > 0
             ORDER BY x.fecha, x.alumno, x.id",
            $params);

        /*
        | Los egresos. Si la base todavía no tiene la 094, el egreso no tiene
        | bloque: se leen igual y van todos a «Egresos generales», en vez de
        | romper el reporte entero por una columna que falta.
        */
        $con094 = (int) $this->escalar(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'balance_egreso'
                AND COLUMN_NAME IN ('egreso_rubroid', 'egreso_lugarid')") === 2;
        $pe = [':d3' => $p['desde'], ':h3' => $p['hasta']];
        $filtroEgreso = $this->sede('e.egreso_sedeid');
        if ($sede > 0) {
            $filtroEgreso .= ' AND e.egreso_sedeid = :s3';
            $pe[':s3'] = $sede;
        }
        $egresos = $this->filas(
            "SELECT e.egreso_id id, e.egreso_sedeid sede_id, s.sede_nombre sede, e.egreso_fechapago fecha,
                    e.egreso_empresa detalle, e.egreso_descripcion descripcion, e.egreso_monto valor,
                    e.egreso_formaentrega forma, e.egreso_concepto concepto, "
             . ($con094 ? "e.egreso_rubroid rubro, l.lugar_nombre lugar" : "NULL rubro, NULL lugar") . "
               FROM balance_egreso e
               JOIN general_sede s ON s.sede_id = e.egreso_sedeid "
             . ($con094 ? "LEFT JOIN asistencia_lugar l ON l.lugar_id = e.egreso_lugarid" : "") . "
              WHERE e.egreso_estado = 'A' AND e.egreso_monto > 0
                AND e.egreso_fechapago BETWEEN :d3 AND :h3" . $filtroEgreso . "
              ORDER BY e.egreso_fechapago, e.egreso_id",
            $pe);

        /*
        | LOS HONORARIOS DEL PERSONAL (2026-12-01)
        |
        | Se registran en Fútbol › Empleados › Nómina › Honorarios
        | (empleado_ingreso), no en Balance › Egresos, y el reporte no los
        | restaba. Cuentan por la FECHA EN QUE SE PAGÓ (ingreso_fechapago),
        | como los cobros y los demás egresos: el dinero que salió ese mes.
        | Un anticipo pagado hoy por meses futuros cuenta hoy. Los eliminados
        | (ingreso_estado 'E') no. Van en su propio bloque, «Honorarios del
        | personal», de la sede del empleado.
        |
        | El nombre de cada persona sólo sale para quien ve la Nómina
        | (empleadoList): para el resto, «Personal» y la cifra (LOPDP,
        | minimización: el reporte es de dinero, no de sueldos de personas).
        */
        $ph = [':d4' => $p['desde'], ':h4' => $p['hasta']];
        $filtroHon = $this->sede('em.empleado_sedeid');
        if ($sede > 0) {
            $filtroHon .= ' AND em.empleado_sedeid = :s4';
            $ph[':s4'] = $sede;
        }
        $honorarios = $this->filas(
            "SELECT h.ingreso_id id, em.empleado_sedeid sede_id, s.sede_nombre sede, h.ingreso_fechapago fecha,
                    em.empleado_nombre empleado, h.ingreso_concepto concepto_txt, h.ingreso_periodo periodo,
                    h.ingreso_aniomes aniomes, h.ingreso_valor valor, h.ingreso_formapagoid forma,
                    h.ingreso_tipoingresoid tipo
               FROM empleado_ingreso h
               JOIN sujeto_empleado em ON em.empleado_id = h.ingreso_empleadoid
               LEFT JOIN general_sede s ON s.sede_id = em.empleado_sedeid
              WHERE h.ingreso_estado <> 'E' AND h.ingreso_valor > 0
                AND h.ingreso_fechapago BETWEEN :d4 AND :h4" . $filtroHon . "
              ORDER BY h.ingreso_fechapago, em.empleado_nombre, h.ingreso_id",
            $ph);
        $verNombres = puede('ver', 'empleadoList', 'basketball');

        if (!$filas && !$egresos && !$honorarios) { return $vacio; }

        /* Nombres del catálogo: ni el rubro, ni la forma, ni el concepto se escriben aquí. */
        $catalogo = [];
        foreach ($this->filas(
            "SELECT c.catalogo_valor v, c.catalogo_descripcion d
               FROM general_tabla_catalogo c
               JOIN general_tabla t ON t.tabla_id = c.catalogo_tablaid
              WHERE t.tabla_nombre IN ('rubros', 'forma_pago', 'forma_entregaingreso', 'balance_egreso', 'tipo_ingreso')") as $c) {
            $catalogo[$c['v']] = $c['d'];
        }
        $columna = static fn(string $forma): string => self::COLUMNA_DE_FORMA[$forma] ?? $forma;

        /*
        | LAS PENSIONES, POR SEDE Y LUGAR
        |
        | Una sede se parte por lugar sólo si sus pensiones del mes vienen de
        | más de un lugar. El lugar se agrupa por NOMBRE: el mismo campo puede
        | estar dado de alta en dos sedes (CANCHA ESTADIO ANGELICAL es el 6 de
        | una y el 10 de otra) y no debe salir dos veces.
        */
        $nombreLugar = static fn(?string $l): string => $l === null ? '' : mb_strtoupper(trim($l));
        $lugaresPorSede = [];
        foreach ($filas as $f) {
            if ($f['rubro'] === 'RPE') {
                $lugaresPorSede[$f['sede_id']][$nombreLugar($f['lugar'])] = true;
            }
        }
        $indiceLugar = [];
        $bloquePension = function (int $sedeId, string $sedeNombre, ?string $lugar) use (&$lugaresPorSede, &$indiceLugar, $nombreLugar): array {
            $partir = count($lugaresPorSede[$sedeId] ?? []) > 1;
            if (!$partir) {
                return ['RPE-' . $sedeId, 'Pensiones · ' . $sedeNombre, null];
            }
            $n = $nombreLugar($lugar);
            $indiceLugar[$n] = $indiceLugar[$n] ?? count($indiceLugar) + 1;
            return ['RPE-' . $sedeId . '-' . $indiceLugar[$n], 'Pensiones · ' . $sedeNombre,
                    $n === '' ? 'Sin lugar asignado' : trim((string) $lugar)];
        };

        $bloques = [];
        $nuevo = static fn(string $clave, string $rubro, string $titulo, ?string $lugar): array => [
            'clave' => $clave, 'rubro' => $rubro, 'titulo' => $titulo, 'lugar' => $lugar,
            'filas' => [], 'egresos' => [], 'formas' => [], 'egresosFormas' => [],
            'total' => 0.0, 'egresosTotal' => 0.0, 'neto' => 0.0,
            'grupos' => [],   /* sólo Campeonato: un grupo por campeonato */
        ];

        $totales = [];
        $alumnos = [];
        foreach ($filas as $f) {
            $valor = round((float) $f['valor'], 2);
            $col   = $columna((string) $f['forma']);
            $totales[$col] = ($totales[$col] ?? 0) + $valor;
            $alumnos[$f['ident'] . '|' . $f['alumno']] = true;

            if ($f['rubro'] === 'RPE') {
                [$clave, $titulo, $sub] = $bloquePension((int) $f['sede_id'], (string) $f['sede'], $f['lugar']);
            } else {
                [$clave, $titulo, $sub] = [(string) $f['rubro'], $catalogo[$f['rubro']] ?? (string) $f['rubro'], null];
            }
            $bloques[$clave] ??= $nuevo($clave, (string) $f['rubro'], $titulo, $sub);
            $bloques[$clave]['filas'][] = [
                'tipo'     => $f['tipo'],
                'id'       => (int) $f['id'],
                'ident'    => (string) $f['ident'],
                'alumno'   => (string) $f['alumno'],
                'sede'     => (string) $f['sede'],
                'fecha'    => (string) $f['fecha'],
                'registro' => (string) $f['registro'],
                'periodo'  => trim((string) $f['periodo']),
                'rubro'    => $catalogo[$f['rubro']] ?? (string) $f['rubro'],
                'forma'    => $catalogo[$f['forma']] ?? (string) $f['forma'],
                'col'      => $col,
                'valor'    => $valor,
                'campeonato' => $f['rubro'] === 'RPC' ? trim((string) ($f['campeonato'] ?? '')) ?: 'Sin campeonato' : '',
            ];
            $bloques[$clave]['formas'][$col] = ($bloques[$clave]['formas'][$col] ?? 0) + $valor;
            $bloques[$clave]['total'] += $valor;

            /* Campeonato: cada cobro en el grupo de su campeonato. */
            if ($f['rubro'] === 'RPC') {
                $g = 'C' . (int) ($f['campeonato_id'] ?? 0);
                $bloques[$clave]['grupos'][$g] ??= ['nombre' => trim((string) ($f['campeonato'] ?? '')) ?: 'Sin campeonato',
                                                    'filas' => [], 'formas' => [], 'total' => 0.0];
                $bloques[$clave]['grupos'][$g]['filas'][] = end($bloques[$clave]['filas']);
                $bloques[$clave]['grupos'][$g]['formas'][$col] = ($bloques[$clave]['grupos'][$g]['formas'][$col] ?? 0) + $valor;
                $bloques[$clave]['grupos'][$g]['total'] += $valor;
            }
        }

        $egresosTotales = [];
        foreach ($egresos as $e) {
            $valor = round((float) $e['valor'], 2);
            $col   = $columna((string) $e['forma']);
            $egresosTotales[$col] = ($egresosTotales[$col] ?? 0) + $valor;

            $rubro = (string) ($e['rubro'] ?? '');
            if ($rubro === 'RPE') {
                [$clave, $titulo, $sub] = $bloquePension((int) $e['sede_id'], (string) $e['sede'], $e['lugar']);
            } elseif ($rubro !== '' && in_array($rubro, self::RUBROS_INGRESOS_MES, true)) {
                [$clave, $titulo, $sub] = [$rubro, $catalogo[$rubro] ?? $rubro, null];
            } else {
                [$clave, $titulo, $sub, $rubro] = ['EGR', 'Egresos generales', null, 'EGR'];
            }
            $bloques[$clave] ??= $nuevo($clave, $rubro, $titulo, $sub);
            $bloques[$clave]['egresos'][] = [
                'id'          => (int) $e['id'],
                'sede'        => (string) $e['sede'],
                'fecha'       => (string) $e['fecha'],
                'detalle'     => trim((string) $e['detalle']),
                'descripcion' => trim((string) $e['descripcion']),
                'concepto'    => $catalogo[$e['concepto']] ?? (string) $e['concepto'],
                'forma'       => $catalogo[$e['forma']] ?? (string) $e['forma'],
                'col'         => $col,
                'valor'       => $valor,
            ];
            $bloques[$clave]['egresosFormas'][$col] = ($bloques[$clave]['egresosFormas'][$col] ?? 0) + $valor;
            $bloques[$clave]['egresosTotal'] += $valor;
        }

        /* Los honorarios, en su bloque: el mes al que corresponden va en la
           descripción («Honorarios de noviembre 2026»), para que un anticipo
           se lea como tal. */
        $MESES = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        foreach ($honorarios as $e) {
            $valor = round((float) $e['valor'], 2);
            $col   = $columna((string) $e['forma']);
            $egresosTotales[$col] = ($egresosTotales[$col] ?? 0) + $valor;
            $am = (int) ($e['aniomes'] ?? 0);
            $mesDe = $am > 0 ? 'de ' . $MESES[$am % 100] . ' ' . intdiv($am, 100) : trim((string) $e['periodo']);
            $bloques['HON'] ??= $nuevo('HON', 'HON', 'Honorarios del personal', null);
            $bloques['HON']['egresos'][] = [
                'id'          => (int) $e['id'],
                'sede'        => (string) ($e['sede'] ?? ''),
                'fecha'       => (string) $e['fecha'],
                'detalle'     => $verNombres ? trim((string) $e['empleado']) : 'Personal',
                'descripcion' => trim('Honorarios ' . $mesDe . ($verNombres && trim((string) $e['concepto_txt']) !== '' ? ' · ' . trim((string) $e['concepto_txt']) : '')),
                'concepto'    => $catalogo[$e['tipo']] ?? (string) $e['tipo'],
                'forma'       => $catalogo[$e['forma']] ?? (string) $e['forma'],
                'col'         => $col,
                'valor'       => $valor,
            ];
            $bloques['HON']['egresosFormas'][$col] = ($bloques['HON']['egresosFormas'][$col] ?? 0) + $valor;
            $bloques['HON']['egresosTotal'] += $valor;
        }

        foreach ($bloques as &$b) {
            $b['total']        = round($b['total'], 2);
            $b['egresosTotal'] = round($b['egresosTotal'], 2);
            $b['neto']         = round($b['total'] - $b['egresosTotal'], 2);
            /* Los campeonatos, del que más recaudó al que menos. */
            uasort($b['grupos'], static fn(array $x, array $y): int => [$y['total'], $x['nombre']] <=> [$x['total'], $y['nombre']]);
            foreach ($b['grupos'] as &$g) { $g['total'] = round($g['total'], 2); }
            unset($g);
            $b['grupos'] = array_values($b['grupos']);
        }
        unset($b);

        /* Orden: rubros como en el reporte de la escuela; pensiones por sede y
           lugar; los honorarios y los egresos sin bloque, al final. */
        $orden = array_flip(self::RUBROS_INGRESOS_MES) + ['HON' => 98, 'EGR' => 99];
        uasort($bloques, static function (array $a, array $b) use ($orden): int {
            return [$orden[$a['rubro']] ?? 50, $a['titulo'], $a['lugar'] ?? '']
               <=> [$orden[$b['rubro']] ?? 50, $b['titulo'], $b['lugar'] ?? ''];
        });

        /* Columnas: las conocidas en su orden, luego las que aparezcan. */
        $usadas = array_keys($totales + $egresosTotales);
        $columnas = [];
        foreach (self::COLUMNAS as $k => $etq) {
            if (in_array($k, $usadas, true)) { $columnas[$k] = $etq; }
        }
        foreach ($usadas as $k) {
            if (!isset($columnas[$k])) { $columnas[$k] = $catalogo[$k] ?? $k; }
        }

        $total        = round(array_sum($totales), 2);
        $egresosTotal = round(array_sum($egresosTotales), 2);

        return [
            'bloques'        => array_values($bloques),
            'columnas'       => $columnas,
            'totales'        => array_map(static fn($v) => round($v, 2), $totales),
            'egresosTotales' => array_map(static fn($v) => round($v, 2), $egresosTotales),
            'total'          => $total,
            'egresosTotal'   => $egresosTotal,
            'neto'           => round($total - $egresosTotal, 2),
            'cobros'         => count($filas),
            'alumnos'        => count($alumnos),
            'nEgresos'       => count($egresos) + count($honorarios),
            'nHonorarios'    => count($honorarios),
        ];
    }

    /*==============  Catalogo de reportes  ==============*/
    /*
    | El catalogo vive en codigo y no en una tabla, a proposito: cada entrada
    | apunta a una vista concreta, y una tabla que hubiera que mantener en
    | paralelo con las vistas se desincronizaria en el primer cambio de ruta.
    |
    | NO SE DUPLICA LO QUE BASKETBALL YA TIENE. Once reportes existen ahi
    | desde antes; el catalogo ENLAZA a ellos en vez de reimplementarlos, que
    | es lo que pide el §51 del encargo. Se marcan como «externo» para que se
    | vea de donde sale cada uno.
    |
    | Cada entrada declara ademas la VISTA que hay que tener concedida para
    | abrirla. Un reporte que el usuario no puede ver no se le muestra: no
    | tiene sentido ofrecer una puerta cerrada.
    */
    public function catalogoReportes(): array
    {
        return [
            /* ---------- Consolidado ---------- */
            'consolidado' => [
                'titulo'   => 'Panel ejecutivo',
                'resumen'  => 'Ingresos, cartera, transacciones y ocupación de sus módulos, con comparación entre periodos.',
                'categoria'=> 'Gerencial',
                'icono'    => 'fas fa-chart-line',
                'vista'    => 'dashboard',
                'url'      => APP_URL . 'dashboard/',
                'externo'  => false,
            ],
            'financiero' => [
                'titulo'   => 'Consolidado financiero',
                'resumen'  => 'Ingresos por módulo, por sede y por concepto; descuentos, ticket promedio y facturación electrónica.',
                'categoria'=> 'Financiero',
                'icono'    => 'fas fa-dollar-sign',
                'vista'    => 'financiero',
                'url'      => APP_URL . 'financiero/',
                'externo'  => false,
            ],
            'cartera' => [
                'titulo'   => 'Cartera',
                'resumen'  => 'Lo que se debe: por módulo, por sede y por antigüedad, con la evolución mensual y quiénes deben. Separa la deuda de alumnos retirados.',
                'categoria'=> 'Financiero',
                'icono'    => 'fas fa-hand-holding-usd',
                'vista'    => 'cartera',
                'url'      => APP_URL . 'cartera/',
                'externo'  => false,
            ],

            'transacciones' => [
                'titulo'   => 'Transacciones',
                'resumen'  => 'El detalle pago a pago de sus módulos, con filtros de periodo y módulo. Muestra personas identificadas, así que exige su propio permiso.',
                'categoria'=> 'Financiero',
                'icono'    => 'fas fa-list-ul',
                'vista'    => 'transacciones',
                'url'      => APP_URL . 'transacciones/',
                'externo'  => false,
            ],

            'indicadores' => [
                'titulo'   => 'Indicadores',
                'resumen'  => 'Desde qué número el panel levanta la mano. Cambiar un umbral silencia o despierta un aviso; nunca oculta una cifra.',
                'categoria'=> 'Gerencial',
                'icono'    => 'fas fa-sliders-h',
                'vista'    => 'configuracion',
                'url'      => APP_URL . 'configuracion/',
                'externo'  => false,
            ],
            'becas' => [
                'titulo'   => 'Becas y descuentos',
                'resumen'  => 'Por tipo de beca o descuento: cuántos alumnos activos lo tienen, cuánto se deja de cobrar al mes, cuánto pagaron desde que lo tienen y cómo asisten.',
                'categoria'=> 'Financiero',
                'icono'    => 'fas fa-user-graduate',
                'vista'    => 'becas',
                'url'      => APP_URL . 'becas/',
                'externo'  => false,
            ],

            'ingresosMes' => [
                'titulo'   => 'Ingresos del mes',
                'resumen'  => 'Lo cobrado a los alumnos y lo gastado en el mes, por bloque (campeonatos, inscripciones, kits, uniformes y pensiones por sede), en efectivo y cada banco, con el neto.',
                'categoria'=> 'Financiero',
                'icono'    => 'fas fa-cash-register',
                'vista'    => 'ingresosMes',
                'url'      => APP_URL . 'ingresosMes/',
                'externo'  => false,
            ],

            /* ---------- Por módulo ---------- */
            'basketball' => [
                'titulo'   => 'Alumnos y retención',
                'resumen'  => 'Altas, bajas, retención por cohorte con su exposición, distribución por año de nacimiento, sede y entrenador.',
                'categoria'=> 'Fútbol',
                'icono'    => 'fas fa-users',
                'vista'    => 'basketball',
                'url'      => insights_url('basketball'),
                'externo'  => false,
            ],
            'asistencia' => [
                'titulo'   => 'Asistencia',
                'resumen'  => 'Porcentaje por sede y entrenador, tendencia mensual y proporción de inasistencias avisadas por el representante.',
                'categoria'=> 'Fútbol',
                'icono'    => 'fas fa-clipboard-check',
                'vista'    => 'basketball',
                'url'      => insights_url('basketball'),
                'externo'  => false,
            ],
            'ocupacion' => [
                'titulo'   => 'Ocupación y mapa de calor',
                'resumen'  => 'Ocupación por instalación, ingreso por hora y mapa de franjas por día y hora.',
                'categoria'=> 'Arena',
                'icono'    => 'fas fa-warehouse',
                'vista'    => 'arena',
                'url'      => APP_URL . 'arena/',
                'externo'  => false,
            ],
            'torneos' => [
                'titulo'   => 'Torneos y clasificación',
                'resumen'  => 'Participación, calendario, tabla de posiciones con la puntuación de cada categoría y recaudación por torneo.',
                'categoria'=> 'League',
                'icono'    => 'fas fa-trophy',
                'vista'    => 'league',
                'url'      => APP_URL . 'league/',
                'externo'  => false,
            ],

            /* ---------- Los que ya existen en Basketball ---------- */
            'bkPagos' => [
                'titulo'   => 'Consolidado de pagos',
                'resumen'  => 'Detalle de los cobros de la escuela por rubro y forma de pago.',
                'categoria'=> 'Fútbol',
                'icono'    => 'fas fa-file-invoice-dollar',
                'vista'    => null,
                'url'      => DS_FUTBOL_URL . 'reportePagos/',
                'externo'  => true,
            ],
            'bkPendientes' => [
                'titulo'   => 'Pagos pendientes',
                'resumen'  => 'Alumnos con saldo por cobrar, con su sede y su representante.',
                'categoria'=> 'Fútbol',
                'icono'    => 'fas fa-hand-holding-usd',
                'vista'    => null,
                'url'      => DS_FUTBOL_URL . 'reportePendientes/',
                'externo'  => true,
            ],
            'bkRubros' => [
                'titulo'   => 'Alumnos por rubro',
                'resumen'  => 'Qué se cobra a cada alumno y por qué concepto.',
                'categoria'=> 'Fútbol',
                'icono'    => 'fas fa-tags',
                'vista'    => null,
                'url'      => DS_FUTBOL_URL . 'reporteRubros/',
                'externo'  => true,
            ],
            'bkAsistencia' => [
                'titulo'   => 'Registro de asistencia',
                'resumen'  => 'El calendario de asistencia de cada alumno, día a día.',
                'categoria'=> 'Fútbol',
                'icono'    => 'fas fa-calendar-check',
                'vista'    => null,
                'url'      => DS_FUTBOL_URL . 'reporteAsistencia/',
                'externo'  => true,
            ],
            'bkBalance' => [
                'titulo'   => 'Balance de resultados',
                'resumen'  => 'Ingresos frente a egresos de la escuela en el periodo.',
                'categoria'=> 'Financiero',
                'icono'    => 'fas fa-scale-balanced',
                'vista'    => null,
                'url'      => DS_FUTBOL_URL . 'balanceResultados/',
                'externo'  => true,
            ],
            'bkFactura' => [
                'titulo'   => 'Facturación por representante',
                'resumen'  => 'Comprobantes emitidos agrupados por representante.',
                'categoria'=> 'Financiero',
                'icono'    => 'fas fa-receipt',
                'vista'    => null,
                'url'      => DS_FUTBOL_URL . 'reporteRepresentanteFactura/',
                'externo'  => true,
            ],
        ];
    }

    /*==============  Favoritos  ==============*/
    /*
    | Preferencia personal, guardada por usuario. Es lo primero que Insights
    | escribe desde la interfaz, asi que pasa por InsightsConexion: si el
    | candado estuviera mal puesto, marcar un favorito fallaria.
    */
    public function favoritos(): array
    {
        $filas = $this->filas(
            "SELECT favorito_reporte FROM insights_favorito WHERE favorito_usuarioid = :u",
            [':u' => usuario_actual_id()]);

        return array_column($filas, 'favorito_reporte');
    }

    /** Marca o desmarca. Devuelve el estado en que queda. */
    public function alternarFavorito(string $reporte): bool
    {
        /* La clave tiene que existir en el catalogo: sin esta comprobacion,
           cualquier cadena entraria en la tabla y quedarian favoritos
           huerfanos que no apuntan a nada. */
        if (!array_key_exists($reporte, $this->catalogoReportes())) {
            return false;
        }

        $u = usuario_actual_id();
        $ya = (int) $this->escalar(
            "SELECT COUNT(*) FROM insights_favorito
              WHERE favorito_usuarioid = :u AND favorito_reporte = :r",
            [':u' => $u, ':r' => $reporte]);

        if ($ya > 0) {
            $q = $this->conexion()->prepare(
                "DELETE FROM insights_favorito
                  WHERE favorito_usuarioid = :u AND favorito_reporte = :r");
            $q->execute([':u' => $u, ':r' => $reporte]);
            return false;
        }

        $q = $this->conexion()->prepare(
            "INSERT INTO insights_favorito (favorito_usuarioid, favorito_reporte, favorito_fecha)
             VALUES (:u, :r, NOW())");
        $q->execute([':u' => $u, ':r' => $reporte]);
        return true;
    }

    /*==============  Auditoria  ==============*/
    /*
    | Registra que hizo quien. Los filtros van ESTRUCTURADOS —periodo y sede—
    | y nunca en texto libre: un filtro puede llevar el nombre o la cedula de
    | un alumno, y entonces la tabla de auditoria se vuelve un almacen
    | paralelo de datos personales que nadie vigila. Ver database/051.
    |
    | No lanza nunca. Que falle el registro no puede impedir la accion que se
    | estaba auditando ni, peor, romper una descarga a medias; pero tampoco
    | se traga el error en silencio sin dejar rastro en el log de PHP.
    */
    public function auditar(string $accion, string $objeto, array $opciones = []): void
    {
        try {
            $q = $this->conexion()->prepare(
                "INSERT INTO insights_auditoria
                    (auditoria_usuarioid, auditoria_rolid, auditoria_accion, auditoria_objeto,
                     auditoria_desde, auditoria_hasta, auditoria_sedeid,
                     auditoria_filas, auditoria_ok, auditoria_ip, auditoria_fecha)
                 VALUES (:u, :rol, :a, :o, :d, :h, :s, :n, :ok, :ip, NOW())");

            /* INET6_ATON se hace en PHP y no en SQL para que una IP invalida
               —o ausente— no rompa la sentencia entera. */
            $ip = $_SERVER['REMOTE_ADDR'] ?? '';
            $ipBin = $ip !== '' ? @inet_pton($ip) : null;

            $q->execute([
                ':u'   => usuario_actual_id(),
                ':rol' => rol_actual(),
                ':a'   => substr($accion, 0, 24),
                ':o'   => substr($objeto, 0, 40),
                ':d'   => $opciones['desde']  ?? null,
                ':h'   => $opciones['hasta']  ?? null,
                ':s'   => $opciones['sede']   ?? null,
                ':n'   => $opciones['filas']  ?? null,
                ':ok'  => ($opciones['ok'] ?? true) ? 'S' : 'N',
                ':ip'  => $ipBin !== false ? $ipBin : null,
            ]);
        } catch (\Throwable $e) {
            error_log('Insights: no se pudo auditar «' . $accion . ' ' . $objeto . '»: ' . $e->getMessage());
        }
    }

    /*==============  Datos exportables  ==============*/
    /*
    | Devuelve titulo, cabeceras y filas de un reporte, en el mismo formato
    | para todos. Asi el exportador no sabe de que reporte se trata: recibe
    | una tabla y la escribe.
    |
    | LA EXPORTACION SALE DE LAS MISMAS CONSULTAS QUE LA PANTALLA. No hay una
    | version «para exportar» que pudiera divergir: si la pantalla dice 33,5 %
    | el archivo dice 33,5 %, porque es la misma llamada.
    |
    | Devuelve null si el reporte no es exportable. No todos lo son: un mapa
    | de calor o un grafico no se llevan a una tabla sin perder lo que los
    | hace utiles.
    */
    public function datosExportables(string $reporte, array $p): ?array
    {
        switch ($reporte) {
            /*
            | La cartera NO se filtra por periodo aunque el boton mande las
            | fechas: es un saldo vivo. Se ignoran a proposito, y la cabecera
            | del archivo sigue diciendo el periodo porque asi el lector sabe
            | CUANDO se saco la foto, que es la fecha que importa aqui.
            */
            /* Las columnas de cada módulo, solo si el rol lo tiene. */
            case 'cartera':
                $bk = insights_ve('basketball');
                $ar = insights_ve('arena');
                $filas = [];
                foreach ($this->carteraPorSede() as $s) {
                    $filas[] = array_merge([$s['nombre']],
                        $bk ? [$s['basketball'], $s['bkn']] : [],
                        $ar ? [$s['arena'], $s['arn']] : [],
                        [$s['total']]);
                }
                return [
                    'titulo'    => 'Cartera por sede',
                    'vista'     => 'cartera',
                    'cabeceras' => array_merge(['Sede'],
                        $bk ? ['Fútbol', 'Documentos FT'] : [],
                        $ar ? ['Arena', 'Documentos AR'] : [], ['Total']),
                    'tipos'     => array_merge(['texto'],
                        $bk ? ['dinero', 'entero'] : [],
                        $ar ? ['dinero', 'entero'] : [], ['dinero']),
                    'filas'     => $filas,
                ];

            case 'financiero':
                $mods = array_keys(insights_modulos());
                $filas = [];
                foreach ($this->ingresosPorSede($p) as $s) {
                    $fila = [$s['nombre']];
                    foreach ($mods as $m) { $fila[] = $s[$m]; }
                    $fila[] = $s['total'];
                    $filas[] = $fila;
                }
                return [
                    'titulo'    => 'Ingresos por sede',
                    'vista'     => 'financiero',
                    'cabeceras' => array_merge(['Sede'], array_values(insights_modulos()), ['Total']),
                    'tipos'     => array_merge(['texto'], array_fill(0, count($mods), 'dinero'), ['dinero']),
                    'filas'     => $filas,
                ];

            /* El Excel (.xlsx), el CSV y el PDF de este reporte tienen la forma
               del Excel de la escuela (views/inc/exportar-ingresosMes.php), que lee
               'informe'. 'filas' queda como lista plana de movimientos: es
               la que cuenta la auditoría. La sede llega en ?sede= y sólo vale
               si es una de las del usuario, como en la pantalla. El periodo
               es siempre un mes. */
            case 'ingresosMes':
                $pm = $this->mesIngresos(substr($p['desde'], 0, 7));
                $sedeId = (int) ($_GET['sede'] ?? 0);
                $sedeNombre = 'Todas las sedes';
                $ok = false;
                foreach ($this->sedesIngresos() as $s) {
                    if ((int) $s['id'] === $sedeId) { $sedeNombre = (string) $s['nombre']; $ok = true; }
                }
                if (!$ok) { $sedeId = 0; }
                $r  = $this->ingresosDelMes($pm, $sedeId);
                $MESES = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto',
                          'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
                $dec = static fn(float $v): string => number_format($v, 2, '.', '');
                $dia = static fn(string $f): string => $f !== '' ? date('d/m/Y', strtotime($f)) : '';
                $filas = [];
                foreach ($r['bloques'] as $b) {
                    $bloque = $b['titulo'] . ($b['lugar'] !== null ? ' · ' . $b['lugar'] : '');
                    foreach ($b['filas'] as $f) {
                        $filas[] = [$bloque, $f['tipo'] === 'abono' ? 'Abono' : 'Ingreso', $f['sede'], $f['ident'], $f['alumno'],
                                    $dia($f['fecha']), $dia($f['registro']), $f['periodo'],
                                    $f['rubro'] . ($f['campeonato'] !== '' ? ' · ' . $f['campeonato'] : ''),
                                    $f['forma'], $dec($f['valor'])];
                    }
                    foreach ($b['egresos'] as $e) {
                        $filas[] = [$bloque, 'Egreso', $e['sede'], '',
                                    $e['detalle'] . ($e['descripcion'] !== '' ? ' · ' . $e['descripcion'] : ''),
                                    $dia($e['fecha']), '', '', $e['concepto'], $e['forma'], $dec(-$e['valor'])];
                    }
                }
                return [
                    'informe'   => [
                        'r'            => $r,
                        'mes'          => $MESES[(int) substr($pm['desde'], 5, 2)] . ' ' . substr($pm['desde'], 0, 4),
                        'sedeId'       => $sedeId,
                        'sede'         => $sedeNombre,
                        'organizacion' => function_exists('ds_nombre_organizacion') ? ds_nombre_organizacion() : '',
                    ],
                    'titulo'    => 'Ingresos y egresos del mes ' . substr($pm['desde'], 5, 2) . '/' . substr($pm['desde'], 0, 4),
                    'vista'     => 'ingresosMes',
                    'cabeceras' => ['Bloque', 'Tipo', 'Sede', 'Identificación', 'Alumno / Detalle', 'Fecha', 'F. registro',
                                    'Periodo', 'Rubro / Concepto', 'Forma de pago', 'Importe'],
                    'tipos'     => ['texto', 'texto', 'texto', 'texto', 'texto', 'texto', 'texto',
                                    'texto', 'texto', 'texto', 'dinero'],
                    'filas'     => $filas,
                ];

            case 'conceptos':
                $filas = [];
                foreach ($this->ingresosPorConcepto($p) as $c) {
                    $filas[] = [$c['modulo'], $c['concepto'], $c['n'], $c['valor']];
                }
                return [
                    'titulo'    => 'Ingresos por concepto',
                    'vista'     => 'financiero',
                    'cabeceras' => ['Módulo', 'Concepto', 'Cobros', 'Importe'],
                    'tipos'     => ['texto', 'texto', 'entero', 'dinero'],
                    'filas'     => $filas,
                ];

            case 'becas':
                $filas = [];
                foreach ($this->beneficios($this->mesBecas(substr($p['desde'], 0, 4), substr($p['desde'], 5, 2))) as $b) {
                    $filas[] = [$b['tipo'], $b['activos'], $b['inactivos'], $b['pension'],
                                $b['paga'], $b['beneficio'],
                                $b['porcentaje'] === null ? '' : round($b['porcentaje'], 1),
                                $b['pagado'], $b['cuotas'],
                                $b['asistencia'] === null ? '' : round($b['asistencia'], 1)];
                }
                return [
                    'titulo'    => 'Becas y descuentos de ' . $p['desde'] . ' a ' . $p['hasta'] . ' (alumnos activos)',
                    'vista'     => 'becas',
                    'cabeceras' => ['Tipo', 'Activos', 'Inactivos con el beneficio', 'Pensión normal',
                                    'Se les cobra', 'Se deja de cobrar', 'Descuento %',
                                    'Pagado del mes', 'Cuotas', 'Asistencia %'],
                    'tipos'     => ['texto', 'entero', 'entero', 'dinero',
                                    'dinero', 'dinero', 'decimal',
                                    'dinero', 'entero', 'decimal'],
                    'filas'     => $filas,
                ];

            /* Los alumnos con Beca 100 % del mes, con foto y representante
               (2026-12-01). PDF y Excel con su propio escritor
               (views/inc/exportar-becados.php), que lee 'informe'; 'filas'
               es la lista plana (CSV y auditoría). Permiso: exportar en «becas». */
            case 'becados':
                $cod = (string) ($_GET['tipo'] ?? 'DBC');
                if (!in_array($cod, self::BECADOS_TIPOS, true)) { return null; }
                $pm  = $this->mesBecas(substr($p['desde'], 0, 4), substr($p['desde'], 5, 2));
                $lista = $this->becados($pm, $cod);
                $MESES = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto',
                          'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
                $mes   = $MESES[(int) substr($pm['desde'], 5, 2)] . ' ' . substr($pm['desde'], 0, 4);
                $tipo  = self::nombreBeneficio($cod, null);
                $dia   = static fn(?string $f): string => $f ? date('d/m/Y', strtotime($f)) : '';
                $filas = [];
                foreach ($lista as $i => $al) {
                    $filas[] = [$i + 1, $al['apellidos'], $al['nombres'], $al['cedula'], $dia($al['nacimiento']),
                                $al['edad'] ?? '', $al['sede'], $al['horario'], $dia($al['ingreso']), $dia($al['desde']),
                                $al['detalle'], $al['asistencia'] === null ? '' : round($al['asistencia'], 1),
                                $al['repre'], $al['parentesco'], $al['repreCedula'], $al['celular'], $al['correo']];
                }
                return [
                    'informe'   => [
                        'alumnos'      => $lista,
                        'mes'          => $mes,
                        'tipo'         => $tipo,
                        'organizacion' => function_exists('ds_nombre_organizacion') ? ds_nombre_organizacion() : '',
                    ],
                    'titulo'    => 'Alumnos con ' . $tipo . ' · ' . $mes,
                    'vista'     => 'becas',
                    'cabeceras' => ['N°', 'Apellidos', 'Nombres', 'Cédula', 'F. nacimiento', 'Edad', 'Sede', 'Horario',
                                    'Ingreso', 'Beca desde', 'Motivo', 'Asistencia del mes %',
                                    'Representante', 'Parentesco', 'Cédula representante', 'Celular', 'Correo'],
                    'tipos'     => ['entero', 'texto', 'texto', 'texto', 'texto', 'entero', 'texto', 'texto',
                                    'texto', 'texto', 'texto', 'decimal',
                                    'texto', 'texto', 'texto', 'texto', 'texto'],
                    'filas'     => $filas,
                ];

            case 'retencion':
                $filas = [];
                foreach ($this->retencionPorCohorte(12) as $c) {
                    $filas[] = [$c['cohorte'], $c['ingresaron'], $c['siguen'],
                                round((float) $c['retencion'], 1), $c['meses']];
                }
                return [
                    'titulo'    => 'Retención por mes de ingreso',
                    'vista'     => 'basketball',
                    'cabeceras' => ['Cohorte', 'Ingresaron', 'Siguen activos',
                                    'Retención %', 'Meses de exposición'],
                    'tipos'     => ['texto', 'entero', 'entero', 'decimal', 'entero'],
                    'filas'     => $filas,
                ];

            case 'instalaciones':
                $filas = [];
                foreach ($this->ocupacionPorInstalacion($p) as $i) {
                    $filas[] = [$i['nombre'], $i['clase'] === 'R' ? 'Residencia' : 'Cancha',
                                $i['sede'], (int) $i['reservas'], round((float) $i['horas'], 1),
                                (float) $i['ingreso'], round((float) $i['ocupacion'], 1),
                                $i['ingresoHora'] === null ? '' : (float) $i['ingresoHora']];
                }
                return [
                    'titulo'    => 'Ocupación por instalación',
                    'vista'     => 'arena',
                    'cabeceras' => ['Instalación', 'Tipo', 'Sede', 'Reservas', 'Horas',
                                    'Ingreso', 'Ocupación %', 'Ingreso por hora'],
                    'tipos'     => ['texto', 'texto', 'texto', 'entero', 'decimal',
                                    'dinero', 'decimal', 'dinero'],
                    'filas'     => $filas,
                ];

            case 'torneos':
                $filas = [];
                foreach ($this->torneos() as $t) {
                    $filas[] = [$t['nombre'], (int) $t['categorias'], (int) $t['equipos'],
                                (int) $t['jugadores'], (int) $t['partidos'], (int) $t['jugados'],
                                (float) $t['recaudado']];
                }
                return [
                    'titulo'    => 'Torneos',
                    'vista'     => 'league',
                    'cabeceras' => ['Torneo', 'Categorías', 'Equipos', 'Jugadores',
                                    'Partidos', 'Jugados', 'Recaudado'],
                    'tipos'     => ['texto', 'entero', 'entero', 'entero',
                                    'entero', 'entero', 'dinero'],
                    'filas'     => $filas,
                ];

            default:
                return null;
        }
    }

    /** Los reportes que se pueden exportar, para pintar los botones. */
    public function exportables(): array
    {
        return [
            'financiero'    => 'Ingresos por sede',
            'conceptos'     => 'Ingresos por concepto',
            'becas'         => 'Becas y descuentos',
            'ingresosMes'   => 'Ingresos del mes',
            'retencion'     => 'Retención por cohorte',
            'cartera'       => 'Cartera por sede',
            'instalaciones' => 'Ocupación por instalación',
            'torneos'       => 'Torneos',
        ];
    }
}
