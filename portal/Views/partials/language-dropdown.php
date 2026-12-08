<?php

declare(strict_types=1);

/**
 * Selector de idioma compacto compartido por el portal y las páginas legacy.
 *
 * El portal lo alimenta con I18n::alternateLinks() (URLs /{locale}/...).
 * Docs y UVR pasan sus propios enlaces ?lang= y activan $languageLinkDataAttr
 * para conservar el atributo data-lang-link que usan sus scripts.
 *
 * @var list<array{hreflang: string, href: string, label: string, short: string, active: bool}> $languageAlternates
 * @var string $locale
 * @var callable(string, array<string, string|int|float>): string $t
 */

$dropdownFlags = [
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
    . ($dropdownFlags[$code] ?? '')
    . '</span>';
$withDataLangLink = isset($languageLinkDataAttr) && $languageLinkDataAttr !== '';
?>
<details class="relative shrink-0">
    <summary aria-label="<?= e($t('lang.label')) ?>"
             class="flex cursor-pointer list-none items-center gap-1.5 rounded-xl border border-line bg-white px-3 py-2 text-xs font-semibold uppercase tracking-wide text-ink-soft transition hover:border-teal hover:text-teal-dark focus:outline-none focus-visible:ring-4 focus-visible:ring-teal/15 [&::-webkit-details-marker]:hidden">
        <?= $languageFlag($locale) ?>
        <?= e(strtoupper($locale)) ?>
        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
    </summary>
    <div class="absolute end-0 top-12 z-50 w-36 rounded-xl border border-line bg-white p-1 shadow-panel">
        <ul class="space-y-0.5">
            <?php foreach ($languageAlternates as $alternate): ?>
            <li>
                <a href="<?= e($alternate['href']) ?>"
                   hreflang="<?= e($alternate['hreflang']) ?>"
                   lang="<?= e($alternate['hreflang']) ?>"
                   title="<?= e($alternate['label']) ?>"
                   class="flex items-center gap-2 rounded-lg px-3 py-2 text-xs font-semibold uppercase tracking-wide no-underline <?= $alternate['active'] ? 'bg-mint text-teal-dark' : 'text-ink-soft hover:bg-paper' ?>"
                   <?= $alternate['active'] ? 'aria-current="true"' : '' ?>
                   <?= $withDataLangLink ? 'data-lang-link' : '' ?>>
                    <?= $languageFlag($alternate['hreflang']) ?>
                    <span><?= e(strtoupper((string) $alternate['hreflang'])) ?></span>
                    <?php if ($alternate['active']): ?>
                    <svg class="ms-auto h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4.5 4.5L19 7"/></svg>
                    <?php endif; ?>
                </a>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
</details>
