<?php

declare(strict_types=1);

namespace OrigenSalud\Commercial;

use Throwable;

/** Casos de uso de Fase 2 sobre service_request. No habilita accesos técnicos. */
final class ServiceRequestService
{
    /** Tope de selección por solicitud; cubre el catálogo técnico ampliado (V7.003). */
    public const MAX_SERVICES_PER_REQUEST = 50;

    private ServiceRequestRepository $repository;
    private CommercialAudit $audit;
    private ?InvoiceNinjaGateway $gateway;

    public function __construct(
        ?ServiceRequestRepository $repository = null,
        ?CommercialAudit $audit = null,
        ?InvoiceNinjaGateway $gateway = null
    ) {
        $this->repository = $repository ?? new ServiceRequestRepository();
        $this->audit = $audit ?? new CommercialAudit($this->repository->connection());
        // Sin gateway inyectado no se consulta Invoice Ninja: las pruebas
        // construyen el servicio sin variables de entorno ni red.
        $this->gateway = $gateway;
    }

    /** @return array{ok: bool, error: ?string, id: ?int, reference: ?string} */
    public function submit(
        int $organizationId,
        int $userId,
        array $serviceIds,
        ?string $note
    ): array {
        $serviceIds = array_values(array_unique(array_filter(
            array_map('intval', $serviceIds),
            static fn (int $id): bool => $id > 0
        )));
        if ($serviceIds === [] || count($serviceIds) > self::MAX_SERVICES_PER_REQUEST) {
            return $this->error('invalid_services');
        }
        $availableIds = $this->repository->availableServiceIds($serviceIds);
        if (count($availableIds) !== count($serviceIds)) {
            return $this->error('invalid_services');
        }
        $serviceIds = $availableIds;
        $note = ServiceRequestLifecycle::normalizeNote($note);

        try {
            return $this->transaction(function () use ($organizationId, $userId, $serviceIds, $note): array {
                $created = $this->repository->create(
                    $organizationId,
                    $userId,
                    $serviceIds,
                    $note,
                    ServiceRequestLifecycle::reference()
                );
                $this->audit->record(
                    $userId,
                    $organizationId,
                    'commercial.request_submitted',
                    'service_request',
                    (string) $created['id'],
                    'success',
                    ['reference' => $created['reference'], 'actor_kind' => 'customer']
                );

                return [
                    'ok' => true,
                    'error' => null,
                    'id' => $created['id'],
                    'reference' => $created['reference'],
                ];
            });
        } catch (Throwable) {
            return $this->error('commercial_operation_failed');
        }
    }

