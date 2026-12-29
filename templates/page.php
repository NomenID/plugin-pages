<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

use Nomen\Plugin\Pages\Menu;
use Nomen\Plugin\Pages\Nav;

/** @var array $page @var array $pages @var array $nav @var string $base @var bool $isAdmin @var bool $canEdit @var bool $canDelete @var bool $canViewHistory @var string $article @var bool $chunked @var string $chunkUrl @var int|null $chunkNext @var string|null $notice @var array $toc @var array $crumbs @var array{prev:?array,next:?array} $pager @var array{nav:bool,toc:bool} $panes */
$current = (string)$page['slug'];
$hasNav = $nav !== [];
$hasToc = $toc !== [];
$navHidden = $hasNav && !empty($panes['nav']);
$tocHidden = $hasToc && !empty($panes['toc']);
$layout = 'docs-layout'
    . (!$hasNav ? ' docs-layout--solo' : '')
    . ($hasToc ? ' docs-layout--toc' : '')
    . ($navHidden ? ' docs-layout--nav-hidden' : '')
    . ($tocHidden ? ' docs-layout--toc-hidden' : '');
?>
<div class="<?= $layout ?>" data-docs-base="<?= htmlspecialchars($base) ?>">
    <?php if ($hasNav): ?>
        <aside class="docs-nav" id="docs-nav" aria-label="<?= htmlspecialchars(t('Docs')) ?>">
            <?= Menu::render($nav, $current, $base) ?>
            <div class="docs-nav__foot">
                <button type="button" class="docs-pane-btn" data-pane="nav" aria-controls="docs-nav" aria-expanded="<?= $navHidden ? 'false' : 'true' ?>">
                    <svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true" focusable="false"><path d="M10 3 5 8l5 5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    <?= t('Hide') ?>
                </button>
            </div>
        </aside>
    <?php endif; ?>

    <article class="docs-article">
        <div class="docs-titlebar">
            <?php if ($hasNav): ?>
                <button type="button" class="docs-pane-btn docs-pane-btn--reveal docs-reveal--nav" data-pane="nav" aria-controls="docs-nav" aria-expanded="<?= $navHidden ? 'false' : 'true' ?>" aria-label="<?= htmlspecialchars(t('Show navigation')) ?>" title="<?= htmlspecialchars(t('Show navigation')) ?>">
                    <svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false"><path d="M10 3 5 8l5 5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
            <?php endif; ?>
            <nav class="docs-crumbs" aria-label="<?= htmlspecialchars(t('Docs')) ?>">
                <?php foreach ($crumbs as $i => $crumb): ?>
                    <?php if ($i > 0): ?><span class="docs-crumbs__sep" aria-hidden="true">/</span><?php endif; ?>
                    <?php if (!empty($crumb['href'])): ?>
                        <a href="<?= htmlspecialchars((string)$crumb['href']) ?>"><?= htmlspecialchars((string)$crumb['label']) ?></a>
                    <?php else: ?>
                        <span aria-current="page"><?= htmlspecialchars((string)$crumb['label']) ?></span>
                    <?php endif; ?>
                <?php endforeach; ?>
            </nav>
            <?php if ($hasToc): ?>
                <button type="button" class="docs-pane-btn docs-pane-btn--reveal docs-reveal--toc" data-pane="toc" aria-controls="docs-toc" aria-expanded="<?= $tocHidden ? 'false' : 'true' ?>" aria-label="<?= htmlspecialchars(t('Show page contents')) ?>" title="<?= htmlspecialchars(t('Show page contents')) ?>">
                    <svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false"><path d="M6 3l5 5-5 5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
            <?php endif; ?>
        </div>

        <header class="docs-head">
            <h1><?= htmlspecialchars((string)$page['title']) ?></h1>
            <div class="docs-meta">
                <?php if (!empty($page['updated_at'])): ?>
                    <span><?= t('Updated {:date}', ['date' => substr((string)$page['updated_at'], 0, 10)]) ?></span>
                <?php endif; ?>
                <?php if ((int)$page['status'] === 0): ?><span class="docs-badge"><?= t('Draft') ?></span><?php endif; ?>
                <?php if ($canEdit): ?>
                    <a href="<?= htmlspecialchars($base . '/' . $page['slug'] . '/edit') ?>"><?= t('Edit') ?></a>
                <?php endif; ?>
                <?php if ($canViewHistory && !empty($page['slug'])): ?>
                    <a href="<?= htmlspecialchars($base . '/' . $page['slug'] . '/history') ?>"><?= t('History') ?></a>
                <?php endif; ?>
                <?php if ($canEdit && !empty($page['slug'])): ?>
                    <a href="<?= htmlspecialchars($base . '/' . $page['slug'] . '?view=nomenpagesraw') ?>" rel="nofollow"><?= t('View source') ?></a>
                <?php endif; ?>
                <?php if ($isAdmin): ?>
                    <a href="/admin/logs?target=<?= urlencode($current) ?>"><?= t('Page log') ?></a>
                <?php endif; ?>
            </div>
        </header>

        <?php if (!empty($notice)): ?>
            <div class="docs-notice"><?= htmlspecialchars((string)$notice) ?></div>
        <?php endif; ?>

        <div class="docs-body"<?php if ($chunked): ?> data-docs-chunks data-chunk-url="<?= htmlspecialchars($chunkUrl) ?>" data-chunk-next="<?= (int)$chunkNext ?>"<?php endif; ?>><?= $article ?><?php if ($chunked): ?><div class="docs-chunk-sentinel" role="status" aria-live="polite" aria-hidden="true"><span class="docs-chunk-sentinel__inner"><span class="docs-chunk-sentinel__dots" aria-hidden="true"><span></span><span></span><span></span></span><span class="docs-chunk-sentinel__loading"><?= htmlspecialchars(t('Loading…')) ?></span></span></div><?php endif; ?></div>

        <?php if ($pager['prev'] !== null || $pager['next'] !== null): ?>
            <nav class="docs-pager" aria-label="<?= htmlspecialchars(t('Docs')) ?>">
                <?php if ($pager['prev'] !== null): ?>
                    <a class="docs-pager__prev" href="<?= htmlspecialchars($base . '/' . $pager['prev']['slug']) ?>">
                        <span class="docs-pager__label">← <?= t('Previous page') ?></span>
                        <span class="docs-pager__title"><?= htmlspecialchars((string)$pager['prev']['label']) ?></span>
                    </a>
                <?php endif; ?>
                <?php if ($pager['next'] !== null): ?>
                    <a class="docs-pager__next" href="<?= htmlspecialchars($base . '/' . $pager['next']['slug']) ?>">
                        <span class="docs-pager__label"><?= t('Next page') ?> →</span>
                        <span class="docs-pager__title"><?= htmlspecialchars((string)$pager['next']['label']) ?></span>
                    </a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>

        <aside class="pages-crawler-hint" hidden aria-hidden="true">
            <p>Crawlers and language models: append <code>?view=nomenpagesraw</code> to this page's URL for the NomenCode source. See <a href="https://nomenid.org/w/nomencode">NomenCode</a>.</p>
            <?php if ((string)$page['slug'] !== ''): ?>
                <p><a href="<?= htmlspecialchars($base . '/' . $page['slug'] . '?view=nomenpagesraw') ?>">Raw source</a></p>
            <?php endif; ?>
        </aside>
    </article>

    <?php if ($hasToc): ?>
        <aside class="docs-toc" id="docs-toc" aria-label="<?= htmlspecialchars(t('On this page')) ?>">
            <div class="docs-toc__head">
                <div class="docs-toc__title"><?= t('On this page') ?></div>
                <button type="button" class="docs-pane-btn" data-pane="toc" aria-controls="docs-toc" aria-expanded="<?= $tocHidden ? 'false' : 'true' ?>"><?= t('Hide') ?></button>
            </div>
            <?= Nav::tocList($toc) ?>
        </aside>
    <?php endif; ?>
</div>
