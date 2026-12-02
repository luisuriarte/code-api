<?php

declare(strict_types=1);

namespace OrigenSalud\Commercial;

use Throwable;

/** Casos de uso de Fase 1: correspondencia, vinculación y resolución humana. */
final class CommercialLinkService
{
    private CommercialLinkRepository $repository;
    private InvoiceNinjaGateway $gateway;
    private CommercialAudit $audit;
    private ?InvoiceNinjaClientProvisioner $provisioner;

    public function __construct(
        ?CommercialLinkRepository $repository = null,
        ?InvoiceNinjaGateway $gateway = null,
        ?CommercialAudit $audit = null,
        ?InvoiceNinjaClientProvisioner $provisioner = null
    ) {
        $this->repository = $repository ?? new CommercialLinkRepository();
        $this->gateway = $gateway ?? new InvoiceNinjaGateway();
        $this->audit = $audit ?? new CommercialAudit($this->repository->connection());
        $this->provisioner = $provisioner;
    }

    /** @return list<array<string, mixed>> */
    public function searchOrganizations(string $query): array
    {
        $query = trim($query);
        if ($query === '' || mb_strlen($query) > 120) {
            return [];
        }

        return $this->repository->searchOrganizations($query);
    }

    /** @return array<string, mixed>|null */
    public function organization(int $organizationId): ?array
    {
        return $this->repository->findOrganization($organizationId);
    }

    /**
     * Actualiza la clave fiscal con tipo explícito: cuit, cuil, foreign o
     * unverified. Nunca deduce un CUIT del correo ni vincula automáticamente.
     *
     * @return array{ok: bool, error: ?string, canonical: ?string}
     */
    public function updateTaxId(
        int $organizationId,
        string $rawTaxId,
        string $kind,
        int $adminUserId,
        string $reason
    ): array {
        if ($this->repository->findOrganization($organizationId) === null) {
            return $this->error('organization_not_found');
        }
        if (mb_strlen(trim($reason)) < 4) {
            return $this->error('reason_required');
        }

        $kind = strtolower(trim($kind));
        if ($kind !== '' && !Cuit::isValidKind($kind)) {
            return $this->error('invalid_tax_id_kind');
        }

        $rawTaxId = trim($rawTaxId);
        if ($rawTaxId === '') {
            $normalized = '';
            $canonical = null;
            $verified = false;
            $kind = 'unverified';
        } elseif (Cuit::isCuitLike($rawTaxId)) {
            $canonical = Cuit::canonical($rawTaxId);
            if ($canonical === null) {
                return $this->error('invalid_cuit');
            }
            $detected = Cuit::kind($rawTaxId);
            if ($detected === null) {
                return $this->error('invalid_tax_id_kind');
            }
            if ($kind === '') {
                $kind = $detected;
            }
            if ($kind !== $detected) {
                return $this->error('invalid_tax_id_kind');
            }
            $normalized = $canonical;
            $verified = true;
        } else {
            if ($kind === '') {
                $kind = 'unverified';
            }
            if (in_array($kind, ['cuit', 'cuil'], true)) {
                return $this->error('invalid_tax_id_kind');
            }
            $canonical = null;
            $normalized = Cuit::normalize($rawTaxId);
            if ($normalized === '') {
                return $this->error('invalid_tax_id');
            }
            $verified = false;
        }

        $taxKey = $canonical ?? $normalized;
        if ($taxKey !== '' && $this->repository->findOrganizationByTaxKey($taxKey, $organizationId, $kind) !== null) {
            return $this->error('duplicate_tax_id');
        }

        try {
            return $this->transaction(function () use (
                $organizationId,
                $normalized,
                $canonical,
                $kind,
                $verified,
                $adminUserId,
                $reason
            ): array {
                $this->repository->updateOrganizationTaxId(
                    $organizationId,
                    $normalized,
                    $canonical,
                    $kind,
                    $verified
                );
                $this->repository->recordEvent(
                    $organizationId,
                    null,
                    'tax_id_updated',
                    null,
                    $canonical,
                    'admin',
                    $adminUserId,
                    'success',
                    ['reason' => mb_substr($reason, 0, 300), 'verified' => $verified, 'kind' => $kind]
                );
                $this->audit->record(
                    $adminUserId,
                    $organizationId,
                    'commercial.tax_id_updated',
                    'organization',
                    (string) $organizationId,
                    'success',
                    ['reason' => mb_substr($reason, 0, 300), 'canonical' => $canonical, 'kind' => $kind]
                );

                return ['ok' => true, 'error' => null, 'canonical' => $canonical];
            });
        } catch (Throwable) {
            return $this->error('commercial_operation_failed');
        }
    }

