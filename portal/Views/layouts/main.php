<?php

declare(strict_types=1);

use OrigenSalud\Web\I18n;

// UX-03: la sección activa se deriva de la ruta canónica cuando el controlador
// no la informa explícitamente. Así el estado visual y aria-current coinciden
// en todo el portal sin tocar View.php ni los controladores.
if (!isset($activeNav) || !is_string($activeNav) || $activeNav === '') {
    $navPath = (string) ($currentPath ?? '');
    $navPath = '/' . ltrim((string) parse_url($navPath, PHP_URL_PATH), '/');
    foreach (I18n::SUPPORTED as $navLocale) {
        if ($navPath === '/' . $navLocale) {
            $navPath = '/';
            break;
        }
        if (str_starts_with($navPath, '/' . $navLocale . '/')) {
            $navPath = substr($navPath, strlen($navLocale) + 2);
            break;
        }
    }
    $navSection = trim($navPath, '/');
    if (str_starts_with($navSection, 'browse/')) {
        $navSection = 'browse';
    }
    $navMap = [
        '' => 'home',
        'dentar' => 'dentar',
        'oftar' => 'oftar',
        'browse' => 'browse',
        'about' => 'about',
        'contact' => 'contact',
        'solicitud' => 'service_request',
    ];
    $activeNav = $navMap[$navSection] ?? '';
}
?>
<!doctype html>
<html lang="<?= e($locale) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/svg+xml" href="/assets/logos/origen_salud_logo-image.svg">
    <link rel="icon" type="image/png" href="/assets/logos/origen_salud_logo-image.png">
    <link rel="apple-touch-icon" href="/assets/logos/origen_salud_logo-image.png">
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="<?= e($pageDescription) ?>">
    <?php $isErrorPage = !empty($isErrorPage); ?>
    <?php $pageRobots = isset($pageRobots) && is_string($pageRobots) ? $pageRobots : ''; ?>
    <?php $hasNoindex = $pageRobots !== '' && str_contains($pageRobots, 'noindex'); ?>
    <?php if ($pageRobots !== ''): ?>
    <meta name="robots" content="<?= e($pageRobots) ?>">
    <?php endif; ?>
    <?php // Un canonical solo tiene sentido si la URL puede indexarse. En
    // búsquedas, filtros y páginas noindex se omite: un canonical hacia una
    // URL noindex es contradictorio y no consolida nada. ?>
    <?php if (!$isErrorPage && !$hasNoindex): ?>
    <link rel="canonical" href="<?= e($baseUrl . $currentPath) ?>">
    <?php foreach (I18n::alternateLinks($currentPath, $baseUrl) as $alternate): ?>
    <link rel="alternate" hreflang="<?= e($alternate['hreflang']) ?>" href="<?= e($alternate['href']) ?>">
    <?php endforeach; ?>
    <link rel="alternate" hreflang="x-default" href="<?= e($baseUrl . I18n::localizedPath(I18n::DEFAULT_LOCALE, $currentPath)) ?>">
    <?php endif; ?>
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Origen Salud">
    <?php if (!$isErrorPage): ?>
    <meta property="og:url" content="<?= e($baseUrl . $currentPath) ?>">
    <?php endif; ?>
    <meta property="og:title" content="<?= e($pageTitle) ?>">
    <meta property="og:description" content="<?= e($pageDescription) ?>">
    <meta property="og:locale" content="<?= e(I18n::metadata($locale)['og_locale']) ?>">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="<?= e($pageTitle) ?>">
    <meta name="twitter:description" content="<?= e($pageDescription) ?>">
    <?php if (!empty($structuredData)): ?>
    <script type="application/ld+json"><?= json_encode($structuredData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <?php endif; ?>
    <?php
    // Cache busting por fecha de modificación: evita que un CSS/JS viejo quede
    // sirviéndose desde el navegador o la CDN después de publicar cambios.
    $assetRoot = dirname(__DIR__, 3) . '/web';
    $assetUrl = static function (string $path) use ($assetRoot): string {
        $file = $assetRoot . $path;
        $version = is_file($file) ? @filemtime($file) : false;

        if ($version === false) {
            return $path;
        }

        return $path . (strpos($path, '?') === false ? '?' : '&') . 'v=' . $version;
    };
    ?>
    <?php
    // Todas las páginas públicas usan el build de Tailwind. Ese archivo
    // incorpora `app.css` en la capa `legacy`, así que las vistas todavía no
    // migradas conservan su estilo mientras se rediseñan sección por sección.
    ?>
    <link rel="stylesheet" href="<?= e($assetUrl('/assets/css/public.css')) ?>">
    <?php foreach ((array) ($scripts ?? []) as $script): ?>
    <script src="<?= e($assetUrl((string) $script)) ?>" defer></script>
    <?php endforeach; ?>
</head>
<body<?= isset($bodyClass) && $bodyClass !== '' ? ' class="' . e($bodyClass) . '"' : '' ?>>
<a class="skip-link" href="#main"><?= e($t('a11y.skip')) ?></a>
<?php require __DIR__ . '/../partials/header.php'; ?>
<main id="main">
    <?= $content ?>
</main>
<?php require __DIR__ . '/../partials/footer.php'; ?>
</body>
</html>
