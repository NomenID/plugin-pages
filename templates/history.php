<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

use Nomen\Src\Csrf;
use Nomen\Src\Time;

/** @var array $page @var array $revisions @var int $currentId @var bool $isAdmin @var string $base @var bool $canEdit @var bool $canDeleteHistory @var string|null $notice */
$pageUrl = $base . '/' . $page['slug'];
$clearConfirm = htmlspecialchars(t('Clear all history for this page? This cannot be undone.'), ENT_QUOTES);
$actionLabels = [
    'create' => t('Created'),
    'update' => t('Edited'),
    'delete' => t('Deleted'),
    'restore' => t('Restored'),
    'approve' => t('Approved'),
];
$reviewLabels = [
    'pending' => t('Pending review'),
    'approved' => t('Approved'),
    'rejected' => t('Rejected'),
];
?>
<div class="docs-history">
    <header class="docs-head">
        <h1><?= t('Page history') ?></h1>
        <div class="docs-edit__links">
            <?php if ($canEdit): ?>
                <a href="<?= htmlspecialchars($pageUrl . '/edit') ?>"><?= t('Edit') ?></a>
            <?php endif; ?>
            <a href="<?= htmlspecialchars($pageUrl) ?>"><?= t('Back to page') ?></a>
        </div>
    </header>

    <p class="docs-history__page">
        <a href="<?= htmlspecialchars($pageUrl) ?>"><?= htmlspecialchars((string)$page['title']) ?></a>
        <code><?= htmlspecialchars((string)$page['slug']) ?></code>
    </p>

    <?php if ($notice !== null && $notice !== ''): ?>
        <div class="docs-notice"><?= htmlspecialchars($notice) ?></div>
    <?php endif; ?>

    <?php if ($canDeleteHistory && $revisions !== []): ?>
        <form method="post" action="<?= htmlspecialchars($pageUrl . '/history/clear') ?>" class="docs-history__clear" onsubmit="return confirm('<?= $clearConfirm ?>');">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-secondary btn-sm"><?= t('Clear history') ?></button>
        </form>
    <?php endif; ?>

    <?php if ($revisions === []): ?>
        <p class="docs-empty"><?= t('No changes yet.') ?></p>
    <?php else: ?>
        <ol class="docs-history__list">
            <?php foreach ($revisions as $revision): ?>
                <?php
                $id = (int)$revision['id'];
                $status = (string)$revision['review_status'];
                ?>
                <li class="docs-history__item<?= $status === 'pending' ? ' docs-history__item--pending' : '' ?>">
                    <div class="docs-history__main">
                        <a class="docs-history__version" href="<?= htmlspecialchars($pageUrl . '/history/' . $id) ?>">
                            <?= t('Version {:id}', ['id' => $id]) ?>
                        </a>
                        <?php if ($id === $currentId): ?>
                            <span class="docs-badge docs-badge--current"><?= t('Current') ?></span>
                        <?php endif; ?>
                        <span class="docs-history__action"><?= htmlspecialchars($actionLabels[(string)$revision['action']] ?? (string)$revision['action']) ?></span>
                        <span class="docs-history__status docs-history__status--<?= htmlspecialchars($status) ?>">
                            <?= htmlspecialchars($reviewLabels[$status] ?? $status) ?>
                        </span>

                        <div class="docs-history__meta">
                            <span><?= htmlspecialchars(Time::display((string)$revision['created_at'], 'Y-m-d H:i')) ?></span>
                            <span><?= htmlspecialchars((string)($revision['editor_name'] ?: t('System'))) ?></span>
                            <span><?= number_format(strlen((string)$revision['body'])) ?> B</span>
                        </div>

                        <?php if (trim((string)$revision['note']) !== ''): ?>
                            <div class="docs-history__note"><?= htmlspecialchars((string)$revision['note']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="docs-history__actions">
                        <a class="btn btn-secondary btn-sm" href="<?= htmlspecialchars($pageUrl . '/history/' . $id) ?>"><?= t('Compare') ?></a>
                        <?php if ($isAdmin && $status === 'pending'): ?>
                            <form method="post" action="<?= htmlspecialchars($base . '/-/review/' . $id) ?>">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="decision" value="approve">
                                <button class="btn btn-primary btn-sm" type="submit"><?= t('Approve') ?></button>
                            </form>
                            <form method="post" action="<?= htmlspecialchars($base . '/-/review/' . $id) ?>">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="decision" value="reject">
                                <button class="btn btn-secondary btn-sm" type="submit"><?= t('Reject') ?></button>
                            </form>
                        <?php endif; ?>
                        <?php if ($canDeleteHistory): ?>
                            <?php $deleteConfirm = htmlspecialchars(t('Delete version {:id}? This cannot be undone.', ['id' => $id]), ENT_QUOTES); ?>
                            <form method="post" action="<?= htmlspecialchars($pageUrl . '/history/' . $id . '/delete') ?>" onsubmit="return confirm('<?= $deleteConfirm ?>');">
                                <?= Csrf::field() ?>
                                <button class="btn btn-secondary btn-sm" type="submit"><?= t('Delete') ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>
</div>
