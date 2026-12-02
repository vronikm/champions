<?php
/*
| PDF de un recibo de Natación, con sesión (2026-12-02).
|   reciboPdf/?id=N              se abre en el navegador (ver / imprimir)
|   reciboPdf/?id=N&descargar=1  se descarga como archivo
| Es el mismo PDF que va adjunto por correo y que se comparte por WhatsApp:
| los tres salen de cajaController::reciboPdf(). El permiso es el de ver el
| recibo (ds_core/inc/vistas_apoyo.php) y cajaController::recibo() sólo
| devuelve recibos de las sedes del usuario.
*/

use natacion\controllers\cajaController;

$insCaja = new cajaController();
$recibo  = $insCaja->recibo((int)($_GET['id'] ?? 0));

if (!$recibo) {
    header('Location: ' . APP_URL . (usuario_tiene_permiso('ingresoList') ? 'ingresoList/' : 'cobroForm/'));
    exit;
}

/* Primero el PDF y después las cabeceras: si la generación falla, el aviso
   de error llega como página y no como un «PDF» roto. */
$contenido = $insCaja->reciboPdf($recibo, $insCaja->lineasRecibo((int)$recibo['recibo_id']));
header('Content-Type: application/pdf');
header('Content-Disposition: ' . (isset($_GET['descargar']) ? 'attachment' : 'inline')
       . '; filename="Recibo-Natacion-' . cajaController::numeroRecibo($recibo['recibo_numero']) . '.pdf"');
header('Cache-Control: private, no-store');
echo $contenido;
