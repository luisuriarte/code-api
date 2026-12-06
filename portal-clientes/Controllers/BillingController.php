<?php

declare(strict_types=1);

namespace OrigenSalud\CustomerPortal\Controllers;

use OrigenSalud\Commercial\InvoiceNinjaGateway;
use OrigenSalud\CustomerPortal\Config;
use OrigenSalud\CustomerPortal\I18n\CustomerI18n;
use OrigenSalud\CustomerPortal\Repositories\InvoiceNinjaLinkRepository;
use OrigenSalud\CustomerPortal\Services\AccessControl;
use OrigenSalud\CustomerPortal\View;

/**
 * Etapa 9: enlace al portal nativo de facturación.
 *
 * Si la organización está vinculada a Invoice Ninja, obtiene el enlace directo
 * (magic link por contact_key) mediante GET /clients/{id}. Si no está vinculada
 * o no responde, usa la URL general del entorno.
 */
final class BillingController
{
    public static function index(): void
    {
        $context = AccessControl::requireOrganization();
        $billingUrl = Config::billingPortalUrl();
        $billingRequiresPassword = false;

        if ($billingUrl !== null) {
            try {
                $link = InvoiceNinjaLinkRepository::findLink((int) ($context['organization']['id'] ?? 0));
                if (is_array($link)
                    && ($link['status'] ?? '') === 'active'
                    && is_string($link['invoice_ninja_client_id'] ?? null)
                    && $link['invoice_ninja_client_id'] !== ''
                ) {
                    $access = (new InvoiceNinjaGateway())->clientPortalAccess(
                        (string) $link['invoice_ninja_client_id'],
                        isset($context['user']['email']) ? (string) $context['user']['email'] : null,
                        (string) Config::invoiceNinja()['base_url']
                    );
                    $billingRequiresPassword = $access['password_required'] === true;
                    if (!$billingRequiresPassword && $access['url'] !== null) {
                        $billingUrl = $access['url'];
                    }
                }
            } catch (\Throwable) {
                // Fallback seguro a la URL general configurada.
            }
        }

        View::render('billing', [
            'title' => CustomerI18n::t('customer.billing.title'),
            'user' => $context['user'],
            'organization' => $context['organization'],
            'billing_url' => $billingUrl,
            'billing_requires_password' => $billingRequiresPassword,
        ]);
    }
}
