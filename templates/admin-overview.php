<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

use Nomen\Plugin\Pages\Store;
use Nomen\Src\Time;

/** @var array $counts @var string $query @var array $results @var array $recent @var string $base @var string $notice @var bool $showNotFoundHint */
$tab = 'all';
$allPagesUrl = '/special/pages/allpages';
$actionLabels = [
    'create' => t('Created'),
    'update' => t('Edited'),
    'delete' => t('Deleted'),
    'restore' => t('Restored'),
];
$reviewLabels = [
    'pending' => t('Pending review'),
    'approved' => t('Approved'),
    'rejected' => t('Rejected'),
];
?>
<div class="a-plugin-toolbar">
    <a class="a-btn a-btn--primary a-btn--sm" href="/admin/content?tab=<?= $tab ?>&edit=new"><?= t('New page') ?></a>
    <a class="a-btn a-btn--ghost a-btn--sm" href="<?= htmlspecialchars($allPagesUrl) ?>"><?= t('All pages') ?></a>
    <span class="a-text--muted"><?= htmlspecialchars(t('{:count} pages', ['count' => $counts['all']])) ?></span>
</div>

<?php if ($notice !== ''): ?>
    <div class="a-alert a-alert--success"><?= htmlspecialchars($notice) ?></div>
<?php endif; ?>

<?php if (!empty($showNotFoundHint)): ?>
    <div class="a-alert a-alert--info">
        <?= t('Broken links show the built-in not-found page. Create a page at {:base}/404 to replace it.', ['base' => $base]) ?>
        <a class="a-link" href="/admin/content?tab=all&amp;edit=new&amp;slug=404"><?= t('Create this page') ?></a>
    </div>
<?php endif; ?>

<div class="a-statgrid a-statgrid--compact" style="margin-top:14px">
    <div class="a-stat">
        <div class="a-stat__value"><?= (int)$counts['published'] ?></div>
        <div class="a-stat__label"><?= t('Published') ?></div>
    </div>
    <div class="a-stat">
        <div class="a-stat__value"><?= (int)$counts['draft'] ?></div>
        <div class="a-stat__label"><?= t('Drafts') ?></div>
    </div>
    <div class="a-stat<?= (int)$counts['pending'] > 0 ? ' a-stat--alert' : '' ?>">
        <div class="a-stat__value"><?= (int)$counts['pending'] ?></div>
        <div class="a-stat__label"><?= t('Pending changes') ?></div>
    </div>
</div>

<div class="a-field" style="margin-top:18px">
    <label class="a-label" for="pages-search"><?= t('Search pages') ?></label>
    <form class="a-filters" method="get" action="/admin/content" role="search">
        <input type="hidden" name="tab" value="all">
        <input id="pages-search" class="a-input" type="search" name="q" value="<?= htmlspecialchars($query) ?>" placeholder="<?= htmlspecialchars(t('Search by title or address')) ?>">
        <button class="a-btn a-btn--primary" type="submit"><?= t('Search') ?></button>
    </form>
</div>

<?php if ($query !== ''): ?>
    <div class="a-field" style="margin-top:18px">
        <span class="a-label"><?= t('Search results') ?></span>
        <?php if ($results === []): ?>
            <div class="a-empty"><?= t('No pages match that search.') ?></div>
        <?php else: ?>
            <div class="a-table-wrap">
                <table class="a-table">
                    <thead>
                        <tr><th><?= t('Title') ?></th><th><?= t('Slug') ?></th><th><?= t('Status') ?></th><th><?= t('Updated') ?></th><th class="a-td-actions"><?= t('Actions') ?></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($results as $page): ?>
                            <?php $slug = (string)$page['slug']; ?>
                            <tr>
                                <td><a class="a-link a-link--strong" href="/admin/content?tab=all&amp;edit=<?= htmlspecialchars(rawurlencode($slug)) ?>"><?= htmlspecialchars((string)$page['title']) ?></a></td>
                                <td class="a-mono"><?= htmlspecialchars($base . '/' . $slug) ?></td>
                                <td>
                                    <?php if ((int)$page['status'] === 1): ?>
                                        <span class="a-badge a-badge--success"><?= t('Published') ?></span>
                                    <?php else: ?>
                                        <span class="a-badge a-badge--muted"><?= t('Draft') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="a-nowrap"><?= htmlspecialchars((string)$page['updated_at']) ?></td>
                                <td class="a-td-actions">
                                    <a class="a-btn a-btn--ghost a-btn--sm" href="/admin/content?tab=all&amp;edit=<?= htmlspecialchars(rawurlencode($slug)) ?>"><?= t('Edit') ?></a>
                                    <a class="a-btn a-btn--ghost a-btn--sm" href="<?= htmlspecialchars($base . '/' . $slug . '/history') ?>"><?= t('History') ?></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="a-field" style="margin-top:22px">
    <span class="a-label"><?= t('Recent changes') ?></span>
    <?php if ($recent === []): ?>
        <div class="a-empty"><?= t('No changes yet.') ?></div>
    <?php else: ?>
        <div class="a-table-wrap">
            <table class="a-table">
                <thead>
                    <tr><th><?= t('Time') ?></th><th><?= t('Page') ?></th><th><?= t('Change') ?></th><th><?= t('Editor') ?></th><th><?= t('Status') ?></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($recent as $revision): ?>
                        <?php
                        $slug = (string)$revision['slug'];
                        $status = (string)$revision['review_status'];
                        $exists = Store::find($slug, true) !== null;
                        ?>
                        <tr>
                            <td class="a-nowrap"><?= htmlspecialchars(Time::display((string)$revision['created_at'], 'Y-m-d H:i')) ?></td>
                            <td>
                                <?php if ($exists): ?>
                                    <a class="a-link" href="<?= htmlspecialchars($base . '/' . $slug . '/history/' . (int)$revision['id']) ?>"><?= htmlspecialchars((string)$revision['title']) ?></a>
                                <?php else: ?>
                                    <span><?= htmlspecialchars((string)$revision['title']) ?></span>
                                <?php endif; ?>
                                <div class="a-sub a-mono"><?= htmlspecialchars($slug) ?></div>
                            </td>
                            <td>
                                <?= htmlspecialchars($actionLabels[(string)$revision['action']] ?? (string)$revision['action']) ?>
                                <?php if (trim((string)$revision['note']) !== ''): ?>
                                    <div class="a-sub"><?= htmlspecialchars((string)$revision['note']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars((string)($revision['editor_name'] ?: t('System'))) ?></td>
                            <td>
                                <span class="a-badge <?= $status === 'pending' ? 'a-badge--warning' : 'a-badge--muted' ?>">
                                    <?= htmlspecialchars($reviewLabels[$status] ?? $status) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
