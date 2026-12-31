<?php

declare(strict_types=1);

namespace OrigenSalud\CustomerPortal\Controllers;

use OrigenSalud\CustomerPortal\Config;
use OrigenSalud\CustomerPortal\I18n\CustomerI18n;
use OrigenSalud\CustomerPortal\Repositories\AuditRepository;
use OrigenSalud\CustomerPortal\Services\AccessControl;
use OrigenSalud\CustomerPortal\Services\CustomerCsrf;
use OrigenSalud\CustomerPortal\Services\CustomerSession;
use OrigenSalud\CustomerPortal\Services\FreeScoutService;
use OrigenSalud\CustomerPortal\Services\Http;
use OrigenSalud\CustomerPortal\Services\SsoService;
use OrigenSalud\CustomerPortal\View;
use OrigenSalud\Portal\Services\OpenWaClient;

/** Etapa 9 + API FreeScout: canal de soporte y tickets embebidos por cliente. */
final class SupportController
{
    public static function index(): void
    {
        $user = AccessControl::requireUser();
        $locale = CustomerI18n::locale();
        $email = (string) ($user['email'] ?? '');

        $freescout = new FreeScoutService();
        $freescoutEnabled = $freescout->enabled();
        $tickets = [];
        $ticketsError = null;
        $activeTicket = null;
        $ticketId = isset($_GET['ticket']) && ctype_digit((string) $_GET['ticket']) ? (int) $_GET['ticket'] : 0;

        if ($freescoutEnabled && $email !== '') {
            $list = $freescout->listConversationsByEmail($email);
            if ($list['ok']) {
                $tickets = $list['items'];
            } else {
                $ticketsError = $list['error'];
                // Solo el código de error, sin correos ni credenciales.
                error_log('[freescout] tickets_error: ' . (string) ($ticketsError ?? 'unknown'));
            }

            if ($ticketId > 0) {
                $detail = $freescout->getConversationForEmail($ticketId, $email);
                if ($detail['ok']) {
                    $activeTicket = $detail['ticket'];
                }
            }
        }

        View::render('support', [
            'title' => CustomerI18n::t('customer.support.title'),
            'user' => $user,
            'csrfToken' => CustomerCsrf::token(),
            'contact_url' => Config::publicUrl($locale, 'contact'),
            'docs_url' => Config::baseUrl() . '/' . $locale . '/documentation',
            'support_url' => Config::supportPortalUrl(),
            'support_end_user_portal' => Config::supportEndUserPortalEnabled(),
            'sso_enabled' => Config::freeScoutSso()['enabled'],
            'freescout_enabled' => $freescoutEnabled,
            'tickets' => $tickets,
            'tickets_error' => $ticketsError,
            'active_ticket' => $activeTicket,
            'support_flash' => CustomerSession::pull('support_flash'),
        ]);
    }

    public static function createSubmit(): void
    {
        if (!Http::isPost() || !CustomerCsrf::valid(Http::post()['_csrf'] ?? null)) {
            Http::abort(400, 'errors/denied');
        }

        $user = AccessControl::requireUser();
        $locale = CustomerI18n::locale();
        $post = Http::post();
        $subject = trim((string) ($post['subject'] ?? ''));
        $message = trim((string) ($post['message'] ?? ''));

        if (mb_strlen($subject) < 3 || mb_strlen($subject) > 200 || mb_strlen($message) < 5 || mb_strlen($message) > 4000) {
            CustomerSession::set('support_flash', ['ok' => false, 'message' => 'Completá asunto (mín. 3 caracteres) y mensaje (mín. 5 caracteres).']);
            Http::redirect($locale . '/support');
        }

        $freescout = new FreeScoutService();
        $result = $freescout->createConversation(
            (string) ($user['email'] ?? ''),
            (string) ($user['full_name'] ?? ''),
            $subject,
            $message
        );

        $orgId = AccessControl::organizationId($user);
        if (!$result['ok']) {
            AuditRepository::record((int) $user['user_id'], $orgId, 'support.ticket_failed', 'support', null, 'failure');
            CustomerSession::set('support_flash', ['ok' => false, 'message' => 'No pudimos registrar el ticket en soporte. Intentá nuevamente.']);
            Http::redirect($locale . '/support');
        }

        $createdId = $result['id'];
        AuditRepository::record(
            (int) $user['user_id'],
            $orgId,
            'support.ticket_created',
            'support',
            $createdId !== null ? (string) $createdId : null,
            'success'
        );
        self::notifySupportWhatsApp(
            'Nuevo ticket de soporte'
            . ($result['number'] !== null ? ' #' . $result['number'] : '')
            . "\nCliente: " . (string) ($user['full_name'] ?? '') . ' (' . (string) ($user['email'] ?? '') . ')'
            . "\nAsunto: " . $subject
            . "\n" . mb_substr($message, 0, 500)
        );
        CustomerSession::set('support_flash', [
            'ok' => true,
            'message' => 'Ticket creado correctamente' . ($result['number'] !== null ? ' (#' . $result['number'] . ')' : '') . '.',
        ]);
        Http::redirect($locale . '/support' . ($createdId !== null ? '?ticket=' . $createdId : ''));
    }

