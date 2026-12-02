<?php

declare(strict_types=1);

namespace OrigenSalud\CustomerPortal\Controllers;

use OrigenSalud\Commercial\CommercialAudit;
use OrigenSalud\Commercial\ServiceRequestRepository as CommercialServiceRequestRepository;
use OrigenSalud\Commercial\ServiceRequestService as CommercialServiceRequestService;
use OrigenSalud\CustomerPortal\I18n\CustomerI18n;
use OrigenSalud\CustomerPortal\Services\AccessControl;
use OrigenSalud\CustomerPortal\Services\CustomerCsrf;
use OrigenSalud\CustomerPortal\Services\CustomerDatabase;
use OrigenSalud\CustomerPortal\Services\CustomerSession;
use OrigenSalud\CustomerPortal\Services\Http;
use OrigenSalud\CustomerPortal\View;

/** Ciclo de solicitudes del cliente: detalle, respuesta y cancelación. */
final class CustomerRequestController
{
    public static function show(int $requestId): void
    {
        $context = AccessControl::requirePermission('service.read');
        $service = self::service(true);
        if ($service === null) {
            Http::abort(503, 'errors/unavailable');
        }

        $detail = $service->detailForCustomer($requestId, $context['organization_id']);
        if ($detail === null) {
            Http::abort(404, 'errors/404');
        }

        View::render('service_request', [
            'title' => CustomerI18n::t('customer.service.detail'),
            'request' => $detail['request'],
            'items' => $detail['items'],
            'events' => $detail['events'],
            'organization' => $context['organization'],
            'allowed_status' => \OrigenSalud\Commercial\ServiceRequestLifecycle::allowed(
                (string) ($detail['request']['status'] ?? '')
            ),
        ]);
    }

    public static function answerSubmit(int $requestId): void
    {
        self::assertPost();
        $context = AccessControl::requirePermission('service.read');
        $post = Http::post();
        $service = self::service();
        if ($service === null) {
            Http::abort(503, 'errors/unavailable');
        }

        $result = $service->answerInformation(
            $requestId,
            $context['organization_id'],
            (int) $context['user']['user_id'],
            isset($post['answer']) && is_string($post['answer']) ? $post['answer'] : ''
        );

        CustomerSession::set('flash', [
            'key' => $result['ok'] ? 'customer.service.status_changed' : self::errorKey((string) $result['error']),
            'params' => [],
        ]);
        Http::redirect(CustomerI18n::locale() . '/servicios/requests/' . $requestId);
    }

    public static function cancelSubmit(int $requestId): void
    {
        self::assertPost();
        $context = AccessControl::requirePermission('service.read');
        $post = Http::post();
        $service = self::service();
        if ($service === null) {
            Http::abort(503, 'errors/unavailable');
        }

        $result = $service->cancelByCustomer(
            $requestId,
            $context['organization_id'],
            (int) $context['user']['user_id'],
            isset($post['reason']) && is_string($post['reason']) ? $post['reason'] : ''
        );

        CustomerSession::set('flash', [
            'key' => $result['ok'] ? 'customer.service.status_changed' : self::errorKey((string) $result['error']),
            'params' => [],
        ]);
        Http::redirect(CustomerI18n::locale() . '/servicios/requests/' . $requestId);
    }

    private static function errorKey(string $code): string
    {
        $known = [
            'answer_required' => 'customer.service.answer_required',
            'information_not_requested' => 'customer.service.information_not_requested',
            'transition_not_allowed' => 'customer.service.transition_not_allowed',
            'request_not_found' => 'customer.service.request_not_found',
            'reason_required' => 'customer.service.answer_required',
        ];

        return $known[$code] ?? 'customer.service.invalid';
    }

    /**
     * @param bool $withCatalog Agrega la lectura de productos de Invoice Ninja
     *                          (solo para el detalle; el resto de las acciones
     *                          no necesita consultar el catálogo).
     */
    private static function service(bool $withCatalog = false): ?CommercialServiceRequestService
    {
        if (!CustomerDatabase::available()) {
            return null;
        }
        $connection = CustomerDatabase::connection();

        return new CommercialServiceRequestService(
            new CommercialServiceRequestRepository($connection),
            new CommercialAudit($connection),
            $withCatalog ? new \OrigenSalud\Commercial\InvoiceNinjaGateway() : null
        );
    }

    private static function assertPost(): void
    {
        if (!Http::isPost() || !CustomerCsrf::valid(Http::post()['_csrf'] ?? null)) {
            Http::abort(400, 'errors/denied');
        }
    }
}
