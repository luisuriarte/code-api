<?php

declare(strict_types=1);

/**
 * Manuales operativos del proyecto (docs/manuales/*.md) publicados en el sitio.
 *
 * - Una sola fuente por idioma: docs/manuales/{es-AR,en-US,pt-BR}/*.md, con
 *   capturas en docs/manuales/capturas/{es-AR,en-US,pt-BR}/ (respaldo en es-AR
 *   y raíz legacy). El locale web `en` usa los manuales en-US (inglés de EE. UU., og:locale en_US).
 * - HTML/CSS con estilo de impresión (@media print) para exportar a PDF desde
 *   el navegador sin mantener una segunda versión.
 * - Los manuales internos (ADM, OPS, PADM, COB, SIT) exigen sesión de /admin y
 *   nunca se listingan ni se indexan para visitantes anónimos.
 * - Renderizado Markdown propio sin dependencias externas; todo el contenido
 *   se escapa antes de aplicar el subconjunto de formato utilizado.
 */

require_once dirname(__DIR__) . '/portal/bootstrap.php';
require_once dirname(__DIR__) . '/portal/Admin/AdminGuard.php';

use OrigenSalud\Portal\Admin\AdminGuard;
use OrigenSalud\Web\I18n;

// Acceso directo al .php: se consolida en la ruta localizada.
$seoRequestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
if (is_string($seoRequestPath) && in_array($seoRequestPath, ['/manuales.php', '/manuales.php/'], true)) {
    $legacyLocale = I18n::canonical(isset($_GET['lang']) && is_string($_GET['lang']) ? $_GET['lang'] : null)
        ?? I18n::DEFAULT_LOCALE;
    $legacyQuery = $_GET;
    unset($legacyQuery['lang']);
    $legacySuffix = http_build_query($legacyQuery, '', '&', PHP_QUERY_RFC3986);
    header('Location: ' . I18n::localizedPath($legacyLocale, '/manuales')
        . ($legacySuffix === '' ? '' : '?' . $legacySuffix), true, 301);
    exit;
}

$routeLocale = isset($pageLocale) && is_string($pageLocale) ? $pageLocale : null;
$locale = I18n::boot($routeLocale);

$manualsDir = dirname(__DIR__) . '/docs/manuales';
$capturesDir = $manualsDir . '/capturas';
/** Locale del sitio → carpeta de manuales (inglés de EE. UU. = en-US). */
$manualLocale = match ($locale) {
    'en' => 'en-US',
    'pt-BR' => 'pt-BR',
    default => 'es-AR',
};

/** Contexto compartido por el renderer (el script se incluye dentro del Router). */
function manual_context(?string $locale = null, ?string $capturesDir = null, ?string $manualLocale = null): array
{
    static $ctx = ['locale' => 'es-AR', 'capturesDir' => '', 'manualLocale' => 'es-AR'];
    if ($locale !== null) {
        $ctx['locale'] = $locale;
    }
    if ($capturesDir !== null) {
        $ctx['capturesDir'] = $capturesDir;
    }
    if ($manualLocale !== null) {
        $ctx['manualLocale'] = $manualLocale;
    }

    return $ctx;
}

manual_context($locale, $capturesDir, $manualLocale);

/**
 * Valida un archivo de captura por prefijo de manual (CLI/DEMO públicos;
 * ADM/OPS/PADM/COB/SIT internos). Devuelve null si el nombre no es permitido.
 *
 * @return array{internal: bool}|null
 */
function manual_capture_info(string $filename): ?array
{
    if (preg_match('/^(?:Captura\s+)?(CLI|DEMO|ADM|OPS|PADM|COB|SIT)-\d{2}(?:-[A-Za-z0-9_-]+)?\.(png|jpe?g|webp)$/', $filename, $m) !== 1) {
        return null;
    }

    return ['internal' => !in_array($m[1], ['CLI', 'DEMO'], true)];
}

/**
 * URL sin extensión en el path: en producción Nginx sirve *.png directamente
 * desde el DocumentRoot (location ~* \.(png|...)$) y nunca pasaría el pedido
 * a PHP. Con `/manuales/captura?f=...` el path no termina en extensión y el
 * front controller resuelve la imagen con su gate.
 */
function manual_capture_url(string $filename, string $locale): string
{
    return I18n::localizedPath($locale, '/manuales/captura') . '?f=' . rawurlencode($filename);
}

