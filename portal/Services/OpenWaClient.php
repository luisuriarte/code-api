<?php

declare(strict_types=1);

namespace OrigenSalud\Portal\Services;

use OrigenSalud\Portal\Config;

/**
 * Cliente para OpenWA v0.36.0 (API NestJS).
 *
 * Contrato verificado en la auditoría de Fase 1:
 *   GET  /api/health                                  → disponibilidad (público)
 *   GET  /api/sessions/{sessionId}/status             → X-API-Key
 *   POST /api/sessions/{sessionId}/messages/send-text → X-API-Key, {chatId, text}
 *
 * Importante: un HTTP 201 significa que OpenWA **aceptó** el mensaje para
 * enviarlo; no significa que WhatsApp lo haya entregado. Los estados de
 * entrega/lectura llegan por webhooks (`message.ack`, `message.sent`,
 * `message.failed`) y se modelan por separado.
 *
 * `notify()` se conserva como wrapper compatible con la notificación de
 * contacto/solicitudes existente. No se usa para conversaciones.
 */
final class OpenWaClient
{
    public const STATE_ACCEPTED = 'accepted';
    public const STATE_SENT = 'sent';
    public const STATE_DELIVERED = 'delivered';
    public const STATE_READ = 'read';
    public const STATE_FAILED = 'failed';

    private const MAX_TEXT = 4096;

    /**
     * Indica si el cliente puede operar contra la API de sesiones.
     *
     * Requiere `enabled`, base URL, API key y session id. `OPENWA_ENABLED`
     * ausente se resuelve en Config con la compatibilidad legacy.
     */
    public static function configured(): bool
    {
        $config = Config::openWa();

        return $config['enabled']
            && self::hasUsableBaseUrl($config['base_url'])
            && $config['api_key'] !== ''
            && $config['session_id'] !== '';
    }

    /**
     * Health público de OpenWA. No requiere API key.
     *
     * @param callable|null $transport Permite inyectar transporte en pruebas.
     * @return array{ok: bool, status: int, accepted: bool, state: string, message_id: ?string, error: ?string, data: ?array<string, mixed>}
     */
    public static function healthCheck(?callable $transport = null): array
    {
        $config = Config::openWa();

        if (!$config['enabled']) {
            return self::failure('openwa_disabled', 'disabled');
        }

        if (!self::hasUsableBaseUrl($config['base_url'])) {
            return self::failure('openwa_not_configured', 'not_configured');
        }

        $url = $config['base_url'] . '/api/health';
        $response = self::transport($transport)(
            'GET',
            $url,
            ['Accept: application/json'],
            null,
            min(5, $config['timeout']),
            $config['verify_tls']
        );

        if (($response['error'] ?? null) !== null) {
            return self::failure('openwa_unreachable', 'unreachable', (int) ($response['status'] ?? 0));
        }

        $data = self::decodeJson((string) ($response['body'] ?? ''));

        if (($response['ok'] ?? false) !== true) {
            return self::failure('openwa_unhealthy', 'unhealthy', (int) ($response['status'] ?? 0), $data);
        }

        if ($data === null || (($data['status'] ?? '') !== 'ok')) {
            return self::failure('openwa_invalid_health_response', 'unhealthy', (int) ($response['status'] ?? 0), $data);
        }

        return [
            'ok' => true,
            'status' => (int) ($response['status'] ?? 0),
            'accepted' => false,
            'state' => 'healthy',
            'message_id' => null,
            'error' => null,
            'data' => $data,
        ];
    }

