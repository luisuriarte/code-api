<?php

declare(strict_types=1);

namespace OrigenSalud\CustomerPortal\Repositories;

use OrigenSalud\CustomerPortal\Services\CustomerDatabase;
use PDO;

/** Persistencia atómica de tickets SSO y nonces anti-replay en os_customer. */
final class SsoTicketRepository
{
    public static function createTicket(
        string $tokenHash,
        int $userId,
        int $organizationId,
        string $audience,
        int $ttlSeconds,
        ?PDO $pdo = null
    ): int {
        $db = $pdo ?? CustomerDatabase::connection();
        $ttl = max(15, min(60, $ttlSeconds));
        $expiresAt = gmdate('Y-m-d H:i:s', time() + $ttl) . '+00';

        $stmt = $db->prepare(
            'INSERT INTO os_customer.sso_ticket
                (token_hash, user_id, organization_id, audience, expires_at)
             VALUES
                (:token_hash, :user_id, :org_id, :audience, :expires_at)
             RETURNING id'
        );
        $stmt->execute([
            ':token_hash' => $tokenHash,
            ':user_id' => $userId,
            ':org_id' => $organizationId,
            ':audience' => $audience,
            ':expires_at' => $expiresAt,
        ]);

        return (int) $stmt->fetchColumn();
    }

    /** Registra un nonce de un solo uso. Devuelve false si ya fue utilizado. */
    public static function registerNonce(
        string $nonceHash,
        string $audience,
        int $ttlSeconds = 120,
        ?PDO $pdo = null
    ): bool {
        $db = $pdo ?? CustomerDatabase::connection();
        $expiresAt = gmdate('Y-m-d H:i:s', time() + max(30, $ttlSeconds)) . '+00';

        $stmt = $db->prepare(
            'INSERT INTO os_customer.sso_nonce (nonce_hash, audience, expires_at)
             VALUES (:nonce_hash, :audience, :expires_at)
             ON CONFLICT (nonce_hash) DO NOTHING
             RETURNING nonce_hash'
        );
        $stmt->execute([
            ':nonce_hash' => $nonceHash,
            ':audience' => $audience,
            ':expires_at' => $expiresAt,
        ]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Consume un ticket de forma atómica si no expiró y no fue usado.
     *
     * @return array<string, mixed>|null
     */
    public static function consumeTicketAtomically(
        string $tokenHash,
        string $audience,
        ?string $consumedIpHash,
        ?PDO $pdo = null
    ): ?array {
        $db = $pdo ?? CustomerDatabase::connection();

        $stmt = $db->prepare(
            'UPDATE os_customer.sso_ticket
                SET consumed_at = now(),
                    consumed_ip_hash = :ip_hash
              WHERE token_hash = :token_hash
                AND audience = :audience
                AND consumed_at IS NULL
                AND expires_at > now()
              RETURNING id, user_id, organization_id, audience, expires_at, consumed_at'
        );
        $stmt->execute([
            ':ip_hash' => $consumedIpHash,
            ':token_hash' => $tokenHash,
            ':audience' => $audience,
        ]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * Inspecciona el estado de un ticket existente (sin consumirlo) para auditoría de rechazo.
     *
     * @return array<string, mixed>|null
     */
    public static function findByHash(string $tokenHash, ?PDO $pdo = null): ?array
    {
        $db = $pdo ?? CustomerDatabase::connection();
        $stmt = $db->prepare(
            'SELECT id, user_id, organization_id, audience, expires_at, consumed_at
               FROM os_customer.sso_ticket
              WHERE token_hash = :token_hash
              LIMIT 1'
        );
        $stmt->execute([':token_hash' => $tokenHash]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * Carga usuario, organización, membresía activa y permisos verificados.
     *
     * @return array<string, mixed>|null
     */
    public static function findVerifiedIdentity(
        int $userId,
        int $organizationId,
        ?PDO $pdo = null
    ): ?array {
        $db = $pdo ?? CustomerDatabase::connection();

        $stmt = $db->prepare(
            'SELECT u.id AS user_id,
                    u.email,
                    u.full_name,
                    u.status AS user_status,
                    u.email_verified_at,
                    o.id AS organization_id,
                    o.code AS organization_code,
                    o.legal_name AS organization_legal_name,
                    o.display_name AS organization_display_name,
                    o.status AS organization_status,
                    m.role_code,
                    m.status AS membership_status
               FROM os_customer.app_user u
               JOIN os_customer.membership m
                 ON m.user_id = u.id
                AND m.organization_id = :org_id
               JOIN os_customer.organization o
                 ON o.id = m.organization_id
              WHERE u.id = :user_id
                AND u.status = \'active\'
                AND u.email_verified_at IS NOT NULL
                AND o.status = \'active\'
                AND m.status = \'active\'
                AND m.valid_from <= now()
                AND (m.valid_to IS NULL OR m.valid_to > now())
              LIMIT 1'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':org_id' => $organizationId,
        ]);
        $identity = $stmt->fetch();
        if (!is_array($identity)) {
            return null;
        }

        $permStmt = $db->prepare(
            'SELECT p.code
               FROM os_customer.role r
               JOIN os_customer.role_permission rp ON rp.role_id = r.id
               JOIN os_customer.permission p ON p.id = rp.permission_id
              WHERE r.code = :role_code
              ORDER BY p.code'
        );
        $permStmt->execute([':role_code' => (string) $identity['role_code']]);
        $permissions = [];
        foreach ($permStmt->fetchAll() as $permRow) {
            if (is_array($permRow) && isset($permRow['code'])) {
                $permissions[] = (string) $permRow['code'];
            }
        }
        $identity['permissions'] = $permissions;

        return $identity;
    }
}
