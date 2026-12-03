<?php
/** @var callable $t */
/** @var string $baseUrl */
/** @var string $locale */
/** @var string $contact_url */
/** @var string $docs_url */
/** @var string|null $support_url */
/** @var bool $support_end_user_portal */
?>
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="text-2xl font-semibold tracking-tight text-ink sm:text-3xl"><?= e($t('customer.support.title')) ?></h1>
        <p class="mt-1 max-w-3xl text-sm text-muted"><?= e($t('customer.support.intro')) ?></p>
    </div>
    <a class="btn-secondary" href="<?= e($baseUrl . '/' . $locale . '/') ?>">
        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z"/></svg>
        <?= e($t('customer.nav.home')) ?>
    </a>
</div>

<?php if ($support_end_user_portal): ?>
<section class="surface-card mb-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="flex items-start gap-3">
            <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-mint text-teal">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="3.5"/><path d="m5.6 5.6 3.9 3.9M14.5 14.5l3.9 3.9M18.4 5.6l-3.9 3.9M9.5 14.5l-3.9 3.9"/></svg>
            </span>
            <div>
                <h2 class="text-lg font-semibold tracking-tight text-ink"><?= e($t('customer.support.portal_link')) ?></h2>
                <p class="mt-1 max-w-2xl text-sm text-muted"><?= e($t('customer.support.portal_hint')) ?></p>
            </div>
        </div>
        <?php if ($support_url !== null): ?>
            <a class="btn-primary !mt-0" href="<?= e($support_url) ?>" target="_blank" rel="noopener noreferrer">
                <?= e($t('customer.support.portal_link')) ?>
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-8 8M18 14v4a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4"/></svg>
            </a>
        <?php else: ?>
            <p class="rounded-xl border border-dashed border-line bg-paper p-3 text-sm text-muted"><?= e($t('customer.support.portal_unavailable')) ?></p>
        <?php endif; ?>
    </div>
</section>

<section class="surface-card mb-6">
    <h2 class="text-lg font-semibold tracking-tight text-ink"><?= e($t('customer.support.steps_title')) ?></h2>
    <ol class="mt-4 grid gap-4 sm:grid-cols-2">
        <?php foreach ([1, 2, 3, 4] as $step): ?>
            <li class="rounded-xl border border-line bg-paper p-4">
                <span class="flex size-7 items-center justify-center rounded-full bg-teal/10 text-xs font-semibold text-teal-dark"><?= $step ?></span>
                <h3 class="mt-3 text-sm font-semibold text-ink"><?= e($t('customer.support.step_' . $step . '_title')) ?></h3>
                <p class="mt-1 text-sm text-muted"><?= e($t('customer.support.step_' . $step . '_text')) ?></p>
            </li>
        <?php endforeach; ?>
    </ol>
</section>
<?php endif; ?>

<div class="grid gap-6 lg:grid-cols-2">
    <section class="surface-card">
        <h2 class="text-lg font-semibold tracking-tight text-ink"><?= e($t('customer.support.topics_title')) ?></h2>
        <ul class="mt-4 space-y-2 text-sm text-muted">
            <?php foreach (['topic_auth', 'topic_keys', 'topic_errors', 'topic_limits', 'topic_catalogs', 'topic_integration'] as $topic): ?>
                <li class="flex gap-2">
                    <span class="mt-1 size-1.5 shrink-0 rounded-full bg-teal" aria-hidden="true"></span>
                    <span><?= e($t('customer.support.' . $topic)) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <section class="surface-card">
        <h2 class="text-lg font-semibold tracking-tight text-ink"><?= e($t('customer.support.followup_title')) ?></h2>
        <p class="mt-3 text-sm text-muted"><?= e($t('customer.support.followup_email')) ?></p>
        <?php if ($support_end_user_portal): ?>
            <p class="mt-2 text-sm text-muted"><?= e($t('customer.support.followup_portal')) ?></p>
        <?php endif; ?>
        <p class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="note">
            <?= e($t('customer.support.warning')) ?>
        </p>
    </section>
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <a class="surface-card flex items-center justify-between gap-3 transition hover:border-teal/40 hover:bg-mint" href="<?= e($contact_url) ?>">
        <span class="flex items-center gap-3">
            <svg class="size-5 shrink-0 text-teal" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
            <span>
                <span class="block text-sm font-semibold text-ink"><?= e($t('customer.support.contact_link')) ?></span>
                <span class="block text-xs text-muted"><?= e($t('customer.support.contact_hint')) ?></span>
            </span>
        </span>
        <svg class="size-4 text-teal" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
    </a>

    <a class="surface-card flex items-center justify-between gap-3 transition hover:border-teal/40 hover:bg-mint" href="<?= e($docs_url) ?>">
        <span class="flex items-center gap-3">
            <svg class="size-5 shrink-0 text-teal" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5a2 2 0 0 1 2-2h12v18H6a2 2 0 0 1-2-2zM8 7h8M8 11h8M8 15h5"/></svg>
            <span class="block text-sm font-semibold text-ink"><?= e($t('customer.docs.title')) ?></span>
        </span>
        <svg class="size-4 text-teal" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
    </a>
</div>
