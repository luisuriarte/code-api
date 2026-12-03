<?php

declare(strict_types=1);

/** @var array<string, mixed> $organization */
/** @var array<string, mixed>|null $link */
/** @var list<array<string, mixed>> $history */
/** @var list<array<string, mixed>> $audit */
/** @var list<array<string, mixed>> $reviews */
/** @var array<int, list<array<string, mixed>>> $candidates */
/** @var array<string, mixed>|null $flash */

require dirname(__DIR__, 2) . '/admin/_flash.php';
$result = is_array($flash['values']['result'] ?? null) ? $flash['values']['result'] : [];
?>
<section class="space-y-6">
    <div class="ui-card ui-card-pad">
        <p class="ui-subtitle"><?= e($t('admin.commercial.organizations')) ?></p>
        <h1 class="ui-title"><?= e((string) ($organization['display_name'] ?? '')) ?></h1>
        <dl class="ui-grid mt-5">
            <div><dt class="ui-label"><?= e($t('admin.commercial.col_tax_id')) ?></dt><dd class="ui-code"><?= e((string) ($organization['tax_id_cuit'] ?? $organization['tax_id_normalized'] ?? $t('admin.commercial.not_available'))) ?> <?= e('(' . (string) ($organization['tax_id_kind'] ?? 'unverified') . ')') ?></dd></div>
            <div><dt class="ui-label"><?= e($t('admin.commercial.col_status')) ?></dt><dd><?= e((string) ($organization['status'] ?? '')) ?></dd></div>
            <div><dt class="ui-label"><?= e($t('admin.commercial.linked_client')) ?></dt><dd class="ui-code"><?= e(is_array($link) && ($link['status'] ?? '') === 'active' ? (string) $link['invoice_ninja_client_id'] : $t('admin.commercial.no_link')) ?></dd></div>
        </dl>
    </div>

    <div class="ui-card ui-card-pad">
        <h2 class="ui-title"><?= e($t('admin.commercial.tax_id')) ?></h2>
        <p class="ui-subtitle"><?= e($t('admin.commercial.tax_id_hint')) ?></p>
        <form method="post" action="/operaciones/commercial/organizations/<?= (int) $organization['id'] ?>/tax-id" class="ui-stack mt-4">
            <input type="hidden" name="_csrf" value="<?= e(\OrigenSalud\Portal\Services\Csrf::token()) ?>">
            <div>
                <label class="ui-label" for="tax-id"><?= e($t('admin.commercial.tax_id')) ?></label>
                <input class="ui-input" id="tax-id" name="tax_id" value="<?= e((string) ($organization['tax_id_cuit'] ?? $organization['tax_id_normalized'] ?? '')) ?>" maxlength="32">
            </div>
            <div>
                <label class="ui-label" for="tax-kind"><?= e($t('admin.commercial.tax_id_kind')) ?></label>
                <?php $currentKind = (string) ($organization['tax_id_kind'] ?? 'unverified'); ?>
                <select class="ui-input" id="tax-kind" name="tax_id_kind">
                    <?php foreach (['cuit','cuil','foreign','unverified'] as $kindOption): ?>
                        <option value="<?= e($kindOption) ?>"<?= $currentKind === $kindOption ? ' selected' : '' ?>><?= e($t('admin.commercial.tax_id_kind_' . $kindOption)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="ui-label" for="tax-reason"><?= e($t('admin.commercial.reason')) ?></label>
                <input class="ui-input" id="tax-reason" name="reason" required minlength="4" maxlength="300">
            </div>
            <div><button class="ui-btn" type="submit"><?= e($t('admin.commercial.tax_id_submit')) ?></button></div>
        </form>
    </div>

    <div class="ui-card ui-card-pad">
        <h2 class="ui-title"><?= e($t('admin.commercial.search')) ?></h2>
        <form method="post" action="/operaciones/commercial/organizations/<?= (int) $organization['id'] ?>/search" class="ui-grid mt-4">
            <input type="hidden" name="_csrf" value="<?= e(\OrigenSalud\Portal\Services\Csrf::token()) ?>">
            <div>
                <label class="ui-label" for="search-tax"><?= e($t('admin.commercial.tax_id')) ?></label>
                <input class="ui-input" id="search-tax" name="tax_id" value="<?= e((string) ($organization['tax_id_cuit'] ?? $organization['tax_id_normalized'] ?? '')) ?>" maxlength="32">
            </div>
            <div>
                <label class="ui-label" for="search-name"><?= e($t('admin.commercial.legal_name')) ?></label>
                <input class="ui-input" id="search-name" name="legal_name" value="<?= e((string) ($organization['legal_name'] ?? '')) ?>" maxlength="120">
            </div>
            <div>
                <label class="ui-label" for="search-emails"><?= e($t('admin.commercial.emails')) ?></label>
                <input class="ui-input" id="search-emails" name="emails" maxlength="320">
            </div>
            <div class="flex items-end"><button class="ui-btn" type="submit"><?= e($t('admin.commercial.search_clients')) ?></button></div>
        </form>

        <?php if ($result !== []): ?>
            <h3 class="mt-6 text-base font-semibold text-ink"><?= e($t('admin.commercial.candidates')) ?></h3>
            <?php if (($result['candidates'] ?? []) === []): ?>
                <p class="ui-empty"><?= e($t('admin.commercial.no_candidates')) ?></p>
            <?php else: ?>
                <div class="ui-table-wrap">
                    <table class="ui-table">
                        <thead><tr>
                            <th class="ui-th"><?= e($t('admin.commercial.client_id')) ?></th>
                            <th class="ui-th"><?= e($t('admin.commercial.matched_by')) ?></th>
                            <th class="ui-th"><?= e($t('admin.commercial.tax_id')) ?></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($result['candidates'] as $candidate): ?>
                            <tr>
                                <td class="ui-td ui-code"><?= e((string) ($candidate['client_id'] ?? '')) ?></td>
                                <td class="ui-td"><?= e((string) ($candidate['matched_by'] ?? '')) ?></td>
                                <td class="ui-td ui-code"><?= e((string) ($candidate['tax_id_candidate'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <?php if (is_array($link) && ($link['status'] ?? '') === 'active'): ?>
        <div class="ui-card ui-card-pad">
            <h2 class="ui-title"><?= e($t('admin.commercial.unlink_submit')) ?></h2>
            <form method="post" action="/operaciones/commercial/organizations/<?= (int) $organization['id'] ?>/unlink" class="ui-stack mt-4">
                <input type="hidden" name="_csrf" value="<?= e(\OrigenSalud\Portal\Services\Csrf::token()) ?>">
                <input type="hidden" name="link_id" value="<?= (int) $link['id'] ?>">
                <div>
                    <label class="ui-label" for="unlink-reason"><?= e($t('admin.commercial.unlink_reason')) ?></label>
                    <input class="ui-input" id="unlink-reason" name="reason" required minlength="4" maxlength="300">
                </div>
                <div><button class="ui-btn ui-btn-ghost" type="submit"><?= e($t('admin.commercial.unlink_submit')) ?></button></div>
            </form>
        </div>
    <?php else: ?>
        <div class="ui-card ui-card-pad">
            <h2 class="ui-title"><?= e($t('admin.commercial.link_submit')) ?></h2>
            <form method="post" action="/operaciones/commercial/organizations/<?= (int) $organization['id'] ?>/link" class="ui-grid mt-4">
                <input type="hidden" name="_csrf" value="<?= e(\OrigenSalud\Portal\Services\Csrf::token()) ?>">
                <div>
                    <label class="ui-label" for="client-id"><?= e($t('admin.commercial.client_id')) ?></label>
                    <input class="ui-input" id="client-id" name="client_id" required pattern="[A-Za-z0-9_-]{1,64}">
                </div>
                <div>
                    <label class="ui-label" for="matched-by"><?= e($t('admin.commercial.matched_by')) ?></label>
                    <select class="ui-input" id="matched-by" name="matched_by">
                        <option value="manual">manual</option>
                        <option value="tax_id">tax_id</option>
                        <option value="legal_name">legal_name</option>
                        <option value="contact">contact</option>
                    </select>
                </div>
                <div>
                    <label class="ui-label" for="confidence"><?= e($t('admin.commercial.confidence')) ?></label>
                    <select class="ui-input" id="confidence" name="confidence">
                        <option value="manual">manual</option>
                        <option value="probable">probable</option>
                        <option value="exact">exact</option>
                    </select>
                </div>
                <div>
                    <label class="ui-label" for="link-reason"><?= e($t('admin.commercial.reason')) ?></label>
                    <input class="ui-input" id="link-reason" name="reason" required minlength="4" maxlength="300">
                </div>
                <div class="flex items-end"><button class="ui-btn" type="submit"><?= e($t('admin.commercial.link_submit')) ?></button></div>
            </form>
        </div>
    <?php endif; ?>

    <?php if ($reviews !== []): ?>
        <div class="ui-card ui-card-pad">
            <h2 class="ui-title"><?= e($t('admin.commercial.pending_reviews')) ?></h2>
            <?php foreach ($reviews as $review): ?>
                <?php $reviewId = (int) $review['id']; ?>
                <div class="mt-4 rounded-xl border border-line p-4">
                    <p class="ui-code">#<?= $reviewId ?> · <?= e((string) ($review['match_reason'] ?? '')) ?></p>
                    <?php if (($candidates[$reviewId] ?? []) !== []): ?>
                        <ul class="mt-2 text-sm text-muted">
                            <?php foreach ($candidates[$reviewId] as $candidate): ?>
                                <li><?= e((string) $candidate['candidate_client_id']) ?> · <?= e((string) $candidate['match_reason']) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <form method="post" action="/operaciones/commercial/reviews/<?= $reviewId ?>/resolve" class="ui-grid mt-4">
                        <input type="hidden" name="_csrf" value="<?= e(\OrigenSalud\Portal\Services\Csrf::token()) ?>">
                        <div>
                            <label class="ui-label" for="decision-<?= $reviewId ?>"><?= e($t('admin.commercial.decision')) ?></label>
                            <select class="ui-input" id="decision-<?= $reviewId ?>" name="decision">
                                <option value="approved">approved</option>
                                <option value="rejected">rejected</option>
                                <option value="discarded">discarded</option>
                            </select>
                        </div>
                        <div>
                            <label class="ui-label" for="review-client-<?= $reviewId ?>"><?= e($t('admin.commercial.client_id')) ?></label>
                            <input class="ui-input" id="review-client-<?= $reviewId ?>" name="client_id" pattern="[A-Za-z0-9_-]{1,64}" placeholder="<?= e((string) ($review['candidate_client_id'] ?? '')) ?>">
                        </div>
                        <div>
                            <label class="ui-label" for="review-note-<?= $reviewId ?>"><?= e($t('admin.commercial.review_note')) ?></label>
                            <input class="ui-input" id="review-note-<?= $reviewId ?>" name="note" maxlength="1000">
                        </div>
                        <div class="flex items-end"><button class="ui-btn" type="submit"><?= e($t('admin.commercial.resolve')) ?></button></div>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="ui-card ui-card-pad">
        <h2 class="ui-title"><?= e($t('admin.commercial.history')) ?></h2>
        <?php if ($history === []): ?>
            <p class="ui-empty"><?= e($t('admin.commercial.no_history')) ?></p>
        <?php else: ?>
            <div class="ui-table-wrap">
                <table class="ui-table">
                    <thead><tr>
                        <th class="ui-th"><?= e($t('admin.commercial.when')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.operation')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.actor')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.result')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($history as $event): ?>
                        <tr>
                            <td class="ui-td"><?= e((string) $event['occurred_at']) ?></td>
                            <td class="ui-td"><?= e((string) $event['operation']) ?></td>
                            <td class="ui-td ui-code"><?= e((string) ($event['actor_admin_user_id'] ?? $event['actor_user_id'] ?? '')) ?></td>
                            <td class="ui-td"><?= e((string) $event['result']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="ui-card ui-card-pad">
        <h2 class="ui-title"><?= e($t('admin.commercial.audit_log')) ?></h2>
        <?php if ($audit === []): ?>
            <p class="ui-empty"><?= e($t('admin.commercial.no_history')) ?></p>
        <?php else: ?>
            <div class="ui-table-wrap">
                <table class="ui-table">
                    <thead><tr>
                        <th class="ui-th"><?= e($t('admin.commercial.when')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.operation')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.actor')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.result')) ?></th>
                        <th class="ui-th"><?= e($t('admin.commercial.note')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($audit as $entry): ?>
                        <tr>
                            <td class="ui-td"><?= e((string) $entry['occurred_at']) ?></td>
                            <td class="ui-td"><?= e((string) $entry['action']) ?></td>
                            <td class="ui-td ui-code"><?= e((string) ($entry['actor_admin_user_id'] ?? '')) ?></td>
                            <td class="ui-td"><?= e((string) $entry['result']) ?></td>
                            <td class="ui-td"><?= e((string) ($entry['context'] ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>
