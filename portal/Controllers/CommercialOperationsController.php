<?php

declare(strict_types=1);

namespace OrigenSalud\Portal\Controllers;

use OrigenSalud\Commercial\CommercialLinkService;
use OrigenSalud\Commercial\InvoiceNinjaGateway;
use OrigenSalud\Commercial\ServiceRequestLifecycle;
use OrigenSalud\Commercial\ServiceRequestService;
use OrigenSalud\Portal\Admin\AdminGuard;
use OrigenSalud\Web\I18n;
use OrigenSalud\Portal\Services\Csrf;
use OrigenSalud\Portal\Services\ServiceRequestPdf;
use OrigenSalud\Portal\View;

/**
 * Operaciones comerciales de Fase 1 y 2, fuera del panel de catálogos.
 *
 * Usa un DSN dedicado y la sesión interna compartida. No concede permisos de
 * catálogos ni comparte identidad con /portal-clientes. El alta de clientes en
 * Invoice Ninja (I1) es idempotente, ocurre solo tras aprobar una solicitud y
 * queda apagada por defecto con INVOICE_NINJA_WRITE_ENABLED.
 */
final class CommercialOperationsController
{
    public static function index(): void
    {
        $current = AdminGuard::require(['permission' => 'commercial.link.read']);
        $service = self::linkService();
        if ($service === null) {
            self::unavailable('/operaciones/commercial');
        }

        $query = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
        View::render('operaciones/commercial/index', self::viewData(
            $current,
            I18n::trans('admin.commercial.title'),
            '/operaciones/commercial'
        ) + [
            'query' => $query,
            'organizations' => $service->searchOrganizations($query),
            'reviews' => $service->pendingReviews(),
            'mode' => $service->mode(),
            'flash' => AdminForm::pull(),
        ], 'operaciones');
    }

    public static function organization(int $organizationId): void
    {
        $current = AdminGuard::require(['permission' => 'commercial.link.read']);
        $service = self::linkService();
        if ($service === null) {
            self::unavailable('/operaciones/commercial');
        }

        $organization = $service->organization($organizationId);
        if ($organization === null) {
            self::notFound();
        }

        $reviews = [];
        foreach ($service->pendingReviews() as $review) {
            if ((int) ($review['organization_id'] ?? 0) === $organizationId) {
                $reviews[] = $review;
            }
        }
        $candidates = [];
        foreach ($reviews as $review) {
            $candidates[(int) $review['id']] = $service->reviewCandidates((int) $review['id']);
        }

        View::render('operaciones/commercial/organization', self::viewData(
            $current,
            I18n::trans('admin.commercial.organization'),
            '/operaciones/commercial/organizations/' . $organizationId
        ) + [
            'organization' => $organization,
            'link' => (new \OrigenSalud\Commercial\CommercialLinkRepository())->findLink($organizationId),
            'history' => $service->history($organizationId),
            'audit' => $service->auditHistory($organizationId),
            'reviews' => $reviews,
            'candidates' => $candidates,
            'flash' => AdminForm::pull(),
        ], 'operaciones');
    }

    public static function taxId(int $organizationId): void
    {
        $current = AdminGuard::require(['permission' => 'commercial.link.manage']);
        AdminForm::requirePost();
        if (!AdminForm::validCsrf()) {
            AdminForm::fail('/operaciones/commercial/organizations/' . $organizationId, 'csrf');
        }
        $service = self::linkService();
        if ($service === null) {
            self::unavailable('/operaciones/commercial/organizations/' . $organizationId);
        }

        $post = self::post();
        $result = $service->updateTaxId(
            $organizationId,
            (string) ($post['tax_id'] ?? ''),
            (string) ($post['tax_id_kind'] ?? ''),
            (int) ($current['user']['id'] ?? 0),
            (string) ($post['reason'] ?? '')
        );
        $back = '/operaciones/commercial/organizations/' . $organizationId;
        if (!$result['ok']) {
            AdminForm::fail($back, self::errorKey((string) $result['error']));
        }
        AdminForm::success($back, 'commercial_tax_id_updated');
    }

