<?php

namespace App\Helpers;

/**
 * El `code` de /documentos-generales-pdf.
 *
 * Va firmado: sin la firma cualquiera podría cambiar el consecutivo y abrir el documento de otro cliente.
 * Los enlaces y QR que se enviaron antes de existir la firma se siguen leyendo, con 'firmado' => false.
 */
class EnlaceDocumento
{
    private const CAMPOS = ['has_empresa', 'id_comprobante', 'consecutivo', 'fecha_manual'];

    public static function generar($idEmpresa, $idComprobante, $consecutivo, $fechaManual): string
    {
        // Ida y vuelta por JSON: las fechas pueden llegar como objeto y se firma lo mismo que luego se lee
        $datos = json_decode(json_encode(array_combine(self::CAMPOS, [$idEmpresa, $idComprobante, $consecutivo, $fechaManual])), true);
        $datos['firma'] = self::firmar($datos);

        return rtrim(strtr(base64_encode(gzcompress(json_encode($datos), 9)), '+/', '-_'), '=');
    }

    /** null si el código no se puede leer o si trae una firma que no corresponde. */
    public static function leer(?string $codigo): ?array
    {
        if (!$codigo || strlen($codigo) > 2000) return null;

        $binario = base64_decode(strtr($codigo, '-_', '+/'));
        $json = $binario ? @gzuncompress($binario, 4096) : false;
        $datos = $json ? json_decode($json, true) : null;

        if (!is_array($datos)) return null;

        foreach (self::CAMPOS as $campo) {
            if (!isset($datos[$campo]) || !is_scalar($datos[$campo])) return null;
        }

        $firmado = array_key_exists('firma', $datos);
        if ($firmado && (!is_string($datos['firma']) || !hash_equals(self::firmar($datos), $datos['firma']))) return null;

        return array_intersect_key($datos, array_flip(self::CAMPOS)) + ['firmado' => $firmado];
    }

    private static function firmar(array $datos): string
    {
        $texto = 'documento|' . implode('|', array_map(fn ($campo) => (string) $datos[$campo], self::CAMPOS));

        return substr(hash_hmac('sha256', $texto, config('app.key')), 0, 32);
    }
}
