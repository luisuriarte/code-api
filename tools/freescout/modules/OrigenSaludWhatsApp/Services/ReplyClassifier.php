<?php

namespace Modules\OrigenSaludWhatsApp\Services;

/**
 * Clasifica hilos de FreeScout para decidir si deben reenviarse a WhatsApp.
 *
 * Usa los valores reales de FreeScout 1.8.254 (verificados en Fase 1) pero
 * expresados como enteros locales para que la clase pueda probarse sin cargar
 * el core de FreeScout:
 *   Thread::TYPE_CUSTOMER = 1, TYPE_MESSAGE = 2, TYPE_NOTE = 3,
 *   TYPE_LINEITEM = 4, TYPE_CHAT = 8
 *   Thread::STATE_DRAFT = 1, STATE_PUBLISHED = 2, STATE_HIDDEN = 3,
 *   STATE_REVIEW = 4
 */
final class ReplyClassifier
{
    public const REASON_OK = 'ok';
    public const REASON_INTERNAL_NOTE = 'internal_note';
    public const REASON_SYSTEM_MESSAGE = 'system_message';
    public const REASON_NOT_PUBLIC_REPLY = 'not_public_reply';
    public const REASON_DRAFT = 'draft';
    public const REASON_MODULE_ORIGIN = 'module_origin';
    public const REASON_EMPTY = 'empty';

    private const TYPE_CUSTOMER = 1;
    private const TYPE_MESSAGE = 2;
    private const TYPE_NOTE = 3;
    private const TYPE_LINEITEM = 4;
    private const TYPE_CHAT = 8;

    private const STATE_PUBLISHED = 2;

    /**
     * @param array<string, mixed> $thread
     * @return array{ok: bool, reason: string}
     */
    public static function classify(array $thread): array
    {
        $type = (int) ($thread['type'] ?? 0);
        $state = (int) ($thread['state'] ?? 0);

        if ($type === self::TYPE_NOTE) {
            return self::reason(self::REASON_INTERNAL_NOTE);
        }

        if (in_array($type, [self::TYPE_LINEITEM, self::TYPE_CHAT], true)) {
            return self::reason(self::REASON_SYSTEM_MESSAGE);
        }

        if ($type !== self::TYPE_MESSAGE) {
            return self::reason(self::REASON_NOT_PUBLIC_REPLY);
        }

        if ($state !== self::STATE_PUBLISHED) {
            return self::reason(self::REASON_DRAFT);
        }

        $meta = $thread['meta'] ?? [];
        if (is_string($meta)) {
            $decoded = json_decode($meta, true);
            $meta = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($meta)) {
            $meta = [];
        }

        if (!empty($meta['origen_wa_origin']) || !empty($meta['origensaludwhatsapp_origin'])) {
            return self::reason(self::REASON_MODULE_ORIGIN);
        }

        $body = trim((string) ($thread['body'] ?? ''));
        if (trim(strip_tags($body)) === '') {
            return self::reason(self::REASON_EMPTY);
        }

        return ['ok' => true, 'reason' => self::REASON_OK];
    }

    /**
     * @param array<string, mixed> $conversation
     */
    public static function isWhatsAppConversation(array $conversation): bool
    {
        return strtolower(trim((string) ($conversation['channel'] ?? ''))) === 'whatsapp';
    }

    /** @return array{ok: bool, reason: string} */
    private static function reason(string $reason): array
    {
        return ['ok' => false, 'reason' => $reason];
    }
}
