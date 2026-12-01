<?php
/*
| Fútbol › Empleados › Asistencia de empleados › Jornadas de un empleado
| (rediseño 2026-12-01)
|
| /empleadoAsistenciasDetalle/{empleado}/?desde=&hasta=&tol=
|
| Una ficha por día con clase o con marcaciones, la más reciente primero:
| clases programadas, entrada y salida (con el enlace al mapa de cada
| marcación), horas, y cómo quedó (puntual, atraso, falta, sin salida,
| salida anticipada, sin clase). Arriba, las cifras del periodo, su
| horario semanal y el contacto para hacer el seguimiento.
|
| ANTES: llegaba por POST desde el reporte en otra pestaña («Regresar»
| cerraba la pestaña), mostraba sólo la lista de marcaciones y abría el
| empleado que llegara en el POST aunque fuera de otra sede. Ahora el id
| va en la ruta y reporteController::asistenciaEmpleado sólo lo abre si
| es de una sede de la sesión; si no, vuelve al reporte.
*/
use app\controllers\reporteController;
$insDetalle = new reporteController();

$h = static fn($v) => htmlspecialchars(html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');

/* Enlaces antiguos (formulario POST del reporte anterior): empleado_id, fecha_inicio, fecha_fin. */
$empleadoId = (int)($url[1] ?? 0);
$entrada = $_GET;
if ($empleadoId <= 0 && ctype_digit((string)($_POST['empleado_id'] ?? ''))) {
	$empleadoId = (int)$_POST['empleado_id'];
	$entrada = ['desde' => $_POST['fecha_inicio'] ?? '', 'hasta' => $_POST['fecha_fin'] ?? ''];
}
$f = $insDetalle->criteriosAsistenciaEmpleados($entrada);
$datos = $insDetalle->asistenciaEmpleado($empleadoId, $f);
if ($datos === null) {
	header('Location: ' . APP_URL . 'empleadoAsistencias/');
	exit();
}
$emp = $datos['empleado'];
$r   = $datos['resumen'];
$hoy = date('Y-m-d');

$DIAS  = [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'];
$CORTO = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'];
$fechaCorta = static fn(string $d) => date('d/m/Y', strtotime($d));
$plural = static fn(int $n, string $uno, string $varios) => $n . ' ' . ($n === 1 ? $uno : $varios);
$mapa = static fn(array $m) => 'https://www.google.com/maps?q=' . sprintf('%.6F,%.6F', $m['lat'], $m['lng']);

$base = 'empleadoAsistenciasDetalle/' . (int)$emp['empleado_id'] . '/';
$enlace = static function (string $vista, array $cambios = []) use ($f): string {
	$p = array_merge(['desde' => $f['desde'], 'hasta' => $f['hasta'], 'tol' => $f['tol'] === 10 ? '' : $f['tol']], $cambios);
	$p = array_filter($p, static fn($v) => $v !== '' && $v !== null);
	return APP_URL . $vista . ($p ? '?' . http_build_query($p) : '');
};
$volver = $enlace('empleadoAsistencias/', ['sede' => (int)($_GET['sede'] ?? 0) ?: '', 'q' => trim(mb_substr((string)($_GET['q'] ?? ''), 0, 80))]);

$lunes = date('Y-m-d', strtotime('monday this week'));
$rangos = [
	'Esta semana'  => [$lunes, $hoy],
	'Este mes'     => [date('Y-m-01'), $hoy],
	'Mes anterior' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
	'Últimos 90 días' => [date('Y-m-d', strtotime('-89 days')), $hoy],
];
$periodoTexto = $fechaCorta($f['desde']) . ' al ' . $fechaCorta($f['hasta']);

$cuenta = ['falta' => 0, 'atraso' => 0, 'sinsalida' => 0, 'extra' => 0];
foreach ($datos['dias'] as $d) {
	if (isset($cuenta[$d['estado']])) { $cuenta[$d['estado']]++; }
	if ($d['sinSalida']) { $cuenta['sinsalida']++; }
}

/* La cabecera es comun a todas las vistas: ds_futbol/app/views/inc/cabecera.php */
$tituloVista = 'Asistencia de ' . html_entity_decode((string)$emp['empleado_nombre'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
$tituloVista = htmlspecialchars($tituloVista, ENT_QUOTES, 'UTF-8');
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
				<a href="<?php echo $h($volver); ?>" class="btn btn-sm btn-link px-0 mb-1"><i class="fas fa-arrow-left me-1" aria-hidden="true"></i>Asistencia de empleados</a>
				<div class="jor-cab">
					<div class="jor-cab__avatar" aria-hidden="true"><?php echo $h(mb_strtoupper(mb_substr(html_entity_decode((string)$emp['empleado_nombre'], ENT_QUOTES | ENT_HTML5, 'UTF-8'), 0, 1))); ?></div>
					<div class="min-w-0 flex-grow-1">
						<h4 class="m-0 text-break"><?php echo $h($emp['empleado_nombre']); ?></h4>
						<div class="small text-body-secondary">
							<?php echo $h(implode(' · ', array_filter([$emp['tipo'], $emp['sede_nombre'], $emp['empleado_identificacion']]))); ?>
							<?php if ($emp['empleado_estado'] === 'I'): ?><span class="badge text-bg-secondary ms-1">Inactivo</span><?php endif; ?>
						</div>
					</div>
					<?php echo ds_botones_contacto($emp['empleado_celular'] ?? ''); ?>
				</div>
			</div>
		</div>

		<section class="app-content">
			<div class="container-fluid ds-crud">

				<!-- =================== Periodo =================== -->
				<form method="GET" action="<?php echo APP_URL . $base; ?>" autocomplete="off" class="card mb-3 asis-filtros">
					<div class="card-body pb-2">
						<div class="asis-rangos mb-3" role="group" aria-label="Periodos rápidos">
							<?php foreach ($rangos as $texto => [$d, $hst]): $activo = $f['desde'] === $d && $f['hasta'] === $hst; ?>
								<a href="<?php echo $h($enlace($base, ['desde' => $d, 'hasta' => $hst])); ?>"
								   class="btn btn-sm <?php echo $activo ? 'btn-primary' : 'btn-outline-primary'; ?>"<?php echo $activo ? ' aria-current="true"' : ''; ?>><?php echo $texto; ?></a>
							<?php endforeach; ?>
						</div>
						<div class="row g-2 g-md-3">
							<div class="col-6 col-md-3">
								<label for="f_desde" class="form-label">Desde</label>
								<input type="date" class="form-control" id="f_desde" name="desde" value="<?php echo $h($f['desde']); ?>" max="<?php echo $hoy; ?>" required>
							</div>
							<div class="col-6 col-md-3">
								<label for="f_hasta" class="form-label">Hasta</label>
								<input type="date" class="form-control" id="f_hasta" name="hasta" value="<?php echo $h($f['hasta']); ?>" required>
							</div>
							<div class="col-7 col-md-3">
								<label for="f_tol" class="form-label">Tolerancia de llegada</label>
								<select class="form-select" id="f_tol" name="tol">
									<?php foreach (reporteController::ASIS_TOLERANCIAS as $t): ?>
										<option value="<?php echo $t; ?>" <?php echo $t === $f['tol'] ? 'selected' : ''; ?>><?php echo $t === 0 ? 'Sin tolerancia' : $t . ' minutos'; ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="col-5 col-md-3 d-flex align-items-end"><div class="w-100 mb-0"><?php echo ds_boton_buscar('Ver'); ?></div></div>
						</div>
					</div>
				</form>

				<?php if ($f['recortado']): ?>
					<div class="alert alert-info py-2"><i class="fas fa-info-circle me-1" aria-hidden="true"></i>El periodo se limitó a <?php echo reporteController::ASIS_MAX_DIAS; ?> días: desde el <?php echo $fechaCorta($f['desde']); ?>.</div>
				<?php endif; ?>

				<!-- =================== Cifras =================== -->
				<div class="asis-kpis mb-3" aria-label="Resumen del periodo">
					<div class="asis-kpi asis-kpi--total">
						<span class="asis-kpi__et">Cumplimiento</span>
						<strong class="asis-kpi__val"><?php echo $r['cumplimiento'] === null ? '—' : $r['cumplimiento'] . ' %'; ?></strong>
						<span class="asis-kpi__nota"><?php echo $r['asistidos']; ?> de <?php echo $plural($r['programados'], 'día con clase', 'días con clase'); ?></span>
					</div>
					<button type="button" class="asis-kpi asis-kpi--falta" data-filtro-ir="falta" <?php echo $r['faltas'] ? '' : 'disabled'; ?>>
						<span class="asis-kpi__et">Faltas</span>
						<strong class="asis-kpi__val"><?php echo $r['faltas']; ?></strong>
						<span class="asis-kpi__nota">días con clase sin entrada</span>
					</button>
					<button type="button" class="asis-kpi asis-kpi--atraso" data-filtro-ir="atraso" <?php echo $r['atrasos'] ? '' : 'disabled'; ?>>
						<span class="asis-kpi__et">Atrasos</span>
						<strong class="asis-kpi__val"><?php echo $r['atrasos']; ?></strong>
						<span class="asis-kpi__nota"><?php echo $r['atrasos'] ? reporteController::minutosTexto($r['minAtraso']) . ' en total' : 'tolerancia ' . $f['tol'] . ' min'; ?></span>
					</button>
					<div class="asis-kpi">
						<span class="asis-kpi__et">Puntualidad</span>
						<strong class="asis-kpi__val"><?php echo $r['puntualidad'] === null ? '—' : $r['puntualidad'] . ' %'; ?></strong>
						<span class="asis-kpi__nota"><?php echo $plural($r['puntuales'], 'día a tiempo', 'días a tiempo'); ?></span>
					</div>
					<button type="button" class="asis-kpi asis-kpi--aviso" data-filtro-ir="sinsalida" <?php echo $r['sinSalida'] ? '' : 'disabled'; ?>>
						<span class="asis-kpi__et">Sin salida</span>
						<strong class="asis-kpi__val"><?php echo $r['sinSalida']; ?></strong>
						<span class="asis-kpi__nota"><?php echo $r['anticipadas'] ? $plural($r['anticipadas'], 'salida anticipada', 'salidas anticipadas') : 'entradas sin cerrar'; ?></span>
					</button>
					<div class="asis-kpi">
						<span class="asis-kpi__et">Horas registradas</span>
						<strong class="asis-kpi__val"><?php echo reporteController::minutosTexto($r['minutos']); ?></strong>
						<span class="asis-kpi__nota"><?php echo $r['extras'] ? '+' . $plural($r['extras'], 'día sin clase', 'días sin clase') : 'de entrada a salida'; ?></span>
					</div>
				</div>

				<!-- =================== Horario semanal =================== -->
				<div class="card mb-3">
					<div class="card-header"><h3 class="card-title"><i class="far fa-calendar me-2" aria-hidden="true"></i>Horario de clases vigente</h3></div>
					<div class="card-body">
						<?php if (!$datos['horario']): ?>
							<span class="text-body-secondary">No tiene clases asignadas en los horarios activos.</span>
						<?php else: ?>
							<div class="jor-semana">
								<?php foreach ($datos['horario'] as $dia => $clases): ?>
									<div class="jor-semana__dia<?php echo $dia === (int)date('N') ? ' is-hoy' : ''; ?>">
										<div class="jor-semana__nombre"><?php echo $CORTO[$dia]; ?></div>
										<?php foreach ($clases as $c): ?>
											<div class="jor-semana__clase">
												<strong><?php echo $h($c['ini'] . '–' . $c['fin']); ?></strong>
												<?php if ($c['lugares']): ?><span><?php echo $h(implode(', ', $c['lugares'])); ?></span><?php endif; ?>
											</div>
										<?php endforeach; ?>
									</div>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
					</div>
				</div>

				<!-- =================== Jornadas =================== -->
				<div class="card ds-crud__lista" id="asisLista">
					<div class="card-header">
						<h3 class="card-title"><i class="fas fa-list-check me-2" aria-hidden="true"></i>Jornadas del <?php echo $periodoTexto; ?></h3>
					</div>
					<div class="card-body">
						<div class="asis-chips mb-2" role="group" aria-label="Mostrar">
							<button type="button" class="btn btn-sm btn-primary" data-filtro="" aria-pressed="true">Todas <span class="badge text-bg-light ms-1"><?php echo count($datos['dias']); ?></span></button>
							<button type="button" class="btn btn-sm btn-outline-danger" data-filtro="falta" aria-pressed="false">Faltas <span class="badge text-bg-light ms-1"><?php echo $cuenta['falta']; ?></span></button>
							<button type="button" class="btn btn-sm btn-outline-warning" data-filtro="atraso" aria-pressed="false">Atrasos <span class="badge text-bg-light ms-1"><?php echo $cuenta['atraso']; ?></span></button>
							<button type="button" class="btn btn-sm btn-outline-secondary" data-filtro="sinsalida" aria-pressed="false">Sin salida <span class="badge text-bg-light ms-1"><?php echo $cuenta['sinsalida']; ?></span></button>
							<?php if ($cuenta['extra']): ?>
							<button type="button" class="btn btn-sm btn-outline-info" data-filtro="extra" aria-pressed="false">Sin clase <span class="badge text-bg-light ms-1"><?php echo $cuenta['extra']; ?></span></button>
							<?php endif; ?>
						</div>

						<table id="asisTabla" class="table table-hover align-middle ds-crud__tabla" style="width:100%">
							<thead>
								<tr>
									<th>Día</th>
									<th class="text-center">Estado</th>
									<th>Entrada</th>
									<th>Salida</th>
									<th class="text-center">Horas</th>
									<th class="no-exportar">Ubicación</th>
								</tr>
							</thead>
							<tbody>
							<?php foreach ($datos['dias'] as $d):
								[$txt, $cls] = reporteController::estadoJornada($d);
								$clasesTxt = implode(' · ', array_map(static fn($c) => $c['ini'] . '–' . $c['fin'] . ($c['lugares'] ? ' ' . implode(', ', $c['lugares']) : ''), $d['clases']));
								$entradaTxt = $d['entrada'] ?? '';
								$salidaTxt  = $d['enCurso'] ? 'en la escuela' : ($d['sinSalida'] && $d['salida'] === null ? 'sin salida' : ($d['salida'] ?? ''));
							?>
								<tr data-estado="<?php echo $d['estado']; ?>" data-sinsalida="<?php echo $d['sinSalida'] ? 1 : 0; ?>" class="<?php echo $d['fecha'] === $hoy ? 'jor-hoy' : ''; ?>">
									<td class="ds-ficha__principal" data-order="<?php echo $d['fecha']; ?>" data-exportar="<?php echo $h($fechaCorta($d['fecha']) . ' ' . $DIAS[$d['dia']] . ($clasesTxt !== '' ? ' — ' . $clasesTxt : '')); ?>">
										<div class="ds-ficha__nombre"><?php echo ucfirst($DIAS[$d['dia']]); ?> <?php echo date('d/m/Y', strtotime($d['fecha'])); ?><?php if ($d['fecha'] === $hoy): ?> <span class="badge text-bg-primary">Hoy</span><?php endif; ?></div>
										<div class="ds-ficha__meta"><?php if ($d['clases']): ?><i class="far fa-clock" aria-hidden="true"></i> <?php echo $h($clasesTxt); ?><?php else: ?>Sin clase programada<?php endif; ?></div>
									</td>
									<td class="ds-ficha__estado text-center" data-exportar="<?php echo $h($txt . ($d['sinSalida'] ? ' · sin salida' : '') . ($d['anticipada'] ? ' · salió ' . $d['anticipada'] . ' min antes' : '')); ?>">
										<span class="badge <?php echo $cls; ?>"><?php echo $h($txt); ?></span>
										<?php if ($d['sinSalida']): ?><span class="badge text-bg-secondary d-block mt-1">Sin salida</span><?php endif; ?>
										<?php if ($d['anticipada']): ?><span class="badge text-bg-warning-subtle text-warning-emphasis border border-warning-subtle d-block mt-1" title="Salió antes del fin de su última clase (<?php echo $h($d['fin']); ?>)">Salió <?php echo reporteController::minutosTexto($d['anticipada']); ?> antes</span><?php endif; ?>
									</td>
									<td class="jor-hora" data-exportar="<?php echo $h($entradaTxt); ?>">
										<span class="jor-hora__et">Entrada</span>
										<strong><?php echo $d['entrada'] !== null ? $h($d['entrada']) : '—'; ?></strong>
										<?php if ($d['atraso']): ?><span class="jor-hora__sub text-warning-emphasis">+<?php echo $d['atraso']; ?> min</span><?php elseif ($d['ini'] && $d['entrada'] !== null): ?><span class="jor-hora__sub">clase <?php echo $h($d['ini']); ?></span><?php endif; ?>
									</td>
									<td class="jor-hora" data-exportar="<?php echo $h($salidaTxt); ?>">
										<span class="jor-hora__et">Salida</span>
										<strong><?php echo $d['salida'] !== null && !$d['enCurso'] ? $h($d['salida']) : '—'; ?></strong>
										<?php if ($d['enCurso']): ?><span class="jor-hora__sub text-success-emphasis">en la escuela</span><?php elseif ($d['fin'] && $d['salida'] !== null): ?><span class="jor-hora__sub">fin <?php echo $h($d['fin']); ?></span><?php endif; ?>
									</td>
									<td class="jor-hora text-center" data-order="<?php echo (int)$d['minutos']; ?>" data-exportar="<?php echo $h($d['minutos'] === null ? '' : reporteController::minutosTexto($d['minutos'])); ?>">
										<span class="jor-hora__et">Horas</span>
										<strong><?php echo $h(reporteController::minutosTexto($d['minutos'])); ?></strong>
									</td>
									<td class="ds-ficha__acciones no-exportar">
										<?php if ($d['marcas']): ?>
										<div class="jor-marcas">
											<?php foreach ($d['marcas'] as $m): ?>
												<a href="<?php echo $h($mapa($m)); ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" title="Ver en el mapa dónde marcó la <?php echo $m['tipo'] === 'E' ? 'entrada' : 'salida'; ?>">
													<i class="fas fa-location-dot me-1" aria-hidden="true"></i><?php echo $m['tipo'] === 'E' ? 'Entrada' : 'Salida'; ?> <?php echo $h($m['hora']); ?>
												</a>
											<?php endforeach; ?>
										</div>
										<?php else: ?>
											<span class="small text-body-secondary">Sin marcaciones</span>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						<p class="small text-body-secondary mt-3 mb-0">
							<i class="fas fa-circle-info me-1" aria-hidden="true"></i>
							Se compara con el horario vigente; no considera feriados ni permisos. Atraso: entrada más de <?php echo $f['tol']; ?> min después del inicio de su primera clase del día.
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
		var titulo = <?php echo json_encode(html_entity_decode((string)$emp['empleado_nombre'], ENT_QUOTES | ENT_HTML5, 'UTF-8') . ' · asistencia del ' . $periodoTexto, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>;
		var organizacion = <?php echo json_encode(html_entity_decode(ds_nombre_organizacion_may(0), ENT_QUOTES | ENT_HTML5, 'UTF-8'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>;
		var exportar = {
			columns: ':not(.no-exportar)',
			format: { body: function (dato, fila, col, nodo) { return nodo && nodo.dataset.exportar !== undefined ? nodo.dataset.exportar : dato; } }
		};
		var filtro = '';
		DataTable.ext.search.push(function (s, d, i) {
			if (s.nTable.id !== 'asisTabla' || !filtro) { return true; }
			var tr = s.aoData[i].nTr;
			return filtro === 'sinsalida' ? tr.dataset.sinsalida === '1' : tr.dataset.estado === filtro;
		});

		var tabla = new DataTable('#asisTabla', {
			autoWidth: false,
			order: [[0, 'desc']],
			paging: false,
			searching: true,
			columnDefs: [{ targets: [1, 2, 3, 5], orderable: false }],
			layout: {
				topStart: { buttons: { dom: { button: { className: 'btn btn-sm' } }, buttons: [
					{ extend: 'excelHtml5', text: '<i class="fas fa-file-excel me-1"></i>Excel', className: 'btn-outline-success', title: titulo, messageTop: organizacion, exportOptions: exportar },
					{ extend: 'print', text: '<i class="fas fa-print me-1"></i>Imprimir', className: 'btn-outline-secondary', title: titulo, messageTop: organizacion, exportOptions: exportar }
				] } },
				topEnd: null,
				bottomStart: 'info',
				bottomEnd: null
			},
			language: {
				emptyTable: 'No tuvo clases ni marcaciones en este periodo',
				info: '_TOTAL_ jornadas',
				infoEmpty: 'Sin jornadas',
				infoFiltered: '(de _MAX_)',
				zeroRecords: 'Ninguna jornada en este filtro'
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

		var desde = document.getElementById('f_desde'), hasta = document.getElementById('f_hasta');
		function limites() { hasta.min = desde.value; desde.max = hasta.value && hasta.value < '<?php echo $hoy; ?>' ? hasta.value : '<?php echo $hoy; ?>'; }
		desde.addEventListener('change', limites); hasta.addEventListener('change', limites); limites();
		document.getElementById('f_tol').addEventListener('change', function () { this.form.requestSubmit ? this.form.requestSubmit() : this.form.submit(); });
	});
	</script>

	<style>
		.jor-cab { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; }
		.jor-cab__avatar { width: 3rem; height: 3rem; border-radius: 50%; display: grid; place-items: center; flex: none;
		                   background: var(--bs-primary-bg-subtle); color: var(--bs-primary-text-emphasis); font-weight: 700; font-size: 1.25rem; }
		.jor-cab .ds-perfil__contactar { display: flex; gap: .4rem; }

		.asis-filtros .form-label { font-size: .8rem; font-weight: 600; color: var(--bs-secondary-color); margin-bottom: .25rem; }
		.asis-rangos, .asis-chips { display: flex; flex-wrap: wrap; gap: .4rem; }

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

		.jor-semana { display: grid; grid-template-columns: repeat(auto-fill, minmax(9.5rem, 1fr)); gap: .5rem; }
		.jor-semana__dia { border: 1px solid var(--bs-border-color); border-radius: var(--bs-border-radius); padding: .5rem .65rem; }
		.jor-semana__dia.is-hoy { border-color: var(--bs-primary); box-shadow: inset 3px 0 0 var(--bs-primary); }
		.jor-semana__nombre { font-size: .75rem; font-weight: 700; text-transform: uppercase; color: var(--bs-secondary-color); }
		.jor-semana__clase { font-size: .85rem; line-height: 1.3; margin-top: .2rem; }
		.jor-semana__clase span { display: block; color: var(--bs-secondary-color); font-size: .78rem; }

		.jor-hora strong { font-variant-numeric: tabular-nums; }
		.jor-hora__et { display: none; }
		.jor-hora__sub { display: block; font-size: .75rem; color: var(--bs-secondary-color); }
		.jor-marcas { display: flex; flex-wrap: wrap; gap: .35rem; }
		#asisTabla tr.jor-hoy > td { background: var(--bs-primary-bg-subtle); }
		#asisLista .dt-buttons .btn { margin-right: .35rem; }

		@media (max-width: 1199.98px) { .asis-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
		@media (max-width: 991.98px) {
			#asisTabla > tbody > tr { grid-template-columns: repeat(3, minmax(0, 1fr)); }
			/* Fecha y clases arriba a todo lo ancho; las insignias del estado debajo,
			   en línea: a 360 px «Sin clase programada» tapaba la fecha. */
			#asisTabla td.ds-ficha__principal { grid-column: 1 / -1; grid-row: 1; text-align: left !important; }
			#asisTabla td.ds-ficha__estado { grid-column: 1 / -1; grid-row: 2; text-align: left !important; display: flex !important; flex-wrap: wrap; gap: .3rem; }
			#asisTabla td.ds-ficha__estado .badge { display: inline-block !important; margin: 0 !important; }
			#asisTabla td.jor-hora { grid-column: auto; text-align: center !important; padding: .4rem .2rem !important;
			                          background: var(--bs-tertiary-bg) !important; border-radius: var(--bs-border-radius); margin-top: .35rem; }
			#asisTabla .jor-hora__et { display: block; font-size: .7rem; color: var(--bs-secondary-color); text-transform: uppercase; letter-spacing: .03em; }
			#asisTabla td.ds-ficha__acciones { grid-column: 1 / -1; }
			#asisTabla tr.jor-hoy { border-color: var(--bs-primary); }
			#asisTabla tr.jor-hoy > td.ds-ficha__principal, #asisTabla tr.jor-hoy > td.ds-ficha__estado, #asisTabla tr.jor-hoy > td.ds-ficha__acciones { background: transparent !important; }
			.jor-marcas .btn { flex: 1 1 auto; min-height: 2.75rem; display: inline-flex; align-items: center; justify-content: center; }
			#asisLista .dt-buttons { justify-content: center; }
		}
		@media (max-width: 767.98px) {
			.asis-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; }
			.asis-kpi { padding: .65rem .8rem; }
			.asis-kpi__val { font-size: 1.2rem; }
			.asis-rangos, .asis-chips { flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; padding-bottom: .15rem; }
			.asis-rangos .btn, .asis-chips .btn { flex: none; min-height: 2.5rem; display: inline-flex; align-items: center; }
			.jor-cab .ds-perfil__contactar { width: 100%; }
			.jor-cab .ds-perfil__contactar .btn { flex: 1; min-height: 2.75rem; display: inline-flex; align-items: center; justify-content: center; }
			#asisLista .card-header .card-title { font-size: 1rem; }
		}
	</style>
  </body>
</html>
