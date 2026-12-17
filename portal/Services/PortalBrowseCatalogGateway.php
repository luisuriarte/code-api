<?php

declare(strict_types=1);

namespace OrigenSalud\Portal\Services;

use OrigenSalud\Portal\Repositories\CatalogRepository;

/** Implementación de producción: delega literalmente en CatalogRepository. */
final class PortalBrowseCatalogGateway implements BrowseCatalogGateway
{
    public function available(): bool
    {
        return CatalogRepository::available();
    }

    public function search(
        string $query,
        array $domains,
        string $language,
        int $limit,
        int $offset,
        string $catalogs,
        array $filters
    ): array {
        return CatalogRepository::search(
            $query,
            $domains,
            $language,
            $limit,
            $offset,
            $catalogs,
            $filters
        );
    }

    public function find(string $id, string $language, string $catalogs): ?array
    {
        return CatalogRepository::find($id, $language, $catalogs);
    }

    public function detailSections(string $id, string $language, string $catalogs): array
    {
        return CatalogRepository::detailSections($id, $language, $catalogs);
    }
}
