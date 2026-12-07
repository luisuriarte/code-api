<?php

declare(strict_types=1);

namespace OrigenSalud\Api\Services;

/**
 * Registro de idempotencia basado en archivos, sin base de datos ni migraciones.
 *
 * OpenWA entrega webhooks con semántica at-least-once: el mismo evento puede
 * llegar más de una vez (reintentos, replay tras un crash). Este almacén
 * reclama una clave de forma atómica con `fopen(..., 'x')` y la conserva
 * durante un TTL acotado.
 *
 * No guarda contenido de mensajes: el nombre del archivo es el hash de la
 * clave (evento + idempotencyKey) y el contenido es solo el timestamp Unix.
 */
final class WebhookIdempotencyStore
{
    private readonly string $directory;

    public function __construct(string $directory, private readonly int $ttlSeconds = 86400)
    {
        $this->directory = rtrim($directory, "/\\");
    }

    /** Reclama la clave. Devuelve true solo la primera vez dentro del TTL. */
    public function claim(string $key): bool
    {
        $this->ensureDirectory();

        $path = $this->path($key);
        $expiresBefore = time() - max(60, $this->ttlSeconds);

        if (is_file($path)) {
            $mtime = @filemtime($path);

            if ($mtime !== false && $mtime > $expiresBefore) {
                return false;
            }

            @unlink($path);
        }

        $handle = @fopen($path, 'x');

        if ($handle === false) {
            // Otra petición ganó la carrera o el directorio dejó de ser
            // escribible. Si el archivo existe, es un duplicado legítimo.
            if (is_file($path)) {
                return false;
            }

            throw new \RuntimeException('idempotency_store_unavailable');
        }

        @fwrite($handle, (string) time());
        @fclose($handle);

        $this->maybePrune($expiresBefore);

        return true;
    }

    /** Libera la clave para permitir un reintento tras un fallo de reenvío. */
    public function release(string $key): void
    {
        $path = $this->path($key);

        if (is_file($path)) {
            @unlink($path);
        }
    }

    private function path(string $key): string
    {
        return $this->directory . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.lock';
    }

    private function ensureDirectory(): void
    {
        if (is_dir($this->directory)) {
            return;
        }

        if (!@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('idempotency_store_unavailable');
        }
    }

    private function maybePrune(int $expiresBefore): void
    {
        try {
            if (random_int(1, 100) !== 1) {
                return;
            }
        } catch (\Throwable $exception) {
            return;
        }

        $entries = @scandir($this->directory, SCANDIR_SORT_NONE);

        if (!is_array($entries)) {
            return;
        }

        $checked = 0;

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $checked >= 2000) {
                continue;
            }

            $checked++;
            $path = $this->directory . DIRECTORY_SEPARATOR . $entry;

            if (!str_ends_with($entry, '.lock') || !is_file($path)) {
                continue;
            }

            $mtime = @filemtime($path);

            if ($mtime !== false && $mtime <= $expiresBefore) {
                @unlink($path);
            }
        }
    }
}
