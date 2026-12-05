<?php
	namespace app\controllers;
	use app\models\mainModel;

	/*
	| Convocatoria de un partido (Torneos › Equipos › Convocatoria).
	|
	| La convocatoria no se guarda: con los datos del partido y los jugadores
	| elegidos se dibuja la imagen (app/lib/convocatoria.php) con la plantilla
	| activa de Core › Convocatoria (convocatoria_plantilla, migración 107).
	| Lo único que se guarda son los rivales (torneo_rival) y la posición de
	| juego que se cambie en «Convocados» (actualizarPosicion).
	|
	| Todo lo que llega del formulario se valida AQUÍ, no sólo en el
	| navegador: la imagen se pide por GET y cualquiera con la URL puede
	| cambiar los parámetros.
	*/
	class convocatoriaController extends mainModel {

		/** Más que esto no cabe legible en un cartel, y protege al servidor. */
		public const MAX_JUGADORES = 40;

		/** El equipo con su torneo, o null si no existe o está eliminado. */
		public function equipo(int $equipoId): ?array
		{
			$f = $this->ejecutarConsulta(
				"SELECT e.equipo_id, e.equipo_torneoid, e.equipo_nombre, e.equipo_categoria, e.equipo_sedeid,
				        COALESCE(s.sede_nombre, 'Todas las sedes') AS sede_nombre,
				        t.torneo_nombre, t.torneo_lugar, t.torneo_ciudad
				   FROM torneo_equipo e
				   JOIN torneo_torneo t   ON t.torneo_id = e.equipo_torneoid
				   LEFT JOIN general_sede s ON s.sede_id = e.equipo_sedeid
				  WHERE e.equipo_id = :equipo AND e.equipo_estado IN ('A','I')",
				[':equipo' => $equipoId])->fetch(\PDO::FETCH_ASSOC);
			return $f ?: null;
		}

		/**
		 * Los jugadores del equipo, por apellido.
		 *
		 * «corto» es lo que sale en la imagen: primer nombre y primer apellido.
		 * Es un cartel de menores que se comparte por redes y WhatsApp; el
		 * nombre completo no aporta nada ahí (LOPDP, minimización), igual que
		 * la tarjeta de cumpleaños «para redes». Sin cédula ni foto.
		 */
		public function jugadores(int $equipoId): array
		{
			$filas = $this->ejecutarConsulta(
				"SELECT x.id, x.corto, x.completo, COALESCE(x.posicion_cod, '') AS posicion_cod,
				        x.ficha_libre, COALESCE(P.catalogo_descripcion, '') AS posicion
				   FROM (SELECT j.jugador_alumnoid AS id,
				                TRIM(CONCAT_WS(' ', a.alumno_primernombre, a.alumno_apellidopaterno)) AS corto,
				                TRIM(CONCAT_WS(' ', a.alumno_primernombre, a.alumno_segundonombre,
				                                    a.alumno_apellidopaterno, a.alumno_apellidomaterno)) AS completo,
				                /* La posición: la asignada en ESTE equipo y, si no la tiene, la de
				                   su ficha. «No definido» (3ND) o vacío cuentan como sin posición,
				                   y entonces no sale nada en la imagen. */
				                COALESCE(NULLIF(NULLIF(MAX(j.jugador_posicioncod), ''), '3ND'),
				                         NULLIF(NULLIF(a.alumno_posicionid, ''), '3ND')) AS posicion_cod,
				                /* 1 = la ficha no tiene posición: al elegir una aquí se guarda también allí. */
				                (COALESCE(a.alumno_posicionid, '') IN ('', '3ND')) AS ficha_libre,
				                a.alumno_apellidopaterno AS ap, a.alumno_apellidomaterno AS am, a.alumno_primernombre AS pn
				           FROM torneo_jugador j
				           JOIN sujeto_alumno a ON a.alumno_id = j.jugador_alumnoid
				          WHERE j.jugador_equipoid = :equipo
				          /* torneo_jugador no tiene clave: un alumno repetido saldría dos veces. */
				          GROUP BY j.jugador_alumnoid, a.alumno_primernombre, a.alumno_segundonombre,
				                   a.alumno_apellidopaterno, a.alumno_apellidomaterno, a.alumno_posicionid) x
				   /* catalogo_valor es la clave del catálogo: a lo sumo una fila. */
				   LEFT JOIN general_tabla_catalogo P ON P.catalogo_valor = x.posicion_cod
				  ORDER BY x.ap, x.am, x.pn",
				[':equipo' => $equipoId])->fetchAll(\PDO::FETCH_ASSOC);

			$dec = static fn($v) => html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
			foreach ($filas as &$f) {
				$f['corto'] = mb_convert_case(mb_strtolower($dec($f['corto']), 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
				$f['completo'] = $dec($f['completo']);
				$f['posicion'] = $dec($f['posicion']);
				$f['ficha_libre'] = (bool)$f['ficha_libre'];
			}
			return $filas;
		}

		/**
		 * Las posiciones que se pueden elegir: [código => descripción], sin
		 * «No definido». La misma lista que al asignar jugadores (jugadorNew).
		 */
		public function posiciones(): array
		{
			static $cache = null;
			if ($cache === null) {
				$dec = static fn($v) => html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
				$cache = array_map($dec, (new jugadorController())->catalogoPosicionesEquipo());
			}
			return $cache;
		}

		/**
		 * Cambia la posición de un jugador desde «Convocados» (se guarda al
		 * elegirla, sin botón). Se guarda en su fila de ESTE equipo
		 * (torneo_jugador), que es la que usa la imagen; y en la ficha del
		 * alumno sólo si allí no tiene posición («No definido»): una posición
		 * que ya tiene la ficha no se pisa desde aquí.
		 *
		 * «Sin posición» deja la fila del equipo vacía, como la guarda
		 * jugadorNew; la ficha no se toca.
		 */
		public function actualizarPosicion(): string
		{
			$equipoId = (int)($_POST['equipo_id'] ?? 0);
			$alumnoId = (int)($_POST['alumno_id'] ?? 0);
			$codigo   = trim((string)($_POST['posicion'] ?? ''));
			if ($codigo === '3ND') { $codigo = ''; }

			if ($equipoId <= 0 || $alumnoId <= 0 || $this->equipo($equipoId) === null) {
				return $this->respuesta(false, ['texto' => 'El equipo no existe.'], 400);
			}
			$posiciones = $this->posiciones();
			if ($codigo !== '' && !isset($posiciones[$codigo])) {
				return $this->respuesta(false, ['texto' => 'La posición no es válida.'], 400);
			}
			$enEquipo = (int)$this->ejecutarConsulta(
				"SELECT COUNT(*) FROM torneo_jugador WHERE jugador_equipoid = :e AND jugador_alumnoid = :a",
				[':e' => $equipoId, ':a' => $alumnoId])->fetchColumn();
			if ($enEquipo === 0) {
				return $this->respuesta(false, ['texto' => 'El jugador no es de este equipo.'], 404);
			}

			try {
				$this->ejecutarConsulta(
					"UPDATE torneo_jugador SET jugador_posicioncod = :c WHERE jugador_equipoid = :e AND jugador_alumnoid = :a",
					[':c' => $codigo, ':e' => $equipoId, ':a' => $alumnoId]);
			} catch (\Throwable $e) {
				return $this->respuesta(false, ['texto' => 'No se pudo guardar la posición.'], 500);
			}
			/* La misma regla que al asignar jugadores (jugadorNew). */
			$ficha = $codigo !== '' && (new jugadorController())->posicionAFichaSiVacia($alumnoId, $codigo);
			return $this->respuesta(true, ['ficha' => $ficha, 'posicion' => $codigo === '' ? '' : $posiciones[$codigo]]);
		}

		/**
		 * La plantilla activa, o una concreta (sólo para la vista previa de
		 * Core, que ajusta plantillas que todavía no están activas).
		 */
		public function plantilla(int $id = 0): ?array
		{
			$f = $this->ejecutarConsulta(
				$id > 0
					? "SELECT * FROM convocatoria_plantilla WHERE plantilla_id = :id"
					: "SELECT * FROM convocatoria_plantilla WHERE plantilla_estado = 'A' LIMIT 1",
				$id > 0 ? [':id' => $id] : [])->fetch(\PDO::FETCH_ASSOC);
			return $f ?: null;
		}

		/** Un texto de una línea: sin saltos ni caracteres de control, recortado. */
		public static function textoLimpio($v, int $max): string
		{
			$v = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$v) ?? '';
			$v = trim(preg_replace('/\s+/u', ' ', $v) ?? '');
			return mb_substr($v, 0, $max, 'UTF-8');
		}

		/**
		 * Lee y valida los datos del partido de $q (el GET de la imagen).
		 * Devuelve ['error' => motivo] o los datos listos para dibujar.
		 *
		 * Los jugadores se cruzan con la nómina del equipo: un id que no es
		 * del equipo se descarta, así la URL no sirve para sacar el nombre de
		 * cualquier alumno del sistema.
		 */
		public function datosDelPartido(array $equipo, array $q): array
		{
			$rival = self::textoLimpio($q['rival'] ?? '', 60);
			$lugar = self::textoLimpio($q['lugar'] ?? '', 100);
			$torneo = self::textoLimpio($q['torneo'] ?? '', 80);
			$fecha = (string)($q['fecha'] ?? '');
			$hora  = (string)($q['hora'] ?? '');

			if ($rival === '') { return ['error' => 'Falta el equipo contrario.']; }
			if ($lugar === '') { return ['error' => 'Falta el lugar del partido.']; }
			$f = \DateTime::createFromFormat('!Y-m-d', $fecha);
			if (!$f || $f->format('Y-m-d') !== $fecha) { return ['error' => 'La fecha del partido no es válida.']; }
			if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora)) { return ['error' => 'La hora del partido no es válida.']; }

			$dec = static fn($v) => html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
			if ($torneo === '') { $torneo = $dec($equipo['torneo_nombre']); }

			$pedidos = array_map('intval', (array)($q['j'] ?? []));
			$pedidos = array_values(array_unique(array_filter($pedidos, static fn($i) => $i > 0)));
			if ($pedidos === []) { return ['error' => 'Elija al menos un jugador.']; }
			if (count($pedidos) > self::MAX_JUGADORES) {
				return ['error' => 'Una convocatoria admite hasta ' . self::MAX_JUGADORES . ' jugadores.'];
			}

			/* Posiciones: «mostrar_pos=0» las quita todas de la imagen. pos[id]
			   trae la elegida en pantalla (quien no puede editar Torneos la
			   cambia sólo para la imagen); un código fuera del catálogo se
			   ignora y vale la guardada. Sin pos[id], la guardada. */
			$mostrarPos = (string)($q['mostrar_pos'] ?? '1') !== '0';
			$pos = is_array($q['pos'] ?? null) ? $q['pos'] : [];
			$catalogo = $this->posiciones();

			/* En el orden de la nómina (por apellido), sólo los del equipo. */
			$elegidos = array_flip($pedidos);
			$nombres = [];
			foreach ($this->jugadores((int)$equipo['equipo_id']) as $j) {
				if (!isset($elegidos[(int)$j['id']])) { continue; }
				$texto = $j['posicion'];
				if (isset($pos[$j['id']]) && is_string($pos[$j['id']])) {
					$c = $pos[$j['id']];
					if ($c === '' || $c === '3ND') { $texto = ''; }
					elseif (isset($catalogo[$c])) { $texto = $catalogo[$c]; }
				}
				$nombres[] = ['nombre' => $j['corto'], 'posicion' => $mostrarPos ? $texto : ''];
			}
			if ($nombres === []) { return ['error' => 'Ninguno de los jugadores elegidos es de este equipo.']; }

			return [
				'torneo' => $torneo, 'rival' => $rival, 'lugar' => $lugar,
				'fecha' => $fecha, 'hora' => $hora,
				'equipo' => $dec($equipo['equipo_nombre']),
				'categoria' => $dec($equipo['equipo_categoria']),
				'jugadores' => $nombres,
			];
		}

		/*==============================================================
		| Rivales (torneo_rival, migración 108)
		|==============================================================
		| La lista del campo «Equipo contrario». Se llena sola: un rival
		| nuevo se guarda al GENERAR la convocatoria (no al teclear, que
		| guardaría nombres a medio escribir). La clave única con
		| intercalación sin tildes ni mayúsculas evita «Club Norte» y
		| «club norte» por separado.
		*/

		/** Los rivales en la lista: primero los de este torneo, luego los usados hace poco. */
		public function rivales(int $torneoId): array
		{
			try {
				return $this->ejecutarConsulta(
					"SELECT rival_id AS id, rival_nombre AS nombre, rival_usos AS usos,
					        (rival_ultimo_torneoid = :torneo) AS deEsteTorneo
					   FROM torneo_rival
					  WHERE rival_estado = 'A'
					  ORDER BY deEsteTorneo DESC, rival_ultimo DESC, rival_nombre
					  LIMIT 500",
					[':torneo' => $torneoId])->fetchAll(\PDO::FETCH_ASSOC);
			} catch (\Throwable $e) {
				/* Sin la migración 108 el campo sigue funcionando como texto libre. */
				return [];
			}
		}

		/** Respuesta JSON del endpoint de rivales. */
		private function respuesta(bool $ok, array $datos = [], int $codigo = 200): string
		{
			if (!$ok && !headers_sent()) { http_response_code($codigo); }
			return json_encode(['ok' => $ok] + $datos, JSON_UNESCAPED_UNICODE);
		}

		/**
		 * Guarda un rival o, si ya está (sin distinguir mayúsculas ni tildes),
		 * le suma un uso y lo reactiva. Lo llama la pantalla al generar.
		 */
		public function registrarRival(): string
		{
			$nombre = self::textoLimpio($_POST['rival'] ?? '', 60);
			$torneo = (int)($_POST['torneo_id'] ?? 0);
			if (mb_strlen($nombre, 'UTF-8') < 2) {
				return $this->respuesta(false, ['texto' => 'El nombre del rival es muy corto.'], 400);
			}
			if ($torneo <= 0 || $this->ejecutarConsulta("SELECT 1 FROM torneo_torneo WHERE torneo_id = :t",
					[':t' => $torneo])->rowCount() !== 1) {
				return $this->respuesta(false, ['texto' => 'El torneo no existe.'], 400);
			}
			try {
				$this->ejecutarConsulta(
					"INSERT INTO torneo_rival (rival_nombre, rival_usos, rival_ultimo_torneoid, rival_ultimo, rival_estado, rival_usuarioid)
					 VALUES (:n, 1, :t, NOW(), 'A', :u)
					 ON DUPLICATE KEY UPDATE rival_usos = rival_usos + 1, rival_ultimo_torneoid = VALUES(rival_ultimo_torneoid),
					                         rival_ultimo = NOW(), rival_estado = 'A'",
					[':n' => $nombre, ':t' => $torneo, ':u' => usuario_actual_id() ?: null]);
				$f = $this->ejecutarConsulta("SELECT rival_id AS id, rival_nombre AS nombre FROM torneo_rival WHERE rival_nombre = :n",
					[':n' => $nombre])->fetch(\PDO::FETCH_ASSOC);
			} catch (\Throwable $e) {
				return $this->respuesta(false, ['texto' => 'No se pudo guardar el rival. ¿Se aplicó la migración 108?'], 500);
			}
			return $this->respuesta(true, ['rival' => ['id' => (int)$f['id'], 'nombre' => $f['nombre']]]);
		}

		/** Quita un rival de la lista (un nombre mal escrito). No borra: lo marca 'I'. */
		public function eliminarRival(): string
		{
			$id = (int)($_POST['rival_id'] ?? 0);
			if ($id <= 0) {
				return $this->respuesta(false, ['texto' => 'No se indicó el rival.'], 400);
			}
			$n = $this->ejecutarConsulta("UPDATE torneo_rival SET rival_estado = 'I' WHERE rival_id = :id AND rival_estado = 'A'",
				[':id' => $id])->rowCount();
			return $n === 1
				? $this->respuesta(true)
				: $this->respuesta(false, ['texto' => 'El rival ya no está en la lista.'], 404);
		}

		/** Datos inventados para la vista previa de Core: ningún alumno real. */
		public static function datosDeMuestra(): array
		{
			$n = ['Mateo Andrade', 'Santiago Benítez', 'Thiago Cevallos', 'Emiliano Díaz', 'Sebastián Espinoza',
			      'Joaquín Flores', 'Martín Guerrero', 'Nicolás Herrera', 'Gael Intriago', 'Dylan Jaramillo',
			      'Lucas Loor', 'Matías Morales', 'Benjamín Nieto', 'Samuel Ortiz', 'Daniel Paredes',
			      'Alejandro Quiroz', 'Julián Romero', 'Leonardo Salazar'];
			return [
				'torneo' => 'Copa Ejemplo 2027', 'rival' => 'Club Rival',
				'lugar' => 'Estadio Municipal, cancha 2',
				'fecha' => date('Y-m-d', strtotime('next saturday')), 'hora' => '09:30',
				'equipo' => 'Sendero de Campeones', 'categoria' => '2015',
				/* Con posición y, cada cuarto, sin ella: así se ven los dos casos. */
				'jugadores' => array_map(static fn($nom, $i) => ['nombre' => $nom,
					'posicion' => $i % 4 === 3 ? '' : ['Portero', 'Defensa', 'Centrocampista', 'Delantero'][$i % 4]], $n, array_keys($n)),
			];
		}
	}
