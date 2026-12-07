<?php

declare(strict_types=1);

namespace OrigenSalud\Api\Controllers;

use OrigenSalud\Api\Http\Request;
use OrigenSalud\Api\Http\Response;
use OrigenSalud\Api\Services\OpenWaWebhookService;
use OrigenSalud\Api\Services\WebhookIdempotencyStore;
use OrigenSalud\Portal\Config;

/**
 * Receptor de webhooks de OpenWA.
 *
 * Autenticación: HMAC-SHA256 sobre el cuerpo crudo con el secreto del webhook.
 * No usa API Key B2B ni sesión: OpenWA no es un cliente de la API pública.
 *
 * En esta fase solo acepta y deduplica eventos. No crea conversaciones ni
 * escribe en base de datos; eso corresponde a la fase de integración con el
 * módulo OrigenSaludWhatsApp de FreeScout.
 */
final class OpenWaWebhookController
{
    public function handle(Request $request): never
    {
        $config = Config::openWaWebhook();

        $store = $config['idempotency_dir'] !== ''
            ? new WebhookIdempotencyStore($config['idempotency_dir'], $config['idempotency_ttl'])
            : null;

        $service = new OpenWaWebhookService([
            'enabled' => $config['enabled'],
            'secret' => $config['secret'],
            'max_body_bytes' => $config['max_body_bytes'],
        ], $store);

        $result = $service->receive(
            $request->rawBody(),
            $request->header('x-openwa-signature'),
            $request->header('content-type') ?? ''
        );

        if (($result['error'] ?? null) === 'temporarily_unavailable') {
            error_log(sprintf(
                '[origen-api] request_id=%s openwa_webhook temporarily_unavailable',
                $request->requestId
            ));
        }

        if ($result['ok'] === true) {
            Response::json([
                'status' => $result['duplicate'] === true ? 'duplicate' : 'accepted',
                'event' => $result['event'],
                'request_id' => $request->requestId,
            ], $result['status'], [
                'X-Request-Id' => $request->requestId,
            ]);
        }

        Response::error(
            (string) $result['error'],
            self::message((string) $result['error']),
            $result['status'],
            null,
            $request->requestId
        );
    }

    private static function message(string $error): string
    {
        return match ($error) {
            'integration_disabled' => 'La recepción de webhooks de OpenWA está deshabilitada.',
            'integration_misconfigured' => 'La recepción de webhooks de OpenWA no está configurada.',
            'unsupported_media_type' => 'El webhook debe enviarse como application/json.',
            'payload_too_large' => 'El cuerpo del webhook supera el tamaño permitido.',
            'invalid_signature' => 'La firma del webhook no es válida.',
            'invalid_json' => 'El cuerpo del webhook no es JSON válido.',
            'invalid_payload' => 'El evento no cumple el contrato esperado.',
            'temporarily_unavailable' => 'No se pudo registrar el evento. Reintentá más tarde.',
            default => 'No se pudo procesar el webhook.',
        };
    }
}
