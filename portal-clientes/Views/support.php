<?php
/** @var callable $t */
/** @var string $baseUrl */
/** @var string $locale */
/** @var string $contact_url */
/** @var string $docs_url */
/** @var string|null $support_url */
/** @var bool $support_end_user_portal */
/** @var bool $sso_enabled */
/** @var bool $freescout_enabled */
/** @var list<array<string, mixed>> $tickets */
/** @var ?string $tickets_error */
/** @var ?array<string, mixed> $active_ticket */
/** @var ?array<string, mixed> $support_flash */
/** @var string $csrfToken */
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

<?php if (is_array($support_flash) && isset($support_flash['message'])): ?>
    <div class="mb-6 rounded-xl border px-4 py-3 text-sm <?= !empty($support_flash['ok']) ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-red-200 bg-red-50 text-red-800' ?>" role="status">
        <?= e((string) $support_flash['message']) ?>
    </div>
<?php endif; ?>

<?php if (!empty($sso_enabled)): ?>
<section class="surface-card mb-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="text-lg font-semibold tracking-tight text-ink">Portal de Soporte (Acceso directo SSO)</h2>
            <p class="mt-1 text-sm text-muted">Ingresá automáticamente a tus tickets en FreeScout con tu organización activa, sin volver a escribir contraseña.</p>
        </div>
        <form method="post" action="<?= e($baseUrl . '/' . $locale . '/support/sso') ?>">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
            <button type="submit" class="btn-primary !mt-0">Abrir Soporte</button>
        </form>
    </div>
</section>
<?php endif; ?>

<?php if (!empty($freescout_enabled)): ?>
<div class="mb-6 grid gap-6 lg:grid-cols-[minmax(0,1.25fr)_minmax(320px,1fr)] lg:items-start">
    <section class="surface-card">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-4">
            <h2 class="text-lg font-semibold tracking-tight text-ink">Mis tickets de soporte</h2>
            <span class="rounded-full bg-mint px-3 py-1 text-xs font-semibold text-teal-dark"><?= count($tickets) ?></span>
        </div>

        <?php if ($tickets_error !== null): ?>
            <p class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                No pudimos consultar tus tickets en este momento.
            </p>
        <?php elseif ($tickets === []): ?>
            <p class="mt-4 text-sm text-muted">Todavía no tenés tickets registrados con tu correo.</p>
        <?php else: ?>
            <ul class="mt-4 space-y-2">
                <?php foreach ($tickets as $tk): ?>
                    <?php $isSelected = is_array($active_ticket) && (int) ($active_ticket['id'] ?? 0) === (int) $tk['id']; ?>
                    <li>
                        <a href="<?= e($baseUrl . '/' . $locale . '/support?ticket=' . (int) $tk['id']) ?>"
                           class="block rounded-xl border px-4 py-3 transition <?= $isSelected ? 'border-teal bg-mint/40' : 'border-line bg-paper hover:border-teal/40' ?>">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-mono text-xs font-semibold text-teal">#<?= (int) ($tk['number'] ?: $tk['id']) ?></span>
                                <span class="rounded-full bg-white px-2.5 py-0.5 text-xs font-semibold text-ink-soft"><?= e((string) $tk['status']) ?></span>
                            </div>
                            <p class="mt-1 text-sm font-semibold text-ink"><?= e((string) $tk['subject']) ?></p>
                            <?php if (($tk['preview'] ?? '') !== ''): ?>
                                <p class="mt-1 line-clamp-2 text-xs text-muted"><?= e((string) $tk['preview']) ?></p>
                            <?php endif; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if (is_array($active_ticket)): ?>
            <div class="mt-6 border-t border-line pt-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-base font-semibold text-ink">
                        #<?= (int) ($active_ticket['number'] ?: $active_ticket['id']) ?> · <?= e((string) $active_ticket['subject']) ?>
                    </h3>
                    <span class="rounded-full bg-paper px-2.5 py-0.5 text-xs font-semibold text-ink-soft"><?= e((string) $active_ticket['status']) ?></span>
                </div>

                <div class="mt-4 space-y-3">
                    <?php foreach (($active_ticket['threads'] ?? []) as $th): ?>
                        <?php $isCustomer = ($th['type'] ?? '') === 'customer'; ?>
                        <div class="rounded-xl border px-4 py-3 <?= $isCustomer ? 'border-line bg-paper' : 'border-teal/30 bg-mint/30' ?>">
                            <div class="flex items-center justify-between gap-2 text-xs text-muted">
                                <strong class="text-ink"><?= e((string) $th['author']) ?></strong>
                                <span><?= e((string) $th['created_at']) ?></span>
                            </div>
                            <p class="mt-2 whitespace-pre-line text-sm text-ink-soft"><?= e((string) $th['body']) ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>

                <form method="post" action="<?= e($baseUrl . '/' . $locale . '/support/reply') ?>" class="mt-4 grid gap-3">
                    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="ticket_id" value="<?= (int) $active_ticket['id'] ?>">
                    <label for="support-reply-msg" class="text-sm font-semibold text-ink">Responder</label>
                    <textarea id="support-reply-msg" name="message" rows="3" minlength="2" maxlength="4000" required class="form-field" placeholder="Escribí tu respuesta..."></textarea>
                    <div><button type="submit" class="btn-primary !mt-0">Enviar respuesta</button></div>
                </form>
            </div>
        <?php endif; ?>
    </section>

    <section class="surface-card">
        <h2 class="text-lg font-semibold tracking-tight text-ink">Nuevo ticket de soporte</h2>
        <p class="mt-1 text-xs text-muted">Se enviará desde tu cuenta autenticada.</p>
        <form method="post" action="<?= e($baseUrl . '/' . $locale . '/support/create') ?>" class="mt-4 grid gap-4">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
            <div>
                <label for="support-subject" class="mb-1.5 block text-sm font-semibold text-ink-soft">Asunto *</label>
                <input id="support-subject" name="subject" type="text" minlength="3" maxlength="200" required class="form-field" placeholder="Ej.: Consulta sobre credenciales API">
            </div>
            <div>
                <label for="support-message" class="mb-1.5 block text-sm font-semibold text-ink-soft">Mensaje *</label>
                <textarea id="support-message" name="message" rows="5" minlength="5" maxlength="4000" required class="form-field" placeholder="Describí tu consulta o inconveniente..."></textarea>
            </div>
            <div><button type="submit" class="btn-primary !mt-0">Crear ticket</button></div>
        </form>
    </section>
</div>
<?php endif; ?>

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
