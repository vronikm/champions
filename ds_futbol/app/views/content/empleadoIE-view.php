<?php
/*
| Fútbol › Empleados › Honorarios (rediseño 2026-11-28)
|
| /empleadoIE/{empleado}/            registrar honorarios
| /empleadoIE/{empleado}/{ingreso}/  editar ese pago
|
| · Ficha del empleado con sus honorarios (empleado_sueldo, el campo
|   «Honorarios» de la ficha) y los meses que tiene sin pagar.
| · Pago: tres tipos (empleadoController, HON_TIPOS). «Pago honorarios»
|   propone el mes pendiente más antiguo y lo que falta de él (honorarios −
|   anticipos, con aviso si hay anticipo); «Anticipo honorarios» pide en
|   cuántos meses se descuenta y lo reparte; «Pago personalizado» es libre.
|   Anticipo y personalizado proponen el MES TRABAJADO: el anterior en los
|   primeros días del mes o si sus honorarios siguen pendientes; si no, el
|   mes en curso (honorariosEmpleado, 'trabajado').
| · Pagos realizados: tabla en escritorio y fichas en el celular (.ds-crud).
|
| Los EGRESOS (multas y descuentos con descargo) ya no se muestran aquí
| (2026-11-28, a pedido): los anticipos de honorarios van en esta pantalla.
| Sus vistas (empleadoEgresoUpdate, empleadoDescargaEgreso) y el controlador
| se conservan para los egresos que ya existen.
|
| Celular: el formulario va en una sola columna con controles de un toque
| (tipo y forma de pago como botones) y el botón de guardar queda fijo
| abajo mientras se llena. Los meses pendientes se pliegan a tres.
|
| Necesita la migración 105 (ingreso_aniomes).
*/
date_default_timezone_set("America/Guayaquil");

use app\controllers\empleadoController;
$insEmpleado = new empleadoController();

