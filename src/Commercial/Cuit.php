<?php

declare(strict_types=1);

namespace OrigenSalud\Commercial;

/**
 * Normalización y validación canónica de CUIT/CUIL argentino.
 *
 * No guarda datos comerciales: solo transforma identificadores fiscales
 * recibidos desde formularios o devueltos por el adaptador de Invoice Ninja.
 * Un valor sin formato de CUIT se normaliza, pero nunca se presenta como CUIT
 * válido; las organizaciones extranjeras o profesionales pueden no tenerlo.
 */
final class Cuit
{
    private const WEIGHTS = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];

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

    /** Devuelve el CUIT canónico (11 dígitos) o null si no es válido. */
    public static function canonical(string $value): ?string
    {
        return self::isValid($value) ? self::digits($value) : null;
    }

    /**
     * Clave de correspondencia: CUIT canónico si es válido; en otro caso,
     * identificador fiscal normalizado sin formato CUIT. El correo nunca
     * interviene en esta clave.
     */
    public static function matchingKey(string $value): string
    {
        $canonical = self::canonical($value);

        return $canonical ?? self::normalize($value);
    }
}
