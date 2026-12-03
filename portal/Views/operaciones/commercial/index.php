<?php

declare(strict_types=1);

/** @var string $query */
/** @var list<array<string, mixed>> $organizations */
/** @var list<array<string, mixed>> $reviews */
/** @var string $mode */
/** @var array<string, mixed>|null $flash */

require dirname(__DIR__, 2) . '/admin/_flash.php';
?>
<section class="space-y-6">
    <div class="ui-card ui-card-pad">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="ui-title"><?= e($t('admin.commercial.title')) ?></h1>
                <p class="ui-subtitle"><?= e($t('admin.commercial.lead')) ?></p>
            </div>
            <span class="ui-badge">
                <?= e($t('admin.commercial.mode')) ?>:
                <?= e($t('admin.commercial.mode_' . ($mode === 'http' ? 'http' : 'mock'))) ?>
            </span>
        </div>

        <form method="get" action="/operaciones/commercial" class="ui-stack mt-6 sm:flex sm:items-end">
            <div class="min-w-0 flex-1">
                <label class="ui-label" for="commercial-q"><?= e($t('admin.commercial.q_label')) ?></label>
                <input class="ui-input" id="commercial-q" name="q" value="<?= e($query) ?>" maxlength="120">
            </div>
            <button class="ui-btn" type="submit"><?= e($t('admin.commercial.q_submit')) ?></button>
        </form>
    </div>

    <div class="ui-card ui-card-pad">
        <h2 class="ui-title"><?= e($t('admin.commercial.organizations')) ?></h2>
        <?php if ($organizations === []): ?>
            <p class="ui-empty"><?= e($t('admin.commercial.empty')) ?></p>
        <?php else: ?>
            <div class="ui-table-wrap">
                <table class="ui-table">
                    <thead>
                    <tr>
                        <th class="ui-th"><?= e($t('admin.commercial.col_organization')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.col_tax_id')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.col_status')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.col_actions')) ?></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($organizations as $organization): ?>
                        <tr>
                            <td class="ui-td"><?= e((string) ($organization['display_name'] ?? '')) ?></td>
                            <td class="ui-td ui-code"><?= e((string) ($organization['tax_id_cuit'] ?? $organization['tax_id_normalized'] ?? '')) ?></td>
                            <td class="ui-td"><?= e((string) ($organization['status'] ?? '')) ?></td>
                            <td class="ui-td"><a class="underline" href="/operaciones/commercial/organizations/<?= (int) $organization['id'] ?>"><?= e($t('admin.commercial.details')) ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="ui-card ui-card-pad">
        <h2 class="ui-title"><?= e($t('admin.commercial.pending_reviews')) ?></h2>
        <?php if ($reviews === []): ?>
            <p class="ui-empty"><?= e($t('admin.commercial.no_reviews')) ?></p>
        <?php else: ?>
            <div class="ui-table-wrap">
                <table class="ui-table">
                    <thead>
                    <tr>
                        <th class="ui-th">#</th>
                        <th class="ui-th"><?= e($t('admin.commercial.col_organization')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.matched_by')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.col_actions')) ?></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($reviews as $review): ?>
                        <tr>
                            <td class="ui-td ui-code"><?= (int) $review['id'] ?></td>
                            <td class="ui-td"><?= e((string) ($review['display_name'] ?? '')) ?></td>
                            <td class="ui-td"><?= e((string) ($review['match_reason'] ?? '')) ?></td>
                            <td class="ui-td"><a class="underline" href="/operaciones/commercial/organizations/<?= (int) $review['organization_id'] ?>"><?= e($t('admin.commercial.resolve')) ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <p><a class="ui-btn ui-btn-ghost" href="/operaciones/commercial/requests"><?= e($t('admin.commercial.requests')) ?></a></p>
</section>
