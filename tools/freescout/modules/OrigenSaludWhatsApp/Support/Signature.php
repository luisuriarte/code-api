<?php

namespace Modules\OrigenSaludWhatsApp\Support;

/**
 * Firma canónica compartida con Origen Salud.
 *
 * Debe coincidir exactamente con
 * OrigenSalud\Portal\Services\FreeScoutWhatsAppGateway::signPayload().
 */
final class Signature
{
    public const AUDIENCE = 'origen-whatsapp-v1';

    public static function canonical(
        string $timestamp,
        string $nonce,
        string $audience,
        string $rawBody
    ): string {
        return $timestamp . "\n" . $nonce . "\n" . $audience . "\n" . $rawBody;
    }

    public static function sign(
        string $timestamp,
        string $nonce,
        string $audience,
        string $rawBody,
        string $sharedSecret
    ): string {
        return hash_hmac('sha256', self::canonical($timestamp, $nonce, $audience, $rawBody), $sharedSecret);
    }

    public static function verify(
        string $expectedSignature,
        string $timestamp,
        string $nonce,
        string $audience,
        string $rawBody,
        string $sharedSecret
    ): bool {
        if ($sharedSecret === '') {
            return false;
        }

        $expectedSignature = strtolower(trim($expectedSignature));

        if (preg_match('/^[0-9a-f]{64}$/', $expectedSignature) !== 1) {
            return false;
        }

        return hash_equals(
            self::sign($timestamp, $nonce, $audience, $rawBody, $sharedSecret),
            $expectedSignature
        );
    }
}
