<?php
	use app\controllers\asistenciaController;
	use app\controllers\pagosController;
	$insAsistencia = new asistenciaController();

	$alumno = ds_id_de_url($url, 1, APP_URL . 'reporteAsistencia/');

	$datos = $insAsistencia->BuscarAlumno($alumno);
	if ($datos->rowCount() != 1) {
		/* El registro no existe: se vuelve al listado. Antes se incluía el
		   aviso pero la vista seguía ejecutando con $datos aún como
		   PDOStatement y moría más abajo. */
		header("Location: " . APP_URL . "reporteAsistencia/");
		exit();
	}
	$datos = $datos->fetch();

	$h = static fn($v) => htmlspecialchars(html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');

	/* $nombreAlumno y no $nombre: main-sidebar.php, que se incluye después,
	   pisa $nombre con el de la sede y la ficha salía «DigiSports - Fútbol». */
	$nombreAlumno = trim($datos['alumno_primernombre'] . ' ' . $datos['alumno_apellidopaterno']);

	/* La foto, sólo si existe de verdad. media_url() devuelve la imagen
	   genérica —el escudo de la escuela— cuando el archivo falta, y en esta
	   pantalla parecía la foto del alumno. Sin foto, sus iniciales. */
	$foto = $datos['alumno_imagen'] != '' ? media_url('alumno', $datos['alumno_imagen']) : '';
	if (str_contains($foto, '/dist/img/foto.jpg')) { $foto = ''; }
	$iniciales = mb_strtoupper(mb_substr((string)$datos['alumno_primernombre'], 0, 1) . mb_substr((string)$datos['alumno_apellidopaterno'], 0, 1));

	/* Al día o en mora con la misma regla que Pagos (pagosNew): pensiones
	   sin pagar desde la última pagada —o desde el ingreso si nunca pagó—
	   más los rubros con saldo. Antes sólo miraba los pagos registrados
	   con saldo, y un alumno que nunca había pagado salía «Al día». */
	$deuda   = (new pagosController())->resumenDeuda((int)$alumno);
	$activo  = $datos['estado'] === 'Activo';
	$ingreso = ($datos['alumno_fechaingreso'] && $datos['alumno_fechaingreso'] !== '0000-00-00')
		? date('d/m/Y', strtotime($datos['alumno_fechaingreso'])) : '—';

	/*
	| Las marcas POR SESIÓN (2026-11-29): desde la 106 un día puede tener dos
	| —arqueros a las 16:00 y equipo a las 17:00— y hay que ver las dos para
	| saber si el alumno está viniendo. El calendario pinta el día con su
	| resultado (la mejor marca, como Insights) y un punto por sesión; debajo,
	| el detalle de cada día con hora, horario y profesor.
	*/
	$sesiones = $insAsistencia->sesionesAsistencia((int)$alumno);
?>
<!DOCTYPE html>
<html lang="es">
  <head>
    <meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title><?php echo APP_NAME; ?> | Asistencia de <?php echo $h($nombreAlumno); ?></title>
	<?php require DS_HUB_PATH . "ds_core/inc/csrf-cabecera.php"; ?>
	<link rel="icon" type="image/png" href="<?php echo ds_recurso('ds_core/assets/img/icon_cz98px.png'); ?>">
	<link rel="stylesheet" href="<?php echo ds_recurso('ds_core/assets/css/fuentes.css'); ?>">
	<link rel="stylesheet" href="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/fontawesome6/css/all.min.css">
	<link rel="stylesheet" href="<?php echo APP_URL; ?>app/views/dist/plugins/fullcalendar/main.css">
	<link rel="stylesheet" href="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/overlayscrollbars/css/overlayscrollbars.min.css">
	<link rel="stylesheet" href="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/adminlte4/css/adminlte.min.css">
	<link rel="stylesheet" href="<?php echo ds_recurso('ds_core/assets/css/core.css'); ?>">
	<link rel="stylesheet" href="<?php echo ds_recurso('ds_futbol/app/views/dist/css/futbol.css'); ?>">
	<link rel="stylesheet" href="<?php echo APP_URL; ?>app/views/dist/css/sweetalert2.min.css">
	<?php require DS_HUB_PATH . "ds_core/inc/tema-init.php"; ?>
  </head>
  <body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
    <div class="app-wrapper ds-core">
      <?php require_once "app/views/inc/navbar.php"; ?>
      <?php require_once "app/views/inc/main-sidebar.php"; ?>

      <div class="app-main">
		<div class="app-content-header">
			<div class="container-fluid">
				<div class="row mb-2 g-2 align-items-center">
					<div class="col-sm-7">
						<h4 class="m-0">Asistencia</h4>
						<p class="small text-body-secondary mb-0"><?php echo $h($nombreAlumno); ?></p>
					</div>
					<div class="col-sm-5">
						<ol class="breadcrumb float-sm-end mb-0">
							<li class="breadcrumb-item"><a href="<?php echo APP_URL; ?>dashboard/">Inicio</a></li>
							<li class="breadcrumb-item"><a href="<?php echo APP_URL; ?>reporteAsistencia/">Reporte de asistencia</a></li>
							<li class="breadcrumb-item active" aria-current="page">Alumno</li>
						</ol>
					</div>
				</div>
			</div>
		</div>

		<section class="app-content">
			<div class="container-fluid">
				<div class="row g-3 ds-asist ds-calendario">

					<!-- ============ El alumno ============ -->
					<div class="col-12 col-lg-4 col-xl-3">
						<div class="card ds-asist__alumno">
							<div class="card-body">
								<div class="ds-asist__identidad">
									<?php if ($foto !== ''): ?>
										<img class="ds-asist__avatar" src="<?php echo $h($foto); ?>" alt="Foto de <?php echo $h($nombreAlumno); ?>">
									<?php else: ?>
										<span class="ds-asist__avatar ds-asist__avatar--iniciales" aria-hidden="true"><?php echo $h($iniciales); ?></span>
									<?php endif; ?>
									<div class="ds-asist__nombre">
										<strong><?php echo $h($nombreAlumno); ?></strong>
										<span class="text-body-secondary"><?php echo $h($datos['alumno_identificacion']); ?> · ID <?php echo (int)$alumno; ?></span>
										<span><span class="badge <?php echo $activo ? 'text-bg-success' : 'text-bg-secondary'; ?>"><?php echo $h($datos['estado']); ?></span></span>
									</div>
								</div>

								<dl class="ds-asist__datos asist-datos3">
									<div><dt>Sede</dt><dd><?php echo $h($datos['sede_nombre'] ?? '—'); ?></dd></div>
									<div><dt>Categoría</dt><dd><?php echo $h($datos['anio']); ?></dd></div>
									<div><dt>Ingreso</dt><dd><?php echo $h($ingreso); ?></dd></div>
								</dl>

								<?php if ($deuda['pendiente']): ?>
								<div class="ds-pg-deuda ds-pg-deuda--pendiente">
									<details id="ds-pg-deuda">
										<summary>
											<span class="ds-pg-deuda__rotulo"><i class="fas fa-exclamation-circle me-1" aria-hidden="true"></i>Pendiente</span>
											<span class="ds-pg-deuda__total">$<?php echo number_format($deuda['total'], 2, '.', ','); ?></span>
											<span class="ds-pg-deuda__n"><?php echo $deuda['n']; ?> <?php echo $deuda['n'] === 1 ? 'rubro' : 'rubros'; ?> · <span class="ds-pg-deuda__ver">detalle</span></span>
										</summary>
										<div class="ds-pg-deuda__lista">
											<table class="table table-sm"><tbody><?php echo $deuda['filas']; ?></tbody></table>
										</div>
									</details>
								</div>
								<?php else: ?>
								<div class="ds-pg-deuda ds-pg-deuda--aldia">
									<div class="ds-pg-deuda__cabeza">
										<span class="ds-pg-deuda__rotulo"><i class="fas fa-check-circle me-1" aria-hidden="true"></i>Al día</span>
										<span class="ds-pg-deuda__n">Sin rubros pendientes</span>
									</div>
								</div>
								<?php endif; ?>

								<div class="ds-asist__acciones">
									<?php if (function_exists('usuario_tiene_permiso') && usuario_tiene_permiso('alumnoProfile')): ?>
										<a href="<?php echo APP_URL; ?>alumnoProfile/<?php echo (int)$alumno; ?>/" class="btn btn-sm btn-primary"><i class="fas fa-id-card me-1" aria-hidden="true"></i>Ver ficha</a>
									<?php endif; ?>
									<?php if (function_exists('usuario_tiene_permiso') && usuario_tiene_permiso('pagosNew')): ?>
										<a href="<?php echo APP_URL; ?>pagosNew/<?php echo (int)$alumno; ?>/" class="btn btn-sm btn-outline-primary"><i class="fas fa-dollar-sign me-1" aria-hidden="true"></i>Pagos</a>
									<?php endif; ?>
									<a href="<?php echo APP_URL; ?>reporteAsistencia/" class="btn btn-sm btn-secondary"><i class="fas fa-arrow-left me-1" aria-hidden="true"></i>Volver</a>
								</div>
							</div>
						</div>
					</div>

					<!-- ============ Resumen y calendario ============ -->
					<div class="col-12 col-lg-8 col-xl-9">
						<?php /* El resumen se calcula en el navegador con las marcas del
						         mes que muestra el calendario, y se recalcula al cambiar
						         de mes. Misma fórmula que Insights: (presentes + atrasos)
						         entre todos los días marcados. */ ?>
						<div class="ds-asist__resumen" aria-live="polite">
							<div class="ds-asist__kpi ds-asist__kpi--principal">
								<span class="ds-asist__kpi-valor" id="kpi-porcentaje">—</span>
								<span class="ds-asist__kpi-rotulo">Asistencia del mes</span>
							</div>
							<div class="ds-asist__kpi" data-marca="PRESENTE"><span class="ds-asist__kpi-valor" id="kpi-PRESENTE">0</span><span class="ds-asist__kpi-rotulo"><i class="ds-asist__punto ds-asist__punto--presente"></i>Presente</span></div>
							<div class="ds-asist__kpi" data-marca="ATRASO"><span class="ds-asist__kpi-valor" id="kpi-ATRASO">0</span><span class="ds-asist__kpi-rotulo"><i class="ds-asist__punto ds-asist__punto--atraso"></i>Atraso</span></div>
							<div class="ds-asist__kpi" data-marca="JUSTIFICADO"><span class="ds-asist__kpi-valor" id="kpi-JUSTIFICADO">0</span><span class="ds-asist__kpi-rotulo"><i class="ds-asist__punto ds-asist__punto--justificado"></i>Justificado</span></div>
							<div class="ds-asist__kpi" data-marca="FALTA"><span class="ds-asist__kpi-valor" id="kpi-FALTA">0</span><span class="ds-asist__kpi-rotulo"><i class="ds-asist__punto ds-asist__punto--falta"></i>Falta</span></div>
						</div>

						<div class="card mt-3">
							<div class="card-body ds-asist__calendario">
								<div id="calendar"></div>
								<p class="small text-body-secondary mb-0 mt-2" id="asist-nota"></p>
								<p class="small text-body-secondary mb-0 mt-1 asist-leyenda">
									<span class="asist-puntos"><i class="asist-punto asist-punto--P"></i><i class="asist-punto asist-punto--F"></i></span>
									Un punto por sesión cuando el día tuvo más de una. Toque un día para ver su detalle.
								</p>
							</div>
						</div>

						<div class="card mt-3 asist-detalle">
							<div class="card-header"><h3 class="card-title" id="asist-detalle-titulo">Detalle del mes</h3></div>
							<div class="card-body p-0">
								<ol class="asist-dias" id="asist-dias"></ol>
								<p class="text-body-secondary small m-3" id="asist-dias-vacio" hidden>No hay asistencia registrada en este mes.</p>
							</div>
						</div>
					</div>

				</div>
			</div>
		</section>
      </div>

      <?php require_once "app/views/inc/footer.php"; ?>
    </div>

	<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/overlayscrollbars/js/overlayscrollbars.browser.es6.min.js"></script>
	<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/bootstrap5/js/bootstrap.bundle.min.js"></script>
	<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/adminlte4/js/adminlte.min.js"></script>
	<?php /* Esta pantalla no envía formularios, pero la barra superior sí:
	         «Cambiar contraseña» va por ajax.js y avisa con SweetAlert. */ ?>
	<script src="<?php echo APP_URL; ?>app/views/dist/js/sweetalert2.all.min.js"></script>
	<script src="<?php echo ds_recurso('ds_futbol/app/views/dist/js/ajax.js'); ?>"></script>
	<!-- FullCalendar 5.10.1 -->
	<script src="<?php echo APP_URL; ?>app/views/dist/plugins/fullcalendar/main.js"></script>
	<script src="<?php echo APP_URL; ?>app/views/dist/plugins/fullcalendar/locales/es.js"></script>

	<script>
	document.addEventListener('DOMContentLoaded', function () {
		/* El detalle de lo que debe, abierto en pantallas grandes (como en Pagos). */
		var deuda = document.getElementById('ds-pg-deuda');
		if (deuda && window.matchMedia('(min-width: 992px)').matches) { deuda.open = true; }

		/*
		| Las sesiones del alumno (asistenciaController::sesionesAsistencia).
		| El día cuenta UNA vez con su mejor marca —Presente, Atraso,
		| Justificado, Falta—, como Insights; las sesiones se ven en los
		| puntos de la celda y en el detalle del mes.
		*/
		var SES = <?php echo json_encode($sesiones, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
		var PRIORIDAD = { F: 1, J: 2, A: 3, P: 4 };
		var TIPO = { P: 'PRESENTE', A: 'ATRASO', J: 'JUSTIFICADO', F: 'FALTA' };
		var COLOR = { P: '#007bff', A: '#ffc107', J: '#6c757d', F: '#dc3545' };
		var DIAS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
		var TIPOS = ['PRESENTE', 'ATRASO', 'JUSTIFICADO', 'FALTA'];

		var porDia = {};
		SES.forEach(function (s) { (porDia[s.fecha] = porDia[s.fecha] || []).push(s); });
		var mejor = function (lista) { return lista.reduce(function (m, s) { return (PRIORIDAD[s.marca] || 0) > (PRIORIDAD[m] || 0) ? s.marca : m; }, ''); };
		var ymd = function (d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };
		var esc = function (t) { var e = document.createElement('div'); e.textContent = String(t); return e.innerHTML; };

		/* Cada día marcado tiñe la celda con su resultado (evento de fondo). */
		var eventos = Object.keys(porDia).map(function (f) {
			var m = mejor(porDia[f]);
			return { start: f, allDay: true, display: 'background', color: COLOR[m] || '#6c757d',
			         title: TIPO[m] || m, classNames: ['ds-asist__marca', 'ds-asist__marca--' + String(TIPO[m] || '').toLowerCase()] };
		});

		/* Abre en el mes actual si tiene marcas; si no, en el último mes que las tenga. */
		var hoy = new Date();
		var mesActual = hoy.getFullYear() + '-' + String(hoy.getMonth() + 1).padStart(2, '0');
		var ultima = Object.keys(porDia).reduce(function (max, f) { return f > max ? f : max; }, '');
		var inicio = (ultima && !Object.keys(porDia).some(function (f) { return f.slice(0, 7) === mesActual; })) ? ultima : undefined;

		/* Una sesión, como texto: «16:00 – 17:00 · Horario arqueros · Prof. …». */
		function quien(s) {
			return [s.hora || 'Marca del día', s.horario, s.profesor ? (/^prof/i.test(s.profesor) ? s.profesor : 'Prof. ' + s.profesor) : ''].filter(Boolean).join(' · ');
		}

		/* KPIs (por día) y el detalle del mes (por sesión). */
		function resumir(info) {
			var desde = ymd(info.view.currentStart), hasta = ymd(info.view.currentEnd);
			var mes = ymd(info.view.calendar.getDate()).slice(0, 7);
			var cuenta = { PRESENTE: 0, ATRASO: 0, JUSTIFICADO: 0, FALTA: 0 }, sesiones = 0, dobles = 0;
			var diasMes = Object.keys(porDia).filter(function (f) { return f.slice(0, 7) === mes; }).sort();
			Object.keys(porDia).forEach(function (f) {
				if (f < desde || f >= hasta || f.slice(0, 7) !== mes) { return; }
				var t = TIPO[mejor(porDia[f])]; if (cuenta.hasOwnProperty(t)) { cuenta[t]++; }
				sesiones += porDia[f].length; if (porDia[f].length > 1) { dobles++; }
			});
			var total = TIPOS.reduce(function (s, t) { return s + cuenta[t]; }, 0);
			TIPOS.forEach(function (t) { document.getElementById('kpi-' + t).textContent = cuenta[t]; });
			document.getElementById('kpi-porcentaje').textContent =
				total ? ((cuenta.PRESENTE + cuenta.ATRASO) / total * 100).toFixed(1).replace('.', ',') + ' %' : '—';
			document.getElementById('asist-nota').textContent = total
				? total + (total === 1 ? ' día marcado' : ' días marcados') + (dobles ? ' (' + sesiones + ' sesiones; ' + dobles + (dobles === 1 ? ' día con dos o más' : ' días con dos o más') + ')' : '') +
				  '. Cada día cuenta una vez, con su mejor marca; los atrasos cuentan como asistencia.'
				: 'No hay asistencia registrada en este mes.' + (ultima ? ' Use las flechas para ver otros meses.' : '');

			/* El detalle: del día más reciente al más antiguo. */
			var lista = document.getElementById('asist-dias');
			lista.innerHTML = diasMes.slice().reverse().map(function (f) {
				var d = new Date(f + 'T12:00:00'), ses = porDia[f];
				return '<li class="asist-dia" id="asist-dia-' + f + '" data-fecha="' + f + '">' +
					'<div class="asist-dia__fecha"><span class="asist-dia__num">' + d.getDate() + '</span><span class="asist-dia__sem">' + DIAS[d.getDay()].slice(0, 3) + '</span></div>' +
					'<ul class="asist-dia__sesiones">' + ses.map(function (s) {
						return '<li><span class="asist-chip asist-chip--' + esc(s.marca) + '">' + esc(s.texto) + '</span>' +
						       '<span class="asist-dia__quien">' + esc(quien(s)) + '</span></li>';
					}).join('') + '</ul></li>';
			}).join('');
			document.getElementById('asist-dias-vacio').hidden = diasMes.length > 0;
			document.getElementById('asist-detalle-titulo').textContent = 'Detalle de ' + info.view.title;
		}

		/* Un punto por sesión en los días con más de una. */
		function puntos(arg) {
			var lista = porDia[ymd(arg.date)];
			if (!lista || lista.length < 2 || arg.isOther) { return; }
			var caja = document.createElement('div');
			caja.className = 'asist-puntos asist-puntos--celda';
			lista.forEach(function (s) {
				var p = document.createElement('i');
				p.className = 'asist-punto asist-punto--' + s.marca;
				p.title = quien(s) + ': ' + s.texto;
				caja.appendChild(p);
			});
			var marco = arg.el.querySelector('.fc-daygrid-day-frame') || arg.el;
			marco.appendChild(caja);
		}

		/* Tocar un día: su detalle, resaltado. */
		function verDia(fecha) {
			var li = document.getElementById('asist-dia-' + fecha);
			if (!li) { return; }
			document.querySelectorAll('.asist-dia--activo').forEach(function (x) { x.classList.remove('asist-dia--activo'); });
			li.classList.add('asist-dia--activo');
			li.scrollIntoView({ behavior: 'smooth', block: 'center' });
		}

		var calendario = new FullCalendar.Calendar(document.getElementById('calendar'), {
			locale: 'es',
			initialView: 'dayGridMonth',
			initialDate: inicio,
			height: 'auto',
			fixedWeekCount: false,
			headerToolbar: { left: 'prev,next', center: 'title', right: 'today' },
			buttonText: { today: 'Hoy' },
			events: eventos,
			eventDidMount: function (info) { info.el.title = info.event.title; },
			dayCellDidMount: puntos,
			dateClick: function (info) { verDia(info.dateStr); },
			datesSet: resumir
		});
		calendario.render();
	});
	</script>
	<style>
		/* Ficha: tres datos en una fila (antes, cinco en dos columnas). */
		@media (max-width: 991.98px) { .asist-datos3 { grid-template-columns: repeat(3, minmax(0, 1fr)) !important; } }   /* en la columna angosta del escritorio, dos */
		.ds-asist__nombre > span + span { margin-top: .2rem; }

		/* Puntos de sesión: en la celda del calendario y en la leyenda. */
		.asist-puntos { display: inline-flex; gap: .2rem; align-items: center; vertical-align: middle; }
		.asist-puntos--celda { position: absolute; left: 0; right: 0; bottom: .3rem; justify-content: center; z-index: 2; pointer-events: none; }
		.ds-asist .fc .fc-daygrid-day-frame { position: relative; }
		.asist-punto { width: .55rem; height: .55rem; border-radius: 50%; display: inline-block; box-shadow: 0 0 0 1.5px var(--bs-body-bg); }
		.asist-punto--P { background: #007bff; } .asist-punto--A { background: #ffc107; }
		.asist-punto--J { background: #6c757d; } .asist-punto--F { background: #dc3545; }
		.asist-leyenda .asist-puntos { margin-right: .35rem; }
		.ds-asist .fc .fc-daygrid-day { cursor: pointer; }

		/* Detalle del mes: un día por fila, sus sesiones a la derecha. */
		.asist-dias { list-style: none; margin: 0; padding: 0; }
		.asist-dia { display: grid; grid-template-columns: 3.2rem 1fr; gap: .75rem; padding: .7rem 1rem;
		             border-bottom: 1px solid var(--bs-border-color-translucent); scroll-margin: 5rem; transition: background .3s; }
		.asist-dia:last-child { border-bottom: 0; }
		.asist-dia--activo { background: var(--bs-primary-bg-subtle); }
		.asist-dia__fecha { display: flex; flex-direction: column; align-items: center; line-height: 1.1; }
		.asist-dia__num { font-size: 1.35rem; font-weight: 700; font-variant-numeric: tabular-nums; }
		.asist-dia__sem { font-size: .75rem; text-transform: uppercase; color: var(--bs-secondary-color); }
		.asist-dia__sesiones { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: .4rem; min-width: 0; }
		.asist-dia__sesiones li { display: flex; flex-wrap: wrap; align-items: center; gap: .25rem .5rem; }
		.asist-dia__quien { font-size: .85rem; color: var(--bs-secondary-color); min-width: 0; overflow-wrap: anywhere; }
		.asist-chip { display: inline-block; min-width: 5.5rem; text-align: center; font-size: .78rem; font-weight: 700;
		              padding: .15rem .5rem; border-radius: 999px; }
		.asist-chip--P { background: var(--bs-primary-bg-subtle); color: var(--bs-primary-text-emphasis); }
		.asist-chip--A { background: var(--bs-warning-bg-subtle); color: var(--bs-warning-text-emphasis); }
		.asist-chip--J { background: var(--bs-secondary-bg-subtle); color: var(--bs-secondary-text-emphasis); }
		.asist-chip--F { background: var(--bs-danger-bg-subtle); color: var(--bs-danger-text-emphasis); }

		/* Celular: la ficha y los indicadores más bajos, para llegar antes al calendario. */
		@media (max-width: 575.98px) {
			.ds-asist__alumno .card-body { padding: .85rem; }
			.ds-asist__identidad { margin-bottom: .6rem; }
			.ds-asist__avatar { width: 3.25rem !important; height: 3.25rem !important; font-size: 1.1rem; }
			.asist-datos3 { gap: .35rem .5rem; margin-bottom: .75rem; }
			.asist-datos3 dd { font-size: .85rem; overflow-wrap: anywhere; }
			.ds-asist__acciones .btn { min-height: 2.5rem; }
			.ds-asist__resumen { grid-template-columns: repeat(4, minmax(0, 1fr)) !important; gap: .4rem !important; }
			.ds-asist__kpi { padding: .45rem .3rem !important; align-items: center; text-align: center; }
			.ds-asist__kpi-valor { font-size: 1.1rem !important; }
			.ds-asist__kpi-rotulo { font-size: .68rem !important; justify-content: center; flex-direction: column; gap: .15rem !important; }
			.ds-asist__kpi--principal { padding: .55rem .75rem !important; justify-content: center; }
			.ds-asist__kpi--principal .ds-asist__kpi-valor { font-size: 1.5rem !important; }
			.asist-puntos--celda { bottom: .15rem; gap: .12rem; }
			.asist-punto { width: .45rem; height: .45rem; }
			.asist-dia { padding: .6rem .75rem; gap: .6rem; grid-template-columns: 2.6rem 1fr; }
			.asist-chip { min-width: 5rem; }
		}
	</style>
  </body>
</html>
