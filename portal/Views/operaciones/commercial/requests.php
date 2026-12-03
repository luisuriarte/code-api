<?php

declare(strict_types=1);

/** @var list<array<string, mixed>> $requests */
/** @var list<string> $statuses */
/** @var string|null $status */
/** @var int|null $organization_id */
/** @var array<string, mixed>|null $flash */

require dirname(__DIR__, 2) . '/admin/_flash.php';
?>
<section class="space-y-6">
    <div class="ui-card ui-card-pad">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="ui-title"><?= e($t('admin.commercial.requests')) ?></h1>
                <p class="ui-subtitle"><?= e($t('admin.commercial.lead')) ?></p>
            </div>
            <a class="ui-btn ui-btn-ghost" href="/operaciones/commercial"><?= e($t('admin.commercial.nav')) ?></a>
        </div>

        <form method="get" action="/operaciones/commercial/requests" class="ui-grid mt-6">
            <div>
                <label class="ui-label" for="request-status"><?= e($t('admin.commercial.request_status_filter')) ?></label>
                <select class="ui-input" id="request-status" name="status">
                    <option value=""><?= e($t('admin.commercial.all_statuses')) ?></option>
                    <?php foreach ($statuses as $option): ?>
                        <option value="<?= e($option) ?>" <?= $status === $option ? 'selected' : '' ?>><?= e($option) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="ui-label" for="request-org"><?= e($t('admin.commercial.col_organization')) ?></label>
                <input class="ui-input" id="request-org" name="organization_id" type="number" min="1" value="<?= $organization_id === null ? '' : (int) $organization_id ?>">
            </div>
            <div class="flex items-end"><button class="ui-btn" type="submit"><?= e($t('admin.commercial.filter_submit')) ?></button></div>
        </form>
    </div>

    <div class="ui-card ui-card-pad">
        <?php if ($requests === []): ?>
            <p class="ui-empty"><?= e($t('admin.commercial.empty')) ?></p>
        <?php else: ?>
            <div class="ui-table-wrap">
                <table class="ui-table">
                    <thead><tr>
                        <th class="ui-th"><?= e($t('admin.commercial.col_reference')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.col_organization')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.col_status')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.col_services')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.col_created')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.col_actions')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($requests as $request): ?>
                        <tr>
                            <td class="ui-td ui-code"><?= e((string) ($request['reference'] ?? ('#' . $request['id']))) ?></td>
                            <td class="ui-td"><?= e((string) ($request['organization_name'] ?? '')) ?></td>
                            <td class="ui-td"><?= e((string) $request['status']) ?></td>
                            <td class="ui-td"><?= (int) ($request['service_count'] ?? 0) ?></td>
                            <td class="ui-td"><?= e((string) $request['created_at']) ?></td>
                            <td class="ui-td"><a class="underline" href="/operaciones/commercial/requests/<?= (int) $request['id'] ?>"><?= e($t('admin.commercial.details')) ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>
