<?php

namespace Modules\OrigenSaludWhatsApp\Support;

/**
 * Normalización de teléfonos y chatIds de WhatsApp.
 *
 * Regla de negocio: la asociación con clientes se hace por teléfono
 * normalizado, nunca por el nombre visible de WhatsApp.
 */
final class Phone
{
    /**
     * Devuelve solo dígitos normalizados (sin `@c.us`).
     *
     * Por compatibilidad con la integración existente de Origen Salud, a los
     * números de 10 dígitos se les antepone `54`.
     */
    public static function normalize(string $raw): string
    {
        $raw = trim($raw);

        if ($raw === '') {
            return '';
        }

        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        $digits = ltrim($digits, '0');

        if ($digits === '') {
            return '';
        }

        if (strlen($digits) === 10) {
            $digits = '54' . $digits;
        }

        return strlen($digits) >= 8 && strlen($digits) <= 15 ? $digits : '';
    }

    /** Extrae los dígitos de un chatId `<digitos>@c.us` o `<digitos>@g.us`. */
    public static function fromChatId(string $chatId): string
    {
        if (preg_match('/^([0-9]{6,20})@(?:c|g)\.us$/', trim($chatId), $matches) !== 1) {
            return '';
        }

        return $matches[1];
    }

    public static function isValidE164(string $digits): bool
    {
        return preg_match('/^[1-9][0-9]{7,14}$/', $digits) === 1;
    }
}