    /**
     * Búsqueda de solo lectura. Nunca vincula automáticamente: el operador decide.
     *
     * @param array{tax_id?: string, legal_name?: string, email?: list<string>} $criteria
     * @return array<string, mixed>
     */
    public function searchClients(int $organizationId, array $criteria, int $adminUserId): array
    {
        if ($this->repository->findOrganization($organizationId) === null) {
            return $this->error('organization_not_found');
        }

        $taxId = trim((string) ($criteria['tax_id'] ?? ''));
        if (Cuit::isCuitLike($taxId) && !Cuit::isValid($taxId)) {
            return $this->error('invalid_cuit');
        }

        $searchCriteria = [
            'tax_id' => $taxId,
            'legal_name' => trim((string) ($criteria['legal_name'] ?? '')),
            'email' => $criteria['email'] ?? [],
        ];
        $number = trim((string) ($criteria['number'] ?? ''));
        if ($number !== '') {
            if (mb_strlen($number) > 64) {
                return $this->error('invalid_number');
            }
            $searchCriteria['number'] = $number;
        }

        $result = $this->gateway->search($searchCriteria);
        $result['review_id'] = null;

        try {
            return $this->transaction(function () use ($organizationId, $result, $adminUserId): array {
                $this->repository->recordEvent(
                    $organizationId,
                    null,
                    'search',
                    null,
                    null,
                    'admin',
                    $adminUserId,
                    $result['status'] === 'error' ? 'failure' : 'success',
                    ['reason' => $result['reason'], 'mode' => $this->gateway->mode()]
                );
                $this->audit->record(
                    $adminUserId,
                    $organizationId,
                    'commercial.client_search',
                    'invoice_ninja_client',
                    null,
                    $result['status'] === 'error' ? 'failure' : 'success',
                    ['reason' => $result['reason'], 'matches' => count($result['candidates'])]
                );

                if ($result['status'] === 'needs_review') {
                    $candidates = [];
                    $rank = 1;
                    foreach ($result['candidates'] as $candidate) {
                        $candidates[] = [
                            'client_id' => (string) ($candidate['client_id'] ?? ''),
                            'contact_id' => null,
                            'reason' => $this->reviewReason((string) ($candidate['matched_by'] ?? 'manual')),
                            'rank' => $rank++,
                        ];
                    }
                    $review = $this->repository->createReview(
                        $organizationId,
                        count($candidates) === 1 ? $candidates[0]['client_id'] : null,
                        $candidates[0]['reason'] ?? 'manual',
                        $adminUserId,
                        $candidates
                    );
                    $result['review_id'] = is_array($review) ? (int) ($review['id'] ?? 0) : null;
                    $this->repository->recordEvent(
                        $organizationId,
                        null,
                        'review_requested',
                        null,
                        null,
                        'admin',
                        $adminUserId,
                        'success',
                        ['review_id' => $result['review_id'], 'reason' => $result['reason']]
                    );
                }

                return $result;
            });
        } catch (Throwable) {
            return $this->error('commercial_operation_failed');
        }
    }