    /**
     * Estado de la sesión de WhatsApp en OpenWA.
     *
     * @return array{ok: bool, status: int, accepted: bool, state: string, message_id: ?string, error: ?string, data: ?array<string, mixed>}
     */
    public static function getSessionStatus(string $sessionId = '', ?callable $transport = null): array
    {
        $config = Config::openWa();

        if (!self::configured()) {
            return self::failure(self::configurationError($config), 'not_configured');
        }

        $session = $sessionId !== '' ? trim($sessionId) : $config['session_id'];

        if (!preg_match('/^[A-Za-z0-9._-]{1,128}$/', $session)) {
            return self::failure('openwa_invalid_session', 'invalid_session');
        }

        $url = $config['base_url'] . '/api/sessions/' . rawurlencode($session) . '/status';
        $response = self::transport($transport)(
            'GET',
            $url,
            ['Accept: application/json', 'X-API-Key: ' . $config['api_key']],
            null,
            $config['timeout'],
            $config['verify_tls']
        );

        if (($response['error'] ?? null) !== null) {
            return self::failure('openwa_unreachable', 'unreachable', (int) ($response['status'] ?? 0));
        }

        $data = self::decodeJson((string) ($response['body'] ?? ''));
        $status = (int) ($response['status'] ?? 0);

        if ($status === 401 || $status === 403) {
            return self::failure('openwa_unauthorized', 'unauthorized', $status, $data);
        }

        if ($status === 404) {
            return self::failure('openwa_session_not_found', 'not_found', $status, $data);
        }

        if (($response['ok'] ?? false) !== true || $data === null) {
            return self::failure('openwa_status_failed', 'failed', $status, $data);
        }

        $state = strtolower(trim((string) ($data['status'] ?? '')));

        return [
            'ok' => true,
            'status' => $status,
            'accepted' => false,
            'state' => $state !== '' ? $state : 'unknown',
            'message_id' => null,
            'error' => null,
            'data' => $data,
        ];
    }

    /**
     * Envía un texto por una sesión de OpenWA.
     *
     * HTTP 200/201/202 se interpreta como `accepted`; nunca como entregado.
     *
     * @param array<string, mixed> $options Claves admitidas: replyTo, mentions.
     * @return array{ok: bool, status: int, accepted: bool, state: string, message_id: ?string, error: ?string, data: ?array<string, mixed>}
     */
    public static function sendTextMessage(
        string $chatId,
        string $text,
        array $options = [],
        ?callable $transport = null
    ): array {
        $config = Config::openWa();

        if (!self::configured()) {
            return self::failure(self::configurationError($config), 'not_configured');
        }

        $normalizedChatId = self::normalizeChatId($chatId);
        if ($normalizedChatId === '') {
            return self::failure('openwa_invalid_chat_id', 'invalid_chat_id');
        }

        $text = trim($text);
        if ($text === '') {
            return self::failure('openwa_empty_text', 'invalid_text');
        }

        $payload = [
            'chatId' => $normalizedChatId,
            'text' => mb_substr($text, 0, self::MAX_TEXT),
        ];

        if (isset($options['replyTo']) && is_string($options['replyTo'])
            && preg_match('/^[A-Za-z0-9._:-]{1,255}$/', $options['replyTo']) === 1
        ) {
            $payload['replyTo'] = $options['replyTo'];
        }

        if (isset($options['mentions']) && is_array($options['mentions'])) {
            $mentions = [];
            foreach (array_slice($options['mentions'], 0, 20) as $mention) {
                if (!is_string($mention)) {
                    continue;
                }
                $normalizedMention = self::normalizeChatId($mention);
                if ($normalizedMention !== '') {
                    $mentions[] = $normalizedMention;
                }
            }
            if ($mentions !== []) {
                $payload['mentions'] = array_values(array_unique($mentions));
            }
        }

        $rawBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($rawBody)) {
            return self::failure('openwa_payload_failed', 'failed');
        }

        $url = $config['base_url'] . '/api/sessions/' . rawurlencode($config['session_id']) . '/messages/send-text';
        $response = self::transport($transport)(
            'POST',
            $url,
            [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-API-Key: ' . $config['api_key'],
            ],
            $rawBody,
            $config['timeout'],
            $config['verify_tls']
        );

        if (($response['error'] ?? null) !== null) {
            return self::failure('openwa_unreachable', 'unreachable', (int) ($response['status'] ?? 0));
        }

        $status = (int) ($response['status'] ?? 0);
        $data = self::decodeJson((string) ($response['body'] ?? ''));

        if ($status === 401 || $status === 403) {
            return self::failure('openwa_unauthorized', 'unauthorized', $status, $data);
        }

        if ($status === 404) {
            return self::failure('openwa_session_not_found', 'not_found', $status, $data);
        }

        if ($status === 429) {
            return self::failure('openwa_rate_limited', 'rate_limited', $status, $data);
        }

        if (($response['ok'] ?? false) !== true) {
            return self::failure('openwa_rejected', 'failed', $status, $data);
        }

