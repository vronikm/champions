<?php
	
	require_once __DIR__ . "/../../../ds_core/inc/errores.php"; // antes que config: si falla, sin rutas a la vista
	require_once "../../config/app.php";
	require_once "../views/inc/session_start.php";
	require_once "../../autoload.php";

	/* Guardia: sesion + origen + permiso de rol */
	$GUARD_VISTA = "alumnoList";
	require_once "../views/inc/ajax_guard.php";
	
	use app\controllers\alumnoController;

	if(isset($_POST['modulo_alumno'])){

		$insAlumno = new alumnoController();

		if($_POST['modulo_alumno']=="registrar"){
			echo $insAlumno->registrarAlumnoControlador();
		}

		if($_POST['modulo_alumno']=="eliminar"){
			echo $insAlumno->eliminarAlumnoControlador();
		}

		if($_POST['modulo_alumno']=="actualizar"){
			echo $insAlumno->actualizarAlumnoControlador();
		}

		if($_POST['modulo_alumno']=="actualizarestado"){
			echo $insAlumno->actualizarEstadoAlumnoControlador();
		}

		/* Inscribir a un alumno existente en la sede con código interno
		   (PERSONALIZADO, migración 096). «registrar…»: la guardia exige crear. */
		if($_POST['modulo_alumno']=="registrarSedeCodigo"){
			echo $insAlumno->inscribirEnSedeCodigo();
		}

		/* eliminarFoto / actualizarFoto se retiraron: venían de la plantilla
		   y escribían en la tabla «usuario», que en esta base no existe, así
		   que acababan en error fatal. Ninguna pantalla las llamaba. La foto
		   del alumno la gestiona fotoAlumnoAjax.php. */

		// Nuevo bloque para cargar horarios dinámicamente
		//echo $datos=$insAlumno->generarHorarioProfile($horarioid);
		if ($_POST['modulo_alumno'] == "cargarHorario" && isset($_POST['horarioid'])) {
			echo $insAlumno->generarHorarioProfile($_POST['horarioid']);
		}

		/* El mismo horario día por día, en JSON: la edición del alumno lo
		   pinta como lista, que se lee en un teléfono. Empieza por «cargar»
		   para que la guardia lo trate como lectura (accion_de_operacion). */
		if ($_POST['modulo_alumno'] == "cargarHorarioDias" && isset($_POST['horarioid'])) {
			header('Content-Type: application/json; charset=utf-8');
			echo json_encode($insAlumno->horarioDias($_POST['horarioid']), JSON_UNESCAPED_UNICODE);
		}

		/* Los horarios de una sede, en JSON: alta y edición del alumno
		   recargan el desplegable al cambiar de sede (alumno-form.js).
		   «actual» (el horario del alumno que se edita) sólo cuenta si de
		   verdad es suyo: no sirve para consultar un horario cualquiera. */
		if ($_POST['modulo_alumno'] == "cargarHorariosSede") {
			$actual = (int)($_POST['actual'] ?? 0);
			$alumno = (int)($_POST['alumno_id'] ?? 0);
			if ($actual > 0 && !$insAlumno->horarioEsDelAlumno($actual, $alumno)) { $actual = 0; }
			header('Content-Type: application/json; charset=utf-8');
			echo json_encode(['horarios' => $insAlumno->horariosDeSede($_POST['sedeid'] ?? 0, $actual)], JSON_UNESCAPED_UNICODE);
		}
		
	}else{
		session_destroy();
		header("Location: ".APP_URL."login/");
	}