    public static function search(int $organizationId): void
    {
        $current = AdminGuard::require(['permission' => 'commercial.link.read']);
        AdminForm::requirePost();
        if (!AdminForm::validCsrf()) {
            AdminForm::fail('/operaciones/commercial/organizations/' . $organizationId, 'csrf');
        }
        $service = self::linkService();
        if ($service === null) {
            self::unavailable('/operaciones/commercial/organizations/' . $organizationId);
        }

        $post = self::post();
        $emails = [];
        foreach (preg_split('/[\s,;]+/', (string) ($post['emails'] ?? '')) ?: [] as $email) {
            if ($email !== '') {
                $emails[] = $email;
            }
        }
        $result = $service->searchClients(
            $organizationId,
            [
                'tax_id' => (string) ($post['tax_id'] ?? ''),
                'legal_name' => (string) ($post['legal_name'] ?? ''),
                'email' => $emails,
            ],
            (int) ($current['user']['id'] ?? 0)
        );
        $back = '/operaciones/commercial/organizations/' . $organizationId;
        if (!$result['ok']) {
            AdminForm::fail($back, self::errorKey((string) $result['error']), [
                'result' => $result,
            ]);
        }
        AdminForm::success($back, 'commercial_search_' . (string) $result['status'], [
            'result' => $result,
        ]);
    }

    public static function link(int $organizationId): void
    {
        $current = AdminGuard::require(['permission' => 'commercial.link.manage']);
        AdminForm::requirePost();
        if (!AdminForm::validCsrf()) {
            AdminForm::fail('/operaciones/commercial/organizations/' . $organizationId, 'csrf');
        }
        $service = self::linkService();
        if ($service === null) {
            self::unavailable('/operaciones/commercial/organizations/' . $organizationId);
        }

        $post = self::post();
        $result = $service->link(
            $organizationId,
            (string) ($post['client_id'] ?? ''),
            (string) ($post['matched_by'] ?? 'manual'),
            (string) ($post['confidence'] ?? 'manual'),
            (int) ($current['user']['id'] ?? 0),
            (string) ($post['reason'] ?? '')
        );
        $back = '/operaciones/commercial/organizations/' . $organizationId;
        if (!$result['ok']) {
            AdminForm::fail($back, self::errorKey((string) $result['error']));
        }
        AdminForm::success($back, 'commercial_link_created');
    }

    public static function unlink(int $organizationId): void
    {
        $current = AdminGuard::require(['permission' => 'commercial.link.manage']);
        AdminForm::requirePost();
        if (!AdminForm::validCsrf()) {
            AdminForm::fail('/operaciones/commercial/organizations/' . $organizationId, 'csrf');
        }
        $service = self::linkService();
        if ($service === null) {
            self::unavailable('/operaciones/commercial/organizations/' . $organizationId);
        }

        $post = self::post();
        $result = $service->unlink(
            (int) ($post['link_id'] ?? 0),
            $organizationId,
            (int) ($current['user']['id'] ?? 0),
            (string) ($post['reason'] ?? '')
        );
        $back = '/operaciones/commercial/organizations/' . $organizationId;
        if (!$result['ok']) {
            AdminForm::fail($back, self::errorKey((string) $result['error']));
        }
        AdminForm::success($back, 'commercial_link_unlinked');
    }

    public static function review(int $reviewId): void
    {
        $current = AdminGuard::require(['permission' => 'commercial.link.manage']);
        AdminForm::requirePost();
        if (!AdminForm::validCsrf()) {
            AdminForm::fail('/operaciones/commercial', 'csrf');
        }
        $service = self::linkService();
        if ($service === null) {
            self::unavailable('/operaciones/commercial');
        }

        $review = $service->review($reviewId);
        if ($review === null) {
            self::notFound();
        }
        $post = self::post();
        $result = $service->resolveReview(
            $reviewId,
            (string) ($post['decision'] ?? ''),
            (string) ($post['client_id'] ?? ''),
            (int) ($current['user']['id'] ?? 0),
            (string) ($post['note'] ?? '')
        );
        $back = '/operaciones/commercial/organizations/' . (int) ($review['organization_id'] ?? 0);
        if (!$result['ok']) {
            AdminForm::fail($back, self::errorKey((string) $result['error']));
        }
        AdminForm::success($back, 'commercial_review_resolved');
    }

    public static function requests(): void
    {
        $current = AdminGuard::require(['permission' => 'commercial.request.review']);
        $service = self::requestService();
        if ($service === null) {
            self::unavailable('/operaciones/commercial');
        }

        $status = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : null;
        $organizationId = isset($_GET['organization_id']) && ctype_digit((string) $_GET['organization_id'])
            ? (int) $_GET['organization_id']
            : null;
        View::render('operaciones/commercial/requests', self::viewData(
            $current,
            I18n::trans('admin.commercial.requests'),
            '/operaciones/commercial/requests'
        ) + [
            'requests' => $service->listForAdmin($status, $organizationId),
            'statuses' => ServiceRequestLifecycle::STATUSES,
            'status' => $status,
            'organization_id' => $organizationId,
            'flash' => AdminForm::pull(),
        ], 'operaciones');
    }

