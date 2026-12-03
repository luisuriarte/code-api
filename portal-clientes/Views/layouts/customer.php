<?php

declare(strict_types=1);

use OrigenSalud\CustomerPortal\Config;
use OrigenSalud\CustomerPortal\I18n\CustomerI18n;
use OrigenSalud\CustomerPortal\Services\AccessControl;
use OrigenSalud\CustomerPortal\Services\CustomerSession;

/**
 * @var string $title
 * @var string $locale
 * @var string $baseUrl
 * @var string $content
 * @var callable $t
 * @var array<string, mixed>|null $flash
 */

$assetRoot = dirname(__DIR__, 3) . '/web';
$assetSrc = $assetRoot . '/assets/css/public.css';
$assetHref = '/assets/css/public.css';
if (is_file($assetSrc)) {
    $assetHref .= '?v=' . @filemtime($assetSrc);
}

$rawPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$rawPath = is_string($rawPath) && $rawPath !== '' ? $rawPath : '/portal-clientes/';
$basePath = preg_replace('#^/portal-clientes/(?:es-AR|en|pt-BR)(?:/|$)#', '/portal-clientes/', $rawPath);
$basePath = is_string($basePath) && $basePath !== '' ? $basePath : '/portal-clientes/';
$suffix = str_starts_with($basePath, '/portal-clientes')
    ? substr($basePath, strlen('/portal-clientes'))
    : $basePath;

$isAuthenticated = CustomerSession::get('customer_user_id') !== null;
$canCredentials = $isAuthenticated && AccessControl::can('credential.read');
$home = $baseUrl . '/' . $locale . '/';

// Banderas rectangulares, iguales a las del panel de gestión (/admin/login).
// Inline para no depender de emoji (Windows no los renderiza) ni de CDN.
$flags = [
    'es-AR' => '<svg viewBox="0 0 24 16" class="h-full w-full" aria-hidden="true">'
        . '<rect width="24" height="16" fill="#74ACDF"/>'
        . '<rect y="5.3" width="24" height="5.4" fill="#FFFFFF"/>'
        . '<circle cx="12" cy="8" r="2" fill="#F6B40E"/>'
        . '</svg>',
    'en' => '<svg viewBox="0 0 24 16" class="h-full w-full" aria-hidden="true">'
        . '<rect width="24" height="16" fill="#FFFFFF"/>'
        . '<rect y="0" width="24" height="1.23" fill="#B22234"/>'
        . '<rect y="2.46" width="24" height="1.23" fill="#B22234"/>'
        . '<rect y="4.92" width="24" height="1.23" fill="#B22234"/>'
        . '<rect y="7.38" width="24" height="1.23" fill="#B22234"/>'
        . '<rect y="9.84" width="24" height="1.23" fill="#B22234"/>'
        . '<rect y="12.30" width="24" height="1.23" fill="#B22234"/>'
        . '<rect y="14.76" width="24" height="1.23" fill="#B22234"/>'
        . '<rect width="10" height="8.62" fill="#3C3B6E"/>'
        . '<g fill="#FFFFFF"><circle cx="2" cy="2" r="0.55"/><circle cx="5" cy="2" r="0.55"/><circle cx="8" cy="2" r="0.55"/><circle cx="3.5" cy="4.3" r="0.55"/><circle cx="6.5" cy="4.3" r="0.55"/><circle cx="2" cy="6.6" r="0.55"/><circle cx="5" cy="6.6" r="0.55"/><circle cx="8" cy="6.6" r="0.55"/></g>'
        . '</svg>',
    'pt-BR' => '<svg viewBox="0 0 24 16" class="h-full w-full" aria-hidden="true">'
        . '<rect width="24" height="16" fill="#009B3A"/>'
        . '<polygon points="12,1.6 22.4,8 12,14.4 1.6,8" fill="#FEDF00"/>'
        . '<circle cx="12" cy="8" r="3.1" fill="#002776"/>'
        . '<path d="M9.3 6.6 Q12 8.5 14.7 6.6" fill="none" stroke="#FFFFFF" stroke-width="0.55"/>'
        . '</svg>',
];
$languageFlag = static fn (string $code): string => '<span class="inline-flex h-4 w-6 shrink-0 overflow-hidden rounded-[3px] ring-1 ring-inset ring-black/10">'
    . ($flags[$code] ?? '')
    . '</span>';

