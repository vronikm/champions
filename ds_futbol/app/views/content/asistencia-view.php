<?php
	/*
	| Fútbol › Asistencia › Registrar asistencia (rediseño 2026-11-28)
	|
	| Una ficha por CLASE: lo que el profesor dicta a una hora, con los
	| alumnos de todos los horarios que entrenan con él a esa hora en una
	| sola lista, y sólo sus días (asistenciaController::clasesParaAsistencia).
	| Antes era una fila por horario, con todos sus días aunque el profesor
	| dictara sólo algunos.
	|
	| Primero las clases de HOY (en curso, pendientes, tomadas) y después
	| las de otros días. Fichas en el celular y en el escritorio: sin la
	| tabla, que en el teléfono obligaba a buscar el botón al fondo.
	|
	| Sin conexión (PWA): igual que antes; las tomas que se descargan son
	| las URL de las clases (asistenciaAlumno/{profesor}/{franja}/).
	*/
	use app\controllers\asistenciaController;
	$insHorario = new asistenciaController();

	$_SESSION['menupadre']="Asistencia";
	$_SESSION['menuhijo']="asistencia";

	$profesorid = (int)($_SESSION['usuario_id'] ?? 0);
	$clases  = $insHorario->clasesParaAsistencia($profesorid);
	$resumen = $insHorario->resumenToma;
	$verProfesor = in_array((int)($_SESSION['rol'] ?? 0), [1, 2], true);   /* administración ve las de todos */

	$hoyClases  = array_values(array_filter($clases, static fn($c) => $c['hoy_clase'] || $c['marcados'] > 0));
	$otrasClases = array_values(array_filter($clases, static fn($c) => !($c['hoy_clase'] || $c['marcados'] > 0)));

	$h = static fn($v) => htmlspecialchars(html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');
	$DIAS = [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'];
	$LETRAS = [1 => ['L', 'Lunes'], 2 => ['M', 'Martes'], 3 => ['X', 'Miércoles'], 4 => ['J', 'Jueves'], 5 => ['V', 'Viernes'], 6 => ['S', 'Sábado'], 7 => ['D', 'Domingo']];
	$hoyIso = (int)date('N');
	$hoyTexto = $DIAS[$hoyIso] . ' ' . date('d/m/Y');

	$chips = static function (array $dias) use ($LETRAS, $hoyIso): string {
		$html = '';
		foreach ($dias as $d) {
			if (!isset($LETRAS[$d])) { continue; }
			$html .= '<abbr title="' . $LETRAS[$d][1] . '" class="ds-toma__dia' . ($d === $hoyIso ? ' ds-toma__dia--hoy' : '') . '">' . $LETRAS[$d][0] . '</abbr>';
		}
		return '<span class="ds-toma__dias">' . $html . '</span>';
	};

	/* Una ficha de clase. */
	$ficha = static function (array $c) use ($h, $chips, $verProfesor): string {
		$avance = $c['alumnos'] > 0 ? min(100, round($c['marcados'] / $c['alumnos'] * 100)) : 0;
		$detalle = $c['marcados'] > 0
			? $c['marcados'] . ' de ' . $c['alumnos'] . ' marcados'
			: ($c['ultima'] !== '' ? 'Última toma: ' . date('d/m/Y', strtotime($c['ultima'])) : ($c['alumnos'] > 0 ? 'Nunca se ha tomado' : ''));
		$hora = $c['inicio'] !== '' ? $c['inicio'] . ' – ' . $c['fin'] : 'Sin hora';
		$varios = count($c['horarios']) > 1;

		$horarios = '';
		foreach ($c['horarios'] as $hh) {
			$donde = implode(' · ', array_filter(array_merge([$hh['sede']], $hh['lugares']), 'strlen'));
			$horarios .= '<li class="' . ($hh['hoy'] ? '' : 'asis-clase__horario--otro') . '">'
				. '<span class="asis-clase__hnombre">' . $h($hh['nombre']) . ($hh['detalle'] ? ' <span class="text-body-secondary">· ' . $h($hh['detalle']) . '</span>' : '') . '</span>'
				. '<span class="asis-clase__hdatos">' . ($varios ? $chips($hh['dias']) . ' ' : '')
				. '<span><i class="fas fa-users" aria-hidden="true"></i> ' . (int)$hh['alumnos'] . '</span>'
				. ($donde !== '' ? ' <span><i class="fas fa-location-dot" aria-hidden="true"></i> ' . $h($donde) . '</span>' : '') . '</span>'
				. '</li>';
		}

		return '
			<article class="card asis-clase asis-clase--' . $c['estado'] . '" data-horarios="' . implode(',', $c['horarios_ids']) . '" data-franja="' . $h($c['franja']) . '">
				<div class="card-body">
					<div class="asis-clase__cab">
						<div class="min-w-0">
							<div class="asis-clase__hora">' . $h($hora) . '</div>
							' . ($verProfesor ? '<div class="asis-clase__profesor"><i class="fas fa-user" aria-hidden="true"></i> ' . ($c['profesor_nombre'] !== '' ? $h($c['profesor_nombre']) : 'Sin profesor asignado') . '</div>' : '') . '
						</div>
						<span class="badge ' . $c['estado_color'] . ' ds-toma__estado" data-toma="' . $c['estado'] . '">' . $c['estado_texto'] . '</span>
					</div>
					<div class="asis-clase__dias">' . $chips($c['dias']) . '<span class="small text-body-secondary">' . $c['alumnos'] . ' ' . ($c['alumnos'] === 1 ? 'alumno' : 'alumnos') . ($varios ? ' de ' . count($c['horarios']) . ' horarios' : '') . '</span></div>
					<ul class="asis-clase__horarios">' . $horarios . '</ul>
					' . ($c['marcados'] > 0 ? '<div class="progress asis-clase__avance" role="presentation"><div class="progress-bar ' . ($c['estado'] === 'tomada' ? 'bg-success' : 'bg-warning') . '" style="width:' . $avance . '%"></div></div>' : '') . '
					' . ($detalle !== '' ? '<div class="small text-body-secondary asis-clase__detalle">' . $detalle . '</div>' : '') . '
				</div>
				<div class="card-footer asis-clase__pie">
					<a href="' . $h($c['url']) . '" class="btn btn-primary w-100 asis-clase__tomar"><i class="fas fa-clipboard-check me-1" aria-hidden="true"></i>' . ($c['estado'] === 'tomada' ? 'Revisar asistencia' : 'Tomar asistencia') . '</a>
				</div>
			</article>';
	};
?>

<?php
	/* La cabecera es comun a todas las vistas: ds_futbol/app/views/inc/cabecera.php */
	$tituloVista = 'Asistencia';
	$pwaAsistencia = true;   /* instalable y sin conexión: app/views/inc/pwa-asistencia.php */
	require_once "app/views/inc/cabecera.php";
?>
  <body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
    <div class="app-wrapper ds-core">
      <?php require_once "app/views/inc/navbar.php"; ?>
      <?php require_once "app/views/inc/main-sidebar.php"; ?>

      <div class="app-main">

		<div class="app-content-header">
			<div class="container-fluid">
				<div class="asis-cabecera">
					<div class="min-w-0">
						<h4 class="m-0">Registrar asistencia</h4>
						<div class="small text-body-secondary"><?php echo $verProfesor ? 'Clases de todos los profesores' : 'Sus clases'; ?>: una lista por hora de entrenamiento</div>
					</div>
					<a href="<?php echo APP_URL; ?>asistencia/" class="btn btn-sm ds-toma__actualizar" title="Volver a consultar el estado (actualizado a las <?php echo date('H:i'); ?>)"><i class="fas fa-rotate me-1" aria-hidden="true"></i>Actualizar <span class="small"><?php echo date('H:i'); ?></span></a>
				</div>
			</div>
		</div>

		<section class="app-content">
			<div class="container-fluid">

				<!-- =================== Sin conexión: estado y app =================== -->
				<div class="ds-offline" id="asis-offline" role="status" aria-live="polite" hidden></div>
				<div class="ds-offline ds-offline--pendiente" id="asis-instalar" hidden>
					<i class="fas fa-mobile-screen-button" aria-hidden="true"></i>
					<span id="asis-instalar-texto"><strong>Instale la app de asistencia</strong> en este celular para abrirla desde la pantalla de inicio, también sin Internet.</span>
					<button type="button" class="btn btn-sm btn-success" id="asis-instalar-boton" hidden><i class="fas fa-download me-1" aria-hidden="true"></i>Instalar</button>
				</div>

				<!-- =================== Hoy =================== -->
				<div class="asis-resumen mb-3" role="status" aria-live="polite">
					<span class="asis-resumen__hoy"><i class="fas fa-calendar-day me-1" aria-hidden="true"></i>Hoy, <?php echo $hoyTexto; ?></span>
					<span class="badge text-bg-warning" title="Clases con parte de la lista marcada"><?php echo $resumen['curso']; ?> en curso</span>
					<span class="badge text-bg-danger" title="Clases de hoy sin ninguna marca"><?php echo $resumen['pendiente'] . ($resumen['pendiente'] === 1 ? ' pendiente' : ' pendientes'); ?></span>
					<span class="badge text-bg-success" title="Clases con toda la lista marcada"><?php echo $resumen['tomada'] . ($resumen['tomada'] === 1 ? ' tomada' : ' tomadas'); ?></span>
				</div>

				<?php if (count($clases) > 6): ?>
					<div class="asis-buscar mb-3">
						<i class="fas fa-magnifying-glass" aria-hidden="true"></i>
						<input type="search" class="form-control" id="asis-buscar" placeholder="Buscar por hora, profesor, horario o sede…" aria-label="Buscar clase">
					</div>
				<?php endif; ?>

				<?php if (!$clases): ?>
					<div class="alert alert-info">
						<i class="fas fa-info-circle me-1" aria-hidden="true"></i>
						<?php echo $profesorid > 0 || $verProfesor ? 'No tiene clases asignadas en los horarios activos.' : 'Su usuario no está vinculado a una ficha de empleado: no se pueden determinar sus clases.'; ?>
					</div>
				<?php endif; ?>

				<?php foreach ([['Clases de hoy', 'fa-bolt', $hoyClases, 'asis-hoy'], ['Otros días', 'fa-calendar-week', $otrasClases, 'asis-otros']] as [$titulo, $icono, $lista, $id]): ?>
					<?php if (!$lista) { continue; } ?>
					<section class="asis-seccion mb-4" id="<?php echo $id; ?>" aria-labelledby="<?php echo $id; ?>-titulo">
						<h2 class="asis-seccion__titulo" id="<?php echo $id; ?>-titulo"><i class="fas <?php echo $icono; ?> me-2" aria-hidden="true"></i><?php echo $titulo; ?> <span class="badge text-bg-secondary"><?php echo count($lista); ?></span></h2>
						<div class="asis-clases">
							<?php foreach ($lista as $c) { echo $ficha($c); } ?>
						</div>
					</section>
				<?php endforeach; ?>

				<p class="small text-body-secondary mt-2" id="asis-sin-resultados" hidden>Ninguna clase coincide con la búsqueda.</p>
				<?php if ($clases): ?>
					<p class="small text-body-secondary mb-0">
						<i class="fas fa-circle-info me-1" aria-hidden="true"></i>Cada clase junta a los alumnos de los horarios que entrenan con el profesor a esa hora;
						el día de la toma, sólo los que tienen clase ese día. La marca es del alumno: si está en dos horarios, cuenta en ambos.
					</p>
				<?php endif; ?>

			</div>
		</section>

      </div>

      <?php require_once "app/views/inc/footer.php"; ?>
    </div>

	<script src="<?php echo APP_URL; ?>app/views/dist/plugins/jquery/jquery.min.js"></script>
	<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/overlayscrollbars/js/overlayscrollbars.browser.es6.min.js"></script>
	<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/bootstrap5/js/bootstrap.bundle.min.js"></script>
	<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/adminlte4/js/adminlte.min.js"></script>

	<script>
	document.addEventListener('DOMContentLoaded', function () {
		/* Búsqueda (con muchas clases, administración): por el texto de la ficha. */
		var buscar = document.getElementById('asis-buscar');
		if (!buscar) { return; }
		var norm = function (t) { return t.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
		buscar.addEventListener('input', function () {
			var q = norm(buscar.value.trim()), visibles = 0;
			document.querySelectorAll('.asis-seccion').forEach(function (sec) {
				var n = 0;
				sec.querySelectorAll('.asis-clase').forEach(function (c) {
					c.hidden = q !== '' && norm(c.textContent).indexOf(q) === -1;
					if (!c.hidden) { n++; }
				});
				sec.hidden = n === 0;
				visibles += n;
			});
			document.getElementById('asis-sin-resultados').hidden = visibles > 0;
		});
	});
	</script>

	<script id="asis-datos" type="application/json"><?php echo json_encode([
		'usuario'  => (int)($_SESSION['usuarioid'] ?? 0),
		'generada' => date('Y-m-d H:i'),
		'login'    => APP_URL . 'login/',
		/* Las tomas de todas las clases, para descargarlas al celular. */
		'tomas'    => array_values(array_unique(array_column($clases, 'url'))),
	], JSON_UNESCAPED_SLASHES); ?></script>
	<script>
	document.addEventListener('DOMContentLoaded', function () {
		/*
		| ASISTENCIA SIN CONEXIÓN (PWA) en la lista de clases.
		|
		| Con señal, al abrir: guarda en el celular esta lista y la toma de
		| cada clase (el service worker las descarga con sus recursos), y
		| envía lo que haya quedado pendiente. Sin señal, esta página llega
		| de la copia guardada y dice desde cuándo son esos datos.
		*/
		var D = JSON.parse(document.getElementById('asis-datos').textContent);
		var Q = window.DSAsistencia || null;
		var franja = document.getElementById('asis-offline');
		var red = navigator.onLine ? 'ok' : 'sin-red';

		function fechaCorta(t) { var p = String(t || '').split(/[- :T]/); return p.length >= 5 ? p[2] + '/' + p[1] + ' a las ' + p[3] + ':' + p[4] : ''; }
		function ahora() { var d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0') + ' ' + String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0'); }

		function enlaces() { return D.tomas || []; }

		/* Cuántas marcas de cada clase están guardadas en el celular, junto a su botón.
		   Una marca es de la clase si su horario es uno de los de la clase. */
		function marcarFilas(pend) {
			document.querySelectorAll('.asis-clase').forEach(function (c) {
				var hs = (c.dataset.horarios || '').split(',').map(Number);
				var n = pend.filter(function (m) { return hs.indexOf(m.horario) !== -1 && (!m.franja || m.franja === c.dataset.franja); }).length;
				var pie = c.querySelector('.asis-clase__pie'), b = pie.querySelector('.ds-offline-cuenta');
				if (!n) { if (b) { b.remove(); } return; }
				if (!b) { b = document.createElement('span'); b.className = 'badge text-bg-warning ds-offline-cuenta'; pie.prepend(b); }
				b.innerHTML = '<i class="fas fa-mobile-screen me-1" aria-hidden="true"></i>' + n + ' en el celular';
				b.title = 'Marcas tomadas sin conexión que aún no llegan al servidor';
			});
		}

		function pintar() {
			if (!Q) { return; }
			Promise.all([Q.pendientes({ usuario: D.usuario }), Q.leerMeta('descarga')]).then(function (r) {
				var pend = r[0], descarga = r[1], cola = pend.length, html = '', clase = '';
				marcarFilas(pend);
				if (red === 'sin-sesion' && cola) {
					clase = 'ds-offline--sesion';
					html = '<i class="fas fa-user-lock" aria-hidden="true"></i><span><strong>Su sesión venció.</strong> Tiene ' + cola +
						(cola === 1 ? ' marca guardada' : ' marcas guardadas') + ' en el celular. <a href="' + D.login + '">Entre de nuevo</a> para enviarlas.</span>';
				} else if (red === 'sin-red' || !navigator.onLine) {
					clase = 'ds-offline--sin-red';
					html = '<i class="fas fa-wifi" aria-hidden="true"></i><span><strong>Sin conexión.</strong> Puede tomar asistencia: las marcas quedan en el celular y se envían solas al volver la señal.' +
						(cola ? ' Ahora hay <strong>' + cola + '</strong> por enviar.' : '') +
						'<span class="ds-offline__nota">Clases y alumnos descargados el ' + fechaCorta(descarga ? descarga.fecha : D.generada) + '; los contadores son de ese momento.</span></span>';
				} else if (cola) {
					clase = 'ds-offline--pendiente';
					html = '<i class="fas fa-cloud-arrow-up" aria-hidden="true"></i><span><strong>' + cola + (cola === 1 ? ' marca' : ' marcas') + '</strong> del celular por enviar.</span>' +
						'<button type="button" class="btn btn-sm btn-primary" id="asis-enviar"><i class="fas fa-paper-plane me-1" aria-hidden="true"></i>Enviar ahora</button>';
				} else if (descarga && descarga.horarios > 0) {
					clase = 'ds-offline--listo';
					html = '<i class="fas fa-circle-check" aria-hidden="true"></i><span><strong>Lista para usar sin conexión:</strong> ' + descarga.horarios +
						(descarga.horarios === 1 ? ' clase descargada' : ' clases descargadas') + ' en este celular (' + fechaCorta(descarga.fecha) + ').</span>';
				}
				franja.hidden = html === '';
				franja.className = 'ds-offline ' + clase;
				franja.innerHTML = html;
				var b = document.getElementById('asis-enviar');
				if (b) { b.addEventListener('click', enviar); }
			});
		}

		function enviar() {
			if (!Q) { return; }
			if (!navigator.onLine) { red = 'sin-red'; pintar(); return; }
			Q.sincronizar().then(function (r) {
				red = r.estado === 'sin-red' ? 'sin-red' : (r.estado === 'sin-sesion' ? 'sin-sesion' : 'ok');
				if (r.conflictos || r.rechazadas) {
					Swal.fire({ icon: 'info', title: 'Marcas enviadas con avisos',
						text: (r.enviadas ? r.enviadas + ' se guardaron. ' : '') + (r.conflictos + r.rechazadas) +
							' no se aplicaron (ya había otra marca o pasó el plazo). Ábralas en su clase para ver el detalle.',
						confirmButtonText: 'Entendido' });
				}
				pintar();
			});
		}

		/* Descargar al celular la lista y la toma de cada clase. */
		function descargar() {
			if (!navigator.onLine || !('serviceWorker' in navigator) || !window.dsAsistenciaSW) { return; }
			var paginas = [location.href.split('?')[0]].concat(enlaces());
			var recursos = (performance.getEntriesByType ? performance.getEntriesByType('resource') : []).map(function (e) { return e.name; });
			navigator.serviceWorker.ready.then(function (reg) {
				if (!reg.active) { return; }
				var canal = new MessageChannel();
				canal.port1.onmessage = function (e) {
					if (e.data && e.data.ok && Q) {
						Q.ponerMeta('descarga', { fecha: ahora(), horarios: Math.max(0, (e.data.guardadas || 0) - 1) }).then(pintar);
					}
				};
				reg.active.postMessage({ tipo: 'precargar', paginas: paginas, recursos: recursos }, [canal.port2]);
			});
		}

		if (Q) {
			Q.listo.then(function () { pintar(); if (navigator.onLine) { enviar(); descargar(); } });
			Q.escuchar(function (m) { if (m && m.tipo === 'sincronizado') { pintar(); } });
		}
		window.addEventListener('online', function () { red = 'ok'; enviar(); descargar(); });
		window.addEventListener('offline', function () { red = 'sin-red'; pintar(); });
		document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') { pintar(); if (navigator.onLine) { enviar(); } } });

		/*
		| Instalar la app. Android/Chrome ofrecen el aviso propio
		| (beforeinstallprompt); en iPhone se instala desde Compartir. Ya
		| instalada (pantalla completa), no se muestra.
		*/
		var caja = document.getElementById('asis-instalar'), boton = document.getElementById('asis-instalar-boton'), aviso = null;
		var instalada = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
		var cerrada = false; try { cerrada = localStorage.getItem('ds-asistencia-instalar-oculto') === '1'; } catch (e) {}
		window.addEventListener('beforeinstallprompt', function (e) {
			e.preventDefault(); aviso = e;
			if (!instalada && !cerrada) { caja.hidden = false; boton.hidden = false; }
		});
		boton.addEventListener('click', function () {
			if (!aviso) { return; }
			aviso.prompt();
			aviso.userChoice.then(function () { aviso = null; caja.hidden = true; });
		});
		window.addEventListener('appinstalled', function () { caja.hidden = true; });
		if (!instalada && !cerrada && /iphone|ipad|ipod/i.test(navigator.userAgent)) {
			document.getElementById('asis-instalar-texto').innerHTML = '<strong>Instale la app de asistencia:</strong> toque Compartir <i class="fas fa-arrow-up-from-bracket"></i> y luego «Añadir a pantalla de inicio». Funciona también sin Internet.';
			caja.hidden = false;
		}
	});
	</script>

	<script src="<?php echo ds_recurso('ds_futbol/app/views/dist/js/ajax.js'); ?>" ></script>
	<script src="<?php echo ds_recurso('ds_futbol/app/views/dist/js/main.js'); ?>" ></script>
	<script src="<?php echo APP_URL; ?>app/views/dist/js/sweetalert2.all.min.js" ></script>

	<style>
		.min-w-0 { min-width: 0; }
		.asis-cabecera { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; justify-content: space-between; }

		.asis-resumen { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
		.asis-resumen .badge { font-size: .85rem; font-weight: 600; }
		.asis-resumen__hoy { font-weight: 600; margin-right: .25rem; }

		.asis-buscar { position: relative; max-width: 32rem; }
		.asis-buscar i { position: absolute; left: .85rem; top: 50%; transform: translateY(-50%); color: var(--bs-secondary-color); }
		.asis-buscar .form-control { padding-left: 2.4rem; min-height: 2.75rem; }

		.asis-seccion__titulo { font-size: 1rem; font-weight: 700; margin: 0 0 .75rem; display: flex; align-items: center; gap: .35rem; }
		.asis-clases { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 21rem), 1fr)); gap: 1rem; }

		.asis-clase { margin: 0; border-top: 4px solid var(--bs-border-color); }
		.asis-clase--pendiente { border-top-color: var(--bs-danger); }
		.asis-clase--curso     { border-top-color: var(--bs-warning); }
		.asis-clase--tomada    { border-top-color: var(--bs-success); }
		.asis-clase .card-body { display: flex; flex-direction: column; gap: .55rem; }
		.asis-clase__cab { display: flex; justify-content: space-between; align-items: flex-start; gap: .5rem; }
		.asis-clase__hora { font-size: 1.35rem; font-weight: 700; line-height: 1.15; font-variant-numeric: tabular-nums; }
		.asis-clase__profesor { font-size: .875rem; color: var(--bs-secondary-color); margin-top: .15rem; }
		.asis-clase__dias { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
		.asis-clase__horarios { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: .4rem; }
		.asis-clase__horarios li { padding: .45rem .6rem; border-radius: var(--bs-border-radius); background: var(--bs-tertiary-bg); font-size: .875rem; }
		.asis-clase__horarios li.asis-clase__horario--otro { opacity: .7; }
		.asis-clase__hnombre { display: block; font-weight: 600; }
		.asis-clase__hdatos { display: flex; flex-wrap: wrap; align-items: center; gap: .25rem .75rem; color: var(--bs-secondary-color); font-size: .8rem; margin-top: .15rem; }
		.asis-clase__hdatos .ds-toma__dia { width: 1.3rem; height: 1.3rem; font-size: .7rem; }
		.asis-clase__avance { height: .4rem; }
		.asis-clase__pie { background: transparent; display: flex; flex-direction: column; gap: .4rem; }
		.asis-clase__pie .ds-offline-cuenta { align-self: flex-start; }
		.asis-clase__tomar { min-height: 2.75rem; display: inline-flex; align-items: center; justify-content: center; font-weight: 600; }

		@media (max-width: 575.98px) {
			.asis-cabecera .ds-toma__actualizar { width: 100%; min-height: 2.75rem; }
			.asis-resumen__hoy { width: 100%; }
			.asis-clases { gap: .75rem; }
			.asis-clase__hora { font-size: 1.25rem; }
		}
	</style>
  </body>
</html>