    /** @return array{ok: bool, error: ?string, link_id: ?int} */
    public function link(
        int $organizationId,
        string $clientId,
        string $matchedBy,
        string $confidence,
        int $adminUserId,
        string $reason
    ): array {
        if ($this->repository->findOrganization($organizationId) === null) {
            return $this->error('organization_not_found');
        }
        if (preg_match('/^[A-Za-z0-9_-]{1,64}$/', $clientId) !== 1) {
            return $this->error('invalid_client_reference');
        }
        if (!in_array($matchedBy, ['tax_id', 'legal_name', 'contact', 'manual'], true)) {
            return $this->error('invalid_match_criteria');
        }
        if (!in_array($confidence, ['exact', 'probable', 'manual'], true)) {
            return $this->error('invalid_confidence');
        }
        if (mb_strlen(trim($reason)) < 4) {
            return $this->error('reason_required');
        }

        $existing = $this->repository->findLink($organizationId);
        if (is_array($existing) && ($existing['status'] ?? '') === 'active') {
            return $this->error('organization_already_linked');
        }
        $conflict = $this->repository->findActiveLinkByClient($clientId);
        if (is_array($conflict) && (int) ($conflict['organization_id'] ?? 0) !== $organizationId) {
            return $this->error('client_already_linked');
        }

        try {
            return $this->transaction(function () use (
                $organizationId,
                $clientId,
                $matchedBy,
                $confidence,
                $adminUserId,
                $reason,
                $existing
            ): array {
                $link = $this->repository->createLink(
                    $organizationId,
                    $clientId,
                    $matchedBy,
                    $confidence,
                    $adminUserId
                );
                $linkId = is_array($link) ? (int) ($link['id'] ?? 0) : 0;
                $from = is_array($existing) ? (string) ($existing['invoice_ninja_client_id'] ?? '') : null;
                $this->repository->recordEvent(
                    $organizationId,
                    $linkId > 0 ? $linkId : null,
                    'link_created',
                    $from,
                    $clientId,
                    'admin',
                    $adminUserId,
                    'success',
                    ['reason' => mb_substr($reason, 0, 300), 'matched_by' => $matchedBy]
                );
                $this->audit->record(
                    $adminUserId,
                    $organizationId,
                    'commercial.link_created',
                    'invoice_ninja_client_link',
                    $clientId,
                    'success',
                    ['reason' => mb_substr($reason, 0, 300), 'confidence' => $confidence]
                );

                return ['ok' => true, 'error' => null, 'link_id' => $linkId > 0 ? $linkId : null];
            });
        } catch (Throwable) {
            return $this->error('commercial_operation_failed');
        }
    }

    /**
     * I1: alta idempotente del cliente comercial en Invoice Ninja después de
     * aprobar una solicitud de servicios.
     *
     * Solo identificadores opacos. Con `INVOICE_NINJA_WRITE_ENABLED` apagado
     * (valor por defecto) no se escribe nada: ni en Invoice Ninja ni en el
     * vínculo.
     *
     * @return array{ok: bool, error: ?string, action: string, client_id: ?string}
     */
    public function ensureClientForOrganization(int $organizationId, int $adminUserId): array
    {
        $organization = $this->repository->findOrganization($organizationId);
        if ($organization === null) {
            return $this->ensureOutcome(false, 'organization_not_found', 'skipped', null);
        }

        $existing = $this->repository->findLink($organizationId);
        if (is_array($existing) && ($existing['status'] ?? '') === 'active') {
            return $this->ensureOutcome(
                true,
                null,
                'already_linked',
                (string) ($existing['invoice_ninja_client_id'] ?? '')
            );
        }

        $taxId = trim((string) ($organization['tax_id_cuit'] ?? ''));
        if ($taxId === '') {
            $taxId = trim((string) ($organization['tax_id_normalized'] ?? ''));
        }
        $legalName = trim((string) ($organization['legal_name'] ?? ''));
        if ($legalName === '') {
            $legalName = trim((string) ($organization['display_name'] ?? ''));
        }

        $provisioner = $this->provisioner ??= InvoiceNinjaClientProvisioner::fromConfig();
        $result = $provisioner->ensureClient(['tax_id' => $taxId, 'legal_name' => $legalName]);

        if ($result['action'] === 'linked' || $result['action'] === 'created') {
            return $this->persistEnsuredClient($organizationId, $adminUserId, $existing, $result);
        }

        if ($result['action'] === 'skipped') {
            return $this->ensureOutcome(false, 'write_disabled', 'skipped', null);
        }

        if ($result['action'] === 'needs_review') {
            // Ambigüedad: no se crea ni se vincula; queda registrada para
            // resolución humana desde el panel comercial.
            try {
                $this->transaction(function () use ($organizationId, $adminUserId, $result): void {
                    $this->repository->recordEvent(
                        $organizationId,
                        null,
                        'conflict',
                        null,
                        null,
                        'admin',
                        $adminUserId,
                        'denied',
                        [
                            'reason' => (string) $result['reason'],
                            'action' => 'needs_review',
                            'source' => 'service_request_approval',
                        ]
                    );
                    $this->audit->record(
                        $adminUserId,
                        $organizationId,
                        'commercial.invoice_ninja_client_ensured',
                        'invoice_ninja_client',
                        null,
                        'denied',
                        ['reason' => (string) $result['reason'], 'action' => 'needs_review']
                    );
                });
            } catch (Throwable) {
                return $this->ensureOutcome(false, 'commercial_operation_failed', 'error', null);
            }

            return $this->ensureOutcome(true, null, 'needs_review', null);
        }

        // Fallo de transporte u otra anomalía: sin escritura, solo auditoría.
        try {
            $this->audit->record(
                $adminUserId,
                $organizationId,
                'commercial.invoice_ninja_client_ensured',
                'invoice_ninja_client',
                null,
                'failure',
                ['reason' => (string) $result['reason'], 'action' => 'error']
            );
        } catch (Throwable) {
            // La auditoría no debe enmascarar el resultado original.
        }

        return $this->ensureOutcome(false, (string) $result['reason'], 'error', null);
    }

