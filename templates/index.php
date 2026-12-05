<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

use Nomen\Plugin\Pages\Menu;

/** @var array $pages @var array $nav @var string $base @var bool $isAdmin @var bool $canEdit @var string $allPagesUrl @var string|null $notice */
$hasNav = $nav !== [];
?>
<div class="docs-layout<?= $hasNav ? '' : ' docs-layout--solo' ?>" data-docs-base="<?= htmlspecialchars($base) ?>">
    <?php if ($hasNav): ?>
        <aside class="docs-nav" id="docs-nav" aria-label="<?= htmlspecialchars(t('Docs')) ?>">
            <div class="docs-nav__head">
                <a class="docs-nav__home" href="<?= htmlspecialchars($base) ?>"><?= t('All docs') ?></a>
            </div>
            <?= Menu::render($nav, '', $base) ?>
        </aside>
    <?php endif; ?>

    <article class="docs-article docs-index">
        <header class="docs-head">
            <h1><?= t('Docs') ?></h1>
            <div class="docs-index__actions">
                <a class="docs-index__all" href="<?= htmlspecialchars($allPagesUrl) ?>"><?= t('All pages') ?></a>
                <?php if ($canEdit): ?>
                    <a class="btn btn-primary btn-sm" href="<?= htmlspecialchars($base) ?>/new"><?= t('New page') ?></a>
                <?php endif; ?>
            </div>
        </header>

        <?php if (!empty($notice)): ?>
            <div class="docs-notice"><?= htmlspecialchars((string)$notice) ?></div>
        <?php endif; ?>

        <p class="docs-lead"><?= t('Install, integrate, and extend Nomen.') ?></p>

        <?php $searchPath = \Nomen\Src\Plugins::mountUrl('search'); ?>
        <?php if ($searchPath !== null): ?>
            <form class="docs-search" method="get" action="<?= htmlspecialchars($searchPath) ?>" role="search">
                <input type="search" name="q" value="" placeholder="<?= t('Search') ?>" aria-label="<?= t('Search') ?>">
                <button type="submit"><?= t('Search') ?></button>
            </form>
        <?php endif; ?>

        <?php if ($groups === []): ?>
            <p class="docs-empty"><?= t('No pages yet.') ?></p>
        <?php else: ?>
            <ul class="docs-list">
                <?php foreach ($groups as $item): ?>
                    <li>
                        <a class="docs-list__title" href="<?= htmlspecialchars($base . '/' . $item['href']) ?>"><?= htmlspecialchars((string)$item['title']) ?></a>
                        <?php if ($item['type'] === 'dir'): ?>
                            <span class="docs-list__count">(<?= (int)$item['count'] ?>)</span>
                        <?php endif; ?>
                        <?php if ((int)$item['status'] === 0): ?><span class="docs-badge"><?= t('Draft') ?></span><?php endif; ?>
                        <?php if ((string)$item['summary'] !== ''): ?>
                            <span class="docs-list__summary"><?= htmlspecialchars((string)$item['summary']) ?></span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </article>
</div>
