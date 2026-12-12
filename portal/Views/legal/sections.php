<?php

declare(strict_types=1);

/**
 * Renderiza secciones legales estructuradas.
 *
 * @var array<int, array{title: string, blocks: array<int, array<string, mixed>>}> $legalSections
 */
?>
<div class="mt-8 flex flex-col gap-8">
    <?php foreach ($legalSections as $legalSection): ?>
        <section class="border-t border-line pt-6">
            <h2 class="text-xl font-semibold tracking-tight text-ink"><?= e($legalSection['title']) ?></h2>
            <?php foreach ($legalSection['blocks'] as $block): ?>
                <?php if ($block['type'] === 'p'): ?>
                    <p class="mt-3 leading-7 text-ink-soft"><?= e($block['text']) ?></p>
                <?php elseif ($block['type'] === 'rich'): ?>
                    <p class="mt-3 leading-7 text-ink-soft">
                        <?php foreach ($block['parts'] as $part): ?>
                            <?php if (!empty($part['strong'])): ?>
                                <strong class="font-semibold text-ink"><?= e($part['text']) ?></strong>
                            <?php else: ?>
                                <?= e($part['text']) ?>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </p>
                <?php elseif ($block['type'] === 'subheading'): ?>
                    <h3 class="mt-5 text-base font-semibold tracking-tight text-ink"><?= e($block['text']) ?></h3>
                <?php elseif ($block['type'] === 'ul'): ?>
                    <ul class="mt-3 flex list-disc flex-col gap-2 pl-5 leading-7 text-ink-soft">
                        <?php foreach ($block['items'] as $item): ?>
                            <li><?= e($item) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php elseif ($block['type'] === 'dl'): ?>
                    <dl class="mt-3 grid gap-1 leading-7 text-ink-soft">
                        <?php foreach ($block['items'] as $item): ?>
                            <div class="flex flex-wrap gap-x-2">
                                <dt class="font-semibold text-ink-soft"><?= e($item['label']) ?>:</dt>
                                <dd>
                                    <?php if (!empty($item['href'])): ?>
                                        <a class="text-teal-dark underline underline-offset-4" href="<?= e($item['href']) ?>"><?= e($item['value']) ?></a>
                                    <?php else: ?>
                                        <?= e($item['value']) ?>
                                    <?php endif; ?>
                                </dd>
                            </div>
                        <?php endforeach; ?>
                    </dl>
                <?php elseif ($block['type'] === 'email'): ?>
                    <p class="mt-3 leading-7 text-ink-soft">
                        <a class="font-semibold text-teal-dark underline underline-offset-4" href="mailto:<?= e($block['email']) ?>"><?= e($block['email']) ?></a>
                    </p>
                <?php endif; ?>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>
</div>
