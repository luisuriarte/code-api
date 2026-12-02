<?php

declare(strict_types=1);

namespace OrigenSalud\CustomerPortal\Services\InvoiceNinja;

/**
 * Transporte hacia Invoice Ninja.
 *
 * La lectura (get) es el uso habitual. La escritura (post) existe solo para
 * el alta idempotente de clientes de I1 y queda detrás de
 * INVOICE_NINJA_WRITE_ENABLED, apagado por defecto.
 *
 * @return array{ok: bool, status: int, data: ?array<string, mixed>, error: ?string}
 */
interface InvoiceNinjaTransport
{
    /**
     * @param array<string, string|int|null> $query
     */
    public function get(string $path, array $query = []): array;

    /**
     * @param array<string, mixed> $body
     * @return array{ok: bool, status: int, data: ?array<string, mixed>, error: ?string}
     */
    public function post(string $path, array $body): array;
}
