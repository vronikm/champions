<?php
/*
| Fútbol › Empleados › Asistencia de empleados (rediseño 2026-12-01)
|
| Contesta, en el celular, lo que pregunta quien controla al personal:
|   1. ¿Quién tenía clase hoy y ya llegó?     tarjeta «Hoy».
|   2. ¿Cómo va el periodo?                   cumplimiento, faltas, atrasos,
|                                             entradas sin salida y horas.
|   3. ¿Quién necesita seguimiento?           la lista, primero los que
|                                             tienen faltas o atrasos, con
|                                             filtros rápidos.
|   4. ¿Qué pasó tal día?                     «Ver jornadas» abre el detalle.
|
| Las cifras salen de cruzar las marcaciones con el horario de clases
| (reporteController::asistenciaEmpleados). Sólo lectura.
|
| Criterios por GET (enlace que se puede guardar o compartir): desde,
| hasta, sede, tolerancia y nombre. Antes iban por POST y el detalle se
| abría en otra pestaña.
|
| Lista en fichas en el teléfono (.ds-crud, futbol.css) y tabla con
| Excel e Imprimir en el escritorio.
*/
use app\controllers\reporteController;
$insAsistencia = new reporteController();

$h = static fn($v) => htmlspecialchars(html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');

$f = $insAsistencia->criteriosAsistenciaEmpleados($_GET);
$resumen = [];
$filas = $insAsistencia->asistenciaEmpleados($f, $resumen);

$hoy = date('Y-m-d');
$DIAS = [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'];
$fechaCorta = static fn(string $d) => date('d/m/Y', strtotime($d));
$plural = static fn(int $n, string $uno, string $varios) => $n . ' ' . ($n === 1 ? $uno : $varios);

/* Enlaces que conservan los criterios y cambian algunos. */
$enlace = static function (string $vista, array $cambios = []) use ($f): string {
	$p = array_merge(['desde' => $f['desde'], 'hasta' => $f['hasta'], 'sede' => $f['sede'] ?: '', 'tol' => $f['tol'] === 10 ? '' : $f['tol'], 'q' => $f['q']], $cambios);
	$p = array_filter($p, static fn($v) => $v !== '' && $v !== null);
	return APP_URL . $vista . ($p ? '?' . http_build_query($p) : '');
};

/* Rangos rápidos. */
$lunes = date('Y-m-d', strtotime('monday this week'));
$rangos = [
	'Hoy'          => [$hoy, $hoy],
	'Esta semana'  => [$lunes, $hoy],
	'Este mes'     => [date('Y-m-01'), $hoy],
	'Mes anterior' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
];

$ofrecerSedes = $insAsistencia->ofrecerTodasLasSedes();
$filtrosExtra = ($f['sede'] > 0) + ($f['tol'] !== 10);
$jornadasHoy = $resumen['incluyeHoy']
	? array_values(array_filter($filas, static fn($x) => $x['hoy'] && $x['hoy']['clases']))
	: [];
usort($jornadasHoy, static fn($a, $b) => [$a['hoy']['ini'], $a['empleado_nombre']] <=> [$b['hoy']['ini'], $b['empleado_nombre']]);

$periodoTexto = $f['desde'] === $f['hasta']
	? $DIAS[(int)date('N', strtotime($f['desde']))] . ' ' . $fechaCorta($f['desde'])
	: $fechaCorta($f['desde']) . ' al ' . $fechaCorta($f['hasta']);

/* La cabecera es comun a todas las vistas: ds_futbol/app/views/inc/cabecera.php */
$tituloVista = 'Asistencia de empleados';
$extras      = array (0 => 'datatables',);
require_once "app/views/inc/cabecera.php";
?>
  <body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
    <div class="app-wrapper ds-core">
      <?php require_once "app/views/inc/navbar.php"; ?>
      <?php require_once "app/views/inc/main-sidebar.php"; ?>

      <div class="app-main">
		<div class="app-content-header">
			<div class="container-fluid">
				<h4 class="m-0">Asistencia de empleados</h4>
				<div class="small text-body-secondary">Entradas y salidas del personal contrastadas con su horario de clases</div>
			</div>
		</div>

		<section class="app-content">
			<div class="container-fluid ds-crud">

				<!-- =================== Criterios =================== -->
				<form method="GET" action="<?php echo APP_URL; ?>empleadoAsistencias/" autocomplete="off" class="card mb-3 asis-filtros" id="asisFiltros">
					<div class="card-header asis-filtros__cab">
						<h3 class="card-title mb-0"><i class="fas fa-filter me-2" aria-hidden="true"></i>Criterios de búsqueda</h3>
						<button type="button" class="btn btn-sm btn-outline-secondary d-md-none asis-filtros__plegar" data-bs-toggle="collapse" data-bs-target="#asisFiltrosExtra"
						        aria-expanded="<?php echo $filtrosExtra ? 'true' : 'false'; ?>" aria-controls="asisFiltrosExtra">
							<i class="fas fa-sliders me-1" aria-hidden="true"></i><?php echo $filtrosExtra ? 'Más (' . $filtrosExtra . ')' : 'Más'; ?>
							<i class="fas fa-chevron-down ms-1" aria-hidden="true"></i>
						</button>
					</div>
					<div class="card-body pb-2">
						<div class="asis-rangos mb-3" role="group" aria-label="Periodos rápidos">
							<?php foreach ($rangos as $texto => [$d, $hst]): $activo = $f['desde'] === $d && $f['hasta'] === $hst; ?>
								<a href="<?php echo $h($enlace('empleadoAsistencias/', ['desde' => $d, 'hasta' => $hst])); ?>"
								   class="btn btn-sm <?php echo $activo ? 'btn-primary' : 'btn-outline-primary'; ?>"<?php echo $activo ? ' aria-current="true"' : ''; ?>><?php echo $texto; ?></a>
							<?php endforeach; ?>
						</div>
						<div class="row g-2 g-md-3">
							<div class="col-6 col-md-3 col-xl-2">
								<label for="f_desde" class="form-label">Desde</label>
								<input type="date" class="form-control" id="f_desde" name="desde" value="<?php echo $h($f['desde']); ?>" max="<?php echo $hoy; ?>" required>
							</div>
							<div class="col-6 col-md-3 col-xl-2">
								<label for="f_hasta" class="form-label">Hasta</label>
								<input type="date" class="form-control" id="f_hasta" name="hasta" value="<?php echo $h($f['hasta']); ?>" required>
							</div>
							<div class="col-12 col-md-6 col-xl-3">
								<label for="f_q" class="form-label">Empleado</label>
								<input type="search" class="form-control" id="f_q" name="q" maxlength="80" placeholder="Nombre o cédula" value="<?php echo $h($f['q']); ?>">
							</div>
							<div class="collapse asis-filtros__extra<?php echo $filtrosExtra ? ' show' : ''; ?>" id="asisFiltrosExtra">
							<div class="row g-2 g-md-3 mt-0 asis-filtros__extra">
								<?php if ($ofrecerSedes): ?>
								<div class="col-6 col-md-3 col-xl">
									<label for="f_sede" class="form-label">Sede</label>
									<select class="form-select" id="f_sede" name="sede">
										<option value="">Todas</option>
										<?php echo $insAsistencia->opcionesSedeAsistencia($f['sede']); ?>
									</select>
								</div>
								<?php endif; ?>
								<div class="col-6 col-md-3 col-xl">
									<label for="f_tol" class="form-label">Tolerancia de llegada</label>
									<select class="form-select" id="f_tol" name="tol">
										<?php foreach (reporteController::ASIS_TOLERANCIAS as $t): ?>
											<option value="<?php echo $t; ?>" <?php echo $t === $f['tol'] ? 'selected' : ''; ?>><?php echo $t === 0 ? 'Sin tolerancia' : $t . ' minutos'; ?></option>
										<?php endforeach; ?>
									</select>
								</div>
							</div>
							</div>
							<div class="col-12 col-md-3 col-xl-auto d-flex align-items-end gap-2">
								<div class="flex-grow-1"><?php echo ds_boton_buscar(); ?></div>
								<?php if ($f['q'] !== '' || $filtrosExtra): ?>
									<a href="<?php echo $h(APP_URL . 'empleadoAsistencias/?' . http_build_query(['desde' => $f['desde'], 'hasta' => $f['hasta']])); ?>" class="btn btn-outline-secondary" title="Quitar los filtros">
										<i class="fas fa-eraser" aria-hidden="true"></i><span class="visually-hidden">Quitar los filtros</span>
									</a>
								<?php endif; ?>
							</div>
						</div>
					</div>
				</form>

				<?php if ($f['recortado']): ?>
					<div class="alert alert-info py-2"><i class="fas fa-info-circle me-1" aria-hidden="true"></i>El periodo se limitó a <?php echo reporteController::ASIS_MAX_DIAS; ?> días: desde el <?php echo $fechaCorta($f['desde']); ?>.</div>
				<?php endif; ?>

				<!-- =================== Hoy =================== -->
				<?php if ($jornadasHoy): $rh = $resumen['hoy']; ?>
				<div class="card mb-3 asis-hoy">
					<div class="card-header">
						<h3 class="card-title"><i class="fas fa-calendar-day me-2" aria-hidden="true"></i>Hoy, <?php echo $DIAS[(int)date('N')] . ' ' . date('d/m'); ?></h3>
						<span class="ms-auto small text-body-secondary"><?php echo $rh['marcaron']; ?> de <?php echo $plural($rh['conClase'], 'con clase', 'con clase'); ?> ya marcaron · <?php echo date('H:i'); ?></span>
					</div>
					<ul class="list-group list-group-flush">
						<?php foreach ($jornadasHoy as $x): $j = $x['hoy']; [$txt, $cls] = reporteController::estadoJornada($j); ?>
							<li class="list-group-item asis-hoy__item">
								<div class="min-w-0">
									<a class="fw-semibold" href="<?php echo $h($enlace('empleadoAsistenciasDetalle/' . (int)$x['empleado_id'] . '/')); ?>"><?php echo $h($x['empleado_nombre']); ?></a>
									<div class="small text-body-secondary">
										<i class="far fa-clock" aria-hidden="true"></i> <?php echo $h($j['ini'] . '–' . $j['fin']); ?>
										<?php $lug = array_unique(array_merge(...array_column($j['clases'], 'lugares'))); if ($lug): ?> · <?php echo $h(implode(', ', $lug)); ?><?php endif; ?>
									</div>
								</div>
								<div class="asis-hoy__marca">
									<span class="badge <?php echo $cls; ?>"><?php echo $h($txt); ?></span>
									<?php if ($j['entrada'] !== null): ?>
										<span class="small text-body-secondary text-nowrap"><i class="fas fa-right-to-bracket" aria-hidden="true"></i> <?php echo $h($j['entrada']); ?>
										<?php if ($j['salida'] !== null && !$j['enCurso']): ?> · <i class="fas fa-right-from-bracket" aria-hidden="true"></i> <?php echo $h($j['salida']); ?><?php elseif ($j['enCurso']): ?> · en la escuela<?php endif; ?></span>
									<?php endif; ?>
								</div>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
				<?php endif; ?>

				<!-- =================== Resumen del periodo =================== -->
				<?php $r = $resumen; ?>
				<div class="asis-kpis mb-3" aria-label="Resumen del periodo">
					<div class="asis-kpi asis-kpi--total">
						<span class="asis-kpi__et">Cumplimiento</span>
						<strong class="asis-kpi__val"><?php echo $r['cumplimiento'] === null ? '—' : $r['cumplimiento'] . ' %'; ?></strong>
						<span class="asis-kpi__nota"><?php echo $r['asistidos']; ?> de <?php echo $plural($r['programados'], 'día con clase', 'días con clase'); ?></span>
					</div>
					<button type="button" class="asis-kpi asis-kpi--falta" data-filtro-ir="faltas" <?php echo $r['faltas'] ? '' : 'disabled'; ?>>
						<span class="asis-kpi__et">Faltas</span>
						<strong class="asis-kpi__val"><?php echo $r['faltas']; ?></strong>
						<span class="asis-kpi__nota"><?php echo $plural($r['conFaltas'], 'empleado', 'empleados'); ?></span>
					</button>
					<button type="button" class="asis-kpi asis-kpi--atraso" data-filtro-ir="atrasos" <?php echo $r['atrasos'] ? '' : 'disabled'; ?>>
						<span class="asis-kpi__et">Atrasos</span>
						<strong class="asis-kpi__val"><?php echo $r['atrasos']; ?></strong>
						<span class="asis-kpi__nota"><?php echo $r['atrasos'] ? 'promedio ' . reporteController::minutosTexto($r['promAtraso']) : 'más de ' . $f['tol'] . ' min tarde'; ?></span>
					</button>
					<button type="button" class="asis-kpi asis-kpi--aviso" data-filtro-ir="sinsalida" <?php echo $r['sinSalida'] ? '' : 'disabled'; ?>>
						<span class="asis-kpi__et">Sin salida</span>
						<strong class="asis-kpi__val"><?php echo $r['sinSalida']; ?></strong>
						<span class="asis-kpi__nota">entradas sin cerrar</span>
					</button>
					<div class="asis-kpi">
						<span class="asis-kpi__et">Horas registradas</span>
						<strong class="asis-kpi__val"><?php echo reporteController::minutosTexto($r['minutos']); ?></strong>
						<span class="asis-kpi__nota">de entrada a salida</span>
					</div>
					<div class="asis-kpi">
						<span class="asis-kpi__et">Puntualidad</span>
						<strong class="asis-kpi__val"><?php echo $r['puntualidad'] === null ? '—' : $r['puntualidad'] . ' %'; ?></strong>
						<span class="asis-kpi__nota">de los días que asistieron</span>
					</div>
				</div>

				<!-- =================== Empleados =================== -->
				<div class="card ds-crud__lista" id="asisLista">
					<div class="card-header">
						<h3 class="card-title">
							<i class="fas fa-user-clock me-2" aria-hidden="true"></i><?php echo $h(ucfirst($periodoTexto)); ?>
							<span class="badge text-bg-secondary ms-1"><?php echo count($filas); ?></span>
						</h3>
					</div>
					<div class="card-body">
						<div class="asis-chips mb-2" role="group" aria-label="Mostrar">
							<button type="button" class="btn btn-sm btn-primary" data-filtro="" aria-pressed="true">Todos <span class="badge text-bg-light ms-1"><?php echo count($filas); ?></span></button>
							<button type="button" class="btn btn-sm btn-outline-danger" data-filtro="faltas" aria-pressed="false">Con faltas <span class="badge text-bg-light ms-1"><?php echo $r['conFaltas']; ?></span></button>
							<button type="button" class="btn btn-sm btn-outline-warning" data-filtro="atrasos" aria-pressed="false">Con atrasos <span class="badge text-bg-light ms-1"><?php echo $r['conAtrasos']; ?></span></button>
							<button type="button" class="btn btn-sm btn-outline-secondary" data-filtro="sinsalida" aria-pressed="false">Sin salida <span class="badge text-bg-light ms-1"><?php echo $r['conSinSalida']; ?></span></button>
							<?php if ($r['sinHorario']): ?>
							<button type="button" class="btn btn-sm btn-outline-info" data-filtro="sinhorario" aria-pressed="false">Sin horario <span class="badge text-bg-light ms-1"><?php echo $r['sinHorario']; ?></span></button>
							<?php endif; ?>
						</div>

						<table id="asisTabla" class="table table-hover align-middle ds-crud__tabla" style="width:100%">
							<thead>
								<tr>
									<th>Empleado</th>
									<th class="text-center">Cumplimiento</th>
									<th>Días con clase</th>
									<th class="text-center">Faltas</th>
									<th class="text-center">Atrasos</th>
									<th class="text-center">Sin salida</th>
									<th class="text-center">Horas</th>
									<th class="ds-col-opcional">Última marcación</th>
									<th class="no-exportar"><span class="visually-hidden">Acciones</span></th>
								</tr>
							</thead>
							<tbody>
							<?php foreach ($filas as $x):
								$e = $x['r'];
								$pct = $e['cumplimiento'];
								$pctClase = $pct === null ? 'asis-pct--nd' : ($pct >= 90 ? 'asis-pct--ok' : ($pct >= 70 ? 'asis-pct--medio' : 'asis-pct--bajo'));
								$detalle = $enlace('empleadoAsistenciasDetalle/' . (int)$x['empleado_id'] . '/');
								$meta = array_filter([$x['tipo'], $x['sede_nombre'], $x['empleado_estado'] === 'I' ? 'Inactivo' : '']);
							?>
								<tr data-faltas="<?php echo $e['faltas']; ?>" data-atrasos="<?php echo $e['atrasos']; ?>" data-sinsalida="<?php echo $e['sinSalida']; ?>" data-horario="<?php echo $x['conHorario'] ? 1 : 0; ?>">
									<td class="ds-ficha__principal" data-exportar="<?php echo $h($x['empleado_nombre']); ?>">
										<div class="ds-ficha__nombre"><?php echo $h($x['empleado_nombre']); ?></div>
										<div class="ds-ficha__meta"><?php echo $h(implode(' · ', $meta)); ?></div>
										<?php if ($x['hoy'] && ($x['hoy']['clases'] || $x['hoy']['marcas'])): [$txt, $cls] = reporteController::estadoJornada($x['hoy']); ?>
											<div class="asis-hoy-linea"><span class="text-body-secondary">Hoy:</span> <span class="badge <?php echo $cls; ?>"><?php echo $h($txt); ?></span><?php if ($x['hoy']['entrada'] !== null): ?> <span class="small text-body-secondary"><?php echo $h($x['hoy']['entrada']); ?></span><?php endif; ?></div>
										<?php endif; ?>
									</td>
									<td class="ds-ficha__estado text-center" data-order="<?php echo $pct ?? -1; ?>" data-exportar="<?php echo $pct === null ? '' : $pct . ' %'; ?>">
										<span class="asis-pct <?php echo $pctClase; ?>" title="Días con clase en que marcó entrada"><?php echo $pct === null ? ($x['conHorario'] ? '—' : 'Sin horario') : $pct . ' %'; ?></span>
									</td>
									<td class="ds-ficha__dato asis-dias" data-order="<?php echo $e['programados']; ?>" data-exportar="<?php echo $e['asistidos'] . ' de ' . $e['programados']; ?>">
										<?php if ($e['programados']): ?>
											<div class="d-flex justify-content-between small"><span><?php echo $e['asistidos']; ?> de <?php echo $plural($e['programados'], 'día', 'días'); ?></span>
												<?php if ($e['extras']): ?><span class="text-body-secondary" title="Días que marcó sin tener clase">+<?php echo $e['extras']; ?> sin clase</span><?php endif; ?></div>
											<div class="progress asis-barra" role="progressbar" aria-label="Cumplimiento" aria-valuenow="<?php echo (int)$pct; ?>" aria-valuemin="0" aria-valuemax="100">
												<div class="progress-bar <?php echo $pct >= 90 ? 'bg-success' : ($pct >= 70 ? 'bg-warning' : 'bg-danger'); ?>" style="width: <?php echo (int)$pct; ?>%"></div>
											</div>
										<?php else: ?>
											<span class="small text-body-secondary"><?php echo $x['conHorario'] ? 'Sin clases en el periodo' : 'No tiene clases asignadas'; ?><?php echo $e['marcados'] ? ' · marcó ' . $plural($e['marcados'], 'día', 'días') : ''; ?></span>
										<?php endif; ?>
									</td>
									<td class="asis-mini text-center<?php echo $e['faltas'] ? ' asis-mini--falta' : ''; ?>" data-order="<?php echo $e['faltas']; ?>" data-exportar="<?php echo $e['faltas']; ?>">
										<span class="asis-mini__n"><?php echo $e['faltas']; ?></span><span class="asis-mini__et">Faltas</span>
									</td>
									<td class="asis-mini text-center<?php echo $e['atrasos'] ? ' asis-mini--atraso' : ''; ?>" data-order="<?php echo $e['atrasos']; ?>" data-exportar="<?php echo $e['atrasos'] . ($e['atrasos'] ? ' (prom. ' . $e['promAtraso'] . ' min)' : ''); ?>">
										<span class="asis-mini__n"><?php echo $e['atrasos']; ?></span><span class="asis-mini__et">Atrasos</span>
										<?php if ($e['atrasos']): ?><span class="asis-mini__sub">~<?php echo $e['promAtraso']; ?> min</span><?php endif; ?>
									</td>
									<td class="asis-mini text-center<?php echo $e['sinSalida'] ? ' asis-mini--aviso' : ''; ?>" data-order="<?php echo $e['sinSalida']; ?>" data-exportar="<?php echo $e['sinSalida']; ?>">
										<span class="asis-mini__n"><?php echo $e['sinSalida']; ?></span><span class="asis-mini__et">Sin salida</span>
									</td>
									<td class="asis-mini text-center" data-order="<?php echo $e['minutos']; ?>" data-exportar="<?php echo $h(reporteController::minutosTexto($e['minutos'])); ?>">
										<span class="asis-mini__n"><?php echo intdiv($e['minutos'], 60); ?><small>h</small><?php echo $e['minutos'] % 60 ? str_pad((string)($e['minutos'] % 60), 2, '0', STR_PAD_LEFT) : ''; ?></span><span class="asis-mini__et">Horas</span>
									</td>
									<td class="ds-ficha__dato ds-col-opcional" data-etiqueta="Última marcación" data-order="<?php echo $h($x['ultima'] ?? ''); ?>" data-exportar="<?php echo $x['ultima'] ? date('d/m/Y H:i', strtotime($x['ultima'])) : ''; ?>">
										<?php echo $x['ultima'] ? date('d/m/Y H:i', strtotime($x['ultima'])) : '<span class="text-body-secondary">Nunca</span>'; ?>
									</td>
									<td class="ds-ficha__acciones no-exportar">
										<div class="ds-ficha__botones">
											<a href="<?php echo $h($detalle); ?>" class="btn btn-sm btn-primary asis-ver"><i class="fas fa-list-check me-2" aria-hidden="true"></i>Ver jornadas</a>
										</div>
									</td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						<p class="small text-body-secondary mt-3 mb-0">
							<i class="fas fa-circle-info me-1" aria-hidden="true"></i>
							Falta: día con clase sin entrada. Atraso: entrada más de <?php echo $f['tol']; ?> min después del inicio de su primera clase.
							Se compara con el horario vigente; no considera feriados ni permisos.
						</p>
					</div>
				</div>

			</div>
		</section>
      </div>

      <?php require_once "app/views/inc/footer.php"; ?>
    </div>

	<script src="<?php echo APP_URL; ?>app/views/dist/plugins/jquery/jquery.min.js"></script>
	<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/overlayscrollbars/js/overlayscrollbars.browser.es6.min.js"></script>
	<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/bootstrap5/js/bootstrap.bundle.min.js"></script>
	<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/datatables2/js/dataTables.min.js"></script>
	<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/datatables2/js/dataTables.bootstrap5.min.js"></script>
	<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/datatables2/js/dataTables.buttons.min.js"></script>
	<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/datatables2/js/buttons.bootstrap5.min.js"></script>
	<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/datatables2/js/buttons.html5.min.js"></script>
	<script src="<?php echo ds_recurso('ds_core/assets/js/exportar.js'); ?>"></script>
	<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/datatables2/js/buttons.print.min.js"></script>
	<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/adminlte4/js/adminlte.min.js"></script>
	<script src="<?php echo ds_recurso('ds_futbol/app/views/dist/js/ajax.js'); ?>" ></script>
	<script src="<?php echo ds_recurso('ds_futbol/app/views/dist/js/main.js'); ?>" ></script>
	<script src="<?php echo APP_URL; ?>app/views/dist/js/sweetalert2.all.min.js" ></script>

	<script>
	document.addEventListener('DOMContentLoaded', function () {
		/*
		| Sin Responsive: en el teléfono cada empleado es una ficha. El orden
		| inicial es el del servidor (primero quien pide atención). Los botones
		| «Con faltas», «Con atrasos»… filtran lo cargado; Excel e Imprimir
		| exportan lo que se ve, sin la columna del botón.
		*/
		var titulo = <?php echo json_encode('Asistencia de empleados · ' . $periodoTexto, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>;
		var exportar = {
			columns: ':not(.no-exportar)',
			format: { body: function (dato, fila, col, nodo) { return nodo && nodo.dataset.exportar !== undefined ? nodo.dataset.exportar : (nodo ? nodo.textContent.trim().replace(/\s+/g, ' ') : dato); } }
		};
		var filtro = '';
		DataTable.ext.search.push(function (s, d, i) {
			if (s.nTable.id !== 'asisTabla' || !filtro) { return true; }
			var tr = s.aoData[i].nTr;
			if (filtro === 'sinhorario') { return tr.dataset.horario === '0'; }
			return +tr.dataset[filtro] > 0;
		});

		var tabla = new DataTable('#asisTabla', {
			autoWidth: false,
			order: [],
			pageLength: 25,
			lengthMenu: [[25, 50, 100, -1], [25, 50, 100, 'Todos']],
			columnDefs: [{ targets: -1, orderable: false, searchable: false }],
			layout: {
				topStart: { buttons: { dom: { button: { className: 'btn btn-sm' } }, buttons: [
					{ extend: 'excelHtml5', text: '<i class="fas fa-file-excel me-1"></i>Excel', className: 'btn-outline-success', title: titulo, exportOptions: exportar },
					{ extend: 'print', text: '<i class="fas fa-print me-1"></i>Imprimir', className: 'btn-outline-secondary', title: titulo, exportOptions: exportar }
				] } },
				topEnd: 'search',
				bottomStart: 'info',
				bottomEnd: { paging: { firstLast: false } }
			},
			language: {
				emptyTable: <?php echo json_encode($f['q'] !== '' ? 'Ningún empleado coincide con «' . $f['q'] . '»' : 'No hay empleados con clases asignadas ni marcaciones en este periodo', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>,
				info: '_START_ a _END_ de _TOTAL_ empleados',
				infoEmpty: 'Sin empleados',
				infoFiltered: '(de _MAX_)',
				zeroRecords: 'Ningún empleado en este filtro',
				search: '',
				searchPlaceholder: 'Filtrar por nombre…',
				lengthMenu: 'Mostrar _MENU_',
				paginate: { next: 'Siguiente', previous: 'Anterior' }
			}
		});

		var chips = document.querySelectorAll('[data-filtro]');
		function aplicar(valor) {
			filtro = valor;
			chips.forEach(function (b) {
				var on = b.dataset.filtro === valor;
				b.setAttribute('aria-pressed', on ? 'true' : 'false');
				var base = (b.className.match(/btn-(?:outline-)?(primary|danger|warning|secondary|info)/) || [, 'primary'])[1];
				b.classList.remove('btn-' + base, 'btn-outline-' + base);
				b.classList.add(on ? 'btn-' + base : 'btn-outline-' + base);
			});
			tabla.draw();
		}
		chips.forEach(function (b) { b.addEventListener('click', function () { aplicar(b.dataset.filtro); }); });
		document.querySelectorAll('[data-filtro-ir]').forEach(function (k) {
			k.addEventListener('click', function () {
				aplicar(k.dataset.filtroIr);
				document.getElementById('asisLista').scrollIntoView({ behavior: 'smooth', block: 'start' });
			});
		});

		/* Desde y hasta: el uno no puede pasar al otro; la sede y la tolerancia buscan al elegirlas. */
		var desde = document.getElementById('f_desde'), hasta = document.getElementById('f_hasta');
		function limites() { hasta.min = desde.value; desde.max = hasta.value && hasta.value < '<?php echo $hoy; ?>' ? hasta.value : '<?php echo $hoy; ?>'; }
		desde.addEventListener('change', limites); hasta.addEventListener('change', limites); limites();
		['f_sede', 'f_tol'].forEach(function (id) {
			var s = document.getElementById(id);
			if (s) { s.addEventListener('change', function () { s.form.requestSubmit ? s.form.requestSubmit() : s.form.submit(); }); }
		});
	});
	</script>

	<style>
		.asis-filtros__cab { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
		.asis-filtros .form-label { font-size: .8rem; font-weight: 600; color: var(--bs-secondary-color); margin-bottom: .25rem; }
		.asis-filtros__plegar { white-space: nowrap; flex: 0 0 auto; }
		.asis-filtros__plegar[aria-expanded="true"] .fa-chevron-down { transform: rotate(180deg); }
		@media (min-width: 768px) { .asis-filtros__extra { display: contents !important; } }
		.asis-rangos { display: flex; flex-wrap: wrap; gap: .4rem; }

		.asis-hoy .card-header { display: flex; flex-wrap: wrap; align-items: center; gap: .25rem .75rem; }
		.asis-hoy__item { display: flex; justify-content: space-between; align-items: center; gap: .75rem; }
		.asis-hoy__marca { display: flex; flex-direction: column; align-items: flex-end; gap: .2rem; flex: none; }
		.asis-hoy-linea { margin-top: .25rem; font-size: .85rem; }

		.asis-kpis { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: .75rem; }
		.asis-kpi { display: flex; flex-direction: column; align-items: flex-start; gap: .1rem; padding: .8rem 1rem; text-align: left;
		            border-radius: var(--ds-radius-sm, 10px); background: var(--bs-body-bg); border: 1px solid var(--bs-border-color); color: inherit; min-width: 0; }
		button.asis-kpi:not(:disabled):hover { background: var(--bs-tertiary-bg); }
		button.asis-kpi:disabled { opacity: 1; cursor: default; }
		.asis-kpi__et { font-size: .75rem; text-transform: uppercase; letter-spacing: .04em; color: var(--bs-secondary-color); font-weight: 600; }
		.asis-kpi__val { font-size: 1.45rem; line-height: 1.2; font-variant-numeric: tabular-nums; }
		.asis-kpi__nota { font-size: .8rem; color: var(--bs-secondary-color); }
		.asis-kpi--total  { border-top: 3px solid var(--bs-primary); }
		.asis-kpi--falta  { border-top: 3px solid var(--bs-danger); }
		.asis-kpi--atraso { border-top: 3px solid var(--bs-warning); }
		.asis-kpi--aviso  { border-top: 3px solid var(--bs-secondary); }

		.asis-chips { display: flex; flex-wrap: wrap; gap: .4rem; }
		.asis-pct { display: inline-block; min-width: 3.5rem; padding: .2rem .5rem; border-radius: 999px; font-weight: 700; font-variant-numeric: tabular-nums; font-size: .9rem; }
		.asis-pct--ok    { background: var(--bs-success-bg-subtle); color: var(--bs-success-text-emphasis); }
		.asis-pct--medio { background: var(--bs-warning-bg-subtle); color: var(--bs-warning-text-emphasis); }
		.asis-pct--bajo  { background: var(--bs-danger-bg-subtle);  color: var(--bs-danger-text-emphasis); }
		.asis-pct--nd    { background: var(--bs-tertiary-bg); color: var(--bs-secondary-color); font-weight: 500; }
		.asis-dias { min-width: 10rem; }
		.asis-barra { height: .45rem; margin-top: .25rem; }
		.asis-mini__n { font-weight: 600; font-variant-numeric: tabular-nums; }
		.asis-mini__et { display: none; }
		.asis-mini__sub { display: block; font-size: .75rem; color: var(--bs-secondary-color); }
		.asis-mini--falta .asis-mini__n { color: var(--bs-danger-text-emphasis); }
		.asis-mini--atraso .asis-mini__n { color: var(--bs-warning-text-emphasis); }
		.asis-mini--aviso .asis-mini__n { color: var(--bs-secondary-text-emphasis); }
		#asisLista .dt-buttons .btn { margin-right: .35rem; }
		.asis-ver { white-space: nowrap; }

		@media (max-width: 1199.98px) { .asis-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
		@media (max-width: 991.98px) {
			/* Ficha: nombre y porcentaje arriba, la barra de días, cuatro
			   cifras en una fila y el botón abajo. */
			#asisTabla > tbody > tr { grid-template-columns: repeat(4, minmax(0, 1fr)); }
			#asisTabla td.ds-ficha__principal { grid-column: 1 / 4; grid-row: 1; }
			#asisTabla td.ds-ficha__estado { grid-column: 4; grid-row: 1; justify-self: end; }
			#asisTabla td.asis-dias { grid-column: 1 / -1; margin: .35rem 0 .15rem; }
			#asisTabla td.asis-mini { grid-column: auto; text-align: center !important; padding: .4rem .2rem !important;
			                          background: var(--bs-tertiary-bg) !important; border-radius: var(--bs-border-radius); }
			#asisTabla .asis-mini__et { display: block; font-size: .7rem; color: var(--bs-secondary-color); text-transform: uppercase; letter-spacing: .03em; }
			#asisTabla .asis-mini__n { font-size: 1.1rem; }
			#asisTabla .asis-mini__sub { font-size: .7rem; }
			#asisTabla td.ds-ficha__dato:not(.asis-dias) { grid-column: 1 / -1; }
			#asisTabla td.ds-ficha__acciones { grid-column: 1 / -1; }
			#asisTabla .asis-ver { flex: 1; min-height: 2.75rem; display: inline-flex; align-items: center; justify-content: center; }
			/* DataTables alinea a la derecha las columnas que detecta como fecha o número. */
			#asisTabla td.ds-ficha__principal, #asisTabla td.ds-ficha__dato { text-align: left !important; }
			#asisLista .dt-buttons { justify-content: center; }
		}
		@media (max-width: 767.98px) {
			.asis-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; }
			.asis-kpi { padding: .65rem .8rem; }
			.asis-kpi__val { font-size: 1.2rem; }
			.asis-rangos .btn, .asis-chips .btn { min-height: 2.5rem; display: inline-flex; align-items: center; }
			.asis-rangos { flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; }
			.asis-rangos .btn { flex: none; }
			.asis-chips { flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; padding-bottom: .15rem; }
			.asis-chips .btn { flex: none; }
			#asisLista .card-header .card-title { font-size: 1rem; }
		}
	</style>
  </body>
</html>