/** Resuelve la ruta en disco de una captura: idioma actual, luego es-AR y raíz legacy. */
function manual_capture_resolve_path(string $filename, string $capturesDir, string $manualLocale): ?string
{
    if (manual_capture_info($filename) === null) {
        return null;
    }

    $dirs = array_values(array_unique([
        $capturesDir . '/' . $manualLocale,
        $capturesDir . '/es-AR',
        $capturesDir,
    ]));

    foreach ($dirs as $dir) {
        $candidate = $dir . '/' . $filename;
        if (is_file($candidate)) {
            return $candidate;
        }
    }

    return null;
}

/** Busca la imagen correspondiente a un marcador «Captura XX-NN». */
function manual_capture_file(string $code): ?string
{
    $ctx = manual_context();

    foreach (['Captura ' . $code, $code] as $stem) {
        foreach (['png', 'jpg', 'jpeg', 'webp'] as $ext) {
            $candidate = $stem . '.' . $ext;
            if (manual_capture_resolve_path($candidate, $ctx['capturesDir'], $ctx['manualLocale']) !== null) {
                return $candidate;
            }
        }
    }

    return null;
}

/** Extrae el pie sugerido del marcador para usarlo como figcaption/alt. */
function manual_capture_caption(string $raw, string $code): string
{
    $plain = trim(html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if (preg_match('/(?:pie sugerido|suggested caption|legenda sugerida):\s*[«"]([^»"]+)[»"]/u', $plain, $m) === 1) {
        return trim($m[1]);
    }

    $first = trim(explode(';', $plain)[0]);

    return $first !== '' ? $first : 'Captura ' . $code;
}

/** Sirve capturas desde docs/manuales/capturas/, aplicando el gate de los manuales internos. */
$captureFilename = null;
if (is_string($seoRequestPath)) {
    if (preg_match('#^/(?:[a-z]{2}(?:-[A-Z]{2})?/)?manuales/captura/?$#', $seoRequestPath) === 1) {
        $captureFilename = isset($_GET['f']) && is_string($_GET['f']) ? $_GET['f'] : '';
    } elseif (preg_match('#^/(?:[a-z]{2}(?:-[A-Z]{2})?/)?manuales/capturas/([^/]+)/?$#', $seoRequestPath, $captureMatch) === 1) {
        $captureFilename = rawurldecode($captureMatch[1]);
    }
}
if ($captureFilename !== null) {
    $filename = rawurldecode($captureFilename);
    $captureInfo = manual_capture_info($filename);
    $capturePath = $captureInfo !== null
        ? manual_capture_resolve_path($filename, $capturesDir, $manualLocale)
        : null;

    if ($capturePath === null || !is_file($capturePath)) {
        http_response_code(404);
        exit;
    }

    if ($captureInfo['internal']) {
        AdminGuard::requireSecure();
        if (AdminGuard::auth()->current() === null) {
            http_response_code(404);
            exit;
        }
    }

    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $contentType = match ($extension) {
        'png' => 'image/png',
        'jpg', 'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
    };
    header('Content-Type: ' . $contentType);
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . (string) filesize($capturePath));
    header('Cache-Control: ' . ($captureInfo['internal'] ? 'private, no-store' : 'public, max-age=86400'));
    readfile($capturePath);
    exit;
}

$t = static fn (string $key, array $parameters = []): string => trans($key, $parameters, $locale);
$esc = static fn (string $value): string => e($value);

/** @var list<array{slug:string,file:string,internal:bool,group:string}> */
$manuals = [
    [
        'slug' => 'cliente-portal-clientes',
        'file' => 'manual-cliente-portal-clientes.md',
        'internal' => false,
        'group' => 'public',
    ],
    [
        'slug' => 'demo-api',
        'file' => 'manual-demo-api.md',
        'internal' => false,
        'group' => 'public',
    ],
    [
        'slug' => 'colaboradores-codigos-descripciones-uvr-admin',
        'file' => 'manual-colaboradores-codigos-descripciones-uvr-admin.md',
        'internal' => true,
        'group' => 'internal',
    ],
    [
        'slug' => 'operador-operaciones',
        'file' => 'manual-operador-operaciones.md',
        'internal' => true,
        'group' => 'internal',
    ],
    [
        'slug' => 'administrador-portal-clientes',
        'file' => 'manual-administrador-portal-clientes.md',
        'internal' => true,
        'group' => 'internal',
    ],
    [
        'slug' => 'cobranza-invoice-ninja',
        'file' => 'manual-cobranza-invoice-ninja.md',
        'internal' => true,
        'group' => 'internal',
    ],
    [
        'slug' => 'administrativo-sitio',
        'file' => 'manual-administrativo-sitio.md',
        'internal' => true,
        'group' => 'internal',
    ],
];

