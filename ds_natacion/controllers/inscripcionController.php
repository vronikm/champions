<?php

namespace natacion\controllers;

/**
 * Natación › Inscripción online (2026-12-02, migración 110).
 *
 * Como Fútbol › Inscripción Online: el personal genera un enlace firmado
 * para una piscina y lo comparte por WhatsApp; la familia —o el nadador
 * adulto— llena ds_form/natacion.php y el nadador queda registrado, activo
 * y sin curso. «Inscripciones pendientes» lista a esos nadadores hasta que
 * el personal los inscribe en un curso o les asigna un plan de uso.
 *
 *
 * EL ENLACE
 *
 *   ds_form/natacion.php?t=base64url({"p":piscina,"exp":unix}).base64url(firma)
 *
 * La firma es HMAC-SHA256 con una llave DERIVADA de TOKEN_SECRET
 * («ds-inscripcion-natacion|…»): un enlace de Fútbol no abre el formulario
 * de Natación ni al revés, aunque alguien junte las piezas. La misma
 * derivación vive en ds_form/app/models/TokenHelper::llaveNatacion().
 * La piscina la fija el enlace; el formulario nunca la toma del navegador.
 */
class inscripcionController extends natacionController
{
    public const VIGENCIAS = [24 => '1 día', 72 => '3 días', 168 => '7 días', 336 => '14 días', 720 => '30 días'];

    private static function llave(): string
    {
        return hash('sha256', 'ds-inscripcion-natacion|' . TOKEN_SECRET);
    }

    private static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    public static function urlFormulario(int $piscinaId, int $vence): string
    {
        $carga = self::b64(json_encode(['p' => $piscinaId, 'exp' => $vence]));
        return DS_HUB_URL . 'ds_form/natacion.php?t=' . $carga . '.' . self::b64(hash_hmac('sha256', $carga, self::llave()));
    }

    /** Puerta AJAX «generarEnlaceInscripcion». */
    public function generarEnlace(): string
    {
        if (!puede_crear('inscripcionEnlace')) return $this->sinPermiso('generar enlaces de inscripción');
        if (!defined('TOKEN_SECRET') || TOKEN_SECRET === '') {
            error_log('[natación inscripción] Falta TOKEN_SECRET en ds_core/config/secrets.php');
            return $this->error('Configuración incompleta', 'Falta la clave para firmar los enlaces. Avise al administrador del sistema.');
        }

        $piscinaId = $this->entero('piscina_id');
        $horas     = $this->entero('horas');
        if (!isset(self::VIGENCIAS[$horas])) $horas = 72;

        /* Se valida contra la base (piscina activa y de las sedes del usuario), no contra el <select>. */
        if (!$this->piscinaPermitida($piscinaId, true)) {
            return $this->error('Piscina no válida', 'Elija una piscina activa de sus sedes.');
        }
        $piscina = $this->piscina($piscinaId);

        $vence = time() + $horas * 3600;
        $url   = self::urlFormulario($piscinaId, $vence);
        $org   = ds_nombre_organizacion((int)$piscina['piscina_sedeid']);
        $mensaje = "¡Hola! 👋 Te comparto el enlace de inscripción de *Natación* de *{$org}* — *{$piscina['piscina_nombre']}*.\n\n"
                 . "📝 Completa los datos del nadador desde tu celular:\n{$url}\n\n"
                 . "⏳ El enlace vence el " . date('d/m/Y \a \l\a\s H:i', $vence) . '.';

        $con = $this->con();
        if ($con) {
            try { $this->auditar($con, 'enlace', $piscinaId, 'generar', null, ['horas' => $horas, 'vence' => date('Y-m-d H:i', $vence)], 'Inscripción online'); }
            catch (\Throwable $e) { $this->registrarError('Auditoría del enlace de inscripción', $e); }
        }

        return $this->json([
            'tipo' => 'enlace', 'icono' => 'success', 'titulo' => 'Enlace generado',
            'url' => $url, 'mensaje' => $mensaje, 'piscina' => $piscina['piscina_nombre'],
            'vence' => date('d/m/Y H:i', $vence), 'vigencia' => self::VIGENCIAS[$horas],
        ]);
    }

    /**
     * Nadadores inscritos en línea que todavía no tienen curso ni plan de
     * uso activos: la lista de tareas del personal. Se reconocen por su
     * consentimiento de origen FORMULARIO (la huella del formulario).
     */
    public function pendientes(): array
    {
        return $this->filas(
            "SELECT n.nadador_id, n.nadador_identificacion, n.nadador_fechanacimiento, n.nadador_celular,
                    n.nadador_condicion_medica IS NOT NULL AND n.nadador_condicion_medica <> '' AS tiene_alerta,
                    CONCAT_WS(' ', n.nadador_primernombre, n.nadador_segundonombre, n.nadador_apellidopaterno, n.nadador_apellidomaterno) AS nombre,
                    p.piscina_nombre,
                    CONCAT(r.representante_nombres, ' ', r.representante_apellidos) AS representante, r.representante_celular,
                    o.fecha_online, DATEDIFF(CURDATE(), DATE(o.fecha_online)) AS dias_espera, o.imagen
               FROM dsn_nadador n
               JOIN dsn_piscina p ON p.piscina_id = n.nadador_piscinaid
               LEFT JOIN dsn_representante r ON r.representante_id = n.nadador_representanteid
               JOIN (SELECT consent_nadadorid, MIN(consent_fecha) AS fecha_online,
                            MAX(consent_tipo = 'IMAGEN' AND consent_otorgado = 'S') AS imagen
                       FROM dsn_consentimiento WHERE consent_origen = 'FORMULARIO'
                      GROUP BY consent_nadadorid) o ON o.consent_nadadorid = n.nadador_id
              WHERE n.nadador_estado = 'A' AND " . $this->sqlPiscina('n.nadador_piscinaid') . "
                AND NOT EXISTS (SELECT 1 FROM dsn_inscripcion i WHERE i.inscripcion_nadadorid = n.nadador_id AND i.inscripcion_estado = 'A')
                AND NOT EXISTS (SELECT 1 FROM dsn_plan pl WHERE pl.plan_nadadorid = n.nadador_id AND pl.plan_estado = 'A')
              ORDER BY o.fecha_online DESC"
        );
    }

    /**
     * Autorizaciones LOPDP de un nadador (la última de cada tipo), para su
     * ficha: el personal debe saber, p. ej., si puede publicar su foto.
     */
    public function autorizaciones(int $nadadorId): array
    {
        $salida = [];
        foreach ($this->filas(
            "SELECT c.consent_tipo, c.consent_otorgado, c.consent_fecha, c.consent_origen
               FROM dsn_consentimiento c
              WHERE c.consent_nadadorid = :n
                AND c.consent_id = (SELECT MAX(x.consent_id) FROM dsn_consentimiento x
                                     WHERE x.consent_nadadorid = c.consent_nadadorid AND x.consent_tipo = c.consent_tipo)",
            [':n' => $nadadorId]) as $c) {
            $salida[$c['consent_tipo']] = $c;
        }
        return $salida;
    }
}
