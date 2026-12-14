<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

use Nomen\Plugin\Pages\Diff;
use Nomen\Plugin\Pages\Format;
use Nomen\Plugin\Pages\Markdown;
use Nomen\Src\Csrf;
use Nomen\Src\Time;

/** @var array $page @var array $revision @var array|null $baseRevision @var array $diff @var array{add:int,del:int} $stat @var bool $isCurrent @var string $base @var bool $canEdit @var bool $canDeleteHistory @var string|null $notice */
$pageUrl = $base . '/' . $page['slug'];
$id = (int)$revision['id'];
$old = $baseRevision ?? [];
$fields = [
    'title' => t('Title'),
    'slug' => t('Address'),
    'summary' => t('Summary'),
    'status' => t('Status'),
    'sort_order' => t('Order'),
];
$statusText = static fn($value): string => (int)$value === 1 ? t('Published') : t('Draft');
$values = [
    'title' => (string)$revision['title'],
    'slug' => (string)$revision['slug'],
    'summary' => (string)$revision['summary'],
    'status' => $statusText($revision['status']),
    'sort_order' => (string)$revision['sort_order'],
];
$oldValues = [
    'title' => (string)($old['title'] ?? ''),
    'slug' => (string)($old['slug'] ?? ''),
    'summary' => (string)($old['summary'] ?? ''),
    'status' => isset($old['status']) ? $statusText($old['status']) : '',
    'sort_order' => (string)($old['sort_order'] ?? ''),
];
?>
<div class="docs-revision">
    <header class="docs-head">
        <h1><?= t('Version {:id}', ['id' => $id]) ?></h1>
        <div class="docs-edit__links">
            <a href="<?= htmlspecialchars($pageUrl . '/history') ?>"><?= t('Page history') ?></a>
            <a href="<?= htmlspecialchars($pageUrl) ?>"><?= t('Back to page') ?></a>
        </div>
    </header>

    <?php if ($notice !== null && $notice !== ''): ?>
        <div class="docs-notice"><?= htmlspecialchars($notice) ?></div>
    <?php endif; ?>

    <p class="docs-revision__meta">
        <a href="<?= htmlspecialchars($pageUrl) ?>"><?= htmlspecialchars((string)$page['title']) ?></a>
        <span><?= htmlspecialchars(Time::display((string)$revision['created_at'], 'Y-m-d H:i')) ?></span>
        <span><?= htmlspecialchars((string)($revision['editor_name'] ?: t('System'))) ?></span>
        <?php if (trim((string)$revision['note']) !== ''): ?>
            <span class="docs-revision__note"><?= htmlspecialchars((string)$revision['note']) ?></span>
        <?php endif; ?>
    </p>

    <p class="docs-revision__stat">
        <span class="docs-diff__add">+<?= (int)$stat['add'] ?></span>
        <span class="docs-diff__del">−<?= (int)$stat['del'] ?></span>
        <?php if ($baseRevision !== null): ?>
            <span><?= t('Compared with version {:id}', ['id' => (int)$baseRevision['id']]) ?></span>
        <?php else: ?>
            <span><?= t('No earlier version to compare with.') ?></span>
        <?php endif; ?>
    </p>

    <?php if ($baseRevision !== null): ?>
        <table class="docs-revision__fields">
            <tbody>
                <?php foreach ($fields as $key => $label): ?>
                    <?php if ($oldValues[$key] === $values[$key]) continue; ?>
                    <tr>
                        <th><?= htmlspecialchars($label) ?></th>
                        <td class="docs-diff__del"><?= htmlspecialchars($oldValues[$key] !== '' ? $oldValues[$key] : '—') ?></td>
                        <td class="docs-diff__add"><?= htmlspecialchars($values[$key] !== '' ? $values[$key] : '—') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <div class="docs-diff" role="region" aria-label="<?= htmlspecialchars(t('Changes')) ?>">
        <?php foreach (Diff::compact($diff) as $line): ?>
            <?php if ($line['type'] === 'skip'): ?>
                <div class="docs-diff__skip"><?= t('{:count} unchanged lines', ['count' => (int)$line['count']]) ?></div>
            <?php elseif ($line['type'] === 'add'): ?>
                <div class="docs-diff__line docs-diff__line--add"><span class="docs-diff__sign">+</span><?= htmlspecialchars($line['text']) ?></div>
            <?php elseif ($line['type'] === 'del'): ?>
                <div class="docs-diff__line docs-diff__line--del"><span class="docs-diff__sign">−</span><?= htmlspecialchars($line['text']) ?></div>
            <?php else: ?>
                <div class="docs-diff__line"><span class="docs-diff__sign"> </span><?= htmlspecialchars($line['text']) ?></div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>

    <details class="docs-revision__preview">
        <summary><?= t('Preview') ?></summary>
        <?php $revisionBody = (string)$revision['body']; ?>
        <div class="docs-body"><?= Format::isNomenCode($revisionBody) ? \Nomen\Src\NomenCode::render($revisionBody) : Markdown::render($revisionBody) ?></div>
    </details>

    <?php if ($canEdit && !$isCurrent): ?>
        <form method="post" action="<?= htmlspecialchars($pageUrl . '/history/' . $id . '/restore') ?>" class="docs-revision__restore">
            <?= Csrf::field() ?>
            <label for="restore-note"><?= t('Edit summary') ?></label>
            <input id="restore-note" name="note" maxlength="255" placeholder="<?= htmlspecialchars(t('Restoring version {:id}', ['id' => $id])) ?>">
            <button class="btn btn-primary" type="submit"><?= t('Restore this version') ?></button>
        </form>
    <?php endif; ?>

    <?php if ($canDeleteHistory): ?>
        <?php $deleteConfirm = htmlspecialchars(t('Delete version {:id}? This cannot be undone.', ['id' => $id]), ENT_QUOTES); ?>
        <form method="post" action="<?= htmlspecialchars($pageUrl . '/history/' . $id . '/delete') ?>" class="docs-revision__delete" onsubmit="return confirm('<?= $deleteConfirm ?>');">
            <?= Csrf::field() ?>
            <button class="btn btn-secondary" type="submit"><?= t('Delete this version') ?></button>
        </form>
    <?php endif; ?>
</div>