$manualIndex = [];
foreach ($manuals as $manual) {
    $manual['title'] = $t('manuals.items.' . $manual['slug'] . '.title');
    $manual['summary'] = $t('manuals.items.' . $manual['slug'] . '.summary');
    $manualIndex[$manual['slug']] = $manual;
}

$slug = isset($_GET['manual']) && is_string($_GET['manual']) ? trim($_GET['manual'], '/') : '';
if ($slug === '') {
    $requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    if (is_string($requestPath) && preg_match('#^/(?:[a-z]{2}(?:-[A-Z]{2})?/)?manuales/([^/]+)/?$#', $requestPath, $m) === 1) {
        $slug = rawurldecode($m[1]);
    }
}

// La sesión de /admin determina qué manuales internos son visibles.
// No se exige HTTPS para los manuales públicos; la guardia HTTPS se aplica
// solo al acceder a un manual interno.
$isAdmin = AdminGuard::auth()->current() !== null;

if ($slug !== '' && !isset($manualIndex[$slug])) {
    http_response_code(404);
    $notFound = true;
} else {
    $notFound = false;
}

$selected = $notFound ? null : ($slug === '' ? null : $manualIndex[$slug]);

if ($selected !== null && $selected['internal']) {
    AdminGuard::requireSecure();
    if (!$isAdmin) {
        header('Location: /admin/login', true, 302);
        exit;
    }
}

/**
 * Renderiza el subconjunto de Markdown usado en docs/manuales/ sin dependencias.
 */
function manual_inline(string $text): string
{
    /** @var array<string, string> $tokens */
    $tokens = [];
    $store = static function (string $html) use (&$tokens): string {
        $key = "\x02M" . count($tokens) . "\x03";
        $tokens[$key] = $html;

        return $key;
    };

    $out = e($text);
    $out = preg_replace_callback(
        '/!\[([^\]]*)\]\(([^)]+)\)/',
        static function (array $m) use ($store): string {
            $locale = manual_context()['locale'];
            $target = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (!str_starts_with($target, 'capturas/')) {
                return $m[0];
            }
            $filename = rawurldecode(substr($target, strlen('capturas/')));
            if (manual_capture_info($filename) === null) {
                return $m[0];
            }

            return $store('<img class="manual-capture-img" src="' . e(manual_capture_url($filename, $locale))
                . '" alt="' . $m[1] . '" loading="lazy">');
        },
        $out
    ) ?? $out;
    $out = preg_replace_callback('/`([^`]+)`/', static fn (array $m): string => $store('<code>' . $m[1] . '</code>'), $out) ?? $out;
    $out = preg_replace_callback(
        '/\[([^\]]+)\]\(([^)\s]+)\)/',
        static function (array $m) use ($store): string {
            if (preg_match('#^(https?://|/|#)#', $m[2]) !== 1) {
                return $m[0];
            }

            return $store('<a href="' . e($m[2]) . '" rel="noopener noreferrer">' . $m[1] . '</a>');
        },
        $out
    ) ?? $out;
    $out = preg_replace_callback('/\*\*([^*]+)\*\*/', static fn (array $m): string => $store('<strong>' . $m[1] . '</strong>'), $out) ?? $out;
    $out = preg_replace_callback('/\*([^*]+)\*/', static fn (array $m): string => $store('<em>' . $m[1] . '</em>'), $out) ?? $out;
    $out = preg_replace('/^\[ \] /', '<span class="manual-check">☐</span> ', $out) ?? $out;
    $out = preg_replace('/^\[x\] /', '<span class="manual-check manual-check--done">☑</span> ', $out) ?? $out;

    return strtr($out, $tokens);
}

function manual_heading_id(string $text): string
{
    $plain = strip_tags(manual_inline($text));
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $plain) ?? '', '-'));

    return $slug !== '' ? $slug : 'seccion';
}

function manual_render_table(array $rows): string
{
    $cells = static function (string $row): array {
        $trimmed = trim($row);
        $trimmed = preg_replace('/^\|/', '', $trimmed) ?? $trimmed;
        $trimmed = preg_replace('/\|$/', '', $trimmed) ?? $trimmed;

        return array_map(static fn (string $c): string => trim($c), explode('|', $trimmed));
    };
    $headers = $cells($rows[0]);
    $body = [];
    foreach (array_slice($rows, 2) as $row) {
        $body[] = $cells($row);
    }

    $html = '<div class="table-wrap"><table class="manual-table"><thead><tr>';
    foreach ($headers as $header) {
        $html .= '<th scope="col">' . manual_inline($header) . '</th>';
    }
    $html .= '</tr></thead><tbody>';
    foreach ($body as $row) {
        $html .= '<tr>';
        foreach ($row as $cell) {
            $html .= '<td>' . manual_inline($cell) . '</td>';
        }
        $html .= '</tr>';
    }

    return $html . '</tbody></table></div>';
}

