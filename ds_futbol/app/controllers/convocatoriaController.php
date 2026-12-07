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
				        COALESCE(s.sede_nombre, 'Todas las sedes') AS sede_nombre, s.sede_nombre AS sede_propia,
				        t.torneo_nombre, t.torneo_lugar, t.torneo_ciudad,
				        COALESCE(emp.empleado_nombre, '') AS profesor
				   FROM torneo_equipo e
				   JOIN torneo_torneo t   ON t.torneo_id = e.equipo_torneoid
				   LEFT JOIN general_sede s ON s.sede_id = e.equipo_sedeid
				   LEFT JOIN sujeto_empleado emp ON emp.empleado_id = e.equipo_profesorid
				  WHERE e.equipo_id = :equipo AND e.equipo_estado IN ('A','I')",
				[':equipo' => $equipoId])->fetch(\PDO::FETCH_ASSOC);
			if (!$f) { return null; }
			$dec = static fn($v) => html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
			/* El profesor como se lee en un cartel: «Edwin Calderón», no «EDWIN CALDERON». */
			$f['profesor'] = mb_convert_case(mb_strtolower(trim($dec($f['profesor'])), 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
			return $f;
		}

		/** Lo de Core › Organización que usa el cartel: nombre y logo (de la sede o de la organización). */
		private static function marca(int $sedeId): array
		{
			if (!function_exists('ds_logo_ruta')) { require_once DS_HUB_PATH . 'ds_core/inc/organizacion.php'; }
			$ruta = ds_logo_ruta($sedeId);
			return [
				'escuela' => html_entity_decode((string)(ds_organizacion()['escuela_nombre'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
				'logo'    => $ruta !== '' && is_file($ruta) ? $ruta : null,
			];
		}

		/** Las indicaciones limpias (una por línea), la misma regla que el dibujo. */
		public static function indicacionesLimpias(string $texto): string
		{
			require_once __DIR__ . '/../lib/convocatoria.php';
			return implode("\n", convocatoria_lineas_indicaciones($texto));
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

			/* Profesor e indicaciones: si llegan, los de la pantalla (se pueden
			   cambiar al generar); si no, los del equipo y los de la plantilla
			   (null aquí = el dibujo usa los de la plantilla). */
			$profesor = array_key_exists('profesor', $q) ? self::textoLimpio($q['profesor'], 80) : (string) $equipo['profesor'];
			$indicaciones = array_key_exists('indicaciones', $q) && is_string($q['indicaciones'])
				? self::indicacionesLimpias(mb_substr($q['indicaciones'], 0, 2000, 'UTF-8')) : null;
			$marca = self::marca((int) $equipo['equipo_sedeid']);

			return [
				'torneo' => $torneo, 'rival' => $rival, 'lugar' => $lugar,
				'fecha' => $fecha, 'hora' => $hora,
				'equipo' => $dec($equipo['equipo_nombre']),
				'categoria' => $dec($equipo['equipo_categoria']),
				'escuela' => $marca['escuela'],
				'sede' => $dec((string)($equipo['sede_propia'] ?? '')),
				'profesor' => $profesor,
				'indicaciones' => $indicaciones,
				/* El escudo propio del torneo (Torneos › Editar) o, si no tiene, el de la escuela. */
				'escudo_local' => $this->escudoDeTorneo((int) $equipo['equipo_torneoid']) ?? $marca['logo'],
				'escudo_rival' => $this->escudoDeRival($rival),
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
			$sql = "SELECT rival_id AS id, rival_nombre AS nombre, rival_usos AS usos, %s AS escudo,
			               (rival_ultimo_torneoid = :torneo) AS deEsteTorneo
			          FROM torneo_rival
			         WHERE rival_estado = 'A'
			         ORDER BY deEsteTorneo DESC, rival_ultimo DESC, rival_nombre
			         LIMIT 500";
			try {
				$filas = $this->ejecutarConsulta(sprintf($sql, 'rival_escudo'), [':torneo' => $torneoId])->fetchAll(\PDO::FETCH_ASSOC);
			} catch (\Throwable $e) {
				try {
					/* Sin la migración 109: la lista, sin escudos. */
					$filas = $this->ejecutarConsulta(sprintf($sql, "''"), [':torneo' => $torneoId])->fetchAll(\PDO::FETCH_ASSOC);
				} catch (\Throwable $e2) {
					/* Sin la migración 108 el campo sigue funcionando como texto libre. */
					return [];
				}
			}
			foreach ($filas as &$f) { $f['escudo'] = self::urlEscudo((string) $f['escudo']); }
			return $filas;
		}

		/*--------------------------------------------------------------
		| Escudo del rival (migración 109). Se sube desde la pantalla de
		| la convocatoria y queda con el rival para la próxima vez. PNG, JPG o
		| WEBP: lo valida y recodifica lib/convocatoria.php; si no tiene el
		| fondo transparente se encuadra en un cuadrado de 480 px (con lo que
		| se ajustó en el editor del navegador: zoom, posición y fondo) y se
		| guarda «…_c.jpg»; en el cartel va dentro de un círculo
		| (convocatoria_leer_escudo). El de un torneo sí exige PNG transparente.
		*/

		/** URL pública de un escudo guardado, o '' si no hay archivo. El «?v=» (fecha y tamaño) cambia con el archivo: el navegador no muestra uno viejo. */
		public static function urlEscudo(string $archivo): string
		{
			require_once __DIR__ . '/../lib/convocatoria.php';
			$ruta = convocatoria_ruta_escudo($archivo);
			return $ruta !== null ? APP_URL . 'app/views/imagenes/convocatorias/escudos/' . $archivo . '?v=' . filemtime($ruta) . '-' . filesize($ruta) : '';
		}

		/** La ruta del escudo propio del torneo, o null (entonces va el de la escuela). */
		public function escudoDeTorneo(int $torneoId): ?string
		{
			try {
				$archivo = (string) $this->ejecutarConsulta(
					"SELECT torneo_escudo FROM torneo_torneo WHERE torneo_id = :t", [':t' => $torneoId])->fetchColumn();
			} catch (\Throwable $e) {
				return null;   /* sin la 109 */
			}
			require_once __DIR__ . '/../lib/convocatoria.php';
			return convocatoria_ruta_escudo($archivo);
		}

		/** La ruta del escudo de un rival por su nombre (sin mayúsculas ni tildes, como la clave única), o null. */
		public function escudoDeRival(string $nombre): ?string
		{
			if ($nombre === '') { return null; }
			try {
				$archivo = (string) $this->ejecutarConsulta(
					"SELECT rival_escudo FROM torneo_rival WHERE rival_nombre = :n LIMIT 1", [':n' => $nombre])->fetchColumn();
			} catch (\Throwable $e) {
				return null;   /* sin la 109 */
			}
			require_once __DIR__ . '/../lib/convocatoria.php';
			return convocatoria_ruta_escudo($archivo);
		}

		/**
		 * Sube el escudo de un rival (op «subir_escudo_rival», permiso de
		 * crear en Torneos). Si el rival no está en la lista todavía, se
		 * agrega (sin sumarle un uso: eso pasa al generar).
		 */
		public function subirEscudoRival(): string
		{
			/* Desde Torneos › Equipos rivales llega el id de un rival que ya
			   está; desde la convocatoria, el nombre escrito y el torneo. */
			$rivalId = (int)($_POST['rival_id'] ?? 0);
			$nombre = self::textoLimpio($_POST['rival'] ?? '', 60);
			$torneo = (int)($_POST['torneo_id'] ?? 0);
			if ($rivalId > 0) {
				if ($this->ejecutarConsulta("SELECT 1 FROM torneo_rival WHERE rival_id = :id", [':id' => $rivalId])->rowCount() !== 1) {
					return $this->respuesta(false, ['texto' => 'El rival no existe.'], 404);
				}
			} else {
				if (mb_strlen($nombre, 'UTF-8') < 2) {
					return $this->respuesta(false, ['texto' => 'Escriba primero el nombre del rival.'], 400);
				}
				if ($torneo <= 0 || $this->ejecutarConsulta("SELECT 1 FROM torneo_torneo WHERE torneo_id = :t", [':t' => $torneo])->rowCount() !== 1) {
					return $this->respuesta(false, ['texto' => 'El torneo no existe.'], 400);
				}
			}
			/* Se valida la imagen ANTES de tocar la base: una rechazada no crea el rival. */
			require_once __DIR__ . '/../lib/convocatoria.php';
			/* El encuadre del editor (zoom, posición y fondo): se acota en el servidor. */
			$encuadre = convocatoria_encuadre_recibido($_POST);
			if ($encuadre === false) {
				return $this->respuesta(false, ['texto' => 'El ajuste del escudo no es válido. Vuelva a ajustarlo.'], 400);
			}
			$leido = convocatoria_leer_escudo(is_array($_FILES['escudo'] ?? null) ? $_FILES['escudo'] : [], false, $encuadre);
			if (isset($leido['error'])) {
				return $this->respuesta(false, ['texto' => $leido['error']], 400);
			}

			try {
				if ($rivalId > 0) {
					$r = $this->ejecutarConsulta("SELECT rival_id, rival_nombre, rival_escudo FROM torneo_rival WHERE rival_id = :id",
						[':id' => $rivalId])->fetch(\PDO::FETCH_ASSOC);
				} else {
					/* El rival: el que ya está (sin distinguir mayúsculas ni tildes) o uno nuevo. */
					$this->ejecutarConsulta(
						"INSERT INTO torneo_rival (rival_nombre, rival_usos, rival_ultimo_torneoid, rival_ultimo, rival_estado, rival_usuarioid)
						 VALUES (:n, 0, :t, NOW(), 'A', :u)
						 ON DUPLICATE KEY UPDATE rival_estado = 'A'",
						[':n' => $nombre, ':t' => $torneo, ':u' => usuario_actual_id() ?: null]);
					$r = $this->ejecutarConsulta("SELECT rival_id, rival_nombre, rival_escudo FROM torneo_rival WHERE rival_nombre = :n",
						[':n' => $nombre])->fetch(\PDO::FETCH_ASSOC);
				}
			} catch (\Throwable $e) {
				imagedestroy($leido['img']);
				return $this->respuesta(false, ['texto' => 'No se pudo guardar el escudo. ¿Se aplicó la migración 109?'], 500);
			}

			$guardado = convocatoria_escribir_escudo($leido['img'], 'rival', (int) $r['rival_id'], $leido['circulo']);
			if (isset($guardado['error'])) {
				return $this->respuesta(false, ['texto' => $guardado['error']], 500);
			}
			$this->ejecutarConsulta("UPDATE torneo_rival SET rival_escudo = :a WHERE rival_id = :id",
				[':a' => $guardado['archivo'], ':id' => (int) $r['rival_id']]);
			/* El anterior ya no sirve. */
			if ((string) $r['rival_escudo'] !== $guardado['archivo']) { convocatoria_borrar_escudo((string) $r['rival_escudo']); }

			return $this->respuesta(true, ['rival' => ['id' => (int) $r['rival_id'], 'nombre' => $r['rival_nombre'],
				'escudo' => self::urlEscudo($guardado['archivo'])]]);
		}

		/*--------------------------------------------------------------
		| Torneos › Equipos rivales: la misma lista que se elige en
		| «Equipo contrario» de la convocatoria (torneo_rival, 108). Se
		| agregan, se renombran, se les cambia el escudo y se quitan.
		*/

		/** ¿Está la tabla de rivales (migración 108)? */
		public function hayRivales(): bool
		{
			try {
				$this->ejecutarConsulta("SELECT 1 FROM torneo_rival LIMIT 1");
				return true;
			} catch (\Throwable $e) {
				return false;
			}
		}

		/** Un rival como lo usa la pantalla. */
		private function rivalParaPantalla(int $id): ?array
		{
			try {
				$f = $this->ejecutarConsulta("SELECT rival_id, rival_nombre, rival_usos, rival_escudo FROM torneo_rival WHERE rival_id = :id",
					[':id' => $id])->fetch(\PDO::FETCH_ASSOC);
			} catch (\Throwable $e) {
				$f = $this->ejecutarConsulta("SELECT rival_id, rival_nombre, rival_usos, '' AS rival_escudo FROM torneo_rival WHERE rival_id = :id",
					[':id' => $id])->fetch(\PDO::FETCH_ASSOC);
			}
			return $f ? ['id' => (int) $f['rival_id'], 'nombre' => $f['rival_nombre'], 'usos' => (int) $f['rival_usos'],
				'escudo' => self::urlEscudo((string) $f['rival_escudo'])] : null;
		}

		/**
		 * Agrega un rival a la lista (op «crear_rival», permiso de crear en
		 * Torneos). Si estaba quitado, vuelve; si ya está, se avisa. Sin
		 * usos: se suman al generar convocatorias.
		 */
		public function crearRival(): string
		{
			$nombre = self::textoLimpio($_POST['nombre'] ?? '', 60);
			if (mb_strlen($nombre, 'UTF-8') < 2) {
				return $this->respuesta(false, ['texto' => 'Escriba el nombre del equipo (2 letras como mínimo).'], 400);
			}
			try {
				$f = $this->ejecutarConsulta("SELECT rival_id, rival_nombre, rival_estado FROM torneo_rival WHERE rival_nombre = :n",
					[':n' => $nombre])->fetch(\PDO::FETCH_ASSOC);
				if ($f && $f['rival_estado'] === 'A') {
					return $this->respuesta(false, ['texto' => '«' . $f['rival_nombre'] . '» ya está en la lista.', 'id' => (int) $f['rival_id']], 409);
				}
				if ($f) {
					$this->ejecutarConsulta("UPDATE torneo_rival SET rival_estado = 'A', rival_ultimo = NOW() WHERE rival_id = :id",
						[':id' => (int) $f['rival_id']]);
					$id = (int) $f['rival_id'];
				} else {
					$this->ejecutarConsulta(
						"INSERT INTO torneo_rival (rival_nombre, rival_usos, rival_ultimo_torneoid, rival_ultimo, rival_estado, rival_usuarioid)
						 VALUES (:n, 0, NULL, NOW(), 'A', :u)",
						[':n' => $nombre, ':u' => usuario_actual_id() ?: null]);
					$id = (int) $this->ejecutarConsulta("SELECT rival_id FROM torneo_rival WHERE rival_nombre = :n", [':n' => $nombre])->fetchColumn();
				}
			} catch (\Throwable $e) {
				return $this->respuesta(false, ['texto' => 'No se pudo guardar el rival. ¿Se aplicó la migración 108?'], 500);
			}
			return $this->respuesta(true, ['rival' => $this->rivalParaPantalla($id), 'volvio' => (bool) $f]);
		}

		/**
		 * Cambia el nombre de un rival (op «actualizar_rival», permiso de
		 * editar en Torneos). El nombre es único sin distinguir mayúsculas
		 * ni tildes: si ya hay otro igual, se avisa en vez de duplicarlo.
		 */
		public function actualizarRival(): string
		{
			$id = (int)($_POST['rival_id'] ?? 0);
			$nombre = self::textoLimpio($_POST['nombre'] ?? '', 60);
			if (mb_strlen($nombre, 'UTF-8') < 2) {
				return $this->respuesta(false, ['texto' => 'Escriba el nombre del equipo (2 letras como mínimo).'], 400);
			}
			if ($id <= 0 || $this->ejecutarConsulta("SELECT 1 FROM torneo_rival WHERE rival_id = :id AND rival_estado = 'A'",
					[':id' => $id])->rowCount() !== 1) {
				return $this->respuesta(false, ['texto' => 'El rival ya no está en la lista.'], 404);
			}
			$otro = $this->ejecutarConsulta("SELECT rival_nombre, rival_estado FROM torneo_rival WHERE rival_nombre = :n AND rival_id <> :id",
				[':n' => $nombre, ':id' => $id])->fetch(\PDO::FETCH_ASSOC);
			if ($otro) {
				return $this->respuesta(false, ['texto' => 'Ya hay un equipo llamado «' . $otro['rival_nombre'] . '»'
					. ($otro['rival_estado'] === 'A' ? '.' : ' (quitado de la lista: agréguelo de nuevo para recuperarlo).')], 409);
			}
			$this->ejecutarConsulta("UPDATE torneo_rival SET rival_nombre = :n WHERE rival_id = :id", [':n' => $nombre, ':id' => $id]);
			return $this->respuesta(true, ['rival' => $this->rivalParaPantalla($id)]);
		}

		/** Quita el escudo de un rival (op «quitar_escudo_rival», permiso de eliminar en Torneos). */
		public function quitarEscudoRival(): string
		{
			$id = (int)($_POST['rival_id'] ?? 0);
			$r = $id > 0 ? $this->ejecutarConsulta("SELECT rival_escudo FROM torneo_rival WHERE rival_id = :id", [':id' => $id])->fetch(\PDO::FETCH_ASSOC) : false;
			if (!$r) {
				return $this->respuesta(false, ['texto' => 'El rival no existe.'], 404);
			}
			$this->ejecutarConsulta("UPDATE torneo_rival SET rival_escudo = '' WHERE rival_id = :id", [':id' => $id]);
			require_once __DIR__ . '/../lib/convocatoria.php';
			convocatoria_borrar_escudo((string) $r['rival_escudo']);
			return $this->respuesta(true);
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
			$marca = self::marca(0);
			return [
				'torneo' => 'Copa Ejemplo 2027', 'rival' => 'Club Rival Fútbol Club',
				'lugar' => 'Estadio Municipal, cancha 2',
				'fecha' => date('Y-m-d', strtotime('next saturday')), 'hora' => '09:30',
				'equipo' => $marca['escuela'] !== '' ? $marca['escuela'] : 'Sendero de Campeones', 'categoria' => '2015',
				'escuela' => $marca['escuela'], 'sede' => 'Sede principal',
				/* Un profesor inventado; las indicaciones, las de la plantilla. */
				'profesor' => 'Profesor de Ejemplo', 'indicaciones' => null,
				'escudo_local' => $marca['logo'], 'escudo_rival' => null,
				/* Con posición y, cada cuarto, sin ella: así se ven los dos casos. */
				'jugadores' => array_map(static fn($nom, $i) => ['nombre' => $nom,
					'posicion' => $i % 4 === 3 ? '' : ['Portero', 'Defensa', 'Centrocampista', 'Delantero'][$i % 4]], $n, array_keys($n)),
			];
		}
	}
