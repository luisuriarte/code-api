<?php

declare(strict_types=1);

namespace OrigenSalud\Portal\Services;

use OrigenSalud\Portal\Config;

/**
 * Gateway servidor-a-servidor Origen Salud -> módulo FreeScout OrigenSaludWhatsApp.
 *
 * Contrato de autenticación (compartido con el módulo):
 *   X-Origen-Timestamp: unix seconds
 *   X-Origen-Nonce:     32+ caracteres aleatorios
 *   X-Origen-Audience:  origen-whatsapp-v1
 *   X-Origen-Signature: HMAC-SHA256 hex de
 *                       timestamp + "\n" + nonce + "\n" + audience + "\n" + rawBody
 *
 * El cuerpo se firma en sus bytes exactos. Además viaja `X-Origen-Event-Id`
 * como metadata; la fuente de verdad es `event_id` dentro del cuerpo firmado.
 *
 * Esta clase no persiste nada, no registra cuerpos ni secretos y no sigue
 * redirecciones. Los webhooks reales de OpenWA se implementan en fases
 * posteriores.
 */
final class FreeScoutWhatsAppGateway
{
    public const AUDIENCE = 'origen-whatsapp-v1';

    /** @var callable|null */
    private $httpTransport;

    /** @var array<string, mixed>|null */
    private $config;

    public function __construct(?callable $httpTransport = null, ?array $configOverride = null)
    {
        $this->httpTransport = $httpTransport;
        $this->config = $configOverride;
    }

    /** Firma canónica del contrato Origen <-> FreeScout WhatsApp. */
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

    public function configured(): bool
    {
        $config = $this->config();

        $secret = (string) ($config['shared_secret'] ?? '');

        return !empty($config['enabled'])
            && preg_match('#^https://#i', (string) ($config['base_url'] ?? '')) === 1
            && strlen($secret) >= 32
            && $this->isValidPath((string) ($config['webhook_path'] ?? ''));
    }

    /**
     * @return array{ok: bool, status: int, error: ?string, data: ?array<string, mixed>}
     */
    public function healthCheck(): array
    {
        $config = $this->config();

        return $this->sendAuthenticatedRequest('GET', (string) ($config['health_path'] ?? ''));
    }

    /**
     * Envía un mensaje entrante normalizado al módulo FreeScout.
     *
     * @param array<string, mixed> $payload
     * @return array{ok: bool, status: int, error: ?string, data: ?array<string, mixed>}
     */
    public function sendInboundMessage(array $payload): array
    {
        $required = ['event_id', 'provider', 'direction', 'message_id', 'chat_id', 'phone', 'message_type', 'text', 'timestamp'];
        foreach ($required as $key) {
            if (!array_key_exists($key, $payload)) {
                return $this->failure('invalid_payload', 0);
            }
        }

        if (($payload['provider'] ?? '') !== 'openwa' || ($payload['direction'] ?? '') !== 'inbound') {
            return $this->failure('invalid_payload', 0);
        }

        if (!in_array($payload['message_type'] ?? '', ['text'], true)) {
            return $this->failure('unsupported_message_type', 0);
        }

        $config = $this->config();

        return $this->sendAuthenticatedRequest('POST', (string) $config['webhook_path'], $payload);
    }

    /**
     * Actualiza el estado de un mensaje (ack/sent/delivered/read/failed).
     *
     * @param array<string, mixed> $payload
     * @return array{ok: bool, status: int, error: ?string, data: ?array<string, mixed>}
     */
    public function updateMessageStatus(array $payload): array
    {
        foreach (['event_id', 'message_id', 'state'] as $key) {
            if (!array_key_exists($key, $payload)) {
                return $this->failure('invalid_payload', 0);
            }
        }

        if (!in_array($payload['state'] ?? '', ['accepted', 'sent', 'delivered', 'read', 'failed'], true)) {
            return $this->failure('invalid_state', 0);
        }

        $config = $this->config();

        return $this->sendAuthenticatedRequest('POST', (string) $config['status_path'], $payload);
    }