/** @param list<array{indent:int,tag:string,text:string}> $items */
function manual_render_list(array $items): string
{
    $html = '';
    /** @var list<array{indent:int,tag:string}> $open */
    $open = [];
    foreach ($items as $item) {
        $indent = $item['indent'];
        $tag = $item['tag'];
        while ($open !== [] && end($open)['indent'] > $indent) {
            $top = array_pop($open);
            $html .= '</li></' . $top['tag'] . '>';
        }
        if ($open === [] || end($open)['indent'] < $indent) {
            $html .= '<' . $tag . '>';
            $open[] = ['indent' => $indent, 'tag' => $tag];
        } elseif (end($open)['tag'] !== $tag) {
            $top = array_pop($open);
            $html .= '</li></' . $top['tag'] . '><' . $tag . '>';
            $open[] = ['indent' => $indent, 'tag' => $tag];
        } else {
            $html .= '</li>';
        }
        $html .= '<li>' . manual_inline($item['text']);
    }
    while ($open !== []) {
        $top = array_pop($open);
        $html .= '</li></' . $top['tag'] . '>';
    }

    return $html;
}

function manual_render_markdown(string $markdown): string
{
    $lines = preg_split('/\r\n|\n|\r/', str_replace("\r\n", "\n", $markdown)) ?: [];
    $count = count($lines);
    $html = '';
    $i = 0;

    while ($i < $count) {
        $line = $lines[$i];
        $trim = trim($line);

        if ($trim === '') {
            $i++;
            continue;
        }

        if (str_starts_with($trim, '```')) {
            $code = [];
            $i++;
            while ($i < $count && !str_starts_with(trim($lines[$i]), '```')) {
                $code[] = $lines[$i];
                $i++;
            }
            $i++;
            $html .= '<pre class="manual-code"><code>' . e(implode("\n", $code)) . '</code></pre>';
            continue;
        }

        if ($trim === '---' || $trim === '***') {
            $html .= '<hr>';
            $i++;
            continue;
        }

        if (preg_match('/^(#{1,6})\s+(.*)$/', $trim, $m) === 1) {
            $level = strlen($m[1]);
            $html .= '<h' . $level . ' id="' . e(manual_heading_id($m[2])) . '">'
                . manual_inline($m[2]) . '</h' . $level . '>';
            $i++;
            continue;
        }

        if (preg_match('/^!\[([^\]]*)\]\(([^)]+)\)$/', $trim, $m) === 1) {
            $image = manual_inline($trim);
            if (str_contains($image, '<img ')) {
                $html .= '<figure class="manual-figure">' . $image
                    . ($m[1] !== '' ? '<figcaption>' . e($m[1]) . '</figcaption>' : '') . '</figure>';
                $i++;
                continue;
            }
        }

        if (str_starts_with($trim, '>')) {
            $quote = [];
            while ($i < $count && str_starts_with(trim($lines[$i]), '>')) {
                $quote[] = ltrim(trim(substr(trim($lines[$i]), 1)));
                $i++;
            }
            $html .= '<blockquote class="manual-callout"><p>' . manual_inline(implode(' ', $quote)) . '</p></blockquote>';
            continue;
        }

        // Tabla: encabezado + fila separadora.
        if ($i + 1 < $count && str_contains($trim, '|')
            && preg_match('/^\|?[\s:|-]*-[\s:|-]*\|?$/', trim($lines[$i + 1])) === 1
            && str_contains($lines[$i + 1], '-')) {
            $rows = [$lines[$i], $lines[$i + 1]];
            $i += 2;
            while ($i < $count && trim($lines[$i]) !== '' && str_contains($lines[$i], '|')) {
                $rows[] = $lines[$i];
                $i++;
            }
            $html .= manual_render_table($rows);
            continue;
        }

        if (preg_match('/^(\s*)([-*]|\d+\.)\s+(.*)$/', $line, $m) === 1) {
            $items = [];
            while ($i < $count && preg_match('/^(\s*)([-*]|\d+\.)\s+(.*)$/', $lines[$i], $im) === 1) {
                $items[] = [
                    'indent' => strlen($im[1]),
                    'tag' => $im[2] === '-' || $im[2] === '*' ? 'ul' : 'ol',
                    'text' => $im[3],
                ];
                $i++;
            }
            $html .= manual_render_list($items);
            continue;
        }

        $paragraph = [];
        while ($i < $count) {
            $candidate = $lines[$i];
            $candidateTrim = trim($candidate);
            if ($candidateTrim === '' || str_starts_with($candidateTrim, '```')
                || $candidateTrim === '---' || preg_match('/^(#{1,6})\s+/', $candidateTrim) === 1
                || str_starts_with($candidateTrim, '>')
                || preg_match('/^(\s*)([-*]|\d+\.)\s+/', $candidate) === 1) {
                break;
            }
            $paragraph[] = $candidateTrim;
            $i++;
        }
        $html .= '<p>' . manual_inline(implode(' ', $paragraph)) . '</p>';
    }

    // Resaltar las indicaciones de captura pendientes de reemplazar por imagen.
    // Permite un nivel de paréntesis interno (ej. "(tapar token/email real)").
    $html = preg_replace(
        '/\((<strong>Captura [A-Z]+-\d\d<\/strong>:[^()]*?(?:\([^()]*\)[^()]*)*)\)/s',
        '<span class="manual-capture">($1)</span>',
        $html
    ) ?? $html;

    // Si existe docs/manuales/capturas/Captura XX-NN.png (o XX-NN.png),
    // la indicación se sustituye automáticamente por la captura real.
    $html = preg_replace_callback(
        '/<p><span class="manual-capture">\(<strong>Captura ([A-Z]+-\d\d)<\/strong>:(.*?)\)<\/span><\/p>/s',
        static function (array $m): string {
            $locale = manual_context()['locale'];
            $file = manual_capture_file($m[1]);
            if ($file === null) {
                return $m[0];
            }
            $caption = manual_capture_caption($m[2], $m[1]);

            return '<figure class="manual-figure"><img class="manual-capture-img" src="'
                . e(manual_capture_url($file, $locale)) . '" alt="' . e($caption)
                . '" loading="lazy"><figcaption><strong>Captura ' . e($m[1]) . '</strong> — '
                . e($caption) . '</figcaption></figure>';
        },
        $html
    ) ?? $html;

    // Ídem para marcadores dentro de ítems de lista (sin <p> contenedor).
    $html = preg_replace_callback(
        '/<span class="manual-capture">\(<strong>Captura ([A-Z]+-\d\d)<\/strong>:(.*?)\)<\/span>/s',
        static function (array $m): string {
            $locale = manual_context()['locale'];
            $file = manual_capture_file($m[1]);
            if ($file === null) {
                return $m[0];
            }
            $caption = manual_capture_caption($m[2], $m[1]);

            return '<span class="manual-figure-inline"><img class="manual-capture-img" src="'
                . e(manual_capture_url($file, $locale)) . '" alt="' . e($caption)
                . '" loading="lazy"><span class="manual-caption"><strong>Captura ' . e($m[1])
                . '</strong> — ' . e($caption) . '</span></span>';
        },
        $html
    ) ?? $html;

    return $html;
}

