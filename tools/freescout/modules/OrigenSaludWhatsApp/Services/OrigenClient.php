<?php

namespace Modules\OrigenSaludWhatsApp\Services;

use Modules\OrigenSaludWhatsApp\Support\CurlTransport;
use Modules\OrigenSaludWhatsApp\Support\EventId;
use Modules\OrigenSaludWhatsApp\Support\Signature;

/**
 * Cliente FreeScout -> Origen Salud.
 *
 * En Fase 2 se usa para:
 *  - verificar alcanzabilidad del health público de Origen Salud;
 *  - preparar y firmar eventos salientes (sin enviarlos).
 *
 * El envío real de eventos salientes y de mensajes a OpenWA corresponde a la
 * Fase 4. Este cliente nunca conoce credenciales de OpenWA.
 */
class OrigenClient
{
    /** @var array<string, mixed>|null */
    private $config;

    /** @var callable|null */
    private $httpTransport;

    public function __construct(?array $configOverride = null, ?callable $httpTransport = null)
    {
        $this->config = $configOverride;
        $this->httpTransport = $httpTransport;
    }

    public static function signPayload(
        string $timestamp,
        string $nonce,
        string $audience,
        string $rawBody,
        string $sharedSecret
    ): string {
        return Signature::sign($timestamp, $nonce, $audience, $rawBody, $sharedSecret);
    }

    public function configured(): bool
    {
        $config = $this->config();
        $secret = (string) ($config['shared_secret'] ?? '');
        $baseUrl = (string) ($config['origen_base_url'] ?? '');

        return !empty($config['enabled'])
            && preg_match('#^https://#i', $baseUrl) === 1
            && strlen($secret) >= 32;
    }

    /**
     * Verifica que la API pública de Origen Salud responda.
     *
     * No valida el secreto compartido: el handshake firmado completo llega en
     * la fase de endpoints de integración.
     *
     * @return array{ok: bool, status: int, error: ?string, data: ?array<string, mixed>}
     */
    public function healthCheck(): array
    {
        $config = $this->config();
        $baseUrl = rtrim((string) ($config['origen_base_url'] ?? ''), '/');

        if ($baseUrl === '' || preg_match('#^https://#i', $baseUrl) !== 1) {
            return ['ok' => false, 'status' => 0, 'error' => 'origen_not_configured', 'data' => null];
        }

        $transport = $this->transport();
        $response = $transport(
            'GET',
            $baseUrl . '/health',
            ['Accept: application/json', 'User-Agent: OrigenSalud-WhatsApp-Module/0.1'],
            null,
            (int) ($config['timeout'] ?? 10),
            true
        );

        if (($response['error'] ?? null) !== null) {
            return ['ok' => false, 'status' => (int) ($response['status'] ?? 0), 'error' => 'origen_unreachable', 'data' => null];
        }

        $data = json_decode((string) ($response['body'] ?? ''), true);
        $data = is_array($data) ? $data : null;

        if (($response['ok'] ?? false) !== true || !is_array($data)) {
            return ['ok' => false, 'status' => (int) ($response['status'] ?? 0), 'error' => 'origen_unhealthy', 'data' => $data];
        }

        return [
            'ok' => (($data['status'] ?? '') === 'ok'),
            'status' => (int) ($response['status'] ?? 0),
            'error' => (($data['status'] ?? '') === 'ok') ? null : 'origen_unhealthy',
            'data' => $data,
        ];
    }

