<?php

/**
 * TokenHelper — Validación de tokens HMAC de los enlaces de inscripción.
 *
 * Los tokens los emite el sistema principal Aquí solo se
 * verifican: firma HMAC-SHA256 y fecha de expiración.
 *
 * Formato del token:  base64url(payload).base64url(signature)
 * Payload JSON:       { "sede_id": int, "exp": unix_timestamp }
 */

namespace app\models;

class TokenHelper
{
    /**
     * Valida un token y devuelve el payload decodificado, o null si es
     * inválido o está expirado.
     */
    public static function validar(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }

        [$payloadB64, $signatureB64] = $parts;

        // Verificar firma HMAC (hash_equals evita ataques de temporización)
        $expectedSignature = hash_hmac('sha256', $payloadB64, TOKEN_SECRET);
        $receivedSignature = self::base64urlDecode($signatureB64);

        if (!hash_equals($expectedSignature, $receivedSignature)) {
            return null;
        }

        // Decodificar payload
        $payload = json_decode(self::base64urlDecode($payloadB64), true);
        if (!$payload || !isset($payload['sede_id'], $payload['exp'])) {
            return null;
        }

        // Verificar expiración
        if (time() > $payload['exp']) {
            return null;
        }

        return $payload;
    }

    /**
     * Verifica si un token con firma válida ya expiró, para poder mostrar
     * el mensaje "enlace expirado" en lugar de "enlace inválido".
     *
     * Un token con firma inválida nunca se reporta como expirado: eso
     * revelaría que el payload es legible sin conocer la clave.
     */
    public static function estaExpirado(string $token): bool
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return false;
        }

        [$payloadB64, $signatureB64] = $parts;

        $expectedSignature = hash_hmac('sha256', $payloadB64, TOKEN_SECRET);
        $receivedSignature = self::base64urlDecode($signatureB64);

        if (!hash_equals($expectedSignature, $receivedSignature)) {
            return false;
        }

        $payload = json_decode(self::base64urlDecode($payloadB64), true);
        if (!$payload || !isset($payload['exp'])) {
            return false;
        }

        return time() > $payload['exp'];
    }

    /*----------  Enlace de autorización LOPDP (migración 074)  ----------*/

    /**
     * Valida el token de ds_form/autorizacion.php. Devuelve
     * ['r' => repre_id, 'c' => código, 'exp' => int, 'expirado' => bool]
     * si la firma es buena (vencido o no), o null si no lo es.
     *
     * La firma usa una llave derivada (ver ds_futbol TokenHelper): un token
     * de inscripción no pasa aquí, ni uno de autorización en validar(),
     * que exige sede_id.
     */
    public static function validarAutorizacion(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }

        [$payloadB64, $signatureB64] = $parts;

        $esperada = hash_hmac('sha256', $payloadB64, self::llaveAutorizacion());
        if (!hash_equals($esperada, self::base64urlDecode($signatureB64))) {
            return null;
        }

        $payload = json_decode(self::base64urlDecode($payloadB64), true);
        if (!is_array($payload) || !isset($payload['r'], $payload['c'], $payload['exp'])
            || !preg_match('/^[a-f0-9]{32}$/', (string)$payload['c'])) {
            return null;
        }

        return [
            'r'        => (int)$payload['r'],
            'c'        => (string)$payload['c'],
            'exp'      => (int)$payload['exp'],
            'expirado' => time() > (int)$payload['exp'],
        ];
    }

    /*----------  Enlace de inscripción de alumnos adultos (migración 086)  ----------*/

    /**
     * Valida el token de ds_form/adulto.php. Devuelve
     * ['sede_id' => int, 'exp' => int, 'expirado' => bool] si la firma es
     * buena (vencido o no), o null si no lo es.
     *
     * Llave derivada propia (ver ds_futbol TokenHelper::generarAdulto): un
     * enlace de menores no pasa aquí, ni uno de adultos por validar().
     */
    public static function validarAdulto(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }

        [$payloadB64, $signatureB64] = $parts;

        $esperada = hash_hmac('sha256', $payloadB64, self::llaveAdulto());
        if (!hash_equals($esperada, self::base64urlDecode($signatureB64))) {
            return null;
        }

        $payload = json_decode(self::base64urlDecode($payloadB64), true);
        if (!is_array($payload) || !isset($payload['sede_id'], $payload['exp'])) {
            return null;
        }

        return [
            'sede_id'  => (int)$payload['sede_id'],
            'exp'      => (int)$payload['exp'],
            'expirado' => time() > (int)$payload['exp'],
        ];
    }

    private static function llaveAdulto(): string
    {
        return hash('sha256', 'ds-inscripcion-adulto|' . TOKEN_SECRET);
    }

    /*----------  Enlace de inscripción de Natación (migración 110)  ----------*/

    /**
     * Token de ds_form/natacion.php: {"p": piscina, "exp": unix}, firmado con
     * su propia llave derivada. Lo genera ds_natacion
     * (inscripcionController::urlFormulario) con la misma derivación: un
     * enlace de Fútbol no abre éste ni al revés.
     */
    public static function validarNatacion(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }

        [$payloadB64, $signatureB64] = $parts;

        $esperada = hash_hmac('sha256', $payloadB64, self::llaveNatacion());
        if (!hash_equals($esperada, self::base64urlDecode($signatureB64))) {
            return null;
        }

        $payload = json_decode(self::base64urlDecode($payloadB64), true);
        if (!is_array($payload) || !isset($payload['p'], $payload['exp']) || (int)$payload['p'] <= 0) {
            return null;
        }

        return [
            'piscina_id' => (int)$payload['p'],
            'exp'        => (int)$payload['exp'],
            'expirado'   => time() > (int)$payload['exp'],
        ];
    }

    private static function llaveNatacion(): string
    {
        return hash('sha256', 'ds-inscripcion-natacion|' . TOKEN_SECRET);
    }

    private static function llaveAutorizacion(): string
    {
        return hash('sha256', 'ds-autorizacion-lopdp|' . TOKEN_SECRET);
    }

    private static function base64urlDecode(string $data): string
    {
        return base64_decode(strtr($data, '-_', '+/'));
    }
}