$manualContent = '';
$manualTitle = $t('manuals.meta.title');
$robots = 'index, follow';

if ($notFound) {
    http_response_code(404);
    $manualTitle = $t('manuals.not_found.title');
    $robots = 'noindex, follow';
} elseif ($selected !== null) {
    $path = $manualsDir . '/' . $manualLocale . '/' . $selected['file'];
    if (!is_file($path)) {
        http_response_code(404);
        $notFound = true;
        $manualTitle = $t('manuals.unavailable.title');
        $robots = 'noindex, follow';
    } else {
        $rawMarkdown = (string) file_get_contents($path);
        $manualContent = manual_render_markdown($rawMarkdown);
        $manualTitle = $selected['title'];
        if ($selected['internal']) {
            $robots = 'noindex, nofollow';
        }
    }
} elseif ($isAdmin) {
    $robots = 'noindex, nofollow';
}

$baseUrl = rtrim((string) env('WEB_BASE_URL', 'https://med.origen.ar'), '/');
if ($baseUrl === '') {
    $baseUrl = 'https://med.origen.ar';
}
$currentPath = I18n::localizedPath($locale, '/manuales') . ($slug !== '' && !$notFound ? '/' . rawurlencode($slug) : '');
$canonical = $baseUrl . $currentPath;
$metadata = I18n::metadata($locale);
$publicCssVersion = @filemtime(__DIR__ . '/assets/css/public.css');
$publicCssHref = '/assets/css/public.css' . ($publicCssVersion !== false ? '?v=' . $publicCssVersion : '');

