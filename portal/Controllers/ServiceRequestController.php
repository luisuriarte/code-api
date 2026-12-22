<?php

declare(strict_types=1);

namespace OrigenSalud\Portal\Controllers;

use OrigenSalud\Portal\Services\Csrf;
use OrigenSalud\Portal\Services\InvoiceNinjaCatalogService;
use OrigenSalud\Portal\Services\ServiceRequestService;
use OrigenSalud\Portal\Services\Session;
use OrigenSalud\Portal\View;
use OrigenSalud\Web\I18n;

/**
 * Solicitud de Servicios pública: selección, resumen y envío.
 * No requiere cuenta y no crea accesos técnicos ni operaciones comerciales.
 */
final class ServiceRequestController
{
    public static function index(string $locale, string $currentPath): void
    {
        $t = static fn (string $key, array $parameters = []): string => trans($key, $parameters, $locale);
        $flash = Session::pull('service_request.flash');
        $catalogService = new InvoiceNinjaCatalogService();
        $products = $catalogService->products();
        $currencyInfo = $catalogService->currencyInfo();
        $baseCurrency = $currencyInfo['base_currency'];
        $displayCurrencies = $catalogService->availableDisplayCurrencies();

        $explicitCurrency = isset($_GET['currency']) && is_string($_GET['currency'])
            ? strtoupper(trim($_GET['currency']))
            : null;
        $cookieCurrency = isset($_COOKIE['origen_currency']) && is_string($_COOKIE['origen_currency'])
            ? strtoupper(trim($_COOKIE['origen_currency']))
            : null;

        $activeCurrency = $catalogService->resolvePreferredCurrency(
            $explicitCurrency ?? $cookieCurrency,
            $locale,
            isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) && is_string($_SERVER['HTTP_ACCEPT_LANGUAGE'])
                ? $_SERVER['HTTP_ACCEPT_LANGUAGE']
                : null
        );

        if ($explicitCurrency !== null && $activeCurrency === $explicitCurrency && !headers_sent()) {
            setcookie('origen_currency', $activeCurrency, [
                'expires' => time() + 86400 * 30,
                'path' => '/',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        $displayProducts = [];
        foreach ($products as $product) {
            $price = $product['price'];
            $currency = is_string($product['currency'] ?? null) ? (string) $product['currency'] : null;
            $displayPrice = $price;
            $displayCurrency = $currency;

            if ($price !== null && $currency !== null && $activeCurrency !== null && $currency !== $activeCurrency) {
                $converted = $catalogService->convertAmount((float) $price, $currency, $activeCurrency);
                if ($converted !== null) {
                    $displayPrice = $converted;
                    $displayCurrency = $activeCurrency;
                }
            }

            $product['display_price'] = $displayPrice;
            $product['display_currency'] = $displayCurrency;
            $displayProducts[] = $product;
        }

        View::render('service-request', [
            'pageTitle' => $t('service_request.title') . ' | Origen Salud',
            'pageDescription' => $t('service_request.lead'),
            'locale' => $locale,
            'currentPath' => $currentPath,
            'csrfToken' => Csrf::token(),
            'products' => $displayProducts,
            'catalogAvailable' => $catalogService->available() && $products !== [],
            'catalogTruncated' => $catalogService->catalogTruncated(),
            'activeCurrency' => $activeCurrency,
            'baseCurrency' => $baseCurrency,
            'displayCurrencies' => $displayCurrencies,
            'selection' => ServiceRequestService::selection(),
            'form' => is_array($flash) && isset($flash['fields']) && is_array($flash['fields'])
                ? $flash['fields']
                : [],
            'flash' => is_array($flash) ? $flash : null,
        ]);
    }

    public static function add(string $locale): void
    {
        $catalogService = new InvoiceNinjaCatalogService();
        $products = $catalogService->products();
        $id = isset($_POST['product_id']) && is_string($_POST['product_id'])
            ? $_POST['product_id']
            : '';
        $quantity = filter_var(
            isset($_POST['quantity']) ? (string) $_POST['quantity'] : '1',
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 20]]
        );
        $quantity = $quantity === false ? 1 : (int) $quantity;

        if (Csrf::valid(isset($_POST[Csrf::FIELD]) && is_string($_POST[Csrf::FIELD]) ? $_POST[Csrf::FIELD] : null)
            && isset($products[$id])) {
            ServiceRequestService::addToSelection($id, $quantity);
        }

        self::redirect($locale);
    }

    public static function remove(string $locale): void
    {
        $id = isset($_POST['product_id']) && is_string($_POST['product_id'])
            ? $_POST['product_id']
            : '';

        if (Csrf::valid(isset($_POST[Csrf::FIELD]) && is_string($_POST[Csrf::FIELD]) ? $_POST[Csrf::FIELD] : null)
            && $id !== '') {
            ServiceRequestService::removeFromSelection($id);
        }

        self::redirect($locale);
    }

    public static function decrement(string $locale): void
    {
        $id = isset($_POST['product_id']) && is_string($_POST['product_id'])
            ? $_POST['product_id']
            : '';

        if (Csrf::valid(isset($_POST[Csrf::FIELD]) && is_string($_POST[Csrf::FIELD]) ? $_POST[Csrf::FIELD] : null)
            && $id !== '') {
            ServiceRequestService::removeOneFromSelection($id);
        }

        self::redirect($locale);
    }

    public static function send(string $locale): void
    {
        $result = ServiceRequestService::submit($_POST, $locale);

        Session::set('service_request.flash', [
            'ok' => $result['ok'],
            'error' => $result['error'],
            'reference' => $result['reference'],
            'fields' => $result['fields'],
            'notification' => $result['notification'],
            'demo_issued' => $result['demo_issued'],
        ]);

        self::redirect($locale, $result['ok'] ? '?sent=1' : '?error=1');
    }

    private static function redirect(string $locale, string $query = ''): void
    {
        header('Location: ' . I18n::localizedPath($locale, '/solicitud') . $query, true, 303);
        exit;
    }
}
