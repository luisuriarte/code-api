<?php

declare(strict_types=1);

namespace OrigenSalud\Api\Services;

/**
 * Recepción de webhooks de OpenWA (Fase 3, solo aceptación).
 *
 * Esta capa no persiste mensajes ni conversaciones: valida la firma, el
 * contrato del evento y la idempotencia, y responde 2xx para que OpenWA deje
 * de reintentar. La creación de conversaciones en FreeScout llega en una fase
 * posterior.
 *
 * Reglas:
 *  - Falla cerrada si el receptor está deshabilitado o sin secreto.
 *  - Primero tamaño, luego firma, luego JSON: nunca se parsea un cuerpo no
 *    autenticado.
 *  - El evento y la clave de idempotencia se leen del cuerpo firmado, no de
 *    los headers `X-OpenWA-*` (que no están firmados).
 *  - No se valida la frescura de `timestamp`: OpenWA reintenta entregas
 *    antiguas y la deduplicación por `idempotencyKey` es la que evita
 *    reprocesos.
 */
final class OpenWaWebhookService
{
    /** @var array{enabled?: bool, secret?: string, max_body_bytes?: int} */
    private readonly array $config;

    /**
     * @param array{enabled?: bool, secret?: string, max_body_bytes?: int} $config
     */
    public function __construct(array $config, private readonly ?WebhookIdempotencyStore $idempotency = null)
    {
        $this->config = $config;
    }

    /**
     * @return array{ok: bool, status: int, error: ?string, event: ?string, duplicate: bool}
     */
    public function receive(string $rawBody, ?string $signature, string $contentType = ''): array
    {
        if (($this->config['enabled'] ?? false) !== true) {
            return $this->reject(503, 'integration_disabled');
        }

        $secret = (string) ($this->config['secret'] ?? '');

        if ($secret === '') {
            return $this->reject(503, 'integration_misconfigured');
        }

        if (!$this->isJsonContentType($contentType)) {
            return $this->reject(415, 'unsupported_media_type');
        }

        $maxBytes = max(1024, (int) ($this->config['max_body_bytes'] ?? 1048576));

        if (strlen($rawBody) > $maxBytes) {
            return $this->reject(413, 'payload_too_large');
        }

        if (!OpenWaWebhookSignature::verify($rawBody, $signature, $secret)) {
            return $this->reject(401, 'invalid_signature');
        }

        try {
            $decoded = json_decode($rawBody, false, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            return $this->reject(400, 'invalid_json');
        }

        if (!$decoded instanceof \stdClass) {
            return $this->reject(400, 'invalid_json');
        }

        $event = $decoded->event ?? null;

        if (!is_string($event) || preg_match('/^[A-Za-z][A-Za-z0-9._-]{0,63}$/', $event) !== 1) {
            return $this->reject(400, 'invalid_payload');
        }

        $idempotencyKey = $decoded->idempotencyKey ?? null;

        if (!is_string($idempotencyKey) || preg_match('/^[^\x00-\x1F\x7F]{1,255}$/', $idempotencyKey) !== 1) {
            return $this->reject(400, 'invalid_payload');
        }

        if (!$this->hasValidOptionalString($decoded, 'timestamp', 64)
            || !$this->hasValidOptionalString($decoded, 'sessionId', 128)
            || !$this->hasValidOptionalString($decoded, 'deliveryId', 128)
        ) {
            return $this->reject(400, 'invalid_payload');
        }

        if (property_exists($decoded, 'data') && !is_object($decoded->data) && !is_array($decoded->data)) {
            return $this->reject(400, 'invalid_payload');
        }

        if ($this->idempotency !== null) {
            try {
                $firstDelivery = $this->idempotency->claim($event . "\0" . $idempotencyKey);
            } catch (\Throwable $exception) {
                error_log('[origen-api] openwa_webhook idempotency_store_unavailable');

                return $this->reject(503, 'temporarily_unavailable');
            }

            if (!$firstDelivery) {
                return [
                    'ok' => true,
                    'status' => 200,
                    'error' => null,
                    'event' => $event,
                    'duplicate' => true,
                ];
            }
        }

        return [
            'ok' => true,
            'status' => 202,
            'error' => null,
            'event' => $event,
            'duplicate' => false,
        ];
    }

    private function isJsonContentType(string $contentType): bool
    {
        if (trim($contentType) === '') {
            // Algunos proxies eliminan Content-Type. La firma sigue siendo la
            // autoridad, pero el cuerpo debe ser un objeto JSON más abajo.
            return true;
        }

        $mediaType = strtolower(trim(explode(';', $contentType, 2)[0]));

        return $mediaType === 'application/json';
    }

    private function hasValidOptionalString(\stdClass $payload, string $property, int $maxLength): bool
    {
        if (!property_exists($payload, $property)) {
            return true;
        }

        $value = $payload->{$property};

        return is_string($value) && strlen($value) <= $maxLength;
    }

    /**
     * @return array{ok: false, status: int, error: string, event: null, duplicate: false}
     */
    private function reject(int $status, string $error): array
    {
        return [
            'ok' => false,
            'status' => $status,
            'error' => $error,
            'event' => null,
            'duplicate' => false,
        ];
    }
}
