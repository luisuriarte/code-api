<?php

declare(strict_types=1);

namespace OrigenSalud\Commercial;

/**
 * Normalización y validación de identificadores fiscales.
 *
 * CUIT y CUIL comparten el dígito verificador pero se distinguen por prefijo.
 * Los identificadores extranjeros y los no verificados se normalizan como clave
 * alternativa, nunca como CUIT/CUIL. No guarda datos comerciales ni habilita
 * vinculación automática: el correo no interviene en ninguna comparación.
 */
final class Cuit
{
    private const WEIGHTS = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];
    private const CUIT_PREFIXES = ['30', '33', '34'];
    private const CUIL_PREFIXES = ['20', '23', '24', '27'];
    public const KINDS = ['cuit', 'cuil', 'foreign', 'unverified'];

    /** Normaliza para comparación: mayúsculas y caracteres alfanuméricos. */
    public static function normalize(string $value): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $value) ?? '');
    }

    /** Solo dígitos, sin guiones, espacios ni puntos. */
    public static function digits(string $value): string
    {
        return preg_replace('/\D+/', '', $value) ?? '';
    }

    /** Indica si el valor tiene longitud de CUIT/CUIL antes de validarlo. */
    public static function isCuitLike(string $value): bool
    {
        return strlen(self::digits($value)) === 11;
    }

    /** Valida el dígito verificador del CUIT/CUIL. */
    public static function isValid(string $value): bool
    {
        $digits = self::digits($value);
        if (strlen($digits) !== 11) {
            return false;
        }

        $sum = 0;
        for ($index = 0; $index < 10; $index++) {
            $sum += ((int) $digits[$index]) * self::WEIGHTS[$index];
        }

        $remainder = $sum % 11;
        $expected = $remainder === 0 ? 0 : 11 - $remainder;

        return $expected <= 9 && $expected === (int) $digits[10];
    }

    /** Devuelve el CUIT/CUIL canónico (11 dígitos) o null si no es válido. */
    public static function canonical(string $value): ?string
    {
        return self::isValid($value) ? self::digits($value) : null;
    }

    /** Clasifica un identificador argentino válido como cuit o cuil. */
    public static function kind(string $value): ?string
    {
        if (!self::isValid($value)) {
            return null;
        }

        $prefix = substr(self::digits($value), 0, 2);
        if (in_array($prefix, self::CUIT_PREFIXES, true)) {
            return 'cuit';
        }
        if (in_array($prefix, self::CUIL_PREFIXES, true)) {
            return 'cuil';
        }

        return null;
    }

    /** Tipos admitidos para organization.tax_id_kind. */
    public static function isValidKind(string $value): bool
    {
        return in_array($value, self::KINDS, true);
    }

    /**
     * Clave de correspondencia: CUIT/CUIL canónico si es válido; en otro caso,
     * identificador fiscal normalizado sin formato argentino. El correo nunca
     * interviene en esta clave.
     */
    public static function matchingKey(string $value): string
    {
        $canonical = self::canonical($value);

        return $canonical ?? self::normalize($value);
    }
}