    /** @return array{ok: bool, error: ?string} */
    public function unlink(int $linkId, int $organizationId, int $adminUserId, string $reason): array
    {
        $link = $this->repository->findLinkById($linkId);
        if ($link === null || ($link['status'] ?? '') !== 'active') {
            return $this->error('link_not_found');
        }
        if ((int) ($link['organization_id'] ?? 0) !== $organizationId) {
            return $this->error('link_not_found');
        }
        if (mb_strlen(trim($reason)) < 4) {
            return $this->error('reason_required');
        }
        $organizationId = (int) ($link['organization_id'] ?? 0);

        try {
            return $this->transaction(function () use ($link, $organizationId, $linkId, $adminUserId, $reason): array {
                $this->repository->deactivateLink($linkId, $adminUserId, $reason);
                $this->repository->recordEvent(
                    $organizationId,
                    $linkId,
                    'unlinked',
                    (string) ($link['invoice_ninja_client_id'] ?? ''),
                    null,
                    'admin',
                    $adminUserId,
                    'success',
                    ['reason' => mb_substr($reason, 0, 300)]
                );
                $this->audit->record(
                    $adminUserId,
                    $organizationId,
                    'commercial.link_unlinked',
                    'invoice_ninja_client_link',
                    (string) $linkId,
                    'success',
                    ['reason' => mb_substr($reason, 0, 300)]
                );

                return ['ok' => true, 'error' => null];
            });
        } catch (Throwable) {
            return $this->error('commercial_operation_failed');
        }
    }

    /** @return array{ok: bool, error: ?string} */
    public function resolveReview(
        int $reviewId,
        string $decision,
        string $clientId,
        int $adminUserId,
        string $note
    ): array {
        if (!in_array($decision, ['approved', 'rejected', 'discarded'], true)) {
            return $this->error('invalid_decision');
        }
        $review = $this->repository->findReview($reviewId);
        if ($review === null || ($review['status'] ?? '') !== 'pending') {
            return $this->error('review_not_found');
        }
        $organizationId = (int) ($review['organization_id'] ?? 0);
        $existing = $this->repository->findLink($organizationId);
        if (is_array($existing) && ($existing['status'] ?? '') === 'active') {
            return $this->error('organization_already_linked');
        }

        if ($decision === 'approved') {
            if (preg_match('/^[A-Za-z0-9_-]{1,64}$/', $clientId) !== 1) {
                return $this->error('invalid_client_reference');
            }
            $conflict = $this->repository->findActiveLinkByClient($clientId);
            if (is_array($conflict) && (int) ($conflict['organization_id'] ?? 0) !== $organizationId) {
                return $this->error('client_already_linked');
            }
        }

        try {
            return $this->transaction(function () use (
                $reviewId,
                $decision,
                $clientId,
                $adminUserId,
                $note,
                $organizationId,
                $review
            ): array {
                $resolved = $this->repository->resolveReview(
                    $reviewId,
                    $decision,
                    $adminUserId,
                    $note === '' ? null : mb_substr($note, 0, 1000)
                );
                if ($resolved === null) {
                    return $this->error('review_not_found');
                }

                $linkId = null;
                if ($decision === 'approved') {
                    $reason = (string) ($review['match_reason'] ?? 'manual');
                    $matchedBy = match ($reason) {
                        'tax_id', 'legal_name', 'existing_link' => $reason,
                        'contact_email' => 'contact',
                        default => 'manual',
                    };
                    $link = $this->repository->createLink(
                        $organizationId,
                        $clientId,
                        $matchedBy,
                        'manual',
                        $adminUserId,
                        $reviewId
                    );
                    $linkId = is_array($link) ? (int) ($link['id'] ?? 0) : null;
                }

                $this->repository->recordEvent(
                    $organizationId,
                    $linkId,
                    $decision === 'approved' ? 'linked_from_review' : 'review_resolved',
                    (string) ($review['candidate_client_id'] ?? ''),
                    $decision === 'approved' ? $clientId : null,
                    'admin',
                    $adminUserId,
                    $decision === 'approved' ? 'success' : 'denied',
                    ['review_id' => $reviewId, 'decision' => $decision]
                );
                $this->audit->record(
                    $adminUserId,
                    $organizationId,
                    'commercial.review_resolved',
                    'invoice_ninja_duplicate_review',
                    (string) $reviewId,
                    $decision === 'approved' ? 'success' : 'denied',
                    ['decision' => $decision]
                );

                return ['ok' => true, 'error' => null, 'link_id' => $linkId];
            });
        } catch (Throwable) {
            return $this->error('commercial_operation_failed');
        }
    }

