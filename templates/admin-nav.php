<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

/**
 * @var array $items
 * @var string $text
 * @var string $base
 * @var string $csrf
 * @var string $notice
 */
?>
<?php if ($notice !== ''): ?>
    <div class="a-alert a-alert--success"><?= htmlspecialchars($notice) ?></div>
<?php endif; ?>

<style>
    .docs-nav-editor__head,
    .docs-nav-editor__row {
        display: grid;
        grid-template-columns: minmax(120px, 1fr) minmax(160px, 1.6fr) auto;
        gap: 8px;
        align-items: center;
    }
    .docs-nav-editor__head {
        padding: 0 2px 6px;
        color: var(--color-text-muted);
        font-size: 0.78rem;
    }
    .docs-nav-editor__rows {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }
    .docs-nav-editor__actions {
        display: flex;
        gap: 2px;
    }
    .docs-nav-editor__actions .a-btn {
        min-width: 30px;
        padding: 0 6px;
    }
    .docs-nav-find {
        display: flex;
        flex-direction: column;
        margin-top: 6px;
        border: 1px solid var(--color-border);
        border-radius: var(--color-radius);
        overflow: hidden;
    }
    .docs-nav-find[hidden] { display: none; }
    .docs-nav-find__item {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: 12px;
        padding: 7px 10px;
        border: 0;
        border-top: 1px solid var(--color-border);
        background: var(--color-bg);
        color: var(--color-text);
        font: inherit;
        text-align: start;
        cursor: pointer;
    }
    .docs-nav-find__item:first-child { border-top: 0; }
    .docs-nav-find__item:hover { background: var(--color-bg-secondary); }
    .docs-nav-find__item code { color: var(--color-text-muted); font-size: 12px; }
    @media (max-width: 860px) {
        .docs-nav-editor__head { display: none; }
        .docs-nav-editor__row {
            grid-template-columns: 1fr;
            padding: 8px;
            border: 1px solid var(--color-border);
            border-radius: var(--color-radius);
        }
    }
</style>

<p class="a-hint" style="margin:0 0 16px">
    <?= t('Every docs page shares this navigation. Use the arrows to reorder; the target is a page slug, a site path, or a full URL.') ?>
</p>

<form method="post" action="<?= htmlspecialchars($base) ?>/-/nav" id="docs-nav-form">
    <?= $csrf ?>
    <input type="hidden" name="nav_js" id="docs-nav-js" value="0">
    <input type="hidden" name="items" id="docs-nav-items" value="<?= htmlspecialchars((string)json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">

    <div class="a-field">
        <div class="docs-nav-editor" id="docs-nav-editor">
            <div class="docs-nav-editor__head" aria-hidden="true">
                <span><?= t('Label') ?></span>
                <span><?= t('Target') ?></span>
                <span></span>
            </div>
            <div class="docs-nav-editor__rows" id="docs-nav-rows"></div>
        </div>

        <div class="a-actions" style="margin-top:10px">
            <button type="button" class="a-btn a-btn--ghost a-btn--sm" id="docs-nav-add"><?= t('Add entry') ?></button>
        </div>

        <label class="a-label" for="docs-nav-text" style="margin-top:18px"><?= t('Or edit as text') ?></label>
        <textarea id="docs-nav-text" class="a-input a-textarea a-mono" name="items_text" rows="10" data-nav-fallback><?= htmlspecialchars($text) ?></textarea>
        <p class="a-hint"><?= t('One entry per line: label | target. Used when JavaScript is off.') ?></p>
    </div>

    <div class="a-actions">
        <button class="a-btn a-btn--primary" type="submit"><?= t('Save') ?></button>
    </div>
</form>

<div class="a-field" style="margin-top:24px">
    <span class="a-label"><?= t('Find a page') ?></span>
    <p class="a-hint"><?= t('Search a page, then insert it into the row you were editing.') ?></p>
    <input
        class="a-input"
        type="search"
        id="docs-nav-find"
        data-search-url="<?= htmlspecialchars($base) ?>/-/search"
        placeholder="<?= htmlspecialchars(t('Search by title or address')) ?>"
        autocomplete="off"
    >
    <div class="docs-nav-find" id="docs-nav-find-results" hidden></div>
</div>

<template id="docs-nav-row-template">
    <div class="docs-nav-editor__row">
        <input class="a-input" type="text" data-nav-label maxlength="120" placeholder="<?= htmlspecialchars(t('Label')) ?>" aria-label="<?= htmlspecialchars(t('Label')) ?>">
        <input class="a-input a-mono" type="text" data-nav-href maxlength="500" placeholder="<?= htmlspecialchars(t('Target')) ?>" aria-label="<?= htmlspecialchars(t('Target')) ?>">
        <div class="docs-nav-editor__actions">
            <button type="button" class="a-btn a-btn--ghost a-btn--sm" data-nav-up aria-label="<?= htmlspecialchars(t('Move up')) ?>" title="<?= htmlspecialchars(t('Move up')) ?>">↑</button>
            <button type="button" class="a-btn a-btn--ghost a-btn--sm" data-nav-down aria-label="<?= htmlspecialchars(t('Move down')) ?>" title="<?= htmlspecialchars(t('Move down')) ?>">↓</button>
            <button type="button" class="a-btn a-btn--danger a-btn--sm" data-nav-remove aria-label="<?= htmlspecialchars(t('Remove')) ?>" title="<?= htmlspecialchars(t('Remove')) ?>">×</button>
        </div>
    </div>
</template>
