<?php

declare(strict_types=1);

namespace OrigenSalud\Api\Services;

/**
 * Verificación de la firma de los webhooks de OpenWA.
 *
 * Contrato real de OpenWA (SDK >= 0.5.1, servidor actual):
 *   X-OpenWA-Signature: sha256=<hex>
 *
 * El digest es HMAC-SHA256 sobre los bytes exactos del cuerpo, usando el
 * secreto configurado en el webhook. Los headers `X-OpenWA-*` restantes son
 * metadata sin firmar: la fuente de verdad es el cuerpo verificado.
 */
final class OpenWaWebhookSignature
{
    public const PREFIX = 'sha256=';

    public static function verify(string $rawBody, ?string $signature, string $secret): bool
    {
        if ($secret === '' || $signature === null) {
            return false;
        }

        $signature = trim($signature);

        if (preg_match('/^sha256=([a-f0-9]{64})$/i', $signature, $matches) !== 1) {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($expected, strtolower($matches[1]));
    }
}
