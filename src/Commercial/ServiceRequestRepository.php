<?php

declare(strict_types=1);

namespace OrigenSalud\Commercial;

use PDO;

/** Repositorio de solicitudes existentes. No crea un módulo paralelo. */
final class ServiceRequestRepository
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

    /**
     * @param list<int> $serviceIds
     * @return array{id: int, reference: string}
     */
    public function create(
        int $organizationId,
        int $userId,
        array $serviceIds,
        ?string $note,
        string $reference
    ): array {
        $statement = $this->connection->prepare(
            'INSERT INTO os_customer.service_request
                (organization_id, requested_by, status, note, reference)
             VALUES (:org, :user, \'submitted\', :note, :reference)
             RETURNING id'
        );
        $statement->execute([
            ':org' => $organizationId,
            ':user' => $userId,
            ':note' => $note,
            ':reference' => $reference,
        ]);
        $requestId = (int) $statement->fetchColumn();

        $item = $this->connection->prepare(
            'INSERT INTO os_customer.service_request_item (request_id, service_id)
             VALUES (:request, :service)'
        );
        foreach ($serviceIds as $serviceId) {
            $item->execute([':request' => $requestId, ':service' => $serviceId]);
        }

        $this->recordEvent(
            $requestId,
            'created',
            null,
            'submitted',
            'internal',
            null,
            'customer',
            $userId,
            null,
            'success'
        );

        return ['id' => $requestId, 'reference' => $reference];
    }

    /** @param list<int> $ids
     *  @return list<int>
     */
    public function availableServiceIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn (int $id): bool => $id > 0
        )));
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $statement = $this->connection->prepare(
            'SELECT id FROM os_customer.service
              WHERE status = \'available\' AND id IN (' . $placeholders . ')
              ORDER BY id'
        );
        $statement->execute($ids);
        $rows = $statement->fetchAll();

        return array_map('intval', array_column(is_array($rows) ? $rows : [], 'id'));
    }

    /** @return array<string, mixed>|null */
    public function findForOrganization(int $requestId, int $organizationId): ?array
    {
        $statement = $this->connection->prepare(
            'SELECT r.id, r.reference, r.status, r.note, r.information_request,
                    r.information_answer, r.resolution_note, r.created_at, r.updated_at,
                    r.information_requested_at, r.information_answered_at,
                    u.email AS requested_by_email,
                    (SELECT count(*) FROM os_customer.service_request_item i
                      WHERE i.request_id = r.id) AS service_count
               FROM os_customer.service_request r
               JOIN os_customer.app_user u ON u.id = r.requested_by
              WHERE r.id = :id AND r.organization_id = :org'
        );
        $statement->execute([':id' => $requestId, ':org' => $organizationId]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /** @return list<array<string, mixed>> */
    public function listForOrganization(int $organizationId, int $limit = 50): array
    {
        $limit = max(1, min(100, $limit));
        $statement = $this->connection->prepare(
            'SELECT id, reference, status, created_at,
                    (SELECT count(*) FROM os_customer.service_request_item i
                      WHERE i.request_id = r.id) AS service_count
               FROM os_customer.service_request r
              WHERE organization_id = :org
              ORDER BY created_at DESC, id DESC
              LIMIT ' . $limit
        );
        $statement->execute([':org' => $organizationId]);
        $rows = $statement->fetchAll();

        return is_array($rows) ? $rows : [];
    }

    /** @return array<string, mixed>|null */
    public function findById(int $requestId): ?array
    {
        $statement = $this->connection->prepare(
            'SELECT r.*, o.display_name AS organization_name,
                    u.email AS requested_by_email,
                    l.invoice_ninja_client_id
               FROM os_customer.service_request r
               JOIN os_customer.organization o ON o.id = r.organization_id
               JOIN os_customer.app_user u ON u.id = r.requested_by
               LEFT JOIN os_customer.invoice_ninja_client_link l
                      ON l.organization_id = r.organization_id AND l.status = \'active\'
              WHERE r.id = :id'
        );
        $statement->execute([':id' => $requestId]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAll(?string $status, ?int $organizationId, int $limit = 100): array
    {
        $conditions = [];
        $parameters = [];
        if ($status !== null && ServiceRequestLifecycle::isValid($status)) {
            $canonical = ServiceRequestLifecycle::normalize($status);
            $statuses = [$canonical];
            $legacy = ServiceRequestLifecycle::legacyEquivalent($canonical);
            if ($legacy !== null) {
                $statuses[] = $legacy;
            }
            $placeholders = [];
            foreach ($statuses as $index => $value) {
                $placeholder = ':status' . $index;
                $placeholders[] = $placeholder;
                $parameters[$placeholder] = $value;
            }
            $conditions[] = 'r.status IN (' . implode(',', $placeholders) . ')';
        }
        if ($organizationId !== null && $organizationId > 0) {
            $conditions[] = 'r.organization_id = :org';
            $parameters[':org'] = $organizationId;
        }
        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
        $limit = max(1, min(200, $limit));

        $statement = $this->connection->prepare(
            'SELECT r.id, r.reference, r.status, r.created_at, r.organization_id,
                    o.display_name AS organization_name,
                    (SELECT count(*) FROM os_customer.service_request_item i
                      WHERE i.request_id = r.id) AS service_count
               FROM os_customer.service_request r
               JOIN os_customer.organization o ON o.id = r.organization_id'
            . $where . '
              ORDER BY r.created_at DESC, r.id DESC
              LIMIT ' . $limit
        );
        $statement->execute($parameters);
        $rows = $statement->fetchAll();

        return is_array($rows) ? $rows : [];
    }

    /** @return list<array<string, mixed>> */
    public function items(int $requestId, ?int $organizationId = null): array
    {
        $conditions = ['i.request_id = :request'];
        $parameters = [':request' => $requestId];
        if ($organizationId !== null) {
            $conditions[] = 'r.organization_id = :org';
            $parameters[':org'] = $organizationId;
        }

        $statement = $this->connection->prepare(
            'SELECT s.id, s.code, s.name
               FROM os_customer.service_request_item i
               JOIN os_customer.service s ON s.id = i.service_id
               JOIN os_customer.service_request r ON r.id = i.request_id
              WHERE ' . implode(' AND ', $conditions) . '
              ORDER BY s.name'
        );
        $statement->execute($parameters);
        $rows = $statement->fetchAll();

        return is_array($rows) ? $rows : [];
    }

    public function updateStatus(
        int $requestId,
        string $newStatus,
        string $actorKind,
        int $actorId,
        ?string $reason,
        ?string $resolutionNote
    ): bool {
        $statement = $this->connection->prepare(
            'UPDATE os_customer.service_request
                SET status = :status,
                    reviewed_by = CASE WHEN :kind = \'customer\' THEN CAST(:actor AS bigint) ELSE NULL END,
                    reviewed_at = now(),
                    admin_actor_user_id = CASE WHEN :kind = \'admin\' THEN CAST(:actor AS bigint) ELSE NULL END,
                    resolution_note = COALESCE(:resolution, resolution_note),
                    updated_at = now()
              WHERE id = :id'
        );
        $statement->execute([
            ':id' => $requestId,
            ':status' => $newStatus,
            ':kind' => $actorKind,
            ':actor' => $actorId,
            ':resolution' => $resolutionNote,
        ]);

        return $statement->rowCount() === 1;
    }

    public function setInformationRequest(
        int $requestId,
        string $message,
        int $adminUserId
    ): bool {
        $statement = $this->connection->prepare(
            'UPDATE os_customer.service_request
                SET status = \'additional_information_required\',
                    information_request = :message,
                    information_answer = NULL,
                    information_requested_at = now(),
                    information_answered_at = NULL,
                    admin_actor_user_id = :admin,
                    updated_at = now()
              WHERE id = :id'
        );
        $statement->execute([
            ':id' => $requestId,
            ':message' => $message,
            ':admin' => $adminUserId,
        ]);

        return $statement->rowCount() === 1;
    }

    public function setInformationAnswer(int $requestId, int $customerUserId, string $answer): bool
    {
        $statement = $this->connection->prepare(
            'UPDATE os_customer.service_request
                SET status = \'under_review\',
                    information_answer = :answer,
                    information_answered_at = now(),
                    reviewed_by = :user,
                    admin_actor_user_id = NULL,
                    updated_at = now()
              WHERE id = :id'
        );
        $statement->execute([
            ':id' => $requestId,
            ':answer' => $answer,
            ':user' => $customerUserId,
        ]);

        return $statement->rowCount() === 1;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function recordEvent(
        int $requestId,
        string $operation,
        ?string $fromStatus,
        ?string $toStatus,
        string $visibility,
        ?string $reason,
        string $actorKind,
        int $actorId,
        ?string $note,
        ?string $result = null,
        array $context = []
    ): void {
        $statement = $this->connection->prepare(
            'INSERT INTO os_customer.service_request_event
                (request_id, operation, from_status, to_status, visibility, reason,
                 note, actor_user_id, actor_admin_user_id, context)
             VALUES (:request, :operation, :from, :to, :visibility, :reason,
                     :note, :customer_actor, :admin_actor, CAST(:context AS jsonb))'
        );
        $statement->execute([
            ':request' => $requestId,
            ':operation' => $operation,
            ':from' => $fromStatus,
            ':to' => $toStatus,
            ':visibility' => $visibility,
            ':reason' => $reason === null ? null : mb_substr($reason, 0, 64),
            ':note' => $note === null ? null : mb_substr($note, 0, 2000),
            ':customer_actor' => $actorKind === 'customer' ? $actorId : null,
            ':admin_actor' => $actorKind === 'admin' ? $actorId : null,
            ':context' => json_encode($context, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function events(int $requestId, ?int $organizationId = null, bool $clientVisibleOnly = false): array
    {
        $sql = 'SELECT e.operation, e.from_status, e.to_status, e.visibility, e.reason,
                       e.note, e.actor_user_id, e.actor_admin_user_id, e.occurred_at
                  FROM os_customer.service_request_event e
                  JOIN os_customer.service_request r ON r.id = e.request_id';
        $parameters = [':request' => $requestId];
        $conditions = ['e.request_id = :request'];
        if ($organizationId !== null) {
            $conditions[] = 'r.organization_id = :org';
            $parameters[':org'] = $organizationId;
        }
        if ($clientVisibleOnly) {
            $conditions[] = "e.visibility = 'client_visible'";
        }
        $statement = $this->connection->prepare(
            $sql . ' WHERE ' . implode(' AND ', $conditions) . ' ORDER BY e.occurred_at DESC, e.id DESC'
        );
        $statement->execute($parameters);
        $rows = $statement->fetchAll();

        return is_array($rows) ? $rows : [];
    }
}
