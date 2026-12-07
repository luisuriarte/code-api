<?php

namespace Modules\OrigenSaludWhatsApp\Services;

use Modules\OrigenSaludWhatsApp\Support\EventId;
use Modules\OrigenSaludWhatsApp\Support\Phone;
use Modules\OrigenSaludWhatsApp\Support\Signature;

/**
 * Valida las peticiones firmadas que Origen Salud envía al módulo.
 *
 * En Fase 2 el endpoint solo valida y responde; no crea conversaciones ni
 * hilos. La deduplicación persistente llegará en la fase de persistencia.
 * Mientras tanto se usa caché con TTL acotado y se falla cerrado si la caché
 * no está disponible.
 */
final class InboundRequestValidator
{
    /** @var array<string, mixed> */
    private $config;

    /** @var callable|null */
    private $nonceRegistrar;

    /** @var callable|null */
    private $eventRegistrar;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        array $config = [],
        ?callable $nonceRegistrar = null,
        ?callable $eventRegistrar = null
    ) {
        $this->config = array_merge([
            'enabled' => false,
            'shared_secret' => '',
            'audience' => Signature::AUDIENCE,
            'timestamp_window' => 120,
            'max_body_bytes' => 65536,
            'allowed_message_types' => ['text'],
        ], $config);

        $this->nonceRegistrar = $nonceRegistrar;
        $this->eventRegistrar = $eventRegistrar;
    }

    /**
     * Valida autenticidad (HMAC, timestamp, audiencia y replay).
     *
     * @param array<string, string> $headers Cabeceras con nombres en minúsculas.
     * @return array{ok: bool, status: int, error: ?string}
     */
    public function validateSignature(array $headers, string $rawBody): array
    {
        $secret = (string) ($this->config['shared_secret'] ?? '');

        if (strlen($secret) < 32) {
            return $this->signatureFailure(503, 'integration_misconfigured');
        }

        $timestamp = trim((string) ($headers['x-origen-timestamp'] ?? ''));
        $nonce = trim((string) ($headers['x-origen-nonce'] ?? ''));
        $audience = trim((string) ($headers['x-origen-audience'] ?? ''));
        $signature = trim((string) ($headers['x-origen-signature'] ?? ''));

        if ($timestamp === '' || !ctype_digit($timestamp)
            || strlen($nonce) < 16 || strlen($nonce) > 128
            || $audience === '' || $signature === ''
        ) {
            return $this->signatureFailure(401, 'invalid_signature_headers');
        }

        $window = max(30, min(600, (int) ($this->config['timestamp_window'] ?? 120)));
        $timestampInt = (int) $timestamp;

        if (abs(time() - $timestampInt) > $window) {
            return $this->signatureFailure(401, 'timestamp_expired');
        }

        if (!hash_equals((string) ($this->config['audience'] ?? Signature::AUDIENCE), $audience)) {
            return $this->signatureFailure(403, 'invalid_audience');
        }

        if (!Signature::verify($signature, $timestamp, $nonce, $audience, $rawBody, $secret)) {
            return $this->signatureFailure(401, 'invalid_signature');
        }

        // La firma se valida antes de registrar el nonce para no permitir que
        // peticiones no auténticas consuman nonces legítimos.
        $registrar = $this->nonceRegistrar ?? $this->defaultNonceRegistrar();
        if (!$registrar(hash('sha256', $nonce))) {
            return $this->signatureFailure(409, 'replay_detected');
        }

        return ['ok' => true, 'status' => 200, 'error' => null];
    }

    /**
     * Valida la firma y el contrato del payload entrante.
     *
     * @param array<string, string> $headers
     * @return array{ok: bool, status: int, error: ?string, payload: ?array<string, mixed>, duplicate: bool}
     */
    public function validate(array $headers, string $rawBody): array
    {
        $maxBytes = max(4096, min(1048576, (int) ($this->config['max_body_bytes'] ?? 65536)));

        if (strlen($rawBody) > $maxBytes) {
            return $this->payloadFailure(413, 'payload_too_large');
        }

        $signature = $this->validateSignature($headers, $rawBody);
        if (!$signature['ok']) {
            return $this->payloadFailure((int) $signature['status'], (string) $signature['error']);
        }

        if (empty($this->config['enabled'])) {
            return $this->payloadFailure(503, 'integration_disabled');
        }

        $decoded = json_decode($rawBody, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded) || $this->isList($decoded)) {
            return $this->payloadFailure(400, 'invalid_json');
        }

        $errors = [];

        $eventId = trim((string) ($decoded['event_id'] ?? ''));
        if (!EventId::isValid($eventId)) {
            $errors['event_id'] = 'invalid';
        }

        if (($decoded['provider'] ?? '') !== 'openwa') {
            $errors['provider'] = 'invalid';
        }

        if (($decoded['direction'] ?? '') !== 'inbound') {
            $errors['direction'] = 'invalid';
        }

        $messageId = trim((string) ($decoded['message_id'] ?? ''));
        if ($messageId === '' || strlen($messageId) > 255) {
            $errors['message_id'] = 'invalid';
        }

        $chatId = trim((string) ($decoded['chat_id'] ?? ''));
        if ($chatId === '' || strlen($chatId) > 64) {
            $errors['chat_id'] = 'invalid';
        } elseif (preg_match('/^[0-9]{6,20}@g\.us$/', $chatId) === 1) {
            $errors['chat_id'] = 'unsupported_group';
        } elseif (preg_match('/^[0-9]{6,20}@c\.us$/', $chatId) !== 1) {
            $errors['chat_id'] = 'invalid';
        }

        $phone = Phone::normalize((string) ($decoded['phone'] ?? ''));
        if ($phone === '' || !Phone::isValidE164($phone)) {
            $errors['phone'] = 'invalid';
        } elseif ($chatId !== '' && Phone::fromChatId($chatId) !== '' && Phone::fromChatId($chatId) !== $phone) {
            $errors['phone'] = 'chat_mismatch';
        }

        $messageType = (string) ($decoded['message_type'] ?? '');
        $allowedTypes = is_array($this->config['allowed_message_types'] ?? null)
            ? $this->config['allowed_message_types']
            : ['text'];
        if (!in_array($messageType, $allowedTypes, true)) {
            $errors['message_type'] = 'unsupported';
        }

        $text = (string) ($decoded['text'] ?? '');
        $textLength = mb_strlen(trim($text));
        if ($messageType === 'text' && ($textLength < 1 || $textLength > 8000)) {
            $errors['text'] = 'invalid_length';
        }
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $text) === 1) {
            $errors['text'] = 'invalid_characters';
        }

        $senderName = (string) ($decoded['sender_name'] ?? '');
        if (mb_strlen($senderName) > 120 || preg_match('/[\x00-\x1F]/', $senderName) === 1) {
            $errors['sender_name'] = 'invalid';
        }

        $timestamp = $decoded['timestamp'] ?? null;
        if (is_string($timestamp) && ctype_digit($timestamp)) {
            $timestamp = (int) $timestamp;
        }
        if (!is_int($timestamp) || $timestamp < 1577836800 || $timestamp > time() + 300) {
            $errors['timestamp'] = 'invalid';
        }

        if ($errors !== []) {
            return $this->payloadFailure(422, 'invalid_payload', $errors);
        }

        $registrar = $this->eventRegistrar ?? $this->defaultEventRegistrar();
        if (!$registrar(hash('sha256', $eventId))) {
            return [
                'ok' => true,
                'status' => 200,
                'error' => null,
                'payload' => null,
                'duplicate' => true,
            ];
        }

        return [
            'ok' => true,
            'status' => 202,
            'error' => null,
            'payload' => [
                'event_id' => $eventId,
                'provider' => 'openwa',
                'direction' => 'inbound',
                'message_id' => $messageId,
                'chat_id' => $chatId,
                'phone' => $phone,
                'sender_name' => mb_substr($senderName, 0, 120),
                'message_type' => $messageType,
                'text' => $text,
                'timestamp' => $timestamp,
                'received_at' => time(),
            ],
            'duplicate' => false,
        ];
    }

    /** @param array<string, mixed> $value */
    private function isList(array $value): bool
    {
        if ($value === []) {
            return false;
        }

        return array_keys($value) === range(0, count($value) - 1);
    }

    /** @return callable(string): bool */
    private function defaultNonceRegistrar(): callable
    {
        return static function (string $nonceHash): bool {
            try {
                return (bool) \Cache::add(
                    'origensaludwhatsapp:nonce:' . $nonceHash,
                    1,
                    now()->addSeconds(600)
                );
            } catch (\Throwable $exception) {
                // Falla cerrado: sin caché no se puede garantizar anti-replay.
                return false;
            }
        };
    }

    /** @return callable(string): bool */
    private function defaultEventRegistrar(): callable
    {
        return static function (string $eventHash): bool {
            try {
                return (bool) \Cache::add(
                    'origensaludwhatsapp:event:' . $eventHash,
                    1,
                    now()->addDay()
                );
            } catch (\Throwable $exception) {
                return false;
            }
        };
    }

    /** @return array{ok: bool, status: int, error: ?string} */
    private function signatureFailure(int $status, string $error): array
    {
        return ['ok' => false, 'status' => $status, 'error' => $error];
    }

    /**
     * @param array<string, string>|null $errors
     * @return array{ok: bool, status: int, error: ?string, payload: ?array<string, mixed>, duplicate: bool}
     */
    private function payloadFailure(int $status, string $error, ?array $errors = null): array
    {
        return [
            'ok' => false,
            'status' => $status,
            'error' => $error,
            'payload' => $errors,
            'duplicate' => false,
        ];
    }
}