$h = static fn($v) => htmlspecialchars(html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');
$dinero = static fn($v) => '$' . number_format((float)$v, 2, '.', ',');

$empleadoid = (int)($url[1] ?? 0);
$ingresoId  = (int)($url[2] ?? 0);

$datos = $insEmpleado->BuscarEmpleado($empleadoid);
if ($datos->rowCount() != 1) {
	include "app/views/inc/error_alert.php";
	exit;
}
$datos = $datos->fetch();

$foto = $datos['empleado_foto'] != '' ? media_url('empleado', $datos['empleado_foto']) : '';
$iniciales = implode('', array_map(static fn($p) => mb_strtoupper(mb_substr($p, 0, 1)),
                     array_slice(preg_split('/\s+/', trim(html_entity_decode((string)$datos['empleado_nombre'], ENT_QUOTES | ENT_HTML5, 'UTF-8'))), 0, 2)));

/* Pago que se edita. Si no es de este empleado, se ignora. */
$editando = null;
if ($ingresoId > 0) {
	$fila = $insEmpleado->BuscarIngreso($ingresoId)->fetch();
	if ($fila && (int)$fila['ingreso_empleadoid'] === $empleadoid) { $editando = $fila; }
}

$puedeCrear  = puede_crear('empleadoList');
$puedeEditar = puede_editar('empleadoList');
$verForm     = $editando ? $puedeEditar : $puedeCrear;

/* Honorarios: lo que ya está pagado mes a mes. Al editar, sin el pago que
   se edita, para proponer y validar como si no existiera. */
$hon    = $insEmpleado->honorariosEmpleado($empleadoid, $editando ? $ingresoId : 0);
$tipos  = $insEmpleado->tiposPagoHonorarios($editando['ingreso_tipoingresoid'] ?? '');
$formas = $insEmpleado->formasPagoHonorarios($editando['ingreso_formapagoid'] ?? '');
$iconoTipo  = ['TIH' => 'fa-file-invoice-dollar', 'TIA' => 'fa-hand-holding-usd', 'TIP' => 'fa-gift'];
$iconoForma = ['FEF' => 'fa-money-bill-wave', 'FTL' => 'fa-university', 'FTP' => 'fa-university'];

$hoy = date('Y-m-d');
$mesInicial = $editando && $editando['ingreso_aniomes']
	? (int)$editando['ingreso_aniomes']
	: (int)$hon['sugerido'];
$form = [
	'tipo'       => $editando['ingreso_tipoingresoid'] ?? 'TIH',
	'mes'        => sprintf('%04d-%02d', intdiv($mesInicial, 100), $mesInicial % 100),
	'valor'      => $editando ? number_format((float)$editando['ingreso_valor'], 2, '.', '') : '',
	'forma'      => $editando['ingreso_formapagoid'] ?? '',
	'fechapago'  => $editando['ingreso_fechapago'] ?? $hoy,
	'fechafactura' => $editando['ingreso_fechafactura'] ?? $hoy,
	'concepto'   => $editando ? html_entity_decode((string)$editando['ingreso_concepto'], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '',
];
$nPend = count($hon['pendientes']);
$PLEGAR_PEND = 3;

$tituloVista = 'Honorarios';
$extras      = array (0 => 'swal', 1 => 'datatables');
require_once "app/views/inc/cabecera.php";
?>
  <body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
    <div class="app-wrapper ds-core">
		<?php require_once "app/views/inc/navbar.php"; ?>
		<?php require_once "app/views/inc/main-sidebar.php"; ?>

		<div class="app-main">
			<div class="app-content-header">
				<div class="container-fluid">
					<div class="hon-cabecera">
						<div class="min-w-0">
							<h4 class="m-0">Honorarios</h4>
							<div class="small text-body-secondary">Pagos y anticipos del empleado</div>
						</div>
						<a href="<?php echo APP_URL; ?>empleadoList/" class="btn btn-outline-secondary btn-sm">
							<i class="fas fa-arrow-left me-1" aria-hidden="true"></i>Empleados
						</a>
					</div>
				</div>
			</div>

			<section class="app-content">
				<div class="container-fluid ds-crud">
					<div class="row g-3">

						<!-- =================== Ficha y pendientes =================== -->
						<div class="col-12 col-lg-4">
							<div class="card hon-ficha mb-3">
								<div class="card-body">
									<div class="hon-ficha__cab">
										<?php if ($foto): ?>
											<img class="hon-ficha__foto" src="<?php echo $h($foto); ?>" alt="">
										<?php else: ?>
											<span class="hon-ficha__foto hon-ficha__foto--vacio" aria-hidden="true"><?php echo $h($iniciales); ?></span>
										<?php endif; ?>
										<div class="min-w-0">
											<div class="hon-ficha__nombre"><?php echo $h($datos['empleado_nombre']); ?></div>
											<div class="small text-body-secondary">
												<?php echo $h($datos['empleado_identificacion']); ?>
												<?php if ($datos['tipo_personal']): ?> · <?php echo $h($datos['tipo_personal']); ?><?php endif; ?>
												<?php if ($datos['sede_nombre']): ?> · <?php echo $h($datos['sede_nombre']); ?><?php endif; ?>
											</div>
											<?php if ($datos['empleado_estado'] !== 'A'): ?>
												<span class="badge text-bg-secondary mt-1">Inactivo</span>
											<?php endif; ?>
										</div>
									</div>
									<dl class="hon-ficha__datos">
										<div>
											<dt>Honorarios</dt>
											<dd class="hon-ficha__cifra"><?php echo $dinero($hon['sueldo']); ?></dd>
										</div>
										<div>
											<dt>Pendiente</dt>
											<dd class="hon-ficha__cifra <?php echo $hon['total'] > 0 ? 'text-danger-emphasis' : 'text-success-emphasis'; ?>"><?php echo $dinero($hon['total']); ?></dd>
										</div>
										<div>
											<dt>Ingreso</dt>
											<dd><?php echo (string)$datos['empleado_fechaingreso'] > '1900' ? date('d/m/Y', strtotime($datos['empleado_fechaingreso'])) : '—'; ?></dd>
										</div>
									</dl>
									<?php if ($hon['sueldo'] <= 0): ?>
										<div class="alert alert-warning small mb-0 mt-3">
											La ficha no tiene honorarios definidos. Regístrelos en
											<a href="<?php echo APP_URL; ?>empleadoList/<?php echo $empleadoid; ?>/">Empleados</a>
											para que se propongan al pagar.
										</div>
									<?php endif; ?>
								</div>
							</div>

							<div class="card hon-pend mb-3">
								<div class="card-header">
									<h3 class="card-title">Honorarios pendientes</h3>
									<?php if ($nPend): ?>
										<span class="card-tools badge text-bg-danger"><?php echo $nPend; ?> <?php echo $nPend === 1 ? 'mes' : 'meses'; ?></span>
									<?php endif; ?>
								</div>
								<div class="card-body p-0">
									<?php if (!$nPend): ?>
										<p class="text-success-emphasis small m-3">
											<i class="fas fa-check-circle me-1" aria-hidden="true"></i>
											Al día: no tiene meses de honorarios sin pagar.
										</p>
									<?php else: ?>
										<ul class="hon-pend__lista <?php echo $nPend > $PLEGAR_PEND ? 'hon-pend__lista--plegada' : ''; ?>" id="hon-pend-lista">
											<?php foreach ($hon['pendientes'] as $p): ?>
												<li>
													<div class="min-w-0">
														<div class="fw-semibold"><?php echo $h($p['texto']); ?></div>
														<?php if ($p['anticipo'] > 0): ?>
															<div class="small text-body-secondary">Anticipo descontado: <?php echo $dinero($p['anticipo']); ?></div>
														<?php endif; ?>
													</div>
													<div class="hon-pend__valor"><?php echo $dinero($p['pendiente']); ?></div>
													<?php if ($verForm && !$editando): ?>
														<button type="button" class="btn btn-outline-primary btn-sm hon-pend__pagar" data-hon-pagar="<?php echo (int)$p['mes']; ?>"
														        aria-label="Pagar los honorarios de <?php echo $h($p['texto']); ?>">Pagar</button>
													<?php endif; ?>
												</li>
											<?php endforeach; ?>
										</ul>
										<?php if ($nPend > $PLEGAR_PEND): ?>
											<button type="button" class="btn btn-link btn-sm hon-pend__mas d-lg-none" id="hon-pend-mas" aria-controls="hon-pend-lista" aria-expanded="false">
												Ver los <?php echo $nPend; ?> meses <i class="fas fa-chevron-down ms-1" aria-hidden="true"></i>
											</button>
										<?php endif; ?>
										<div class="hon-pend__total">
											<span>Total pendiente</span>
											<strong><?php echo $dinero($hon['total']); ?></strong>
										</div>
									<?php endif; ?>
								</div>
							</div>
						</div>

						<!-- =================== Registrar y pagos realizados =================== -->
						<div class="col-12 col-lg-8">

							<?php if ($verForm): ?>
							<form class="FormularioAjax card ds-crud__form <?php echo $editando ? 'ds-crud__form--edicion' : ''; ?> mb-3" id="hon-form"
							      action="<?php echo APP_URL; ?>app/ajax/empleadoAjax.php" method="POST" autocomplete="off" enctype="multipart/form-data" novalidate>
								<input type="hidden" name="modulo_ingreso" value="<?php echo $editando ? 'actualizar' : 'registrar'; ?>">
								<input type="hidden" name="ingreso_id" value="<?php echo $editando ? $ingresoId : 0; ?>">
								<input type="hidden" name="ingreso_empleadoid" value="<?php echo $empleadoid; ?>">

								<div class="card-header">
									<h3 class="card-title">
										<i class="fas <?php echo $editando ? 'fa-pen' : 'fa-file-invoice-dollar'; ?> me-2" aria-hidden="true"></i>
										<?php echo $editando ? 'Editar honorarios' : 'Registrar honorarios'; ?>
									</h3>
								</div>
								<div class="card-body">
									<?php if ($editando): ?>
										<div class="ds-crud__editando mb-3">
											Está editando el pago de <strong><?php echo $h(empleadoController::mesTexto($mesInicial)); ?></strong>.
											<a href="<?php echo APP_URL; ?>empleadoIE/<?php echo $empleadoid; ?>/">Cancelar y registrar uno nuevo</a>
										</div>
									<?php endif; ?>

									<fieldset class="hon-grupo mb-3">
										<legend class="form-label">Tipo de ingreso</legend>
										<div class="hon-opciones hon-opciones--tipo">
											<?php foreach ($tipos as $valor => $texto): ?>
												<input type="radio" class="btn-check" name="ingreso_tipoingresoid" id="hon_tipo_<?php echo $h($valor); ?>" value="<?php echo $h($valor); ?>"
												       <?php echo $form['tipo'] === $valor ? 'checked' : ''; ?> required>
												<label class="btn btn-outline-primary" for="hon_tipo_<?php echo $h($valor); ?>">
													<i class="fas <?php echo $iconoTipo[$valor] ?? 'fa-dollar-sign'; ?>" aria-hidden="true"></i>
													<span><?php echo $h($texto); ?></span>
												</label>
											<?php endforeach; ?>
										</div>
										<div class="form-text" id="hon-tipo-ayuda"></div>
									</fieldset>

									<div class="row g-3">
										<div class="col-7 col-sm-6">
											<label for="ingreso_mes" class="form-label" id="hon-mes-etiqueta">Mes de honorarios</label>
											<input type="month" class="form-control" id="ingreso_mes" name="ingreso_mes" value="<?php echo $h($form['mes']); ?>" required>
										</div>
										<div class="col-5 col-sm-6">
											<label for="ingreso_valor" class="form-label" id="hon-valor-etiqueta">Valor</label>
											<div class="input-group has-validation">
												<span class="input-group-text">$</span>
												<input type="text" class="form-control text-end hon-valor-input" id="ingreso_valor" name="ingreso_valor" inputmode="decimal"
												       placeholder="0.00" pattern="[0-9]+([.,][0-9]{1,2})?" value="<?php echo $h($form['valor']); ?>" required aria-describedby="hon-valor-ayuda">
												<div class="invalid-feedback" id="hon-valor-error">Un valor como 280 o 280.50.</div>
											</div>
										</div>
										<div class="col-12 hon-ayuda-valor">
											<div class="form-text mt-0" id="hon-valor-ayuda"></div>
										</div>

										<?php if (!$editando): ?>
										<div class="col-12" id="hon-cuotas-campo" hidden>
											<label for="ingreso_cuotas" class="form-label">Periodicidad de descuento</label>
											<select class="form-select" id="ingreso_cuotas" name="ingreso_cuotas" aria-describedby="hon-cuotas-ayuda">
												<?php for ($n = 1; $n <= 12; $n++): ?>
													<option value="<?php echo $n; ?>"><?php echo $n === 1 ? 'En 1 mes' : "En $n meses"; ?></option>
												<?php endfor; ?>
											</select>
											<div class="form-text" id="hon-cuotas-ayuda">En cuántos meses se descuenta de los honorarios.</div>
										</div>
										<?php endif; ?>

										<div class="col-12" id="hon-anticipo-aviso" hidden>
											<div class="alert alert-warning hon-aviso mb-0" role="status" aria-live="polite">
												<i class="fas fa-hand-holding-usd hon-aviso__icono" aria-hidden="true"></i>
												<div class="min-w-0" id="hon-anticipo-texto"></div>
											</div>
										</div>

										<div class="col-12" id="hon-reparto" hidden>
											<div class="hon-reparto">
												<div class="hon-reparto__tit">Así se descuenta</div>
												<ul class="hon-reparto__lista" id="hon-reparto-lista"></ul>
											</div>
										</div>

										<div class="col-12">
											<fieldset class="hon-grupo">
												<legend class="form-label">Forma de pago</legend>
												<div class="hon-opciones hon-opciones--forma">
													<?php foreach ($formas as $valor => $texto): ?>
														<input type="radio" class="btn-check" name="ingreso_formapagoid" id="hon_forma_<?php echo $h($valor); ?>" value="<?php echo $h($valor); ?>"
														       <?php echo $form['forma'] === $valor ? 'checked' : ''; ?> required>
														<label class="btn btn-outline-secondary" for="hon_forma_<?php echo $h($valor); ?>">
															<i class="fas <?php echo $iconoForma[$valor] ?? 'fa-wallet'; ?>" aria-hidden="true"></i>
															<span><?php echo $h($texto); ?></span>
														</label>
													<?php endforeach; ?>
												</div>
												<div class="invalid-feedback hon-forma-error">Elija la forma de pago.</div>
											</fieldset>
										</div>

										<div class="col-6">
											<label for="ingreso_fechapago" class="form-label">Fecha de pago</label>
											<input type="date" class="form-control" id="ingreso_fechapago" name="ingreso_fechapago" value="<?php echo $h($form['fechapago']); ?>" required>
										</div>
										<div class="col-6">
											<label for="ingreso_fechafactura" class="form-label">Fecha factura</label>
											<input type="date" class="form-control" id="ingreso_fechafactura" name="ingreso_fechafactura" value="<?php echo $h($form['fechafactura']); ?>" required>
										</div>
										<div class="col-12">
											<label for="ingreso_concepto" class="form-label">Detalle</label>
											<input type="text" class="form-control" id="ingreso_concepto" name="ingreso_concepto" maxlength="150" value="<?php echo $h($form['concepto']); ?>">
										</div>

										<div class="col-12">
											<div class="form-label mb-2">Adjuntos <span class="text-body-secondary fw-normal">(opcional)</span></div>
											<div class="hon-adjuntos">
												<?php foreach (['ingreso_comprobante' => ['Comprobante', 'fa-receipt', 'el actual'], 'ingreso_factura' => ['Factura', 'fa-file-invoice', 'la actual']] as $campo => [$etq, $icono, $actualTxt]): ?>
													<div class="hon-adjunto">
														<input type="file" class="hon-adjunto__input" id="<?php echo $campo; ?>" name="<?php echo $campo; ?>" accept="image/jpeg,image/png">
														<label for="<?php echo $campo; ?>" class="btn btn-outline-secondary hon-adjunto__boton">
															<i class="fas <?php echo $icono; ?>" aria-hidden="true"></i>
															<span class="hon-adjunto__txt"><?php echo $etq; ?></span>
														</label>
														<div class="hon-adjunto__nombre small text-body-secondary" data-vacio="JPG o PNG, hasta 3 MB">JPG o PNG, hasta 3 MB</div>
														<?php if ($editando && $editando[$campo]): ?>
															<a class="small" href="<?php echo $h(media_url('ingreso', $editando[$campo])); ?>" target="_blank" rel="noopener">Ver <?php echo $actualTxt; ?></a>
														<?php endif; ?>
													</div>
												<?php endforeach; ?>
											</div>
										</div>
									</div>
								</div>
								<?php echo ds_acciones_form(APP_URL . 'empleadoList/', [
									'guardar' => $editando ? 'Guardar cambios' : 'Registrar honorarios',
								]); ?>
							</form>
							<?php endif; ?>

							<div class="card ds-crud__lista">
								<div class="card-header">
									<h3 class="card-title">Pagos realizados</h3>
								</div>
								<div class="card-body">
									<table id="hon-pagos" class="table table-striped table-sm ds-crud__tabla w-100">
										<thead>
											<tr>
												<th>Mes</th>
												<th class="text-end">Valor</th>
												<th>Forma de pago</th>
												<th>Pagado el</th>
												<th>Tipo</th>
												<th class="text-end">Opciones</th>
											</tr>
										</thead>
										<tbody>
											<?php echo $insEmpleado->listarPagosIngreso($empleadoid); ?>
										</tbody>
									</table>
								</div>
							</div>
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
	<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/adminlte4/js/adminlte.min.js"></script>
	<script src="<?php echo ds_recurso('ds_futbol/app/views/dist/js/ajax.js'); ?>"></script>

	<script>
	document.addEventListener('DOMContentLoaded', function () {
		/* Pagos realizados: el más reciente primero; en el celular, fichas. */
		new DataTable('#hon-pagos', {
			autoWidth: false,
			pageLength: 12,
			lengthMenu: [[12, 24, 48, -1], [12, 24, 48, 'Todos']],
			order: [[0, 'desc']],
			columnDefs: [{ targets: 5, orderable: false, searchable: false }],
			layout: { topStart: 'pageLength', topEnd: 'search', bottomStart: 'info', bottomEnd: { paging: { firstLast: false } } },
			language: {
				emptyTable: 'Aún no hay pagos registrados',
				info: '_START_ a _END_ de _TOTAL_ pagos', infoEmpty: 'Sin pagos', infoFiltered: '(filtrados de _MAX_)',
				zeroRecords: 'Ningún pago coincide con el filtro',
				search: '', searchPlaceholder: 'Filtrar pagos…', lengthMenu: 'Mostrar _MENU_',
				paginate: { next: 'Siguiente', previous: 'Anterior' }
			}
		});

		/* Meses pendientes: en el celular se ven tres; el resto, al pedirlo. */
		var mas = document.getElementById('hon-pend-mas');
		if (mas) {
			mas.addEventListener('click', function () {
				var lista = document.getElementById('hon-pend-lista');
				var abierta = lista.classList.toggle('hon-pend__lista--plegada') === false;
				mas.setAttribute('aria-expanded', abierta ? 'true' : 'false');
				mas.innerHTML = abierta ? 'Ver menos <i class="fas fa-chevron-up ms-1" aria-hidden="true"></i>'
				                        : 'Ver los <?php echo $nPend; ?> meses <i class="fas fa-chevron-down ms-1" aria-hidden="true"></i>';
			});
		}

		var form = document.getElementById('hon-form');
		if (!form) { return; }

		/*
		| Lo que ya está pagado, mes a mes (honorariosEmpleado). Con esto el
		| formulario propone el mes y el valor, y muestra cómo se reparte un
		| anticipo; el servidor vuelve a comprobarlo todo al guardar.
		*/
		var HON = <?php echo json_encode([
			'sueldo'    => $hon['sueldo'],
			'sugerido'  => (int)$hon['sugerido'],
			'trabajado' => (int)$hon['trabajado'],
			'meses'     => array_map(static fn($m) => ['c' => $m['cerrado'], 'a' => round($m['anticipo'], 2), 'd' => $m['detalle'] ?? []], $hon['meses']),
			'editando'  => (bool)$editando,
		], JSON_UNESCAPED_UNICODE); ?>;
		var TEXTO_TIPO = <?php echo json_encode($tipos, JSON_UNESCAPED_UNICODE); ?>;
		var AYUDA_TIPO = {
			TIH: 'Cierra el mes. Se propone lo que falta: honorarios menos los anticipos de ese mes.',
			TIA: 'Se entrega ahora y se descuenta de los honorarios de los meses que elija.',
			TIP: 'Cualquier otro pago (bono, horas extra…). No cuenta para los honorarios del mes.'
		};
		var MESES = ['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];

		var $ = function (id) { return document.getElementById(id); };
		var mes = $('ingreso_mes'), valor = $('ingreso_valor'), concepto = $('ingreso_concepto'), cuotas = $('ingreso_cuotas');
		var din = function (v) { return '$' + (Math.round(v * 100) / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
		var esc = function (s) { var d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; };
		var aMes = function (txt) { var p = (txt || '').split('-'); return p.length === 2 ? parseInt(p[0], 10) * 100 + parseInt(p[1], 10) : 0; };
		var aTexto = function (am) { return Math.floor(am / 100) + '-' + String(am % 100).padStart(2, '0'); };
		var mesMas = function (am, n) { var t = Math.floor(am / 100) * 12 + (am % 100 - 1) + n; return Math.floor(t / 12) * 100 + (t % 12) + 1; };
		var mesTxt = function (am) { return MESES[(am % 100) - 1] + ' / ' + Math.floor(am / 100); };
		var info = function (am) { return HON.meses[am] || { c: false, a: 0 }; };
		var tipo = function () { var r = form.querySelector('input[name="ingreso_tipoingresoid"]:checked'); return r ? r.value : ''; };
		var numero = function () { var v = parseFloat(String(valor.value).replace(',', '.')); return isNaN(v) ? 0 : v; };

		/* Mes, valor y detalle se proponen mientras nadie los cambie a mano. */
		var mesAuto = !HON.editando, valorAuto = !HON.editando, conceptoAuto = !HON.editando;
		valor.addEventListener('input', function () { valorAuto = false; pintar(false); });
		concepto.addEventListener('input', function () { conceptoAuto = false; });

		/*
		| El mes que se propone según el tipo: honorarios, el pendiente más
		| antiguo; anticipo y personalizado, el mes trabajado (el anterior en
		| los primeros días del mes o si sus honorarios siguen pendientes).
		*/
		function proponerMes() {
			if (!mesAuto) { return; }
			mes.value = aTexto(tipo() === 'TIH' ? HON.sugerido : HON.trabajado);
		}

		function pintar(proponer) {
			var t = tipo(), am = aMes(mes.value), x = info(am);
			var ayudaValor = '', aviso = false;

			$('hon-tipo-ayuda').textContent = AYUDA_TIPO[t] || '';
			$('hon-mes-etiqueta').textContent = t === 'TIA' ? 'Primer mes' : (t === 'TIP' ? 'Mes trabajado' : 'Mes de honorarios');
			$('hon-valor-etiqueta').textContent = t === 'TIA' ? 'Anticipo' : 'Valor';
			if ($('hon-cuotas-campo')) { $('hon-cuotas-campo').hidden = t !== 'TIA'; }

			/*
			| Pago de honorarios en un mes con anticipo: se resta y se avisa.
			| El anticipo ya se entregó; el pago sólo cubre la diferencia. El
			| servidor rechaza un valor mayor (repartoHonorarios); aquí se
			| marca antes de enviar, con el mismo tope.
			*/
			var avisoAnt = $('hon-anticipo-aviso'), errorValor = '';
			avisoAnt.hidden = true;
			if (t === 'TIH' && am) {
				var falta = Math.max(0, HON.sueldo - x.a);
				if (x.c) {
					ayudaValor = 'Los honorarios de ' + mesTxt(am) + ' ya están pagados.'; aviso = true;
				} else if (x.a > 0) {
					ayudaValor = 'Honorarios ' + din(HON.sueldo) + ' − anticipo ' + din(x.a) + ' = ' + din(falta) + ' por pagar.';
					var det = (x.d || []).map(function (a) {
						return '<li>' + esc(a.concepto) + ': <strong>' + din(a.valor) + '</strong>' + (a.fecha ? ' · entregado el ' + esc(a.fecha) : '') + '</li>';
					}).join('');
					$('hon-anticipo-texto').innerHTML =
						'<strong>' + mesTxt(am) + ' tiene ' + ((x.d || []).length > 1 ? 'anticipos' : 'un anticipo') + ' por descontar.</strong>'
						+ (det ? '<ul class="hon-aviso__lista">' + det + '</ul>' : '')
						+ '<div class="hon-aviso__cuenta"><span>Honorarios</span><span>' + din(HON.sueldo) + '</span>'
						+ '<span>Anticipo</span><span>− ' + din(x.a) + '</span>'
						+ '<span>A pagar</span><strong>' + din(falta) + '</strong></div>';
					avisoAnt.hidden = false;
					if (HON.sueldo > 0 && numero() > falta + 0.004) {
						errorValor = 'Con el anticipo, el pago no puede pasar de ' + din(falta) + '. Un pago adicional va como «Pago personalizado».';
					}
				} else if (HON.sueldo > 0) {
					ayudaValor = 'Honorarios de la ficha: ' + din(HON.sueldo) + '.';
				}
				if (proponer && valorAuto) { valor.value = HON.sueldo > 0 && !x.c ? falta.toFixed(2) : ''; }
			} else if (proponer && valorAuto) {
				valor.value = '';
			}
			valor.setCustomValidity(errorValor);
			$('hon-valor-error').textContent = errorValor || 'Un valor como 280 o 280.50.';
			valor.classList.toggle('is-invalid', !!errorValor);   /* sólo este campo: el resto se marca al enviar */

			/* Anticipo: cuotas iguales en centavos; la última absorbe el redondeo (igual que el servidor). */
			var reparto = $('hon-reparto');
			if (t === 'TIA' && cuotas && am) {
				var n = parseInt(cuotas.value, 10) || 1, total = Math.round(numero() * 100), base = Math.floor(total / n);
				var lista = $('hon-reparto-lista'); lista.innerHTML = '';
				for (var i = 0; i < n; i++) {
					var m = mesMas(am, i), xi = info(m), c = (i === n - 1 ? total - base * (n - 1) : base) / 100;
					var queda = HON.sueldo - xi.a - c, li = document.createElement('li');
					var malo = xi.c || (HON.sueldo > 0 && queda < -0.004);
					li.className = malo ? 'text-danger' : '';
					li.innerHTML = '<span>' + mesTxt(m) + '</span><span class="text-end"><strong>' + din(c) + '</strong>'
						+ (xi.c ? ' · ya pagado' : (HON.sueldo > 0 ? ' · quedará ' + din(Math.max(0, queda)) + ' por pagar' : '')) + '</span>';
					if (malo) { aviso = true; }
					lista.appendChild(li);
				}
				reparto.hidden = total <= 0;
				if (HON.sueldo > 0) {
					var libre = 0;
					for (var k = 0; k < n; k++) { var xk = info(mesMas(am, k)); if (!xk.c) { libre += Math.max(0, HON.sueldo - xk.a); } }
					ayudaValor = 'Hasta ' + din(libre) + ' en ' + (n === 1 ? '1 mes' : n + ' meses') + '.';
				}
			} else if (reparto) {
				reparto.hidden = true;
			}

			$('hon-valor-ayuda').textContent = ayudaValor;
			$('hon-valor-ayuda').classList.toggle('text-danger', aviso);
			$('hon-valor-ayuda').parentNode.hidden = !ayudaValor;

			/* El detalle sigue al tipo y al mes: «Pago personalizado Octubre / 2026». */
			if (proponer && conceptoAuto && am) {
				concepto.value = t === 'TIA' ? TEXTO_TIPO[t] : (TEXTO_TIPO[t] || 'Pago') + ' ' + mesTxt(am);
			}
		}

		form.querySelectorAll('input[name="ingreso_tipoingresoid"]').forEach(function (r) {
			r.addEventListener('change', function () { proponerMes(); pintar(true); });
		});
		mes.addEventListener('change', function () { mesAuto = false; pintar(true); });
		if (cuotas) { cuotas.addEventListener('change', function () { pintar(false); }); }
		if (!HON.editando) { proponerMes(); }
		pintar(!HON.editando);

		/* «Pagar» en un mes pendiente: honorarios de ese mes, listo para guardar. */
		document.querySelectorAll('[data-hon-pagar]').forEach(function (b) {
			b.addEventListener('click', function () {
				$('hon_tipo_TIH').checked = true;
				mes.value = aTexto(parseInt(b.getAttribute('data-hon-pagar'), 10));
				mesAuto = true; valorAuto = true; conceptoAuto = true;
				pintar(true);
				form.scrollIntoView({ behavior: 'smooth', block: 'start' });
				if (window.matchMedia('(min-width: 768px)').matches) { valor.focus(); }
			});
		});

		/* Adjuntos: el nombre del archivo elegido, o el aviso del tamaño. */
		form.querySelectorAll('.hon-adjunto__input').forEach(function (inp) {
			inp.addEventListener('change', function () {
				var caja = inp.closest('.hon-adjunto'), nombre = caja.querySelector('.hon-adjunto__nombre'), f = inp.files && inp.files[0];
				caja.classList.remove('hon-adjunto--elegido', 'hon-adjunto--error');
				if (!f) { nombre.textContent = nombre.getAttribute('data-vacio'); return; }
				if (f.size > 3000 * 1024) { inp.value = ''; caja.classList.add('hon-adjunto--error'); nombre.textContent = 'Supera los 3 MB: elija otra imagen.'; return; }
				caja.classList.add('hon-adjunto--elegido'); nombre.textContent = f.name;
			});
		});

		/* Validación antes de la confirmación de ajax.js (escucha el mismo submit). */
		form.addEventListener('submit', function (e) {
			if (!form.checkValidity()) {
				e.preventDefault(); e.stopImmediatePropagation();
				form.classList.add('was-validated');
				var malo = form.querySelector(':invalid'); if (malo) { malo.focus(); }
			}
		}, true);
	});
	</script>

	<style>
		.hon-cabecera { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; justify-content: space-between; }
		.min-w-0 { min-width: 0; }

		/* Ficha */
		.hon-ficha__cab { display: flex; gap: .85rem; align-items: center; }
		.hon-ficha__foto { width: 60px; height: 60px; border-radius: 50%; object-fit: cover; flex: none; border: 1px solid var(--bs-border-color); }
		.hon-ficha__foto--vacio { display: grid; place-items: center; background: var(--bs-tertiary-bg); color: var(--bs-secondary-color); font-weight: 700; font-size: 1.25rem; }
		.hon-ficha__nombre { font-weight: 600; font-size: 1.05rem; line-height: 1.3; }
		.hon-ficha__datos { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .5rem; margin: 1rem 0 0;
		                    padding-top: .85rem; border-top: 1px solid var(--bs-border-color-translucent); }
		.hon-ficha__datos dt { font-size: .7rem; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: var(--bs-secondary-color); }
		.hon-ficha__datos dd { margin: 0; white-space: nowrap; }
		.hon-ficha__cifra { font-size: 1.2rem; font-weight: 600; font-variant-numeric: tabular-nums; }

		/* Pendientes */
		.hon-pend .card-header { display: flex; align-items: center; gap: .5rem; }
		.hon-pend .card-tools { margin-left: auto; }
		.hon-pend__lista { list-style: none; margin: 0; padding: 0; }
		.hon-pend__lista li { display: grid; grid-template-columns: 1fr auto auto; gap: .25rem .75rem; align-items: center;
		                      padding: .6rem 1rem; border-bottom: 1px solid var(--bs-border-color-translucent); }
		.hon-pend__valor { font-weight: 600; color: var(--bs-danger-text-emphasis); font-variant-numeric: tabular-nums; }
		.hon-pend__mas { display: block; width: 100%; padding: .55rem; text-decoration: none; border-bottom: 1px solid var(--bs-border-color-translucent); }
		.hon-pend__total { display: flex; justify-content: space-between; padding: .75rem 1rem; font-size: 1.05rem; }
		@media (min-width: 992px) { .hon-pend__lista { max-height: 22rem; overflow-y: auto; } }
		@media (max-width: 991.98px) { .hon-pend__lista--plegada li:nth-child(n+<?php echo $PLEGAR_PEND + 1; ?>) { display: none; } }

		/* Opciones de un toque: tipo de ingreso y forma de pago */
		/* Sin el marco que core.css pone a los fieldset: aquí sólo agrupan los botones. */
		.hon-grupo { min-width: 0; border: 0; padding: 0; margin-inline: 0; }
		.hon-grupo legend { float: none; width: auto; padding: 0; font-size: 1rem; margin-bottom: .5rem; }
		.hon-opciones { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .5rem; }
		.hon-opciones .btn { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .3rem;
		                     min-height: 4.25rem; padding: .5rem .4rem; white-space: normal; line-height: 1.15; font-size: .9rem; }
		.hon-opciones .btn i { font-size: 1.15rem; }
		.hon-opciones--forma .btn { min-height: 3.75rem; font-size: .85rem; }
		.was-validated .hon-opciones--forma:has(:invalid) .btn { border-color: var(--bs-form-invalid-border-color); }
		.was-validated .hon-opciones--forma:has(:invalid) ~ .hon-forma-error { display: block; }

		.hon-ayuda-valor { margin-top: .35rem; }

		/* Aviso de anticipo */
		.hon-aviso { display: flex; gap: .75rem; align-items: flex-start; }
		.hon-aviso__icono { font-size: 1.25rem; margin-top: .1rem; }
		.hon-aviso__lista { margin: .35rem 0 .5rem; padding-left: 1.1rem; font-size: .9rem; }
		.hon-aviso__cuenta { display: grid; grid-template-columns: auto auto; justify-content: start; gap: .1rem 1.25rem;
		                     font-variant-numeric: tabular-nums; font-size: .9rem; }
		.hon-aviso__cuenta > :nth-child(even) { text-align: right; }

		/* Reparto del anticipo */
		.hon-reparto { border: 1px dashed var(--bs-border-color); border-radius: var(--bs-border-radius); padding: .65rem .85rem; background: var(--bs-tertiary-bg); }
		.hon-reparto__tit { font-size: .75rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--bs-secondary-color); margin-bottom: .35rem; }
		.hon-reparto__lista { list-style: none; margin: 0; padding: 0; }
		.hon-reparto__lista li { display: flex; justify-content: space-between; gap: .75rem; padding: .2rem 0; font-variant-numeric: tabular-nums; }

		/* Adjuntos: un botón por archivo, con su nombre debajo */
		.hon-adjuntos { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .75rem; }
		.hon-adjunto { display: flex; flex-direction: column; gap: .3rem; min-width: 0; }
		.hon-adjunto__input { position: absolute; width: 1px; height: 1px; opacity: 0; pointer-events: none; }
		.hon-adjunto__boton { display: flex; align-items: center; justify-content: center; gap: .5rem; min-height: 2.75rem; }
		.hon-adjunto__input:focus-visible + .hon-adjunto__boton { outline: 2px solid var(--bs-primary); outline-offset: 2px; }
		.hon-adjunto__nombre { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
		.hon-adjunto--elegido .hon-adjunto__boton { border-color: var(--bs-success); color: var(--bs-success-text-emphasis); }
		.hon-adjunto--elegido .hon-adjunto__nombre { color: var(--bs-success-text-emphasis) !important; }
		.hon-adjunto--error .hon-adjunto__nombre { color: var(--bs-danger-text-emphasis) !important; }

		/* Contraste (≥ 4,5): el azul primario sobre fondo oscuro se queda corto. */
		[data-bs-theme="dark"] :is(.hon-opciones, .hon-pend, .ds-ficha__botones) .btn-outline-primary {
			--bs-btn-color: var(--bs-primary-text-emphasis); --bs-btn-border-color: var(--bs-primary-text-emphasis);
		}
		[data-bs-theme="dark"] :is(.hon-opciones, .hon-adjuntos) .btn-outline-secondary {
			--bs-btn-color: var(--bs-body-color); --bs-btn-border-color: var(--bs-border-color);
		}

		/* Pagos realizados */
		.hon-valor-input { font-variant-numeric: tabular-nums; }
		#hon-pagos th:first-child, #hon-pagos td.ds-ficha__principal { text-align: left !important; }
		#hon-pagos td.hon-valor { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
		#hon-pagos .ds-ficha__meta { max-width: 22rem; }

		@media (max-width: 991.98px) {
			#hon-pagos > tbody > tr > td.ds-ficha__dato { text-align: left !important; }   /* DataTables alinea a la derecha las fechas y números */
			#hon-pagos td.hon-valor { font-weight: 600; }
			#hon-pagos .ds-ficha__meta { max-width: none; }
		}

		/*
		| Celular: controles altos para el dedo y el botón de guardar fijo
		| abajo mientras se llena el formulario. «Volver» se quita aquí: la
		| cabecera ya lleva «Empleados».
		*/
		@media (max-width: 575.98px) {
			.app-content-header h4 { font-size: 1.2rem; }
			.hon-ficha__cifra { font-size: 1.05rem; }
			#hon-form .form-control, #hon-form .form-select { min-height: 2.9rem; font-size: 1rem; }
			#hon-form .input-group-text { min-height: 2.9rem; }
			.hon-opciones .btn { font-size: .82rem; min-height: 4.5rem; }
			.hon-opciones--forma .btn { font-size: .78rem; }
			#hon-form .ds-acciones { position: sticky; bottom: 0; z-index: 5; background: var(--bs-body-bg);
			                         box-shadow: 0 -.4rem 1rem rgba(0, 0, 0, .12); padding: .65rem .85rem; }
			#hon-form .ds-acciones a.btn { display: none; }
			#hon-form .ds-acciones .btn { width: 100%; margin: 0; min-height: 3rem; font-size: 1.05rem; }
			.hon-pend__pagar { min-height: 2.5rem; padding-inline: .9rem; }
		}
	</style>
  </body>
</html>
