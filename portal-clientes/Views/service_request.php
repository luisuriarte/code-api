<?php
/** @var string $locale */
/** @var callable $t */
/** @var string $csrfToken */
/** @var array<string, mixed> $request */
/** @var list<array<string, mixed>> $items */
/** @var list<array<string, mixed>> $events */
/** @var list<string> $allowed_status */

$status = (string) ($request['status'] ?? '');
$needsInformation = in_array($status, ['additional_information_required', 'needs_info'], true);
$canCancel = in_array('cancelled', $allowed_status, true);

// Formateador numérico compartido: mismos separadores que en /admin y /solicitud.
require dirname(__DIR__, 2) . '/portal/Views/partials/format.php';
?>
<div class="grid gap-6">
    <section class="surface-card">
        <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-teal"><?= e($t('customer.service.reference')) ?></p>
                <h1 class="ui-title mt-1"><?= e((string) ($request['reference'] ?? ('SR-' . (string) $request['id']))) ?></h1>
                <p class="mt-2 text-sm text-muted"><?= e($t('customer.service.detail_hint')) ?></p>
            </div>
            <span class="rounded-full bg-paper px-3 py-1.5 text-sm font-semibold text-ink-soft">
                <?= e($t('customer.service.request_status.' . $status)) ?>
            </span>
        </div>

        <dl class="grid gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wider text-muted"><?= e($t('customer.service.created_at')) ?></dt>
                <dd class="mt-1 text-sm text-ink"><?= e((string) ($request['created_at'] ?? '')) ?></dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wider text-muted"><?= e($t('customer.service.organization')) ?></dt>
                <dd class="mt-1 text-sm text-ink"><?= e((string) ($organization['display_name'] ?? '')) ?></dd>
            </div>
        </dl>

        <?php if ($needsInformation): ?>
            <div class="mt-6 rounded-xl border border-amber-200 bg-amber-50 p-4">
                <h2 class="text-sm font-semibold text-ink"><?= e($t('customer.service.information_request')) ?></h2>
                <p class="mt-2 whitespace-pre-line text-sm text-ink-soft"><?= e((string) ($request['information_request'] ?? '')) ?></p>
                <form method="post" action="/portal-clientes/<?= e($locale) ?>/servicios/requests/<?= (int) $request['id'] ?>/answer" class="mt-4 grid gap-3">
                    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                    <label class="text-sm font-semibold text-ink" for="request-answer"><?= e($t('customer.service.information_answer')) ?></label>
                    <textarea class="form-field" id="request-answer" name="answer" rows="4" maxlength="2000" required></textarea>
                    <div><button class="btn-primary" type="submit"><?= e($t('customer.service.answer_submit')) ?></button></div>
                </form>
            </div>
        <?php endif; ?>
    </section>

    <section class="surface-card">
        <h2 class="text-lg font-semibold tracking-tight text-ink"><?= e($t('customer.service.services_requested')) ?></h2>
        <?php if ($items === []): ?>
            <p class="mt-3 text-sm text-muted"><?= e($t('customer.service.no_services')) ?></p>
        <?php else: ?>
            <ul class="mt-4 grid gap-2 sm:grid-cols-2">
                <?php foreach ($items as $item): ?>
                    <?php
                    $productNotes = trim((string) ($item['product_notes'] ?? ''));
                    $productPrice = $item['product_price'] ?? null;
                    $productCurrency = trim((string) ($item['product_currency'] ?? ''));
                    ?>
                    <li class="rounded-xl border border-line bg-paper px-4 py-3">
                        <span class="block text-xs font-semibold uppercase tracking-wider text-teal"><?= e((string) $item['code']) ?></span>
                        <span class="block text-sm text-ink"><?= e((string) $item['name']) ?></span>
                        <?php if ($productNotes !== ''): ?>
                            <span class="mt-1 block text-xs leading-relaxed text-muted"><?= e($productNotes) ?></span>
                        <?php endif; ?>
                        <span class="mt-1 block text-xs font-semibold text-teal">
                            <?php if (is_int($productPrice) || is_float($productPrice)): ?>
                                <?= e($formatNumber($productPrice) . ' ' . ($productCurrency !== '' ? $productCurrency : $t('customer.service.currency_unspecified'))) ?>
                            <?php else: ?>
                                <?= e($t('customer.service.price_on_request')) ?>
                            <?php endif; ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="surface-card">
        <h2 class="text-lg font-semibold tracking-tight text-ink"><?= e($t('customer.service.detail')) ?></h2>
        <?php if ($events === []): ?>
            <p class="mt-3 text-sm text-muted"><?= e($t('customer.service.internal_note_hidden')) ?></p>
        <?php else: ?>
            <ol class="mt-4 grid gap-3">
                <?php foreach ($events as $event): ?>
                    <li class="rounded-xl border border-line px-4 py-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-sm font-semibold text-ink"><?= e($t('customer.service.event.' . (string) $event['operation'])) ?></span>
                            <span class="text-xs text-muted"><?= e((string) $event['occurred_at']) ?></span>
                        </div>
                        <?php if (is_string($event['note'] ?? null) && ($event['note'] ?? '') !== ''): ?>
                            <p class="mt-2 whitespace-pre-line text-sm text-ink-soft"><?= e((string) $event['note']) ?></p>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>

    <?php if ($canCancel): ?>
        <section class="surface-card">
            <h2 class="text-lg font-semibold tracking-tight text-ink"><?= e($t('customer.service.cancel')) ?></h2>
            <form method="post" action="/portal-clientes/<?= e($locale) ?>/servicios/requests/<?= (int) $request['id'] ?>/cancel" class="mt-4 grid gap-3 sm:max-w-xl">
                <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                <label class="text-sm font-semibold text-ink" for="cancel-reason"><?= e($t('customer.service.note')) ?></label>
                <textarea class="form-field" id="cancel-reason" name="reason" rows="2" maxlength="500"></textarea>
                <div><button class="btn-secondary" type="submit"><?= e($t('customer.service.cancel_submit')) ?></button></div>
            </form>
        </section>
    <?php endif; ?>
</div>
