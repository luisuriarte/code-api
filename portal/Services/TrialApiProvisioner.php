<?php

declare(strict_types=1);

namespace OrigenSalud\Portal\Services;

use PDO;
use PDOException;

/**
 * Emisión y validación de claves API Demo (10 días, rate limitado) por email.
 */
final class TrialApiProvisioner
{
    public static function enabled(): bool
    {
        return filter_var(env('API_TRIAL_ENABLED', false), FILTER_VALIDATE_BOOL)
            && self::productKey() !== '';
    }

    public static function productKey(): string
    {
        return trim((string) env('API_TRIAL_PRODUCT_KEY', 'API-DEMO-10D'));
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    public static function matchesSelection(array $items): bool
    {
        $target = self::productKey();
        if ($target === '') {
            return false;
        }

        foreach ($items as $item) {
            $key = trim((string) ($item['key'] ?? ''));
            if ($key !== '' && strcasecmp($key, $target) === 0) {
                return true;
            }
        }

        return false;
    }

    public static function normalizeEmail(string $email): string
    {
        return function_exists('mb_strtolower')
            ? mb_strtolower(trim($email), 'UTF-8')
            : strtolower(trim($email));
    }

    public static function hashKey(string $rawKey): string
    {
        $pepper = (string) env('API_KEY_PEPPER', '');

        return hash('sha256', $rawKey . "\0" . $pepper);
    }

    public static function prefix(string $rawKey): string
    {
        return substr($rawKey, 0, 12);
    }

    public static function hasExistingTrial(PDO $pdo, string $email): bool
    {
        $normalized = self::normalizeEmail($email);
        if ($normalized === '') {
            return false;
        }

        $stmt = $pdo->prepare(
            'SELECT 1 FROM public.api_trial_clients WHERE email_normalized = :email LIMIT 1'
        );
        $stmt->execute([':email' => $normalized]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param array{
     *     email: string,
     *     organization: string,
     *     contact_name: string,
     *     country: string,
     *     reference: string
     * } $data
     * @return array{
     *     ok: bool,
     *     error: ?string,
     *     api_key?: string,
     *     started_at?: string,
     *     expires_at?: string,
     *     days?: int,
     *     rate_per_second?: int,
     *     daily_limit?: int
     * }
     */
    public static function issueTrialKey(PDO $pdo, array $data): array
    {
        $email = self::normalizeEmail((string) ($data['email'] ?? ''));
        if ($email === '') {
            return ['ok' => false, 'error' => 'invalid_email'];
        }

        $days = max(1, min(90, (int) env('API_TRIAL_DAYS', '10')));
        $ratePerSecond = max(1, (int) env('API_TRIAL_RATE_LIMIT_PER_SECOND', '1'));
        $dailyLimit = max(1, (int) env('API_TRIAL_DAILY_LIMIT', '100'));

        $rawKey = 'org_demo_' . bin2hex(random_bytes(20));
        $prefix = self::prefix($rawKey);
        $hash = self::hashKey($rawKey);

        $startedTs = time();
        $expiresTs = $startedTs + ($days * 86400);
        $startedAt = gmdate('Y-m-d H:i:sP', $startedTs);
        $expiresAt = gmdate('Y-m-d H:i:sP', $expiresTs);

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO public.api_trial_clients
                    (email_normalized, organization_name, contact_name, country,
                     service_request_reference, key_prefix, key_hash,
                     rate_limit_per_second, daily_limit, started_at, expires_at, is_active)
                 VALUES
                    (:email, :org, :contact, :country,
                     :ref, :prefix, :hash,
                     :rate, :daily, :started_at, :expires_at, TRUE)'
            );
            $stmt->execute([
                ':email' => $email,
                ':org' => mb_substr(trim((string) ($data['organization'] ?? '')), 0, 150),
                ':contact' => mb_substr(trim((string) ($data['contact_name'] ?? '')), 0, 150),
                ':country' => mb_substr(trim((string) ($data['country'] ?? '')), 0, 64),
                ':ref' => mb_substr(trim((string) ($data['reference'] ?? '')), 0, 64),
                ':prefix' => $prefix,
                ':hash' => $hash,
                ':rate' => $ratePerSecond,
                ':daily' => $dailyLimit,
                ':started_at' => $startedAt,
                ':expires_at' => $expiresAt,
            ]);
        } catch (PDOException $e) {
            // SQLSTATE 23505 = unique_violation (email_normalized o key_hash duplicado)
            if ($e->getCode() === '23505') {
                return ['ok' => false, 'error' => 'trial_already_requested'];
            }
            throw $e;
        }

        return [
            'ok' => true,
            'error' => null,
            'api_key' => $rawKey,
            'started_at' => gmdate('Y-m-d\TH:i:s\Z', $startedTs),
            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', $expiresTs),
            'days' => $days,
            'rate_per_second' => $ratePerSecond,
            'daily_limit' => $dailyLimit,
        ];
    }
}
