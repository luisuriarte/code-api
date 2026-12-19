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

    /** @var callable(int): string|null */
    private static $randomBytesGenerator = null;

    public static function recorder(): BrowseTelemetryRecorderInterface
    {
        return self::$recorder ??= new BrowseTelemetryRecorder();
    }

    public static function setRecorder(?BrowseTelemetryRecorderInterface $recorder): void
    {
        self::$recorder = $recorder;
    }

    /**
     * Inyecta un generador de bytes para pruebas aisladas.
     *
     * El generador recibe la cantidad de bytes solicitada y debe devolver una
     * cadena binaria de ese largo. Usar null restaura `random_bytes()`.
     *
     * @param callable(int): string|null $generator
     */
    public static function setRandomBytesGenerator(?callable $generator): void
    {
        self::$randomBytesGenerator = $generator;
    }

    public static function requestId(): string
    {
        return self::$requestId ??= self::uuid4();
    }

    public static function operationId(): string
    {
        return self::uuid4();
    }

    /**
     * UUIDv4 generado exclusivamente en backend con CSPRNG.
     *
     * No tiene fallback no criptográfico: si el CSPRNG falla, la excepción se
     * propaga para que la capa de instrumentación omita la telemetría.
     */
    public static function uuid4(): string
    {
        $generator = self::$randomBytesGenerator;
        $bytes = $generator !== null ? $generator(16) : random_bytes(16);
        if (!is_string($bytes) || strlen($bytes) !== 16) {
            throw new \RuntimeException('browse_telemetry: csprng_invalid_output');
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
        self::$randomBytesGenerator = null;
    }
}
