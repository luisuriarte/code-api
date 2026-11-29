<?php

declare(strict_types=1);

namespace OrigenSalud\CustomerPortal\Services;

use OrigenSalud\Commercial\InvoiceNinjaGateway;
use OrigenSalud\CustomerPortal\Services\InvoiceNinja\InvoiceNinjaTransport;

/**
 * Compatibilidad de solo lectura con Invoice Ninja (Etapa 6).
 *
 * La búsqueda y la vinculación definitiva viven en la capa comercial compartida.
 * Este facade conserva la firma histórica para no romper llamadas internas, pero no
 * crea vínculos ni resuelve revisiones: eso solo lo hace /admin de forma
 * explícita, auditada y con permiso. Invoice Ninja nunca se modifica.
 */
final class InvoiceNinjaService
{
    private InvoiceNinjaGateway $gateway;

    public function __construct(?InvoiceNinjaTransport $transport = null)
    {
        $this->gateway = new InvoiceNinjaGateway($transport);
    }

    public function mode(): string
    {
        return $this->gateway->mode();
    }

    /**
     * Solo clasifica candidatos. Nunca vincula ni crea revisiones.
     *
     * @param list<string> $contactEmails
     * @return array{
     *     status: string,
     *     candidates: list<array<string, mixed>>,
     *     reason: ?string,
     *     review_id: ?int,
     *     link_id: ?int
     * }
     */
    public function findMatches(
        int $organizationId,
        string $taxIdNormalized,
        string $legalName,
        array $contactEmails,
        ?int $actorUserId = null
    ): array {
        unset($organizationId, $actorUserId);

        $result = $this->gateway->search([
            'tax_id' => $taxIdNormalized,
            'legal_name' => $legalName,
            'email' => $contactEmails,
        ]);

        return [
            'status' => $result['status'],
            'candidates' => $result['candidates'],
            'reason' => $result['reason'],
            'review_id' => null,
            'link_id' => null,
        ];
    }

    /**
     * Clasificación pura, sin red ni base. El correo nunca basta por sí solo.
     *
     * @param array<string, array<string, mixed>> $candidates
     * @param list<string> $criteriaUsed
     * @return array{status: string, reason: string}
     */
    public static function classify(array $candidates, array $criteriaUsed): array
    {
        $result = InvoiceNinjaGateway::classify($candidates, array_values(array_unique($criteriaUsed)));

        return ['status' => $result['status'], 'reason' => $result['reason']];
    }

    /**
     * Operación retirada: la resolución humana se hace desde /admin con
     * CommercialLinkService::resolveReview() y actor administrativo.
     */
    public function resolveReview(
        int $reviewId,
        string $decision,
        ?int $reviewerUserId,
        ?string $note
    ): ?array {
        unset($reviewId, $decision, $reviewerUserId, $note);

        return null;
    }
}
