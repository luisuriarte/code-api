<?php
/** @var callable $t */
/** @var string $baseUrl */
/** @var string $locale */
/** @var string $csrfToken */
/** @var string $token */
/** @var bool $valid */
?>
<div class="mx-auto w-full max-w-md">
    <div class="mb-6 text-center">
        <a href="<?= e($baseUrl . '/' . $locale . '/') ?>" class="mx-auto mb-4 inline-flex" aria-label="Origen Salud">
            <img src="/assets/logos/origen_salud_logo.svg" alt="Origen Salud" class="h-16 w-auto" width="1070" height="336" decoding="async">
        </a>
        <h1 class="text-2xl font-semibold tracking-tight text-ink"><?= e($t('customer.reset.title')) ?></h1>
    </div>

    <div class="surface-card">
        <?php if (!$valid): ?>
            <p class="rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-sm font-semibold text-red-700" role="alert"><?= e($t('customer.reset.invalid')) ?></p>
        <?php else: ?>
            <form method="post" action="<?= e($baseUrl . '/' . $locale . '/reset/' . rawurlencode($token)) ?>" class="grid gap-4">
                <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                <div>
                    <label class="mb-1.5 block text-sm font-semibold text-ink-soft" for="password"><?= e($t('customer.reset.password')) ?></label>
                    <input class="form-field" id="password" name="password" type="password" minlength="12" required autocomplete="new-password">
                </div>
                <button class="btn-primary mt-2 w-full" type="submit"><?= e($t('customer.reset.submit')) ?></button>
            </form>
        <?php endif; ?>
    </div>
</div>