$navItems = [
    ['href' => $home, 'key' => 'customer.nav.home', 'icon' => '<path d="M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z"/>'],
    ['href' => $baseUrl . '/' . $locale . '/organizations', 'key' => 'customer.nav.organizations', 'icon' => '<path d="M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16M8 7h2M8 11h2M8 15h2M16 9h2a2 2 0 0 1 2 2v10"/>'],
    ['href' => $baseUrl . '/' . $locale . '/members', 'key' => 'customer.nav.members', 'icon' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>'],
    ['href' => $baseUrl . '/' . $locale . '/servicios', 'key' => 'customer.nav.services', 'icon' => '<path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z"/>'],
    ['href' => $baseUrl . '/' . $locale . '/api', 'key' => 'customer.nav.api', 'icon' => '<path d="M8 9 3 12l5 3M16 9l5 3-5 3M14 4l-4 16"/>'],
    ['href' => $baseUrl . '/' . $locale . '/credentials', 'key' => 'customer.nav.credentials', 'icon' => '<circle cx="8" cy="15" r="4"/><path d="M11 12V5a3 3 0 0 1 6 0v3M17 8h3v3h-3"/>'],
    ['href' => $baseUrl . '/' . $locale . '/documentation', 'key' => 'customer.nav.documentation', 'icon' => '<path d="M4 5a2 2 0 0 1 2-2h12v18H6a2 2 0 0 1-2-2zM8 7h8M8 11h8M8 15h5"/>'],
    ['href' => $baseUrl . '/' . $locale . '/support', 'key' => 'customer.nav.support', 'icon' => '<path d="M12 3a6 6 0 0 0-6 6v5l-2 3h16l-2-3V9a6 6 0 0 0-6-6zM10 21h4"/>'],
    ['href' => $baseUrl . '/' . $locale . '/billing', 'key' => 'customer.nav.billing', 'icon' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/>'],
];
if (!$canCredentials) {
    $navItems = array_values(array_filter(
        $navItems,
        static fn (array $item): bool => $item['key'] !== 'customer.nav.credentials'
    ));
}

// Facturación y soporte abren su sistema especializado cuando el servidor
// tiene la URL configurada; si no, se conserva la página informativa interna.
$supportUrl = Config::supportPortalUrl();
$billingUrl = Config::billingPortalUrl();
$navItems = array_map(static function (array $item) use ($supportUrl, $billingUrl): array {
    $external = match ($item['key']) {
        'customer.nav.support' => $supportUrl,
        'customer.nav.billing' => $billingUrl,
        default => null,
    };
    $item['external'] = $external !== null;
    if ($external !== null) {
        $item['href'] = $external;
    }

    return $item;
}, $navItems);
?>
<!doctype html>
<html lang="<?= e($locale) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" href="/favicon.png">
    <link rel="apple-touch-icon" href="/favicon.png">
    <title><?= e($title) ?></title>
    <link rel="stylesheet" href="<?= e($assetHref) ?>">
</head>
<body class="min-h-screen bg-paper text-ink antialiased">
<a class="skip-link" href="#main"><?= e($t('customer.a11y.skip')) ?></a>

<header class="sticky top-0 z-40 border-b border-line/80 bg-white/85 backdrop-blur-xl">
    <div class="mx-auto flex h-16 w-full max-w-[1500px] items-center gap-3 px-4 sm:px-6 lg:gap-6">
        <a class="group flex shrink-0 items-center gap-2.5 focus:outline-none focus-visible:ring-4 focus-visible:ring-teal/15"
           href="<?= e($home) ?>" aria-label="Origen Salud">
            <span class="flex size-9 items-center justify-center rounded-xl bg-teal text-white shadow-card transition group-hover:bg-teal-dark">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true" focusable="false">
                    <path d="M12 5v14M5 12h14"/>
                </svg>
            </span>
            <span class="text-[15px] font-semibold tracking-tight text-ink">Origen<span class="text-teal">Salud</span></span>
        </a>

        <?php if ($isAuthenticated): ?>
            <nav class="hidden flex-1 lg:flex lg:items-center lg:justify-center"
                 aria-label="<?= e($t('customer.nav.label')) ?>">
                <div class="flex items-center gap-0.5 rounded-full border border-line bg-paper/70 p-1">
                    <?php foreach ($navItems as $item): ?>
                        <a class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-semibold text-ink-soft transition hover:bg-white hover:text-teal-dark focus:outline-none focus-visible:ring-4 focus-visible:ring-teal/15"
                           href="<?= e($item['href']) ?>"<?= $item['external'] ? ' target="_blank" rel="noopener noreferrer"' : '' ?>>
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $item['icon'] ?></svg>
                            <?= e($t($item['key'])) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </nav>
        <?php endif; ?>

        <div class="ms-auto flex items-center gap-2 sm:gap-3">
            <details class="relative shrink-0">
                <summary aria-label="<?= e($t('customer.lang.label')) ?>"
                         class="flex cursor-pointer list-none items-center gap-1.5 rounded-xl border border-line bg-white px-3 py-2 text-xs font-semibold uppercase tracking-wide text-ink-soft transition hover:border-teal hover:text-teal-dark focus:outline-none focus-visible:ring-4 focus-visible:ring-teal/15 [&::-webkit-details-marker]:hidden">
                    <?= $languageFlag($locale) ?>
                    <?= e(strtoupper($locale)) ?>
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </summary>
                <div class="absolute end-0 top-12 z-50 w-36 rounded-xl border border-line bg-white p-1 shadow-panel">
                    <ul class="space-y-0.5">
                        <?php foreach (CustomerI18n::supported() as $supported): ?>
                        <li>
                            <a href="/portal-clientes/<?= e((string) $supported) . e($suffix) ?>"
                               hreflang="<?= e((string) $supported) ?>" lang="<?= e((string) $supported) ?>"
                               title="<?= e(strtoupper((string) $supported)) ?>"
                               class="flex items-center gap-2 rounded-lg px-3 py-2 text-xs font-semibold uppercase tracking-wide no-underline <?= $supported === $locale ? 'bg-mint text-teal-dark' : 'text-ink-soft hover:bg-paper' ?>"
                               <?= $supported === $locale ? 'aria-current="true"' : '' ?>>
                                <?= $languageFlag((string) $supported) ?>
                                <span><?= e(strtoupper((string) $supported)) ?></span>
                                <?php if ($supported === $locale): ?>
                                <svg class="ms-auto h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4.5 4.5L19 7"/></svg>
                                <?php endif; ?>
                            </a>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </details>

            <?php if ($isAuthenticated): ?>
                <form method="post" action="<?= e($baseUrl . '/' . $locale . '/logout') ?>" class="hidden sm:block">
                    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                    <button class="btn-secondary !mt-0 !py-1.5" type="submit">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>
                        </svg>
                        <?= e($t('customer.nav.logout')) ?>
                    </button>
                </form>
            <?php else: ?>
                <a class="btn-primary !mt-0 !py-1.5 hidden sm:inline-flex"
                   href="<?= e($baseUrl . '/' . $locale . '/login') ?>"><?= e($t('customer.nav.login')) ?></a>
            <?php endif; ?>

            <?php if ($isAuthenticated): ?>
                <details class="relative lg:hidden">
                    <summary class="flex size-10 cursor-pointer list-none items-center justify-center rounded-xl border border-line bg-white text-ink shadow-card transition hover:border-teal/40 hover:text-teal focus:outline-none focus-visible:ring-4 focus-visible:ring-teal/15 [&::-webkit-details-marker]:hidden">
                        <span class="sr-only"><?= e($t('customer.nav.label')) ?></span>
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
                            <path d="M4 7h16M4 12h16M4 17h16"/>
                        </svg>
                    </summary>
                    <div class="absolute end-0 top-12 w-[min(20rem,calc(100vw-2rem))] rounded-2xl border border-line bg-white p-2 shadow-panel">
                        <nav class="flex flex-col" aria-label="<?= e($t('customer.nav.label')) ?>">
                            <?php foreach ($navItems as $item): ?>
                                <a class="inline-flex items-center gap-2 rounded-xl px-3 py-2 text-sm font-semibold text-ink-soft transition hover:bg-mint hover:text-teal-dark"
                                   href="<?= e($item['href']) ?>"<?= $item['external'] ? ' target="_blank" rel="noopener noreferrer"' : '' ?>>
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $item['icon'] ?></svg>
                                    <?= e($t($item['key'])) ?>
                                </a>
                            <?php endforeach; ?>
                        </nav>
                        <form method="post" action="<?= e($baseUrl . '/' . $locale . '/logout') ?>" class="mt-2 border-t border-line pt-2">
                            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                            <button class="btn-secondary w-full !mt-0" type="submit"><?= e($t('customer.nav.logout')) ?></button>
                        </form>
                    </div>
                </details>
            <?php endif; ?>
        </div>
    </div>
</header>

<main id="main" class="mx-auto w-full max-w-[1500px] px-4 py-8 sm:px-6 lg:px-8">
    <?php if (is_array($flash) && isset($flash['key']) && is_string($flash['key'])): ?>
        <div class="mb-6 flex items-start gap-3 rounded-xl border border-teal/20 bg-mint px-4 py-3 text-sm text-teal-dark shadow-card" role="status">
            <svg class="mt-0.5 size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                <circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16 9"/>
            </svg>
            <span><?= e($t($flash['key'], is_array($flash['params'] ?? null) ? $flash['params'] : [])) ?></span>
        </div>
    <?php endif; ?>

    <?= $content ?>
</main>

<footer class="border-t border-line bg-ink text-white/80">
    <div class="mx-auto flex w-full max-w-[1500px] flex-col gap-3 px-4 py-6 text-xs sm:flex-row sm:items-center sm:justify-between sm:px-6">
        <div class="flex flex-wrap items-center gap-4">
            <a class="transition hover:text-white" href="<?= e($home) ?>"><?= e($t('customer.nav.home')) ?></a>
            <a class="transition hover:text-white" href="<?= e($baseUrl . '/' . $locale . '/servicios') ?>"><?= e($t('customer.nav.services')) ?></a>
            <a class="transition hover:text-white" href="<?= e($baseUrl . '/' . $locale . '/api') ?>"><?= e($t('customer.nav.api')) ?></a>
            <?php if ($canCredentials): ?>
                <a class="transition hover:text-white" href="<?= e($baseUrl . '/' . $locale . '/credentials') ?>"><?= e($t('customer.nav.credentials')) ?></a>
            <?php endif; ?>
            <a class="transition hover:text-white" href="<?= e($baseUrl . '/' . $locale . '/documentation') ?>"><?= e($t('customer.nav.documentation')) ?></a>
            <a class="transition hover:text-white" href="<?= e($supportUrl ?? ($baseUrl . '/' . $locale . '/support')) ?>"<?= $supportUrl !== null ? ' target="_blank" rel="noopener noreferrer"' : '' ?>><?= e($t('customer.nav.support')) ?></a>
            <a class="transition hover:text-white" href="<?= e($billingUrl ?? ($baseUrl . '/' . $locale . '/billing')) ?>"<?= $billingUrl !== null ? ' target="_blank" rel="noopener noreferrer"' : '' ?>><?= e($t('customer.nav.billing')) ?></a>
            <a class="transition hover:text-white" href="/<?= e($locale) ?>/"><?= e($t('customer.footer.public_site')) ?></a>
        </div>
        <span><?= e($t('customer.footer.note')) ?></span>
    </div>
</footer>
</body>
</html>