    public static function replySubmit(): void
    {
        if (!Http::isPost() || !CustomerCsrf::valid(Http::post()['_csrf'] ?? null)) {
            Http::abort(400, 'errors/denied');
        }

        $user = AccessControl::requireUser();
        $locale = CustomerI18n::locale();
        $post = Http::post();
        $ticketId = isset($post['ticket_id']) && ctype_digit((string) $post['ticket_id']) ? (int) $post['ticket_id'] : 0;
        $message = trim((string) ($post['message'] ?? ''));

        if ($ticketId <= 0 || mb_strlen($message) < 2 || mb_strlen($message) > 4000) {
            CustomerSession::set('support_flash', ['ok' => false, 'message' => 'Escribí una respuesta válida (mín. 2 caracteres).']);
            Http::redirect($locale . '/support' . ($ticketId > 0 ? '?ticket=' . $ticketId : ''));
        }

        $freescout = new FreeScoutService();
        $result = $freescout->replyToConversation($ticketId, (string) ($user['email'] ?? ''), $message);
        $orgId = AccessControl::organizationId($user);

        if (!$result['ok']) {
            AuditRepository::record((int) $user['user_id'], $orgId, 'support.reply_failed', 'support', (string) $ticketId, 'failure');
            CustomerSession::set('support_flash', ['ok' => false, 'message' => 'No pudimos enviar tu respuesta al ticket.']);
            Http::redirect($locale . '/support?ticket=' . $ticketId);
        }

        AuditRepository::record((int) $user['user_id'], $orgId, 'support.ticket_replied', 'support', (string) $ticketId, 'success');
        self::notifySupportWhatsApp(
            'Nueva respuesta en ticket #' . $ticketId
            . "\nCliente: " . (string) ($user['full_name'] ?? '') . ' (' . (string) ($user['email'] ?? '') . ')'
            . "\n" . mb_substr($message, 0, 500)
        );
        CustomerSession::set('support_flash', ['ok' => true, 'message' => 'Respuesta enviada correctamente.']);
        Http::redirect($locale . '/support?ticket=' . $ticketId);
    }

    /** Emite ticket SSO de un solo uso y lo entrega por POST navegador -> FreeScout. */
    public static function ssoSubmit(): void
    {
        if (!Http::isPost() || !CustomerCsrf::valid(Http::post()['_csrf'] ?? null)) {
            Http::abort(400, 'errors/denied');
        }

        $context = AccessControl::requireOrganization();
        $locale = CustomerI18n::locale();

        $issued = SsoService::issueTicket($context['user'], $context['organization']);
        if (!$issued['ok']) {
            CustomerSession::set('support_flash', [
                'ok' => false,
                'message' => 'No pudimos iniciar sesión única en Soporte en este momento.',
            ]);
            Http::redirect($locale . '/support');
        }

        $target_url = (string) $issued['target_url'];
        $ticket = (string) $issued['ticket'];
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        require dirname(__DIR__) . '/Views/support_sso_post.php';
        exit;
    }

    /** Endpoint servidor-a-servidor (FreeScout -> Origen Salud) para consumir ticket SSO. */
    public static function consumeSso(): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');

        $headers = [];
        foreach ($_SERVER as $key => $val) {
            if (str_starts_with($key, 'HTTP_') && is_string($val)) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = $val;
            }
        }

        $rawBody = (string) file_get_contents('php://input');
        $remoteIp = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR'])
            ? $_SERVER['REMOTE_ADDR']
            : null;

        $result = SsoService::consumeSignedRequest($headers, $rawBody, $remoteIp);
        http_response_code((int) ($result['status'] ?? 500));

        if ($result['ok']) {
            echo json_encode(['ok' => true, 'data' => $result['data']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }

        echo json_encode(['ok' => false, 'error' => $result['error'] ?? 'unauthorized'], JSON_UNESCAPED_UNICODE);
    }

    /** Envía alerta no bloqueante por WhatsApp (WHATSAPP_NOTIFY_TO) cuando OpenWA está configurado. */
    private static function notifySupportWhatsApp(string $message): void
    {
        try {
            $root = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2);
            if (!class_exists(\OrigenSalud\Portal\Config::class) && is_file($root . '/portal/Config.php')) {
                require_once $root . '/portal/Config.php';
            }
            if (!class_exists(\OrigenSalud\Portal\Services\HttpClient::class) && is_file($root . '/portal/Services/HttpClient.php')) {
                require_once $root . '/portal/Services/HttpClient.php';
            }
            if (!class_exists(OpenWaClient::class) && is_file($root . '/portal/Services/OpenWaClient.php')) {
                require_once $root . '/portal/Services/OpenWaClient.php';
            }

            if (class_exists(OpenWaClient::class) && OpenWaClient::configured()) {
                $notify = OpenWaClient::notify($message);
                if (empty($notify['ok'])) {
                    error_log('[support-whatsapp] notify failed: ' . (string) ($notify['error'] ?? 'unknown'));
                }
            }
        } catch (\Throwable $e) {
            error_log('[support-whatsapp] exception: ' . $e->getMessage());
        }
    }
}