    /**
     * Ejecuta una petición autenticada al módulo FreeScout.
     *
     * @param array<string, mixed>|string|null $payload
     * @return array{ok: bool, status: int, error: ?string, data: ?array<string, mixed>}
     */
    public function sendAuthenticatedRequest(string $method, string $path, $payload = null): array
    {
        $method = strtoupper($method);

        if (!in_array($method, ['GET', 'POST'], true)) {
            return $this->failure('invalid_method', 0);
        }

        if (!$this->isValidPath($path)) {
            return $this->failure('invalid_path', 0);
        }

        $config = $this->config();

        if (!$this->configured()) {
            return $this->failure('freescout_whatsapp_not_configured', 0);
        }

        if ($payload === null) {
            $rawBody = '';
        } elseif (is_string($payload)) {
            $rawBody = $payload;
        } else {
            $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($encoded)) {
                return $this->failure('payload_encoding_failed', 0);
            }
            $rawBody = $encoded;
        }

        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(16));
        $audience = (string) ($config['audience'] ?? self::AUDIENCE);
        $secret = (string) $config['shared_secret'];
        $signature = self::signPayload($timestamp, $nonce, $audience, $rawBody, $secret);

        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
            'User-Agent: OrigenSalud-WhatsApp/0.1',
            'X-Origen-Timestamp: ' . $timestamp,
            'X-Origen-Nonce: ' . $nonce,
            'X-Origen-Audience: ' . $audience,
            'X-Origen-Signature: ' . $signature,
        ];

        if (is_array($payload) && isset($payload['event_id']) && is_string($payload['event_id'])) {
            $headers[] = 'X-Origen-Event-Id: ' . $payload['event_id'];
        }

        $url = rtrim((string) $config['base_url'], '/') . $path;
        $body = $method === 'GET' ? null : $rawBody;

        $transport = $this->transport();
        $response = $transport($method, $url, $headers, $body, (int) $config['timeout'], true);

        if (($response['error'] ?? null) !== null) {
            return $this->failure('freescout_whatsapp_unreachable', (int) ($response['status'] ?? 0));
        }

        $status = (int) ($response['status'] ?? 0);
        $data = $this->decodeJson((string) ($response['body'] ?? ''));

        if ($status === 401 || $status === 403) {
            return $this->failure('freescout_whatsapp_auth_failed', $status, $data);
        }

        if ($status === 404) {
            return $this->failure('freescout_whatsapp_endpoint_not_found', $status, $data);
        }

        if ($status === 409) {
            return $this->failure('freescout_whatsapp_replay_detected', $status, $data);
        }

        if ($status === 413) {
            return $this->failure('freescout_whatsapp_payload_too_large', $status, $data);
        }

        if ($status === 422) {
            return $this->failure('freescout_whatsapp_invalid_payload', $status, $data);
        }

        if ($status === 429) {
            return $this->failure('freescout_whatsapp_rate_limited', $status, $data);
        }

        if (($response['ok'] ?? false) !== true) {
            return $this->failure('freescout_whatsapp_remote_error', $status, $data);
        }

        if ($data === null && trim((string) ($response['body'] ?? '')) !== '') {
            return $this->failure('freescout_whatsapp_invalid_response', $status);
        }

        return [
            'ok' => true,
            'status' => $status,
            'error' => null,
            'data' => $data,
        ];
    }

    /** @return array<string, mixed> */
    private function config(): array
    {
        return $this->config ?? Config::freeScoutWhatsApp();
    }

    private function isValidPath(string $path): bool
    {
        if ($path === '' || !str_starts_with($path, '/')) {
            return false;
        }

        if (str_contains($path, '://') || str_contains($path, '..')) {
            return false;
        }

        return preg_match('#^/[A-Za-z0-9._~/-]*$#', $path) === 1;
    }

    /**
     * @return callable(string, string, array, ?string, int, bool): array<string, mixed>
     */
    private function transport(): callable
    {
        if ($this->httpTransport !== null) {
            return $this->httpTransport;
        }

        return static function (
            string $method,
            string $url,
            array $headers,
            ?string $body,
            int $timeout,
            bool $verifyTls
        ): array {
            return HttpClient::request($method, $url, $headers, $body, $timeout, $verifyTls);
        };
    }

    /** @return array<string, mixed>|null */
    private function decodeJson(string $body): ?array
    {
        if ($body === '') {
            return null;
        }

        $data = json_decode($body, true);

        return is_array($data) ? $data : null;
    }

    /**
     * @param array<string, mixed>|null $data
     * @return array{ok: bool, status: int, error: ?string, data: ?array<string, mixed>}
     */
    private function failure(string $error, int $status, ?array $data = null): array
    {
        return [
            'ok' => false,
            'status' => $status,
            'error' => $error,
            'data' => $data,
        ];
    }
}
