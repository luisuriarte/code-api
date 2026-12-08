<?php

declare(strict_types=1);

namespace OrigenSalud\Api\Http;

use PDO;

/**
 * Autenticación de clientes B2B mediante API Key.
 *
 * La clave se acepta en el header X-API-Key o como Bearer token:
 *   X-API-Key: <clave>
 *   Authorization: Bearer <clave>
 *
 * Las claves nuevas se verifican contra SHA-256(clave + NUL + pepper) en
 * `key_hash` (migración V11.001). Las antiguas se leen por compatibilidad desde
 * `api_key` en texto plano, sin exponer cuál de los dos caminos autenticó.
 *
 * También soporta una clave interna definida en la variable de entorno
 * API_INTERNAL_KEY (solo en .env del servidor, nunca versionada). Cuando la
 * clave recibida coincide byte a byte con esa variable, se devuelve un cliente
 * sintético id=0 "Internal / Diagnóstico" sin consultar la base de datos.
 * Útil para healthchecks, scripts de carga y diagnóstico en el VPS.
 */
final class ApiKeyAuthenticator
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return array{id: int, institution_name: string, rate_limit_per_second: int}
     *
     * @throws ApiException
     */
    public function authenticate(Request $request): array
    {
        $apiKey = $request->header('x-api-key') ?? $request->bearerToken();

        if ($apiKey === null || trim($apiKey) === '') {
            throw ApiException::unauthorized(
                'Falta la API Key. Enviá el header X-API-Key o Authorization: Bearer <clave>.'
            );
        }

        $apiKey = trim($apiKey);

        if (strlen($apiKey) > 128 || preg_match('/^[\x21-\x7E]+$/', $apiKey) !== 1) {
            throw ApiException::unauthorized('La API Key tiene un formato inválido.');
        }

        // Clave interna desde .env (API_INTERNAL_KEY). Se verifica antes de la BD.
        // Solo en entornos donde la variable está definida y no vacía.
        $internalKey = trim((string) env('API_INTERNAL_KEY', ''));
        if ($internalKey !== '' && hash_equals($internalKey, $apiKey)) {
            return [
                'id'                    => 0,
                'institution_name'      => 'Internal / Diagnóstico',
                'rate_limit_per_second' => 100,
            ];
        }

        // Clave demo / trial de 10 días desde .env (API_TRIAL_ENABLED + API_TRIAL_KEY).
        $trialEnabled = filter_var(env('API_TRIAL_ENABLED', false), FILTER_VALIDATE_BOOL);
        $trialKey = trim((string) env('API_TRIAL_KEY', ''));
        if ($trialEnabled && $trialKey !== '' && hash_equals($trialKey, $apiKey)) {
            $expiresTs = self::resolveTrialExpiration();
            if ($expiresTs === null || time() > $expiresTs) {
                throw ApiException::forbidden('trial_expired', 'La clave de prueba ha expirado.');
            }

            return [
                'id'                    => -1,
                'institution_name'      => 'Demo / Trial',
                'rate_limit_per_second' => max(1, (int) env('API_TRIAL_RATE_LIMIT_PER_SECOND', '1')),
                'is_trial'              => true,
                'trial_expires_at'      => gmdate('Y-m-d\TH:i:s\Z', $expiresTs),
            ];
        }

        $client = false;

        // Lectura primaria: clave hasheada. Solo si hay pepper y la migración
        // V11.001 ya está aplicada; en producción sin migrar se omite.
        if (ApiKeyHash::enabled() && ApiKeyHash::columnsAvailable($this->db)) {
            $statement = $this->db->prepare(
                'SELECT id, institution_name, rate_limit_per_second
                   FROM api_clients
                  WHERE key_prefix = :prefix
                    AND key_hash = :hash
                    AND is_active = TRUE
                  LIMIT 1'
            );
            $statement->execute([
                ':prefix' => ApiKeyHash::prefix($apiKey),
                ':hash' => ApiKeyHash::of($apiKey),
            ]);
            $client = $statement->fetch();
        }

        // Lectura de compatibilidad: claves legacy en texto plano.
        if ($client === false) {
            $statement = $this->db->prepare(
                'SELECT id, institution_name, rate_limit_per_second
                   FROM api_clients
                  WHERE api_key = :api_key
                    AND is_active = TRUE
                  LIMIT 1'
            );
            $statement->execute([':api_key' => $apiKey]);
            $client = $statement->fetch();
        }

        // Lectura de claves Demo / Trial (10 días por email) en public.api_trial_clients.
        if ($client === false && str_starts_with($apiKey, 'org_demo_')) {
            try {
                $pepper = (string) env('API_KEY_PEPPER', '');
                $trialStmt = $this->db->prepare(
                    'SELECT id, organization_name, rate_limit_per_second, daily_limit, expires_at
                       FROM public.api_trial_clients
                      WHERE key_prefix = :prefix
                        AND key_hash = :hash
                        AND is_active = TRUE
                      LIMIT 1'
                );
                $trialStmt->execute([
                    ':prefix' => substr($apiKey, 0, 12),
                    ':hash' => hash('sha256', $apiKey . "\0" . $pepper),
                ]);
                $trialRow = $trialStmt->fetch();
                if ($trialRow !== false) {
                    $expiresTs = strtotime((string) ($trialRow['expires_at'] ?? ''));
                    if ($expiresTs === false || time() > $expiresTs) {
                        throw ApiException::forbidden('trial_expired', 'La clave de prueba de 10 días ha expirado.');
                    }

                    return [
                        'id' => -100000 - (int) $trialRow['id'],
                        'institution_name' => 'Demo: ' . (string) $trialRow['organization_name'],
                        'rate_limit_per_second' => max(1, (int) $trialRow['rate_limit_per_second']),
                        'daily_limit' => max(1, (int) $trialRow['daily_limit']),
                        'is_trial' => true,
                        'trial_expires_at' => gmdate('Y-m-d\TH:i:s\Z', $expiresTs),
                    ];
                }
            } catch (\PDOException) {
                // La tabla api_trial_clients puede no existir en entornos aún no migrados.
            }
        }

        if ($client === false) {
            // Mismo mensaje para clave inexistente o inactiva: no se filtra
            // información sobre clientes registrados.
            throw ApiException::unauthorized('La API Key es inválida o está inactiva.');
        }

        return [
            'id' => (int) $client['id'],
            'institution_name' => (string) $client['institution_name'],
            'rate_limit_per_second' => (int) $client['rate_limit_per_second'],
        ];
    }

    private static function resolveTrialExpiration(): ?int
    {
        $expiresRaw = trim((string) env('API_TRIAL_EXPIRES_AT', ''));
        if ($expiresRaw !== '') {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiresRaw) === 1) {
                $expiresRaw .= ' 23:59:59 UTC';
            }
            $ts = strtotime($expiresRaw);

            return $ts !== false ? $ts : null;
        }

        $startedRaw = trim((string) env('API_TRIAL_STARTED_AT', ''));
        if ($startedRaw !== '') {
            $days = max(1, min(90, (int) env('API_TRIAL_DAYS', '10')));
            $baseTs = strtotime($startedRaw . (preg_match('/^\d{4}-\d{2}-\d{2}$/', $startedRaw) === 1 ? ' 23:59:59 UTC' : ''));
            if ($baseTs === false) {
                return null;
            }

            return $baseTs + ($days * 86400);
        }

        return null;
    }
}
