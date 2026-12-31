<?php

declare(strict_types=1);

namespace OrigenSalud\CustomerPortal\Controllers;

use OrigenSalud\Commercial\InvoiceNinjaGateway;
use OrigenSalud\CustomerPortal\Config;
use OrigenSalud\CustomerPortal\I18n\CustomerI18n;
use OrigenSalud\CustomerPortal\Repositories\InvoiceNinjaLinkRepository;
use OrigenSalud\CustomerPortal\Services\AccessControl;
use OrigenSalud\CustomerPortal\Services\Http;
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
        $access = self::resolvePortalAccess($context);

        View::render('billing', [
            'title' => CustomerI18n::t('customer.billing.title'),
            'user' => $context['user'],
            'organization' => $context['organization'],
            'billing_url' => $access['url'],
            'billing_requires_password' => $access['password_required'],
        ]);
    }

    /**
     * Acceso directo desde el menú: redirige al portal externo con el enlace
     * de sesión del contacto. Si no hay enlace directo o la empresa exige
     * contraseña, abre la página interna para mostrar el aviso correspondiente.
     */
    public static function open(): void
    {
        $context = AccessControl::requireOrganization();
        $access = self::resolvePortalAccess($context);

        header('Cache-Control: no-store, no-cache, must-revalidate');

        if ($access['direct']
            && $access['url'] !== null
            && str_starts_with($access['url'], 'https://')
        ) {
            Http::redirect($access['url']);
        }

        Http::redirect(CustomerI18n::locale() . '/billing');
    }

    /**
     * @param array<string, mixed> $context
     * @return array{url: string|null, password_required: bool, direct: bool}
     */
    private static function resolvePortalAccess(array $context): array
    {
        $billingUrl = Config::billingPortalUrl();
        if ($billingUrl !== null) {
            $billingUrl = self::normalizeInPortalUrl($billingUrl);
        }
        $requiresPassword = false;
        $direct = false;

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
                    $requiresPassword = $access['password_required'] === true;
                    if (!$requiresPassword && $access['url'] !== null) {
                        $billingUrl = $access['url'];
                        $direct = true;
                    }
                }
            } catch (\Throwable) {
                // Fallback seguro a la URL general configurada.
            }
        }

        return [
            'url' => $billingUrl,
            'password_required' => $requiresPassword,
            'direct' => $direct,
        ];
    }

    /**
     * Si la URL configurada apunta al host de Invoice Ninja pero no al portal
     * del cliente (/client...), la normaliza para no abrir el escritorio del
     * personal (/dashboard) cuando no hay magic link disponible.
     */
    private static function normalizeInPortalUrl(string $url): string
    {
        $inBaseUrl = rtrim((string) Config::invoiceNinja()['base_url'], '/');
        $inHost = strtolower((string) parse_url($inBaseUrl, PHP_URL_HOST));
        $urlHost = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = (string) parse_url($url, PHP_URL_PATH);

        if ($inHost !== '' && $urlHost === $inHost
            && ($path === '' || $path === '/' || !str_starts_with($path, '/client'))
        ) {
            return $inBaseUrl . '/client';
        }

        return $url;
    }
}
