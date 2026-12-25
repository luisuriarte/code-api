<?php

declare(strict_types=1);

use OrigenSalud\Portal\Config;
use OrigenSalud\Web\I18n;

$footerProduct = [
    ['label' => $t('nav.docs'), 'href' => I18n::localizedPath($locale, '/docs')],
    ['label' => $t('nav.uvr'), 'href' => I18n::localizedPath($locale, '/uvr')],
    ['label' => $t('nav.manuals'), 'href' => I18n::localizedPath($locale, '/manuales')],
    ['label' => $t('footer.product_dentar'), 'href' => I18n::localizedPath($locale, '/dentar')],
    ['label' => $t('footer.product_oftar'), 'href' => I18n::localizedPath($locale, '/oftar')],
    ['label' => $t('footer.product_snomed'), 'href' => I18n::localizedPath($locale, '/browse')],
    ['label' => $t('footer.product_anmat'), 'href' => I18n::localizedPath($locale, '/browse')],
];
$footerCompany = [
    ['label' => $t('footer.company_about'), 'href' => I18n::localizedPath($locale, '/about')],
    ['label' => $t('footer.company_contact'), 'href' => I18n::localizedPath($locale, '/contact')],
    ['label' => $t('nav.services'), 'href' => I18n::localizedPath($locale, '/') . '#plataforma'],
];
if (Config::serviceRequestLinkEnabled()) {
    $footerCompany[] = [
        'label' => $t('service_request.title'),
        'href' => I18n::localizedPath($locale, '/solicitud'),
    ];
}
$footerLink = 'inline-flex text-sm text-muted transition hover:text-teal-dark hover:underline underline-offset-4 focus:outline-none focus-visible:ring-4 focus-visible:ring-teal/15';
$footerNotes = isset($footerNotes) && is_array($footerNotes) && $footerNotes !== []
    ? array_values(array_map('strval', $footerNotes))
    : [$t('footer.disclaimer')];
?>
<footer class="border-t border-line bg-paper">
    <div class="mx-auto w-full max-w-[1500px] px-4 py-14 sm:px-6">
        <div class="grid gap-10 lg:grid-cols-[1.4fr_repeat(3,1fr)] lg:gap-8">
            <div>
                <a class="group inline-flex items-center focus:outline-none focus-visible:ring-4 focus-visible:ring-teal/15"
                   href="<?= e(I18n::localizedPath($locale, '/')) ?>" aria-label="Origen Salud">
                    <img src="/assets/logos/origen_salud_logo.svg" alt="Origen Salud" class="h-10 w-auto" width="1070" height="336" loading="lazy" decoding="async">
                </a>
                <p class="mt-4 max-w-sm text-sm leading-relaxed text-muted"><?= e($t('footer.tagline')) ?></p>
            </div>

            <div>
                <h3 class="text-xs font-semibold uppercase tracking-[0.18em] text-ink"><?= e($t('footer.product')) ?></h3>
                <ul class="mt-4 flex flex-col gap-2.5">
                    <?php foreach ($footerProduct as $item): ?>
                        <li><a class="<?= $footerLink ?>" href="<?= e($item['href']) ?>"><?= e($item['label']) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div>
                <h3 class="text-xs font-semibold uppercase tracking-[0.18em] text-ink"><?= e($t('footer.company')) ?></h3>
                <ul class="mt-4 flex flex-col gap-2.5">
                    <?php foreach ($footerCompany as $item): ?>
                        <li><a class="<?= $footerLink ?>" href="<?= e($item['href']) ?>"><?= e($item['label']) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div>
                <h3 class="text-xs font-semibold uppercase tracking-[0.18em] text-ink"><?= e($t('footer.legal')) ?></h3>
                <ul class="mt-4 flex flex-col gap-2.5">
                    <li><a class="<?= $footerLink ?>" href="<?= e(I18n::localizedPath($locale, '/terminos')) ?>"><?= e($t('footer.legal_terms')) ?></a></li>
                    <li><a class="<?= $footerLink ?>" href="<?= e(I18n::localizedPath($locale, '/privacidad')) ?>"><?= e($t('footer.legal_privacy')) ?></a></li>
                </ul>
            </div>
        </div>

        <div class="mt-12 flex flex-col gap-3 border-t border-line pt-6 text-xs leading-relaxed text-muted sm:flex-row sm:items-center sm:justify-between">
            <p><?= e($t('footer.rights', ['%year%' => $year])) ?></p>
            <div class="flex max-w-2xl flex-col gap-1 sm:text-end">
                <?php foreach ($footerNotes as $footerNote): ?>
                <p><?= e($footerNote) ?></p>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</footer>
<!-- Cloudflare Web Analytics -->
<script type='module' src='https://static.cloudflareinsights.com/beacon.min.js' data-cf-beacon='{"token": "68c151d262ac4cdeb423fb54ba70bb80"}'>
</script><!-- End Cloudflare Web Analytics -->
