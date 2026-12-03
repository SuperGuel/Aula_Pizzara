<?php

namespace App\Support;

/**
 * Crea "tickets" (JWT con firma HS256) que el servicio de Rust sabe revisar.
 * Un JWT son tres pedazos separados por puntos: cabecera.datos.firma
 */
class Hs256
{
    public static function encode(array $claims, string $secret): string
    {
        $header = self::b64(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload = self::b64(json_encode($claims, JSON_UNESCAPED_UNICODE));
        $signature = self::b64(hash_hmac('sha256', "$header.$payload", $secret, true));

        return "$header.$payload.$signature";
    }

    /** Solo para pruebas: devuelve los datos si la firma es buena, o null. */
    public static function decode(string $token, string $secret): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        $expected = self::b64(hash_hmac('sha256', "$parts[0].$parts[1]", $secret, true));
        if (! hash_equals($expected, $parts[2])) {
            return null;
        }

        return json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
    }

    private static function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
