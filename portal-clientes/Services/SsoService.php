<?php

declare(strict_types=1);

namespace OrigenSalud\CustomerPortal\Services;

use OrigenSalud\CustomerPortal\Config;
use OrigenSalud\CustomerPortal\Repositories\AuditRepository;
use OrigenSalud\CustomerPortal\Repositories\AuthThrottleRepository;
use OrigenSalud\CustomerPortal\Repositories\SsoTicketRepository;

/**
 * Servicio emisor y validador S2S de tickets SSO de un solo uso hacia FreeScout.
 *
 * Nunca devuelve secretos ni hashes al navegador. La firma S2S usa
 * HMAC-SHA256 sobre timestamp + "\n" + nonce + "\n" + audience + "\n" + rawBody.
 */
final class SsoService
{
    public const REQUIRED_PERMISSION = 'support.create';
    public const MAX_CLOCK_SKEW_SECONDS = 30;

    /**
     * Emite un ticket aleatorio de un solo uso (TTL <= 60s) para el usuario
     * y la organización activa autenticados.
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed> $organization
     * @return array{ok: bool, ticket?: string, target_url?: string, error?: string}
     */
    public static function issueTicket(array $user, array $organization): array
    {
        $cfg = Config::freeScoutSso();
        if (!$cfg['enabled']) {
            return ['ok' => false, 'error' => 'sso_disabled'];
        }

        $userId = (int) ($user['user_id'] ?? 0);
        $orgId = (int) ($organization['id'] ?? 0);
        if ($userId <= 0 || $orgId <= 0) {
            return ['ok' => false, 'error' => 'invalid_context'];
        }

        $userStatus = (string) ($user['user_status'] ?? $user['status'] ?? '');
        if ($userStatus !== 'active' || ($organization['status'] ?? '') !== 'active') {
            AuditRepository::record($userId, $orgId, 'support.sso_issue_denied', 'sso_ticket', null, 'denied');
            return ['ok' => false, 'error' => 'inactive_identity'];
        }

        if (!AccessControl::can(self::REQUIRED_PERMISSION, $orgId, $user)) {
            AuditRepository::record($userId, $orgId, 'support.sso_issue_denied', 'sso_ticket', null, 'denied');
            return ['ok' => false, 'error' => 'forbidden'];
        }

        $authCfg = Config::auth();
        $subject = Token::fingerprint($orgId . ':' . $userId, $authCfg['token_pepper']);
        $throttle = AuthThrottleRepository::hit('support_sso', $subject, 60, 15, 5);
        if (!empty($throttle['blocked'])) {
            AuditRepository::record($userId, $orgId, 'support.sso_throttled', 'sso_ticket', null, 'denied');
            return ['ok' => false, 'error' => 'rate_limited'];
        }

        $rawTicket = bin2hex(random_bytes(32));
        $tokenHash = Token::hash($rawTicket);
        $ticketId = SsoTicketRepository::createTicket(
            $tokenHash,
            $userId,
            $orgId,
            $cfg['audience'],
            $cfg['ticket_ttl']
        );

        AuditRepository::record(
            $userId,
            $orgId,
            'support.sso_issued',
            'sso_ticket',
            (string) $ticketId,
            'success',
            ['audience' => $cfg['audience'], 'ttl' => $cfg['ticket_ttl']]
        );

        return [
            'ok' => true,
            'ticket' => $rawTicket,
            'target_url' => rtrim($cfg['base_url'], '/') . '/origen-sso/callback',
        ];
    }

    /**
     * Calcula la firma HMAC-SHA256 canónica para comunicación servidor-a-servidor.
     */
    public static function signPayload(
        string $timestamp,
        string $nonce,
        string $audience,
        string $rawBody,
        string $sharedSecret
    ): string {
        $canonical = $timestamp . "\n" . $nonce . "\n" . $audience . "\n" . $rawBody;

        return hash_hmac('sha256', $canonical, $sharedSecret);
    }