    /** @return list<array<string, mixed>> */
    public function history(int $organizationId): array
    {
        return $this->repository->history($organizationId);
    }

    /** @return list<array<string, mixed>> */
    public function auditHistory(int $organizationId): array
    {
        return $this->repository->adminAudit($organizationId);
    }

    /** @return list<array<string, mixed>> */
    public function pendingReviews(): array
    {
        return $this->repository->pendingReviews();
    }

    /** @return list<array<string, mixed>> */
    public function reviewCandidates(int $reviewId): array
    {
        return $this->repository->reviewCandidates($reviewId);
    }

    /** @return array<string, mixed>|null */
    public function review(int $reviewId): ?array
    {
        return $this->repository->findReview($reviewId);
    }

    public function mode(): string
    {
        return $this->gateway->mode();
    }

    /**
     * Vincula el cliente devuelto por Invoice Ninja con auditoría de I1.
     *
     * @param array<string, mixed>|null $existing
     * @param array{status: string, reason: string, action: string, client_id: ?string, matched_by: string} $result
     * @return array{ok: bool, error: ?string, action: string, client_id: ?string}
     */
    private function persistEnsuredClient(
        int $organizationId,
        int $adminUserId,
        ?array $existing,
        array $result
    ): array {
        $clientId = (string) ($result['client_id'] ?? '');
        $matchedBy = in_array((string) ($result['matched_by'] ?? ''), ['tax_id', 'legal_name', 'contact'], true)
            ? (string) $result['matched_by']
            : 'legal_name';
        $action = (string) $result['action'];

        try {
            return $this->transaction(function () use (
                $organizationId,
                $adminUserId,
                $existing,
                $result,
                $clientId,
                $matchedBy,
                $action
            ): array {
                $link = $this->repository->createLink(
                    $organizationId,
                    $clientId,
                    $matchedBy,
                    'exact',
                    $adminUserId,
                    null,
                    'Alta automática auditada tras la aprobación de la solicitud.'
                );
                $linkId = is_array($link) ? (int) ($link['id'] ?? 0) : 0;
                $from = is_array($existing) ? trim((string) ($existing['invoice_ninja_client_id'] ?? '')) : '';
                $this->repository->recordEvent(
                    $organizationId,
                    $linkId > 0 ? $linkId : null,
                    'link_created',
                    $from !== '' ? $from : null,
                    $clientId,
                    'admin',
                    $adminUserId,
                    'success',
                    [
                        'reason' => 'service_request_approval',
                        'action' => $action,
                        'matched_by' => $matchedBy,
                    ]
                );
                $this->audit->record(
                    $adminUserId,
                    $organizationId,
                    'commercial.invoice_ninja_client_ensured',
                    'invoice_ninja_client_link',
                    $clientId,
                    'success',
                    ['action' => $action, 'matched_by' => $matchedBy]
                );

                return $this->ensureOutcome(true, null, $action, $clientId);
            });
        } catch (Throwable) {
            return $this->ensureOutcome(false, 'commercial_operation_failed', 'error', null);
        }
    }

    /**
     * @return array{ok: bool, error: ?string, action: string, client_id: ?string}
     */
    private function ensureOutcome(bool $ok, ?string $error, string $action, ?string $clientId): array
    {
        return ['ok' => $ok, 'error' => $error, 'action' => $action, 'client_id' => $clientId];
    }

    /** @return array<string, mixed> */
    private function error(string $code): array
    {
        return [
            'ok' => false,
            'error' => $code,
            'status' => 'error',
            'reason' => $code,
            'candidates' => [],
            'canonical' => null,
            'link_id' => null,
            'review_id' => null,
        ];
    }

    private function reviewReason(string $matchedBy): string
    {
        return match ($matchedBy) {
            'tax_id' => 'tax_id',
            'legal_name' => 'legal_name',
            'contact' => 'contact_email',
            default => 'manual',
        };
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
