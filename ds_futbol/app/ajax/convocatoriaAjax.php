<?php
	require_once __DIR__ . "/../../../ds_core/inc/errores.php"; // antes que config: si falla, sin rutas a la vista
	require_once "../../config/app.php";
	require_once "../views/inc/session_start.php";
	require_once "../../autoload.php";

	/* Guardia: sesión + origen + CSRF + permiso de la acción sobre Torneos.
	   «registrar_rival» exige crear, «eliminar_rival» eliminar y
	   «actualizar_posicion» editar (accion_de_operacion, ds_core/inc/seguridad.php). */
	$GUARD_VISTA = "torneoList";
	require_once "../views/inc/ajax_guard.php";

	use app\controllers\convocatoriaController;

	header('Content-Type: application/json; charset=utf-8');
	$insConv = new convocatoriaController();

	switch ($_POST['modulo_convocatoria'] ?? '') {
		case 'registrar_rival': echo $insConv->registrarRival(); break;
		case 'eliminar_rival':  echo $insConv->eliminarRival();  break;
		case 'actualizar_posicion': echo $insConv->actualizarPosicion(); break;
		case 'subir_escudo_rival':  echo $insConv->subirEscudoRival();  break;
		case 'quitar_escudo_rival': echo $insConv->quitarEscudoRival(); break;
		/* Torneos › Equipos rivales */
		case 'crear_rival':         echo $insConv->crearRival();        break;
		case 'actualizar_rival':    echo $insConv->actualizarRival();   break;
		default:
			http_response_code(400);
			echo json_encode(['ok' => false, 'texto' => 'Operación no válida.'], JSON_UNESCAPED_UNICODE);
	}
