<?php
/**
 * La imagen JPEG de la convocatoria.
 *
 *   convocatoriaImagen/{equipo}/?torneo=&rival=&fecha=&hora=&lugar=&j[]=…
 *       la de un partido real (desde convocatoria/{torneo}/{equipo}/).
 *   convocatoriaImagen/0/?muestra=1[&plantilla=ID]
 *       la vista previa de Core › Convocatoria, con datos inventados.
 *   &descargar=1 la entrega como archivo adjunto.
 *
 * Permiso: hereda de Torneos o de Core › Convocatoria (ds_core/inc/vistas_apoyo.php).
 * ESTE ARCHIVO SÓLO VALIDA Y ENVÍA: el dibujo es app/lib/convocatoria.php.
 */

	ob_start();
	use app\controllers\convocatoriaController;

	$insConv = new convocatoriaController();
	$fallar = static function (int $codigo, string $texto): void {
		ob_end_clean();
		http_response_code($codigo);
		header('Content-Type: text/plain; charset=utf-8');
		exit($texto);
	};

	$equipoId = isset($url[1]) ? (int)$url[1] : 0;
	$muestra  = ($_GET['muestra'] ?? '') === '1';

	if ($muestra) {
		/* Una plantilla concreta sólo para quien la ajusta en Core: el resto
		   ve siempre la activa. */
		$idPlantilla = (int)($_GET['plantilla'] ?? 0);
		if ($idPlantilla > 0 && !usuario_tiene_permiso('convocatoriaPlantilla', 'core')) { $idPlantilla = 0; }
		$p = $insConv->plantilla($idPlantilla);
		$datos = convocatoriaController::datosDeMuestra();
		$archivo = 'convocatoria_muestra';
	} else {
		$equipo = $equipoId > 0 ? $insConv->equipo($equipoId) : null;
		if ($equipo === null) { $fallar(404, 'Equipo no encontrado.'); }

		$datos = $insConv->datosDelPartido($equipo, $_GET);
		if (isset($datos['error'])) { $fallar(400, $datos['error']); }

		$p = $insConv->plantilla();
		$archivo = 'convocatoria_' . preg_replace('/[^a-z0-9]+/', '_',
			strtolower(ds_sin_tildes($datos['equipo'] . '_' . $datos['rival']))) . '_' . str_replace('-', '', $datos['fecha']);
	}

	if ($p === null) {
		$fallar(500, 'No hay ninguna plantilla de convocatoria activa. Se configura en Core › Convocatoria.');
	}

	require_once __DIR__ . '/../../lib/convocatoria.php';
	$img = convocatoria_imagen($datos, $p);

	ob_end_clean();
	header('Content-Type: image/jpeg');
	header('Content-Disposition: ' . (($_GET['descargar'] ?? '') === '1' ? 'attachment' : 'inline')
		. '; filename="' . trim($archivo, '_') . '.jpg"');
	/* Sin caché: cambiar un dato o la plantilla tiene que verse al momento. */
	header('Cache-Control: no-store');
	header('X-Content-Type-Options: nosniff');
	imagejpeg($img, null, 92);
	imagedestroy($img);
	exit;
