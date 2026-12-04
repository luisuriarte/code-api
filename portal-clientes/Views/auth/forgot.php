<?php
/** @var callable $t */
/** @var string $baseUrl */
/** @var string $locale */
/** @var string $csrfToken */
?>
<div class="mx-auto w-full max-w-md">
    <div class="mb-6 text-center">
        <a href="<?= e($baseUrl . '/' . $locale . '/') ?>" class="mx-auto mb-4 inline-flex" aria-label="Origen Salud">
            <img src="/assets/logos/origen_salud_logo.svg" alt="Origen Salud" class="h-16 w-auto" width="1070" height="336" decoding="async">
        </a>
        <h1 class="text-2xl font-semibold tracking-tight text-ink"><?= e($t('customer.forgot.title')) ?></h1>
        <p class="mt-2 text-sm text-muted"><?= e($t('customer.forgot.intro')) ?></p>
    </div>

    <div class="surface-card">
        <form method="post" action="<?= e($baseUrl . '/' . $locale . '/forgot') ?>" class="grid gap-4">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-ink-soft" for="email"><?= e($t('customer.login.email')) ?></label>
                <input class="form-field" id="email" name="email" type="email" required autocomplete="username">
            </div>
            <button class="btn-primary mt-2 w-full" type="submit"><?= e($t('customer.forgot.submit')) ?></button>
        </form>

        <p class="mt-5 text-center text-sm">
            <a class="font-semibold text-teal transition hover:text-teal-dark" href="<?= e($baseUrl . '/' . $locale . '/login') ?>"><?= e($t('customer.nav.login')) ?></a>
        </p>
    </div>
</div>
