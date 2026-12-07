<?php

namespace Modules\OrigenSaludWhatsApp\Services;

/**
 * Diagnóstico acotado para la pantalla administrativa.
 *
 * Solo guarda metadatos permitidos (motivo, estado, ids opacos). Nunca guarda
 * textos de mensajes, teléfonos, firmas, nonces ni secretos.
 */
final class Diagnostics
{
    public const CACHE_KEY = 'origensaludwhatsapp:recent_errors';
    private const MAX_ENTRIES = 20;

    /** @param array<string, mixed> $context */
    public static function error(string $context, string $reason, array $context_data = []): void
    {
        $entry = [
            'at' => date('c'),
            'context' => mb_substr($context, 0, 64),
            'reason' => mb_substr($reason, 0, 64),
            'meta' => self::sanitize($context_data),
        ];

        try {
            $entries = \Cache::get(self::CACHE_KEY, []);
            $entries = is_array($entries) ? $entries : [];
            array_unshift($entries, $entry);
            $entries = array_slice($entries, 0, self::MAX_ENTRIES);
            \Cache::put(self::CACHE_KEY, $entries, now()->addDays(7));
        } catch (\Throwable $exception) {
            // La caché es best-effort; no debe romper el flujo principal.
        }

        if (class_exists('\Log')) {
            \Log::warning('OrigenSaludWhatsApp: ' . $entry['context'] . ' | ' . $entry['reason'], $entry['meta']);
        }
    }

    /** @return array<int, array<string, mixed>> */
    public static function recent(int $limit = 10): array
    {
        try {
            $entries = \Cache::get(self::CACHE_KEY, []);
        } catch (\Throwable $exception) {
            return [];
        }

        if (!is_array($entries)) {
            return [];
        }

        return array_slice(array_values(array_filter($entries, 'is_array')), 0, max(1, min(self::MAX_ENTRIES, $limit)));
    }

    public static function clear(): void
    {
        try {
            \Cache::forget(self::CACHE_KEY);
        } catch (\Throwable $exception) {
            // Nada que hacer.
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, scalar>
     */
    private static function sanitize(array $data): array
    {
        $allowed = ['reason', 'status', 'event_id', 'conversation_id', 'thread_id', 'path', 'mailbox_id', 'http_status'];
        $safe = [];

        foreach ($allowed as $key) {
            if (!array_key_exists($key, $data)) {
                continue;
            }

            $value = $data[$key];
            if (is_bool($value)) {
                $safe[$key] = $value ? 1 : 0;
            } elseif (is_int($value) || is_float($value)) {
                $safe[$key] = $value;
            } elseif (is_string($value)) {
                $safe[$key] = mb_substr($value, 0, 120);
            }
        }

        return $safe;
    }
}
