<?php

declare(strict_types=1);

use OrigenSalud\Web\I18n;

?>
<section class="section relative overflow-hidden">
    <img src="/assets/logos/salud-bienestar.svg" alt="" aria-hidden="true" decoding="async"
         style="opacity: 0.05; width: 20rem; height: 20rem; left: calc(50% + 19rem); top: 0; transform: translateX(-50%); z-index: 0;"
         class="pointer-events-none absolute hidden select-none object-contain sm:block">
    <div class="container narrow" style="position: relative; z-index: 1;">
        <span class="eyebrow"><?= e($t('about.eyebrow')) ?></span>
        <h1><?= e($t('about.title')) ?></h1>
        <p class="lead"><?= e($t('about.lead')) ?></p>
    </div>
</section>

<section class="section section-alt">
    <div class="container">
        <div class="cards">
            <article class="card">
                <h2><?= e($t('about.mission_title')) ?></h2>
                <p><?= e($t('about.mission_text')) ?></p>
            </article>
            <article class="card">
                <h2><?= e($t('about.scope_title')) ?></h2>
                <p><?= e($t('about.scope_text')) ?></p>
            </article>
            <article class="card">
                <h2><?= e($t('about.interoperability_title')) ?></h2>
                <p><?= e($t('about.interoperability_text')) ?></p>
            </article>
            <article class="card">
                <h2><?= e($t('about.catalogs_title')) ?></h2>
                <p><?= e($t('about.catalogs_text')) ?></p>
            </article>
            <article class="card">
                <h2><?= e($t('about.region_title')) ?></h2>
                <p><?= e($t('about.region_text')) ?></p>
            </article>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="section-head">
            <span class="eyebrow"><?= e($t('about.principles_title')) ?></span>
            <h2><?= e($t('about.principles_title')) ?></h2>
        </div>
        <ol class="principles">
            <li>
                <strong><?= e($t('about.principle_1_title')) ?></strong>
                <p><?= e($t('about.principle_1_text')) ?></p>
            </li>
            <li>
                <strong><?= e($t('about.principle_2_title')) ?></strong>
                <p><?= e($t('about.principle_2_text')) ?></p>
            </li>
            <li>
                <strong><?= e($t('about.principle_3_title')) ?></strong>
                <p><?= e($t('about.principle_3_text')) ?></p>
            </li>
        </ol>
    </div>
</section>

<section class="cta">
    <div class="container">
        <div class="mb-8 flex flex-col items-start gap-4 rounded-2xl bg-white p-4 shadow-card sm:flex-row sm:items-center sm:gap-5 sm:p-5">
            <img src="/assets/logos/salud-bienestar.svg" alt="康 (kāng)" decoding="async"
                 style="height: 4.5rem; width: auto;"
                 class="shrink-0 select-none object-contain">
            <div class="min-w-0">
                <p class="max-w-none text-lg font-semibold tracking-tight text-ink"><?= e($t('about.kang_title')) ?></p>
                <p class="mt-1 max-w-none text-sm leading-relaxed text-ink-soft"><?= e($t('about.kang_text')) ?></p>
            </div>
        </div>

        <div class="cta-inner">
            <div>
                <h2><?= e($t('about.cta_title')) ?></h2>
                <p><?= e($t('about.cta_text')) ?></p>
            </div>
            <div class="hero-actions">
                <a class="button button-light" href="<?= e($browseUrl) ?>"><?= e($t('nav.browse')) ?></a>
                <a class="button button-ghost" href="<?= e($contactUrl) ?>"><?= e($t('nav.contact')) ?></a>
            </div>
        </div>
    </div>
</section>