    /**
     * Valida la petición S2S firmada y consume atómicamente el ticket SSO.
     *
     * @param array<string, string> $headers Cabeceras en minúsculas
     * @return array{ok: bool, status: int, data?: array<string, mixed>, error?: string}
     */
    public static function consumeSignedRequest(
        array $headers,
        string $rawBody,
        ?string $remoteIp = null,
        ?array $configOverride = null,
        ?callable $nonceRegistrar = null,
        ?callable $ticketConsumer = null,
        ?callable $identityResolver = null,
        ?callable $auditLogger = null
    ): array {
        $cfg = $configOverride ?? Config::freeScoutSso();
        if (empty($cfg['enabled']) || trim((string) ($cfg['shared_secret'] ?? '')) === '') {
            return ['ok' => false, 'status' => 503, 'error' => 'sso_unavailable'];
        }

        $audit = $auditLogger ?? static function (?int $u, ?int $o, string $action, string $res, array $ctx = []): void {
            AuditRepository::record($u, $o, $action, 'sso_ticket', null, $res, $ctx);
        };

        $timestamp = trim((string) ($headers['x-origen-timestamp'] ?? ''));
        $nonce = trim((string) ($headers['x-origen-nonce'] ?? ''));
        $audience = trim((string) ($headers['x-origen-audience'] ?? ''));
        $signature = strtolower(trim((string) ($headers['x-origen-signature'] ?? '')));

        if ($timestamp === '' || !ctype_digit($timestamp) || strlen($nonce) < 16 || strlen($nonce) > 128) {
            return ['ok' => false, 'status' => 401, 'error' => 'invalid_auth_headers'];
        }

        $now = time();
        $tsInt = (int) $timestamp;
        if (abs($now - $tsInt) > self::MAX_CLOCK_SKEW_SECONDS) {
            return ['ok' => false, 'status' => 401, 'error' => 'timestamp_expired'];
        }

        if ($audience === '' || !hash_equals((string) $cfg['audience'], $audience)) {
            return ['ok' => false, 'status' => 403, 'error' => 'invalid_audience'];
        }

        if (preg_match('/^[a-f0-9]{64}$/', $signature) !== 1) {
            return ['ok' => false, 'status' => 401, 'error' => 'invalid_signature'];
        }

        $expectedSig = self::signPayload($timestamp, $nonce, $audience, $rawBody, (string) $cfg['shared_secret']);
        if (!hash_equals($expectedSig, $signature)) {
            $audit(null, null, 'support.sso_consume_denied', 'denied', ['reason' => 'bad_signature']);
            return ['ok' => false, 'status' => 401, 'error' => 'invalid_signature'];
        }

        $nonceHash = Token::hash($nonce);
        $registerNonce = $nonceRegistrar ?? static fn (string $nh, string $aud): bool => SsoTicketRepository::registerNonce($nh, $aud, 120);
        if (!$registerNonce($nonceHash, $audience)) {
            $audit(null, null, 'support.sso_consume_denied', 'denied', ['reason' => 'nonce_replayed']);
            return ['ok' => false, 'status' => 401, 'error' => 'replay_detected'];
        }

        try {
            $payload = json_decode($rawBody, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return ['ok' => false, 'status' => 400, 'error' => 'invalid_json'];
        }

        $rawTicket = is_array($payload) && isset($payload['ticket']) && is_string($payload['ticket'])
            ? trim($payload['ticket'])
            : '';

        if (preg_match('/^[a-f0-9]{64}$/', $rawTicket) !== 1) {
            return ['ok' => false, 'status' => 400, 'error' => 'invalid_ticket_format'];
        }

        $tokenHash = Token::hash($rawTicket);
        $ipHash = ($remoteIp !== null && $remoteIp !== '') ? Token::hash($remoteIp) : null;

        $consumeTicket = $ticketConsumer ?? static fn (string $th, string $aud, ?string $ip): ?array => SsoTicketRepository::consumeTicketAtomically($th, $aud, $ip);
        $consumed = $consumeTicket($tokenHash, $audience, $ipHash);
        if ($consumed === null) {
            $audit(null, null, 'support.sso_consume_denied', 'denied', ['reason' => 'ticket_invalid_or_consumed']);
            return ['ok' => false, 'status' => 401, 'error' => 'ticket_invalid_or_expired'];
        }

        $userId = (int) $consumed['user_id'];
        $orgId = (int) $consumed['organization_id'];

        $resolveIdentity = $identityResolver ?? static fn (int $uid, int $oid): ?array => SsoTicketRepository::findVerifiedIdentity($uid, $oid);
        $identity = $resolveIdentity($userId, $orgId);
        if ($identity === null) {
            $audit($userId, $orgId, 'support.sso_consume_denied', 'denied', ['reason' => 'identity_inactive']);
            return ['ok' => false, 'status' => 403, 'error' => 'identity_inactive'];
        }

        $permissions = is_array($identity['permissions'] ?? null) ? $identity['permissions'] : [];
        if (!in_array(self::REQUIRED_PERMISSION, $permissions, true)) {
            $audit($userId, $orgId, 'support.sso_consume_denied', 'denied', ['reason' => 'missing_permission']);
            return ['ok' => false, 'status' => 403, 'error' => 'forbidden'];
        }

        $audit($userId, $orgId, 'support.sso_consumed', 'success', ['audience' => $audience]);

        return [
            'ok' => true,
            'status' => 200,
            'data' => [
                'iss' => Config::baseUrl(),
                'aud' => $audience,
                'iat' => $now,
                'user' => [
                    'id' => (int) $identity['user_id'],
                    'email' => (string) $identity['email'],
                    'full_name' => (string) $identity['full_name'],
                    'status' => (string) $identity['user_status'],
                    'email_verified' => $identity['email_verified_at'] !== null,
                ],
                'organization' => [
                    'id' => (int) $identity['organization_id'],
                    'code' => (string) $identity['organization_code'],
                    'legal_name' => (string) $identity['organization_legal_name'],
                    'display_name' => (string) ($identity['organization_display_name'] ?? $identity['organization_legal_name']),
                    'status' => (string) $identity['organization_status'],
                ],
                'membership' => [
                    'role_code' => (string) $identity['role_code'],
                    'status' => (string) $identity['membership_status'],
                    'permissions' => $permissions,
                ],
            ],
        ];
    }
}