$alternates = [];
foreach (I18n::SUPPORTED as $supported) {
    $info = I18n::metadata($supported);
    $alternates[] = [
        'hreflang' => $info['hreflang'],
        'href' => $baseUrl . I18n::localizedPath($supported, '/manuales') . ($slug !== '' && !$notFound ? '/' . rawurlencode($slug) : ''),
        'short' => $info['short'],
        'label' => $t('docs.lang.' . ($supported === 'es-AR' ? 'es' : ($supported === 'pt-BR' ? 'pt' : 'en'))),
        'active' => $supported === $locale,
    ];
}

$publicManuals = array_values(array_filter($manualIndex, static fn (array $m): bool => !$m['internal']));
$internalManuals = $isAdmin ? array_values(array_filter($manualIndex, static fn (array $m): bool => $m['internal'])) : [];
$manualHref = static fn (string $targetSlug): string => I18n::localizedPath($locale, '/manuales/' . $targetSlug);
?>
<!doctype html>
<html lang="<?= $esc($locale) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $esc($manualTitle) ?> | Origen Salud</title>
    <meta name="description" content="<?= $esc($t('manuals.meta.description')) ?>">
    <meta name="robots" content="<?= $esc($robots) ?>">
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?= $esc($manualTitle) ?> | Origen Salud">
    <meta property="og:locale" content="<?= $esc($metadata['og_locale']) ?>">
    <meta property="og:url" content="<?= $esc($canonical) ?>">
    <link rel="canonical" href="<?= $esc($canonical) ?>">
    <?php foreach ($alternates as $alternate): ?>
        <link rel="alternate" hreflang="<?= $esc($alternate['hreflang']) ?>" href="<?= $esc($alternate['href']) ?>">
    <?php endforeach; ?>
    <link rel="alternate" hreflang="x-default" href="<?= $esc($baseUrl . I18n::localizedPath(I18n::DEFAULT_LOCALE, '/manuales')) ?>">
    <link rel="icon" type="image/svg+xml" href="/assets/logos/origen_salud_logo-image.svg">
    <link rel="stylesheet" href="<?= $esc($publicCssHref) ?>">
    <style>
        .manuals-shell { display: grid; grid-template-columns: 260px minmax(0, 1fr); gap: 32px; align-items: start; padding: 32px 0 72px; }
        .manuals-sidebar { position: sticky; top: 20px; padding: 18px; border: 1px solid var(--line); border-radius: var(--radius); background: var(--paper); }
        .manuals-sidebar__title { margin: 0 0 10px; font-size: .8rem; letter-spacing: .08em; text-transform: uppercase; color: var(--muted); }
        .manuals-nav { list-style: none; padding: 0; margin: 0 0 20px; }
        .manuals-nav a { display: block; padding: 7px 9px; border-radius: 6px; color: var(--ink-soft); font-size: .88rem; line-height: 1.35; text-decoration: none; }
        .manuals-nav a:hover, .manuals-nav a.is-active { background: var(--white); color: var(--teal-dark); box-shadow: var(--shadow-sm); }
        .manuals-sidebar__note { margin: 0; font-size: .78rem; line-height: 1.5; color: var(--muted); }
        .manuals-main { min-width: 0; }
        .manuals-topbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 22px; }
        .manuals-breadcrumb { display: flex; flex-wrap: wrap; gap: 6px; font-size: .82rem; color: var(--muted); }
        .manuals-breadcrumb a { color: var(--teal-dark); }
        .manuals-breadcrumb li + li::before { content: "/"; margin-right: 6px; color: var(--line); }
        .manuals-breadcrumb ol { display: flex; flex-wrap: wrap; gap: 6px; list-style: none; padding: 0; margin: 0; }
        .manuals-print { padding: 7px 13px; border: 1px solid var(--line); border-radius: 8px; background: var(--white); color: var(--ink); font: inherit; font-size: .82rem; font-weight: 600; cursor: pointer; }
        .manuals-print:hover { border-color: var(--teal); color: var(--teal-dark); }
        .manuals-card-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; }
        .manuals-card { display: flex; flex-direction: column; gap: 8px; padding: 20px; border: 1px solid var(--line); border-radius: var(--radius); background: var(--white); text-decoration: none; }
        .manuals-card:hover { border-color: var(--teal); box-shadow: var(--shadow-sm); }
        .manuals-card__tag { align-self: flex-start; padding: 3px 9px; border-radius: 999px; background: var(--mint); color: var(--teal-dark); font-size: .7rem; font-weight: 700; }
        .manuals-card__tag--internal { background: #fff2d9; color: #8a5a00; }
        .manuals-card h2 { margin: 0; font-size: 1.05rem; color: var(--ink); }
        .manuals-card p { margin: 0; font-size: .88rem; line-height: 1.55; color: var(--ink-soft); }
        .manual-content { color: var(--ink-soft); font-size: .96rem; line-height: 1.68; }
        .manual-content h1 { margin: 0 0 14px; padding-bottom: 12px; border-bottom: 2px solid var(--mint); color: var(--ink); font-size: clamp(1.6rem, 3.5vw, 2.15rem); line-height: 1.2; }
        .manual-content h2 { margin: 38px 0 12px; padding-bottom: 7px; border-bottom: 1px solid var(--line); color: var(--ink); font-size: 1.42rem; }
        .manual-content h3 { margin: 26px 0 8px; color: var(--ink); font-size: 1.12rem; }
        .manual-content h4 { margin: 20px 0 6px; color: var(--ink); font-size: 1rem; }
        .manual-content p { margin: 0 0 14px; }
        .manual-content ul, .manual-content ol { margin: 0 0 16px; padding-left: 1.5rem; }
        .manual-content li { margin: 5px 0; }
        .manual-content code { padding: 2px 5px; border-radius: 4px; background: var(--mint); color: var(--teal-dark); font-family: var(--font-mono); font-size: .86em; overflow-wrap: anywhere; }
        .manual-content pre.manual-code { margin: 16px 0 22px; padding: 16px; border-radius: 10px; background: #061522; color: #c9e6ee; overflow-x: auto; }
        .manual-content pre.manual-code code { padding: 0; background: transparent; color: inherit; font-size: .84rem; }
        .manual-content hr { margin: 30px 0; border: 0; border-top: 1px solid var(--line); }
        .manual-content strong { color: var(--ink); }
        .manual-content a { color: var(--teal-dark); }
        .manual-callout { margin: 16px 0 22px; padding: 12px 16px; border-left: 4px solid var(--teal); border-radius: 8px; background: var(--mint); }
        .manual-callout p { margin: 0; }
        .manual-capture { margin: 4px 0 16px; padding: 8px 12px; border-left: 3px dashed #d97706; border-radius: 6px; background: #fff9e8; font-size: .86rem; color: #6b4700; }
        .manual-figure { margin: 16px 0 26px; padding: 10px; border: 1px solid var(--line); border-radius: var(--radius); background: var(--white); }
        .manual-capture-img { display: block; max-width: 100%; height: auto; border-radius: 6px; }
        .manual-figure figcaption, .manual-caption { display: block; margin-top: 9px; font-size: .82rem; line-height: 1.5; color: var(--muted); }
        .manual-figure-inline { display: block; margin: 10px 0 6px; }
        .manual-check { font-size: 1.05em; }
        .manual-check--done { color: var(--teal-dark); }
        .table-wrap { width: 100%; overflow-x: auto; margin: 16px 0 22px; }
        .manual-table { width: 100%; border-collapse: collapse; font-size: .87rem; }
        .manual-table th, .manual-table td { padding: 8px 10px; text-align: left; border-bottom: 1px solid var(--line); vertical-align: top; }
        .manual-table th { background: var(--paper); color: var(--ink); font-weight: 700; }
        .manual-table code { white-space: normal; }
        a:focus-visible, button:focus-visible { outline: 3px solid #7dd3fc; outline-offset: 2px; }
        @media (max-width: 860px) { .manuals-shell { grid-template-columns: 1fr; gap: 20px; } .manuals-sidebar { position: static; } }
        @media print {
            @page { size: A4; margin: 16mm 14mm 18mm; }
            html, body { background: #fff !important; }
            header, footer, .manuals-sidebar, .manuals-print, .skip-link { display: none !important; }
            .manuals-shell { display: block; padding: 0; }
            .manuals-topbar { margin-bottom: 8mm; }
            .manual-content { font-size: 9.5pt; line-height: 1.5; }
            .manual-content h1 { font-size: 17pt; break-after: avoid; }
            .manual-content h2 { font-size: 13pt; margin-top: 8mm; break-before: auto; break-after: avoid; }
            .manual-content h3 { font-size: 11pt; break-after: avoid; }
            .manual-content p, .manual-content li, .manual-callout, .manual-capture, .table-wrap, blockquote { break-inside: avoid; }
            .table-wrap { overflow: visible; }
            .manual-table { font-size: 8pt; word-break: break-word; }
            .manual-table th, .manual-table td { padding: 4px 6px; }
            .manual-content code, .manual-content pre.manual-code { white-space: pre-wrap; overflow-wrap: anywhere; }
            .manual-content pre.manual-code { background: #f4f6f8; color: #17222b; border: 1px solid #d5dde3; }
            .manual-capture { background: #fff9e8; border-color: #d97706; }
            .manual-figure { margin: 5mm 0; padding: 0; border: 0; }
            .manual-capture-img { max-width: 100%; max-height: 195mm; }
            .manual-figure figcaption, .manual-caption { font-size: 8pt; }
        }
    </style>
</head>
<body>
<a class="skip-link" href="#main"><?= $esc($t('docs.a11y.skip')) ?></a>

<?php
$activeNav = 'manuals';
$languageAlternates = $alternates;
$languageLinkDataAttr = 'data-lang-link';
require dirname(__DIR__) . '/portal/Views/partials/header.php';
?>

<main id="main">
    <div class="container manuals-shell">
        <aside class="manuals-sidebar" aria-label="<?= $esc($t('manuals.sidebar.label')) ?>">
            <p class="manuals-sidebar__title"><?= $esc($t('manuals.sidebar.title')) ?></p>
            <ul class="manuals-nav">
                <li><a href="<?= $esc(I18n::localizedPath($locale, '/manuales')) ?>" <?= $slug === '' ? 'class="is-active" aria-current="page"' : '' ?>><?= $esc($t('manuals.sidebar.all')) ?></a></li>
            </ul>
            <p class="manuals-sidebar__title"><?= $esc($t('manuals.sidebar.public')) ?></p>
            <ul class="manuals-nav">
                <?php foreach ($publicManuals as $item): ?>
                    <li><a href="<?= $esc($manualHref($item['slug'])) ?>" <?= $slug === $item['slug'] ? 'class="is-active" aria-current="page"' : '' ?>><?= $esc($item['title']) ?></a></li>
                <?php endforeach; ?>
            </ul>
            <?php if ($internalManuals !== []): ?>
                <p class="manuals-sidebar__title"><?= $esc($t('manuals.sidebar.internal')) ?></p>
                <ul class="manuals-nav">
                    <?php foreach ($internalManuals as $item): ?>
                        <li><a href="<?= $esc($manualHref($item['slug'])) ?>" <?= $slug === $item['slug'] ? 'class="is-active" aria-current="page"' : '' ?>><?= $esc($item['title']) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <p class="manuals-sidebar__note"><?= $esc($t('manuals.sidebar.note')) ?></p>
        </aside>

        <div class="manuals-main">
            <div class="manuals-topbar">
                <nav class="manuals-breadcrumb" aria-label="<?= $esc($t('manuals.breadcrumb.label')) ?>">
                    <ol>
                        <li><a href="<?= $esc(I18n::localizedPath($locale, '/')) ?>"><?= $esc($t('manuals.breadcrumb.home')) ?></a></li>
                        <li><a href="<?= $esc(I18n::localizedPath($locale, '/manuales')) ?>"><?= $esc($t('manuals.breadcrumb.manuals')) ?></a></li>
                        <?php if ($selected !== null && !$notFound): ?><li aria-current="page"><?= $esc($selected['title']) ?></li><?php endif; ?>
                    </ol>
                </nav>
                <button class="manuals-print" type="button" onclick="window.print()"><?= $esc($t('manuals.print')) ?></button>
            </div>

            <?php if ($notFound): ?>
                <h1><?= $esc($t('manuals.not_found.title')) ?></h1>
                <p><?= $esc($t('manuals.not_found.before')) ?> <a href="<?= $esc(I18n::localizedPath($locale, '/manuales')) ?>"><?= $esc($t('manuals.not_found.link')) ?></a><?= $esc($t('manuals.not_found.after')) ?></p>
            <?php elseif ($selected === null): ?>
                <h1><?= $esc($t('manuals.meta.title')) ?></h1>
                <p><?= $esc($t('manuals.lead')) ?></p>
                <div class="manuals-card-grid">
                    <?php foreach (array_merge($publicManuals, $internalManuals) as $item): ?>
                        <a class="manuals-card" href="<?= $esc($manualHref($item['slug'])) ?>">
                            <span class="manuals-card__tag <?= $item['internal'] ? 'manuals-card__tag--internal' : '' ?>"><?= $esc($item['internal'] ? $t('manuals.tag.internal') : $t('manuals.tag.public')) ?></span>
                            <h2><?= $esc($item['title']) ?></h2>
                            <p><?= $esc($item['summary']) ?></p>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <article class="manual-content">
                    <?= $manualContent ?>
                </article>
            <?php endif; ?>
        </div>
    </div>
</main>

<?php
$year = date('Y');
require dirname(__DIR__) . '/portal/Views/partials/footer.php';
?>
</body>
</html>
