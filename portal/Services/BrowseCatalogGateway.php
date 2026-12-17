<?php

declare(strict_types=1);

namespace OrigenSalud\Portal\Services;

/**
 * Acceso de Browse a las consultas de catálogo.
 *
 * La implementación real delega en CatalogRepository. La interfaz existe para
 * poder verificar la instrumentación con fixtures, sin base de datos y sin
 * alterar el comportamiento del portal.
 */
interface BrowseCatalogGateway
{
    public function available(): bool;

    /** @param list<string> $domains @param array<string, string> $filters @return array<string, mixed> */
    public function search(
        string $query,
        array $domains,
        string $language,
        int $limit,
        int $offset,
        string $catalogs,
        array $filters
    ): array;

    /** @return array<string, mixed>|null */
    public function find(string $id, string $language, string $catalogs): ?array;

    /** @return array<string, mixed> */
    public function detailSections(string $id, string $language, string $catalogs): array;
}
