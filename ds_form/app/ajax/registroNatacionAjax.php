<?php

/**
 * Endpoint del formulario público de inscripción de NATACIÓN (migración 110).
 *
 * Sólo POST, y sólo si la sesión la abrió un enlace de Natación válido y
 * vigente (ds_form/natacion.php). La piscina sale de la sesión, nunca del POST.
 */

	header("Content-Type: application/json; charset=utf-8");
	header("X-Content-Type-Options: nosniff");
	header("X-Frame-Options: DENY");

	require_once __DIR__ . "/../../../ds_core/inc/errores.php";
	require_once "../../config/app.php";
	require_once "../../autoload.php";

	use app\controllers\registroNatacionController;

	session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
	require_once "../views/inc/session_start.php";

	function salir_natacion(string $titulo, string $texto, int $codigo = 403): void {
		http_response_code($codigo);
		echo json_encode(["tipo" => "simple", "titulo" => $titulo, "texto" => $texto, "icono" => "error"], JSON_UNESCAPED_UNICODE);
		exit();
	}

	if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
		salir_natacion("Método no permitido", "Solicitud inválida.", 405);
	}

	$piscinaId = (int)($_SESSION['natacion_piscinaid'] ?? 0);
	$expToken  = (int)($_SESSION['natacion_exp'] ?? 0);

	if (empty($_SESSION['natacion_valida']) || $piscinaId <= 0) {
		salir_natacion("Acceso denegado", "El enlace de inscripción no es válido. Utilice el enlace que le compartió la escuela.");
	}
	/* El enlace pudo vencer mientras se llenaba el formulario. */
	if (time() > $expToken) {
		salir_natacion("Enlace expirado", "El tiempo para completar la inscripción terminó. Pida un nuevo enlace a la escuela.", 410);
	}

	echo (new registroNatacionController())->registrar($piscinaId);
