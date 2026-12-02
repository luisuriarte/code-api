<?php

declare(strict_types=1);

namespace OrigenSalud\Commercial;

use PDO;

/** Persistencia de vínculos, revisiones e historial comercial. Sin datos de verdad comercial. */
final class CommercialLinkRepository
{
    private PDO $connection;

    public function __construct(?PDO $connection = null)
    {
        $this->connection = $connection ?? CommercialAdminDatabase::connection();
    }

    public function connection(): PDO
    {
        return $this->connection;
    }

    /** @return array<string, mixed>|null */
    public function findOrganization(int $organizationId): ?array
    {
        $statement = $this->connection->prepare(
            'SELECT id, legal_name, display_name, tax_id_normalized, tax_id_cuit,
                    tax_id_kind, tax_id_cuit_verified_at, status
               FROM os_customer.organization
              WHERE id = :id'
        );
        $statement->execute([':id' => $organizationId]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /** @return list<array<string, mixed>> */
    public function searchOrganizations(string $query): array
    {
        $like = '%' . $query . '%';
        $statement = $this->connection->prepare(
            'SELECT id, legal_name, display_name, tax_id_normalized, tax_id_cuit,
                    tax_id_kind, status
               FROM os_customer.organization
              WHERE display_name ILIKE :q
                 OR legal_name ILIKE :q
                 OR tax_id_normalized ILIKE :q
                 OR tax_id_cuit = :exact
              ORDER BY display_name, id
              LIMIT 50'
        );
        $statement->execute([
            ':q' => $like,
            ':exact' => Cuit::digits($query),
        ]);
        $rows = $statement->fetchAll();

        return is_array($rows) ? $rows : [];
    }

    /**
     * Busca duplicados dentro del mismo tipo: un identificador extranjero de 11
     * dígitos no colisiona con un CUIT/CUIL argentino.
     *
     * @return array<string, mixed>|null
     */
    public function findOrganizationByTaxKey(
        string $key,
        ?int $excludeOrganizationId = null,
        ?string $kind = null
    ): ?array
    {
        if ($key === '') {
            return null;
        }

        if ($kind !== null && in_array($kind, ['cuit', 'cuil'], true)) {
            $condition = 'tax_id_cuit = :key AND (tax_id_kind = :kind OR tax_id_kind IS NULL)';
        } else {
            $condition = 'tax_id_normalized = :key AND tax_id_cuit IS NULL '
                . "AND COALESCE(tax_id_kind, 'unverified') IN ('foreign','unverified')";
        }
        $sql = 'SELECT id, display_name, legal_name
                  FROM os_customer.organization
                 WHERE ' . $condition;
        $parameters = [':key' => $key];
        if ($kind !== null && in_array($kind, ['cuit', 'cuil'], true)) {
            $parameters[':kind'] = $kind;
        }
        if ($excludeOrganizationId !== null) {
            $sql .= ' AND id <> :exclude';
            $parameters[':exclude'] = $excludeOrganizationId;
        }
        $sql .= ' LIMIT 1';

        $statement = $this->connection->prepare($sql);
        $statement->execute($parameters);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    public function updateOrganizationTaxId(
        int $organizationId,
        string $taxIdNormalized,
        ?string $cuit,
        string $kind,
        bool $verified
    ): bool {
        $statement = $this->connection->prepare(
            'UPDATE os_customer.organization
                SET tax_id_normalized = :normalized,
                    tax_id_cuit = :cuit,
                    tax_id_kind = :kind,
                    tax_id_cuit_verified_at = CASE WHEN :verified THEN now() ELSE NULL END,
                    updated_at = now()
              WHERE id = :id'
        );
        $statement->execute([
            ':id' => $organizationId,
            ':normalized' => $taxIdNormalized,
            ':cuit' => $cuit,
            ':kind' => $kind,
            ':verified' => $verified ? 'true' : 'false',
        ]);

        return $statement->rowCount() === 1;
    }

    /** @return array<string, mixed>|null */
    public function findLink(int $organizationId): ?array
    {
        $statement = $this->connection->prepare(
            'SELECT * FROM os_customer.invoice_ninja_client_link
              WHERE organization_id = :org
              ORDER BY id DESC
              LIMIT 1'
        );
        $statement->execute([':org' => $organizationId]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findActiveLinkByClient(string $clientId): ?array
    {
        $statement = $this->connection->prepare(
            'SELECT * FROM os_customer.invoice_ninja_client_link
              WHERE invoice_ninja_client_id = :client AND status = \'active\'
              LIMIT 1'
        );
        $statement->execute([':client' => $clientId]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findLinkById(int $linkId): ?array
    {
        $statement = $this->connection->prepare(
            'SELECT * FROM os_customer.invoice_ninja_client_link WHERE id = :id'
        );
        $statement->execute([':id' => $linkId]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function createLink(
        int $organizationId,
        string $clientId,
        string $matchedBy,
        string $confidence,
        int $adminUserId,
        ?int $reviewId = null,
        ?string $notes = null
    ): ?array {
        // La tabla base tiene UNIQUE (organization_id): una desvinculación es
        // lógica, por eso una nueva vinculación reutiliza la misma fila.
        $statement = $this->connection->prepare(
            'INSERT INTO os_customer.invoice_ninja_client_link
                (organization_id, invoice_ninja_client_id, status, matched_by,
                 match_confidence, admin_actor_user_id, reviewed_by, reviewed_at,
                 review_id, notes)
             VALUES (:org, :client, \'active\', :matched_by, :confidence, :admin,
                     NULL, NULL, :review, :notes)
             ON CONFLICT (organization_id) DO UPDATE
                SET invoice_ninja_client_id = EXCLUDED.invoice_ninja_client_id,
                    status = \'active\',
                    matched_by = EXCLUDED.matched_by,
                    match_confidence = EXCLUDED.match_confidence,
                    admin_actor_user_id = EXCLUDED.admin_actor_user_id,
                    reviewed_by = NULL,
                    reviewed_at = NULL,
                    review_id = EXCLUDED.review_id,
                    notes = EXCLUDED.notes,
                    unlinked_at = NULL,
                    unlinked_by = NULL,
                    unlink_reason = NULL
             RETURNING *'
        );
        $statement->execute([
            ':org' => $organizationId,
            ':client' => $clientId,
            ':matched_by' => $matchedBy,
            ':confidence' => $confidence,
            ':admin' => $adminUserId,
            ':review' => $reviewId,
            ':notes' => $notes ?? ($reviewId === null
                ? 'Vinculación manual auditada desde /admin.'
                : 'Coincidencia resuelta desde /admin.'),
        ]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    public function deactivateLink(int $linkId, int $adminUserId, string $reason): bool
    {
        $statement = $this->connection->prepare(
            'UPDATE os_customer.invoice_ninja_client_link
                SET status = \'inactive\',
                    unlinked_at = now(),
                    unlinked_by = :admin,
                    unlink_reason = :reason,
                    admin_actor_user_id = :admin
              WHERE id = :id AND status = \'active\''
        );
        $statement->execute([
            ':id' => $linkId,
            ':admin' => $adminUserId,
            ':reason' => $reason,
        ]);

        return $statement->rowCount() === 1;
    }

    /**
     * @param list<array{client_id: string, contact_id: ?string, reason: string, rank: int}> $candidates
     * @return array<string, mixed>|null
     */
    public function createReview(
        int $organizationId,
        ?string $candidateClientId,
        string $matchReason,
        int $adminUserId,
        array $candidates = []
    ): ?array {
        $statement = $this->connection->prepare(
            'INSERT INTO os_customer.invoice_ninja_duplicate_review
                (organization_id, candidate_client_id, match_reason, status,
                 requested_by, admin_actor_user_id)
             VALUES (:org, :client, :reason, \'pending\', NULL, :admin)
             RETURNING *'
        );
        $statement->execute([
            ':org' => $organizationId,
            ':client' => $candidateClientId,
            ':reason' => $matchReason,
            ':admin' => $adminUserId,
        ]);
        $row = $statement->fetch();
        if (!is_array($row)) {
            return null;
        }

        $reviewId = (int) ($row['id'] ?? 0);
        $candidateStatement = $this->connection->prepare(
            'INSERT INTO os_customer.invoice_ninja_review_candidate
                (review_id, candidate_client_id, candidate_contact_id, match_reason, rank)
             VALUES (:review, :client, :contact, :reason, :rank)
             ON CONFLICT (review_id, candidate_client_id) DO NOTHING'
        );
        foreach ($candidates as $candidate) {
            $candidateStatement->execute([
                ':review' => $reviewId,
                ':client' => $candidate['client_id'],
                ':contact' => $candidate['contact_id'],
                ':reason' => $candidate['reason'],
                ':rank' => $candidate['rank'],
            ]);
        }

        return $row;
    }

    /** @return array<string, mixed>|null */
    public function findReview(int $reviewId): ?array
    {
        $statement = $this->connection->prepare(
            'SELECT * FROM os_customer.invoice_ninja_duplicate_review WHERE id = :id'
        );
        $statement->execute([':id' => $reviewId]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /** @return list<array<string, mixed>> */
    public function pendingReviews(): array
    {
        $statement = $this->connection->prepare(
            'SELECT r.*, o.display_name, o.legal_name
               FROM os_customer.invoice_ninja_duplicate_review r
               JOIN os_customer.organization o ON o.id = r.organization_id
              WHERE r.status = \'pending\'
              ORDER BY r.id DESC
              LIMIT 100'
        );
        $statement->execute();
        $rows = $statement->fetchAll();

        return is_array($rows) ? $rows : [];
    }

    /** @return list<array<string, mixed>> */
    public function reviewCandidates(int $reviewId): array
    {
        $statement = $this->connection->prepare(
            'SELECT candidate_client_id, candidate_contact_id, match_reason, rank
               FROM os_customer.invoice_ninja_review_candidate
              WHERE review_id = :review
              ORDER BY rank, candidate_client_id'
        );
        $statement->execute([':review' => $reviewId]);
        $rows = $statement->fetchAll();

        return is_array($rows) ? $rows : [];
    }

    /** @return array<string, mixed>|null */
    public function resolveReview(
        int $reviewId,
        string $decision,
        int $adminUserId,
        ?string $note
    ): ?array {
        $statement = $this->connection->prepare(
            'UPDATE os_customer.invoice_ninja_duplicate_review
                SET status = :decision,
                    reviewed_by = NULL,
                    reviewed_at = now(),
                    admin_actor_user_id = :admin,
                    resolution_note = :note
              WHERE id = :id AND status = \'pending\'
             RETURNING *'
        );
        $statement->execute([
            ':id' => $reviewId,
            ':decision' => $decision,
            ':admin' => $adminUserId,
            ':note' => $note,
        ]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function recordEvent(
        int $organizationId,
        ?int $linkId,
        string $operation,
        ?string $fromClientId,
        ?string $toClientId,
        string $actorKind,
        int $actorId,
        string $result,
        array $context = []
    ): void {
        $statement = $this->connection->prepare(
            'INSERT INTO os_customer.invoice_ninja_link_event
                (organization_id, link_id, operation, from_client_id, to_client_id,
                 actor_user_id, actor_admin_user_id, result, context)
             VALUES (:org, :link, :operation, :from, :to, :customer_actor, :admin_actor,
                     :result, CAST(:context AS jsonb))'
        );
        $statement->execute([
            ':org' => $organizationId,
            ':link' => $linkId,
            ':operation' => $operation,
            ':from' => $fromClientId,
            ':to' => $toClientId,
            ':customer_actor' => $actorKind === 'customer' ? $actorId : null,
            ':admin_actor' => $actorKind === 'admin' ? $actorId : null,
            ':result' => $result,
            ':context' => json_encode($context, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function history(int $organizationId, int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));
        $statement = $this->connection->prepare(
            'SELECT id, operation, from_client_id, to_client_id, actor_user_id,
                    actor_admin_user_id, result, context, occurred_at
               FROM os_customer.invoice_ninja_link_event
              WHERE organization_id = :org
              ORDER BY occurred_at DESC, id DESC
              LIMIT ' . $limit
        );
        $statement->execute([':org' => $organizationId]);
        $rows = $statement->fetchAll();

        return is_array($rows) ? $rows : [];
    }

    /** @return list<array<string, mixed>> */
    public function adminAudit(int $organizationId, int $limit = 50): array
    {
        $limit = max(1, min(100, $limit));
        $statement = $this->connection->prepare(
            'SELECT id, occurred_at, action, object_type, object_id, result,
                    actor_admin_user_id, context
               FROM os_customer.audit_log
              WHERE organization_id = :org AND action LIKE \'commercial.%\'
              ORDER BY occurred_at DESC, id DESC
              LIMIT ' . $limit
        );
        $statement->execute([':org' => $organizationId]);
        $rows = $statement->fetchAll();

        return is_array($rows) ? $rows : [];
    }
}