        // 2xx = aceptado por el gateway. No se marca entregado.
        return [
            'ok' => true,
            'status' => $status,
            'accepted' => true,
            'state' => self::STATE_ACCEPTED,
            'message_id' => self::extractMessageId($data),
            'error' => null,
            'data' => $data,
        ];
    }

    /**
     * Wrapper compatible con la notificación existente de contacto/solicitudes.
     *
     * Mantiene el contrato de retorno `{ok, error}` usado por ContactService.
     *
     * @return array{ok: bool, error: ?string}
     */
    public static function notify(string $message, ?callable $transport = null, ?string $to = null): array
    {
        $destination = self::normalizeChatId($to !== null && trim($to) !== '' ? $to : (string) env('WHATSAPP_NOTIFY_TO', ''));

        if (!self::configured() || $destination === '') {
            return ['ok' => false, 'error' => 'openwa_not_configured'];
        }

        $health = self::healthCheck($transport);
        if (!$health['ok']) {
            return ['ok' => false, 'error' => 'openwa_unavailable'];
        }

        $sent = self::sendTextMessage($destination, $message, [], $transport);
        if (!$sent['ok']) {
            return ['ok' => false, 'error' => 'openwa_send_failed'];
        }

        return ['ok' => true, 'error' => null];
    }

    /**
     * Normaliza un destino a chatId de OpenWA (`<digitos>@c.us` o `<digitos>@g.us`).
     *
     * Acepta un chatId ya normalizado. Para números sueltos elimina separadores
     * y, por compatibilidad con la implementación anterior, antepone `54` a los
     * números de 10 dígitos.
     */
    public static function normalizeChatId(string $raw): string
    {
        $raw = trim($raw);

        if ($raw === '') {
            return '';
        }

        if (preg_match('/^[0-9]{6,20}@(?:c|g)\.us$/', $raw) === 1) {
            return $raw;
        }

        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        $digits = ltrim($digits, '0');

        if ($digits === '') {
            return '';
        }

        if (strlen($digits) === 10) {
            $digits = '54' . $digits;
        }

        if (strlen($digits) < 6 || strlen($digits) > 20) {
            return '';
        }

        return $digits . '@c.us';
    }

    /** Mapea el `ack` de OpenWA a un estado interno explícito. */
    public static function mapAckState(string $ack): string
    {
        return match (strtolower(trim($ack))) {
            'pending' => self::STATE_ACCEPTED,
            'sent' => self::STATE_SENT,
            'delivered' => self::STATE_DELIVERED,
            'read' => self::STATE_READ,
            'failed', 'error' => self::STATE_FAILED,
            default => self::STATE_ACCEPTED,
        };
    }

    private static function configurationError(array $config): string
    {
        if (!$config['enabled']) {
            return 'openwa_disabled';
        }

        if (!self::hasUsableBaseUrl($config['base_url'])) {
            return 'openwa_not_configured';
        }

        if ($config['api_key'] === '') {
            return 'openwa_missing_api_key';
        }

        if ($config['session_id'] === '') {
            return 'openwa_missing_session';
        }

        return 'openwa_not_configured';
    }

    private static function hasUsableBaseUrl(string $baseUrl): bool
    {
        return $baseUrl !== '' && preg_match('#^https?://#i', $baseUrl) === 1;
    }

    /**
     * @return callable(string, string, array, ?string, int, bool): array<string, mixed>
     */
    private static function transport(?callable $override): callable
    {
        if ($override !== null) {
            return $override;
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
    private static function decodeJson(string $body): ?array
    {
        if ($body === '') {
            return null;
        }

        $data = json_decode($body, true);

        return is_array($data) ? $data : null;
    }

    /** @param array<string, mixed>|null $data */
    private static function extractMessageId(?array $data): ?string
    {
        if ($data === null) {
            return null;
        }

        foreach (['messageId', 'id'] as $key) {
            if (isset($data[$key]) && is_string($data[$key]) && $data[$key] !== '') {
                return $data[$key];
            }
        }

        if (isset($data['data']) && is_array($data['data'])) {
            foreach (['messageId', 'id'] as $key) {
                if (isset($data['data'][$key]) && is_string($data['data'][$key]) && $data['data'][$key] !== '') {
                    return $data['data'][$key];
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed>|null $data
     * @return array{ok: bool, status: int, accepted: bool, state: string, message_id: ?string, error: ?string, data: ?array<string, mixed>}
     */
    private static function failure(string $error, string $state, int $status = 0, ?array $data = null): array
    {
        return [
            'ok' => false,
            'status' => $status,
            'accepted' => false,
            'state' => $state,
            'message_id' => null,
            'error' => $error,
            'data' => $data,
        ];
    }
}
