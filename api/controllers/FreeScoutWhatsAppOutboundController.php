<?php

declare(strict_types=1);

namespace OrigenSalud\Api\Controllers;

use OrigenSalud\Api\Http\Request;
use OrigenSalud\Api\Http\Response;
use OrigenSalud\Api\Services\WebhookIdempotencyStore;
use OrigenSalud\Portal\Config;
use OrigenSalud\Portal\Services\OpenWaClient;

require_once BASE_PATH . '/portal/Config.php';
require_once BASE_PATH . '/portal/Services/HttpClient.php';
require_once BASE_PATH . '/portal/Services/OpenWaClient.php';

/**
 * Receptor de respuestas salientes desde FreeScout (OrigenSaludWhatsApp).
 *
 * Autenticación: firma HMAC-SHA256 con FREESCOUT_WHATSAPP_SHARED_SECRET sobre
 * timestamp + "\n" + nonce + "\n" + audience + "\n" + rawBody.
 */
final class FreeScoutWhatsAppOutboundController
{
    private const AUDIENCE = 'origen-whatsapp-v1';
    private const MAX_CLOCK_SKEW = 120;

    public function handle(Request $request): never
    {
        $cfg = Config::freeScoutWhatsApp();
        if (empty($cfg['enabled'])) {
            Response::error('integration_disabled', 'La integración WhatsApp con FreeScout está deshabilitada.', 503, null, $request->requestId);
        }

        $secret = (string) ($cfg['shared_secret'] ?? '');
        if (strlen($secret) < 32) {
            Response::error('integration_misconfigured', 'Secreto compartido no configurado.', 503, null, $request->requestId);
        }

        $rawBody = $request->rawBody();
        if (strlen($rawBody) > 65536) {
            Response::error('payload_too_large', 'El cuerpo supera el tamaño permitido.', 413, null, $request->requestId);
        }

        $timestamp = trim((string) ($request->header('x-origen-timestamp') ?? ''));
        $nonce = trim((string) ($request->header('x-origen-nonce') ?? ''));
        $audience = trim((string) ($request->header('x-origen-audience') ?? ''));
        $signature = strtolower(trim((string) ($request->header('x-origen-signature') ?? '')));

        if ($timestamp === '' || !ctype_digit($timestamp) || strlen($nonce) < 16 || strlen($nonce) > 128) {
            Response::error('invalid_signature_headers', 'Cabeceras de firma inválidas.', 401, null, $request->requestId);
        }

        if (abs(time() - (int) $timestamp) > self::MAX_CLOCK_SKEW) {
            Response::error('timestamp_expired', 'Marca de tiempo fuera de ventana.', 401, null, $request->requestId);
        }

        if ($audience === '' || !hash_equals(self::AUDIENCE, $audience)) {
            Response::error('invalid_audience', 'Audiencia no permitida.', 403, null, $request->requestId);
        }

        if (preg_match('/^[a-f0-9]{64}$/', $signature) !== 1) {
            Response::error('invalid_signature', 'Firma mal formada.', 401, null, $request->requestId);
        }

        $canonical = $timestamp . "\n" . $nonce . "\n" . $audience . "\n" . $rawBody;
        $expected = hash_hmac('sha256', $canonical, $secret);
        if (!hash_equals($expected, $signature)) {
            Response::error('invalid_signature', 'Firma HMAC inválida.', 401, null, $request->requestId);
        }

        $webhookCfg = Config::openWaWebhook();
        $idempDir = trim((string) ($webhookCfg['idempotency_dir'] ?? ''));
        if ($idempDir !== '') {
            try {
                $store = new WebhookIdempotencyStore($idempDir . '/outbound', 300);
                if (!$store->claim('nonce:' . $nonce)) {
                    Response::error('replay_detected', 'Nonce ya utilizado.', 409, null, $request->requestId);
                }
            } catch (\Throwable) {
                Response::error('temporarily_unavailable', 'No se pudo validar anti-replay.', 503, null, $request->requestId);
            }
        }

        try {
            $payload = json_decode($rawBody, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            Response::error('invalid_json', 'JSON inválido.', 400, null, $request->requestId);
        }

        if (!is_array($payload)) {
            Response::error('invalid_json', 'JSON inválido.', 400, null, $request->requestId);
        }

        $direction = trim((string) ($payload['direction'] ?? 'outbound'));
        $text = trim((string) ($payload['text'] ?? ''));

        if ($direction === 'notify') {
            if ($text === '') {
                Response::error('invalid_payload', 'Falta texto de notificación.', 422, null, $request->requestId);
            }

            $notified = OpenWaClient::notify($text);
            if (empty($notified['ok'])) {
                error_log(sprintf(
                    '[origen-api] request_id=%s freescout_whatsapp_notify failed error=%s',
                    $request->requestId,
                    (string) ($notified['error'] ?? 'unknown')
                ));
                Response::error('openwa_delivery_failed', 'No se pudo enviar la notificación por WhatsApp.', 502, null, $request->requestId);
            }

            Response::json([
                'ok' => true,
                'status' => 'notified',
                'request_id' => $request->requestId,
            ], 200, [
                'X-Request-Id' => $request->requestId,
            ]);
        }

        $target = trim((string) ($payload['chat_id'] ?? $payload['phone'] ?? ''));
        if ($target === '' || $text === '') {
            Response::error('invalid_payload', 'Faltan destinatario o texto.', 422, null, $request->requestId);
        }

        $sent = OpenWaClient::sendTextMessage($target, $text);
        if (empty($sent['ok'])) {
            error_log(sprintf(
                '[origen-api] request_id=%s freescout_whatsapp_outbound failed error=%s status=%d',
                $request->requestId,
                (string) ($sent['error'] ?? 'unknown'),
                (int) ($sent['status'] ?? 0)
            ));
            Response::error('openwa_delivery_failed', 'No se pudo enviar el mensaje por WhatsApp.', 502, null, $request->requestId);
        }

        Response::json([
            'ok' => true,
            'status' => 'sent',
            'message_id' => $sent['message_id'],
            'request_id' => $request->requestId,
        ], 202, [
            'X-Request-Id' => $request->requestId,
        ]);
    }
}