    public static function request(int $requestId): void
    {
        $current = AdminGuard::require(['permission' => 'commercial.request.review']);
        $service = self::requestService(new InvoiceNinjaGateway());
        if ($service === null) {
            self::unavailable('/operaciones/commercial/requests');
        }

        $detail = $service->detailForAdmin($requestId);
        if ($detail === null) {
            self::notFound();
        }

        View::render('operaciones/commercial/request', self::viewData(
            $current,
            I18n::trans('admin.commercial.request_detail'),
            '/operaciones/commercial/requests/' . $requestId
        ) + [
            'request' => $detail['request'],
            'items' => $detail['items'],
            'events' => $detail['events'],
            'statuses' => ServiceRequestLifecycle::STATUSES,
            'allowed' => ServiceRequestLifecycle::allowed((string) ($detail['request']['status'] ?? '')),
            'flash' => AdminForm::pull(),
        ], 'operaciones');
    }

    /** Vista previa del PDF de la solicitud, detrás de la sesión de /admin. */
    public static function requestPdf(int $requestId): void
    {
        AdminGuard::require(['permission' => 'commercial.request.review']);
        $service = self::requestService(new InvoiceNinjaGateway());
        if ($service === null) {
            self::unavailable('/operaciones/commercial/requests');
        }

        $detail = $service->detailForAdmin($requestId);
        if ($detail === null) {
            self::notFound();
        }

        $pdf = ServiceRequestPdf::render($detail, I18n::locale());
        $reference = preg_replace(
            '/[^A-Za-z0-9_-]+/',
            '-',
            trim((string) ($detail['request']['reference'] ?? ''))
        );
        $filename = 'solicitud-' . ($reference !== '' && $reference !== null ? $reference : (string) $requestId);

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $filename . '.pdf"');
        header('Content-Length: ' . (string) strlen($pdf));
        header('X-Content-Type-Options: nosniff');
        echo $pdf;
        exit;
    }

    public static function requestStatus(int $requestId): void
    {
        $current = AdminGuard::require(['permission' => 'commercial.request.review']);
        AdminForm::requirePost();
        if (!AdminForm::validCsrf()) {
            AdminForm::fail('/operaciones/commercial/requests/' . $requestId, 'csrf');
        }
        $service = self::requestService();
        if ($service === null) {
            self::unavailable('/operaciones/commercial/requests');
        }

        $post = self::post();
        $result = $service->changeStatus(
            $requestId,
            (string) ($post['status'] ?? ''),
            'admin',
            (int) ($current['user']['id'] ?? 0),
            isset($post['reason']) ? (string) $post['reason'] : null,
            isset($post['resolution_note']) ? (string) $post['resolution_note'] : null,
            (string) ($post['visibility'] ?? 'internal')
        );
        $back = '/operaciones/commercial/requests/' . $requestId;
        if (!$result['ok']) {
            AdminForm::fail($back, self::errorKey((string) $result['error']));
        }

        // I1: el alta idempotente en Invoice Ninja solo sigue a una
        // aprobación explícita. Con INVOICE_NINJA_WRITE_ENABLED apagado no
        // se escribe nada y la aprobación local no se ve afectada.
        if (ServiceRequestLifecycle::normalize((string) ($post['status'] ?? '')) === 'approved') {
            self::ensureInvoiceNinjaClient($requestId, (int) ($current['user']['id'] ?? 0));
        }

        AdminForm::success($back, 'commercial_request_status_changed');
    }

    public static function requestInformation(int $requestId): void
    {
        $current = AdminGuard::require(['permission' => 'commercial.request.review']);
        AdminForm::requirePost();
        if (!AdminForm::validCsrf()) {
            AdminForm::fail('/operaciones/commercial/requests/' . $requestId, 'csrf');
        }
        $service = self::requestService();
        if ($service === null) {
            self::unavailable('/operaciones/commercial/requests');
        }

        $result = $service->requestInformation(
            $requestId,
            (string) (self::post()['message'] ?? ''),
            (int) ($current['user']['id'] ?? 0)
        );
        $back = '/operaciones/commercial/requests/' . $requestId;
        if (!$result['ok']) {
            AdminForm::fail($back, self::errorKey((string) $result['error']));
        }
        AdminForm::success($back, 'commercial_request_information_sent');
    }

    public static function requestNote(int $requestId): void
    {
        $current = AdminGuard::require(['permission' => 'commercial.request.review']);
        AdminForm::requirePost();
        if (!AdminForm::validCsrf()) {
            AdminForm::fail('/operaciones/commercial/requests/' . $requestId, 'csrf');
        }
        $service = self::requestService();
        if ($service === null) {
            self::unavailable('/operaciones/commercial/requests');
        }

        $result = $service->addInternalNote(
            $requestId,
            (string) (self::post()['note'] ?? ''),
            (int) ($current['user']['id'] ?? 0)
        );
        $back = '/operaciones/commercial/requests/' . $requestId;
        if (!$result['ok']) {
            AdminForm::fail($back, self::errorKey((string) $result['error']));
        }
        AdminForm::success($back, 'commercial_request_note_added');
    }

    /**
     * @param array<string, mixed> $current
     * @return array<string, mixed>
     */
    private static function viewData(array $current, string $title, string $path): array
    {
        return [
            'pageTitle' => $title,
            'pageDescription' => I18n::trans('admin.commercial.lead'),
            'currentPath' => $path,
            'current' => $current,
            'adminUser' => $current['user'] ?? null,
            'pageRobots' => 'noindex, nofollow',
        ];
    }

    /** @return array<string, mixed> */
    private static function post(): array
    {
        return is_array($_POST) ? $_POST : [];
    }

    /**
     * Enganche de I1: el alta externo solo ocurre después de una aprobación
     * explícita. Cualquier fallo queda auditado sin revertir la aprobación.
     */
    private static function ensureInvoiceNinjaClient(int $requestId, int $adminUserId): void
    {
        try {
            $links = self::linkService();
            $requests = self::requestService();
            if ($links === null || $requests === null) {
                return;
            }

            $detail = $requests->detailForAdmin($requestId);
            $organizationId = (int) ($detail['request']['organization_id'] ?? 0);
            if ($organizationId <= 0) {
                return;
            }

            $links->ensureClientForOrganization($organizationId, $adminUserId);
        } catch (\Throwable) {
            // La aprobación local ya quedó registrada; el alta externo se
            // audita por separado y puede reintentarse desde el panel.
        }
    }

    private static function linkService(): ?CommercialLinkService
    {
        return \OrigenSalud\Portal\Config::commercialAdminDatabase()['dsn'] !== ''
            ? new CommercialLinkService()
            : null;
    }

    private static function requestService(?InvoiceNinjaGateway $gateway = null): ?ServiceRequestService
    {
        return \OrigenSalud\Portal\Config::commercialAdminDatabase()['dsn'] !== ''
            ? new ServiceRequestService(null, null, $gateway)
            : null;
    }

    private static function unavailable(string $back): void
    {
        AdminForm::fail($back, 'commercial_unavailable');
    }

    private static function notFound(): void
    {
        http_response_code(404);
        exit;
    }

    private static function errorKey(string $code): string
    {
        $known = [
            'invalid_cuit' => 'commercial_invalid_cuit',
            'invalid_tax_id' => 'commercial_invalid_tax_id',
            'invalid_tax_id_kind' => 'commercial_invalid_tax_id_kind',
            'duplicate_tax_id' => 'commercial_duplicate_tax_id',
            'reason_required' => 'commercial_reason_required',
            'organization_not_found' => 'commercial_not_found',
            'invalid_client_reference' => 'commercial_invalid_client',
            'invalid_match_criteria' => 'commercial_invalid_match',
            'invalid_confidence' => 'commercial_invalid_confidence',
            'organization_already_linked' => 'commercial_already_linked',
            'client_already_linked' => 'commercial_client_linked',
            'link_not_found' => 'commercial_not_found',
            'invalid_decision' => 'commercial_invalid_decision',
            'review_not_found' => 'commercial_not_found',
            'transition_not_allowed' => 'commercial_transition_not_allowed',
            'invalid_status' => 'commercial_invalid_status',
            'invalid_visibility' => 'commercial_invalid_visibility',
            'information_not_requested' => 'commercial_transition_not_allowed',
            'message_required' => 'commercial_message_required',
            'note_required' => 'commercial_message_required',
            'request_not_found' => 'commercial_not_found',
            'commercial_operation_failed' => 'commercial_operation_failed',
        ];

        return $known[$code] ?? 'commercial_operation_failed';
    }
}
