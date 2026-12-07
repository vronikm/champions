<?php
/*
|--------------------------------------------------------------------------
| Convocatoria de un partido — convocatoria/{torneo}/{equipo}/
|--------------------------------------------------------------------------
| Se abre desde Torneos › Equipos (botón «Convocatoria», al lado de
| «Jugadores»). Se llenan los datos del partido, se marcan los convocados y
| se genera la imagen para compartirla con los representantes.
|
| La convocatoria no se guarda: la imagen la dibuja convocatoriaImagen/{equipo}/
| con la plantilla activa de Core › Convocatoria, y valida otra vez en el
| servidor todo lo que se valida aquí. Sí se guardan los rivales nuevos y la
| posición de juego que se cambie en «Convocados».
|
| Pensada para el celular: una columna, botones grandes y «Compartir» con
| el menú del teléfono (WhatsApp) cuando el navegador lo permite.
*/
	use app\controllers\convocatoriaController;
	$insConv = new convocatoriaController();

	$torneoId = ds_id_de_url($url, 1, APP_URL . 'torneoList/');
	$equipoId = ds_id_de_url($url, 2, APP_URL . 'torneoList/');

	$equipo = $insConv->equipo((int)$equipoId);
	if ($equipo === null) {
		header("Location: " . APP_URL . "equipoList/" . (int)$torneoId . "/");
		exit();
	}

	$h   = static fn($v) => htmlspecialchars(html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');
	$dec = static fn($v) => html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8');

	$jugadores  = $insConv->jugadores((int)$equipoId);
	$plantilla  = $insConv->plantilla();
	$urlEquipos = APP_URL . 'equipoList/' . (int)$equipo['equipo_torneoid'] . '/';
	$urlImagen  = APP_URL . 'convocatoriaImagen/' . (int)$equipoId . '/';
	$maximo     = convocatoriaController::MAX_JUGADORES;

	/* Rivales guardados (migración 108). Guardar uno nuevo exige «crear» en
	   Torneos y quitarlo «eliminar»: lo comprueba también convocatoriaAjax. */
	$rivales      = $insConv->rivales((int)$equipo['equipo_torneoid']);
	$rivalGuardar = puede_crear('torneoList');
	$rivalQuitar  = puede_eliminar('torneoList');

	/* Posición de juego en «Convocados»: quien puede editar Torneos la
	   guarda al elegirla (convocatoriaAjax › actualizar_posicion); los demás
	   la cambian sólo para la imagen. */
	$posiciones = $insConv->posiciones();
	$posEditar  = puede_editar('torneoList');
	$conFiltro  = count($jugadores) > 10;
	$normalizar = static function (string $t): string {
		$t = mb_strtolower($t, 'UTF-8');
		$t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
		return trim(preg_replace('/\s+/u', ' ', $t) ?? '');
	};

	/* Lo que pide la plantilla activa (migración 109): escudos, profesor e
	   indicaciones. Sin la 109 o con la pieza apagada, el campo no sale. */
	$conEscudos  = $plantilla !== null && ($plantilla['escudos_activo'] ?? 'N') === 'S';
	$conProfesor = $plantilla !== null && isset($plantilla['profesor_x']) && trim((string)$plantilla['profesor_texto']) !== '';
	$conIndic    = $plantilla !== null && ($plantilla['indic_activo'] ?? 'N') === 'S';
	$indicBase   = $conIndic ? convocatoriaController::indicacionesLimpias((string)$plantilla['indic_texto']) : '';
	$escudoSubir = $conEscudos && $rivalGuardar;
	$escudoQuitar = $conEscudos && $rivalQuitar;

	$tituloVista = 'Convocatoria';
	$extras      = array (0 => 'swal',);
	require_once "app/views/inc/cabecera.php";
?>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
<div class="app-wrapper ds-core">

	<?php require_once "app/views/inc/navbar.php"; ?>
	<?php require_once "app/views/inc/main-sidebar.php"; ?>

	<div class="app-main">
		<div class="app-content-header">
			<div class="container-fluid">
				<div class="row mb-2 g-2 align-items-center">
					<div class="col-sm-7">
						<h4 class="m-0">Convocatoria</h4>
						<p class="small text-body-secondary mb-0">
							<i class="fas fa-shield-halved me-1" aria-hidden="true"></i><strong><?php echo $h($equipo['equipo_nombre']); ?></strong>
							· <?php echo $h($equipo['equipo_categoria']); ?> · <?php echo $h($equipo['torneo_nombre']); ?>
						</p>
					</div>
					<div class="col-sm-5 d-flex flex-column align-items-sm-end gap-2">
						<ol class="breadcrumb mb-0 d-none d-sm-flex">
							<li class="breadcrumb-item"><a href="<?php echo APP_URL; ?>torneoList/">Torneos</a></li>
							<li class="breadcrumb-item"><a href="<?php echo $urlEquipos; ?>">Equipos</a></li>
							<li class="breadcrumb-item active" aria-current="page">Convocatoria</li>
						</ol>
						<?php /* Regresar: a los equipos del torneo, de donde se llega. En el
								 teléfono las migas no se ven, así que es la única salida. */ ?>
						<?php echo ds_boton('volver', 'Regresar', ['href' => $urlEquipos, 'estilo' => 'secondary', 'class' => 'btn-sm align-self-start align-self-sm-end', 'id' => 'btnRegresar']); ?>
					</div>
				</div>
			</div>
		</div>

		<section class="app-content">
			<div class="container-fluid">

				<?php if ($plantilla === null): ?>
					<div class="alert alert-warning" role="alert">
						<i class="fas fa-triangle-exclamation me-1" aria-hidden="true"></i>
						No hay una plantilla de convocatoria activa. Se configura en <strong>Core › Convocatoria</strong>
						(migración <code>107_convocatoria.sql</code>).
					</div>
				<?php endif; ?>

				<?php if ($jugadores === []): ?>
					<div class="card">
						<div class="card-body text-center py-5">
							<i class="fas fa-users-slash fa-2x text-body-secondary mb-3" aria-hidden="true"></i>
							<p class="mb-3">Este equipo todavía no tiene jugadores asignados.</p>
							<a href="<?php echo APP_URL . 'jugadorNew/' . (int)$equipo['equipo_torneoid'] . '/' . (int)$equipoId . '/'; ?>" class="btn btn-primary">
								<i class="fas fa-user-plus me-1" aria-hidden="true"></i>Asignar jugadores</a>
						</div>
					</div>
				<?php else: ?>

				<form id="formConvocatoria" class="row g-3" novalidate autocomplete="off">
					<div class="col-12 col-lg-6">

						<div class="card mb-3">
							<div class="card-header"><h3 class="card-title"><i class="fas fa-futbol me-2" aria-hidden="true"></i>Datos del partido</h3></div>
							<div class="card-body">
								<div class="mb-3">
									<label for="conv_torneo" class="form-label">Torneo</label>
									<input type="text" class="form-control" id="conv_torneo" name="torneo" maxlength="80"
									       value="<?php echo $h($equipo['torneo_nombre']); ?>">
								</div>
								<?php /* Equipo contrario: busca en los rivales guardados mientras
								         se escribe; uno nuevo se guarda al generar (torneo_rival). */ ?>
								<div class="mb-3 ds-rival">
									<label for="conv_rival" class="form-label">Equipo contrario <span class="text-danger" aria-hidden="true">*</span></label>
									<div class="ds-rival__campo">
										<i class="fas fa-shield-halved ds-rival__icono" aria-hidden="true"></i>
										<input type="text" class="form-control ds-rival__input" id="conv_rival" name="rival"
										       maxlength="60" minlength="2" required autocomplete="off" autocapitalize="words" enterkeyhint="done"
										       placeholder="<?php echo $rivales ? 'Busque o escriba el rival' : 'Escriba el nombre del rival'; ?>"
										       role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="rivalLista"
										       aria-describedby="rivalAyuda">
										<button type="button" class="ds-rival__limpiar" id="rivalLimpiar" aria-label="Borrar el equipo contrario" hidden>
											<i class="fas fa-circle-xmark" aria-hidden="true"></i></button>
										<ul class="ds-rival__lista list-unstyled m-0" id="rivalLista" role="listbox" aria-label="Rivales guardados" hidden></ul>
									</div>
									<div class="ds-rival__recientes" id="rivalRecientes" hidden>
										<span class="ds-rival__recientes-titulo">Recientes</span>
										<div class="ds-rival__chips" id="rivalChips"></div>
									</div>
									<div class="form-text" id="rivalAyuda" aria-live="polite"></div>
									<?php if ($conEscudos): ?>
										<?php /* Escudo del rival: queda guardado con él (torneo_rival.rival_escudo).
										         El de nuestro equipo es el logo de Core › Organización. */ ?>
										<div class="ds-escudo" id="escudoRival" hidden>
											<span class="ds-escudo__marco" id="escudoMarco"><i class="fas fa-shield-halved" aria-hidden="true"></i></span>
											<div class="ds-escudo__texto">
												<span class="d-block fw-semibold small">Escudo del rival</span>
												<span class="d-block small text-body-secondary" id="escudoAyuda" aria-live="polite"></span>
											</div>
											<?php if ($escudoSubir): ?>
												<label class="btn btn-outline-primary btn-sm ds-escudo__btn mb-0" for="escudoArchivo" id="escudoSubir">
													<i class="fas fa-upload" aria-hidden="true"></i><span class="ms-1" id="escudoSubirTexto">Subir</span></label>
												<?php /* Sin «name»: no viaja con el formulario de la imagen. */ ?>
												<input type="file" class="visually-hidden" id="escudoArchivo" accept="image/png,image/jpeg,image/webp" data-no-invalida>
												<button type="button" class="btn btn-link btn-sm ds-escudo__btn" id="escudoAjustar" aria-label="Ajustar el escudo en el círculo" title="Ajustar en el círculo" hidden>
													<i class="fas fa-crop-simple" aria-hidden="true"></i></button>
											<?php endif; ?>
											<?php if ($escudoQuitar): ?>
												<button type="button" class="btn btn-link btn-sm text-danger ds-escudo__btn" id="escudoQuitar" aria-label="Quitar el escudo del rival" title="Quitar el escudo" hidden>
													<i class="fas fa-trash-can" aria-hidden="true"></i></button>
											<?php endif; ?>
										</div>
									<?php endif; ?>
								</div>
								<div class="row g-2 mb-3">
									<div class="col-7">
										<label for="conv_fecha" class="form-label">Fecha <span class="text-danger" aria-hidden="true">*</span></label>
										<input type="date" class="form-control" id="conv_fecha" name="fecha" required>
									</div>
									<div class="col-5">
										<label for="conv_hora" class="form-label">Hora <span class="text-danger" aria-hidden="true">*</span></label>
										<input type="time" class="form-control" id="conv_hora" name="hora" required step="300">
									</div>
								</div>
								<div>
									<label for="conv_lugar" class="form-label">Lugar <span class="text-danger" aria-hidden="true">*</span></label>
									<input type="text" class="form-control" id="conv_lugar" name="lugar" maxlength="100" required
									       value="<?php echo $h($equipo['torneo_lugar']); ?>" placeholder="Estadio, cancha, dirección">
								</div>
								<?php if ($conProfesor): ?>
									<div class="mt-3">
										<label for="conv_profesor" class="form-label">Profesor a cargo</label>
										<input type="text" class="form-control" id="conv_profesor" name="profesor" maxlength="80"
										       autocapitalize="words" value="<?php echo $h($equipo['profesor']); ?>"
										       placeholder="Nombre del profesor" aria-describedby="profesorAyuda">
										<div class="form-text" id="profesorAyuda"><?php echo $equipo['profesor'] !== ''
											? 'El profesor asignado al equipo. Puede cambiarlo para esta imagen.'
											: 'El equipo no tiene profesor asignado. Si lo deja vacío, la línea no sale.'; ?></div>
									</div>
								<?php endif; ?>
							</div>
						</div>

						<?php if ($conIndic): ?>
							<?php /* Indicaciones: salen las de la plantilla (Core › Convocatoria);
							         lo que se cambie aquí vale para la imagen y se recuerda en
							         este navegador para el equipo. */ ?>
							<div class="card mb-3">
								<div class="card-header d-flex align-items-center justify-content-between gap-2">
									<h3 class="card-title mb-0"><i class="fas fa-clipboard-list me-2" aria-hidden="true"></i>Indicaciones</h3>
									<button type="button" class="btn btn-link btn-sm p-0 ms-auto" id="indicRestablecer" hidden>
										<i class="fas fa-rotate-left me-1" aria-hidden="true"></i>Restablecer</button>
								</div>
								<div class="card-body">
									<label for="conv_indic" class="visually-hidden">Indicaciones importantes</label>
									<textarea class="form-control ds-conv__indic" id="conv_indic" name="indicaciones" rows="5"
									          maxlength="1200" aria-describedby="indicAyuda"><?php echo $h($indicBase); ?></textarea>
									<div class="form-text" id="indicAyuda">
										Una indicación por línea, hasta 8 (de 140 letras cada una).
										Si lo deja vacío, el bloque no sale.
									</div>
								</div>
							</div>
						<?php endif; ?>

						<div class="card mb-3">
							<div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
								<h3 class="card-title mb-0"><i class="fas fa-users me-2" aria-hidden="true"></i>Convocados
									<span class="badge text-bg-primary ms-1" id="cuentaConvocados"><?php echo count($jugadores); ?></span>
									<span class="small text-body-secondary fw-normal">de <?php echo count($jugadores); ?></span></h3>
								<div class="btn-group btn-group-sm" role="group" aria-label="Marcar jugadores">
									<button type="button" class="btn btn-outline-secondary" data-marcar="1">Todos</button>
									<button type="button" class="btn btn-outline-secondary" data-marcar="0">Ninguno</button>
								</div>
							</div>
							<div class="ds-conv__herramientas">
								<?php /* El 0 oculto viaja siempre; si el interruptor está
								         encendido, su 1 va después y es el que vale. */ ?>
								<input type="hidden" name="mostrar_pos" value="0">
								<div class="form-check form-switch m-0 ds-conv__switch">
									<input class="form-check-input" type="checkbox" role="switch" id="conv_mostrar_pos" name="mostrar_pos" value="1" checked>
									<label class="form-check-label" for="conv_mostrar_pos">Mostrar la posición en la imagen</label>
								</div>
								<?php if ($conFiltro): ?>
									<div class="ds-conv__buscar">
										<i class="fas fa-magnifying-glass" aria-hidden="true"></i>
										<?php /* Sin «name»: no viaja con el formulario ni cambia la imagen. */ ?>
										<input type="search" class="form-control" id="filtroJugador" placeholder="Buscar jugador"
										       aria-label="Buscar jugador en la lista" aria-controls="listaConvocados" autocomplete="off" enterkeyhint="search" data-no-invalida>
									</div>
								<?php endif; ?>
								<p class="small text-body-secondary m-0" id="ayudaPosicion">
									<i class="fas fa-circle-info me-1" aria-hidden="true"></i><?php echo $posEditar
										? 'La posición se guarda al elegirla. Si el alumno no tiene una en su ficha, también queda allí.'
										: 'Puede cambiar la posición sólo para esta imagen: no se guarda.'; ?>
								</p>
							</div>
							<ul class="list-group list-group-flush ds-conv__lista" id="listaConvocados">
								<?php foreach ($jugadores as $j):
									$jid = (int)$j['id'];
									$corto = htmlspecialchars($j['corto'], ENT_QUOTES, 'UTF-8'); ?>
									<li class="list-group-item ds-conv__fila" data-buscar="<?php echo htmlspecialchars($normalizar($j['completo']), ENT_QUOTES, 'UTF-8'); ?>">
										<input class="form-check-input ds-conv__check" type="checkbox" id="convJ<?php echo $jid; ?>" name="j[]" value="<?php echo $jid; ?>" checked>
										<label class="ds-conv__nombre" for="convJ<?php echo $jid; ?>">
											<span class="d-block fw-semibold"><?php echo $corto; ?></span>
											<span class="d-block small text-body-secondary"><?php echo htmlspecialchars($j['completo'], ENT_QUOTES, 'UTF-8'); ?></span>
										</label>
										<div class="ds-conv__pos">
											<select class="form-select ds-conv__select" name="pos[<?php echo $jid; ?>]" data-alumno="<?php echo $jid; ?>"
											        data-guardada="<?php echo htmlspecialchars($j['posicion_cod'], ENT_QUOTES, 'UTF-8'); ?>"
											        data-ficha-libre="<?php echo $j['ficha_libre'] ? '1' : '0'; ?>"
											        aria-label="Posición de <?php echo $corto; ?>" aria-describedby="estadoPos<?php echo $jid; ?>">
												<option value="">Sin posición</option>
												<?php foreach ($posiciones as $cod => $desc): ?>
													<option value="<?php echo htmlspecialchars((string)$cod, ENT_QUOTES, 'UTF-8'); ?>"<?php echo (string)$cod === $j['posicion_cod'] ? ' selected' : ''; ?>><?php echo htmlspecialchars($desc, ENT_QUOTES, 'UTF-8'); ?></option>
												<?php endforeach; ?>
											</select>
											<span class="ds-conv__estado" id="estadoPos<?php echo $jid; ?>" aria-live="polite"></span>
										</div>
									</li>
								<?php endforeach; ?>
								<?php if ($conFiltro): ?>
									<li class="list-group-item text-center text-body-secondary py-4" id="filtroVacio" hidden>Ningún jugador coincide.</li>
								<?php endif; ?>
							</ul>
							<div class="card-footer small text-body-secondary">
								<i class="fas fa-user-shield me-1" aria-hidden="true"></i>En la imagen sale sólo el primer nombre y el primer apellido: es un cartel de menores que se comparte por redes.
							</div>
						</div>
					</div>

					<div class="col-12 col-lg-6">
						<div class="card ds-conv__vista">
							<div class="card-header"><h3 class="card-title"><i class="fas fa-image me-2" aria-hidden="true"></i>Imagen</h3></div>
							<div class="card-body">
								<div class="ds-conv__marco" id="marcoVista">
									<p class="text-body-secondary small text-center m-0 px-3" id="vistaVacia">
										Complete los datos y pulse <strong>Generar</strong> para ver la convocatoria.
									</p>
									<img id="imgConvocatoria" alt="Vista previa de la convocatoria" hidden>
								</div>
							</div>
							<div class="card-footer d-grid gap-2 d-sm-flex ds-conv__acciones">
								<button type="submit" class="btn btn-primary flex-sm-fill" id="btnGenerar" <?php echo $plantilla === null ? 'disabled' : ''; ?>>
									<i class="fas fa-wand-magic-sparkles me-1" aria-hidden="true"></i>Generar</button>
								<button type="button" class="btn btn-success flex-sm-fill" id="btnCompartir" disabled hidden>
									<i class="fas fa-share-nodes me-1" aria-hidden="true"></i>Compartir</button>
								<a class="btn btn-outline-primary flex-sm-fill disabled" id="btnDescargar" href="#" aria-disabled="true">
									<i class="fas fa-download me-1" aria-hidden="true"></i>Descargar</a>
							</div>
						</div>
					</div>
				</form>
				<?php endif; ?>

			</div>
		</section>
	</div>

	<?php require_once "app/views/inc/footer.php"; ?>
</div>

<style>
	/* Convocados. Desde 576 px: casilla · nombre · posición en una fila. En
	   el teléfono la posición baja debajo del nombre, a todo el ancho, para
	   que el desplegable se toque con el pulgar sin apretar el nombre. */
	.ds-conv__herramientas { display: flex; flex-direction: column; gap: .6rem; padding: .75rem 1rem;
		border-bottom: 1px solid var(--bs-border-color-translucent); }
	.ds-conv__switch { min-height: 2.25rem; display: flex; align-items: center; gap: .6rem; padding-left: 0; }
	.ds-conv__switch .form-check-input { width: 2.6rem; height: 1.4rem; margin: 0; float: none; flex-shrink: 0; cursor: pointer; }
	.ds-conv__switch .form-check-label { cursor: pointer; }
	.ds-conv__buscar { position: relative; }
	.ds-conv__buscar i { position: absolute; left: .85rem; top: 50%; transform: translateY(-50%); color: var(--bs-secondary-color); pointer-events: none; }
	/* 16 px en los campos: con menos, el iPhone acerca la pantalla al enfocar. */
	.ds-conv__buscar input { padding-left: 2.4rem; font-size: 1rem; min-height: 2.75rem; }
	.ds-conv__lista { max-height: 30rem; overflow-y: auto; overscroll-behavior: contain; }
	.ds-conv__fila { display: grid; grid-template-columns: auto 1fr; align-items: center; column-gap: .85rem; row-gap: .4rem;
		padding: .6rem 1rem; transition: opacity .15s, background-color .15s; }
	.ds-conv__check { width: 1.4rem; height: 1.4rem; margin: 0; cursor: pointer; }
	.ds-conv__nombre { cursor: pointer; min-width: 0; margin: 0; padding: .15rem 0; }
	.ds-conv__nombre span { overflow-wrap: anywhere; }
	.ds-conv__pos { grid-column: 2; display: flex; align-items: center; gap: .5rem; min-width: 0; }
	.ds-conv__select { font-size: 1rem; min-height: 2.5rem; padding-top: .3rem; padding-bottom: .3rem; }
	.ds-conv__select:not(.is-definida) { color: var(--bs-secondary-color); }
	.ds-conv__estado { flex-shrink: 0; width: 1.25rem; text-align: center; font-size: .95rem; }
	/* Fuera de la convocatoria: se atenúa, pero su posición se puede seguir cambiando. */
	.ds-conv__fila.is-fuera { background: var(--bs-tertiary-bg); }
	.ds-conv__fila.is-fuera .ds-conv__nombre { opacity: .55; }
	/* Posiciones apagadas en la imagen: los desplegables pasan a segundo plano. */
	.ds-conv__lista.sin-pos .ds-conv__pos { opacity: .5; }
	@media (min-width: 576px) {
		.ds-conv__fila { grid-template-columns: auto 1fr minmax(10.5rem, 13rem); }
		.ds-conv__pos { grid-column: 3; }
	}
	@media (max-width: 575.98px) {
		/* En el teléfono la lista no se desplaza por dentro: una barra dentro
		   de otra se pelea con el dedo. Para listas largas está el buscador. */
		.ds-conv__lista { max-height: none; overflow: visible; }
	}
	.ds-conv__marco { min-height: 14rem; display: flex; align-items: center; justify-content: center;
		background: var(--bs-tertiary-bg); border-radius: .5rem; overflow: hidden; }
	.ds-conv__marco img { display: block; width: 100%; height: auto; }
	.ds-conv__marco.is-cargando { opacity: .55; }

	/* Equipo contrario: buscador con lista y chips de recientes. */
	.ds-rival__campo { position: relative; }
	.ds-rival__icono { position: absolute; left: .85rem; top: 50%; transform: translateY(-50%);
		color: var(--bs-secondary-color); pointer-events: none; z-index: 5; }
	/* 16 px: con menos, el iPhone acerca la pantalla al enfocar. */
	.ds-rival__input { padding-left: 2.4rem; padding-right: 2.6rem; font-size: 1rem; min-height: 3rem; }
	.ds-rival__limpiar { position: absolute; right: .25rem; top: 50%; transform: translateY(-50%); z-index: 5;
		width: 2.5rem; height: 2.5rem; border: 0; background: none; color: var(--bs-secondary-color); border-radius: 50%; }
	.ds-rival__limpiar:hover, .ds-rival__limpiar:focus-visible { color: var(--bs-body-color); background: var(--bs-tertiary-bg); }
	.ds-rival__lista { position: absolute; left: 0; right: 0; top: calc(100% + .25rem); z-index: 30;
		max-height: min(18rem, 50vh); overflow-y: auto; overscroll-behavior: contain;
		background: var(--bs-body-bg); border: 1px solid var(--bs-border-color); border-radius: .5rem;
		box-shadow: 0 .5rem 1.25rem rgb(0 0 0 / .15); }
	.ds-rival__op { display: flex; align-items: center; gap: .6rem; min-height: 3rem; padding: .35rem .5rem .35rem .85rem;
		cursor: pointer; border-bottom: 1px solid var(--bs-border-color-translucent); }
	.ds-rival__op:last-child { border-bottom: 0; }
	.ds-rival__op.is-activa, .ds-rival__op:hover { background: var(--bs-primary-bg-subtle); }
	.ds-rival__op mark { padding: 0; background: none; font-weight: 700; color: inherit; }
	.ds-rival__op-nombre { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
	.ds-rival__op--nuevo { color: var(--bs-primary); font-weight: 600; }
	.ds-rival__quitar { flex-shrink: 0; width: 2.5rem; height: 2.5rem; border: 0; background: none; border-radius: 50%;
		color: var(--bs-secondary-color); }
	.ds-rival__quitar:hover { color: var(--bs-danger); background: var(--bs-danger-bg-subtle); }
	.ds-rival__vacio { padding: .75rem .85rem; color: var(--bs-secondary-color); }
	.ds-rival__recientes { display: flex; align-items: center; gap: .5rem; margin-top: .5rem; }
	.ds-rival__recientes-titulo { font-size: .75rem; text-transform: uppercase; letter-spacing: .04em;
		color: var(--bs-secondary-color); flex-shrink: 0; }
	/* Una fila que se desliza con el dedo, sin barra visible. */
	.ds-rival__chips { display: flex; gap: .4rem; overflow-x: auto; scrollbar-width: none; padding-bottom: 2px; }
	.ds-rival__chips::-webkit-scrollbar { display: none; }
	.ds-rival__chip { flex-shrink: 0; border: 1px solid var(--bs-border-color); background: var(--bs-body-bg);
		border-radius: 999px; padding: .4rem .8rem; font-size: .875rem; min-height: 2.25rem; white-space: nowrap; }
	.ds-rival__chip:hover, .ds-rival__chip:focus-visible { border-color: var(--bs-primary); color: var(--bs-primary); }
	/* Escudo del rival: miniatura, qué hay y el botón, en una fila que cabe en 360 px. */
	.ds-escudo { display: flex; align-items: center; gap: .65rem; margin-top: .6rem; padding: .5rem .6rem;
		border: 1px dashed var(--bs-border-color); border-radius: .5rem; background: var(--bs-tertiary-bg); }
	.ds-escudo.tiene { border-style: solid; }
	.ds-escudo__marco { flex-shrink: 0; width: 3rem; height: 3rem; border-radius: .4rem; display: flex; align-items: center;
		justify-content: center; background: var(--bs-body-bg); color: var(--bs-secondary-color); font-size: 1.3rem; overflow: hidden; }
	.ds-escudo__marco img { max-width: 100%; max-height: 100%; object-fit: contain; }
	/* Escudo sin fondo transparente: ya viene encuadrado (editor del círculo) y
	   llena el círculo, con el aro, como en la imagen. */
	.ds-escudo__marco.es-circulo { border-radius: 50%; background: #fff; border: 2px solid #D4A73C; }
	.ds-escudo__marco.es-circulo img { width: 100%; height: 100%; max-width: none; max-height: none; object-fit: cover; }
	.ds-escudo__btn.btn-link { min-width: 2.5rem; justify-content: center; }
	/* En el celular, el texto a lo ancho y los botones debajo, alineados con él. */
	@media (max-width: 575.98px) {
		.ds-escudo { flex-wrap: wrap; row-gap: .35rem; }
		.ds-escudo > .ds-escudo__texto { flex: 1 1 calc(100% - 3.65rem); }
		.ds-escudo > .ds-escudo__texto + .ds-escudo__btn { margin-left: 3.65rem; }
	}
	.ds-escudo__texto { flex: 1; min-width: 0; }
	.ds-escudo__btn { flex-shrink: 0; min-height: 2.5rem; display: inline-flex; align-items: center; }
	.ds-escudo.is-cargando { opacity: .6; pointer-events: none; }
	.ds-rival__mini { flex-shrink: 0; width: 1.5rem; height: 1.5rem; object-fit: contain; }
	.ds-rival__chip img { width: 1.1rem; height: 1.1rem; object-fit: contain; margin-right: .3rem; vertical-align: -.2rem; }
	.ds-conv__indic { font-size: 1rem; line-height: 1.45; resize: vertical; min-height: 8rem; }
	@media (min-width: 992px) { .ds-conv__vista { position: sticky; top: 4.5rem; } }
	@media (max-width: 575.98px) {
		/* Los botones al pie, siempre a mano con el pulgar. */
		.ds-conv__acciones { position: sticky; bottom: 0; z-index: 5; background: var(--bs-body-bg); }
		.ds-conv__acciones .btn { padding-top: .6rem; padding-bottom: .6rem; }
	}
</style>

<script src="<?php echo APP_URL; ?>app/views/dist/plugins/jquery/jquery.min.js"></script>
<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/overlayscrollbars/js/overlayscrollbars.browser.es6.min.js"></script>
<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/bootstrap5/js/bootstrap.bundle.min.js"></script>
<script src="<?php echo DS_HUB_URL; ?>ds_core/assets/vendor/adminlte4/js/adminlte.min.js"></script>
<?php if ($escudoSubir): ?>
<?php /* Editor del escudo en el círculo (dist/js/escudo-circulo.js): a pantalla completa en el celular. */ ?>
<div class="modal fade" id="modalEscudoAjuste" tabindex="-1" aria-labelledby="escudoAjusteTitulo" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
		<div class="modal-content">
			<div class="modal-header">
				<h5 class="modal-title" id="escudoAjusteTitulo">Ajustar escudo</h5>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
			</div>
			<div class="modal-body">
				<p class="small text-body-secondary mb-3" id="escudoAjusteTexto"></p>
				<div id="escudoAjusteHost"></div>
			</div>
		</div>
	</div>
</div>
<?php endif; ?>
<script src="<?php echo APP_URL; ?>app/views/dist/js/sweetalert2.all.min.js"></script>
<script src="<?php echo ds_recurso('ds_futbol/app/views/dist/js/escudo-circulo.js'); ?>"></script>
<?php if ($jugadores !== []): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
	var URL_IMAGEN = <?php echo json_encode($urlImagen, JSON_UNESCAPED_SLASHES); ?>;
	var MAXIMO = <?php echo (int)$maximo; ?>;
	var form = document.getElementById('formConvocatoria');
	var img = document.getElementById('imgConvocatoria');
	var marco = document.getElementById('marcoVista');
	var vacia = document.getElementById('vistaVacia');
	var btnGenerar = document.getElementById('btnGenerar');
	var btnCompartir = document.getElementById('btnCompartir');
	var btnDescargar = document.getElementById('btnDescargar');
	var cuenta = document.getElementById('cuentaConvocados');
	var casillas = form.querySelectorAll('input[name="j[]"]');
	var blobActual = null, urlBlob = null, nombreArchivo = 'convocatoria.jpg';

	function marcados() { return Array.prototype.filter.call(casillas, function (c) { return c.checked; }); }
	function contar() {
		var n = marcados().length;
		cuenta.textContent = n; cuenta.className = 'badge ms-1 ' + (n ? 'text-bg-primary' : 'text-bg-danger');
		casillas.forEach(function (c) { c.closest('.ds-conv__fila').classList.toggle('is-fuera', !c.checked); });
	}
	casillas.forEach(function (c) { c.addEventListener('change', function () { contar(); invalidar(); }); });
	/* Todos / Ninguno: si hay una búsqueda, sólo sobre los que se ven. */
	form.querySelectorAll('[data-marcar]').forEach(function (b) {
		b.addEventListener('click', function () {
			var v = b.getAttribute('data-marcar') === '1';
			casillas.forEach(function (c) { if (!c.closest('.ds-conv__fila').hidden) { c.checked = v; } });
			contar(); invalidar();
		});
	});
	form.querySelectorAll('input:not([type="checkbox"]):not([data-no-invalida])').forEach(function (i) {
		i.addEventListener('input', function () {
			invalidar();
			/* El aviso de un obligatorio lo pone AdminLTE (evento «invalid»:
			   is-invalid y un {id}-error accesible) pero no lo quita al
			   corregirlo; se quita aquí en cuanto el campo es válido. */
			if (i.checkValidity()) {
				i.classList.remove('is-invalid');
				var aviso = document.getElementById(i.id + '-error');
				if (aviso) { aviso.textContent = ''; }
			}
		});
	});

	/* Si cambia un dato, la imagen de la vista previa ya no es la que se
	   compartiría: se desactivan Compartir y Descargar hasta regenerar. */
	function invalidar() {
		if (!blobActual) { return; }
		blobActual = null;
		btnCompartir.disabled = true;
		btnDescargar.classList.add('disabled'); btnDescargar.setAttribute('aria-disabled', 'true');
		marco.classList.add('is-cargando');
	}

	form.addEventListener('submit', function (e) {
		e.preventDefault();
		var n = marcados().length;
		if (!form.checkValidity()) {
			var primero = form.querySelector(':invalid'); if (primero) { primero.focus(); }
			return;
		}
		if (n === 0) { Swal.fire({ icon: 'warning', title: 'Sin convocados', text: 'Marque al menos un jugador.' }); return; }
		if (n > MAXIMO) { Swal.fire({ icon: 'warning', title: 'Demasiados jugadores', text: 'Una convocatoria admite hasta ' + MAXIMO + ' jugadores.' }); return; }

		var q = new URLSearchParams(new FormData(form));
		var antes = btnGenerar.innerHTML;
		btnGenerar.disabled = true;
		btnGenerar.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Generando…';
		marco.classList.add('is-cargando');

		fetch(URL_IMAGEN + '?' + q.toString(), { credentials: 'same-origin' })
			.then(function (r) {
				if (!r.ok || (r.headers.get('Content-Type') || '').indexOf('image/') !== 0) {
					return r.text().then(function (t) { throw new Error(t && t.length < 300 ? t : 'No se pudo generar la imagen.'); });
				}
				var cd = r.headers.get('Content-Disposition') || '';
				var m = cd.match(/filename="([^"]+)"/);
				if (m) { nombreArchivo = m[1]; }
				return r.blob();
			})
			.then(function (blob) {
				blobActual = blob;
				if (urlBlob) { URL.revokeObjectURL(urlBlob); }
				urlBlob = URL.createObjectURL(blob);
				img.src = urlBlob; img.hidden = false; vacia.hidden = true;
				btnDescargar.href = urlBlob; btnDescargar.download = nombreArchivo;
				btnDescargar.classList.remove('disabled'); btnDescargar.removeAttribute('aria-disabled');
				var archivo = new File([blob], nombreArchivo, { type: 'image/jpeg' });
				var puede = !!(navigator.canShare && navigator.canShare({ files: [archivo] }));
				btnCompartir.hidden = !puede; btnCompartir.disabled = !puede;
				guardarRival(rival.input.value.trim());
				if (window.matchMedia('(max-width: 991.98px)').matches) { marco.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
			})
			.catch(function (err) {
				Swal.fire({ icon: 'error', title: 'No se generó', text: err.message || 'No fue posible comunicarse con el servidor.' });
			})
			.finally(function () {
				marco.classList.remove('is-cargando');
				btnGenerar.disabled = false; btnGenerar.innerHTML = antes;
			});
	});

	/* El menú de compartir del teléfono (WhatsApp, etc.). Sólo se enseña
	   el botón si el navegador puede compartir archivos. */
	btnCompartir.addEventListener('click', function () {
		if (!blobActual) { return; }
		var archivo = new File([blobActual], nombreArchivo, { type: 'image/jpeg' });
		navigator.share({ files: [archivo], title: 'Convocatoria' }).catch(function (e) {
			if (e && e.name !== 'AbortError') {
				Swal.fire({ icon: 'info', title: 'No se pudo compartir', text: 'Descargue la imagen y compártala desde la galería.' });
			}
		});
	});
	btnDescargar.addEventListener('click', function (e) { if (!blobActual) { e.preventDefault(); } });

	/*==================================================================
	| Equipo contrario: buscador de rivales guardados (torneo_rival)
	|==================================================================
	| Al escribir se filtra la lista sin distinguir mayúsculas ni tildes;
	| si el nombre no está, la última opción lo ofrece como nuevo, y se
	| guarda al GENERAR (guardarRival), no al teclear. Los «Recientes» se
	| tocan para llenar el campo de un golpe.
	*/
	var rival = {
		input: document.getElementById('conv_rival'),
		lista: document.getElementById('rivalLista'),
		limpiar: document.getElementById('rivalLimpiar'),
		ayuda: document.getElementById('rivalAyuda'),
		recientes: document.getElementById('rivalRecientes'),
		chips: document.getElementById('rivalChips'),
		datos: <?php echo json_encode(array_map(static fn($r) => ['id' => (int)$r['id'], 'nombre' => $r['nombre'], 'torneo' => (bool)$r['deEsteTorneo'], 'escudo' => (string)($r['escudo'] ?? '')], $rivales), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>,
		guardar: <?php echo $rivalGuardar ? 'true' : 'false'; ?>,
		quitar: <?php echo $rivalQuitar ? 'true' : 'false'; ?>,
		ajax: <?php echo json_encode(APP_URL . 'app/ajax/convocatoriaAjax.php', JSON_UNESCAPED_SLASHES); ?>,
		torneo: <?php echo (int)$equipo['equipo_torneoid']; ?>,
		opciones: [], activa: -1
	};
	var normal = function (t) { return String(t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/\s+/g, ' ').trim(); };
	var esc = function (t) { var s = document.createElement('span'); s.textContent = t; return s.innerHTML; };
	function rivalExacto(t) { var n = normal(t); return rival.datos.find(function (r) { return normal(r.nombre) === n; }) || null; }

	/* El nombre con la parte buscada en negrita (sobre el texto ya escapado). */
	function resaltar(nombre, q) {
		var i = q ? normal(nombre).indexOf(q) : -1;
		if (i < 0) { return esc(nombre); }
		return esc(nombre.slice(0, i)) + '<mark>' + esc(nombre.slice(i, i + q.length)) + '</mark>' + esc(nombre.slice(i + q.length));
	}

	function ayudaRival() {
		var v = rival.input.value.trim();
		if (v.length >= 2 && !rivalExacto(v)) {
			rival.ayuda.innerHTML = rival.guardar
				? '<i class="fas fa-circle-plus text-primary me-1" aria-hidden="true"></i>«' + esc(v) + '» es nuevo: se guardará en la lista al generar.'
				: '«' + esc(v) + '» no está en la lista.';
		} else {
			rival.ayuda.textContent = rival.datos.length ? '' : 'Los rivales que escriba se guardan para elegirlos la próxima vez.';
		}
		rival.limpiar.hidden = v === '';
	}

	function pintarChips() {
		var top = rival.datos.slice(0, 8);
		rival.recientes.hidden = top.length === 0 || rival.input.value.trim() !== '';
		rival.chips.innerHTML = top.map(function (r) {
			return '<button type="button" class="ds-rival__chip" data-rival="' + r.id + '">'
				+ (r.escudo ? '<img src="' + esc(r.escudo) + '" alt="">' : '') + esc(r.nombre) + '</button>';
		}).join('');
	}

	function abrir(abierta) {
		rival.lista.hidden = !abierta;
		rival.input.setAttribute('aria-expanded', abierta ? 'true' : 'false');
		if (!abierta) { rival.activa = -1; rival.input.removeAttribute('aria-activedescendant'); }
	}

	function pintarLista() {
		var texto = rival.input.value.trim(), q = normal(texto);
		var hallados = rival.datos.filter(function (r) { return !q || normal(r.nombre).indexOf(q) >= 0; });
		/* Primero los que empiezan por lo escrito. */
		hallados.sort(function (a, b) { return (normal(a.nombre).indexOf(q) !== 0) - (normal(b.nombre).indexOf(q) !== 0); });
		hallados = hallados.slice(0, 30);
		/* «Este torneo» sólo distingue algo si hay rivales de otros torneos. */
		var mixto = rival.datos.some(function (r) { return r.torneo; }) && rival.datos.some(function (r) { return !r.torneo; });
		rival.opciones = hallados.map(function (r) { return { tipo: 'rival', r: r }; });
		if (texto.length >= 2 && !rivalExacto(texto)) { rival.opciones.push({ tipo: 'nuevo', nombre: texto }); }

		if (!rival.opciones.length) {
			rival.lista.innerHTML = rival.datos.length ? '<li class="ds-rival__vacio">Ningún rival coincide.</li>' : '';
			abrir(rival.datos.length > 0 && texto !== '');
			return;
		}
		rival.lista.innerHTML = rival.opciones.map(function (o, i) {
			if (o.tipo === 'nuevo') {
				return '<li class="ds-rival__op ds-rival__op--nuevo" role="option" id="rivalOp' + i + '" data-i="' + i + '" aria-selected="false">'
					+ '<i class="fas fa-plus" aria-hidden="true"></i><span class="ds-rival__op-nombre">Usar «' + esc(o.nombre) + '»'
					+ (rival.guardar ? ' <span class="fw-normal small">(nuevo)</span>' : '') + '</span></li>';
			}
			return '<li class="ds-rival__op" role="option" id="rivalOp' + i + '" data-i="' + i + '" aria-selected="false">'
				+ (o.r.escudo ? '<img class="ds-rival__mini" src="' + esc(o.r.escudo) + '" alt="">' : '<i class="fas fa-shield-halved text-body-secondary" aria-hidden="true"></i>')
				+ '<span class="ds-rival__op-nombre">' + resaltar(o.r.nombre, q) + '</span>'
				+ (mixto && o.r.torneo ? '<span class="badge text-bg-light border">Este torneo</span>' : '')
				+ (rival.quitar ? '<button type="button" class="ds-rival__quitar" tabindex="-1" data-quitar="' + o.r.id + '" aria-label="Quitar ' + esc(o.r.nombre) + ' de la lista" title="Quitar de la lista"><i class="fas fa-trash-can" aria-hidden="true"></i></button>' : '')
				+ '</li>';
		}).join('');
		rival.activa = -1;
		abrir(true);
	}

	function marcarActiva(i) {
		var ops = rival.lista.querySelectorAll('[role="option"]');
		if (!ops.length) { return; }
		rival.activa = (i + ops.length) % ops.length;
		ops.forEach(function (o, k) { o.classList.toggle('is-activa', k === rival.activa); o.setAttribute('aria-selected', k === rival.activa ? 'true' : 'false'); });
		rival.input.setAttribute('aria-activedescendant', ops[rival.activa].id);
		ops[rival.activa].scrollIntoView({ block: 'nearest' });
	}

	/* Pone un nombre en el campo como si se hubiera escrito (invalida la
	   imagen y limpia el aviso de obligatorio), sin volver a abrir la lista. */
	function elegir(nombre) {
		rival.input.value = nombre;
		rival.silencio = true;
		rival.input.dispatchEvent(new Event('input', { bubbles: true }));
		rival.silencio = false;
		abrir(false); ayudaRival(); pintarChips();
	}

	rival.input.addEventListener('input', function () {
		ayudaRival(); pintarChips(); pintarEscudo();
		if (!rival.silencio) { pintarLista(); }
	});
	rival.input.addEventListener('focus', function () {
		if (rival.datos.length) { pintarLista(); }
		/* En el teléfono el teclado tapa media pantalla: el campo sube
		   arriba para que la lista quepa debajo. */
		if (window.matchMedia('(max-width: 575.98px)').matches) {
			setTimeout(function () { rival.input.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 250);
		}
	});
	rival.input.addEventListener('keydown', function (e) {
		if (e.key === 'ArrowDown') { e.preventDefault(); if (rival.lista.hidden) { pintarLista(); } marcarActiva(rival.activa + 1); }
		else if (e.key === 'ArrowUp') { e.preventDefault(); marcarActiva(rival.activa - 1); }
		else if (e.key === 'Enter' && !rival.lista.hidden && rival.activa >= 0) {
			e.preventDefault();
			var o = rival.opciones[rival.activa];
			elegir(o.tipo === 'nuevo' ? o.nombre : o.r.nombre);
		}
		else if (e.key === 'Escape') { abrir(false); }
	});
	/* Al salir del campo se cierra; el retardo deja que el toque en una
	   opción llegue antes. */
	rival.input.addEventListener('blur', function () {
		setTimeout(function () { if (!rival.lista.contains(document.activeElement)) { abrir(false); } }, 150);
		rival.input.value = rival.input.value.replace(/\s+/g, ' ').trim();
		ayudaRival();
	});

	/* pointerdown y no click: el click llega después del blur del campo. */
	rival.lista.addEventListener('pointerdown', function (e) {
		var quitar = e.target.closest('[data-quitar]');
		var op = e.target.closest('[role="option"]');
		if (!op) { return; }
		e.preventDefault();
		if (quitar) { quitarRival(parseInt(quitar.getAttribute('data-quitar'), 10)); return; }
		var o = rival.opciones[parseInt(op.getAttribute('data-i'), 10)];
		elegir(o.tipo === 'nuevo' ? o.nombre : o.r.nombre);
	});
	rival.chips.addEventListener('click', function (e) {
		var b = e.target.closest('[data-rival]');
		if (!b) { return; }
		var r = rival.datos.find(function (x) { return x.id === parseInt(b.getAttribute('data-rival'), 10); });
		if (r) { elegir(r.nombre); }
	});
	rival.limpiar.addEventListener('click', function () {
		elegir('');
		rival.input.focus();
	});

	function postAjax(datos) {
		var d = new FormData();
		Object.keys(datos).forEach(function (k) { d.append(k, datos[k]); });
		return fetch(rival.ajax, { method: 'POST', body: d, credentials: 'same-origin' })
			.then(function (r) { return r.json().catch(function () { return { ok: false }; }); });
	}

	/* Después de generar: guarda el rival (o le suma un uso) y lo sube al
	   principio de la lista. Si falla, la convocatoria ya está hecha: sólo
	   no queda en la lista. */
	function guardarRival(nombre) {
		if (!rival.guardar || nombre.length < 2) { return; }
		postAjax({ modulo_convocatoria: 'registrar_rival', rival: nombre, torneo_id: rival.torneo }).then(function (r) {
			if (!r.ok || !r.rival) { return; }
			var antes = rival.datos.find(function (x) { return x.id === r.rival.id; });
			rival.datos = rival.datos.filter(function (x) { return x.id !== r.rival.id; });
			rival.datos.unshift({ id: r.rival.id, nombre: r.rival.nombre, torneo: true, escudo: antes ? antes.escudo : '' });
			pintarChips(); ayudaRival();
		});
	}

	/*==================================================================
	| Escudo del rival (sólo si la plantilla activa dibuja escudos)
	|==================================================================
	| Sale debajo del campo en cuanto hay un nombre. Si el rival ya tiene
	| escudo se ve la miniatura; si no, en la imagen sale un círculo con
	| sus iniciales. PNG, JPG o WEBP:
	|   - PNG con fondo transparente: se sube tal cual (sin círculo).
	|   - Con fondo: se abre el editor (dist/js/escudo-circulo.js) para
	|     encuadrarlo en el círculo y se sube con ese encuadre; el servidor
	|     lo acota, lo recorta y lo guarda «…_c.jpg».
	| Al subirlo se guarda con el rival (y el rival en la lista si era
	| nuevo); el servidor valida y recodifica el archivo.
	*/
	var escudo = {
		caja: document.getElementById('escudoRival'),
		marco: document.getElementById('escudoMarco'),
		ayuda: document.getElementById('escudoAyuda'),
		archivo: document.getElementById('escudoArchivo'),
		subirTexto: document.getElementById('escudoSubirTexto'),
		ajustar: document.getElementById('escudoAjustar'),
		quitar: document.getElementById('escudoQuitar'),
		modal: document.getElementById('modalEscudoAjuste')
	};
	var escudoEnCirculo = window.EscudoCirculo ? EscudoCirculo.enCirculo : function () { return false; };
	function pintarEscudo() {
		if (!escudo.caja) { return; }
		var v = rival.input.value.trim();
		escudo.caja.hidden = v.length < 2;
		if (escudo.caja.hidden) { return; }
		var r = rivalExacto(v), url = r && r.escudo ? r.escudo : '';
		escudo.caja.classList.toggle('tiene', !!url);
		escudo.marco.classList.toggle('es-circulo', escudoEnCirculo(url));
		escudo.marco.innerHTML = url ? '<img src="' + esc(url) + '" alt="Escudo de ' + esc(r.nombre) + '">'
			: '<i class="fas fa-shield-halved" aria-hidden="true"></i>';
		escudo.ayuda.textContent = url ? (escudoEnCirculo(url) ? 'Sale en la imagen dentro del círculo.' : 'Sale en la imagen.')
			: (escudo.archivo ? 'Sin escudo: salen sus iniciales. Súbalo en PNG, JPG o WEBP (hasta 4 MB).' : 'Sin escudo: salen sus iniciales.');
		if (escudo.subirTexto) { escudo.subirTexto.textContent = url ? 'Cambiar' : 'Subir'; }
		if (escudo.ajustar) { escudo.ajustar.hidden = !escudoEnCirculo(url); }
		if (escudo.quitar) { escudo.quitar.hidden = !url; }
	}
	/* Sube el escudo (con el encuadre del editor, si hay). Devuelve true o el texto del error. */
	function subirEscudo(f, encuadre, nombre) {
		var campos = { modulo_convocatoria: 'subir_escudo_rival', rival: nombre, torneo_id: rival.torneo, escudo: f };
		if (encuadre) { Object.assign(campos, EscudoCirculo.campos(encuadre)); }
		return postAjax(campos).then(function (r) {
			if (!r.ok || !r.rival) { return r.texto || 'No se subió el escudo.'; }
			var antes = rival.datos.find(function (x) { return x.id === r.rival.id; });
			rival.datos = rival.datos.filter(function (x) { return x.id !== r.rival.id; });
			rival.datos.unshift({ id: r.rival.id, nombre: r.rival.nombre, torneo: antes ? antes.torneo : true, escudo: r.rival.escudo });
			/* El nombre como quedó guardado (puede variar en tildes o mayúsculas). */
			if (normal(rival.input.value) === normal(r.rival.nombre)) { rival.input.value = r.rival.nombre; }
			invalidar(); ayudaRival(); pintarChips(); pintarEscudo();
			toast.fire({ icon: 'success', title: escudoEnCirculo(r.rival.escudo) ? 'Escudo guardado en el círculo.' : 'Escudo guardado.' });
			return true;
		}, function () { return 'No se subió el escudo. Revise la conexión.'; });
	}
	/* El editor va en un modal (a pantalla completa en el celular). */
	var editorEsc = null, modalAjuste = escudo.modal ? bootstrap.Modal.getOrCreateInstance(escudo.modal) : null;
	function abrirAjuste(f, img, reajuste, nombre) {
		if (!modalAjuste) { return; }
		if (editorEsc) { editorEsc.cerrar(); }
		document.getElementById('escudoAjusteTexto').textContent = reajuste
			? 'Agrándelo, redúzcalo o muévalo dentro del círculo. Así sale en la imagen.'
			: 'Este escudo tiene fondo: en la imagen sale dentro del círculo. Agrándelo, redúzcalo o muévalo hasta que se vea bien.';
		editorEsc = EscudoCirculo.editor(document.getElementById('escudoAjusteHost'), img, {
			reajuste: reajuste,
			alCancelar: function () { modalAjuste.hide(); },
			alGuardar: function (enc) {
				return subirEscudo(f, enc, nombre).then(function (r) { if (r === true) { modalAjuste.hide(); } return r; });
			}
		});
		modalAjuste.show();
	}
	if (escudo.modal) {
		escudo.modal.addEventListener('shown.bs.modal', function () { if (editorEsc) { editorEsc.enfocar(); } });
		escudo.modal.addEventListener('hidden.bs.modal', function () { if (editorEsc) { editorEsc.cerrar(); editorEsc = null; } });
	}
	if (escudo.archivo) {
		escudo.archivo.addEventListener('change', function () {
			var f = escudo.archivo.files && escudo.archivo.files[0];
			escudo.archivo.value = '';
			var nombre = rival.input.value.replace(/\s+/g, ' ').trim();
			if (!f || nombre.length < 2) { return; }
			if (['image/png', 'image/jpeg', 'image/webp'].indexOf(f.type) < 0) { toast.fire({ icon: 'warning', title: 'El escudo debe ser una imagen PNG, JPG o WEBP.' }); return; }
			if (f.size > 4 * 1024 * 1024) { toast.fire({ icon: 'warning', title: 'La imagen pesa más de 4 MB.' }); return; }
			EscudoCirculo.cargar(f).then(function (img) {
				if (f.type !== 'image/png' || !EscudoCirculo.esTransparente(img)) { abrirAjuste(f, img, false, nombre); return; }
				escudo.caja.classList.add('is-cargando');
				escudo.ayuda.textContent = 'Subiendo…';
				subirEscudo(f, null, nombre).then(function (r) {
					escudo.caja.classList.remove('is-cargando'); pintarEscudo();
					if (r !== true) { toast.fire({ icon: 'error', title: r }); }
				});
			}, function () { toast.fire({ icon: 'error', title: 'No se pudo leer la imagen. Elija otra.' }); });
		});
	}
	if (escudo.ajustar) {
		escudo.ajustar.addEventListener('click', function () {
			var r = rivalExacto(rival.input.value);
			if (!r || !escudoEnCirculo(r.escudo)) { return; }
			escudo.ajustar.disabled = true;
			EscudoCirculo.desdeUrl(r.escudo).then(function (f) {
				return EscudoCirculo.cargar(f).then(function (img) { abrirAjuste(f, img, true, r.nombre); });
			}).catch(function () { toast.fire({ icon: 'error', title: 'No se pudo abrir el escudo guardado.' }); })
			.then(function () { escudo.ajustar.disabled = false; });
		});
	}
	if (escudo.quitar) {
		escudo.quitar.addEventListener('click', function () {
			var r = rivalExacto(rival.input.value);
			if (!r || !r.escudo) { return; }
			Swal.fire({
				icon: 'question', title: '¿Quitar el escudo?',
				html: 'En la imagen de «<strong>' + esc(r.nombre) + '</strong>» saldrán sus iniciales.',
				showCancelButton: true, confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc3545'
			}).then(function (res) {
				if (!res.isConfirmed) { return; }
				postAjax({ modulo_convocatoria: 'quitar_escudo_rival', rival_id: r.id }).then(function (x) {
					if (!x.ok) { toast.fire({ icon: 'error', title: x.texto || 'No se quitó el escudo.' }); return; }
					r.escudo = '';
					invalidar(); pintarChips(); pintarEscudo();
				});
			});
		});
	}

	/*==================================================================
	| Indicaciones: las de la plantilla, editables para esta imagen. Lo
	| escrito se recuerda en este navegador para este equipo; «Restablecer»
	| vuelve a las de la plantilla.
	*/
	var indic = document.getElementById('conv_indic');
	if (indic) {
		var INDIC_BASE = indic.defaultValue;
		var CLAVE_INDIC = 'ds.convocatoria.indicaciones.<?php echo (int)$equipoId; ?>';
		var btnRest = document.getElementById('indicRestablecer');
		var mirarIndic = function () { btnRest.hidden = indic.value.trim() === INDIC_BASE.trim(); };
		try { var guardadas = localStorage.getItem(CLAVE_INDIC); if (guardadas !== null) { indic.value = guardadas; } } catch (e) { /* modo privado */ }
		indic.addEventListener('input', function () {
			invalidar(); mirarIndic();
			try {
				if (indic.value.trim() === INDIC_BASE.trim()) { localStorage.removeItem(CLAVE_INDIC); }
				else { localStorage.setItem(CLAVE_INDIC, indic.value); }
			} catch (e) { /* modo privado */ }
		});
		btnRest.addEventListener('click', function () {
			indic.value = INDIC_BASE;
			indic.dispatchEvent(new Event('input', { bubbles: true }));
			indic.focus();
		});
		mirarIndic();
	}

	function quitarRival(id) {
		var r = rival.datos.find(function (x) { return x.id === id; });
		if (!r) { return; }
		abrir(false);
		Swal.fire({
			icon: 'question', title: '¿Quitar de la lista?',
			html: '«<strong>' + esc(r.nombre) + '</strong>» dejará de aparecer entre los rivales. Si lo vuelve a usar, se agrega otra vez.',
			showCancelButton: true, confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc3545'
		}).then(function (res) {
			if (!res.isConfirmed) { return; }
			postAjax({ modulo_convocatoria: 'eliminar_rival', rival_id: id }).then(function (x) {
				if (!x.ok) { Swal.fire({ icon: 'error', title: 'No se quitó', text: x.texto || 'Inténtelo de nuevo.' }); return; }
				rival.datos = rival.datos.filter(function (y) { return y.id !== id; });
				pintarChips(); ayudaRival();
			});
		});
	}

	/*==================================================================
	| Posición de juego de cada convocado
	|==================================================================
	| Con permiso de editar Torneos se guarda al elegirla, sin botón
	| (actualizar_posicion): en este equipo y, si la ficha del alumno no
	| tiene posición, también allí. Si falla, el desplegable vuelve a la
	| posición guardada. Sin permiso, el cambio vale sólo para la imagen
	| (viaja como pos[id] y el servidor lo valida contra el catálogo).
	*/
	var POS_GUARDAR = <?php echo $posEditar ? 'true' : 'false'; ?>;
	var EQUIPO = <?php echo (int)$equipoId; ?>;
	var lista = document.getElementById('listaConvocados');
	var toast = Swal.mixin({ toast: true, position: 'top', showConfirmButton: false, timer: 3500, timerProgressBar: true });

	function marcarDefinida(sel) { sel.classList.toggle('is-definida', sel.value !== ''); }

	function estadoPos(sel, icono, clase, texto) {
		var e = document.getElementById('estadoPos' + sel.getAttribute('data-alumno'));
		clearTimeout(e._t);
		e.innerHTML = icono ? '<i class="fas ' + icono + ' ' + clase + '" aria-hidden="true"></i><span class="visually-hidden">' + esc(texto) + '</span>' : '';
		e.title = texto || '';
		if (icono === 'fa-check') { e._t = setTimeout(function () { e.innerHTML = ''; e.title = ''; }, 4000); }
	}

	lista.querySelectorAll('.ds-conv__select').forEach(function (sel) {
		marcarDefinida(sel);
		sel._pedido = 0;
		sel.addEventListener('change', function () {
			marcarDefinida(sel);
			invalidar();
			if (!POS_GUARDAR) { return; }
			var pedido = ++sel._pedido, valor = sel.value;
			estadoPos(sel, 'fa-spinner fa-spin', 'text-body-secondary', 'Guardando…');
			postAjax({ modulo_convocatoria: 'actualizar_posicion', equipo_id: EQUIPO, alumno_id: sel.getAttribute('data-alumno'), posicion: valor })
				.then(function (r) {
					/* Si eligió otra mientras tanto, manda la última respuesta. */
					if (pedido !== sel._pedido) { return; }
					if (!r.ok) { throw new Error(r.texto || 'No se guardó la posición.'); }
					sel.setAttribute('data-guardada', valor);
					var nombre = sel.getAttribute('aria-label').replace(/^Posición de /, '');
					if (r.ficha) {
						sel.setAttribute('data-ficha-libre', '0');
						estadoPos(sel, 'fa-check', 'text-success', 'Guardada, también en su ficha');
						toast.fire({ icon: 'success', title: nombre + ': ' + r.posicion + ' (también en su ficha)' });
					} else {
						estadoPos(sel, 'fa-check', 'text-success', 'Guardada');
					}
				})
				.catch(function (err) {
					if (pedido !== sel._pedido) { return; }
					sel.value = sel.getAttribute('data-guardada');
					marcarDefinida(sel);
					estadoPos(sel, 'fa-triangle-exclamation', 'text-danger', 'No se guardó');
					toast.fire({ icon: 'error', title: (err && err.message && err.message !== 'Failed to fetch') ? err.message : 'No se guardó la posición. Revise la conexión.' });
				});
		});
	});

	/* Mostrar la posición en la imagen: recuerda la última elección en
	   este navegador. */
	var swPos = document.getElementById('conv_mostrar_pos');
	var CLAVE_POS = 'ds.convocatoria.mostrarPosicion';
	try { if (localStorage.getItem(CLAVE_POS) === '0') { swPos.checked = false; } } catch (e) { /* modo privado */ }
	function aplicarSwitch() { lista.classList.toggle('sin-pos', !swPos.checked); }
	swPos.addEventListener('change', function () {
		aplicarSwitch(); invalidar();
		try { localStorage.setItem(CLAVE_POS, swPos.checked ? '1' : '0'); } catch (e) { /* modo privado */ }
	});
	aplicarSwitch();

	/* Buscador (sólo con más de 10 jugadores): filtra por nombre completo,
	   sin tildes ni mayúsculas. No toca los marcados. */
	var filtro = document.getElementById('filtroJugador');
	if (filtro) {
		var vacio = document.getElementById('filtroVacio');
		filtro.addEventListener('input', function () {
			var q = normal(filtro.value), visibles = 0;
			lista.querySelectorAll('.ds-conv__fila').forEach(function (li) {
				var ok = !q || li.getAttribute('data-buscar').indexOf(q) >= 0;
				li.hidden = !ok; if (ok) { visibles++; }
			});
			vacio.hidden = visibles > 0;
		});
		filtro.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); filtro.blur(); } });
	}

	ayudaRival(); pintarChips(); pintarEscudo();
	contar();
});
</script>
<?php endif; ?>
</body>
</html>
