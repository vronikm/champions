<?php
/*
| Fútbol › Torneos (rediseño 2026-11-25)
|
| · Criterios de búsqueda: año, estado, en curso/próximos/finalizados,
|   ciudad y texto (nombre, lugar u organizador).
| · Resumen: torneos, en curso, próximos y equipos inscritos.
| · Lista en fichas (.ds-crud, futbol.css) con DataTables para ordenar,
|   paginar y filtrar lo cargado.
| · Registrar y editar en un modal (a pantalla completa en el celular). Se
|   guarda con torneoAjax.php como antes. «Editar» sigue siendo un enlace a
|   /torneoList/{id}/: con JavaScript abre el modal, y esa dirección abre el
|   modal de ese torneo.
*/
use app\controllers\torneoController;
$insTorneo = new torneoController();

/* limpiarHtml() guarda escapado; lo heredado está en crudo: se decodifica y
   se escapa una sola vez. */
$h = static fn($v) => htmlspecialchars(html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');

$puedeCrear  = puede_crear('torneoList');
$puedeEditar = puede_editar('torneoList');

/* Escudo de la escuela en el torneo (migración 109): por defecto el de Core ›
   Organización; se puede subir otro para el torneo. Sale en la convocatoria. */
$conEscudo     = $insTorneo->tieneEscudo();
$escudoEscuela = function_exists('ds_logo_url') ? ds_logo_url(0) : '';

/* Equipos rivales (migración 108): la lista que se elige en «Equipo
   contrario» de la convocatoria. Se administra aquí, en un modal; los
   permisos son los de Torneos y los vuelve a mirar convocatoriaAjax:
   agregar y subir escudo = crear, renombrar = editar, quitar = eliminar. */
$insConv     = new \app\controllers\convocatoriaController();
$conRivales  = $insConv->hayRivales();
$rivalesAdm  = $conRivales ? $insConv->rivales(0) : [];
$rivCrear    = puede_crear('torneoList');
$rivEliminar = puede_eliminar('torneoList');

/* Enlace /torneoList/{id}/: abre ese torneo en el modal. */
$abrirId = (int)($url[1] ?? 0);

/* Criterios */
$anios    = $insTorneo->aniosTorneo();
$ciudades = $insTorneo->ciudadesTorneo();
$anioF    = isset($anios[(int)($_GET['anio'] ?? 0)]) ? (string)(int)$_GET['anio'] : '';
$estadoF  = in_array($_GET['estado'] ?? '', ['A', 'I'], true) ? $_GET['estado'] : '';
$CUANDO   = ['curso' => 'En curso', 'proximo' => 'Próximos', 'fin' => 'Finalizados'];
$cuandoF  = isset($CUANDO[$_GET['cuando'] ?? '']) ? $_GET['cuando'] : '';
$ciudadF  = in_array($_GET['ciudad'] ?? '', $ciudades, true) ? $_GET['ciudad'] : '';
$q        = trim(mb_substr((string)($_GET['q'] ?? ''), 0, 80));
$filtrosExtra = ($anioF !== '') + ($estadoF !== '') + ($cuandoF !== '') + ($ciudadF !== '');
$filtros  = $filtrosExtra + ($q !== '');

$resumen = [];
$filasTorneos = $insTorneo->listarTorneos(['anio' => $anioF, 'estado' => $estadoF, 'cuando' => $cuandoF, 'ciudad' => $ciudadF, 'q' => $q], $resumen);

$enlace = static function (array $cambios) use ($anioF, $estadoF, $cuandoF, $ciudadF, $q): string {
	$p = array_filter(array_merge(['anio' => $anioF, 'estado' => $estadoF, 'cuando' => $cuandoF, 'ciudad' => $ciudadF, 'q' => $q], $cambios),
	                  static fn ($v) => $v !== '' && $v !== null);
	return APP_URL . 'torneoList/' . ($p ? '?' . http_build_query($p) : '');
};

/* La cabecera es comun a todas las vistas: ds_futbol/app/views/inc/cabecera.php */
$tituloVista = 'Torneos';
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
				<div class="tor-cabecera">
					<div>
						<h4 class="m-0">Torneos</h4>
						<div class="small text-body-secondary">Campeonatos en los que participa la escuela y sus equipos</div>
					</div>
					<div class="tor-cabecera__acciones">
						<?php if ($puedeCrear): ?>
							<button type="button" class="btn btn-primary tor-nuevo" data-tor-nuevo>
								<i class="fas fa-plus me-1" aria-hidden="true"></i>Nuevo torneo
							</button>
						<?php endif; ?>
						<?php if ($conRivales): ?>
							<button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalRivales">
								<i class="fas fa-shield-halved me-1" aria-hidden="true"></i>Equipos rivales
								<span class="badge rounded-pill text-bg-primary ms-1" id="rivCuenta"><?php echo count($rivalesAdm); ?></span>
							</button>
						<?php endif; ?>
					</div>
				</div>
			</div>
		</div>

		<section class="app-content">
			<div class="container-fluid ds-crud">

				<!-- =================== Criterios de búsqueda =================== -->
				<form method="GET" action="<?php echo APP_URL; ?>torneoList/" autocomplete="off" class="card mb-3 tor-filtros" id="torFiltros">
					<div class="card-header tor-filtros__cab">
						<h3 class="card-title mb-0"><i class="fas fa-filter me-2" aria-hidden="true"></i>Criterios de búsqueda</h3>
						<button type="button" class="btn btn-sm btn-outline-secondary d-md-none tor-filtros__plegar" data-bs-toggle="collapse" data-bs-target="#torFiltrosCuerpo"
						        aria-expanded="<?php echo $filtrosExtra ? 'true' : 'false'; ?>" aria-controls="torFiltrosCuerpo">
							<i class="fas fa-sliders me-1" aria-hidden="true"></i><span><?php echo $filtrosExtra ? 'Filtros (' . $filtrosExtra . ')' : 'Filtros'; ?></span>
							<i class="fas fa-chevron-down ms-1" aria-hidden="true"></i>
						</button>
					</div>
					<div class="card-body pb-2">
						<div class="row g-2 g-md-3">
							<div class="col-12 col-md-8 col-xl-3">
								<label for="f_q" class="form-label">Buscar torneo</label>
								<input type="search" class="form-control" id="f_q" name="q" maxlength="80" placeholder="Nombre, lugar u organizador" value="<?php echo $h($q); ?>">
							</div>
							<div class="collapse tor-filtros__extra<?php echo $filtrosExtra ? ' show' : ''; ?>" id="torFiltrosCuerpo">
							<div class="row g-2 g-md-3 mt-0 tor-filtros__extra">
								<div class="col-6 col-md-4 col-xl">
									<label for="f_anio" class="form-label">Año</label>
									<select class="form-select" id="f_anio" name="anio">
										<option value="">Todos</option>
										<?php foreach ($anios as $a => $n): ?>
											<option value="<?php echo (int)$a; ?>" <?php echo (string)$a === $anioF ? 'selected' : ''; ?>><?php echo (int)$a; ?> (<?php echo (int)$n; ?>)</option>
										<?php endforeach; ?>
									</select>
								</div>
								<div class="col-6 col-md-4 col-xl">
									<label for="f_cuando" class="form-label">Fechas</label>
									<select class="form-select" id="f_cuando" name="cuando">
										<option value="">Todas</option>
										<?php foreach ($CUANDO as $v => $t): ?>
											<option value="<?php echo $v; ?>" <?php echo $v === $cuandoF ? 'selected' : ''; ?>><?php echo $t; ?></option>
										<?php endforeach; ?>
									</select>
								</div>
								<div class="col-6 col-md-4 col-xl">
									<label for="f_ciudad" class="form-label">Ciudad</label>
									<select class="form-select" id="f_ciudad" name="ciudad">
										<option value="">Todas</option>
										<?php foreach ($ciudades as $c): ?>
											<option value="<?php echo $h($c); ?>" <?php echo $c === $ciudadF ? 'selected' : ''; ?>><?php echo $h($c); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
								<div class="col-6 col-md-4 col-xl">
									<label for="f_estado" class="form-label">Estado</label>
									<select class="form-select" id="f_estado" name="estado">
										<option value="">Todos</option>
										<option value="A" <?php echo $estadoF === 'A' ? 'selected' : ''; ?>>Activos</option>
										<option value="I" <?php echo $estadoF === 'I' ? 'selected' : ''; ?>>Inactivos</option>
									</select>
								</div>
							</div>
							</div>
							<div class="col-12 col-md-4 col-xl-auto d-flex align-items-end gap-2">
								<div class="flex-grow-1"><?php echo ds_boton_buscar(); ?></div>
								<?php if ($filtros): ?>
									<a href="<?php echo APP_URL; ?>torneoList/" class="btn btn-outline-secondary" title="Quitar los filtros">
										<i class="fas fa-eraser" aria-hidden="true"></i><span class="visually-hidden">Limpiar</span>
									</a>
								<?php endif; ?>
							</div>
						</div>
					</div>
				</form>

				<!-- =================== Resumen =================== -->
				<div class="tor-kpis mb-3">
					<div class="tor-kpi tor-kpi--total">
						<span class="tor-kpi__et">Torneos</span>
						<strong class="tor-kpi__val"><?php echo (int)$resumen['total']; ?></strong>
						<span class="tor-kpi__nota"><?php echo $filtros ? 'con estos criterios' : 'registrados'; ?></span>
					</div>
					<a class="tor-kpi" href="<?php echo $h($enlace(['cuando' => $cuandoF === 'curso' ? '' : 'curso'])); ?>" title="Ver sólo los que están en curso">
						<span class="tor-kpi__et">En curso</span>
						<strong class="tor-kpi__val text-warning-emphasis"><?php echo (int)$resumen['curso']; ?></strong>
						<span class="tor-kpi__nota">hoy</span>
					</a>
					<a class="tor-kpi" href="<?php echo $h($enlace(['cuando' => $cuandoF === 'proximo' ? '' : 'proximo'])); ?>" title="Ver sólo los próximos">
						<span class="tor-kpi__et">Próximos</span>
						<strong class="tor-kpi__val text-info-emphasis"><?php echo (int)$resumen['proximos']; ?></strong>
						<span class="tor-kpi__nota">aún no empiezan</span>
					</a>
					<div class="tor-kpi">
						<span class="tor-kpi__et">Equipos inscritos</span>
						<strong class="tor-kpi__val"><?php echo (int)$resumen['equipos']; ?></strong>
						<span class="tor-kpi__nota">en estos torneos</span>
					</div>
				</div>

				<!-- =================== Torneos =================== -->
				<div class="card ds-crud__lista" id="torneos-ingresados">
					<div class="card-header">
						<h3 class="card-title">
							<i class="fas fa-trophy me-2" aria-hidden="true"></i>Torneos
							<span class="badge text-bg-secondary ms-1"><?php echo (int)$resumen['total']; ?></span>
						</h3>
						<div class="card-tools">
							<button type="button" class="btn btn-tool" data-lte-toggle="card-collapse" title="Plegar o desplegar" aria-label="Plegar o desplegar"><i data-lte-icon="expand" class="fas fa-plus"></i><i data-lte-icon="collapse" class="fas fa-minus"></i></button>
						</div>
					</div>
					<div class="card-body">
						<table id="example1" class="table table-hover align-middle ds-crud__tabla" style="width:100%">
							<thead>
								<tr>
									<th>Torneo</th>
									<th>Fechas</th>
									<th class="text-center">Equipos</th>
									<th class="ds-col-opcional">Organizador</th>
									<th>Estado</th>
									<th class="text-end"><span class="visually-hidden">Acciones</span></th>
								</tr>
							</thead>
							<tbody>
								<?php echo $filasTorneos; ?>
							</tbody>
						</table>
					</div>
				</div>

				<?php if ($puedeCrear): ?>
					<button type="button" class="btn btn-primary tor-fab d-md-none" data-tor-nuevo aria-label="Nuevo torneo"><i class="fas fa-plus" aria-hidden="true"></i></button>
				<?php endif; ?>
			</div>
		</section>
      </div>

      <?php require_once "app/views/inc/footer.php"; ?>
    </div>

	<?php if ($puedeCrear || $puedeEditar): ?>
	<!-- =================== Registrar / editar =================== -->
	<div class="modal fade" id="modalTorneo" tabindex="-1" aria-labelledby="modalTorneoTitulo" aria-hidden="true">
		<div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
			<form class="modal-content FormularioAjax" id="torneo-form" action="<?php echo APP_URL; ?>app/ajax/torneoAjax.php" method="POST"
			      autocomplete="off" enctype="multipart/form-data" novalidate>
				<input type="hidden" name="modulo_torneo" id="tor_modulo" value="registrar">
				<input type="hidden" name="torneo_id" id="tor_id" value="0">
				<div class="modal-header">
					<h5 class="modal-title" id="modalTorneoTitulo"><i class="fas fa-trophy me-2" aria-hidden="true"></i><span>Nuevo torneo</span></h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
				</div>
				<div class="modal-body">
					<div class="row g-3">
						<div class="col-12">
							<label for="torneo_nombre" class="form-label">Nombre del torneo <span class="text-danger">*</span></label>
							<input type="text" class="form-control" id="torneo_nombre" name="torneo_nombre" maxlength="100" required placeholder="Por ejemplo: Copa Ciudad de Loja Sub-12">
							<div class="invalid-feedback">Escriba el nombre del torneo.</div>
						</div>
						<div class="col-12 col-md-5">
							<label for="torneo_ciudad" class="form-label">Ciudad <span class="text-danger">*</span></label>
							<input type="text" class="form-control" id="torneo_ciudad" name="torneo_ciudad" maxlength="50" required list="torCiudades">
							<datalist id="torCiudades">
								<?php foreach ($ciudades as $c): ?><option value="<?php echo $h($c); ?>"></option><?php endforeach; ?>
							</datalist>
							<div class="invalid-feedback">Escriba la ciudad.</div>
						</div>
						<div class="col-12 col-md-7">
							<label for="torneo_lugar" class="form-label">Lugar <span class="text-danger">*</span></label>
							<input type="text" class="form-control" id="torneo_lugar" name="torneo_lugar" maxlength="150" required placeholder="Estadio, complejo o cancha">
							<div class="invalid-feedback">Escriba el lugar.</div>
						</div>
						<div class="col-6 col-md-4">
							<label for="torneo_fechainicio" class="form-label">Inicio <span class="text-danger">*</span></label>
							<input type="date" class="form-control" name="torneo_fechainicio" id="torneo_fechainicio" required>
							<div class="invalid-feedback">Elija la fecha de inicio.</div>
						</div>
						<div class="col-6 col-md-4">
							<label for="torneo_fechafin" class="form-label">Finalización <span class="text-danger">*</span></label>
							<input type="date" class="form-control" name="torneo_fechafin" id="torneo_fechafin" required>
							<div class="invalid-feedback">No puede ser antes del inicio.</div>
						</div>
						<div class="col-12 col-md-4">
							<label for="torneo_organizador" class="form-label">Organizador</label>
							<input type="text" class="form-control" id="torneo_organizador" name="torneo_organizador" maxlength="100">
						</div>
						<div class="col-12">
							<label for="torneo_descripcion" class="form-label">Descripción</label>
							<textarea class="form-control" id="torneo_descripcion" name="torneo_descripcion" rows="2" maxlength="300" placeholder="Categorías, costo de inscripción, notas…"></textarea>
						</div>
						<div class="col-12">
							<label for="torneo_foto" class="form-label">Afiche o logo <span class="text-body-secondary small">(JPG o PNG, hasta 4 MB)</span></label>
							<div class="tor-foto">
								<img src="" alt="" class="tor-foto__img" id="torFotoVista" hidden>
								<div class="tor-foto__vacio" id="torFotoVacio" aria-hidden="true"><i class="fas fa-trophy"></i></div>
								<div class="flex-grow-1 min-w-0">
									<input type="file" class="form-control" name="torneo_foto" id="torneo_foto" accept="image/jpeg,image/png">
									<div class="form-text" id="torFotoAyuda">Opcional.</div>
								</div>
							</div>
						</div>
						<?php if ($conEscudo): ?>
							<?php /* El escudo de nuestro equipo en la imagen de la convocatoria. */ ?>
							<div class="col-12">
								<label for="torneo_escudo" class="form-label">Escudo de la escuela <span class="text-body-secondary small">(para la convocatoria)</span></label>
								<input type="hidden" name="torneo_escudo_quitar" id="torEscudoQuitar" value="0">
								<div class="tor-escudo">
									<div class="tor-escudo__marco" aria-hidden="true">
										<img src="" alt="" id="torEscudoVista" hidden>
										<i class="fas fa-shield-halved" id="torEscudoVacio"></i>
									</div>
									<div class="flex-grow-1 min-w-0">
										<div class="small fw-semibold" id="torEscudoEstado">El de la escuela</div>
										<input type="file" class="form-control mt-1" name="torneo_escudo" id="torneo_escudo" accept="image/png" aria-describedby="torEscudoAyuda">
										<div class="form-text" id="torEscudoAyuda">PNG con fondo transparente, hasta 4 MB. Si no elige uno, se usa el de la escuela.</div>
										<button type="button" class="btn btn-link btn-sm px-0" id="torEscudoEscuela" hidden>
											<i class="fas fa-rotate-left me-1" aria-hidden="true"></i>Usar el de la escuela</button>
									</div>
								</div>
							</div>
						<?php endif; ?>
					</div>
				</div>
				<div class="modal-footer tor-modal__pie">
					<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
					<button type="submit" class="btn btn-primary"><i class="fas fa-save me-1" aria-hidden="true"></i><span id="torGuardarTxt">Registrar torneo</span></button>
				</div>
			</form>
		</div>
	</div>
	<?php endif; ?>

	<?php if ($conRivales): ?>
	<!-- =================== Equipos rivales =================== -->
	<?php /* Tres «páginas» en un solo modal (a pantalla completa en el
	         teléfono): la lista, la ficha de un rival y el alta. La flecha
	         de la cabecera vuelve a la lista. */ ?>
	<div class="modal fade" id="modalRivales" tabindex="-1" aria-labelledby="rivTitulo" aria-hidden="true">
		<div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
			<div class="modal-content">
				<div class="modal-header gap-2">
					<button type="button" class="btn btn-link text-body p-1 riv-volver" id="rivVolver" aria-label="Volver a la lista" hidden>
						<i class="fas fa-arrow-left" aria-hidden="true"></i></button>
					<h5 class="modal-title text-truncate" id="rivTitulo">Equipos rivales</h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
				</div>
				<div class="modal-body p-0">

					<section id="rivPagLista">
						<div class="riv-herr">
							<div class="riv-buscar">
								<i class="fas fa-magnifying-glass" aria-hidden="true"></i>
								<input type="search" class="form-control" id="rivBuscar" placeholder="Buscar equipo" aria-label="Buscar equipo rival"
								       autocomplete="off" enterkeyhint="search">
							</div>
							<?php if ($rivCrear): ?>
								<button type="button" class="btn btn-primary riv-herr__nuevo" id="rivNuevo">
									<i class="fas fa-plus" aria-hidden="true"></i><span class="ms-1">Nuevo</span></button>
							<?php endif; ?>
						</div>
						<p class="small text-body-secondary px-3 pt-2 mb-0">
							Es la lista de «Equipo contrario» de la convocatoria. Toque un equipo para cambiar su nombre o su escudo.
						</p>
						<ul class="list-group list-group-flush riv-lista" id="rivLista" aria-live="polite"></ul>
						<div class="text-center text-body-secondary py-5 px-3" id="rivVacio" hidden></div>
					</section>

					<section id="rivPagFicha" class="p-3" hidden>
						<div class="riv-ficha__cabeza">
							<div class="riv-escudo riv-escudo--grande" id="rivFichaEscudo" aria-hidden="true"></div>
							<div class="min-w-0">
								<div class="fw-semibold fs-5 text-break" id="rivFichaNombre"></div>
								<div class="small text-body-secondary" id="rivFichaUsos"></div>
							</div>
						</div>

						<h6 class="riv-subtitulo">Escudo</h6>
						<div class="d-flex flex-wrap gap-2">
							<?php if ($rivCrear): ?>
								<label class="btn btn-outline-primary mb-0 riv-btn" for="rivArchivo">
									<i class="fas fa-upload me-1" aria-hidden="true"></i><span id="rivSubirTxt">Subir escudo</span></label>
								<input type="file" class="visually-hidden" id="rivArchivo" accept="image/png,image/jpeg,image/webp">
								<button type="button" class="btn btn-outline-primary riv-btn" id="rivAjustar" hidden>
									<i class="fas fa-crop-simple me-1" aria-hidden="true"></i>Ajustar</button>
							<?php endif; ?>
							<?php if ($rivEliminar): ?>
								<button type="button" class="btn btn-outline-danger riv-btn" id="rivQuitarEscudo" hidden>
									<i class="fas fa-trash-can me-1" aria-hidden="true"></i>Quitar escudo</button>
							<?php endif; ?>
						</div>
						<div class="form-text" id="rivEscudoAyuda">PNG, JPG o WEBP, hasta 4 MB. En PNG con fondo transparente sale tal cual; si tiene fondo, sale dentro de un círculo y puede ajustarlo. Sin escudo, salen sus iniciales.</div>

						<h6 class="riv-subtitulo">Nombre</h6>
						<form id="rivFormNombre" novalidate autocomplete="off">
							<label for="rivNombre" class="visually-hidden">Nombre del equipo</label>
							<div class="d-flex gap-2">
								<input type="text" class="form-control" id="rivNombre" maxlength="60" minlength="2" required
								       autocapitalize="words" enterkeyhint="done" <?php echo $puedeEditar ? '' : 'readonly'; ?>>
								<?php if ($puedeEditar): ?>
									<button type="submit" class="btn btn-primary riv-btn" id="rivGuardarNombre" disabled>Guardar</button>
								<?php endif; ?>
							</div>
							<div class="form-text" id="rivNombreAyuda">Así sale en la convocatoria, debajo de su escudo.</div>
						</form>

						<?php if ($rivEliminar): ?>
							<hr class="my-4">
							<button type="button" class="btn btn-link text-danger px-0" id="rivQuitar">
								<i class="fas fa-eye-slash me-1" aria-hidden="true"></i>Quitar de la lista</button>
							<div class="form-text mt-0">Deja de ofrecerse en la convocatoria. Si se vuelve a escribir, regresa.</div>
						<?php endif; ?>
					</section>

					<?php if ($rivCrear): ?>
						<?php /* Editor del escudo en el círculo (dist/js/escudo-circulo.js). */ ?>
						<section id="rivPagAjuste" class="p-3" hidden>
							<p class="small text-body-secondary mb-3" id="rivAjusteTexto"></p>
							<div id="rivAjusteHost"></div>
						</section>
						<section id="rivPagNuevo" class="p-3" hidden>
							<form id="rivFormNuevo" novalidate autocomplete="off">
								<label for="rivNuevoNombre" class="form-label">Nombre del equipo <span class="text-danger">*</span></label>
								<input type="text" class="form-control" id="rivNuevoNombre" maxlength="60" minlength="2" required
								       autocapitalize="words" enterkeyhint="done" placeholder="Por ejemplo: Academia Josué Tenorio">
								<div class="invalid-feedback">Escriba el nombre (2 letras como mínimo).</div>
								<label class="form-label mt-3 mb-1" for="rivNuevoArchivo">Escudo <span class="fw-normal text-body-secondary">(opcional)</span></label>
								<div class="d-flex align-items-center gap-2">
									<div class="riv-escudo" id="rivNuevoEscudo" aria-hidden="true"><i class="fas fa-shield-halved text-body-secondary"></i></div>
									<label class="btn btn-outline-primary mb-0 riv-btn" for="rivNuevoArchivo">
										<i class="fas fa-image me-1" aria-hidden="true"></i><span id="rivNuevoArchivoTxt">Elegir imagen</span></label>
									<input type="file" class="visually-hidden" id="rivNuevoArchivo" accept="image/png,image/jpeg,image/webp">
								</div>
								<div class="form-text" id="rivNuevoEscudoAyuda">PNG, JPG o WEBP, hasta 4 MB. Si tiene fondo, al agregar el equipo lo ajusta en el círculo.</div>
								<button type="submit" class="btn btn-primary w-100 mt-3 riv-btn" id="rivCrear">
									<i class="fas fa-plus me-1" aria-hidden="true"></i>Agregar a la lista</button>
							</form>
						</section>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</div>
	<?php endif; ?>

	<script src="<?php echo APP_URL; ?>app/views/dist/plugins/jquery/jquery.min.js"></script>
	<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/overlayscrollbars/js/overlayscrollbars.browser.es6.min.js"></script>
	<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/bootstrap5/js/bootstrap.bundle.min.js"></script>
	<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/datatables2/js/dataTables.min.js"></script>
	<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/datatables2/js/dataTables.bootstrap5.min.js"></script>
	<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/adminlte4/js/adminlte.min.js"></script>

	<script>
	document.addEventListener('DOMContentLoaded', function () {
		/* Sin el plugin responsive: en el teléfono cada fila es una ficha
		   (futbol.css, .ds-crud). El filtro de la tabla busca en lo cargado;
		   los criterios de búsqueda, en el servidor. */
		var tabla = new DataTable("#example1", {
			autoWidth: false,
			lengthChange: false,
			pageLength: 10,
			order: [[1, 'desc']],          /* los más recientes primero */
			columnDefs: [
				{ targets: [1, 4], type: 'string' },   /* data-order: fecha ISO y estado */
				{ targets: 2, type: 'num', className: 'text-center', searchable: false },
				{ targets: 5, orderable: false, searchable: false }
			],
			layout: {
				topStart: null,
				topEnd: 'search',
				bottomStart: 'info',
				bottomEnd: { paging: { firstLast: false } }
			},
			language: {
				emptyTable: <?php echo json_encode($filtros ? 'Ningún torneo coincide con los criterios de búsqueda' : 'Aún no hay torneos ingresados'); ?>,
				info: "_START_ a _END_ de _TOTAL_ torneos",
				infoEmpty: "Sin torneos",
				infoFiltered: "(filtrados de _MAX_)",
				search: "",
				searchPlaceholder: "Filtrar en la tabla…",
				zeroRecords: "Ningún torneo coincide con el filtro",
				paginate: { next: "Siguiente", previous: "Anterior" },
				aria: { sortAscending: ": ordenar de forma ascendente", sortDescending: ": ordenar de forma descendente" }
			}
		});

		/* Los selectores de los criterios filtran al elegirlos. */
		['f_anio', 'f_cuando', 'f_ciudad', 'f_estado'].forEach(function (id) {
			var s = document.getElementById(id);
			if (s) { s.addEventListener('change', function () { s.form.submit(); }); }
		});

		var modalEl = document.getElementById('modalTorneo');
		if (!modalEl) { return; }
		var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
		var form  = document.getElementById('torneo-form');
		var $ = function (id) { return document.getElementById(id); };
		var inicio = $('torneo_fechainicio'), fin = $('torneo_fechafin');

		/* La finalización no puede ser anterior al inicio (el servidor lo
		   rechaza igual: validarFechasTorneo). */
		function limitarFin() {
			fin.min = inicio.value || '';
			fin.setCustomValidity(inicio.value && fin.value && fin.value < inicio.value ? 'No puede ser antes del inicio' : '');
		}
		inicio.addEventListener('change', function () { if (!fin.value || fin.value < inicio.value) { fin.value = inicio.value; } limitarFin(); });
		fin.addEventListener('change', limitarFin);

		var foto = $('torneo_foto'), vista = $('torFotoVista'), vacio = $('torFotoVacio'), ayuda = $('torFotoAyuda');
		function mostrarFoto(url) {
			vista.hidden = !url; vacio.hidden = !!url;
			if (url) { vista.src = url; } else { vista.removeAttribute('src'); }
		}
		foto.addEventListener('change', function () {
			var f = foto.files && foto.files[0];
			if (!f) { return; }
			if (f.size > 4000 * 1024) { foto.value = ''; ayuda.innerHTML = '<span class="text-danger">La imagen supera los 4 MB: elija otra.</span>'; return; }
			mostrarFoto(URL.createObjectURL(f)); ayuda.textContent = f.name;
		});

		/* Escudo de la escuela: se ve el que saldrá en la convocatoria (el
		   propio del torneo, el recién elegido o el de la escuela). El
		   servidor exige PNG con fondo transparente; aquí sólo se avisa antes. */
		var escudo = {
			campo: $('torneo_escudo'), quitar: $('torEscudoQuitar'), vista: $('torEscudoVista'), vacio: $('torEscudoVacio'),
			estado: $('torEscudoEstado'), ayuda: $('torEscudoAyuda'), escuela: $('torEscudoEscuela'),
			deEscuela: <?php echo json_encode($escudoEscuela, JSON_UNESCAPED_SLASHES); ?>, propio: '', elegido: ''
		};
		var AYUDA_ESCUDO = escudo.ayuda ? escudo.ayuda.textContent : '';
		function pintarEscudo() {
			var url = escudo.elegido || (escudo.quitar.value === '1' ? '' : escudo.propio) || escudo.deEscuela;
			escudo.vista.hidden = !url; escudo.vacio.hidden = !!url;
			if (url) { escudo.vista.src = url; } else { escudo.vista.removeAttribute('src'); }
			var propio = !!escudo.elegido || (!!escudo.propio && escudo.quitar.value !== '1');
			escudo.estado.textContent = escudo.elegido ? 'Nuevo escudo para este torneo (se guarda al guardar)'
				: (propio ? 'Escudo propio de este torneo' : (escudo.deEscuela ? 'El de la escuela (Core › Organización)' : 'La escuela no tiene logo: saldrán sus iniciales'));
			escudo.escuela.hidden = !propio;
		}
		/* ¿El borde del PNG es transparente? Lo mismo que mira el servidor,
		   para avisar sin esperar al guardado. */
		function bordeTransparente(img) {
			var c = document.createElement('canvas'), w = c.width = img.naturalWidth, h = c.height = img.naturalHeight;
			var x = c.getContext('2d', { willReadFrequently: true }); x.drawImage(img, 0, 0);
			var d, total = 0, claros = 0;
			for (var i = 0; i < 50; i++) {
				var px = Math.round((w - 1) * i / 49), py = Math.round((h - 1) * i / 49);
				[[px, 0], [px, h - 1], [0, py], [w - 1, py]].forEach(function (p) {
					d = x.getImageData(p[0], p[1], 1, 1).data; total++; if (d[3] <= 54) { claros++; }
				});
			}
			return claros >= total * 0.3;
		}
		if (escudo.campo) {
			escudo.campo.addEventListener('change', function () {
				var f = escudo.campo.files && escudo.campo.files[0];
				escudo.elegido = ''; escudo.ayuda.textContent = AYUDA_ESCUDO; escudo.ayuda.classList.remove('text-danger');
				var malo = function (t) { escudo.campo.value = ''; escudo.ayuda.textContent = t; escudo.ayuda.classList.add('text-danger'); pintarEscudo(); };
				if (!f) { pintarEscudo(); return; }
				if (f.type !== 'image/png') { malo('El escudo debe ser PNG con fondo transparente.'); return; }
				if (f.size > 4 * 1024 * 1024) { malo('La imagen pesa más de 4 MB: elija otra.'); return; }
				var url = URL.createObjectURL(f), img = new Image();
				img.onload = function () {
					if (!bordeTransparente(img)) { URL.revokeObjectURL(url); malo('Ese PNG tiene fondo de color. Quítele el fondo (por ejemplo con remove.bg) y vuelva a elegirlo.'); return; }
					escudo.elegido = url; escudo.quitar.value = '0'; pintarEscudo();
				};
				img.onerror = function () { URL.revokeObjectURL(url); malo('No se pudo leer la imagen.'); };
				img.src = url;
			});
			escudo.escuela.addEventListener('click', function () {
				escudo.campo.value = ''; escudo.elegido = '';
				escudo.quitar.value = escudo.propio ? '1' : '0';
				escudo.ayuda.textContent = AYUDA_ESCUDO; escudo.ayuda.classList.remove('text-danger');
				pintarEscudo();
			});
		}

		/* Abrir: vacío para registrar, o con los datos de la fila para editar. */
		function abrir(d) {
			form.reset();
			form.classList.remove('was-validated');
			var editar = !!(d && d.id);
			d = d || {};
			$('tor_modulo').value = editar ? 'actualizar' : 'registrar';
			$('tor_id').value = editar ? d.id : 0;
			modalEl.querySelector('.modal-title span').textContent = editar ? 'Editar torneo' : 'Nuevo torneo';
			$('torGuardarTxt').textContent = editar ? 'Guardar cambios' : 'Registrar torneo';
			$('torneo_nombre').value = d.nombre || '';
			$('torneo_ciudad').value = d.ciudad || '';
			$('torneo_lugar').value = d.lugar || '';
			inicio.value = d.inicio || '';
			fin.value = d.fin || '';
			$('torneo_organizador').value = d.organizador || '';
			$('torneo_descripcion').value = d.descripcion || '';
			limitarFin();
			mostrarFoto(d.foto || '');
			ayuda.textContent = editar && d.foto ? 'Elija otra sólo si quiere reemplazar la actual.' : 'Opcional.';
			if (escudo.campo) { escudo.propio = d.escudo || ''; escudo.quitar.value = '0'; pintarEscudo(); }
			modal.show();
		}
		modalEl.addEventListener('shown.bs.modal', function () {
			/* En el teléfono no se enfoca: el teclado taparía el formulario. */
			if (window.matchMedia('(min-width: 768px)').matches) { $('torneo_nombre').focus(); }
		});

		document.querySelectorAll('[data-tor-nuevo]').forEach(function (b) { b.addEventListener('click', function () { abrir(null); }); });
		/* «Editar» es un enlace a /torneoList/{id}/; con JavaScript abre el
		   modal. Delegado: DataTables vuelve a pintar las filas al paginar. */
		document.getElementById('example1').addEventListener('click', function (e) {
			var a = e.target.closest('.tor-editar');
			if (!a || !a.getAttribute('data-torneo') || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) { return; }
			e.preventDefault();
			abrir(JSON.parse(a.getAttribute('data-torneo')));
		});

		/* Validación antes de la confirmación de ajax.js (que escucha el
		   mismo submit): si falta algo, se marca y no se envía. */
		form.addEventListener('submit', function (e) {
			limitarFin();
			if (!form.checkValidity()) {
				e.preventDefault(); e.stopImmediatePropagation();
				form.classList.add('was-validated');
				var malo = form.querySelector(':invalid'); if (malo) { malo.focus(); }
			}
		}, true);

		/* /torneoList/{id}/: abre ese torneo (aunque esté en otra página de la tabla). */
		var abrirId = <?php echo (int)$abrirId; ?>;
		if (abrirId) {
			var b = tabla.rows().nodes().toArray().map(function (tr) { return tr.querySelector('.tor-editar'); })
				.filter(function (x) { return x && x.getAttribute('data-torneo') && JSON.parse(x.getAttribute('data-torneo')).id === abrirId; })[0];
			if (b) { abrir(JSON.parse(b.getAttribute('data-torneo'))); }
		}
	});
	</script>

	<script src="<?php echo ds_recurso('ds_futbol/app/views/dist/js/ajax.js'); ?>" ></script>
	<script src="<?php echo ds_recurso('ds_futbol/app/views/dist/js/main.js'); ?>" ></script>
	<script src="<?php echo APP_URL; ?>app/views/dist/js/sweetalert2.all.min.js" ></script>

	<?php if ($conRivales): ?>
	<script src="<?php echo ds_recurso('ds_futbol/app/views/dist/js/escudo-circulo.js'); ?>"></script>
	<script>
	/*==================================================================
	| Equipos rivales: lista, ficha (nombre y escudo) y alta.
	|==================================================================
	| Todo pasa por convocatoriaAjax.php, que vuelve a validar sesión,
	| CSRF, permiso y datos: lo de aquí sólo evita viajes inútiles.
	*/
	document.addEventListener('DOMContentLoaded', function () {
		var AJAX = <?php echo json_encode(APP_URL . 'app/ajax/convocatoriaAjax.php', JSON_UNESCAPED_SLASHES); ?>;
		var PUEDE = { crear: <?php echo $rivCrear ? 'true' : 'false'; ?>, editar: <?php echo $puedeEditar ? 'true' : 'false'; ?>, eliminar: <?php echo $rivEliminar ? 'true' : 'false'; ?> };
		var datos = <?php echo json_encode(array_map(static fn($r) => ['id' => (int)$r['id'], 'nombre' => $r['nombre'], 'usos' => (int)$r['usos'], 'escudo' => (string)($r['escudo'] ?? '')], $rivalesAdm), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
		var g = function (id) { return document.getElementById(id); };
		var modalEl = g('modalRivales');
		var pag = { lista: g('rivPagLista'), ficha: g('rivPagFicha'), nuevo: g('rivPagNuevo'), ajuste: g('rivPagAjuste') };
		var titulo = g('rivTitulo'), volver = g('rivVolver'), lista = g('rivLista'), vacio = g('rivVacio'), buscar = g('rivBuscar');
		var actual = null, enPagina = 'lista', editorEsc = null;
		var toast = function (icono, texto) {
			Swal.fire({ toast: true, position: 'top', icon: icono, title: texto, showConfirmButton: false, timer: 3200, timerProgressBar: true });
		};
		var esc = function (t) { var s = document.createElement('span'); s.textContent = t; return s.innerHTML; };
		var normal = function (t) { return String(t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/\s+/g, ' ').trim(); };
		var orden = function () { datos.sort(function (a, b) { return a.nombre.localeCompare(b.nombre, 'es', { sensitivity: 'base' }); }); };
		/* Las iniciales, como el círculo que se dibuja en la imagen sin escudo. */
		var iniciales = function (n) {
			var p = normal(n).toUpperCase().split(' ').filter(function (x) { return x.length > 2 || /^\d+$/.test(x); });
			if (!p.length) { p = normal(n).toUpperCase().split(' '); }
			return p.slice(0, 2).map(function (x) { return x.charAt(0); }).join('');
		};
		/* «…_c.jpg»: no tiene el fondo transparente; en la imagen va dentro de un círculo y aquí también. */
		var enCirculo = EscudoCirculo.enCirculo;
		var escudoHtml = function (r) {
			if (!r.escudo) { return '<span>' + esc(iniciales(r.nombre)) + '</span>'; }
			var img = '<img src="' + esc(r.escudo) + '" alt="" data-ini="' + esc(iniciales(r.nombre)) + '">';
			return enCirculo(r.escudo) ? '<b class="riv-circulo">' + img + '</b>' : img;
		};
		var usosTxt = function (n) { return n === 0 ? 'Sin usar todavía' : (n === 1 ? 'Usado en 1 convocatoria' : 'Usado en ' + n + ' convocatorias'); };

		function enviar(campos) {
			var d = new FormData();
			Object.keys(campos).forEach(function (k) { d.append(k, campos[k]); });
			return fetch(AJAX, { method: 'POST', body: d, credentials: 'same-origin' })
				.then(function (r) { return r.json().catch(function () { return { ok: false, texto: 'Respuesta inesperada del servidor (' + r.status + ').' }; }); })
				.catch(function () { return { ok: false, texto: 'Sin conexión. Inténtelo de nuevo.' }; });
		}
		function ocupado(btn, si) {
			if (!btn) { return; }
			if (si) { btn._html = btn.innerHTML; btn.disabled = true; btn.classList.add('disabled');
				btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Guardando…'; }
			else { btn.disabled = false; btn.classList.remove('disabled'); if (btn._html) { btn.innerHTML = btn._html; } }
		}

		function mostrar(cual) {
			Object.keys(pag).forEach(function (k) { if (pag[k]) { pag[k].hidden = k !== cual; } });
			volver.hidden = cual === 'lista';
			titulo.textContent = { lista: 'Equipos rivales', nuevo: 'Nuevo equipo rival', ajuste: 'Ajustar escudo' }[cual] || 'Equipo rival';
			enPagina = cual;
			modalEl.querySelector('.modal-body').scrollTop = 0;
		}

		function pintarLista() {
			var q = normal(buscar.value);
			var vistos = datos.filter(function (r) { return !q || normal(r.nombre).indexOf(q) >= 0; });
			lista.innerHTML = vistos.map(function (r) {
				return '<li class="list-group-item p-0"><button type="button" class="riv-item" data-id="' + r.id + '">'
					+ '<span class="riv-escudo" aria-hidden="true">' + escudoHtml(r) + '</span>'
					+ '<span class="riv-item__texto"><span class="riv-item__nombre">' + esc(r.nombre) + '</span>'
					+ '<span class="riv-item__meta">' + (r.escudo ? '' : '<i class="fas fa-circle-exclamation text-warning me-1" aria-hidden="true"></i>Sin escudo · ') + usosTxt(r.usos) + '</span></span>'
					+ '<i class="fas fa-chevron-right text-body-secondary" aria-hidden="true"></i></button></li>';
			}).join('');
			vacio.hidden = vistos.length > 0;
			vacio.innerHTML = datos.length
				? 'Ningún equipo coincide con «' + esc(buscar.value.trim()) + '».'
				: '<i class="fas fa-shield-halved fa-2x d-block mb-2" aria-hidden="true"></i>Todavía no hay equipos rivales.'
				  + (PUEDE.crear ? '<br>Agréguelos con «Nuevo» o se guardan solos al generar una convocatoria.' : '');
			var c = g('rivCuenta'); if (c) { c.textContent = datos.length; }
		}

		function abrirFicha(id) {
			actual = datos.find(function (r) { return r.id === id; }) || null;
			if (!actual) { return; }
			pintarFicha();
			g('rivNombre').value = actual.nombre;
			g('rivNombre').classList.remove('is-invalid');
			g('rivNombreAyuda').textContent = 'Así sale en la convocatoria, debajo de su escudo.';
			g('rivNombreAyuda').classList.remove('text-danger');
			if (g('rivGuardarNombre')) { g('rivGuardarNombre').disabled = true; }
			mostrar('ficha');
		}
		function pintarFicha() {
			g('rivFichaEscudo').innerHTML = escudoHtml(actual);
			g('rivFichaNombre').textContent = actual.nombre;
			g('rivFichaUsos').textContent = usosTxt(actual.usos);
			if (g('rivSubirTxt')) { g('rivSubirTxt').textContent = actual.escudo ? 'Cambiar escudo' : 'Subir escudo'; }
			if (g('rivQuitarEscudo')) { g('rivQuitarEscudo').hidden = !actual.escudo; }
			if (g('rivAjustar')) { g('rivAjustar').hidden = !enCirculo(actual.escudo); }
		}
		function reemplazar(r) {
			datos = datos.filter(function (x) { return x.id !== r.id; });
			datos.push(r); orden();
			if (actual && actual.id === r.id) { actual = r; }
		}

		lista.addEventListener('click', function (e) {
			var b = e.target.closest('[data-id]');
			if (b) { abrirFicha(parseInt(b.getAttribute('data-id'), 10)); }
		});
		buscar.addEventListener('input', pintarLista);
		/* Un escudo que no carga (archivo borrado, sin conexión): sus iniciales, no un ícono roto. */
		modalEl.addEventListener('error', function (ev) {
			var im = ev.target;
			if (!im || im.tagName !== 'IMG' || !im.hasAttribute('data-ini')) { return; }
			var s = document.createElement('span'); s.textContent = im.getAttribute('data-ini');
			(im.parentNode.classList.contains('riv-circulo') ? im.parentNode : im).replaceWith(s);
		}, true);
		volver.addEventListener('click', function () {
			if (enPagina === 'ajuste') { cerrarAjuste(); return; }
			pintarLista(); mostrar('lista');
		});
		modalEl.addEventListener('hidden.bs.modal', function () {
			if (editorEsc) { editorEsc.cerrar(); editorEsc = null; }
			buscar.value = ''; pintarLista(); mostrar('lista');
		});

		/* Nombre: «Guardar» se activa sólo si cambió. */
		var nombre = g('rivNombre');
		nombre.addEventListener('input', function () {
			nombre.classList.remove('is-invalid');
			if (g('rivGuardarNombre')) { g('rivGuardarNombre').disabled = nombre.value.trim() === '' || nombre.value.replace(/\s+/g, ' ').trim() === actual.nombre; }
		});
		g('rivFormNombre').addEventListener('submit', function (e) {
			e.preventDefault();
			if (!PUEDE.editar || !actual) { return; }
			var v = nombre.value.replace(/\s+/g, ' ').trim();
			var ayuda = g('rivNombreAyuda');
			if (v.length < 2) { nombre.classList.add('is-invalid'); ayuda.textContent = 'Escriba el nombre (2 letras como mínimo).'; ayuda.classList.add('text-danger'); return; }
			var btn = g('rivGuardarNombre'); ocupado(btn, true);
			enviar({ modulo_convocatoria: 'actualizar_rival', rival_id: actual.id, nombre: v }).then(function (r) {
				ocupado(btn, false);
				if (!r.ok) { nombre.classList.add('is-invalid'); ayuda.textContent = r.texto || 'No se guardó el nombre.'; ayuda.classList.add('text-danger'); return; }
				reemplazar(r.rival); pintarFicha(); nombre.value = r.rival.nombre; btn.disabled = true;
				ayuda.textContent = 'Así sale en la convocatoria, debajo de su escudo.'; ayuda.classList.remove('text-danger');
				nombre.blur();
				toast('success', 'Nombre guardado.');
			});
		});

		/* Escudo: PNG, JPG o WEBP.
		   - PNG con fondo transparente: se sube tal cual (sin círculo).
		   - Con fondo: se abre el editor para encuadrarlo en el círculo
		     (agrandar, reducir, mover, color del fondo) y se sube con ese
		     encuadre; el servidor lo acota, lo recorta y lo guarda «…_c.jpg».
		   «Ajustar» vuelve a abrir el editor con el escudo ya guardado. */
		var archivo = g('rivArchivo'), ayudaEsc = g('rivEscudoAyuda'), AYUDA_ESC = ayudaEsc.textContent;
		function avisoEscudo(t, malo) { ayudaEsc.textContent = t; ayudaEsc.classList.toggle('text-danger', !!malo); }
		function subirEscudo(f, encuadre) {
			var campos = { modulo_convocatoria: 'subir_escudo_rival', rival_id: actual.id, escudo: f };
			if (encuadre) { Object.assign(campos, EscudoCirculo.campos(encuadre)); }
			return enviar(campos).then(function (r) {
				if (!r.ok || !r.rival) { return r.texto || 'No se subió el escudo.'; }
				reemplazar({ id: actual.id, nombre: actual.nombre, usos: actual.usos, escudo: r.rival.escudo });
				pintarFicha(); avisoEscudo(AYUDA_ESC, false);
				toast('success', enCirculo(r.rival.escudo) ? 'Escudo guardado en el círculo.' : 'Escudo guardado.');
				return true;
			});
		}
		function abrirAjuste(f, img, reajuste) {
			if (editorEsc) { editorEsc.cerrar(); }
			g('rivAjusteTexto').textContent = reajuste
				? 'Agrándelo, redúzcalo o muévalo dentro del círculo. Así sale en la imagen de la convocatoria.'
				: 'Este escudo tiene fondo: en la imagen sale dentro del círculo. Agrándelo, redúzcalo o muévalo hasta que se vea bien.';
			mostrar('ajuste');
			editorEsc = EscudoCirculo.editor(g('rivAjusteHost'), img, {
				reajuste: reajuste,
				alCancelar: cerrarAjuste,
				alGuardar: function (enc) {
					return subirEscudo(f, enc).then(function (r) { if (r === true) { cerrarAjuste(); } return r; });
				}
			});
			editorEsc.enfocar();
		}
		function cerrarAjuste() {
			if (editorEsc) { editorEsc.cerrar(); editorEsc = null; }
			mostrar('ficha');
		}
		/* Un escudo elegido (en la ficha o al crear el equipo): transparente se
		   sube directo; con fondo, al editor del círculo. */
		function procesarArchivo(f) {
				if (!f || !actual) { return; }
				if (['image/png', 'image/jpeg', 'image/webp'].indexOf(f.type) < 0) { avisoEscudo('El escudo debe ser una imagen PNG, JPG o WEBP.', true); return; }
				if (f.size > 4 * 1024 * 1024) { avisoEscudo('La imagen pesa más de 4 MB: elija otra.', true); return; }
				EscudoCirculo.cargar(f).then(function (img) {
					if (f.type === 'image/png' && EscudoCirculo.esTransparente(img)) {
						var caja = g('rivFichaEscudo'); caja.classList.add('is-cargando');
						avisoEscudo('Subiendo…', false);
						subirEscudo(f, null).then(function (r) {
							caja.classList.remove('is-cargando');
							if (r !== true) { avisoEscudo(r, true); }
						});
						return;
					}
					avisoEscudo(AYUDA_ESC, false);
					abrirAjuste(f, img, false);
				}, function () { avisoEscudo('No se pudo leer la imagen. Elija otra.', true); });
		}
		if (archivo) {
			archivo.addEventListener('change', function () {
				var f = archivo.files && archivo.files[0];
				archivo.value = '';
				procesarArchivo(f);
			});
		}
		if (g('rivAjustar')) {
			g('rivAjustar').addEventListener('click', function () {
				if (!actual || !enCirculo(actual.escudo)) { return; }
				var b = g('rivAjustar'); b.disabled = true;
				EscudoCirculo.desdeUrl(actual.escudo).then(function (f) {
					return EscudoCirculo.cargar(f).then(function (img) { abrirAjuste(f, img, true); });
				}).catch(function () { toast('error', 'No se pudo abrir el escudo guardado.'); })
				.then(function () { b.disabled = false; });
			});
		}
		if (g('rivQuitarEscudo')) {
			g('rivQuitarEscudo').addEventListener('click', function () {
				if (!actual || !actual.escudo) { return; }
				Swal.fire({ icon: 'question', title: '¿Quitar el escudo?', html: 'En la convocatoria de «<strong>' + esc(actual.nombre) + '</strong>» saldrán sus iniciales.',
					showCancelButton: true, confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc3545' })
				.then(function (res) {
					if (!res.isConfirmed) { return; }
					enviar({ modulo_convocatoria: 'quitar_escudo_rival', rival_id: actual.id }).then(function (r) {
						if (!r.ok) { toast('error', r.texto || 'No se quitó el escudo.'); return; }
						reemplazar({ id: actual.id, nombre: actual.nombre, usos: actual.usos, escudo: '' });
						pintarFicha(); toast('success', 'Escudo quitado.');
					});
				});
			});
		}
		if (g('rivQuitar')) {
			g('rivQuitar').addEventListener('click', function () {
				if (!actual) { return; }
				Swal.fire({ icon: 'question', title: '¿Quitar de la lista?',
					html: '«<strong>' + esc(actual.nombre) + '</strong>» dejará de ofrecerse en la convocatoria. Si lo vuelve a escribir, regresa.',
					showCancelButton: true, confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc3545' })
				.then(function (res) {
					if (!res.isConfirmed) { return; }
					enviar({ modulo_convocatoria: 'eliminar_rival', rival_id: actual.id }).then(function (r) {
						if (!r.ok) { toast('error', r.texto || 'No se quitó.'); return; }
						var n = actual.nombre;
						datos = datos.filter(function (x) { return x.id !== actual.id; }); actual = null;
						pintarLista(); mostrar('lista'); toast('success', '«' + n + '» quitado de la lista.');
					});
				});
			});
		}

		/* Alta: sólo el nombre; luego se abre su ficha para subir el escudo. */
		if (g('rivNuevo')) {
			g('rivNuevo').addEventListener('click', function () {
				var f = g('rivFormNuevo'); f.reset(); f.classList.remove('was-validated');
				elegirNuevo(null);
				g('rivNuevoNombre').value = buscar.value.trim();
				mostrar('nuevo');
				setTimeout(function () { g('rivNuevoNombre').focus(); }, 150);
			});
			/* El escudo elegido al crear: vista previa aquí; se sube después de crear el equipo. */
			var nuevoArchivo = null, AYUDA_NUEVO = g('rivNuevoEscudoAyuda').textContent;
			function elegirNuevo(f) {
				var caja = g('rivNuevoEscudo'), ayuda = g('rivNuevoEscudoAyuda');
				var viejo = caja.querySelector('img'); if (viejo) { URL.revokeObjectURL(viejo.src); }
				ayuda.classList.remove('text-danger'); ayuda.textContent = AYUDA_NUEVO;
				if (f && ['image/png', 'image/jpeg', 'image/webp'].indexOf(f.type) < 0) { f = null; ayuda.textContent = 'El escudo debe ser una imagen PNG, JPG o WEBP.'; ayuda.classList.add('text-danger'); }
				else if (f && f.size > 4 * 1024 * 1024) { f = null; ayuda.textContent = 'La imagen pesa más de 4 MB: elija otra.'; ayuda.classList.add('text-danger'); }
				nuevoArchivo = f;
				caja.innerHTML = f ? '<img src="' + URL.createObjectURL(f) + '" alt="">' : '<i class="fas fa-shield-halved text-body-secondary"></i>';
				g('rivNuevoArchivoTxt').textContent = f ? 'Cambiar imagen' : 'Elegir imagen';
			}
			g('rivNuevoArchivo').addEventListener('change', function () {
				var i = g('rivNuevoArchivo'), f = i.files && i.files[0]; i.value = '';
				if (f) { elegirNuevo(f); }
			});
			g('rivFormNuevo').addEventListener('submit', function (e) {
				e.preventDefault();
				var f = g('rivFormNuevo'), campo = g('rivNuevoNombre');
				campo.value = campo.value.replace(/\s+/g, ' ').trim();
				if (!f.checkValidity()) { f.classList.add('was-validated'); campo.focus(); return; }
				var btn = g('rivCrear'); ocupado(btn, true);
				enviar({ modulo_convocatoria: 'crear_rival', nombre: campo.value }).then(function (r) {
					ocupado(btn, false);
					if (!r.ok) {
						/* Ya estaba: se abre el que existe. */
						if (r.id) { toast('info', r.texto); abrirFicha(r.id); return; }
						toast('error', r.texto || 'No se agregó.'); return;
					}
					reemplazar(r.rival); buscar.value = ''; pintarLista();
					abrirFicha(r.rival.id);
					/* Con el escudo elegido: se sube (o se abre el editor del círculo). */
					var esc = nuevoArchivo; elegirNuevo(null);
					if (esc) { procesarArchivo(esc); }
					toast('success', r.volvio ? '«' + r.rival.nombre + '» volvió a la lista.' : '«' + r.rival.nombre + '» agregado.');
				});
			});
		}

		orden(); pintarLista();
	});
	</script>
	<?php endif; ?>

	<style>
		.tor-cabecera { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; justify-content: space-between; }
		.tor-cabecera__acciones { display: flex; flex-wrap: wrap; gap: .5rem; }

		/* Equipos rivales. Filas de 64 px como mínimo: se tocan con el pulgar. */
		.riv-herr { position: sticky; top: 0; z-index: 2; display: flex; gap: .5rem; padding: .75rem 1rem;
		            background: var(--bs-body-bg); border-bottom: 1px solid var(--bs-border-color-translucent); }
		.riv-buscar { position: relative; flex: 1; min-width: 0; }
		.riv-buscar i { position: absolute; left: .85rem; top: 50%; transform: translateY(-50%); color: var(--bs-secondary-color); pointer-events: none; }
		/* 16 px: con menos, el iPhone acerca la pantalla al enfocar. */
		.riv-buscar input, #modalRivales .form-control { font-size: 1rem; min-height: 2.75rem; }
		.riv-buscar input { padding-left: 2.4rem; }
		.riv-herr__nuevo, .riv-btn { min-height: 2.75rem; white-space: nowrap; display: inline-flex; align-items: center; justify-content: center; }
		.riv-item { display: flex; align-items: center; gap: .85rem; width: 100%; min-height: 4rem; padding: .55rem 1rem;
		            border: 0; background: none; text-align: left; color: inherit; }
		.riv-item:hover, .riv-item:focus-visible { background: var(--bs-tertiary-bg); }
		.riv-item__texto { flex: 1; min-width: 0; display: flex; flex-direction: column; }
		.riv-item__nombre { font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
		.riv-item__meta { font-size: .8rem; color: var(--bs-secondary-color); }
		/* El escudo sobre cuadros: así se nota si es transparente. Sin
		   escudo, sus iniciales en el círculo de la imagen. */
		.riv-escudo { flex: 0 0 auto; width: 2.9rem; height: 2.9rem; border-radius: .5rem; display: grid; place-items: center; overflow: hidden;
		              background: repeating-conic-gradient(#eef0f3 0 25%, #fff 0 50%) 0 0 / 10px 10px; border: 1px solid var(--bs-border-color-translucent); }
		.riv-escudo img { max-width: 88%; max-height: 88%; object-fit: contain; }
		.riv-escudo span { width: 100%; height: 100%; display: grid; place-items: center; border-radius: 50%;
		                   background: #13294B; color: #D4A73C; font-weight: 700; font-size: .9rem; border: 2px solid #D4A73C; }
		.riv-escudo--grande { width: 6.5rem; height: 6.5rem; border-radius: .75rem; }
		.riv-escudo--grande span { font-size: 2rem; border-width: 3px; }
		.riv-escudo.is-cargando { opacity: .5; }
		/* Escudo con fondo: dentro del círculo con aro, como en la imagen. */
		.riv-escudo .riv-circulo { width: 100%; height: 100%; display: grid; place-items: center; overflow: hidden; border-radius: 50%;
		                           background: #fff; border: 2px solid #D4A73C; }
		/* Ya viene encuadrado en un cuadrado (el editor): llena el círculo, como en la imagen. */
		.riv-escudo .riv-circulo img { width: 100%; height: 100%; max-width: none; max-height: none; object-fit: cover; }
		.riv-escudo--grande .riv-circulo { border-width: 3px; }
		.riv-ficha__cabeza { display: flex; align-items: center; gap: 1rem; }
		.riv-subtitulo { font-size: .75rem; text-transform: uppercase; letter-spacing: .05em; color: var(--bs-secondary-color);
		                 font-weight: 600; margin: 1.5rem 0 .5rem; }
		.riv-volver { font-size: 1.1rem; }
		@media (min-width: 576px) { #modalRivales .modal-body { min-height: 24rem; } }
		.min-w-0 { min-width: 0; }

		.tor-filtros__cab { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
		.tor-filtros .form-label { font-size: .8rem; font-weight: 600; color: var(--bs-secondary-color); margin-bottom: .25rem; }
		.tor-filtros__plegar { white-space: nowrap; flex: 0 0 auto; }
		.tor-filtros__plegar[aria-expanded="true"] .fa-chevron-down { transform: rotate(180deg); }
		@media (min-width: 768px) { .tor-filtros__extra { display: contents !important; } }

		.tor-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .75rem; }
		.tor-kpi { display: flex; flex-direction: column; gap: .1rem; padding: .8rem 1rem; border-radius: var(--ds-radius-sm, 10px);
		           background: var(--bs-body-bg); border: 1px solid var(--bs-border-color); color: inherit; text-decoration: none; min-width: 0; }
		a.tor-kpi:hover { background: var(--bs-tertiary-bg); }
		.tor-kpi__et { font-size: .75rem; text-transform: uppercase; letter-spacing: .04em; color: var(--bs-secondary-color); font-weight: 600; }
		.tor-kpi__val { font-size: 1.45rem; line-height: 1.2; font-variant-numeric: tabular-nums; }
		.tor-kpi__nota { font-size: .8rem; color: var(--bs-secondary-color); }
		.tor-kpi--total { border-top: 3px solid var(--bs-primary); }
		.tor-momento { margin-left: .35rem; font-weight: 600; }

		.tor-foto { display: flex; gap: .75rem; align-items: center; }
		.tor-foto__img, .tor-foto__vacio { width: 64px; height: 64px; flex: 0 0 auto; border-radius: 8px; object-fit: cover; border: 1px solid var(--bs-border-color); }
		.tor-foto__vacio { display: grid; place-items: center; background: var(--bs-tertiary-bg); color: var(--bs-secondary-color); font-size: 1.3rem; }
		.tor-foto__vacio[hidden], .tor-foto__img[hidden] { display: none; }

		/* El escudo sobre un fondo a cuadros: así se ve si es transparente. */
		.tor-escudo { display: flex; gap: .75rem; align-items: flex-start; }
		.tor-escudo__marco { width: 72px; height: 72px; flex: 0 0 auto; border-radius: 8px; border: 1px solid var(--bs-border-color);
		                     display: grid; place-items: center; overflow: hidden; color: var(--bs-secondary-color); font-size: 1.5rem;
		                     background: repeating-conic-gradient(#e9ecef 0 25%, #fff 0 50%) 0 0 / 12px 12px; }
		.tor-escudo__marco img { max-width: 64px; max-height: 64px; object-fit: contain; }
		.tor-escudo__marco [hidden] { display: none; }

		.tor-fab { position: fixed; right: 1rem; bottom: 1.25rem; z-index: 1030; width: 3.5rem; height: 3.5rem; border-radius: 50%;
		           font-size: 1.3rem; box-shadow: 0 .4rem 1rem rgba(0,0,0,.25); display: grid; place-items: center; padding: 0; }

		@media (max-width: 991.98px) { .tor-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
		@media (max-width: 767.98px) {
			.tor-nuevo { display: none; }
			.tor-kpi { padding: .65rem .8rem; }
			.tor-kpi__val { font-size: 1.2rem; }
			.app-content { padding-bottom: 5rem; }
			.tor-modal__pie { flex-direction: column-reverse; align-items: stretch; }
			.tor-modal__pie .btn { width: 100%; margin: 0; min-height: 2.9rem; }
		}
	</style>
  </body>
</html>
