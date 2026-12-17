<?php

declare(strict_types=1);

namespace OrigenSalud\Portal\Services;

/**
 * Punto de acceso único a la telemetría de Browse.
 *
 * Genera identificadores efímeros en backend. `request_id` se conserva durante
 * el proceso PHP (una solicitud HTTP en el modelo PHP-FPM del portal) para
 * correlacionar operaciones; `operation_id` es único por operación lógica.
 * Ninguno se lee del cliente ni se persiste en cookies.
 */
final class BrowseTelemetry
{
    private static ?BrowseTelemetryRecorderInterface $recorder = null;

    private static ?string $requestId = null;

    public static function recorder(): BrowseTelemetryRecorderInterface
    {
        return self::$recorder ??= new BrowseTelemetryRecorder();
    }

    public static function setRecorder(?BrowseTelemetryRecorderInterface $recorder): void
    {
        self::$recorder = $recorder;
    }

    public static function requestId(): string
    {
        return self::$requestId ??= self::uuid4();
    }

    public static function operationId(): string
    {
        return self::uuid4();
    }

    /** UUIDv4 generado exclusivamente en backend. */
    public static function uuid4(): string
    {
        try {
            $bytes = random_bytes(16);
        } catch (\Throwable) {
            // Fallback defensivo: mantiene el formato UUIDv4 sin romper Browse.
            $bytes = '';
            for ($index = 0; $index < 16; $index++) {
                $bytes .= chr(mt_rand(0, 255));
            }
        }

        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-'
            . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }

    /** Reinicia el estado estático; previsto para pruebas aisladas. */
    public static function reset(): void
    {
        self::$recorder = null;
        self::$requestId = null;
    }
}
