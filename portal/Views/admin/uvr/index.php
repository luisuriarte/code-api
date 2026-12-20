<?php

declare(strict_types=1);

/** @var list<array<string, mixed>> $valuations */
/** @var array<string, mixed> $current */
/** @var array<string, string|bool> $uvrFilters */
/** @var list<string> $uvrCatalogOptions */
/** @var list<string> $uvrSpecialtyOptions */

// Despliegue parcial: si el controlador aún no pasa estas variables, el
// listado sigue renderizándose con el comportamiento anterior.
$uvrFilters = is_array($uvrFilters ?? null) ? $uvrFilters : [];
$uvrCatalogOptions = is_array($uvrCatalogOptions ?? null) ? $uvrCatalogOptions : [];
$uvrSpecialtyOptions = is_array($uvrSpecialtyOptions ?? null) ? $uvrSpecialtyOptions : [];

require __DIR__ . '/_nav.php';

$uvrPermissions = is_array($current['permissions'] ?? null) ? $current['permissions'] : [];
$uvrCanPublish = \OrigenSalud\Portal\Admin\Rbac::hasPermission($uvrPermissions, 'catalog.publish');
$uvrStatusOptions = ['draft', 'review', 'reviewed', 'approved', 'published', 'deprecated', 'retired'];
$uvrFilterValue = static function (string $key) use ($uvrFilters): string {
    return (string) ($uvrFilters[$key] ?? '');
};
?>
<article class="ui-card ui-card-pad">
    <div class="mb-5 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h2 class="text-lg font-semibold text-ink"><?= e($t('admin.uvr.a')) ?></h2>
            <p class="ui-subtitle"><?= e($t('admin.uvr.derived_note')) ?></p>
        </div>
        <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-mint text-teal-dark">
            <i data-lucide="table-properties" class="h-5 w-5"></i>
        </span>
    </div>

    <form method="get" action="/admin/uvr" class="ui-grid items-end mb-5">
        <div>
            <label for="uvr-filter-catalog" class="ui-label"><?= e($t('admin.uvr.col_catalog')) ?></label>
            <select id="uvr-filter-catalog" name="catalog" class="ui-input">
                <option value=""><?= e($t('admin.select')) ?></option>
                <?php foreach ($uvrCatalogOptions as $catalogCode): ?>
                    <option value="<?= e($catalogCode) ?>" <?= $catalogCode === $uvrFilterValue('catalog') ? 'selected' : '' ?>>
                        <?= e($catalogCode) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="uvr-filter-specialty" class="ui-label"><?= e($t('admin.uvr.col_specialty')) ?></label>
            <select id="uvr-filter-specialty" name="specialty" class="ui-input">
                <option value=""><?= e($t('admin.select')) ?></option>
                <?php foreach ($uvrSpecialtyOptions as $specialty): ?>
                    <option value="<?= e($specialty) ?>" <?= $specialty === $uvrFilterValue('specialty') ? 'selected' : '' ?>>
                        <?= e($specialty) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="uvr-filter-status" class="ui-label"><?= e($t('admin.uvr.col_status')) ?></label>
            <select id="uvr-filter-status" name="review_status" class="ui-input">
                <option value=""><?= e($t('admin.select')) ?></option>
                <?php foreach ($uvrStatusOptions as $status): ?>
                    <option value="<?= e($status) ?>" <?= $status === $uvrFilterValue('review_status') ? 'selected' : '' ?>>
                        <?= e($status) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="uvr-filter-link" class="ui-label"><?= e($t('admin.uvr.col_link_status')) ?></label>
            <select id="uvr-filter-link" name="link_status" class="ui-input">
                <option value=""><?= e($t('admin.select')) ?></option>
                <?php foreach (['draft', 'reviewed', 'approved', 'deprecated'] as $status): ?>
                    <option value="<?= e($status) ?>" <?= $status === $uvrFilterValue('link_status') ? 'selected' : '' ?>>
                        <?= e($status) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="uvr-filter-version" class="ui-label"><?= e($t('admin.uvr.col_version')) ?></label>
            <input id="uvr-filter-version" name="version" class="ui-input" maxlength="100"
                   value="<?= e($uvrFilterValue('version')) ?>">
        </div>
        <div>
            <label for="uvr-filter-original" class="ui-label"><?= e($t('admin.uvr.col_original_code')) ?></label>
            <input id="uvr-filter-original" name="original_code" class="ui-input" maxlength="100"
                   value="<?= e($uvrFilterValue('original_code')) ?>">
        </div>
        <div>
            <label for="uvr-filter-canonical" class="ui-label"><?= e($t('admin.uvr.col_canonical_code')) ?></label>
            <input id="uvr-filter-canonical" name="canonical_code" class="ui-input" maxlength="100"
                   value="<?= e($uvrFilterValue('canonical_code')) ?>">
        </div>
        <div>
            <label for="uvr-filter-q" class="ui-label"><?= e($t('admin.search')) ?></label>
            <input id="uvr-filter-q" name="q" class="ui-input" maxlength="100"
                   value="<?= e($uvrFilterValue('q')) ?>">
        </div>
        <div class="flex items-center gap-2 pb-1">
            <input id="uvr-filter-pending" type="checkbox" name="only_pending" value="1"
                   class="ui-checkbox" <?= !empty($uvrFilters['only_pending']) ? 'checked' : '' ?>>
            <label for="uvr-filter-pending" class="ui-label mb-0"><?= e($t('admin.uvr.only_pending')) ?></label>
        </div>
        <div>
            <button type="submit" class="ui-btn ui-btn-sm"><?= e($t('admin.uvr.filter_submit')) ?></button>
            <a href="/admin/uvr" class="ml-2 text-xs font-semibold no-underline hover:underline">
                <?= e($t('admin.uvr.filter_clear')) ?>
            </a>
        </div>
    </form>

    <?php if ($valuations === []): ?>
        <p class="ui-empty"><?= e($t('admin.uvr.empty')) ?></p>
    <?php else: ?>
        <div class="ui-table-wrap">
            <table class="ui-table">
                <thead>
                <tr>
                    <th class="ui-th"><?= e($t('admin.uvr.col_code')) ?></th>
                    <th class="ui-th"><?= e($t('admin.uvr.col_original_code')) ?></th>
                    <th class="ui-th"><?= e($t('admin.uvr.col_specialty')) ?></th>
                    <th class="ui-th"><?= e($t('admin.uvr.col_version')) ?></th>
                    <th class="ui-th"><?= e($t('admin.uvr.col_validity')) ?></th>
                    <th class="ui-th"><?= e($t('admin.uvr.col_components')) ?></th>
                    <th class="ui-th"><?= e($t('admin.uvr.col_total')) ?></th>
                    <th class="ui-th"><?= e($t('admin.uvr.col_importe')) ?></th>
                    <th class="ui-th"><?= e($t('admin.uvr.col_status')) ?></th>
                    <th class="ui-th"><?= e($t('admin.uvr.col_published')) ?></th>
                </tr>
                </thead>
                <tbody class="divide-y divide-line">
                <?php foreach ($valuations as $valuation): ?>
                    <?php
                    $uvrId = (int) ($valuation['valuation_id'] ?? 0);
                    $uvrImporte = is_array($valuation['importe'] ?? null) ? $valuation['importe'] : null;
                    ?>
                    <tr class="transition hover:bg-paper/60">
                        <td class="ui-td">
                            <code class="ui-code"><?= e((string) ($valuation['subject_code'] ?? $valuation['service_item_id'] ?? '')) ?></code>
                            <?php if (($valuation['valuation_kind'] ?? '') === 'prestacion'): ?>
                                <span class="mt-0.5 block text-xs text-muted">
                                    <?= e($t('admin.uvr.prestacion')) ?>:
                                    <?= e((string) ($valuation['prestacion_name'] ?? '')) ?>
                                    · <?= e($t('admin.uvr.profile')) ?>:
                                    <?= e((string) ($valuation['profile_code'] ?? '')) ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="ui-td">
                            <code class="ui-code"><?= e((string) ($valuation['original_codes_label'] ?? $valuation['original_code'] ?? '')) ?></code>
                            <?php if ((string) ($valuation['catalog_code'] ?? '') !== ''): ?>
                                <span class="mt-0.5 block text-xs text-muted"><?= e((string) $valuation['catalog_code']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="ui-td">
                            <?= e((string) ($valuation['scope'] ?? '')) ?>
                            <?php if ((string) ($valuation['jurisdiction'] ?? '') !== ''): ?>
                                <span class="mt-0.5 block text-xs text-muted"><?= e((string) $valuation['jurisdiction']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="ui-td"><?= e((string) ($valuation['version_tag'] ?? '')) ?></td>
                        <td class="ui-td">
                            <span class="block text-xs text-muted">
                                <?= e(substr((string) ($valuation['valid_from'] ?? ''), 0, 10)) ?>
                                —
                                <?= e(substr((string) ($valuation['valid_to'] ?? ''), 0, 10)) ?>
                            </span>
                        </td>
                        <td class="ui-td">
                            <span class="block text-xs text-muted">
                                <?= e($t('admin.uvr.work')) ?>: <?= $formatNumber($valuation['work_uvr'] ?? 0) ?>
                                · <?= e($t('admin.uvr.practice')) ?>: <?= $formatNumber($valuation['practice_expense_uvr'] ?? 0) ?>
                                · <?= e($t('admin.uvr.liability')) ?>: <?= $formatNumber($valuation['professional_liability_uvr'] ?? 0) ?>
                            </span>
                        </td>
                        <td class="ui-td font-semibold text-ink"><?= $formatNumber($valuation['total_uvr'] ?? 0) ?></td>
                        <td class="ui-td">
                            <?php if ($uvrImporte === null): ?>
                                <span class="text-muted"><?= e($t('admin.uvr.no_conversion')) ?></span>
                            <?php else: ?>
                                <span class="font-semibold text-ink"><?= e($formatNumber($uvrImporte['importe_referencial'] ?? 0) . ' ' . (string) ($uvrImporte['currency'] ?? '')) ?></span>
                                <span class="mt-0.5 block text-xs text-muted"><?= e($t('admin.uvr.estimated_note')) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="ui-td">
                            <code class="ui-code"><?= e((string) ($valuation['review_status'] ?? '')) ?></code>
                            <?php if ((string) ($valuation['link_review_status'] ?? '') !== ''): ?>
                                <span class="mt-0.5 block text-xs text-muted">
                                    <?= e($t('admin.uvr.col_link_status')) ?>:
                                    <?= e((string) $valuation['link_review_status']) ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="ui-td">
                            <span class="block"><?= e((string) ($valuation['published_at'] ?? '')) ?></span>
                            <?php if ($uvrCanPublish && ($valuation['review_status'] ?? '') === 'approved'): ?>
                            <form method="post" action="/admin/uvr/valuations/<?= $uvrId ?>/publish" class="mt-2">
                                <input type="hidden" name="<?= e(\OrigenSalud\Portal\Services\Csrf::FIELD) ?>"
                                       value="<?= e(\OrigenSalud\Portal\Services\Csrf::token()) ?>">
                                <button type="submit" class="ui-btn ui-btn-sm">
                                    <i data-lucide="send" class="h-3.5 w-3.5"></i>
                                    <?= e($t('admin.uvr.publish')) ?>
                                </button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</article>
</section>
