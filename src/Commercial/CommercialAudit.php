<?php

declare(strict_types=1);

namespace OrigenSalud\Commercial;

use PDO;

/** Auditoría técnica append-only de las operaciones comerciales desde /admin. */
final class CommercialAudit
{
    public function __construct(private readonly ?PDO $connection = null)
    {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function record(
        int $adminUserId,
        ?int $organizationId,
        string $action,
        ?string $objectType,
        ?string $objectId,
        string $result,
        array $context = []
    ): void {
        $result = in_array($result, ['success', 'denied', 'failure'], true) ? $result : 'failure';
        $connection = $this->connection ?? CommercialAdminDatabase::connection();
        $statement = $connection->prepare(
            'INSERT INTO os_customer.audit_log
                (actor_admin_user_id, organization_id, action, object_type, object_id,
                 result, ip_hash, ua_hash, request_id, context)
             VALUES (:admin, :org, :action, :type, :object, :result,
                     :ip, :ua, :request, CAST(:context AS jsonb))'
        );
        $statement->execute([
            ':admin' => $adminUserId,
            ':org' => $organizationId,
            ':action' => mb_substr($action, 0, 80),
            ':type' => $objectType === null ? null : mb_substr($objectType, 0, 60),
            ':object' => $objectId === null ? null : mb_substr($objectId, 0, 80),
            ':result' => $result,
            ':ip' => hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? '')),
            ':ua' => hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')),
            ':request' => mb_substr((string) ($_SERVER['HTTP_X_REQUEST_ID'] ?? ''), 0, 64),
            ':context' => json_encode($context, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
    }
}
