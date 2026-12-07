<?php

namespace Modules\OrigenSaludWhatsApp\Services;

use App\Option;

/**
 * Configuración efectiva del módulo.
 *
 * El entorno aporta los valores por defecto; la pantalla administrativa puede
 * sobrescribir solo `enabled` y `mailbox_id` mediante la tabla `options` del
 * core. El secreto compartido nunca se guarda en la base ni se muestra.
 */
final class Settings
{
    public const OPTION_ENABLED = 'origensaludwhatsapp.enabled';
    public const OPTION_MAILBOX_ID = 'origensaludwhatsapp.mailbox_id';

    /** @return array<string, mixed> */
    public static function config(): array
    {
        $config = function_exists('config') ? config('origensaludwhatsapp') : [];
        $config = is_array($config) ? $config : [];

        $enabled = Option::get(self::OPTION_ENABLED, null);
        if ($enabled !== null && $enabled !== '') {
            $config['enabled'] = filter_var($enabled, FILTER_VALIDATE_BOOL);
        }

        $mailboxId = Option::get(self::OPTION_MAILBOX_ID, null);
        if ($mailboxId !== null && $mailboxId !== '') {
            $config['mailbox_id'] = (int) $mailboxId;
        }

        return $config;
    }

    public static function enabled(): bool
    {
        return !empty(self::config()['enabled']);
    }

    public static function mailboxId(): int
    {
        $mailboxId = (int) (self::config()['mailbox_id'] ?? 0);

        return $mailboxId > 0 ? $mailboxId : 0;
    }

    public static function save(bool $enabled, int $mailboxId): void
    {
        Option::set(self::OPTION_ENABLED, $enabled ? '1' : '0');

        if ($mailboxId > 0) {
            Option::set(self::OPTION_MAILBOX_ID, (string) $mailboxId);
        }
    }

    public static function secretConfigured(): bool
    {
        return strlen((string) (self::config()['shared_secret'] ?? '')) >= 32;
    }
}