    /** @return array<string, mixed>|null */
    public function detailForCustomer(int $requestId, int $organizationId): ?array
    {
        $request = $this->repository->findForOrganization($requestId, $organizationId);
        if ($request === null) {
            return null;
        }

        $request['status'] = ServiceRequestLifecycle::normalize((string) ($request['status'] ?? ''));

        return [
            'request' => $request,
            'items' => self::attachProducts(
                $this->repository->items($requestId, $organizationId),
                $this->productsByKey()
            ),
            'events' => $this->repository->events($requestId, $organizationId, true),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function listForCustomer(int $organizationId): array
    {
        $requests = $this->repository->listForOrganization($organizationId);
        foreach ($requests as &$request) {
            $request['status'] = ServiceRequestLifecycle::normalize((string) ($request['status'] ?? ''));
        }

        return $requests;
    }

    /** @return array{ok: bool, error: ?string} */
    public function answerInformation(
        int $requestId,
        int $organizationId,
        int $userId,
        string $answer
    ): array {
        $request = $this->repository->findForOrganization($requestId, $organizationId);
        if ($request === null) {
            return $this->error('request_not_found');
        }
        $status = ServiceRequestLifecycle::normalize((string) ($request['status'] ?? ''));
        if ($status !== 'additional_information_required') {
            return $this->error('information_not_requested');
        }
        $answer = ServiceRequestLifecycle::normalizeNote($answer);
        if ($answer === null) {
            return $this->error('answer_required');
        }

        try {
            return $this->transaction(function () use ($requestId, $organizationId, $userId, $answer, $status): array {
                $this->repository->setInformationAnswer($requestId, $userId, $answer);
                $this->repository->recordEvent(
                    $requestId,
                    'information_answered',
                    $status,
                    'under_review',
                    'client_visible',
                    null,
                    'customer',
                    $userId,
                    $answer
                );
                $this->audit->record(
                    $userId,
                    $organizationId,
                    'commercial.request_information_answered',
                    'service_request',
                    (string) $requestId,
                    'success',
                    ['actor_kind' => 'customer']
                );

                return ['ok' => true, 'error' => null];
            });
        } catch (Throwable) {
            return $this->error('commercial_operation_failed');
        }
    }

    /** @return array{ok: bool, error: ?string} */
    public function cancelByCustomer(
        int $requestId,
        int $organizationId,
        int $userId,
        string $reason
    ): array {
        $request = $this->repository->findForOrganization($requestId, $organizationId);
        if ($request === null) {
            return $this->error('request_not_found');
        }
        $status = (string) ($request['status'] ?? '');
        if (!ServiceRequestLifecycle::can($status, 'cancelled')) {
            return $this->error('transition_not_allowed');
        }
        $reason = ServiceRequestLifecycle::normalizeNote($reason, 500);
        if ($reason === null) {
            return $this->error('reason_required');
        }

        return $this->changeStatus(
            $requestId,
            'cancelled',
            'customer',
            $userId,
            $reason,
            null,
            'client_visible',
            $organizationId
        );
    }

    /** @return list<array<string, mixed>> */
    public function listForAdmin(?string $status, ?int $organizationId): array
    {
        $requests = $this->repository->listAll($status, $organizationId);
        foreach ($requests as &$request) {
            $request['status'] = ServiceRequestLifecycle::normalize((string) ($request['status'] ?? ''));
        }

        return $requests;
    }

    /** @return array<string, mixed>|null */
    public function detailForAdmin(int $requestId): ?array
    {
        $request = $this->repository->findById($requestId);
        if ($request === null) {
            return null;
        }

        $request['status'] = ServiceRequestLifecycle::normalize((string) ($request['status'] ?? ''));

        return [
            'request' => $request,
            'items' => self::attachProducts($this->repository->items($requestId), $this->productsByKey()),
            'events' => $this->repository->events($requestId),
        ];
    }

    /** @return array{ok: bool, error: ?string} */
    public function requestInformation(
        int $requestId,
        string $message,
        int $adminUserId
    ): array {
        $request = $this->repository->findById($requestId);
        if ($request === null) {
            return $this->error('request_not_found');
        }
        $status = (string) ($request['status'] ?? '');
        if (!ServiceRequestLifecycle::can($status, 'additional_information_required')) {
            return $this->error('transition_not_allowed');
        }
        $message = ServiceRequestLifecycle::normalizeNote($message);
        if ($message === null) {
            return $this->error('message_required');
        }
        $organizationId = (int) ($request['organization_id'] ?? 0);

        try {
            return $this->transaction(function () use (
                $requestId,
                $message,
                $adminUserId,
                $status,
                $organizationId
            ): array {
                $this->repository->setInformationRequest($requestId, $message, $adminUserId);
                $this->repository->recordEvent(
                    $requestId,
                    'information_requested',
                    $status,
                    'additional_information_required',
                    'client_visible',
                    null,
                    'admin',
                    $adminUserId,
                    $message
                );
                $this->audit->record(
                    $adminUserId,
                    $organizationId,
                    'commercial.request_information_requested',
                    'service_request',
                    (string) $requestId,
                    'success',
                    []
                );

                return ['ok' => true, 'error' => null];
            });
        } catch (Throwable) {
            return $this->error('commercial_operation_failed');
        }
    }

    /** @return array{ok: bool, error: ?string} */
    public function addInternalNote(int $requestId, string $note, int $adminUserId): array
    {
        $request = $this->repository->findById($requestId);
        if ($request === null) {
            return $this->error('request_not_found');
        }
        $note = ServiceRequestLifecycle::normalizeNote($note);
        if ($note === null) {
            return $this->error('note_required');
        }
        $organizationId = (int) ($request['organization_id'] ?? 0);

        try {
            $this->repository->recordEvent(
                $requestId,
                'note_added',
                null,
                null,
                'internal',
                null,
                'admin',
                $adminUserId,
                $note
            );
            $this->audit->record(
                $adminUserId,
                $organizationId,
                'commercial.request_note_added',
                'service_request',
                (string) $requestId,
                'success',
                ['visibility' => 'internal']
            );

            return ['ok' => true, 'error' => null];
        } catch (Throwable) {
            return $this->error('commercial_operation_failed');
        }
    }

    /** @return array{ok: bool, error: ?string} */
    public function changeStatus(
        int $requestId,
        string $newStatus,
        string $actorKind,
        int $actorId,
        ?string $reason,
        ?string $resolutionNote,
        string $visibility = 'internal',
        ?int $organizationId = null
    ): array {
        $newStatus = ServiceRequestLifecycle::normalize($newStatus);
        if (!ServiceRequestLifecycle::isValid($newStatus)) {
            return $this->error('invalid_status');
        }
        if (!in_array($actorKind, ['customer', 'admin'], true)) {
            return $this->error('invalid_actor');
        }
        if (!in_array($visibility, ['internal', 'client_visible'], true)) {
            return $this->error('invalid_visibility');
        }

        $request = $actorKind === 'customer'
            ? $this->repository->findForOrganization($requestId, $organizationId ?? 0)
            : $this->repository->findById($requestId);
        if ($request === null) {
            return $this->error('request_not_found');
        }
        $fromStatus = (string) ($request['status'] ?? '');
        if (!ServiceRequestLifecycle::can($fromStatus, $newStatus)) {
            return $this->error('transition_not_allowed');
        }

        $reason = ServiceRequestLifecycle::normalizeNote($reason, 64);
        $resolutionNote = ServiceRequestLifecycle::normalizeNote($resolutionNote);
        $organizationId = (int) ($request['organization_id'] ?? 0);

        try {
            return $this->transaction(function () use (
                $requestId,
                $newStatus,
                $actorKind,
                $actorId,
                $fromStatus,
                $reason,
                $resolutionNote,
                $visibility,
                $organizationId
            ): array {
                $this->repository->updateStatus(
                    $requestId,
                    $newStatus,
                    $actorKind,
                    $actorId,
                    $reason,
                    $resolutionNote
                );
                $this->repository->recordEvent(
                    $requestId,
                    'status_changed',
                    $fromStatus,
                    $newStatus,
                    $visibility,
                    $reason,
                    $actorKind,
                    $actorId,
                    $resolutionNote
                );
                $this->audit->record(
                    $actorId,
                    $organizationId,
                    'commercial.request_status_changed',
                    'service_request',
                    (string) $requestId,
                    'success',
                    ['from' => $fromStatus, 'to' => $newStatus, 'actor_kind' => $actorKind]
                );

                return ['ok' => true, 'error' => null];
            });
        } catch (Throwable) {
            return $this->error('commercial_operation_failed');
        }
    }

    /**
     * Productos de Invoice Ninja indexados por product_key (solo lectura).
     *
     * Sin gateway o ante cualquier fallo devuelve una lista vacía: los ítems
     * quedan sin precio y la vista informa "precio a consultar".
     *
     * @return array<string, array<string, mixed>>
     */
    private function productsByKey(): array
    {
        if ($this->gateway === null) {
            return [];
        }

        try {
            return $this->gateway->productsByKey();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Agrega a cada servicio solicitado la descripción y el precio que informa
     * Invoice Ninja para su product_key, con coincidencia exacta. Lo que no
     * coincide queda sin datos: nunca se completa con valores propios.
     *
     * @param list<array<string, mixed>> $items
     * @param array<string, array<string, mixed>> $products
     * @return list<array<string, mixed>>
     */
    public static function attachProducts(array $items, array $products): array
    {
        foreach ($items as &$item) {
            $code = trim((string) ($item['code'] ?? ''));
            $product = $code !== '' && isset($products[$code]) ? $products[$code] : null;
            $matched = is_array($product);

            $item['product_matched'] = $matched;
            $item['product_notes'] = $matched ? trim((string) ($product['notes'] ?? '')) : '';
            $item['product_price'] = $matched ? ($product['price'] ?? null) : null;
            $item['product_currency'] = $matched ? ($product['currency'] ?? null) : null;
        }
        unset($item);

        return $items;
    }

    /** @return array<string, mixed> */
    private function error(string $code): array
    {
        return ['ok' => false, 'error' => $code, 'id' => null, 'reference' => null];
    }

    /** @return mixed */
    private function transaction(callable $operation): mixed
    {
        $connection = $this->repository->connection();
        $connection->beginTransaction();
        try {
            $result = $operation();
            $connection->commit();

            return $result;
        } catch (Throwable $exception) {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }
            throw $exception;
        }
    }
}
