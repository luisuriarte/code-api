<?php

namespace Modules\OrigenSaludSso\Services;

use Illuminate\Support\Facades\Log;

/**
 * Cliente servidor-a-servidor para validar y consumir tickets SSO contra Origen Salud.
 */
class OrigenSsoClient
{
    /** @var callable|null */
    private $httpTransport;

    public function __construct(?callable $httpTransport = null)
    {
        $this->httpTransport = $httpTransport;
    }

    /**
     * @return array{ok: bool, data?: array<string, mixed>, error?: string}
     */
    public function consumeTicket(string $rawTicket, ?array $configOverride = null): array
    {
        $cfg = $configOverride ?? (array) config('origensaludsso', []);

        if (empty($cfg['enabled'])) {
            return ['ok' => false, 'error' => 'sso_disabled'];
        }

        $verifyUrl = trim((string) ($cfg['verify_url'] ?? ''));
        $audience = trim((string) ($cfg['audience'] ?? ''));
        $issuer = rtrim(trim((string) ($cfg['issuer'] ?? '')), '/');
        $secret = trim((string) ($cfg['shared_secret'] ?? ''));
        $timeout = max(2, min(15, (int) ($cfg['timeout'] ?? 5)));

        if ($verifyUrl === '' || strpos($verifyUrl, 'https://') !== 0
            || $audience === '' || $issuer === '' || strpos($issuer, 'https://') !== 0
            || strlen($secret) < 32
        ) {
            return ['ok' => false, 'error' => 'invalid_configuration'];
        }

        if (preg_match('/^[a-f0-9]{64}$/', $rawTicket) !== 1) {
            return ['ok' => false, 'error' => 'invalid_ticket_format'];
        }

        $rawBody = json_encode(['ticket' => $rawTicket], JSON_UNESCAPED_SLASHES);
        if (!is_string($rawBody)) {
            return ['ok' => false, 'error' => 'encode_error'];
        }

        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(16));
        $canonical = $timestamp . "\n" . $nonce . "\n" . $audience . "\n" . $rawBody;
        $signature = hash_hmac('sha256', $canonical, $secret);

        $headers = [
            'Accept: application/json',
            'Content-Type: application/json',
            'X-Origen-Timestamp: ' . $timestamp,
            'X-Origen-Nonce: ' . $nonce,
            'X-Origen-Audience: ' . $audience,
            'X-Origen-Signature: ' . $signature,
        ];

        $response = $this->httpTransport !== null
            ? call_user_func($this->httpTransport, $verifyUrl, $headers, $rawBody, $timeout)
            : $this->curlPost($verifyUrl, $headers, $rawBody, $timeout);

        if (!is_array($response) || empty($response['ok'])) {
            Log::warning('OrigenSaludSso: error de comunicación o rechazo en consumo SSO', [
                'status' => $response['status'] ?? 0,
                'error' => $response['error'] ?? 'communication_failed',
            ]);
            return ['ok' => false, 'error' => $response['error'] ?? 'communication_failed'];
        }

        $decoded = json_decode((string) ($response['body'] ?? ''), true);
        if (!is_array($decoded) || empty($decoded['ok']) || !is_array($decoded['data'] ?? null)) {
            return ['ok' => false, 'error' => $decoded['error'] ?? 'invalid_response'];
        }

        $data = $decoded['data'];
        if (!hash_equals($audience, (string) ($data['aud'] ?? ''))) {
            return ['ok' => false, 'error' => 'audience_mismatch'];
        }

        if (!hash_equals($issuer, rtrim((string) ($data['iss'] ?? ''), '/'))) {
            return ['ok' => false, 'error' => 'issuer_mismatch'];
        }

        return ['ok' => true, 'data' => $data];
    }

    /**
     * @param array<int, string> $headers
     * @return array{ok: bool, status: int, body: string, error?: string}
     */
    private function curlPost(string $url, array $headers, string $body, int $timeout): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'curl_init_failed'];
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(3, $timeout),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        // curl_close() está obsoleto desde PHP 8.5 y no tiene efecto desde 8.0;
        // el handle se libera al salir de scope.

        if ($raw === false) {
            return ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'transport_error:' . $curlErr];
        }

        if ($status < 200 || $status >= 300) {
            $decoded = json_decode((string) $raw, true);
            $err = is_array($decoded) && is_string($decoded['error'] ?? null) ? $decoded['error'] : 'http_' . $status;
            return ['ok' => false, 'status' => $status, 'body' => (string) $raw, 'error' => $err];
        }

        return ['ok' => true, 'status' => $status, 'body' => (string) $raw];
    }
}
