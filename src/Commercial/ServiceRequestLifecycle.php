<?php

declare(strict_types=1);

namespace OrigenSalud\Commercial;

/** Reglas puras del ciclo de solicitudes. Sin base de datos ni efectos. */
final class ServiceRequestLifecycle
{
    public const STATUSES = [
        'submitted',
        'under_review',
        'additional_information_required',
        'approved',
        'rejected',
        'cancelled',
    ];

    /** Equivalencia de lectura para solicitudes anteriores a V12.002. */
    private const LEGACY = [
        'received' => 'submitted',
        'needs_info' => 'additional_information_required',
        'converted' => 'approved',
    ];

    /** @var array<string, list<string>> */
    private const TRANSITIONS = [
        'submitted' => ['under_review', 'additional_information_required', 'rejected', 'cancelled'],
        'under_review' => ['additional_information_required', 'approved', 'rejected', 'cancelled'],
        'additional_information_required' => ['under_review', 'approved', 'rejected', 'cancelled'],
        'approved' => [],
        'rejected' => [],
        'cancelled' => [],
    ];

    public static function normalize(string $status): string
    {
        return self::LEGACY[$status] ?? $status;
    }

    public static function legacyEquivalent(string $canonical): ?string
    {
        $legacy = array_search($canonical, self::LEGACY, true);

        return is_string($legacy) ? $legacy : null;
    }

    public static function isValid(string $status): bool
    {
        return in_array(self::normalize($status), self::STATUSES, true);
    }

    public static function can(string $from, string $to): bool
    {
        return in_array(self::normalize($to), self::TRANSITIONS[self::normalize($from)] ?? [], true);
    }

    /** @return list<string> */
    public static function allowed(string $from): array
    {
        return self::TRANSITIONS[self::normalize($from)] ?? [];
    }

    public static function isTerminal(string $status): bool
    {
        return (self::TRANSITIONS[self::normalize($status)] ?? []) === [];
    }

    public static function normalizeNote(?string $note, int $maxLength = 2000): ?string
    {
        if ($note === null) {
            return null;
        }
        $note = trim($note);
        if ($note === '') {
            return null;
        }

        return mb_substr($note, 0, $maxLength);
    }

    /** Identificador legible, sin significado comercial ni financiero. */
    public static function reference(): string
    {
        return 'SR-' . strtoupper(bin2hex(random_bytes(4)));
    }
}
