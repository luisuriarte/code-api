<?php

declare(strict_types=1);

/** @var array<string, mixed> $request */
/** @var list<array<string, mixed>> $items */
/** @var list<array<string, mixed>> $events */
/** @var list<string> $statuses */
/** @var list<string> $allowed */
/** @var array<string, mixed>|null $flash */
/** @var array<string, mixed>|null $current */

require dirname(__DIR__, 2) . '/admin/_flash.php';
require dirname(__DIR__, 2) . '/partials/format.php';
$requestId = (int) ($request['id'] ?? 0);
?>
<section class="space-y-6">
    <div class="ui-card ui-card-pad">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="ui-subtitle"><?= e($t('admin.commercial.requests')) ?></p>
                <h1 class="ui-title ui-code"><?= e((string) ($request['reference'] ?? ('#' . $requestId))) ?></h1>
            </div>
            <div class="flex items-center gap-2">
                <span class="ui-badge"><?= e((string) $request['status']) ?></span>
                <a class="ui-btn ui-btn-ghost" href="/operaciones/commercial/requests/<?= $requestId ?>/pdf" target="_blank" rel="noopener noreferrer"><?= e($t('admin.commercial.pdf_preview')) ?></a>
            </div>
        </div>
        <dl class="ui-grid mt-5">
            <div><dt class="ui-label"><?= e($t('admin.commercial.col_organization')) ?></dt><dd><?= e((string) ($request['organization_name'] ?? '')) ?></dd></div>
            <div><dt class="ui-label"><?= e($t('admin.commercial.requested_by')) ?></dt><dd><?= e((string) ($request['requested_by_email'] ?? '')) ?></dd></div>
            <div><dt class="ui-label"><?= e($t('admin.commercial.linked_client')) ?></dt><dd class="ui-code"><?= e((string) ($request['invoice_ninja_client_id'] ?? $t('admin.commercial.no_link'))) ?></dd></div>
            <div><dt class="ui-label"><?= e($t('admin.commercial.resolution_note')) ?></dt><dd><?= e((string) ($request['resolution_note'] ?? $t('admin.commercial.not_available'))) ?></dd></div>
        </dl>
    </div>

    <div class="ui-card ui-card-pad">
        <h2 class="ui-title"><?= e($t('admin.commercial.col_services')) ?></h2>
        <?php if ($items === []): ?>
            <p class="ui-empty"><?= e($t('admin.commercial.empty')) ?></p>
        <?php else: ?>
            <ul class="mt-4 grid gap-2 sm:grid-cols-2">
                <?php foreach ($items as $item): ?>
                    <?php
                    $productNotes = trim((string) ($item['product_notes'] ?? ''));
                    $productPrice = $item['product_price'] ?? null;
                    $productCurrency = trim((string) ($item['product_currency'] ?? ''));
                    ?>
                    <li class="rounded-xl border border-line p-3">
                        <span class="ui-code"><?= e((string) $item['code']) ?></span> · <?= e((string) $item['name']) ?>
                        <?php if ($productNotes !== ''): ?>
                            <p class="mt-1.5 text-xs leading-relaxed text-muted"><?= e($productNotes) ?></p>
                        <?php endif; ?>
                        <p class="mt-1.5 text-xs font-semibold text-teal">
                            <?php if (is_int($productPrice) || is_float($productPrice)): ?>
                                <?= e($formatNumber($productPrice) . ' ' . ($productCurrency !== '' ? $productCurrency : $t('admin.commercial.currency_unspecified'))) ?>
                            <?php else: ?>
                                <?= e($t('admin.commercial.price_on_request')) ?>
                            <?php endif; ?>
                        </p>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <div class="ui-card ui-card-pad">
        <h2 class="ui-title"><?= e($t('admin.commercial.change_status')) ?></h2>
        <form method="post" action="/operaciones/commercial/requests/<?= $requestId ?>/status" class="ui-grid mt-4">
            <input type="hidden" name="_csrf" value="<?= e(\OrigenSalud\Portal\Services\Csrf::token()) ?>">
            <div>
                <label class="ui-label" for="new-status"><?= e($t('admin.commercial.request_status_filter')) ?></label>
                <select class="ui-input" id="new-status" name="status" required>
                    <?php foreach ($allowed as $option): ?>
                        <option value="<?= e($option) ?>"><?= e($option) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="ui-label" for="status-reason"><?= e($t('admin.commercial.reason')) ?></label>
                <input class="ui-input" id="status-reason" name="reason" maxlength="64">
            </div>
            <div>
                <label class="ui-label" for="status-visibility"><?= e($t('admin.commercial.visibility')) ?></label>
                <select class="ui-input" id="status-visibility" name="visibility">
                    <option value="internal"><?= e($t('admin.commercial.visibility_internal')) ?></option>
                    <option value="client_visible"><?= e($t('admin.commercial.visibility_client')) ?></option>
                </select>
            </div>
            <div>
                <label class="ui-label" for="resolution-note"><?= e($t('admin.commercial.resolution_note')) ?></label>
                <textarea class="ui-input" id="resolution-note" name="resolution_note" rows="2" maxlength="2000"></textarea>
            </div>
            <div class="flex items-end"><button class="ui-btn" type="submit" <?= $allowed === [] ? 'disabled' : '' ?>><?= e($t('admin.commercial.change_status')) ?></button></div>
        </form>
    </div>

    <div class="ui-grid">
        <div class="ui-card ui-card-pad">
            <h2 class="ui-title"><?= e($t('admin.commercial.request_information')) ?></h2>
            <form method="post" action="/operaciones/commercial/requests/<?= $requestId ?>/information" class="ui-stack mt-4">
                <input type="hidden" name="_csrf" value="<?= e(\OrigenSalud\Portal\Services\Csrf::token()) ?>">
                <label class="ui-label" for="info-message"><?= e($t('admin.commercial.info_requested')) ?></label>
                <textarea class="ui-input" id="info-message" name="message" rows="3" maxlength="2000" required></textarea>
                <div><button class="ui-btn" type="submit"><?= e($t('admin.commercial.request_information_submit')) ?></button></div>
            </form>
        </div>
        <div class="ui-card ui-card-pad">
            <h2 class="ui-title"><?= e($t('admin.commercial.internal_note')) ?></h2>
            <form method="post" action="/operaciones/commercial/requests/<?= $requestId ?>/note" class="ui-stack mt-4">
                <input type="hidden" name="_csrf" value="<?= e(\OrigenSalud\Portal\Services\Csrf::token()) ?>">
                <label class="ui-label" for="internal-note"><?= e($t('admin.commercial.note')) ?></label>
                <textarea class="ui-input" id="internal-note" name="note" rows="3" maxlength="2000" required></textarea>
                <div><button class="ui-btn ui-btn-ghost" type="submit"><?= e($t('admin.commercial.internal_note_submit')) ?></button></div>
            </form>
        </div>
    </div>

    <div class="ui-card ui-card-pad">
        <h2 class="ui-title"><?= e($t('admin.commercial.events')) ?></h2>
        <?php if ($events === []): ?>
            <p class="ui-empty"><?= e($t('admin.commercial.no_history')) ?></p>
        <?php else: ?>
            <div class="ui-table-wrap">
                <table class="ui-table">
                    <thead><tr>
                        <th class="ui-th"><?= e($t('admin.commercial.when')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.operation')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.visibility')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.col_status')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.actor')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.reason')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.note')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($events as $event): ?>
                        <tr>
                            <td class="ui-td"><?= e((string) $event['occurred_at']) ?></td>
                            <td class="ui-td"><?= e((string) $event['operation']) ?></td>
                            <td class="ui-td"><?= e((string) $event['visibility']) ?></td>
                            <td class="ui-td"><?= e(trim((string) ($event['from_status'] ?? '')) . ' → ' . trim((string) ($event['to_status'] ?? ''))) ?></td>
                            <td class="ui-td ui-code"><?= e((string) ($event['actor_admin_user_id'] ?? $event['actor_user_id'] ?? '')) ?></td>
                            <td class="ui-td"><?= e((string) ($event['reason'] ?? '')) ?></td>
                            <td class="ui-td"><?= e((string) ($event['note'] ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>