    /**
     * Prepara un evento saliente firmado, sin enviarlo.
     *
     * @param array<string, mixed> $payload
     * @return array{ok: bool, error: ?string, path: ?string, body: ?string, headers: array<int, string>}
     */
    public function prepareOutboundEvent(array $payload): array
    {
        $config = $this->config();
        $secret = (string) ($config['shared_secret'] ?? '');
        $audience = (string) ($config['audience'] ?? Signature::AUDIENCE);

        if (strlen($secret) < 32) {
            return $this->prepareFailure('integration_misconfigured');
        }

        foreach (['event_id', 'direction', 'chat_id', 'phone', 'message_type', 'text', 'timestamp', 'conversation_id', 'thread_id'] as $key) {
            if (!array_key_exists($key, $payload)) {
                return $this->prepareFailure('invalid_payload');
            }
        }

        if ($payload['direction'] !== 'outbound' || !EventId::isValid((string) $payload['event_id'])) {
            return $this->prepareFailure('invalid_payload');
        }

        $rawBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($rawBody)) {
            return $this->prepareFailure('payload_encoding_failed');
        }

        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(16));
        $signature = self::signPayload($timestamp, $nonce, $audience, $rawBody, $secret);
        $path = (string) ($config['outbound_path'] ?? '/v1/integrations/freescout/whatsapp/outbound');
        if ($path === '' || $path[0] !== '/') {
            $path = '/v1/integrations/freescout/whatsapp/outbound';
        }

        return [
            'ok' => true,
            'error' => null,
            'path' => $path,
            'body' => $rawBody,
            'headers' => [
                'Content-Type: application/json',
                'Accept: application/json',
                'User-Agent: OrigenSalud-WhatsApp-Module/0.1',
                'X-Origen-Timestamp: ' . $timestamp,
                'X-Origen-Nonce: ' . $nonce,
                'X-Origen-Audience: ' . $audience,
                'X-Origen-Signature: ' . $signature,
                'X-Origen-Event-Id: ' . (string) $payload['event_id'],
            ],
        ];
    }

    /**
     * Envía un evento saliente ya preparado y firmado hacia Origen Salud.
     *
     * @param array<string, mixed> $prepared
     * @return array{ok: bool, status: int, error: ?string}
     */
    public function dispatchOutboundEvent(array $prepared): array
    {
        if (empty($prepared['ok'])) {
            return [
                'ok' => false,
                'status' => 0,
                'error' => (string) ($prepared['error'] ?? 'invalid_prepared_event'),
            ];
        }

        $config = $this->config();
        $baseUrl = rtrim((string) ($config['origen_base_url'] ?? ''), '/');
        if ($baseUrl === '' || preg_match('#^https://#i', $baseUrl) !== 1) {
            return ['ok' => false, 'status' => 0, 'error' => 'invalid_base_url'];
        }

        $path = (string) ($prepared['path'] ?? ($config['outbound_path'] ?? '/v1/integrations/freescout/whatsapp/outbound'));
        if ($path === '' || $path[0] !== '/') {
            $path = '/v1/integrations/freescout/whatsapp/outbound';
        }

        $url = $baseUrl . $path;
        $headers = is_array($prepared['headers'] ?? null) ? $prepared['headers'] : [];
        $body = is_string($prepared['body'] ?? null) ? $prepared['body'] : '';
        $timeout = max(2, min(30, (int) ($config['timeout'] ?? 10)));
        $verifyTls = array_key_exists('verify_tls', $config) ? (bool) $config['verify_tls'] : true;

        $response = ($this->transport())('POST', $url, $headers, $body, $timeout, $verifyTls);
        $status = (int) ($response['status'] ?? 0);

        if (!empty($response['ok'])) {
            return ['ok' => true, 'status' => $status, 'error' => null];
        }

        $decoded = json_decode((string) ($response['body'] ?? ''), true);
        $remoteError = '';
        if (is_array($decoded)) {
            $errField = $decoded['error'] ?? null;
            if (is_string($errField)) {
                $remoteError = $errField;
            } elseif (is_array($errField)) {
                $remoteError = (string) ($errField['code'] ?? $errField['message'] ?? '');
            }
        }

        return [
            'ok' => false,
            'status' => $status,
            'error' => $remoteError !== '' ? $remoteError : (string) ($response['error'] ?? 'outbound_dispatch_failed'),
        ];
    }

    /**
     * Envía una alerta de ticket nuevo/respuesta hacia WHATSAPP_NOTIFY_TO en Origen Salud.
     *
     * @param array<string, mixed> $payload
     * @return array{ok: bool, status: int, error: ?string}
     */
    public function sendTicketNotification(array $payload): array
    {
        $config = $this->config();
        $secret = (string) ($config['shared_secret'] ?? '');
        $audience = (string) ($config['audience'] ?? Signature::AUDIENCE);

        if (empty($config['enabled']) || strlen($secret) < 32) {
            return ['ok' => false, 'status' => 0, 'error' => 'integration_misconfigured'];
        }

        $text = trim((string) ($payload['text'] ?? ''));
        if ($text === '') {
            return ['ok' => false, 'status' => 0, 'error' => 'invalid_payload'];
        }

        $bodyPayload = [
            'event_id' => 'notify_' . bin2hex(random_bytes(8)),
            'direction' => 'notify',
            'text' => $text,
            'conversation_id' => (int) ($payload['conversation_id'] ?? 0),
            'thread_id' => (int) ($payload['thread_id'] ?? 0),
            'timestamp' => time(),
        ];

        $rawBody = json_encode($bodyPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($rawBody)) {
            return ['ok' => false, 'status' => 0, 'error' => 'payload_encoding_failed'];
        }

        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(16));
        $signature = self::signPayload($timestamp, $nonce, $audience, $rawBody, $secret);
        $path = (string) ($config['outbound_path'] ?? '/v1/integrations/freescout/whatsapp/outbound');
        if ($path === '' || $path[0] !== '/') {
            $path = '/v1/integrations/freescout/whatsapp/outbound';
        }

        return $this->dispatchOutboundEvent([
            'ok' => true,
            'error' => null,
            'path' => $path,
            'body' => $rawBody,
            'headers' => [
                'Content-Type: application/json',
                'Accept: application/json',
                'User-Agent: OrigenSalud-WhatsApp-Module/0.1',
                'X-Origen-Timestamp: ' . $timestamp,
                'X-Origen-Nonce: ' . $nonce,
                'X-Origen-Audience: ' . $audience,
                'X-Origen-Signature: ' . $signature,
                'X-Origen-Event-Id: ' . $bodyPayload['event_id'],
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function config(): array
    {
        if ($this->config !== null) {
            return $this->config;
        }

        $config = function_exists('config') ? config('origensaludwhatsapp') : [];

        return is_array($config) ? $config : [];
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
            return CurlTransport::request($method, $url, $headers, $body, $timeout, $verifyTls);
        };
    }

    /** @return array{ok: bool, error: ?string, path: null, body: null, headers: array<int, string>} */
    private function prepareFailure(string $error): array
    {
        return ['ok' => false, 'error' => $error, 'path' => null, 'body' => null, 'headers' => []];
    }
}
